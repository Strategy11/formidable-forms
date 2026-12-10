<?php

/**
 * @group stripe
 *
 * @covers FrmStrpLiteAppHelper
 */
#[\PHPUnit\Framework\Attributes\Group( 'stripe' )]
#[\PHPUnit\Framework\Attributes\CoversClass( FrmStrpLiteAppHelper::class )]
class test_FrmStrpLiteAppHelper extends FrmUnitTest {

	public function tearDown(): void {
		remove_all_filters( 'frm_strp_active_mode' );
		remove_all_filters( 'frm_strp_lookup_modes' );
		parent::tearDown();
	}

	/**
	 * A stored payment uses the mode it was made in. A record without a test column uses the active mode.
	 *
	 * @covers FrmStrpLiteAppHelper::get_mode_for_payment
	 */
	public function test_get_mode_for_payment() {
		add_filter(
			'frm_strp_active_mode',
			function () {
				return 'live';
			}
		);

		$this->assertSame( 'test', FrmStrpLiteAppHelper::get_mode_for_payment( (object) array( 'test' => '1' ) ) );
		$this->assertSame( 'live', FrmStrpLiteAppHelper::get_mode_for_payment( (object) array( 'test' => '0' ) ) );
		$this->assertSame( 'live', FrmStrpLiteAppHelper::get_mode_for_payment( (object) array( 'id' => 1 ) ) );
		$this->assertSame( 'live', FrmStrpLiteAppHelper::get_mode_for_payment( false ) );
	}

	/**
	 * @covers FrmStrpLiteAppHelper::active_mode
	 */
	public function test_active_mode() {
		$configured_mode = FrmStrpLiteAppHelper::get_settings()->settings->test_mode ? 'test' : 'live';
		$other_mode      = 'test' === $configured_mode ? 'live' : 'test';

		$this->assertSame( $configured_mode, FrmStrpLiteAppHelper::active_mode() );

		add_filter(
			'frm_strp_active_mode',
			function () use ( $other_mode ) {
				return $other_mode;
			}
		);
		$this->assertSame( $other_mode, FrmStrpLiteAppHelper::active_mode(), 'A filtered mode should be used.' );

		remove_all_filters( 'frm_strp_active_mode' );
		add_filter(
			'frm_strp_active_mode',
			function () {
				return 'sandbox';
			}
		);
		$this->assertSame( $configured_mode, FrmStrpLiteAppHelper::active_mode(), 'An invalid filtered mode should fall back to the configured mode.' );
	}

	/**
	 * @covers FrmStrpLiteAppHelper::get_event_lookup_modes
	 */
	public function test_get_event_lookup_modes() {
		add_filter(
			'frm_strp_active_mode',
			function () {
				return 'live';
			}
		);

		$this->assertSame( array( 'live' ), FrmStrpLiteAppHelper::get_event_lookup_modes() );

		$this->assert_lookup_modes_for_filter( array( 'live', 'test' ), array( 'live', 'test' ), 'Both modes should be polled when the filter adds one.' );
		$this->assert_lookup_modes_for_filter(
			array( 'test', 'bogus', 'test', 'live' ),
			array( 'test', 'live' ),
			'Invalid and duplicate modes should be dropped, keeping the filter order.'
		);
		$this->assert_lookup_modes_for_filter( array(), array( 'live' ), 'An empty list should fall back to the active mode.' );
		$this->assert_lookup_modes_for_filter( 'test', array( 'live' ), 'A non-array value should fall back to the active mode.' );
	}

	/**
	 * @param mixed  $filtered The value the lookup modes filter returns.
	 * @param array  $expected The expected modes.
	 * @param string $message  The assertion message.
	 *
	 * @return void
	 */
	/**
	 * Only a client secret that matches the intent's own is accepted.
	 *
	 * @covers FrmStrpLiteAppHelper::client_secret_matches
	 */
	public function test_client_secret_matches() {
		$intent = (object) array( 'client_secret' => 'pi_123_secret_abc' );

		$this->assertTrue( FrmStrpLiteAppHelper::client_secret_matches( $intent, 'pi_123_secret_abc' ) );
		$this->assertFalse( FrmStrpLiteAppHelper::client_secret_matches( $intent, 'pi_123_secret_xyz' ), 'A different secret should not match.' );
		$this->assertFalse( FrmStrpLiteAppHelper::client_secret_matches( $intent, array( 'pi_123_secret_abc' ) ), 'A non-string secret should not match.' );
		$this->assertFalse( FrmStrpLiteAppHelper::client_secret_matches( (object) array( 'client_secret' => '' ), '' ), 'Empty secrets should never match.' );
		$this->assertFalse( FrmStrpLiteAppHelper::client_secret_matches( (object) array(), 'pi_123_secret_abc' ), 'An intent without a secret should not match.' );
	}

	/**
	 * The Stripe amount, in the smallest currency unit, must equal the submitted payment amount.
	 *
	 * @covers FrmStrpLiteAppHelper::validate_payment_amount
	 */
	public function test_validate_payment_amount() {
		$payment = (object) array(
			'id'     => 0,
			'amount' => '10.50',
			'status' => 'complete',
		);

		$this->assertTrue( FrmStrpLiteAppHelper::validate_payment_amount( $payment, 1050, 'usd' ) );
		$this->assertTrue( FrmStrpLiteAppHelper::validate_payment_amount( $payment, '1050', 'usd' ), 'A numeric string amount should match.' );
		$this->assertFalse( FrmStrpLiteAppHelper::validate_payment_amount( $payment, 105, 'usd' ), 'A lower amount should not match.' );
		$this->assertFalse( FrmStrpLiteAppHelper::validate_payment_amount( $payment, null, 'usd' ), 'A missing amount should not match.' );

		$payment->amount = '1000';
		$this->assertTrue( FrmStrpLiteAppHelper::validate_payment_amount( $payment, 1000, 'jpy' ), 'A zero decimal amount is not multiplied by 100.' );
		$this->assertFalse( FrmStrpLiteAppHelper::validate_payment_amount( $payment, 100000, 'jpy' ) );
	}

	/**
	 * A mismatch marks an open payment failed, so it cannot be completed later, and leaves a finished payment alone.
	 *
	 * @covers FrmStrpLiteAppHelper::validate_payment_amount
	 */
	public function test_validate_payment_amount_fails_an_open_payment_on_a_mismatch() {
		( new FrmTransLiteDb() )->upgrade();
		$frm_payment = new FrmTransLitePayment();

		foreach ( array( 'pending', 'processing', 'authorized', 'complete' ) as $status ) {
			$payment_id = $frm_payment->create(
				array(
					'item_id'    => 0,
					'action_id'  => 0,
					'amount'     => '10.00',
					'paysys'     => 'stripe',
					'receipt_id' => 'pi_mismatch_' . $status,
					'status'     => $status,
				)
			);

			$this->assertFalse( FrmStrpLiteAppHelper::validate_payment_amount( $frm_payment->get_one( $payment_id ), 500, 'usd' ) );

			$expected = 'complete' === $status ? 'complete' : 'failed';
			$this->assertSame( $expected, $frm_payment->get_one( $payment_id )->status, 'Unexpected status after a mismatch for a ' . $status . ' payment.' );
		}
	}

	/**
	 * An open intent is checked by its amount. A succeeded intent is checked by the amount Stripe collected.
	 *
	 * @covers FrmStrpLiteAppHelper::validate_payment_intent_amount
	 */
	public function test_validate_payment_intent_amount() {
		$payment = (object) array(
			'id'     => 0,
			'amount' => '10.00',
			'status' => 'complete',
		);
		$intent  = (object) array(
			'amount'   => 1000,
			'currency' => 'usd',
			'status'   => 'requires_capture',
		);

		$this->assertTrue( FrmStrpLiteAppHelper::validate_payment_intent_amount( $payment, $intent ), 'An open intent for the submitted amount should match.' );

		$intent->status          = 'succeeded';
		$intent->amount_received = 1000;
		$this->assertTrue( FrmStrpLiteAppHelper::validate_payment_intent_amount( $payment, $intent ), 'A succeeded intent that collected the submitted amount should match.' );

		$intent->amount_received = 500;
		$this->assertFalse( FrmStrpLiteAppHelper::validate_payment_intent_amount( $payment, $intent ), 'A succeeded intent that collected less should not match.' );

		$intent->status = 'requires_capture';
		$intent->amount = 500;
		$this->assertFalse( FrmStrpLiteAppHelper::validate_payment_intent_amount( $payment, $intent ), 'A lowered intent amount should not match.' );
	}

	/**
	 * @param array|string $filtered
	 * @param array $expected
	 * @param string $message
	 */
	private function assert_lookup_modes_for_filter( $filtered, $expected, $message ) {
		$callback = function () use ( $filtered ) {
			return $filtered;
		};

		add_filter( 'frm_strp_lookup_modes', $callback );
		$this->assertSame( $expected, FrmStrpLiteAppHelper::get_event_lookup_modes(), $message );
		remove_filter( 'frm_strp_lookup_modes', $callback );
	}
}
