<?php

/**
 * @group stripe
 *
 * @covers FrmTransLitePaymentsController
 */
#[\PHPUnit\Framework\Attributes\Group( 'stripe' )]
#[\PHPUnit\Framework\Attributes\CoversClass( FrmTransLitePaymentsController::class )]
class test_FrmTransLitePaymentsController extends FrmUnitTest {

	public function setUp(): void {
		parent::setUp();
		wp_set_current_user( $this->factory->user->create( array( 'role' => 'administrator' ) ) );
	}

	public function tearDown(): void {
		remove_all_filters( 'frm_pay_stripe_refund_link' );
		parent::tearDown();
	}

	/**
	 * @covers FrmTransLitePaymentsController::show_refund_action
	 */
	public function test_show_refund_action_renders_single_anchor_as_sidebar_action() {
		$html = $this->get_refund_action_html( $this->get_payment() );

		$this->assertStringContainsString( '<div class="misc-pub-section">', $html );
		$this->assertStringContainsString( 'class="frm_trans_ajax_link"', $html );
		$this->assertStringContainsString( 'action=frm_trans_refund', $html );
		$this->assertStringContainsString( 'nonce=' . wp_create_nonce( 'frm_trans_ajax' ), $html );
		$this->assertStringContainsString( 'data-frmverify="Are you sure you want to refund that payment?"', $html );
		$this->assertStringContainsString( 'frm_back', $html );
		$this->assertStringContainsString( '<span class="frm_link_label">Refund Payment</span></a>', $html );
		$this->assertStringNotContainsString( '>Refund</a>', $html );
		$this->assertSame( 1, substr_count( $html, '</a>' ) );
	}

	/**
	 * @covers FrmTransLitePaymentsController::show_refund_action
	 */
	public function test_show_refund_action_falls_back_to_filtered_markup_with_extra_text() {
		add_filter(
			'frm_pay_stripe_refund_link',
			static function ( $link ) {
				return $link . ' (partial)';
			}
		);

		$html = $this->get_refund_action_html( $this->get_payment() );

		$this->assertStringContainsString( 'class="frm_trans_ajax_link"', $html );
		$this->assertStringContainsString( 'data-frmverify="Are you sure you want to refund that payment?"', $html );
		$this->assertStringContainsString( '>Refund</a> (partial)', $html );
		$this->assertStringNotContainsString( 'Refund Payment', $html );
	}

	/**
	 * @covers FrmTransLitePaymentsController::show_refund_action
	 */
	public function test_show_refund_action_keeps_every_anchor_when_filtered_markup_has_two() {
		add_filter(
			'frm_pay_stripe_refund_link',
			static function ( $link ) {
				return $link . ' <a href="https://example.com/partial" class="frm_partial_refund">Partial refund</a>';
			}
		);

		$html = $this->get_refund_action_html( $this->get_payment() );

		$this->assertStringContainsString( '>Refund</a>', $html );
		$this->assertStringContainsString( 'class="frm_partial_refund"', $html );
		$this->assertSame( 2, substr_count( $html, '</a>' ) );
	}

	/**
	 * @covers FrmTransLitePaymentsController::show_refund_action
	 */
	public function test_show_refund_action_renders_nothing_for_empty_filtered_link() {
		add_filter( 'frm_pay_stripe_refund_link', '__return_empty_string' );
		$this->assertSame( '', $this->get_refund_action_html( $this->get_payment() ) );
	}

	/**
	 * @covers FrmTransLitePaymentsController::show_refund_action
	 */
	public function test_show_refund_action_renders_nothing_when_payment_cannot_be_refunded() {
		$this->assertSame( '', $this->get_refund_action_html( $this->get_payment( array( 'status' => 'refunded' ) ) ) );
		$this->assertSame( '', $this->get_refund_action_html( $this->get_payment( array( 'status' => 'pending' ) ) ) );
		$this->assertSame( '', $this->get_refund_action_html( $this->get_payment( array( 'receipt_id' => '' ) ) ) );
	}

	/**
	 * @param array $overrides Payment properties to replace.
	 *
	 * @return object
	 */
	private function get_payment( $overrides = array() ) {
		return (object) array_merge(
			array(
				'id'         => 12,
				'status'     => 'complete',
				'receipt_id' => 'ch_123',
				'paysys'     => 'stripe',
			),
			$overrides
		);
	}

	/**
	 * @param object $payment The payment row.
	 *
	 * @return string
	 */
	private function get_refund_action_html( $payment ) {
		ob_start();
		FrmTransLitePaymentsController::show_refund_action( $payment );
		return (string) ob_get_clean();
	}
}
