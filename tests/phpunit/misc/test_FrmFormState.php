<?php

/**
 * @group forms
 *
 * @covers FrmFormState
 */
#[\PHPUnit\Framework\Attributes\Group( 'forms' )]
#[\PHPUnit\Framework\Attributes\CoversClass( FrmFormState::class )]
class test_FrmFormState extends FrmUnitTest {

	/**
	 * Pro's classes stay available when Pro is not authorized, but Pro does not hook in to
	 * print its state field. Lite has to keep the state and print the field itself, or the
	 * honeypot field ID is lost on submit.
	 *
	 * @covers FrmFormState::set_initial_value
	 * @covers FrmFormState::maybe_render_state_field
	 */
	public function test_lite_renders_state_when_pro_classes_exist_but_pro_is_not_loaded() {
		if ( ! class_exists( 'FrmProFormState' ) ) {
			$this->markTestSkipped( 'Pro classes are not available.' );
		}

		$form = $this->factory->form->create_and_get();

		add_filter( 'frm_pro_installed', '__return_false', 99 );
		ob_start();

		try {
			FrmFormState::set_initial_value( 'honeypot_field_id', 12345 );
			FrmFormState::maybe_render_state_field( $form );
		} finally {
			$output = ob_get_clean();
			remove_filter( 'frm_pro_installed', '__return_false', 99 );
		}

		$this->assertStringContainsString( 'name="frm_state"', $output );
	}

	/**
	 * @covers FrmFormState::set_initial_value
	 * @covers FrmFormState::maybe_render_state_field
	 */
	public function test_state_is_left_to_pro_when_pro_is_loaded() {
		if ( ! class_exists( 'FrmProFormState' ) ) {
			$this->markTestSkipped( 'Pro classes are not available.' );
		}

		$form = $this->factory->form->create_and_get();

		add_filter( 'frm_pro_installed', '__return_true', 99 );
		ob_start();

		try {
			FrmFormState::set_initial_value( 'honeypot_field_id', 12345 );
			FrmFormState::maybe_render_state_field( $form );
		} finally {
			$output = ob_get_clean();
			remove_filter( 'frm_pro_installed', '__return_true', 99 );
		}

		$this->assertSame( '', $output );
	}
}
