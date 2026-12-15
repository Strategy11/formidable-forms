<?php
if ( ! defined( 'ABSPATH' ) ) {
	die( 'You are not allowed to call this page directly.' );
}

class FrmStrpLiteAppHelper {

	/**
	 * @var FrmStrpLiteSettings|null
	 */
	private static $settings;

	/**
	 * @return string
	 */
	public static function plugin_path() {
		return FrmAppHelper::plugin_path() . '/stripe/';
	}

	/**
	 * @return string
	 */
	public static function plugin_folder() {
		return basename( self::plugin_path() );
	}

	/**
	 * @return string
	 */
	public static function plugin_url() {
		return FrmAppHelper::plugin_url() . '/stripe/';
	}

	/**
	 * @param string $function
	 * @param array  ...$params
	 *
	 * @return mixed
	 */
	public static function call_stripe_helper_class( $function, ...$params ) {
		if ( self::should_use_stripe_connect() && is_callable( "FrmStrpLiteConnectApiAdapter::$function" ) ) {
			return FrmStrpLiteConnectApiAdapter::$function( ...$params );
		}
		return false;
	}

	/**
	 * @return bool true if we're using connect (versus the legacy integration).
	 */
	public static function should_use_stripe_connect() {
		if ( ! class_exists( 'FrmStrpLiteConnectApiAdapter' ) ) {
			require __DIR__ . '/FrmStrpLiteConnectApiAdapter.php';
		}
		return FrmStrpLiteConnectApiAdapter::initialize_api();
	}

	/**
	 * @return bool true if either connect or the legacy integration is set up.
	 */
	public static function stripe_is_configured() {
		return self::call_stripe_helper_class( 'initialize_api' );
	}

	/**
	 * If test mode is running, save the id somewhere else
	 *
	 * @param string $mode 'auto', 'live', or 'test'.
	 *
	 * @return string
	 */
	public static function get_customer_id_meta_name( $mode = 'auto' ) {
		$meta_name     = '_frmstrp_customer_id';
		$resolved_mode = 'auto' === $mode ? self::active_mode() : $mode;

		if ( 'test' === $resolved_mode ) {
			$meta_name .= '_test';
		}

		return $meta_name;
	}

	/**
	 * @return FrmStrpLiteSettings
	 */
	public static function get_settings() {
		if ( ! isset( self::$settings ) ) {
			self::$settings = new FrmStrpLiteSettings();
		}
		return self::$settings;
	}

	/**
	 * @return string
	 *
	 * @psalm-return 'live'|'test'
	 */
	public static function active_mode() {
		$mode = self::get_settings()->settings->test_mode ? 'test' : 'live';

		/**
		 * Filter the Stripe mode for the current request.
		 *
		 * @since 7.0
		 *
		 * @param string $mode The configured Stripe mode.
		 */
		$filtered_mode = apply_filters( 'frm_strp_active_mode', $mode );

		return in_array( $filtered_mode, array( 'live', 'test' ), true ) ? $filtered_mode : $mode;
	}

	/**
	 * Get the Stripe modes to poll for unprocessed webhook events.
	 *
	 * Only the active mode is checked by default. The Test Mode add-on adds the
	 * other mode after a form preview has taken a payment with the opposite mode.
	 *
	 * @since 7.0
	 *
	 * @return string[]
	 */
	public static function get_event_lookup_modes() {
		$active_mode = self::active_mode();

		/**
		 * Filter the Stripe modes to poll for unprocessed webhook events.
		 *
		 * @since 7.0
		 *
		 * @param string[] $modes The modes to check, in order. Defaults to the active mode.
		 */
		$modes = apply_filters( 'frm_strp_lookup_modes', array( $active_mode ) );
		$modes = is_array( $modes ) ? array_values( array_unique( array_intersect( $modes, array( 'live', 'test' ) ) ) ) : array();

		return $modes ? $modes : array( $active_mode );
	}

	/**
	 * Get the Stripe mode a stored payment or subscription was made in.
	 * A record from before the test column existed uses the active mode.
	 *
	 * @since 7.2
	 *
	 * @param false|object $record A stored payment or subscription.
	 *
	 * @return string 'live' or 'test'.
	 */
	public static function get_mode_for_payment( $record ) {
		if ( $record && isset( $record->test ) ) {
			return $record->test ? 'test' : 'live';
		}

		return self::active_mode();
	}

	/**
	 * Look up an intent by id when its mode is not yet known. The Test Mode add-on
	 * may add a recent preview payment's mode through frm_strp_lookup_modes.
	 *
	 * @since 7.2
	 *
	 * @param string $intent_id       The payment or setup intent id.
	 * @param bool   $is_setup_intent True to look up a setup intent.
	 *
	 * @return false|object
	 */
	public static function get_intent_across_modes( $intent_id, $is_setup_intent = false ) {
		foreach ( self::get_event_lookup_modes() as $mode ) {
			$intent = self::get_intent_in_mode( $intent_id, $mode, $is_setup_intent );

			if ( is_object( $intent ) ) {
				return $intent;
			}
		}

		return false;
	}

	/**
	 * Look up an intent with a specific mode's credentials, whether or not that mode is the active one.
	 *
	 * The Connect adapter isn't autoloaded, and call_stripe_helper_class() only loads it after the active
	 * mode passes its connection check. A webhook event can come from the other mode, and a polling request
	 * may not have loaded the adapter yet, so load it here.
	 *
	 * @since 7.2
	 *
	 * @param string $intent_id       The payment or setup intent id.
	 * @param string $mode            'live' or 'test'.
	 * @param bool   $is_setup_intent True to look up a setup intent.
	 *
	 * @return false|object
	 */
	public static function get_intent_in_mode( $intent_id, $mode, $is_setup_intent = false ) {
		if ( ! class_exists( 'FrmStrpLiteConnectApiAdapter' ) ) {
			require __DIR__ . '/FrmStrpLiteConnectApiAdapter.php';
		}

		return $is_setup_intent ? FrmStrpLiteConnectApiAdapter::get_setup_intent( $intent_id, $mode ) : FrmStrpLiteConnectApiAdapter::get_intent( $intent_id, $mode );
	}

	/**
	 * Add education about Stripe fees.
	 *
	 * @param string             $content UTM Content for the admin upgrade link.
	 * @param array|false|string $gateway Gateway or list of gateways this applies to.
	 *
	 * @return void
	 */
	public static function fee_education( $content = 'tip', $gateway = false ) {
		if ( ! FrmAddonsController::payment_fees_apply( 'stripe' ) ) {
			return;
		}

		$classes = 'frm-light-tip show_stripe';

		if ( $gateway && ! array_intersect( (array) $gateway, array( 'stripe' ) ) ) {
			$classes .= ' frm_hidden';
		}

		FrmTipsHelper::show_tip(
			array(
				'link'  => array(
					'campaign' => 'stripe-fee',
					'content'  => $content,
				),
				'tip'   => 'Pay as you go pricing: 3% fee per-transaction + Stripe fees.',
				'call'  => __( 'Upgrade to save on fees.', 'formidable' ),
				'class' => $classes,
			),
			'p'
		);
	}

	/**
	 * Show a message to connect Stripe with link to settings.
	 *
	 * @return void
	 */
	public static function not_connected_warning() {
		// phpcs:disable Generic.WhiteSpace.ScopeIndent
		?>
		<div class="frm_warning_style">
			<span>
				<?php
				printf(
					/* translators: %1$s: Link HTML, %2$s: End link */
					esc_html__( 'Credit Cards will not work without connecting %1$sStripe%2$s, %3$sSquare%4$s, or %5$sPayPal%6$s first.', 'formidable' ),
					// %1$s
					'<a href="' . esc_url( admin_url( 'admin.php?page=formidable-settings&t=stripe_settings' ) ) . '" target="_blank">',
					// %2$s
					'</a>',
					// %3$s
					'<a href="' . esc_url( admin_url( 'admin.php?page=formidable-settings&t=square_settings' ) ) . '" target="_blank">',
					// %4$s
					'</a>',
					// %5$s
					'<a href="' . esc_url( admin_url( 'admin.php?page=formidable-settings&t=paypal_settings' ) ) . '" target="_blank">',
					// %6$s
					'</a>'
				);
				?>
			</span>
		</div>
		<?php
		// phpcs:enable Generic.WhiteSpace.ScopeIndent
	}

	/**
	 * Check a client secret from the request against the one Stripe has on the intent.
	 *
	 * The secret is what proves a request came from the payer, so it is compared in constant time.
	 *
	 * @since 7.2
	 *
	 * @param object $intent        A payment intent or setup intent returned by Stripe.
	 * @param mixed  $client_secret The client secret from the request.
	 *
	 * @return bool
	 */
	public static function client_secret_matches( $intent, $client_secret ) {
		if ( empty( $intent->client_secret ) || ! is_string( $intent->client_secret ) || ! is_string( $client_secret ) ) {
			return false;
		}

		return hash_equals( $intent->client_secret, $client_secret );
	}

	/**
	 * Check the amount due for an open PaymentIntent, or the amount collected for a succeeded one when Stripe sends it.
	 *
	 * @since 7.2
	 *
	 * @param object $payment The local payment row.
	 * @param object $intent  The PaymentIntent returned by Stripe.
	 *
	 * @return bool
	 */
	public static function validate_payment_intent_amount( $payment, $intent ) {
		$amount = $intent->amount ?? null;

		if ( 'succeeded' === ( $intent->status ?? '' ) && isset( $intent->amount_received ) ) {
			$amount = $intent->amount_received;
		}

		return self::validate_payment_amount( $payment, $amount, $intent->currency ?? '' );
	}

	/**
	 * Verify the Stripe amount against the submitted payment.
	 * On a mismatch, an open payment is marked failed so it cannot be completed later.
	 *
	 * @since 7.2
	 *
	 * @param object          $payment       The local payment row.
	 * @param int|string|null $stripe_amount The amount from Stripe in minor units.
	 * @param string          $currency_code The currency from Stripe, or an empty string when Stripe Connect left it out.
	 *
	 * @return bool
	 */
	public static function validate_payment_amount( $payment, $stripe_amount, $currency_code ) {
		if ( '' === $currency_code ) {
			// The Stripe Connect server does not pass the PaymentIntent currency through.
			$currency_code = FrmTransLiteAppHelper::get_action_setting( 'currency', array( 'payment' => $payment ) );
		}

		$currency = FrmCurrencyHelper::get_currency( $currency_code );
		// Loose like FrmTransLiteAppHelper::get_formatted_amount_for_currency(), so a custom currency
		// with '0' decimals is treated the same way when the amount is saved and when it is checked.
		$decimals        = empty( $currency['decimals'] ) ? 0 : 2;
		$expected_amount = (int) number_format( (float) $payment->amount, $decimals, '', '' );

		if ( is_numeric( $stripe_amount ) && $expected_amount === (int) $stripe_amount ) {
			return true;
		}

		if ( in_array( $payment->status, array( 'pending', 'processing', 'authorized' ), true ) ) {
			$frm_payment = new FrmTransLitePayment();
			$frm_payment->update( $payment->id, array( 'status' => 'failed' ) );
		}

		FrmTransLiteLog::log_message( 'Stripe amount mismatch', 'Payment ' . $payment->id . ' did not match the submitted amount.' );
		return false;
	}

	/**
	 * @deprecated 6.22
	 *
	 * @return bool
	 */
	public static function is_debug() {
		_deprecated_function( __METHOD__, '6.22' );
		return defined( 'WP_DEBUG' ) && WP_DEBUG;
	}
}
