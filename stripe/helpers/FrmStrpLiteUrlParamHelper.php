<?php
if ( ! defined( 'ABSPATH' ) ) {
	die( 'You are not allowed to call this page directly.' );
}

/**
 * Check, verify, and store URL param details.
 * This is used for 3D Secure and Stripe Link.
 *
 * @since 6.5.1
 */
class FrmStrpLiteUrlParamHelper {

	/**
	 * Each set of details includes an entry object, a payment object, and an intent object.
	 * A form's value is false when the URL params don't have valid details for it.
	 *
	 * @var array
	 */
	private static $details_by_form_id = array();

	/**
	 * Get some associated payment objects based on the URL param data.
	 * This includes the intent, the entry, and the payments table model instance.
	 *
	 * @param int|string $form_id
	 *
	 * @return array|false
	 */
	public static function get_details_for_form( $form_id ) {
		if ( ! isset( self::$details_by_form_id[ $form_id ] ) ) {
			self::set_details_for_form( (int) $form_id );
		}
		return self::$details_by_form_id[ $form_id ] ?? false;
	}

	/**
	 * Check the URL params for Stripe intent details.
	 * These params are used in 3D secure as well as Stripe Link.
	 *
	 * The params include:
	 * - The ID of the payment intent or setup intent.
	 * - The ID of the entry.
	 * - The client secret which is used to verify the intent.
	 * - The charge ID (if applicable)
	 *
	 * @since 6.5.1
	 *
	 * @param int|string $form_id
	 *
	 * @return void
	 */
	private static function set_details_for_form( $form_id ) {
		// Remember a failed check too, so the intent isn't requested again every time this form is checked.
		self::$details_by_form_id[ $form_id ] = false;

		$intent_id       = FrmAppHelper::simple_get( 'payment_intent' );
		$is_setup_intent = false;

		if ( ! $intent_id ) {
			$intent_id       = FrmAppHelper::simple_get( 'setup_intent' );
			$is_setup_intent = true;

			if ( ! $intent_id ) {
				return;
			}
		}

		$intent_function_name = $is_setup_intent ? 'get_setup_intent' : 'get_intent';
		$intent               = FrmStrpLiteAppHelper::call_stripe_helper_class( $intent_function_name, $intent_id );

		if ( ! $intent || ! self::verify_client_secret( $intent, $is_setup_intent ) ) {
			return;
		}

		$payment = self::get_payment_for_return( $intent, FrmAppHelper::simple_get( 'charge' ) );

		if ( ! is_object( $payment ) ) {
			return;
		}

		$entry = FrmEntry::getOne( $payment->item_id, true );

		if ( ! is_object( $entry ) || (int) $entry->form_id !== $form_id ) {
			return;
		}

		self::$details_by_form_id[ $form_id ] = array(
			'entry'   => $entry,
			'intent'  => $intent,
			'payment' => $payment,
		);
	}

	/**
	 * Look up a Stripe Link charge only when it belongs to the verified intent.
	 *
	 * @since x.x
	 *
	 * @param object $intent    The verified Stripe intent.
	 * @param string $charge_id The charge ID from the return URL.
	 *
	 * @return object|null
	 */
	private static function get_payment_for_return( $intent, $charge_id ) {
		$payments = new FrmTransLitePayment();

		if ( $charge_id && self::charge_belongs_to_intent( $charge_id, $intent ) ) {
			$payment = $payments->get_one_by( $charge_id, 'receipt_id' );

			if ( is_object( $payment ) ) {
				return $payment;
			}
		}

		// 3D Secure payments use the intent ID.
		return $payments->get_one_by( $intent->id, 'receipt_id' );
	}

	/**
	 * Sign a charge ID together with the intent it was made for.
	 * The signature goes in the return URL, so the charge param cannot be swapped for another payment's ID.
	 *
	 * @since x.x
	 *
	 * @param string $intent_id The ID of the payment intent or setup intent.
	 * @param string $charge_id The ID of the charge.
	 *
	 * @return string
	 */
	public static function get_charge_signature( $intent_id, $charge_id ) {
		return wp_hash( 'frm_strp_charge|' . $intent_id . '|' . $charge_id );
	}

	/**
	 * Check that the charge in the URL was made for the verified intent.
	 * Knowing the client secret of one intent must not give access to the payment of another.
	 *
	 * @since x.x
	 *
	 * @param string $charge_id The charge ID from the URL.
	 * @param object $intent    The verified payment intent or setup intent.
	 *
	 * @return bool
	 */
	private static function charge_belongs_to_intent( $charge_id, $intent ) {
		if ( ! is_string( $charge_id ) || empty( $intent->id ) ) {
			return false;
		}

		$intent_charge_ids = array();

		if ( ! empty( $intent->latest_charge ) ) {
			$intent_charge_ids[] = is_object( $intent->latest_charge ) ? ( $intent->latest_charge->id ?? '' ) : $intent->latest_charge;
		}

		if ( ! empty( $intent->charges->data ) && is_array( $intent->charges->data ) ) {
			foreach ( $intent->charges->data as $charge ) {
				$intent_charge_ids[] = $charge->id ?? '';
			}
		}

		if ( in_array( $charge_id, $intent_charge_ids, true ) ) {
			return true;
		}

		// A setup intent does not list the charge of the subscription it started, so the return URL is signed.
		$signature = FrmAppHelper::simple_get( 'charge_sig' );

		return is_string( $signature ) && hash_equals( self::get_charge_signature( $intent->id, $charge_id ), $signature );
	}

	/**
	 * Check the client secret in the URL, verify it matches the Stripe object and isn't being manipulated.
	 *
	 * @since 6.5.1
	 *
	 * @param object $intent
	 * @param bool   $is_setup_intent
	 *
	 * @return bool True if the client secret is set and valid.
	 */
	private static function verify_client_secret( $intent, $is_setup_intent ) {
		$client_secret_param = $is_setup_intent ? 'setup_intent_client_secret' : 'payment_intent_client_secret';
		$client_secret       = FrmAppHelper::simple_get( $client_secret_param );
		return FrmStrpLiteAppHelper::client_secret_matches( $intent, $client_secret );
	}
}
