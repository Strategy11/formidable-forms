<?php

/**
 * @group stripe
 *
 * @covers FrmTransLiteAppHelper
 */
#[\PHPUnit\Framework\Attributes\Group( 'stripe' )]
#[\PHPUnit\Framework\Attributes\CoversClass( FrmTransLiteAppHelper::class )]
class test_FrmTransLiteAppHelper extends FrmUnitTest {

	/**
	 * Only one request can claim a status change, so the payment actions run once.
	 *
	 * @covers FrmTransLiteAppHelper::claim_payment_status_change
	 */
	public function test_claim_payment_status_change() {
		( new FrmTransLiteDb() )->upgrade();

		$frm_payment = new FrmTransLitePayment();
		$payment_id  = $frm_payment->create(
			array(
				'amount'     => '10.00',
				'paysys'     => 'stripe',
				'receipt_id' => 'pi_claim',
				'status'     => 'pending',
			)
		);

		$from = array( 'pending', 'failed' );

		$this->assertFalse( FrmTransLiteAppHelper::claim_payment_status_change( $payment_id, 'complete', array( 'failed' ) ), 'Another status should not be claimed.' );
		$this->assertTrue( FrmTransLiteAppHelper::claim_payment_status_change( $payment_id, 'complete', $from ) );
		$this->assertFalse( FrmTransLiteAppHelper::claim_payment_status_change( $payment_id, 'complete', $from ), 'A second request should not claim it again.' );
		$this->assertFalse( FrmTransLiteAppHelper::claim_payment_status_change( $payment_id, 'complete' ), 'A payment already in the new status should not be claimed.' );
		$this->assertTrue( FrmTransLiteAppHelper::claim_payment_status_change( $payment_id, 'refunded' ) );
		$this->assertSame( 'refunded', $frm_payment->get_one( $payment_id )->status );
	}

	/**
	 * @covers FrmTransLiteAppHelper::get_api_helper_class_for_gateway
	 */
	public function test_get_api_helper_class_for_gateway() {
		$gateways = function ( $gateways ) {
			$gateways['strp_fixture']    = array( 'class' => 'StrpLite' );
			$gateways['missing_fixture'] = array( 'class' => 'MissingGatewayFixture' );
			return $gateways;
		};
		add_filter( 'frm_payment_gateways', $gateways );

		$this->assertSame( 'FrmStrpLiteApiHelper', FrmTransLiteAppHelper::get_api_helper_class_for_gateway( 'strp_fixture' ) );
		$this->assertSame( '', FrmTransLiteAppHelper::get_api_helper_class_for_gateway( 'missing_fixture' ), 'A class that does not exist should not be returned.' );
		$this->assertSame( '', FrmTransLiteAppHelper::get_api_helper_class_for_gateway( 'unknown_fixture' ) );

		remove_filter( 'frm_payment_gateways', $gateways );
	}

	/**
	 * Pro hooks other payment settings into the same action, so only Pro's address callback
	 * should stop Lite from rendering its own address settings.
	 */
	public function test_pro_renders_address_setting() {
		$hook     = 'frm_test_payment_settings_after_customer_info';
		$callback = 'FrmProStrpLiteController::render_paypal_shipping_billing';

		$this->assertFalse( FrmTransLiteAppHelper::pro_renders_address_setting( $hook, $callback ) );

		add_action( $hook, 'FrmProTransLiteController::render_after_payment_settings', 20 );
		$this->assertFalse( FrmTransLiteAppHelper::pro_renders_address_setting( $hook, $callback ) );

		add_action( $hook, $callback );
		$this->assertTrue( FrmTransLiteAppHelper::pro_renders_address_setting( $hook, $callback ) );

		remove_all_actions( $hook );
	}

	public function test_get_user_id_for_current_payment_uses_the_logged_in_user() {
		$this->set_current_user_to_1();
		$this->assertSame( get_current_user_id(), FrmTransLiteAppHelper::get_user_id_for_current_payment() );

		$this->use_frm_role( 'loggedout' );
		$this->assertSame( 0, FrmTransLiteAppHelper::get_user_id_for_current_payment() );
	}

	/**
	 * An add on should be able to claim the payment for a user who isn't logged in yet.
	 *
	 * @see FrmTransLiteAppHelper::get_user_id_for_current_payment
	 */
	public function test_frm_payment_user_id_filter() {
		$this->use_frm_role( 'loggedout' );

		add_filter( 'frm_payment_user_id', array( $this, 'return_registered_user_id' ) );
		$this->assertSame( 7, FrmTransLiteAppHelper::get_user_id_for_current_payment() );
		remove_filter( 'frm_payment_user_id', array( $this, 'return_registered_user_id' ) );

		// A negative or non numeric value should never reach the payment.
		add_filter( 'frm_payment_user_id', array( $this, 'return_invalid_user_id' ) );
		$this->assertSame( 0, FrmTransLiteAppHelper::get_user_id_for_current_payment() );
		remove_filter( 'frm_payment_user_id', array( $this, 'return_invalid_user_id' ) );

		// The filter shouldn't be able to take a payment away from the user who is logged in.
		$this->set_current_user_to_1();
		add_filter( 'frm_payment_user_id', array( $this, 'return_registered_user_id' ) );
		$this->assertSame( get_current_user_id(), FrmTransLiteAppHelper::get_user_id_for_current_payment() );
		remove_filter( 'frm_payment_user_id', array( $this, 'return_registered_user_id' ) );
	}

	/**
	 * Stands in for the Registration add on, which claims the payment for the user it just created.
	 *
	 * @param int $user_id The logged in user, or 0 for a guest.
	 *
	 * @return int
	 */
	public function return_registered_user_id( $user_id ) {
		return $user_id ? $user_id : 7;
	}

	/**
	 * @param int $user_id The logged in user, or 0 for a guest.
	 *
	 * @return string
	 */
	public function return_invalid_user_id( $user_id ) {
		return 'not-a-user';
	}

	/**
	 * A gateway is connected per mode, so the state has to be read per mode as well.
	 *
	 * @see FrmTransLiteAppHelper::get_gateway_connection_state
	 */
	public function test_get_gateway_connection_state_reads_each_mode_separately() {
		$this->connect_gateway( 'square', 'test' );

		$this->assertSame( 'connected', FrmTransLiteAppHelper::get_gateway_connection_state( 'square', 'test' ) );
		$this->assertSame( 'disconnected', FrmTransLiteAppHelper::get_gateway_connection_state( 'square', 'live' ) );
	}

	/**
	 * Stripe saves an account id before onboarding finishes, so those two steps are different states.
	 * The account status request is the thing that finishes onboarding, so 'incomplete' must not be
	 * treated the same as 'disconnected' or that request would never be sent.
	 *
	 * @see FrmTransLiteAppHelper::get_gateway_connection_state
	 */
	public function test_get_gateway_connection_state_separates_an_unfinished_stripe_connection() {
		$this->assertSame( 'disconnected', FrmTransLiteAppHelper::get_gateway_connection_state( 'stripe', 'live' ) );

		update_option( 'frm_strp_connect_account_id_live', 'acct_123', false );
		$this->assertSame( 'incomplete', FrmTransLiteAppHelper::get_gateway_connection_state( 'stripe', 'live' ) );

		update_option( 'frm_strp_connect_details_submitted_live', true, false );
		$this->assertSame( 'connected', FrmTransLiteAppHelper::get_gateway_connection_state( 'stripe', 'live' ) );
	}

	/**
	 * An unknown gateway must not be reported as broken, or an add on gateway would be blocked
	 * from taking payments by a check that knows nothing about it.
	 *
	 * @see FrmTransLiteAppHelper::get_gateway_connection_state
	 */
	public function test_get_gateway_connection_state_allows_an_unknown_gateway() {
		$this->assertSame( 'connected', FrmTransLiteAppHelper::get_gateway_connection_state( 'authorize_net', 'live' ) );
	}

	public function test_get_gateway_connection_error_is_empty_when_connected() {
		$this->connect_gateway( 'paypal', 'live' );
		$this->assertSame( '', FrmTransLiteAppHelper::get_gateway_connection_error( 'paypal', 'live' ) );
	}

	/**
	 * Connecting test mode and then switching to live is the most common reason a payment stops
	 * working, and the API error for it says nothing about the mode. The message has to.
	 *
	 * @see FrmTransLiteAppHelper::get_gateway_connection_error
	 */
	public function test_get_gateway_connection_error_names_the_mode_that_is_connected() {
		$this->connect_gateway( 'square', 'test' );

		$error = FrmTransLiteAppHelper::get_gateway_connection_error( 'square', 'live' );

		$this->assertStringContainsString( 'set to live mode', $error );
		$this->assertStringContainsString( 'only connected in test mode', $error );
	}

	public function test_get_gateway_connection_error_when_no_mode_is_connected() {
		$error = FrmTransLiteAppHelper::get_gateway_connection_error( 'square', 'live' );

		$this->assertStringContainsString( 'Square is not connected', $error );
		$this->assertStringNotContainsString( 'test mode', $error );
	}

	/**
	 * Only a user who can open the settings page should be told to go there.
	 *
	 * @see FrmTransLiteAppHelper::get_gateway_connection_error
	 */
	public function test_get_gateway_connection_error_only_points_admins_at_the_settings() {
		$this->set_current_user_to_1();
		$this->assertStringContainsString( 'Global Settings', FrmTransLiteAppHelper::get_gateway_connection_error( 'square', 'live' ) );

		$this->use_frm_role( 'loggedout' );
		$this->assertStringNotContainsString( 'Global Settings', FrmTransLiteAppHelper::get_gateway_connection_error( 'square', 'live' ) );
	}

	/**
	 * Save the credentials that mark a gateway as connected in one mode.
	 *
	 * @param string $gateway 'stripe', 'square', or 'paypal'.
	 * @param string $mode    'test' or 'live'.
	 *
	 * @return void
	 */
	private function connect_gateway( $gateway, $mode ) {
		if ( 'stripe' === $gateway ) {
			update_option( 'frm_strp_connect_account_id_' . $mode, 'acct_123', false );
			update_option( 'frm_strp_connect_details_submitted_' . $mode, true, false );
			return;
		}

		$prefix = 'square' === $gateway ? 'frm_square_connect' : 'frm_paypal_connect';
		update_option( $prefix . '_merchant_id_' . $mode, 'merchant_123', false );
	}
}
