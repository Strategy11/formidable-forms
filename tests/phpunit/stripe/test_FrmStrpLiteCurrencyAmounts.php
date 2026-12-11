<?php

/**
 * Stripe sends amounts in the smallest currency unit. A zero-decimal currency like JPY is already a
 * whole amount, so it must never be divided by 100 when it is saved or turned into a plan.
 *
 * @group stripe
 */
#[\PHPUnit\Framework\Attributes\Group( 'stripe' )]
class test_FrmStrpLiteCurrencyAmounts extends FrmUnitTest {

	public function setUp(): void {
		parent::setUp();
		$db = new FrmTransLiteDb();
		$db->upgrade();

		// Nothing here should reach Stripe Connect.
		add_filter( 'pre_http_request', array( $this, 'block_remote_requests' ) );
	}

	public function tearDown(): void {
		remove_filter( 'pre_http_request', array( $this, 'block_remote_requests' ) );
		delete_option( 'frm_strp_saved_plans' );
		parent::tearDown();
	}

	/**
	 * @return WP_Error
	 */
	public function block_remote_requests() {
		return new WP_Error( 'blocked', 'Remote requests are blocked in this test.' );
	}

	/**
	 * @covers FrmStrpLiteEventsController::set_partial_refund
	 * @covers FrmStrpLiteEventsController::format_stripe_amount
	 *
	 * @dataProvider partial_refund_amounts
	 *
	 * @param string $currency        The action currency code.
	 * @param string $event_currency  The currency in the Stripe charge, or an empty string when Stripe Connect leaves it out.
	 * @param string $amount          The saved payment amount.
	 * @param int    $charge_amount   The charge amount in the smallest currency unit.
	 * @param int    $amount_refunded The refunded amount in the smallest currency unit.
	 * @param string $expected        The payment amount after the refund.
	 */
	#[\PHPUnit\Framework\Attributes\DataProvider( 'partial_refund_amounts' )]
	public function test_partial_refund_keeps_the_remaining_amount_in_the_payment_currency( $currency, $event_currency, $amount, $charge_amount, $amount_refunded, $expected ) {
		$action_id   = $this->create_payment_action( $currency );
		$frm_payment = new FrmTransLitePayment();
		$payment_id  = $frm_payment->create(
			array(
				'receipt_id' => 'ch_currency_refund',
				'status'     => 'complete',
				'amount'     => $amount,
				'paysys'     => 'stripe',
				'action_id'  => $action_id,
			)
		);

		$charge = array(
			'id'              => 'ch_currency_refund',
			'object'          => 'charge',
			'amount'          => $charge_amount,
			'amount_refunded' => $amount_refunded,
		);

		if ( '' !== $event_currency ) {
			$charge['currency'] = $event_currency;
		}

		$this->handle_event( 'charge.refunded', $charge );

		$payment = $frm_payment->get_one( $payment_id );
		$this->assertSame( 'complete', $payment->status );
		$this->assertSame( $expected, (string) $payment->amount );
	}

	/**
	 * @return array<string, array>
	 */
	public static function partial_refund_amounts() {
		return array(
			'JPY is not divided by 100'                 => array( 'jpy', 'jpy', '2500.00', 2500, 1000, '1500.00' ),
			'JPY uses the action currency when Stripe leaves it out' => array( 'jpy', '', '2500.00', 2500, 1000, '1500.00' ),
			// number_format() with its default thousands separator gave '1,300.00', which the database rejects.
			'USD over 1,000 has no thousands separator' => array( 'usd', 'usd', '1500.00', 150000, 20000, '1300.00' ),
		);
	}

	/**
	 * A refund made in the Stripe dashboard sends a charge, but a payment made with a PaymentIntent
	 * saves the intent ID as its receipt.
	 *
	 * @covers FrmStrpLiteEventsController::set_payment_status
	 */
	public function test_refund_event_finds_a_payment_saved_with_its_payment_intent() {
		$frm_payment = new FrmTransLitePayment();
		$payment_id  = $frm_payment->create(
			array(
				'receipt_id' => 'pi_dashboard_refund',
				'status'     => 'complete',
				'amount'     => '10.00',
				'paysys'     => 'stripe',
			)
		);

		$this->handle_event(
			'charge.refunded',
			array(
				'id'              => 'ch_dashboard_refund',
				'object'          => 'charge',
				'payment_intent'  => 'pi_dashboard_refund',
				'amount'          => 1000,
				'amount_refunded' => 1000,
				'currency'        => 'usd',
			)
		);

		$this->assertSame( 'refunded', $frm_payment->get_one( $payment_id )->status );
	}

	/**
	 * @covers FrmStrpLiteEventsController::set_payment_values
	 */
	public function test_subscription_payment_amount_is_not_divided_for_a_zero_decimal_currency() {
		$controller = new FrmStrpLiteEventsController();
		$invoice    = (object) array(
			'currency' => 'jpy',
			'lines'    => (object) array(
				'data' => array(
					(object) array(
						'amount' => 1200,
						'period' => (object) array(
							'start' => strtotime( '2026-01-01' ),
							'end'   => strtotime( '2026-02-01' ),
						),
					),
				),
			),
		);
		$this->set_private_property( $controller, 'invoice', $invoice );
		$this->set_private_property( $controller, 'status', 'complete' );
		$payment_values = array();
		$this->run_private_method( array( $controller, 'set_payment_values' ), array( &$payment_values ) );

		$this->assertSame( 1200, $payment_values['amount'] );
	}

	/**
	 * An amount from a field reaches the plan helper already in the smallest currency unit. A zero-decimal
	 * currency must keep it as it is, or a 1,200 yen subscription is billed 12 yen.
	 *
	 * @covers FrmStrpLiteSubscriptionHelper::get_plan_from_atts
	 */
	public function test_get_plan_from_atts_keeps_a_zero_decimal_amount() {
		$action = (object) array(
			'post_content' => array(
				'description'    => 'jpy-plan',
				'type'           => 'recurring',
				'currency'       => 'jpy',
				'interval'       => 'month',
				'interval_count' => 1,
			),
		);
		update_option(
			'frm_strp_saved_plans',
			array( FrmStrpLiteAppHelper::active_mode() . '_jpy-plan_1200_1month_jpy' => 'plan_jpy_1200' ),
			false
		);

		$amount = FrmStrpLiteActionsController::prepare_amount( '1200', array( 'currency' => 'jpy' ) );

		$this->assertSame( '1200', $amount );
		$this->assertSame( 'plan_jpy_1200', FrmStrpLiteSubscriptionHelper::get_plan_from_atts( compact( 'action', 'amount' ) ) );
	}

	/**
	 * @param string $type   The Stripe event type.
	 * @param array  $object The event's data object.
	 *
	 * @return void
	 */
	private function handle_event( $type, $object ) {
		$controller = new FrmStrpLiteEventsController();
		$this->set_private_property(
			$controller,
			'event',
			(object) array(
				'type'     => $type,
				'livemode' => false,
				'data'     => (object) array( 'object' => (object) $object ),
			)
		);
		$this->run_private_method( array( $controller, 'handle_event' ) );
	}

	/**
	 * @param string $currency The action currency code.
	 *
	 * @return int The action ID.
	 */
	private function create_payment_action( $currency ) {
		return $this->factory->post->create(
			array(
				'post_content' => wp_json_encode(
					array(
						'gateway'  => array( 'stripe' ),
						'amount'   => '10',
						'currency' => $currency,
						'type'     => 'single',
					)
				),
				'menu_order'   => $this->factory->form->create(),
				'post_type'    => 'frm_form_actions',
				'post_status'  => 'publish',
				'post_excerpt' => 'payment',
			)
		);
	}
}
