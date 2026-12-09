<?php
if ( ! defined( 'ABSPATH' ) ) {
	die( 'You are not allowed to call this page directly.' );
}

/**
 * Handles shared Stripe subscription logic between FrmStrpLiteActionsController and FrmStrpLiteLinkController.
 *
 * @since 6.5, introduced in v3.0 of the Stripe add on.
 */
class FrmStrpLiteSubscriptionHelper {

	/**
	 * The most plans saved in the frm_strp_saved_plans option. A form with a free-text amount saves
	 * a plan for every distinct amount, so the oldest are dropped first. A dropped plan only costs
	 * one request to find it again.
	 *
	 * @since x.x
	 *
	 * @var int
	 */
	private static $max_saved_plans = 200;

	/**
	 * Prepare a charge object for a Stripe subscription.
	 *
	 * @since 6.5, introduced in v3.0 of the Stripe add on.
	 *
	 * @param object $subscription A Stripe Subscription object.
	 * @param string $amount
	 *
	 * @return stdClass
	 */
	public static function prepare_charge_object_for_subscription( $subscription, $amount ) {
		$charge_object                       = new stdClass();
		$charge_object->sub_id               = $subscription->id;
		$charge_object->id                   = null;
		$charge_object->paid                 = false;
		$charge_object->amount               = $amount;
		$charge_object->current_period_start = $subscription->current_period_start;
		$charge_object->current_period_end   = $subscription->current_period_end;
		return $charge_object;
	}

	/**
	 * Create a Formidable subscription object with the nested payments submodule.
	 *
	 * @since 6.5
	 *
	 * @param array $atts
	 *
	 * @return int|string Sub ID.
	 */
	public static function create_new_subscription( $atts ) {
		$atts['charge'] = (object) $atts['charge'];

		$new_values = array(
			'amount'         => FrmTransLiteAppHelper::get_formatted_amount_for_currency( $atts['charge']->amount, $atts['action'] ),
			'paysys'         => 'stripe',
			'item_id'        => $atts['entry']->id,
			'action_id'      => $atts['action']->ID,
			'sub_id'         => $atts['charge']->sub_id ?? '',
			'interval_count' => $atts['action']->post_content['interval_count'],
			'time_interval'  => $atts['action']->post_content['interval'],
			'status'         => 'active',
			'next_bill_date' => gmdate( 'Y-m-d' ),
			'test'           => 'test' === FrmStrpLiteAppHelper::active_mode() ? 1 : 0,
		);

		if ( ! empty( $atts['action']->post_content['payment_limit'] ) ) {
			$end_count = self::prepare_payment_limit(
				$atts['action']->post_content['payment_limit'],
				(int) $atts['entry']->form_id,
				(int) $atts['entry']->id
			);

			if ( is_int( $end_count ) ) {
				$new_values['end_count'] = $end_count;
			}
		}

		$frm_sub = new FrmTransLiteSubscription();
		return $frm_sub->create( $new_values );
	}

	/**
	 * Get a plan for Stripe subscription.
	 *
	 * @since 6.5, introduced in v3.0 of the Stripe add on.
	 *
	 * @param array $atts {
	 *    The plan details.
	 *
	 *    @type WP_Post $action
	 *    @type string  $amount
	 * }
	 *
	 * @return false|string Plan id.
	 */
	public static function get_plan_from_atts( $atts ) {
		$action                         = $atts['action'];
		$action->post_content['amount'] = $atts['amount'];
		return self::get_plan_for_action( $action );
	}

	/**
	 * @since 6.5
	 *
	 * @param stdClass|WP_Post $action The payment action, with its settings already parsed into post_content.
	 *
	 * @return false|string
	 */
	private static function get_plan_for_action( $action ) {
		// Imported actions, or ones saved before plan_id existed, may not have one.
		$plan_id = $action->post_content['plan_id'] ?? '';

		if ( $plan_id ) {
			return $plan_id;
		}

		// The amount is already in the smallest currency unit, so convert it back to a decimal amount.
		// A zero-decimal currency like JPY is left as it is.
		$amount                         = $action->post_content['amount'];
		$action->post_content['amount'] = FrmTransLiteAppHelper::get_formatted_amount_for_currency( $amount, $action );
		$plan_opts                      = self::prepare_plan_options( $action->post_content );
		return self::get_saved_or_new_plan_id( $plan_opts );
	}

	/**
	 * Get the Stripe plan for an amount that comes from the entry. A plan is only created the first
	 * time its settings are used, and its ID is saved so later subscriptions don't need another request.
	 *
	 * @since x.x
	 *
	 * @param array $plan_opts
	 *
	 * @return false|string
	 */
	private static function get_saved_or_new_plan_id( $plan_opts ) {
		$key   = FrmStrpLiteAppHelper::active_mode() . '_' . $plan_opts['id'];
		$plans = self::get_saved_plans();

		if ( ! empty( $plans[ $key ] ) ) {
			return $plans[ $key ];
		}

		$plan_id = self::maybe_create_plan( $plan_opts );

		if ( ! $plan_id ) {
			return false;
		}

		$plans[ $key ] = $plan_id;

		if ( count( $plans ) > self::$max_saved_plans ) {
			// Plans are saved in the order they were created, so this keeps the newest.
			$plans = array_slice( $plans, - self::$max_saved_plans, null, true );
		}

		update_option( 'frm_strp_saved_plans', $plans, false );

		return $plan_id;
	}

	/**
	 * @since x.x
	 *
	 * @return array Stripe plan IDs keyed by mode and the plan ID that was requested.
	 */
	private static function get_saved_plans() {
		$plans = get_option( 'frm_strp_saved_plans', array() );
		return is_array( $plans ) ? $plans : array();
	}

	/**
	 * A saved plan can go missing, like when it's deleted in Stripe or another account is connected.
	 * Forget it so the next request creates it again.
	 *
	 * @since x.x
	 *
	 * @param string $plan_id
	 *
	 * @return void
	 */
	private static function forget_saved_plan( $plan_id ) {
		$plans = self::get_saved_plans();
		$key   = array_search( $plan_id, $plans, true );

		if ( false === $key ) {
			return;
		}

		unset( $plans[ $key ] );
		update_option( 'frm_strp_saved_plans', $plans, false );
	}

	/**
	 * @since 6.5
	 *
	 * @param array $settings
	 *
	 * @return array
	 */
	public static function prepare_plan_options( $settings ) {
		$amount              = FrmStrpLiteActionsController::prepare_amount( $settings['amount'], $settings );
		$default_description = FrmTransLiteAppHelper::get_formatted_amount_for_currency( $amount, (object) array( 'post_content' => $settings ) ) . '/' . $settings['interval'];
		$plan_opts           = array(
			'amount'         => $amount,
			'interval'       => $settings['interval'],
			'interval_count' => $settings['interval_count'],
			'currency'       => $settings['currency'],
			'name'           => ! empty( $settings['description'] ) ? $settings['description'] : $default_description,
		);

		if ( ! empty( $settings['trial_interval_count'] ) ) {
			$plan_opts['trial_period_days'] = self::get_trial_with_default( $settings['trial_interval_count'] );
		}

		$plan_opts['id'] = FrmStrpLiteActionsController::create_plan_id( $settings );

		return $plan_opts;
	}

	/**
	 * @since 3.0 This was moved from FrmStrpLiteActionsController.
	 *
	 * @param array $plan
	 *
	 * @return mixed
	 */
	public static function maybe_create_plan( $plan ) {
		return FrmStrpLiteAppHelper::call_stripe_helper_class( 'maybe_create_plan', $plan );
	}

	/**
	 * Since the trial period can come from an entry, use a default value
	 * when creating the plan. This is overridden when the subscription
	 * is created.
	 *
	 * @since 6.5
	 *
	 * @param mixed $trial
	 *
	 * @return int
	 */
	private static function get_trial_with_default( $trial ) {
		if ( ! is_numeric( $trial ) ) {
			// Use 0 as this is only ever overwritten when it is non-zero.
			$trial = 0;
		}
		return absint( $trial );
	}

	/**
	 * If a subscription fails because the plan does not exist, create the plan and try again.
	 *
	 * @since 6.5.1
	 *
	 * @param false|object|string $subscription
	 * @param array               $charge_data
	 * @param WP_Post             $action
	 * @param int                 $amount
	 *
	 * @return false|object|string
	 */
	public static function maybe_create_missing_plan_and_create_subscription( $subscription, $charge_data, $action, $amount ) {
		if ( ! is_string( $subscription ) || ! self::is_missing_plan_error( $subscription ) ) {
			// Only retry when Stripe reports a missing plan or price.
			return $subscription;
		}

		// The full error message looks like "No such plan: '_399_1month_usd".
		if ( ! empty( $charge_data['plan'] ) ) {
			self::forget_saved_plan( $charge_data['plan'] );
		}

		$action->post_content['plan_id'] = '';
		$charge_data['plan']             = self::get_plan_from_atts( compact( 'action', 'amount' ) );
		return FrmStrpLiteAppHelper::call_stripe_helper_class( 'create_subscription', $charge_data );
	}

	/**
	 * When this is filtered and returns false, the subscription will be canceled immediately instead.
	 *
	 * @since 6.8
	 *
	 * @return bool
	 */
	public static function should_cancel_at_period_end() {
		/**
		 * @param bool $cancel_at_period_end
		 */
		return (bool) apply_filters( 'frm_stripe_cancel_subscription_at_period_end', true );
	}

	/**
	 * Get an end_count value to use for our subscription.
	 *
	 * @since 6.11
	 *
	 * @param string $payment_limit The raw payment value string. It is not empty.
	 * @param int    $form_id       Required for processing shortcodes.
	 * @param int    $entry_id      Required for processing shortcodes.
	 *
	 * @return int|WP_Error
	 */
	public static function prepare_payment_limit( $payment_limit, $form_id, $entry_id ) {
		if ( is_numeric( $payment_limit ) ) {
			return (int) $payment_limit;
		}

		if ( ! str_contains( $payment_limit, '[' ) ) {
			return self::get_invalid_payment_limit_error( $payment_limit );
		}

		$payment_limit = FrmTransLiteAppHelper::process_shortcodes(
			array(
				'value' => $payment_limit,
				'form'  => $form_id,
				'entry' => $entry_id,
			)
		);

		if ( ! is_numeric( $payment_limit ) ) {
			return self::get_invalid_payment_limit_error( $payment_limit );
		}

		return (int) $payment_limit;
	}

	/**
	 * @since 6.11
	 *
	 * @param string $payment_limit
	 *
	 * @return WP_Error
	 */
	private static function get_invalid_payment_limit_error( $payment_limit ) {
		return new WP_Error(
			'invalid_payment_limit',
			/* translators: %s: Invalid payment limit value title */
			sprintf( __( 'Invalid payment limit value %s', 'formidable' ), $payment_limit )
		);
	}

	/**
	 * Check whether a Stripe error string means the plan used to create a subscription does not
	 * exist yet.
	 *
	 * Stripe's error used to always read "No such plan: '...'". Newer API versions describe the
	 * same missing legacy Plan as "No such price: '...'" instead, even though the request used the
	 * `plan` parameter, so both forms have to be recognized.
	 *
	 * @since 7.0
	 *
	 * @param string $message
	 *
	 * @return bool
	 */
	private static function is_missing_plan_error( $message ) {
		return str_starts_with( $message, 'No such plan: ' ) || str_starts_with( $message, 'No such price: ' );
	}
}
