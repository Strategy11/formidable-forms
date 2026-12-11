<?php
if ( ! defined( 'ABSPATH' ) ) {
	die( 'You are not allowed to call this page directly.' );
}

/**
 * This file exists for backward compatibility with the Payments Submodule.
 * Without these functions the Authorize.Net add on will trigger fatal errors.
 */
class FrmStrpLiteApiHelper {

	/**
	 * The payments submodule calls this function.
	 * This function exists so payments can be refunded when Authorize.Net is active.
	 *
	 * @since 7.2 Added the $args parameter. Refunds in the mode the payment was made in.
	 *
	 * @param int|string $payment_id The Stripe charge or payment intent id.
	 * @param array      $args       Includes 'payment', the payment row being refunded, when the payments submodule passes it.
	 *
	 * @return bool
	 */
	public static function refund_payment( $payment_id, $args = array() ) {
		if ( ! class_exists( 'FrmStrpLiteConnectApiAdapter' ) ) {
			require __DIR__ . '/FrmStrpLiteConnectApiAdapter.php';
		}

		$mode = ! empty( $args['payment'] ) ? FrmStrpLiteAppHelper::get_mode_for_payment( $args['payment'] ) : 'auto';

		return FrmStrpLiteConnectApiAdapter::refund_payment( $payment_id, $mode );
	}

	/**
	 * The payments submodule calls this function.
	 * This function exists so subscriptions can be cancelled when Authorize.Net is active.
	 *
	 * @param string $sub_id
	 *
	 * @return bool
	 */
	public static function cancel_subscription( $sub_id ) {
		if ( ! class_exists( 'FrmStrpLiteConnectApiAdapter' ) ) {
			require __DIR__ . '/FrmStrpLiteConnectApiAdapter.php';
		}

		$subscription = ( new FrmTransLiteSubscription() )->get_one_by( $sub_id, 'sub_id' );
		$mode         = $subscription ? FrmStrpLiteAppHelper::get_mode_for_payment( $subscription ) : 'auto';

		return FrmStrpLiteConnectApiAdapter::cancel_subscription( $sub_id, $mode );
	}
}
