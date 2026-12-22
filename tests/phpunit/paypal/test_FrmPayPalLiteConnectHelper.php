<?php

/**
 * @group paypal
 *
 * @covers FrmPayPalLiteConnectHelper
 */
#[\PHPUnit\Framework\Attributes\Group( 'paypal' )]
#[\PHPUnit\Framework\Attributes\CoversClass( FrmPayPalLiteConnectHelper::class )]
class test_FrmPayPalLiteConnectHelper extends FrmConnectServerUnitTest {

	/**
	 * @var string
	 */
	protected $gateway = 'paypal';

	public function setUp(): void {
		parent::setUp();
		$this->connect_modes( array( 'live', 'test' ) );
	}

	public function tearDown(): void {
		remove_all_filters( 'frm_paypal_active_mode' );
		parent::tearDown();
	}

	/**
	 * An automatic refund uses the environment of the stored payment, not the active mode.
	 *
	 * @dataProvider stored_mode_provider
	 *
	 * @param int    $test        The stored test flag.
	 * @param string $active_mode The active mode for the request.
	 * @param string $expected    The mode the request must use.
	 */
	#[\PHPUnit\Framework\Attributes\DataProvider( 'stored_mode_provider' )]
	public function test_refund_payment_uses_stored_payment_mode( $test, $active_mode, $expected ) {
		$this->set_active_mode( $active_mode );
		$this->create_payment( 'cap_refund', $test, 'complete' );

		FrmPayPalLiteConnectHelper::refund_payment( 'cap_refund', 'auto' );

		$requests = $this->get_requests_for( 'refund_capture' );
		$this->assertCount( 1, $requests );
		$this->assertSame( $expected, $requests[0]['frm_paypal_api_mode'] );
	}

	/**
	 * An automatic cancellation uses the environment of the stored subscription, not the active mode.
	 *
	 * @dataProvider stored_mode_provider
	 *
	 * @param int    $test        The stored test flag.
	 * @param string $active_mode The active mode for the request.
	 * @param string $expected    The mode the request must use.
	 */
	#[\PHPUnit\Framework\Attributes\DataProvider( 'stored_mode_provider' )]
	public function test_cancel_subscription_uses_stored_subscription_mode( $test, $active_mode, $expected ) {
		$this->set_active_mode( $active_mode );
		$this->create_subscription( 'I-cancel', $test );

		FrmPayPalLiteConnectHelper::cancel_subscription( 'I-cancel', 'auto' );

		$requests = $this->get_requests_for( 'cancel_subscription' );
		$this->assertCount( 1, $requests );
		$this->assertSame( $expected, $requests[0]['frm_paypal_api_mode'] );
	}

	/**
	 * @return array[]
	 */
	public static function stored_mode_provider() {
		return array(
			'test row while live is active' => array( 1, 'live', 'test' ),
			'live row while test is active' => array( 0, 'test', 'live' ),
		);
	}

	/**
	 * @param string $mode The mode to use for this request.
	 *
	 * @return void
	 */
	private function set_active_mode( $mode ) {
		add_filter(
			'frm_paypal_active_mode',
			function () use ( $mode ) {
				return $mode;
			}
		);
	}
}
