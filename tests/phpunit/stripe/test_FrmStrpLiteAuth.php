<?php

/**
 * @group stripe
 *
 * @covers FrmStrpLiteAuth
 */
#[\PHPUnit\Framework\Attributes\Group( 'stripe' )]
#[\PHPUnit\Framework\Attributes\CoversClass( FrmStrpLiteAuth::class )]
class test_FrmStrpLiteAuth extends FrmUnitTest {

	public function tearDown(): void {
		$this->set_private_property( 'FrmStrpLiteAuth', 'form_ids', array() );
		$this->set_private_property( 'FrmStrpLiteUrlParamHelper', 'details_by_form_id', array() );
		parent::tearDown();
	}

	public function test_get_statement_descriptor() {
		$this->assertSame( get_bloginfo( 'name' ), $this->get_statement_descriptor() );

		$callback = function () {
			return 'My Company';
		};

		add_filter( 'frm_stripe_statement_descriptor', $callback );

		$this->assertSame( 'My Company', $this->get_statement_descriptor() );

		remove_filter( 'frm_stripe_statement_descriptor', $callback );
	}

	private function get_statement_descriptor() {
		return $this->run_private_method( array( 'FrmStrpLiteAuth', 'get_statement_descriptor' ) );
	}

	public function test_maybe_add_statement_descriptor() {
		$this->assertSame(
			array(
				'statement_descriptor' => get_bloginfo( 'name' ),
			),
			$this->maybe_add_statement_descriptor( array() )
		);
	}

	/**
	 * @param array $intent_data
	 */
	private function maybe_add_statement_descriptor( $intent_data ) {
		return $this->run_private_method( array( 'FrmStrpLiteAuth', 'maybe_add_statement_descriptor' ), array( $intent_data ) );
	}

	/**
	 * An intent that still needs 3D Secure or confirmation has not been paid, so returning to the
	 * form must not show the success message yet.
	 */
	public function test_maybe_show_message_waits_for_an_intent_that_did_not_go_through() {
		$form  = $this->factory->form->create_and_get();
		$entry = $this->factory->entry->create_and_get( $this->factory->field->generate_entry_array( $form ) );
		$html  = '<form><fieldset><input type="hidden" name="form_id" value="' . $form->id . '" /></fieldset></form>';

		// These are what the URL params would have been checked into on the return from Stripe.
		$this->set_private_property( 'FrmStrpLiteAuth', 'form_ids', array( $form->id ) );
		$this->set_private_property(
			'FrmStrpLiteUrlParamHelper',
			'details_by_form_id',
			array(
				$form->id => array(
					'entry'   => $entry,
					'intent'  => (object) array(
						'id'     => 'pi_fixture',
						'status' => 'requires_action',
					),
					'payment' => (object) array( 'item_id' => $entry->id ),
				),
			)
		);

		$result = FrmStrpLiteAuth::maybe_show_message( $html );

		$this->assertStringContainsString( 'Payment did not complete.', $result );
		$this->assertStringContainsString( 'name="form_id" value="' . $form->id . '"', $result, 'The form should still be shown so the payment can be finished.' );
	}
}
