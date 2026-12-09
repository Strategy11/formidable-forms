<?php
if ( ! defined( 'ABSPATH' ) ) {
	die( 'You are not allowed to call this page directly.' );
}

/**
 * The majority of Stripe Connect logic lies in FrmStrpLiteConnectHelper
 * The purpose of this Adapter is to mirror FrmStrpApiHelper's interface
 */
class FrmStrpLiteConnectApiAdapter {

	/**
	 * Payment and setup intents already retrieved during this request, keyed by intent ID.
	 * One submission can check the same intent from several places, and every check is a request
	 * to the Connect server. An intent is forgotten as soon as this request changes it.
	 *
	 * @since x.x
	 *
	 * @var array<string, object>
	 */
	private static $intents = array();

	/**
	 * @return bool
	 */
	public static function initialize_api() {
		return FrmStrpLiteConnectHelper::stripe_connect_is_setup();
	}

	/**
	 * @since x.x Added the $mode parameter.
	 *
	 * @param string $sub_id
	 * @param string $mode   'auto', 'live', or 'test'.
	 *
	 * @return bool
	 */
	public static function cancel_subscription( $sub_id, $mode = 'auto' ) {
		if ( ! FrmTransLiteSubscription::current_user_can_cancel( $sub_id, 'stripe' ) ) {
			return false;
		}

		if ( FrmAppHelper::current_user_can( 'frm_edit_entries' ) || current_user_can( 'administrator' ) ) {
			$customer_id = false;
		} else {
			$customer = self::get_customer_by_id( get_current_user_id(), $mode );

			if ( ! is_object( $customer ) ) {
				return false;
			}

			$customer_id = $customer->id;
		}

		return FrmStrpLiteConnectHelper::cancel_subscription( $sub_id, $customer_id, $mode );
	}

	/**
	 * Cancel a subscription without checking that it belongs to the current user.
	 * Use this when there is no logged in user, like when a webhook event is processed.
	 * The customer check in self::cancel_subscription would always fail there because the current user ID is 0.
	 *
	 * @since 6.35
	 *
	 * @param string $sub_id
	 * @param string $mode   'auto', 'live', or 'test'.
	 *
	 * @return bool
	 */
	public static function cancel_subscription_without_customer_check( $sub_id, $mode = 'auto' ) {
		return FrmStrpLiteConnectHelper::cancel_subscription( $sub_id, false, $mode );
	}

	/**
	 * @since x.x Added the $mode parameter.
	 *
	 * @param string $payment_id
	 * @param string $mode       'auto', 'live', or 'test'.
	 *
	 * @return bool
	 */
	public static function refund_payment( $payment_id, $mode = 'auto' ) {
		// The payment ID may be a charge ID, so the intent it belongs to isn't known.
		self::forget_intents();
		return FrmStrpLiteConnectHelper::refund_payment( $payment_id, $mode );
	}

	/**
	 * Get the payment intent from Stripe
	 *
	 * @since x.x Added the $mode parameter.
	 *
	 * @param string $payment_id
	 * @param string $mode       'auto', 'live', or 'test'.
	 *
	 * @return mixed
	 */
	public static function get_intent( $payment_id, $mode = 'auto' ) {
		if ( ! isset( self::$intents[ $payment_id ] ) ) {
			$intent = FrmStrpLiteConnectHelper::get_intent( $payment_id, $mode );

			if ( ! is_object( $intent ) ) {
				return $intent;
			}

			self::$intents[ $payment_id ] = $intent;
		}

		return self::$intents[ $payment_id ];
	}

	/**
	 * @return array
	 */
	public static function get_customer_subscriptions() {
		return FrmStrpLiteConnectHelper::get_customer_subscriptions();
	}

	/**
	 * @since x.x Added the $mode parameter.
	 *
	 * @param array  $options
	 * @param string $mode    'auto', 'live', or 'test'.
	 *
	 * @return object|string
	 */
	public static function get_customer( $options = array(), $mode = 'auto' ) {
		$user_id                   = ! empty( $options['user_id'] ) ? $options['user_id'] : get_current_user_id();
		$meta_name                 = FrmStrpLiteAppHelper::get_customer_id_meta_name( $mode );
		$customer_id_error_message = '';

		if ( $user_id ) {
			$customer_id = get_user_meta( $user_id, $meta_name, true );

			if ( ! isset( $options['email'] ) ) {
				$user_info = get_userdata( $user_id );

				if ( ! empty( $user_info->user_email ) ) {
					$options['email'] = $user_info->user_email;
				}
			}

			if ( $customer_id ) {
				$options['customer_id'] = $customer_id;
			}
		}

		if ( isset( $options['user_id'] ) ) {
			unset( $options['user_id'] );
		}

		$a_customer_id_value_was_previously_set = ! empty( $customer_id );
		$customer_id                            = FrmStrpLiteConnectHelper::get_customer_id( $options, $mode );

		if ( $customer_id ) {
			$customer_id_is_actually_an_error_message = ! str_contains( $customer_id, 'cus_' );

			if ( $customer_id_is_actually_an_error_message ) {
				$customer_id_error_message = $customer_id;
				$customer_id               = false;
			}
		}

		if ( ! $customer_id ) {
			if ( $a_customer_id_value_was_previously_set ) {
				delete_user_meta( $user_id, $meta_name );
			}

			if ( $customer_id_error_message ) {
				return $customer_id_error_message;
			}

			return __( 'Unable to retrieve customer through Stripe Connect.', 'formidable' );
		}

		if ( $user_id ) {
			update_user_meta( $user_id, $meta_name, $customer_id );
		}

		return self::create_decoy_customer( $customer_id );
	}

	/**
	 * @param string $customer_id
	 *
	 * @return object
	 */
	private static function create_decoy_customer( $customer_id ) {
		$decoy_object       = new stdClass();
		$decoy_object->id   = $customer_id;
		$decoy_object->type = 'customer';
		return $decoy_object;
	}

	/**
	 * @since x.x Added the $mode parameter.
	 *
	 * @param int    $user_id
	 * @param string $mode    'auto', 'live', or 'test'.
	 *
	 * @return mixed
	 */
	public static function get_customer_by_id( $user_id, $mode = 'auto' ) {
		$meta_name   = FrmStrpLiteAppHelper::get_customer_id_meta_name( $mode );
		$customer_id = get_user_meta( $user_id, $meta_name, true );

		if ( ! $customer_id ) {
			return false;
		}

		if ( ! FrmStrpLiteConnectHelper::validate_customer( $customer_id, $mode ) ) {
			delete_user_meta( $user_id, $meta_name );
			return false;
		}

		return self::create_decoy_customer( $customer_id );
	}

	/**
	 * @since x.x Added the $mode parameter.
	 *
	 * @param string $event_id
	 * @param string $mode     'auto', 'live', or 'test'.
	 *
	 * @return mixed
	 */
	public static function get_event( $event_id, $mode = 'auto' ) {
		return FrmStrpLiteConnectHelper::get_event( $event_id, $mode );
	}

	/**
	 * @since x.x Added the $mode parameter.
	 *
	 * @param array  $plan
	 * @param string $mode 'auto', 'live', or 'test'.
	 *
	 * @return mixed
	 */
	public static function maybe_create_plan( $plan, $mode = 'auto' ) {
		return FrmStrpLiteConnectHelper::maybe_create_plan( $plan, $mode );
	}

	/**
	 * @since x.x Added the $mode parameter.
	 *
	 * @param array  $new_charge
	 * @param string $mode       'auto', 'live', or 'test'.
	 *
	 * @return false|object|string
	 */
	public static function create_subscription( $new_charge, $mode = 'auto' ) {
		return FrmStrpLiteConnectHelper::create_subscription( $new_charge, $mode );
	}

	/**
	 * @since x.x Added the $mode parameter.
	 *
	 * @param array  $new_charge
	 * @param string $mode       'auto', 'live', or 'test'.
	 *
	 * @return mixed
	 */
	public static function create_intent( $new_charge, $mode = 'auto' ) {
		return FrmStrpLiteConnectHelper::create_intent( $new_charge, $mode );
	}

	/**
	 * @param string $intent_id
	 * @param array  $data
	 * @param string $mode      'auto', 'live', or 'test'.
	 *
	 * @return mixed
	 */
	public static function update_intent( $intent_id, $data, $mode = 'auto' ) {
		self::forget_intent( $intent_id );
		return FrmStrpLiteConnectHelper::update_intent( $intent_id, $data, $mode );
	}

	/**
	 * Create a setup intent for a Stripe link recurring payment.
	 * This is called when a form is loaded.
	 *
	 * @since 6.5, introduced in v3.0 of the Stripe add on.
	 * @since x.x Added the $mode parameter.
	 *
	 * @param string      $customer_id Customer ID beginning with cus_.
	 * @param array|false $payment_method_types If false the types will defaults to array( 'card', 'link' ).
	 * @param string      $mode                 'auto', 'live', or 'test'.
	 *
	 * @return false|object|string
	 */
	public static function create_setup_intent( $customer_id, $payment_method_types = false, $mode = 'auto' ) {
		return FrmStrpLiteConnectHelper::create_setup_intent( $customer_id, $payment_method_types, $mode );
	}

	/**
	 * Get a setup intent (used for Stripe link recurring payments).
	 *
	 * @since 6.5, introduced in v3.0 of the Stripe add on.
	 * @since x.x Added the $mode parameter.
	 *
	 * @param string $setup_id
	 * @param string $mode     'auto', 'live', or 'test'.
	 *
	 * @return false|object|string
	 */
	public static function get_setup_intent( $setup_id, $mode = 'auto' ) {
		if ( ! isset( self::$intents[ $setup_id ] ) ) {
			$setup_intent = FrmStrpLiteConnectHelper::get_setup_intent( $setup_id, $mode );

			if ( ! is_object( $setup_intent ) ) {
				return $setup_intent;
			}

			self::$intents[ $setup_id ] = $setup_intent;
		}

		return self::$intents[ $setup_id ];
	}

	/**
	 * Drop an intent retrieved earlier in this request, so the next lookup gets its new state.
	 *
	 * @since x.x
	 *
	 * @param string $intent_id The payment or setup intent ID.
	 *
	 * @return void
	 */
	private static function forget_intent( $intent_id ) {
		unset( self::$intents[ $intent_id ] );
	}

	/**
	 * Drop every intent retrieved earlier in this request. Use this when a change can't be tied to
	 * one intent ID, or before work that needs the current state from Stripe, like each webhook event.
	 *
	 * @since x.x
	 *
	 * @return void
	 */
	public static function forget_intents() {
		self::$intents = array();
	}
}
