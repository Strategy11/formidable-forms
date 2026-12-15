<?php

/**
 * @group entries
 *
 * @covers FrmEntriesAJAXSubmitController
 */
#[\PHPUnit\Framework\Attributes\Group( 'entries' )]
#[\PHPUnit\Framework\Attributes\CoversClass( FrmEntriesAJAXSubmitController::class )]
class test_FrmEntriesAJAXSubmitController extends FrmUnitTest {

	public function test_maybe_modify_ajax_error() {
		$error    = 'This field cannot be blank.';
		$form     = $this->factory->form->create_and_get();
		$field_id = $this->factory->field->create(
			array(
				'form_id'       => $form->id,
				'field_key'     => 'modify_ajax_error_test_key',
				'type'          => 'text',
				'field_options' => array(
					'custom_html' => '
						<div id="frm_field_[id]_container" class="frm_form_field form-field [required_class][error_class]">
						<label for="field_[key]" id="field_[key]_label" class="frm_primary_label">[field_name]
							<span class="frm_required" aria-hidden="true">[required_label]</span>
						</label>
						[input]
						[if description]<div class="frm_description" id="frm_desc_field_[key]">[description]</div>[/if description]
						[if error]<div class="frm_error my_custom_error_class" id="frm_error_field_[key]">My custom error label: [error]</div>[/if error]
					</div>
					',
				),
			)
		);
		$this->assertSame(
			'<div class="frm_error my_custom_error_class" id="frm_error_field_modify_ajax_error_test_key">My custom error label: This field cannot be blank.</div>',
			$this->maybe_modify_ajax_error( $error, $field_id, $form )
		);
	}

	/**
	 * Pro's classes exist when Pro is installed but not licensed, yet none of its hooks are loaded.
	 * Lite has to handle the AJAX submit in that case.
	 */
	public function test_ajax_create_runs_when_pro_classes_exist_but_pro_is_not_loaded() {
		if ( ! is_callable( 'FrmProEntriesController::ajax_create' ) ) {
			$this->markTestSkipped( 'Pro classes are not available.' );
		}

		$this->assert_ajax_create_rejected();
	}

	public function test_ajax_create_rejects_array_form_id() {
		$previous_post    = $_POST;
		$_POST['form_id'] = array( '123' );

		try {
			$this->assert_ajax_create_rejected();
		} finally {
			$_POST = $previous_post;
		}
	}

	private function assert_ajax_create_rejected() {
		add_filter( 'frm_pro_installed', '__return_false' );
		add_filter( 'wp_doing_ajax', '__return_true' );
		add_filter( 'wp_die_ajax_handler', array( $this, 'get_wp_die_handler' ) );
		$_POST['action'] = 'frm_entries_create';
		$handled         = false;

		ob_start();

		try {
			FrmEntriesAJAXSubmitController::ajax_create();
		} catch ( WPDieException $e ) {
			$handled = true;
		} finally {
			$output = ob_get_clean();

			unset( $_POST['action'] );
			remove_filter( 'frm_pro_installed', '__return_false' );
			remove_filter( 'wp_doing_ajax', '__return_true' );
			remove_filter( 'wp_die_ajax_handler', array( $this, 'get_wp_die_handler' ) );
		}

		$this->assertTrue( $handled, 'Lite should handle the AJAX submit when Pro is not loaded.' );
		$this->assertStringContainsString( '"pass":false', $output );
	}

	public function test_ajax_create_is_left_to_pro_when_pro_is_loaded() {
		if ( ! is_callable( 'FrmProEntriesController::ajax_create' ) ) {
			$this->markTestSkipped( 'Pro classes are not available.' );
		}

		add_filter( 'frm_pro_installed', '__return_true' );
		add_filter( 'wp_doing_ajax', '__return_true' );
		$_POST['action'] = 'frm_entries_create';

		ob_start();
		FrmEntriesAJAXSubmitController::ajax_create();
		$output = ob_get_clean();

		unset( $_POST['action'] );
		remove_filter( 'frm_pro_installed', '__return_true' );
		remove_filter( 'wp_doing_ajax', '__return_true' );

		$this->assertSame( '', $output );
	}

	private function maybe_modify_ajax_error( $error, $field_id, $form, $errors = array() ) {
		return $this->run_private_method( array( 'FrmEntriesAJAXSubmitController', 'maybe_modify_ajax_error' ), array( $error, $field_id, $form, $errors ) );
	}
}
