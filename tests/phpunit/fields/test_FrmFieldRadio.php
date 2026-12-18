<?php
/**
 * @group fields
 */
class test_FrmFieldRadio extends FrmUnitTest {

	/**
	 * @covers FrmFieldRadio
	 */
	public function test_option_label_does_not_duplicate_for_attribute_when_wrapping_input() {
		$form_id = $this->factory->form->create();
		$field   = $this->factory->field->create_and_get(
			array(
				'type'    => 'radio',
				'form_id' => $form_id,
				'options' => array( 'Option 1', 'Option 2' ),
			)
		);

		$field_array  = FrmFieldsHelper::setup_edit_vars( $field );
		$field_object = FrmFieldFactory::get_field_type( 'radio', $field_array );

		$html = $field_object->prepare_field_html(
			array(
				'errors' => array(),
				'form'   => FrmForm::getOne( $form_id ),
			)
		);

		$this->assertMatchesRegularExpression(
			'/<label[^>]*>\s*<input type="radio"/',
			$html,
			'Expected the radio option label to wrap the input'
		);
		$this->assertDoesNotMatchRegularExpression(
			'/<label[^>]*\sfor="[^"]*"[^>]*>\s*<input type="radio"/',
			$html,
			'The radio option label should not also carry a for attribute when it already wraps the input -- Safari VoiceOver double-announces it'
		);
	}

	/**
	 * Legacy callers pass both booleans and prebuilt attribute strings.
	 *
	 * @return void
	 */
	public function test_single_option_checked_attribute_output() {
		$field        = array(
			'id'                   => 42,
			'type'                 => 'radio',
			'separate_value'       => false,
			'do_not_include_icons' => true,
		);
		$default_type = 'radio';
		$field_name   = 'choice';
		$field_val    = 'red';
		$opt          = 'Red';
		$opt_key      = '1';
		$html_id      = 'field_42';

		foreach ( array( true, 'checked="checked"', false, '', '0' ) as $checked ) {
			ob_start();
			include dirname( __DIR__, 3 ) . '/classes/views/frm-fields/single-option.php';
			$html = ob_get_clean();

			$expected = in_array( $checked, array( true, 'checked="checked"' ), true )
			? '<input type="radio" name="choice" checked=\'checked\' value="red"/>'
			: '<input type="radio" name="choice" value="red"/>';
			$this->assertStringContainsString( $expected, $html );
		}
	}

	/**
	 * @covers FrmAppHelper::checked
	 *
	 * @return void
	 */
	public function test_checked_matches_normalized_saved_choices() {
		$this->expectOutputString( " checked='checked'" );
		$choices = array( 'red', ' Black &amp; White ' );
		FrmAppHelper::checked( $choices, 'blue' );
		FrmAppHelper::checked( $choices, 'Black & White' );
	}
}
