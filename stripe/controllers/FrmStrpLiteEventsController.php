<?php
if ( ! defined( 'ABSPATH' ) ) {
	die( 'You are not allowed to call this page directly.' );
}

class FrmStrpLiteEventsController {
	/**
	 * Whether the current event belongs to a local payment or subscription.
	 *
	 * @since 7.0
	 *
	 * @var bool
	 */
	private $event_is_owned = true;

	/**
	 * @var string
	 */
	public static $events_to_skip_option_name = 'frm_strp_events_to_skip';

	/**
	 * @var object|null
	 */
	private $event;

	/**
	 * @var object|null
	 */
	private $invoice;

	/**
	 * @var string|null
	 */
	private $charge;

	/**
	 * @var string|null
	 */
	private $status;

	/**
	 * The Stripe mode the event being handled was polled from.
	 *
	 * @since 7.0
	 *
	 * @var string
	 */
	private $mode = 'auto';

	/**
	 * Find the local payment for the charge or PaymentIntent in this event.
	 *
	 * @since 7.2
	 *
	 * @param FrmTransLitePayment $frm_payment The payments model.
	 *
	 * @return false|object False when no local payment matches.
	 */
	private function get_payment_for_event( $frm_payment ) {
		$payment   = $this->charge ? $frm_payment->get_one_by( $this->charge, 'receipt_id' ) : false;
		$intent_id = 'charge' === ( $this->invoice->object ?? '' ) ? ( $this->invoice->payment_intent ?? '' ) : '';

		if ( ! is_object( $payment ) && $intent_id && is_string( $intent_id ) ) {
			// Payments made with a PaymentIntent save the intent ID as the receipt, not the charge ID.
			// Without this, a refund or capture made in the Stripe dashboard never reaches the payment.
			$payment = $frm_payment->get_one_by( $intent_id, 'receipt_id' );
		}

		return is_object( $payment ) ? $payment : false;
	}

	/**
	 * @return void
	 */
	private function set_payment_status() {
		if ( $this->status === 'refunded' ) {
			$this->charge = $this->invoice->id;
		}

		$frm_payment = new FrmTransLitePayment();
		$payment     = $this->get_payment_for_event( $frm_payment );

		// Delayed events must not undo a successful payment or a full refund.
		if ( $payment && ( 'refunded' === $payment->status || ( 'complete' === $payment->status && 'failed' === $this->status ) ) ) {
			return;
		}

		if ( ! $payment && $this->status === 'refunded' ) {
			// If the refunded payment doesn't exist, stop here.
			$this->event_is_owned = false;
			FrmTransLiteLog::log_message( 'Stripe Webhook Message', 'No action taken. The refunded payment does not exist' );
			return;
		}

		$run_triggers = false;

		if ( ! $payment ) {
			$payment      = $this->prepare_from_invoice();
			$run_triggers = true;
		} elseif ( $payment->status !== $this->status ) {
			if ( $this->should_skip_status_update_for_first_recurring_payment( $payment ) ) {
				return;
			}

			if ( 'payment_intent.succeeded' === $this->event->type && ! FrmStrpLiteAppHelper::validate_payment_amount(
				$payment,
				// The Stripe Connect server sends the amount but not amount_received.
				$this->invoice->amount_received ?? $this->invoice->amount ?? null,
				$this->invoice->currency ?? ''
			) ) {
				return;
			}

			$payment_values    = (array) $payment;
			$is_partial_refund = $this->is_partial_refund();

			if ( $is_partial_refund ) {
				$this->set_partial_refund( $payment_values );
				$amount_refunded = $this->format_stripe_amount( $this->invoice->amount_refunded, $payment_values );
				// translators: %s: The amount of money that was refunded.
				$note = sprintf( __( 'Payment partially refunded %s', 'formidable' ), $amount_refunded );
			} else {
				$payment_values['status'] = $this->status;
				$payment->status          = $this->status;
				// translators: %s: The status of the payment.
				$note = sprintf( __( 'Payment %s', 'formidable' ), $payment_values['status'] );
			}

			FrmTransLiteAppHelper::add_note_to_payment( $payment_values, $note );

			// Change the status in one conditional query first, so a return URL handling the same
			// payment at the same time cannot also run the triggers.
			$status_changed = ! $is_partial_refund && FrmTransLiteAppHelper::claim_payment_status_change( $payment->id, $this->status );
			$updated        = $frm_payment->update( $payment->id, $payment_values );

			if ( false === $updated ) {
				FrmTransLiteLog::log_message( 'Stripe Webhook Message', 'Unable to save the note and values for payment ' . $payment->id . '.' );
			}

			if ( $status_changed ) {
				// The status is already saved, so no later request can claim it again. Run the triggers
				// now, even if the note could not be saved, or they never run.
				$run_triggers = true;
			}
		}//end if

		if ( ! $run_triggers || ! $payment || ! $payment->action_id ) {
			return;
		}

		if ( ! FrmEntry::getOne( $payment->item_id ) ) {
			// The entry was deleted, for example after another payment on the same submission failed.
			FrmTransLiteLog::log_message(
				'Stripe Webhook Message',
				'Skipped the payment actions for payment ' . $payment->id . '. Entry ' . $payment->item_id . ' no longer exists.'
			);
			return;
		}

		$this->maybe_update_intent_description( $payment );

		FrmTransLiteActionsController::trigger_payment_status_change(
			array(
				'status'  => $this->status,
				'payment' => $payment,
			)
		);
	}

	/**
	 * Skip updating the payment object for the first recurring payment.
	 * This is to prevent double notifications because the first recurring payment creates an invoice and that invoice triggers the payment events.
	 *
	 * @since 6.5, introduced in v2.07 of the Stripe add on.
	 *
	 * @param stdClass $payment
	 *
	 * @return bool
	 */
	private function should_skip_status_update_for_first_recurring_payment( $payment ) {
		if ( ! in_array( $this->event->type, array( 'payment_intent.succeeded', 'payment_intent.payment_failed' ), true ) ) {
			return false;
		}

		if ( empty( $payment->sub_id ) ) {
			// Only skip for subscriptions. This is because subscription events create an invoice, and the status change events trigger for the invoice as well.
			return false;
		}

		return $this->is_first_payment( $payment );
	}

	/**
	 * Tell Stripe Connect API that the request came through by flushing early before processing.
	 * Flushing early allows the API to end the request earlier.
	 *
	 * @since 6.5, introduced in v2.07 of the Stripe add on.
	 *
	 * @return void
	 */
	private function flush_response() {
		ob_start();

		// Get the size of the output.
		$size = ob_get_length();

		// Disable compression (in case content length is compressed).
		header( 'Content-Encoding: none' );

		// Set the content length of the response.
		header( 'Content-Length: ' . $size );

		// Close the connection.
		header( 'Connection: close' );

		// Flush all output.
		ob_end_flush();
		@ob_flush();
		flush();
	}

	/**
	 * When a customer is deleted in Stripe, remove the link to a user.
	 *
	 * @since 6.5, introduced in v2.01 of the Stripe add on.
	 *
	 * @return void
	 */
	private function reset_customer() {
		global $wpdb;
		$customer_id = $this->invoice->id;

		if ( ! $customer_id ) {
			return;
		}
		$wpdb->query(
			$wpdb->prepare(
				"DELETE FROM $wpdb->usermeta WHERE meta_value = %s AND meta_key LIKE %s",
				$customer_id,
				'_frmstrp_customer_id%'
			)
		);
	}

	/**
	 * @return void
	 */
	private function maybe_subscription_canceled() {
		if ( ! $this->get_subscription( $this->invoice->id ) ) {
			return;
		}

		// phpcs:ignore Universal.Operators.StrictComparisons
		if ( $this->invoice->cancel_at_period_end == true ) {
			$this->subscription_canceled( 'future_cancel' );
		}
	}

	/**
	 * @param string $status
	 *
	 * @return bool
	 */
	private function subscription_canceled( $status = 'canceled' ) {
		$sub = $this->get_subscription( $this->invoice->id );

		if ( ! $sub ) {
			return false;
		}

		if ( $sub->status === $status ) {
			FrmTransLiteLog::log_message( 'Stripe Webhook Message', 'No action taken since the subscription is already canceled.' );
			return false;
		}

		FrmTransLiteSubscriptionsController::change_subscription_status(
			array(
				'status' => $status,
				'sub'    => $sub,
			)
		);
		return true;
	}

	/**
	 * @return false|object
	 */
	private function prepare_from_invoice() {
		if ( empty( $this->invoice->subscription ) ) {
			// This isn't a subscription.
			$this->event_is_owned = false;
			return false;
		}

		$sub = $this->get_subscription( $this->invoice->subscription );

		if ( ! $sub ) {
			return false;
		}

		$payment        = $this->get_payment_for_sub( $sub->id );
		$payment_values = (array) $payment;
		$this->set_payment_values( $payment_values );

		$frm_payment = new FrmTransLitePayment();

		if ( $this->is_first_payment( $payment ) ) {
			// The first payment for the subscription needs to be updated with the receipt id.
			$frm_payment->update( $payment->id, $payment_values );
			$payment_id = $payment->id;
		} else {
			$payment_values['test'] = $this->event->livemode ? 0 : 1;

			// If this isn't the first, create a new payment.
			$payment_id = $frm_payment->create( $payment_values );
		}

		$this->maybe_cancel_subscription( $sub );
		$this->update_next_bill_date( $sub, $payment_values );
		return $frm_payment->get_one( $payment_id );
	}

	/**
	 * Check if a subscription has reached its payment limit.
	 * If it has, the subscription will be cancelled by period end.
	 *
	 * @since 6.11
	 *
	 * @param object $sub
	 *
	 * @return void
	 */
	private function maybe_cancel_subscription( $sub ) {
		$action = FrmFormAction::get_single_action_type( $sub->action_id, 'payment' );

		// @phpstan-ignore-next-line
		if ( ! is_object( $action ) || empty( $action->post_content['payment_limit'] ) ) {
			return;
		}

		$payment_limit = FrmStrpLiteSubscriptionHelper::prepare_payment_limit(
			$action->post_content['payment_limit'],
			// Form ID.
			(int) $action->menu_order,
			(int) $sub->item_id
		);

		if ( is_wp_error( $payment_limit ) ) {
			FrmTransLiteLog::log_message( 'Invalid payment limit value', $payment_limit->get_error_message() );
			return;
		}

		if ( $this->get_payments_count( $sub->id ) < $payment_limit ) {
			return;
		}

		// Flag to cancel subscription at period end.
		// In this case, we do not want to cancel immediately.
		$hook   = 'frm_stripe_cancel_subscription_at_period_end';
		$filter = function () {
			return true;
		};

		add_filter( $hook, $filter, 99 );

		// There is no logged in user when a webhook event is processed, so the customer check has to be skipped here.
		$cancelled = FrmStrpLiteAppHelper::call_stripe_helper_class( 'cancel_subscription_without_customer_check', $sub->sub_id, $this->mode );

		if ( $cancelled ) {
			FrmTransLiteSubscriptionsController::change_subscription_status(
				array(
					'status' => 'future_cancel',
					'sub'    => $sub,
				)
			);
		} else {
			FrmTransLiteLog::log_message( 'Stripe Webhook Message', 'Unable to cancel subscription ' . $sub->sub_id . ' after it reached its payment limit.' );
		}

		remove_filter( $hook, $filter, 99 );
	}

	/**
	 * Get the count of completed payments.
	 *
	 * @since 6.11
	 *
	 * @param string $sub_id Stripe subscriptino id prefixed with 'sub_'.
	 *
	 * @return int
	 */
	private function get_payments_count( $sub_id ) {
		$frm_payment  = new FrmTransLitePayment();
		$all_payments = $frm_payment->get_all_by( $sub_id, 'sub_id' );

		return FrmTransLiteAppHelper::count_completed_payments( $all_payments );
	}

	/**
	 * @since 6.5, introduced in v2.07 of the Stripe add on.
	 *
	 * @param stdClass $payment
	 *
	 * @return bool
	 */
	private function is_first_payment( $payment ) {
		return ! $payment->receipt_id || str_starts_with( $payment->receipt_id, 'pi_' );
	}

	/**
	 * @param string $sub_id
	 *
	 * @return object|null
	 */
	private function get_subscription( $sub_id ) {
		$frm_sub = new FrmTransLiteSubscription();
		$sub     = $frm_sub->get_one_by( $sub_id, 'sub_id' );

		if ( ! $sub ) {
			// If this isn't an existing subscription, it must be a charge for another site/plugin.
			$this->event_is_owned = false;
		}

		return $sub;
	}

	/**
	 * @param string $sub_id
	 *
	 * @return object|null
	 */
	private function get_payment_for_sub( $sub_id ) {
		$frm_payment = new FrmTransLitePayment();
		return $frm_payment->get_one_by( $sub_id, 'sub_id' );
	}

	/**
	 * @param array $payment_values
	 *
	 * @return void
	 */
	private function set_payment_values( &$payment_values ) {
		$payment_values['begin_date']  = gmdate( 'Y-m-d' );
		$payment_values['expire_date'] = '0000-00-00';

		foreach ( $this->invoice->lines->data as $line ) {
			$payment_values['amount']      = $this->format_stripe_amount( $line->amount, $payment_values );
			$payment_values['begin_date']  = gmdate( 'Y-m-d', $line->period->start );
			$payment_values['expire_date'] = gmdate( 'Y-m-d', $line->period->end );
		}

		$payment_values['receipt_id'] = $this->charge ? $this->charge : __( 'None', 'formidable' );
		$payment_values['status']     = $this->status;
		$payment_values['meta_value'] = array();
		$payment_values['created_at'] = current_time( 'mysql', 1 );

		FrmTransLiteAppHelper::add_note_to_payment( $payment_values );
	}

	/**
	 * @param object $sub
	 * @param array  $payment
	 *
	 * @return void
	 */
	private function update_next_bill_date( $sub, $payment ) {
		$frm_sub = new FrmTransLiteSubscription();

		if ( $payment['status'] === 'complete' ) {
			$frm_sub->update( $sub->id, array( 'next_bill_date' => $payment['expire_date'] ) );
		} elseif ( $payment['status'] === 'refunded' ) {
			$frm_sub->update( $sub->id, array( 'next_bill_date' => $payment['begin_date'] ) );
		}
	}

	/**
	 * @return bool
	 */
	private function is_partial_refund() {
		if ( $this->status !== 'refunded' ) {
			return false;
		}

		$amount          = $this->invoice->amount;
		$amount_refunded = $this->invoice->amount_refunded;
		return $amount !== $amount_refunded;
	}

	/**
	 * @param array $payment_values
	 *
	 * @return void
	 */
	private function set_partial_refund( &$payment_values ) {
		$payment_values['amount'] = $this->format_stripe_amount( $this->invoice->amount - $this->invoice->amount_refunded, $payment_values );
	}

	/**
	 * Convert an amount from Stripe, in the smallest currency unit, to the decimal amount saved in the payments table.
	 *
	 * A zero-decimal currency like JPY is already a whole amount and is not divided. The result never includes
	 * a thousands separator, so an amount over 1,000 is not cut off when it is saved.
	 *
	 * @since 7.2
	 *
	 * @param int|string $amount         The amount from Stripe in the smallest currency unit.
	 * @param array      $payment_values The local payment row, used for its action's currency when Stripe Connect leaves the currency out.
	 *
	 * @return string
	 */
	private function format_stripe_amount( $amount, $payment_values ) {
		$currency = $this->invoice->currency ?? '';

		if ( ! $currency ) {
			$currency = FrmTransLiteAppHelper::get_action_setting( 'currency', array( 'payment' => $payment_values ) );
		}

		return FrmTransLiteAppHelper::get_formatted_amount_for_currency( $amount, (object) array( 'post_content' => array( 'currency' => $currency ? $currency : 'usd' ) ) );
	}

	/**
	 * @return void
	 */
	public function process_connect_events() {
		$this->flush_response();
		$this->poll_connect_events();
		wp_send_json_success();
	}

	/**
	 * Process pending Connect events for each lookup mode.
	 *
	 * @since 7.2
	 *
	 * @return void
	 */
	private function poll_connect_events() {
		foreach ( FrmStrpLiteAppHelper::get_event_lookup_modes() as $mode ) {
			$unprocessed_events = FrmStrpLiteConnectHelper::get_unprocessed_events_by_mode( $mode );

			if ( $unprocessed_events['event_ids'] ) {
				$this->process_events_by_mode( $unprocessed_events, $mode );
			}
		}
	}

	/**
	 * Process each event with the credentials for the mode it happened in.
	 * Live and test mode share a Stripe account, so a poll in either mode can return events from both.
	 * An event with an unknown mode is checked in the mode it was polled from.
	 * An event for a mode that is not connected is not processed. Only events after a mode is connected are processed in that mode.
	 *
	 * The last processed event ID only moves past events that no longer need processing,
	 * in the order they were logged, so an event that still needs a retry is always included in the next request.
	 * Events for a mode that is not connected do not need processing, so they do not hold it back.
	 *
	 * @since 7.2
	 *
	 * @param array{event_ids: array<string>, events_by_mode: array<string, array<string>>} $unprocessed_events
	 * @param string                                                                        $polled_mode The Stripe mode the events were polled from.
	 *
	 * @return void
	 */
	private function process_events_by_mode( $unprocessed_events, $polled_mode = 'auto' ) {
		$polled_mode    = 'auto' === $polled_mode ? FrmStrpLiteAppHelper::active_mode() : $polled_mode;
		$done_event_ids = array();

		foreach ( $unprocessed_events['events_by_mode'] as $event_mode => $event_ids ) {
			if ( ! $event_ids ) {
				continue;
			}

			$mode_is_unknown = 'unknown' === $event_mode;

			if ( $mode_is_unknown ) {
				$event_mode = $polled_mode;
			} elseif ( ! FrmStrpLiteConnectHelper::stripe_connect_is_setup( $event_mode ) ) {
				// This site was not connected in this mode when these events happened, so they are not processed.
				$done_event_ids = array_merge( $done_event_ids, $event_ids );
				continue;
			}

			$done_event_ids = array_merge( $done_event_ids, $this->process_event_ids( $event_ids, $event_mode, $mode_is_unknown ) );
		}

		$last_processed_event_id = '';

		foreach ( $unprocessed_events['event_ids'] as $event_id ) {
			if ( ! in_array( $event_id, $done_event_ids, true ) ) {
				break;
			}

			$last_processed_event_id = $event_id;
		}

		if ( $last_processed_event_id ) {
			FrmStrpLiteConnectHelper::set_last_processed_event_id( $last_processed_event_id, $polled_mode );
		}
	}

	/**
	 * @since 6.5, introduced in v2.07 of the Stripe add on.
	 * @since 7.2 Added the $mode_is_unknown parameter, and returns the event IDs that no longer need processing.
	 *
	 * @param array<string> $event_ids
	 * @param string        $mode            The Stripe mode to process the events in.
	 * @param bool          $mode_is_unknown True when the connect server did not say which mode the events happened in.
	 *
	 * @return array<string> The event IDs that no longer need to be processed.
	 */
	private function process_event_ids( $event_ids, $mode = 'auto', $mode_is_unknown = false ) {
		$mode           = 'auto' === $mode ? FrmStrpLiteAppHelper::active_mode() : $mode;
		$done_event_ids = array();

		foreach ( $event_ids as $event_id ) {
			// An event found in another mode changes the mode, so reset it for each event.
			$this->mode = $mode;

			if ( $this->process_event_id( $event_id, $mode_is_unknown ) ) {
				$done_event_ids[] = $event_id;
			}
		}

		return $done_event_ids;
	}

	/**
	 * @since 7.2
	 *
	 * @param string $event_id
	 * @param bool   $mode_is_unknown True when the event may belong to a mode other than self::$mode.
	 *
	 * @return bool True if the event no longer needs to be processed.
	 */
	private function process_event_id( $event_id, $mode_is_unknown = false ) {
		if ( $this->event_was_handled( $event_id ) ) {
			return true;
		}

		if ( $this->last_attempt_to_process_event_is_too_recent( $event_id ) ) {
			return false;
		}

		set_transient( 'frm_last_process_' . $event_id, time(), 60 );

		$this->event = FrmStrpLiteConnectHelper::get_event( $event_id, $this->mode );

		if ( ! is_object( $this->event ) && $mode_is_unknown ) {
			$this->event = $this->get_event_from_another_mode( $event_id );
		}

		if ( ! is_object( $this->event ) ) {
			$this->count_failed_event( $event_id );
			// After the last retry, a failed event is tracked as handled.
			return $this->event_was_handled( $event_id );
		}

		$this->event_is_owned = true;
		$this->handle_event();

		// Always skip the event locally from now on, whether or not this site owns it.
		$this->track_handled_event( $event_id );

		if ( $this->event_is_owned ) {
			FrmStrpLiteConnectHelper::process_event( $event_id, $this->mode );
		}

		return true;
	}

	/**
	 * Look for an event with an unknown mode in the other connected mode. Without this, an event from
	 * the other mode counts as a failure each time it's polled, and is skipped after the last retry.
	 * When it's found, self::$mode is changed so the event is handled with that mode's credentials.
	 *
	 * @since 7.2
	 *
	 * @param string $event_id
	 *
	 * @return false|object
	 */
	private function get_event_from_another_mode( $event_id ) {
		foreach ( array( 'live', 'test' ) as $mode ) {
			if ( $mode === $this->mode || ! FrmStrpLiteConnectHelper::stripe_connect_is_setup( $mode ) ) {
				continue;
			}

			$event = FrmStrpLiteConnectHelper::get_event( $event_id, $mode );

			if ( is_object( $event ) ) {
				$this->mode = $mode;
				return $event;
			}
		}

		return false;
	}

	/**
	 * @since 7.2
	 *
	 * @param string $event_id
	 *
	 * @return bool True if the event was handled, or failed too many times.
	 */
	private function event_was_handled( $event_id ) {
		$option = get_option( self::$events_to_skip_option_name );
		return is_array( $option ) && in_array( $event_id, $option, true );
	}

	/**
	 * @param string $event_id
	 *
	 * @return bool
	 */
	private function last_attempt_to_process_event_is_too_recent( $event_id ) {
		$last_process_attempt = get_transient( 'frm_last_process_' . $event_id );
		return is_numeric( $last_process_attempt ) && $last_process_attempt > time() - 60;
	}

	/**
	 * @since 6.5, introduced in v2.07 of the Stripe add on.
	 *
	 * @param string $event_id
	 *
	 * @return void
	 */
	private function count_failed_event( $event_id ) {
		$transient_name  = 'frm_failed_event_' . $event_id;
		$transient       = get_transient( $transient_name );
		$failed_count    = is_int( $transient ) ? $transient + 1 : 1;
		$maximum_retries = 3;

		if ( $failed_count >= $maximum_retries ) {
			$this->track_handled_event( $event_id );
		} else {
			set_transient( $transient_name, $failed_count, 4 * DAY_IN_SECONDS );
		}
	}

	/**
	 * Track an event to no longer process.
	 * This is called for successful events, and also for failed events after a number of retries.
	 *
	 * @since 6.5, introduced in v2.07 of the Stripe add on.
	 *
	 * @param string $event_id
	 *
	 * @return void
	 */
	private function track_handled_event( $event_id ) {
		$option = get_option( self::$events_to_skip_option_name );

		if ( is_array( $option ) ) {
			if ( count( $option ) > 1000 ) {
				// Prevent the option from getting too big by removing the front item before adding the next.
				array_shift( $option );
			}
		} else {
			$option = array();
		}

		$option[] = $event_id;
		update_option( self::$events_to_skip_option_name, $option, false );
	}

	/**
	 * @return void
	 */
	private function handle_event() {
		// One batch can have several events for the same intent. Each needs its current state from Stripe.
		// When the adapter isn't loaded yet, nothing has been cached.
		if ( class_exists( 'FrmStrpLiteConnectApiAdapter', false ) ) {
			FrmStrpLiteConnectApiAdapter::forget_intents();
		}

		if ( $this->is_waiting_for_3d_secure_to_finish() ) {
			return;
		}

		$this->invoice = $this->event->data->object;
		$this->charge  = $this->invoice->charge ?? false;

		if ( ! $this->charge && $this->invoice->object === 'payment_intent' ) {
			$this->charge = $this->invoice->id;
		}

		$events = array(
			'payment_intent.succeeded'      => 'complete',
			'payment_intent.payment_failed' => 'failed',
			'invoice.payment_succeeded'     => 'complete',
			'invoice.payment_failed'        => 'failed',
			'charge.refunded'               => 'refunded',
		);

		if ( isset( $events[ $this->event->type ] ) ) {
			$this->status = $events[ $this->event->type ];
			$this->set_payment_status();
		} elseif ( $this->event->type === 'customer.deleted' ) {
			$this->reset_customer();
		} elseif ( $this->event->type === 'customer.subscription.deleted' ) {
			$this->subscription_canceled();
		} elseif ( $this->event->type === 'customer.subscription.updated' ) {
			$this->maybe_subscription_canceled();
		}
	}

	/**
	 * Fill in the description for a Stripe Link payment intent.
	 *
	 * The intent is created when the form loads, before an entry exists, so it starts with no description.
	 * FrmStrpLiteLinkController fills it in when the buyer returns to the return URL, but a buyer who never
	 * returns leaves this webhook as the only place it can happen.
	 *
	 * @since 7.0
	 *
	 * @param stdClass $payment The payment row for this event.
	 *
	 * @return void
	 */
	private function maybe_update_intent_description( $payment ) {
		if ( 'complete' !== $this->status ) {
			// A failed or refunded payment has no description worth adding.
			return;
		}

		if ( ! str_starts_with( (string) $payment->receipt_id, 'pi_' ) ) {
			// The receipt id holds a charge id for invoice and refund events, and that is not a payment intent.
			return;
		}

		$action = FrmFormAction::get_single_action_type( $payment->action_id, 'payment' );

		if ( ! $action || empty( $action->post_content['description'] ) ) {
			return;
		}

		if ( 'recurring' === $action->post_content['type'] ) {
			// A recurring Stripe Link action pays through a setup intent, which takes no description.
			return;
		}

		$entry = FrmEntry::getOne( $payment->item_id );

		if ( ! $entry ) {
			FrmTransLiteLog::log_message( 'Stripe Webhook Message', 'Skipped description because the payment entry no longer exists.' );
			return;
		}

		$updated = FrmStrpLiteLinkController::maybe_update_intent_description( $payment->receipt_id, $action, $entry, $this->mode );

		if ( ! $updated ) {
			FrmTransLiteLog::log_message( 'Stripe Webhook Message', 'Unable to update the Stripe Link intent description.' );
		}
	}

	/**
	 * Stripe sends payment_intent.payment_failed when an intent needs 3D Secure, or when an earlier
	 * attempt failed before a retry. Don't mark the payment failed while the intent can still finish.
	 *
	 * @since 7.2
	 *
	 * @return bool
	 */
	private function is_waiting_for_3d_secure_to_finish() {
		if ( 'payment_intent.payment_failed' !== $this->event->type ) {
			// Only return true for failed payment event.
			return false;
		}

		$intent_id = $this->event->data->object->id;
		$intent    = FrmStrpLiteAppHelper::get_intent_in_mode( $intent_id, $this->mode );

		// A retry may already be processing or successful when an earlier failure arrives.
		return is_object( $intent ) && in_array( $intent->status, array( 'requires_action', 'processing', 'requires_capture', 'succeeded' ), true );
	}
}
