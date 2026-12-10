<?php
if ( ! defined( 'ABSPATH' ) ) {
	die( 'You are not allowed to call this page directly.' );
}

/**
 * @since 6.5, introduced in v3.0 of the Stripe add on.
 */
class FrmStrpLiteLinkController {

	/**
	 * Process the form input and call handle_one_time_stripe_link_return_url if all of the required data is being submitted.
	 *
	 * @since 6.5, introduced in v3.0 of the Stripe add on.
	 *
	 * @return void
	 */
	public static function handle_return_url() {
		$intent_id     = FrmAppHelper::simple_get( 'payment_intent' );
		$client_secret = FrmAppHelper::simple_get( 'payment_intent_client_secret' );
		$status        = FrmAppHelper::simple_get( 'redirect_status' );

		/**
		 * "succeeded" is used for cards and Link.
		 * "pending" happens for bank redirect types (iDEAL, Bancontact, SOFORT).
		 * No redirect status is valid as well (for Affirm payments).
		 */
		if ( $intent_id && $client_secret && in_array( $status, array( 'pending', 'succeeded', 'failed', '' ), true ) ) {
			self::handle_one_time_stripe_link_return_url( $intent_id, $client_secret );
			die();
		}

		$setup_id      = FrmAppHelper::simple_get( 'setup_intent' );
		$client_secret = FrmAppHelper::simple_get( 'setup_intent_client_secret' );

		if ( $setup_id && $client_secret && in_array( $status, array( 'succeeded', 'failed' ), true ) ) {
			self::handle_recurring_stripe_link_return_url( $setup_id, $client_secret );
			die();
		}

		wp_die();
	}

	/**
	 * Redirect the user after they return to the return URL based on the status of the payment intent information passed with the request.
	 * This will redirect and get handled by FrmStrpLiteAuth::maybe_show_message or possibly by redirected if there is a success URL set.
	 * If the setup intent is completed, the payment will be changed from pending as well.
	 *
	 * @since 6.5, introduced in v3.0 of the Stripe add on.
	 *
	 * @param string $intent_id
	 * @param string $client_secret
	 *
	 * @return void
	 */
	private static function handle_one_time_stripe_link_return_url( $intent_id, $client_secret ) {
		$redirect_helper = new FrmStrpLiteLinkRedirectHelper( $intent_id, $client_secret );
		$frm_payment     = new FrmTransLitePayment();
		$payment         = self::get_payment_for_intent( $intent_id );

		if ( ! $payment ) {
			$redirect_helper->handle_error( 'no_payment_record' );
			die();
		}

		self::use_payment_mode( $payment );

		$intent = FrmStrpLiteAppHelper::call_stripe_helper_class( 'get_intent', $intent_id );

		if ( ! is_object( $intent ) ) {
			$redirect_helper->handle_error( 'intent_does_not_exist' );
			die();
		}

		if ( $client_secret !== $intent->client_secret ) {
			// Do an extra check against the client secret so the request isn't as easy to spoof.
			$redirect_helper->handle_error( 'unable_to_verify' );
			die();
		}

		$entry = FrmEntry::getOne( $payment->item_id );

		if ( ! $entry ) {
			$redirect_helper->handle_error( 'no_entry_found' );
			die();
		}

		$redirect_helper->set_entry_id( $entry->id );

		$action = self::get_action_for_payment( $payment, $entry );

		if ( ! $action ) {
			$redirect_helper->handle_error( 'no_stripe_link_action' );
			die();
		}

		$currency        = FrmTransLiteAppHelper::get_action_setting( 'currency', array( 'payment' => $payment ) );
		$currency        = FrmCurrencyHelper::get_currency( $currency );
		$actual_amount   = (int) $intent->amount;
		$expected_amount = round( (float) $payment->amount, 2 );

		if ( 0 !== $currency['decimals'] ) {
			// Convert 10 to 1000 for example for Stripe.
			// But avoid for this a 0-decimal currency like JPY.
			$expected_amount *= 100;
		}

		$expected_amount = (int) round( $expected_amount );

		if ( $expected_amount !== $actual_amount ) {
			$redirect_helper->handle_error( 'amount_mismatch' );
			die();
		}

		if ( ! in_array( $intent->status, array( 'requires_capture', 'succeeded' ), true ) ) {
			if ( 'processing' === $intent->status ) {
				FrmTransLitePaymentsController::change_payment_status( $payment, 'processing' );
				$redirect_helper->handle_success( $entry, '' );
				die();
			}

			FrmTransLitePaymentsController::change_payment_status( $payment, 'failed' );

			$error_code     = $intent->last_payment_error->code ?? '';
			$payment_failed = 'requires_payment_method' === $intent->status && 'payment_intent_authentication_failure' === $error_code;
			$error_type     = $payment_failed ? 'payment_failed' : 'did_not_complete';

			$redirect_helper->handle_error( $error_type );
			die();
		}

		$status             = 'succeeded' === $intent->status ? 'complete' : 'authorized';
		$new_payment_values = array();

		if ( 'complete' === $status ) {
			$charge                           = reset( $intent->charges->data );
			$new_payment_values['receipt_id'] = $charge->id;
		}

		self::maybe_update_intent( $intent, $action, $entry );

		// Change the status in one conditional query, so when a webhook handles the same payment at
		// the same time only one of the two requests runs the triggers. A payment that is already
		// complete, authorized or refunded is left alone, so loading this URL again does nothing.
		$status_changed = FrmTransLiteAppHelper::claim_payment_status_change( $payment->id, $status, array( 'pending', 'processing', 'failed' ) );

		if ( $new_payment_values ) {
			$frm_payment->update( $payment->id, $new_payment_values );
		}

		if ( $status_changed ) {
			FrmTransLiteActionsController::trigger_payment_status_change( compact( 'status', 'payment' ) );
		}

		$redirect_helper->handle_success( $entry, isset( $charge ) ? $charge->id : '' );
		die();
	}

	/**
	 * Get the payment row a returning intent belongs to.
	 *
	 * A retry can reuse an intent, so more than one row may hold the same receipt id. The newest one
	 * is the attempt being returned to. Rows created in the same second are told apart by their id,
	 * which FrmTransLiteDb::get_one_by() does not do.
	 *
	 * @since 7.2
	 *
	 * @param string $intent_id A payment intent or setup intent id.
	 *
	 * @return object|null
	 */
	private static function get_payment_for_intent( $intent_id ) {
		global $wpdb;

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
		return $wpdb->get_row(
			$wpdb->prepare(
				'SELECT * FROM %i WHERE receipt_id = %s ORDER BY created_at DESC, id DESC LIMIT 1',
				$wpdb->prefix . 'frm_payments',
				$intent_id
			)
		);
	}

	/**
	 * Use the Stripe mode a payment was made in for the rest of a return URL request.
	 *
	 * The return URL does not carry the form preview state, so a payment made while the
	 * Test Mode add-on overrides the mode would otherwise be looked up with the site's
	 * configured mode, and Stripe would report that the intent does not exist.
	 *
	 * @since 7.0
	 *
	 * @param object $payment The payment row for the intent being returned to.
	 *
	 * @return void
	 */
	private static function use_payment_mode( $payment ) {
		$mode = ! empty( $payment->test ) ? 'test' : 'live';

		add_filter(
			'frm_strp_active_mode',
			function () use ( $mode ) {
				return $mode;
			},
			99
		);
	}

	/**
	 * Try to add the description to a Stripe link payment after it was confirmed.
	 *
	 * @param object           $intent
	 * @param stdClass|WP_Post $action
	 * @param stdClass         $entry
	 *
	 * @return void
	 */
	private static function maybe_update_intent( $intent, $action, $entry ) {
		self::maybe_update_intent_description( $intent->id, $action, $entry );
	}

	/**
	 * Handle return URL for a stripe link recurring payment which uses setup intents.
	 * This will redirect and get handled by FrmStrpLiteAuth::maybe_show_message or possibly by redirected if there is a success URL set.
	 * If the setup intent is completed, the subscription will be created as well.
	 *
	 * @since 6.5, introduced in v3.0 of the Stripe add on.
	 *
	 * @param string $setup_id
	 * @param string $client_secret
	 *
	 * @return void
	 */
	private static function handle_recurring_stripe_link_return_url( $setup_id, $client_secret ) {
		$redirect_helper = new FrmStrpLiteLinkRedirectHelper( $setup_id, $client_secret );
		$frm_payment     = new FrmTransLitePayment();
		$payment         = self::get_payment_for_intent( $setup_id );

		if ( ! is_object( $payment ) ) {
			$redirect_helper->handle_error( 'no_payment_record' );
			die();
		}

		self::use_payment_mode( $payment );

		// Verify the setup intent.
		$setup_intent = FrmStrpLiteAppHelper::call_stripe_helper_class( 'get_setup_intent', $setup_id );

		if ( ! is_object( $setup_intent ) ) {
			$redirect_helper->handle_error( 'intent_does_not_exist' );
			die();
		}

		// Verify the client secret.
		if ( $setup_intent->client_secret !== $client_secret ) {
			$redirect_helper->handle_error( 'unable_to_verify' );
			die();
		}

		// Verify the entry.
		$entry = FrmEntry::getOne( $payment->item_id );

		if ( ! is_object( $entry ) ) {
			$redirect_helper->handle_error( 'no_entry_found' );
			die();
		}

		$redirect_helper->set_entry_id( $entry->id );

		self::maybe_stop_repeated_recurring_return( $payment, $entry, $redirect_helper );

		// Verify it's an action with Stripe link enabled.
		$action = self::get_action_for_payment( $payment, $entry );

		if ( ! is_object( $action ) ) {
			$redirect_helper->handle_error( 'no_stripe_link_action' );
			die();
		}

		$customer_id       = $setup_intent->customer;
		$payment_method_id = self::get_link_payment_method( $setup_intent );

		if ( ! $payment_method_id ) {
			FrmTransLitePaymentsController::change_payment_status( $payment, 'failed' );
			$redirect_helper->handle_error( 'did_not_complete' );
			die();
		}

		if ( 'succeeded' !== $setup_intent->status ) {
			// Check this before the subscription is created, so a setup that did not go through
			// never starts billing.
			FrmTransLitePaymentsController::change_payment_status( $payment, 'failed' );
			$redirect_helper->handle_error( 'payment_failed' );
			die();
		}

		// The plan helper expects the amount in the smallest currency unit, which is the decimal amount for JPY.
		$settings   = FrmStrpLiteFormIntentHelper::get_action_settings( $action );
		$amount     = FrmStrpLiteActionsController::prepare_amount( $payment->amount, array( 'currency' => $settings['currency'] ) );
		$new_charge = array(
			'customer'               => $customer_id,
			'default_payment_method' => $payment_method_id,
			'plan'                   => FrmStrpLiteSubscriptionHelper::get_plan_from_atts(
				array(
					'action' => $action,
					'amount' => $amount,
				)
			),
			'expand'                 => array( 'latest_invoice.charge' ),
		);

		if ( ! FrmStrpLitePaymentTypeHandler::should_use_automatic_payment_methods( $action ) ) {
			$new_charge['payment_settings'] = array(
				'payment_method_types' => FrmStrpLitePaymentTypeHandler::get_payment_method_types( $action ),
			);
		}

		$atts = array(
			'action' => $action,
			'entry'  => $entry,
		);

		$trial_end = FrmStrpLiteActionsController::get_trial_end_time( $atts );

		if ( $trial_end ) {
			$new_charge['trial_end'] = $trial_end;
		}

		self::claim_recurring_payment( $payment, $entry, $redirect_helper );

		$subscription = FrmStrpLiteAppHelper::call_stripe_helper_class( 'create_subscription', $new_charge );
		$subscription = FrmStrpLiteSubscriptionHelper::maybe_create_missing_plan_and_create_subscription( $subscription, $new_charge, $action, $amount );

		if ( ! is_object( $subscription ) ) {
			// Release the claim, so the payer can load the return URL again.
			FrmTransLiteAppHelper::claim_payment_status_change( $payment->id, 'pending', array( 'processing' ) );
			$redirect_helper->handle_error( 'create_subscription_failed' );
			die();
		}

		$customer_has_been_charged = ! empty( $subscription->latest_invoice->charge );
		$atts['charge']            = FrmStrpLiteSubscriptionHelper::prepare_charge_object_for_subscription( $subscription, $amount );
		$new_payment_values        = (array) $payment;

		if ( $customer_has_been_charged ) {
			$charge                           = $subscription->latest_invoice->charge;
			$new_payment_values['receipt_id'] = $charge->id;

			if ( 'failed' === $charge->status ) {
				FrmTransLitePaymentsController::change_payment_status( $payment, 'failed' );

				$new_payment_values['receipt_id'] = $charge->id;
				$frm_payment->update( $payment->id, $new_payment_values );

				$redirect_helper->handle_error( 'payment_failed', $charge->id );
			}

			$new_payment_values['status'] = 'pending' === $charge->status ? 'processing' : 'complete';

			$new_payment_values['expire_date'] = '0000-00-00';

			foreach ( $subscription->latest_invoice->lines->data as $line ) {
				$new_payment_values['expire_date'] = gmdate( 'Y-m-d', $line->period->end );
			}
		} elseif ( $trial_end ) {
			$new_payment_values['amount']      = 0;
			$new_payment_values['begin_date']  = gmdate( 'Y-m-d', time() );
			$new_payment_values['expire_date'] = gmdate( 'Y-m-d', $trial_end );
		}//end if

		$new_payment_values['sub_id'] = FrmStrpLiteSubscriptionHelper::create_new_subscription( $atts );

		$frm_payment->update( $payment->id, $new_payment_values );

		if ( $customer_has_been_charged ) {
			// Set the payment to complete.
			$status = 'complete';
			FrmTransLiteActionsController::trigger_payment_status_change( compact( 'status', 'payment' ) );

			// Update the next billing date.
			$next_bill_date = gmdate( 'Y-m-d' );

			foreach ( $subscription->latest_invoice->lines->data as $line ) {
				$next_bill_date = gmdate( 'Y-m-d', $line->period->end );
			}

			$frm_sub = new FrmTransLiteSubscription();
			$frm_sub->update(
				$new_payment_values['sub_id'],
				array( 'next_bill_date' => $next_bill_date )
			);
		}

		$redirect_helper->handle_success( $entry, isset( $charge ) ? $charge->id : '' );
		die();
	}

	/**
	 * Stop a recurring return URL that was already handled, so loading it again never creates a
	 * second subscription.
	 *
	 * This reads the payment loaded at the start of the request, so two requests at the same time
	 * can both pass it. The claim made just before the subscription is created stops the second one.
	 *
	 * @since 7.2
	 *
	 * @param object                        $payment
	 * @param stdClass                      $entry
	 * @param FrmStrpLiteLinkRedirectHelper $redirect_helper
	 *
	 * @return void
	 */
	private static function maybe_stop_repeated_recurring_return( $payment, $entry, $redirect_helper ) {
		if ( ! empty( $payment->sub_id ) ) {
			// The subscription was already created by an earlier visit to this URL.
			$redirect_helper->handle_success( $entry, '' );
			die();
		}

		if ( 'pending' !== $payment->status ) {
			$redirect_helper->handle_error( 'did_not_complete' );
			die();
		}
	}

	/**
	 * Claim a recurring payment in one conditional query before its subscription is created.
	 *
	 * When the return URL is loaded twice at once, both requests pass
	 * maybe_stop_repeated_recurring_return(), but only one of them can move the payment out of
	 * pending, so only one creates a subscription.
	 *
	 * @since 7.2
	 *
	 * @param object                        $payment
	 * @param stdClass                      $entry
	 * @param FrmStrpLiteLinkRedirectHelper $redirect_helper
	 *
	 * @return void
	 */
	private static function claim_recurring_payment( $payment, $entry, $redirect_helper ) {
		if ( ! FrmTransLiteAppHelper::claim_payment_status_change( $payment->id, 'processing', array( 'pending' ) ) ) {
			// Another request is creating the subscription.
			$redirect_helper->handle_success( $entry, '' );
			die();
		}
	}

	/**
	 * Check for a link payment method associated with a customer for a Stripe link recurring payment/subscription.
	 * This gets created on Stripe's end after confirmSetup is called client-side in the Stripe add on.
	 * This is required in order to associate a payment method with the subscription that gets created.
	 *
	 * @since 6.5, introduced in v3.0 of the Stripe add on.
	 *
	 * @param object $setup_intent
	 *
	 * @return false|string
	 */
	private static function get_link_payment_method( $setup_intent ) {
		if ( is_object( $setup_intent->latest_attempt ) && ! empty( $setup_intent->latest_attempt->payment_method_details ) ) {
			$payment_method_details = $setup_intent->latest_attempt->payment_method_details;

			foreach ( array( 'ideal', 'sofort', 'bancontact' ) as $payment_method_type ) {
				if ( ! empty( $payment_method_details->$payment_method_type ) ) {
					return $payment_method_details->$payment_method_type->generated_sepa_debit;
				}
			}
		}

		if ( ! empty( $setup_intent->payment_method ) ) {
			return $setup_intent->payment_method;
		}

		return false;
	}

	/**
	 * Create a pending Stripe link payment on entry creation.
	 * Stripe link uses confirmPayment with a return URL which gets called after this.
	 * The payment is then updated from pending status later in another request, either when the return URL is loaded or with a webhook.
	 *
	 * @since 6.5, introduced in v3.0 of the Stripe add on.
	 *
	 * @param array $atts {
	 *     The details needs to create a payment.
	 *
	 *     @type stdClass $form
	 *     @type stdClass $entry
	 *     @type WP_Post  $action
	 *     @type string   $amount
	 *     @type object   $customer
	 * }
	 *
	 * @return bool True on success, false on failure.
	 */
	public static function create_pending_stripe_link_payment( $atts ) {
		if ( empty( $atts['form'] ) || empty( $atts['entry'] ) || empty( $atts['action'] ) || ! isset( $atts['amount'] ) || empty( $atts['customer'] ) ) {
			return false;
		}

		$form      = $atts['form'];
		$action    = $atts['action'];
		$entry     = $atts['entry'];
		$intent    = false;
		$intent_id = self::verify_intent( $form->id, $action, $atts['setup_intent'] ?? false, (int) $entry->id, $intent );

		if ( ! $intent_id ) {
			return false;
		}

		$is_setup_intent = str_starts_with( $intent_id, 'seti_' );
		$amount          = $atts['amount'];
		$customer        = $atts['customer'];

		if ( ! $is_setup_intent ) {
			$new_values = self::get_intent_changes( $intent, $amount, $customer->id );

			// Update the amount and set the customer before confirming the payment.
			if ( $new_values && ! FrmStrpLiteAppHelper::call_stripe_helper_class( 'update_intent', $intent_id, $new_values ) ) {
				return false;
			}
		}

		FrmStrpLiteAuth::add_temporary_referer_meta( (int) $entry->id );

		$frm_payment = new FrmTransLitePayment();
		$payment_id  = $frm_payment->create(
			array(
				'paysys'     => 'stripe',
				'amount'     => FrmTransLiteAppHelper::get_formatted_amount_for_currency( $amount, $action ),
				'status'     => 'pending',
				'item_id'    => $entry->id,
				'action_id'  => $action->ID,
				'receipt_id' => $intent_id,
				'sub_id'     => '',
				'test'       => 'test' === FrmStrpLiteAppHelper::active_mode() ? 1 : 0,
			)
		);

		return (bool) $payment_id;
	}

	/**
	 * Get the values a payment intent needs before it is confirmed.
	 *
	 * Stripe won't move a payment intent to a different customer once one is set. A guest gets a
	 * new customer on every submission, so a retry after a declined card would otherwise fail on
	 * the customer the first attempt set. Keep that customer, and only update the amount.
	 *
	 * @since 7.2
	 *
	 * @param false|object $intent      The payment intent verify_intent() retrieved.
	 * @param int|string   $amount      The amount in the smallest currency unit.
	 * @param string       $customer_id
	 *
	 * @return array Empty when the intent already has the amount and a customer.
	 */
	private static function get_intent_changes( $intent, $amount, $customer_id ) {
		$has_customer = is_object( $intent ) && ! empty( $intent->customer );
		$new_values   = array();

		// Stripe returns the amount as an int, and the amount from the form may be a string.
		if ( ! is_object( $intent ) || ! isset( $intent->amount ) || (int) $intent->amount !== (int) $amount ) {
			$new_values['amount'] = $amount;
		}

		if ( ! $has_customer ) {
			$new_values['customer'] = $customer_id;
		}

		return $new_values;
	}

	/**
	 * Verify a payment intent or setup intent client secret is in the POST data and is valid.
	 *
	 * @since 6.5, introduced in v3.0 of the Stripe add on.
	 * @since 7.0 Picks the posted intent that belongs to the running action instead of the first one.
	 * @since 7.2 Takes the entry id, and leaves a pending payment for that same entry alone.
	 * @since 7.2 Takes $verified_intent, which is set to the intent that passed verification.
	 *
	 * @param int|string   $form_id
	 * @param WP_Post      $action          The payment action being verified.
	 * @param false|object $setup_intent    A SetupIntent already retrieved in this request.
	 * @param int          $entry_id        The entry the payment is being created for.
	 * @param false|object $verified_intent Set to the verified intent, so it doesn't need to be retrieved again.
	 *
	 * @return false|string String intent id on success, False if intent is missing or cannot be verified.
	 */
	private static function verify_intent( $form_id, $action, $setup_intent = false, $entry_id = 0, &$verified_intent = false ) {
		$client_secrets = FrmAppHelper::get_post_param( 'frmintent' . $form_id, array(), 'sanitize_text_field' );

		if ( ! $client_secrets ) {
			return false;
		}

		$client_secret = FrmStrpLiteFormIntentHelper::find_posted_client_secret( $client_secrets, $action );

		if ( ! $client_secret ) {
			return false;
		}

		$intent_id       = FrmStrpLiteFormIntentHelper::get_intent_id( $client_secret );
		$is_setup_intent = FrmStrpLiteFormIntentHelper::SETUP_TYPE === FrmStrpLiteFormIntentHelper::get_intent_type_for_id( $intent_id );

		if ( $is_setup_intent && is_object( $setup_intent ) && $setup_intent->id === $intent_id ) {
			$intent = $setup_intent;
		} else {
			$method = $is_setup_intent ? 'get_setup_intent' : 'get_intent';
			$intent = FrmStrpLiteAppHelper::call_stripe_helper_class( $method, $intent_id );
		}

		if ( ! $intent || $intent->client_secret !== $client_secret || ! self::intent_matches_form_action( $intent, $action ) ) {
			return false;
		}

		if ( self::intent_already_charged( $intent ) ) {
			return false;
		}

		// The caller only uses this when an intent id is returned.
		$verified_intent = $intent;
		$payment         = self::get_payment_for_intent( $intent_id );

		if ( ! $payment || 'failed' === $payment->status ) {
			return $intent_id;
		}

		if ( 'pending' !== $payment->status ) {
			// A payment for this intent already went through, so it should not be reused.
			return false;
		}

		if ( $entry_id && (int) $payment->item_id === $entry_id ) {
			// Another action already set this intent up for this same entry. Taking it over would
			// re-price the intent and leave the first payment marked failed.
			return false;
		}

		// An earlier attempt with this intent didn't go through, most likely a card decline
		// that never redirected back to mark the payment failed. Update it instead of leaving
		// it pending forever and blocking every retry that reuses the same intent.
		$frm_payment = new FrmTransLitePayment();
		$frm_payment->update( $payment->id, array( 'status' => 'failed' ) );

		return $intent_id;
	}

	/**
	 * Check if an intent matches a form action.
	 *
	 * @since 6.29
	 * @since 7.2 Also matches an action listed in the metadata of a shared intent.
	 *
	 * @param object  $intent
	 * @param WP_Post $action
	 *
	 * @return bool
	 */
	private static function intent_matches_form_action( $intent, $action ) {
		return FrmStrpLiteFormIntentHelper::intent_matches_action( $intent, $action );
	}

	/**
	 * Flag a form with the frm_stripe_link_form class so it is identifiable when initializing in JavaScript.
	 *
	 * @since 6.5, introduced in v3.0 of the Stripe add on.
	 *
	 * @param stdClass $form
	 *
	 * @return void
	 */
	public static function add_form_classes( $form ) {
		if ( false === FrmStrpLiteActionsController::get_stripe_link_action( $form->id ) ) {
			return;
		}

		echo ' frm_stripe_link_form ';
	}

	/**
	 * We need to force AJAX submit with Stripe link to avoid the page reloading before confirmPayment is called after entry creation.
	 *
	 * @since 6.5, introduced in v3.0 of the Stripe add on.
	 *
	 * @param mixed $form
	 *
	 * @return mixed
	 */
	public static function force_ajax_submit_for_stripe_link( $form ) {
		if ( ! is_object( $form ) ) {
			return $form;
		}

		if ( ! empty( $form->options['ajax_submit'] ) ) {
			// AJAX is already on so we can exit early.
			return $form;
		}

		if ( FrmAppHelper::is_admin() ) {
			// Admin pages like the entries list load form objects without submitting them with Stripe link.
			// Skip the payment action query there. AJAX requests still pass through.
			return $form;
		}

		if ( false !== FrmStrpLiteActionsController::get_stripe_link_action( $form->id ) ) {
			$form->options['ajax_submit'] = '1';
		}

		return $form;
	}

	/**
	 * Get the action a returning payment belongs to.
	 *
	 * Use the recorded action when available. Older rows or deleted actions fall back to the form action.
	 *
	 * @since 7.0
	 *
	 * @param object   $payment
	 * @param stdClass $entry
	 *
	 * @return false|WP_Post
	 */
	private static function get_action_for_payment( $payment, $entry ) {
		$action = FrmStrpLiteActionsController::get_action_for_payment( $payment );

		if ( $action ) {
			return $action;
		}

		return FrmStrpLiteActionsController::get_stripe_link_action( $entry->form_id );
	}

	/**
	 * Check if an intent already has a charge that succeeded or is in progress.
	 *
	 * A form now reuses one intent across a failed attempt and a retry, so a failed charge from an
	 * earlier attempt can still be listed in the intent's charges. The intent's own status says
	 * whether money has actually moved, so check that instead of whether any charge exists at all.
	 *
	 * @since 7.0
	 *
	 * @param object $intent
	 *
	 * @return bool
	 */
	private static function intent_already_charged( $intent ) {
		return in_array( $intent->status, array( 'succeeded', 'requires_capture', 'processing' ), true );
	}

	/**
	 * Try to add the description to a Stripe link payment after it was confirmed.
	 * The intent is created when the form loads, before there is an entry to read shortcode values from,
	 * so the description can only be filled in once the payment is confirmed.
	 *
	 * @since 7.0
	 *
	 * @param string           $intent_id
	 * @param stdClass|WP_Post $action
	 * @param stdClass         $entry
	 * @param string           $mode      'auto', 'live', or 'test'.
	 *
	 * @return bool True if Stripe accepted the new description.
	 */
	public static function maybe_update_intent_description( $intent_id, $action, $entry, $mode = 'auto' ) {
		if ( empty( $action->post_content['description'] ) ) {
			return false;
		}

		$shortcode_atts = array(
			'entry' => $entry,
			'form'  => $entry->form_id,
			'value' => $action->post_content['description'],
		);
		$new_values     = array( 'description' => FrmTransLiteAppHelper::process_shortcodes( $shortcode_atts ) );

		return true === FrmStrpLiteAppHelper::call_stripe_helper_class( 'update_intent', $intent_id, $new_values, $mode );
	}
}
