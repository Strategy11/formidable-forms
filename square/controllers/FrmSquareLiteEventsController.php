<?php
if ( ! defined( 'ABSPATH' ) ) {
	die( 'You are not allowed to call this page directly.' );
}

class FrmSquareLiteEventsController {

	/**
	 * @var string
	 */
	public static $events_to_skip_option_name = 'frm_square_events_to_skip';

	/**
	 * @var object|null
	 */
	private $event;

	/**
	 * @var string The environment of the event being handled.
	 */
	private $mode = 'auto';

	/**
	 * @var bool Whether a payment or subscription matched on this site.
	 */
	private $event_is_owned = false;

	/**
	 * Tell Square Connect API that the request came through by flushing early before processing.
	 * Flushing early allows the API to end the request earlier.
	 *
	 * @since 6.22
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
	 * @return void
	 */
	public function process_events() {
		$this->flush_response();

		$this->poll_connect_events();
		wp_send_json_success();
	}

	/**
	 * Process each connected merchant's queue in its own environment.
	 *
	 * @return void
	 */
	private function poll_connect_events() {
		foreach ( array( 'live', 'test' ) as $mode ) {
			if ( ! FrmSquareLiteConnectHelper::get_merchant_id( $mode ) ) {
				continue;
			}

			$this->mode  = $mode;
			$queue       = FrmSquareLiteConnectHelper::get_event_queue( $mode );
			$cursor      = '';
			$can_advance = true;

			foreach ( $queue['ids'] as $event_id ) {
				$done = in_array( $event_id, $queue['other_mode_ids'], true ) || $this->process_event_id( $event_id );

				if ( ! $done ) {
					$can_advance = false;
				}

				if ( $can_advance ) {
					$cursor = $event_id;
				}
			}

			if ( '' !== $cursor ) {
				FrmSquareLiteConnectHelper::set_last_processed_event_id( $cursor, $mode );
			}
		}//end foreach
	}

	/**
	 * @param string $event_id The queued event.
	 *
	 * @return bool Whether the cursor may advance past this event.
	 */
	private function process_event_id( $event_id ) {
		$key     = $this->mode . '_' . $event_id;
		$handled = $this->get_handled_events();

		if ( isset( $handled[ $key ] ) || isset( $handled[ $event_id ] ) ) {
			return true;
		}

		if ( $this->last_attempt_to_process_event_is_too_recent( $key ) ) {
			return false;
		}

		set_transient( 'frm_square_last_process_' . $key, time(), 60 );

		if ( ! isset( $handled[ self::get_pending_ack_key( $key ) ] ) ) {
			$this->event = FrmSquareLiteConnectHelper::get_event( $event_id, $this->mode );

			if ( ! is_object( $this->event ) ) {
				return $this->count_failed_event( $key );
			}

			$this->event_is_owned = false;
			$this->handle_event();

			if ( ! $this->event_is_owned ) {
				$this->track_handled_event( $key );
				return true;
			}

			// Retry acknowledgement without repeating local payment actions.
			// This is stored with the handled events, so it is not lost if the object cache is flushed.
			$this->track_pending_ack( $key );
		}

		if ( false === FrmSquareLiteConnectHelper::process_event( $event_id, $this->mode ) ) {
			return false;
		}

		$this->track_handled_event( $key );
		return true;
	}

	/**
	 * @param string $event_id
	 *
	 * @return bool
	 */
	private function last_attempt_to_process_event_is_too_recent( $event_id ) {
		$last_process_attempt = get_transient( 'frm_square_last_process_' . $event_id );
		return is_numeric( $last_process_attempt ) && $last_process_attempt > time() - 60;
	}

	/**
	 * @since 6.22
	 *
	 * @param string $event_id
	 *
	 * @return bool
	 */
	private function count_failed_event( $event_id ) {
		$transient_name  = 'frm_square_failed_event_' . $event_id;
		$transient       = get_transient( $transient_name );
		$failed_count    = is_int( $transient ) ? $transient + 1 : 1;
		$maximum_retries = 3;

		if ( $failed_count >= $maximum_retries ) {
			$this->track_handled_event( $event_id );
			return true;
		}

		set_transient( $transient_name, $failed_count, 4 * DAY_IN_SECONDS );
		return false;
	}

	/**
	 * Track an event to no longer process.
	 * This is called for successful events, events that belong to another site or environment,
	 * and failed events after a number of retries.
	 *
	 * @since 6.22
	 *
	 * @param string $event_id
	 *
	 * @return void
	 */
	private function track_handled_event( $event_id ) {
		$option              = $this->get_handled_events();
		$option[ $event_id ] = time();
		unset( $option[ self::get_pending_ack_key( $event_id ) ] );
		update_option( self::$events_to_skip_option_name, $option, false );
	}

	/**
	 * Track an event that was applied locally but not acknowledged yet.
	 * The next poll only retries the acknowledgement, so local payment actions do not run twice.
	 *
	 * @since x.x
	 *
	 * @param string $event_id The event key, including the mode.
	 *
	 * @return void
	 */
	private function track_pending_ack( $event_id ) {
		$option = $this->get_handled_events();
		$option[ self::get_pending_ack_key( $event_id ) ] = time();
		update_option( self::$events_to_skip_option_name, $option, false );
	}

	/**
	 * @since x.x
	 *
	 * @param string $event_id The event key, including the mode.
	 *
	 * @return string
	 */
	private static function get_pending_ack_key( $event_id ) {
		return 'pending_ack_' . $event_id;
	}

	/**
	 * Get the events to skip, keyed by event with the time each one was tracked.
	 * Events applied locally but not acknowledged yet are kept here too, under a pending_ack_ key.
	 * The Connect server only returns events from the last 4 days, then deletes them.
	 * Entries are only dropped once they are older than that window, so an event the server can
	 * still return is never fetched or handled again. A count limit could drop an event that is
	 * still pending, for example one that belongs to another site and is never acknowledged.
	 *
	 * @since x.x
	 *
	 * @return array<int|string, int>
	 */
	private function get_handled_events() {
		$option = get_option( self::$events_to_skip_option_name );

		if ( ! is_array( $option ) ) {
			return array();
		}

		$now     = time();
		$handled = array();
		// Keep entries a day longer than the 4 days the Connect server returns events for.
		$expired = $now - 5 * DAY_IN_SECONDS;

		foreach ( $option as $key => $value ) {
			if ( is_int( $key ) && is_string( $value ) ) {
				// Older versions stored a list of event IDs without the time they were tracked.
				$handled[ $value ] = $now;
			} elseif ( is_int( $value ) && $value > $expired ) {
				$handled[ $key ] = $value;
			}
		}

		return $handled;
	}

	/**
	 * @param FrmTransLiteDb $model The payment or subscription model.
	 * @param string         $id The ID referenced by the event.
	 * @param string         $field The ID column.
	 *
	 * @return object|null
	 */
	private function get_matching_record( $model, $id, $field ) {
		$record = $model->get_gateway_record( $id, $field, 'square', $this->mode );

		if ( $record ) {
			$this->event_is_owned = true;
		}

		return $record;
	}

	/**
	 * @return void
	 */
	private function handle_event() {
		switch ( $this->event->type ) {
			case 'payment.created':
				$payment_id = $this->event->data->id;

				if ( $this->get_matching_record( new FrmTransLitePayment(), $payment_id, 'receipt_id' ) ) {
					return;
				}

				$subscription = FrmSquareLiteConnectHelper::get_subscription_id_for_payment( $payment_id, $this->mode );

				if ( is_object( $subscription ) && isset( $subscription->id ) ) {
					$subscription_id = $subscription->id;
					$this->add_subscription_payment( $subscription_id );
				}
				break;
			case 'payment.updated':
				$payment_id  = $this->event->data->id;
				$frm_payment = new FrmTransLitePayment();
				$payment     = $this->get_matching_record( $frm_payment, $payment_id, 'receipt_id' );

				if ( $payment ) {
					$status = $this->event->data->object->payment->status;

					if ( 'COMPLETED' === $status && 'complete' !== $payment->status ) {
						$payment_values           = (array) $payment;
						$payment_values['status'] = 'complete';

						$frm_payment->update( $payment->id, $payment_values );

						FrmTransLiteActionsController::trigger_payment_status_change(
							array(
								'status'  => 'complete',
								'payment' => $payment,
							)
						);
					}

					return;
				}
				break;
			case 'subscription.updated':
				$subscription_id = $this->event->data->id;
				$frm_sub         = new FrmTransLiteSubscription();
				$sub             = $this->get_matching_record( $frm_sub, $subscription_id, 'sub_id' );

				if ( $sub ) {
					$status = $this->event->data->object->subscription->status;

					if ( 'DEACTIVATED' === $status ) {
						$status = 'canceled';
						FrmTransLiteSubscriptionsController::change_subscription_status(
							array(
								'status' => $status,
								'sub'    => $sub,
							)
						);
					}
				}
				break;
		}//end switch
	}

	/**
	 * Add a payment row for the payments table.
	 *
	 * @param string $subscription_id The Square ID for the current subscription.
	 *
	 * @return void
	 */
	private function add_subscription_payment( $subscription_id ) {
		$payment_id = $this->event->data->id;
		$frm_sub    = new FrmTransLiteSubscription();
		$sub        = $this->get_matching_record( $frm_sub, $subscription_id, 'sub_id' );

		if ( ! $sub ) {
			return;
		}

		$payment_object = $this->event->data->object->payment;

		if ( 'JPY' === $payment_object->amount_money->currency ) {
			// Japanese does not include the additional 2 digits.
			$amount = $payment_object->amount_money->amount;
		} else {
			$amount = number_format( (float) $payment_object->amount_money->amount / 100, 2 );
		}

		$begin_date   = gmdate( 'Y-m-d' );
		$expire_date  = '0000-00-00';
		$subscription = FrmSquareLiteConnectHelper::get_subscription( $sub->sub_id, $this->mode );

		if ( is_object( $subscription ) ) {
			if ( ! empty( $subscription->start_date ) ) {
				$begin_date = gmdate( 'Y-m-d', strtotime( $subscription->start_date ) );
			}

			if ( ! empty( $subscription->charged_through_date ) ) {
				$expire_date = gmdate( 'Y-m-d', strtotime( $subscription->charged_through_date ) );

				$frm_sub->update(
					$sub->id,
					array( 'next_bill_date' => gmdate( 'Y-m-d', strtotime( $expire_date ) ) )
				);
			}
		}

		$frm_payment = new FrmTransLitePayment();
		$frm_payment->create(
			array(
				'paysys'      => 'square',
				'amount'      => $amount,
				'status'      => 'authorized',
				'item_id'     => $sub->item_id,
				'action_id'   => $sub->action_id,
				'receipt_id'  => $payment_id,
				'sub_id'      => $sub->id,
				'test'        => 'test' === $this->mode ? 1 : 0,
				'begin_date'  => $begin_date,
				'expire_date' => $expire_date,
			)
		);
	}
}
