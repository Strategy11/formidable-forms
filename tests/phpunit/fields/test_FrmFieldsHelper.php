<?php

/**
 * @group fields
 * @group conditional-logic
 * @group value-meets-condition
 *
 * @covers FrmFieldsHelper
 */
#[\PHPUnit\Framework\Attributes\Group( 'fields' )]
#[\PHPUnit\Framework\Attributes\Group( 'conditional-logic' )]
#[\PHPUnit\Framework\Attributes\Group( 'value-meets-condition' )]
#[\PHPUnit\Framework\Attributes\CoversClass( FrmFieldsHelper::class )]
class test_FrmFieldsHelper extends FrmUnitTest {

	/**
	 * Tests where $observed_value is a single value, not an array.
	 *
	 * @see FrmFieldsHelper::value_meets_condition
	 */
	public function test_value_meets_condition() {
		$tests = array(
			array(
				'observed_value' => 6,
				'condition'      => '==',
				'hide_opt'       => 6,
				'expected'       => true,
			),
			array(
				'observed_value' => 6,
				'condition'      => '==',
				'hide_opt'       => 4,
				'expected'       => false,
			),
			array(
				'observed_value' => 6,
				'condition'      => '!=',
				'hide_opt'       => 4,
				'expected'       => true,
			),
			array(
				'observed_value' => 6,
				'condition'      => '!=',
				'hide_opt'       => 6,
				'expected'       => false,
			),
			array(
				'observed_value' => 6,
				'condition'      => '>',
				'hide_opt'       => 5,
				'expected'       => true,
			),
			array(
				'observed_value' => 6,
				'condition'      => '>',
				'hide_opt'       => 7,
				'expected'       => false,
			),
			array(
				'observed_value' => 6,
				'condition'      => '>=',
				'hide_opt'       => 5,
				'expected'       => true,
			),
			array(
				'observed_value' => 6,
				'condition'      => '>=',
				'hide_opt'       => 6,
				'expected'       => true,
			),
			array(
				'observed_value' => 6,
				'condition'      => '>=',
				'hide_opt'       => 7,
				'expected'       => false,
			),
			array(
				'observed_value' => 6,
				'condition'      => '<',
				'hide_opt'       => 7,
				'expected'       => true,
			),
			array(
				'observed_value' => 6,
				'condition'      => '<',
				'hide_opt'       => 5,
				'expected'       => false,
			),

			array(
				'observed_value' => 6,
				'condition'      => '<=',
				'hide_opt'       => 7,
				'expected'       => true,
			),
			array(
				'observed_value' => 6,
				'condition'      => '<=',
				'hide_opt'       => 6,
				'expected'       => true,
			),
			array(
				'observed_value' => 6,
				'condition'      => '<=',
				'hide_opt'       => 5,
				'expected'       => false,
			),
			array(
				'observed_value' => 'happy camper',
				'condition'      => 'LIKE',
				'hide_opt'       => 'happy',
				'expected'       => true,
			),
			array(
				'observed_value' => 'happy',
				'condition'      => 'LIKE',
				'hide_opt'       => 'happy camper',
				'expected'       => false,
			),
			array(
				'observed_value' => 'happy camper',
				'condition'      => 'LIKE',
				'hide_opt'       => 'sad',
				'expected'       => false,
			),
			array(
				'observed_value' => 'happy',
				'condition'      => 'not LIKE',
				'hide_opt'       => 'happy camper',
				'expected'       => true,
			),
			array(
				'observed_value' => 'happy camper',
				'condition'      => 'not LIKE',
				'hide_opt'       => 'sad',
				'expected'       => true,
			),
			array(
				'observed_value' => 'happy camper',
				'condition'      => 'not LIKE',
				'hide_opt'       => 'happy',
				'expected'       => false,
			),
			// starts_with
			array(
				'observed_value' => 'happy camper',
				'condition'      => 'LIKE%',
				'hide_opt'       => 'happy',
				'expected'       => true,
			),
			array(
				'observed_value' => 'happy camper',
				'condition'      => 'LIKE%',
				'hide_opt'       => 'camper',
				'expected'       => false,
			),
			array(
				'observed_value' => array( 'indifferent farmer', 'happy blacksmith' ),
				'condition'      => 'LIKE%',
				'hide_opt'       => 'happy',
				'expected'       => true,
			),
			array(
				'observed_value' => array( 'happy farmer', 'happy blacksmith' ),
				'condition'      => 'LIKE%',
				'hide_opt'       => 'farmer',
				'expected'       => false,
			),
			// ends_with
			array(
				'observed_value' => 'happy camper',
				'condition'      => '%LIKE',
				'hide_opt'       => 'happy',
				'expected'       => false,
			),
			array(
				'observed_value' => 'happy camper',
				'condition'      => '%LIKE',
				'hide_opt'       => 'camper',
				'expected'       => true,
			),
			array(
				'observed_value' => array( 'happy tourist', 'happy walker', 'happy camper' ),
				'condition'      => '%LIKE',
				'hide_opt'       => 'camper',
				'expected'       => true,
			),
			array(
				'observed_value' => array( 'happy tourist', 'happy walker', 'camper tourist' ),
				'condition'      => '%LIKE',
				'hide_opt'       => 'camper',
				'expected'       => false,
			),
		);

		foreach ( $tests as $test ) {
			$result         = FrmFieldsHelper::value_meets_condition( $test['observed_value'], $test['condition'], $test['hide_opt'] );
			$observed_value = is_array( $test['observed_value'] ) ? implode( ',', $test['observed_value'] ) : $test['observed_value'];
			$this->assertSame( $test['expected'], $result, $observed_value . ' ' . $test['condition'] . ' ' . $test['hide_opt'] . ' failed' );
		}
	}

	/**
	 * Since WordPress 7.2, kses drops all text after a "<" followed by a letter.
	 * Both sides of a comparison were cut the same way, so different values could match.
	 * The pre_kses filter reproduces that on every WordPress version.
	 *
	 * @see https://github.com/Strategy11/formidable-pro/issues/7025
	 * @see FrmFieldsHelper::value_meets_condition
	 */
	public function test_value_meets_condition_keeps_text_after_less_than() {
		$drop_text_after_unclosed_tag = static function ( $content ) {
			return preg_replace( '/<[a-zA-Z][^>]*$/s', '', $content );
		};
		add_filter( 'pre_kses', $drop_text_after_unclosed_tag, 1 );

		$this->assertFalse( FrmFieldsHelper::value_meets_condition( 'if x<y then z', '==', 'if x<y then q' ) );
		$this->assertTrue( FrmFieldsHelper::value_meets_condition( 'if x<y then z', '==', 'if x<y then z' ) );

		remove_filter( 'pre_kses', $drop_text_after_unclosed_tag, 1 );
	}

	/**
	 * Covers FrmFieldsHelper::get_draft_field_results
	 */
	public function test_get_draft_field_results() {
		$form_id = $this->factory->form->create();
		$this->assertSame( array(), FrmFieldsHelper::get_draft_field_results( $form_id ) );

		$draft_field_options = array(
			'form_id'       => $form_id,
			'type'          => 'text',
			'field_options' => array(
				'draft' => 1,
			),
		);
		$draft_field_id      = $this->factory->field->create( $draft_field_options );

		// Test a single draft field.
		$results = FrmFieldsHelper::get_draft_field_results( $form_id );
		$ids     = wp_list_pluck( $results, 'id' );
		$this->assertSame( array( (string) $draft_field_id ), $ids );

		// Test with two draft fields.
		$draft_field_id2 = $this->factory->field->create( $draft_field_options );
		$results         = FrmFieldsHelper::get_draft_field_results( $form_id );
		$ids             = wp_list_pluck( $results, 'id' );
		$this->assertSame( array( (string) $draft_field_id, (string) $draft_field_id2 ), $ids );

		// Test the $field_ids parameter. If this is not empty, we only want o query for these IDs.
		$results = FrmFieldsHelper::get_draft_field_results( $form_id, array( $draft_field_id2 ) );
		$ids     = wp_list_pluck( $results, 'id' );
		$this->assertSame( array( (string) $draft_field_id2 ), $ids );
	}

	/**
	 * @covers FrmFieldsHelper::get_all_draft_field_ids
	 */
	public function test_get_all_draft_field_ids() {
		$form_id       = $this->factory->form->create();
		$child_form_id = $this->factory->form->create( array( 'parent_form_id' => $form_id ) );
		$draft_options = array( 'draft' => 1 );

		$this->factory->field->create(
			array(
				'form_id' => $form_id,
				'type'    => 'text',
			)
		);
		$draft_field_id       = $this->factory->field->create(
			array(
				'form_id'       => $form_id,
				'type'          => 'text',
				'field_options' => $draft_options,
			)
		);
		$child_draft_field_id = $this->factory->field->create(
			array(
				'form_id'       => $child_form_id,
				'type'          => 'text',
				'field_options' => $draft_options,
			)
		);

		// The builder loads every field before it prints the draft field ids.
		FrmField::get_all_for_form( $form_id );

		$queries_before  = get_num_queries();
		$draft_field_ids = FrmFieldsHelper::get_all_draft_field_ids( $form_id );
		$queries_used    = get_num_queries() - $queries_before;
		$draft_field_ids = array_map( 'intval', $draft_field_ids );

		sort( $draft_field_ids );
		$this->assertSame( array( $draft_field_id, $child_draft_field_id ), $draft_field_ids, 'Drafts in the form and its repeaters should be listed.' );
		$this->assertSame( 0, $queries_used, 'The fields the builder already loaded should be reused.' );
	}

	/**
	 * Test the "sep" option for checkbox field shortcodes.
	 *
	 * @see FrmFieldsHelper::replace_content_shortcodes
	 */
	public function test_sep_option() {
		$form           = $this->factory->form->create_and_get();
		$form_id        = $form->id;
		$checkbox_field = $this->factory->field->create_and_get(
			array(
				'form_id' => $form_id,
				'type'    => 'checkbox',
				'options' => array(
					'Option 1',
					'Option 2',
				),
			)
		);
		$entry_data     = $this->factory->field->generate_entry_array( $form );
		$entry_data['item_meta'][ $checkbox_field->id ] = array(
			'Option 1',
			'Option 2',
		);
		$entry      = $this->factory->entry->create_and_get( $entry_data );
		$shortcode  = '[' . $checkbox_field->id . ' sep="</div><div>"]';
		$shortcodes = FrmFieldsHelper::get_shortcodes( $shortcode, $form->id );
		$this->assertSame(
			implode( '</div><div>', array( 'Option 1', 'Option 2' ) ),
			FrmFieldsHelper::replace_content_shortcodes( $shortcode, $entry, $shortcodes )
		);

		$shortcode  = '[' . $checkbox_field->id . ' sep=", "]';
		$shortcodes = FrmFieldsHelper::get_shortcodes( $shortcode, $form->id );
		$this->assertSame(
			'Option 1, Option 2',
			FrmFieldsHelper::replace_content_shortcodes( $shortcode, $entry, $shortcodes )
		);
	}

	public function test_get_error_msg() {
		$form_id = $this->factory->form->create();

		// Test a field with no name. We should see "This field" (or "This value" for unique validation).
		$field = $this->factory->field->create_and_get(
			array(
				'name'          => '',
				'form_id'       => $form_id,
				'type'          => 'text',
				'field_options' => array(
					'blank'      => '[field_name] cannot be blank',
					'unique_msg' => '[field_name] must be unique',
				),
			)
		);

		$error_message = FrmFieldsHelper::get_error_msg( $field, 'blank' );
		$this->assertSame( 'This field cannot be blank', $error_message );

		$error_message = FrmFieldsHelper::get_error_msg( $field, 'unique_msg' );
		$this->assertSame( 'This value must be unique', $error_message );

		// Test with a field name.
		$field->name = 'My example field';

		$error_message = FrmFieldsHelper::get_error_msg( $field, 'blank' );
		$this->assertSame( 'My example field cannot be blank', $error_message );

		$error_message = FrmFieldsHelper::get_error_msg( $field, 'unique_msg' );
		$this->assertSame( 'My example field must be unique', $error_message );

		// Test that "This field" and "This value" are automatically replaced.
		$field->field_options['blank']      = 'This field cannot be blank';
		$field->field_options['unique_msg'] = 'This value must be unique';

		$error_message = FrmFieldsHelper::get_error_msg( $field, 'blank' );
		$this->assertSame( 'My example field cannot be blank', $error_message );

		$error_message = FrmFieldsHelper::get_error_msg( $field, 'unique_msg' );
		$this->assertSame( 'My example field must be unique', $error_message );
	}

	/**
	 * @covers FrmFieldsHelper::get_error_msg
	 * @covers FrmFieldsHelper::default_invalid_msg
	 */
	public function test_get_error_msg_invalid_is_field_type_specific() {
		$form_id = $this->factory->form->create();

		// Email, url, phone, number, and quantity fields get their own corrective message
		// when no custom one is set; a type with no specific copy (text) keeps the
		// original generic message.
		$tests = array(
			array(
				'type'     => 'email',
				'name'     => 'Email',
				'expected' => 'Enter a valid email address, like name@example.com',
			),
			array(
				'type'     => 'url',
				'name'     => 'Website',
				'expected' => 'Enter a valid web address, like https://example.com',
			),
			array(
				'type'     => 'phone',
				'name'     => 'Cell',
				'expected' => 'Enter a valid phone number',
			),
			array(
				'type'     => 'number',
				'name'     => 'Age',
				'expected' => 'Enter a number',
			),
			array(
				'type'     => 'quantity',
				'name'     => 'Amount',
				'expected' => 'Enter a number',
			),
			array(
				'type'     => 'text',
				'name'     => 'Comment',
				'expected' => 'Comment is invalid',
			),
		);

		foreach ( $tests as $test ) {
			$field = $this->factory->field->create_and_get(
				array(
					'name'    => $test['name'],
					'form_id' => $form_id,
					'type'    => $test['type'],
				)
			);

			$error_message = FrmFieldsHelper::get_error_msg( $field, 'invalid' );
			$this->assertSame( $test['expected'], $error_message );
		}

		// A custom message saved on the field is never overridden by the type-specific default.
		$field->field_options['invalid'] = 'Please fix [field_name]';

		$error_message = FrmFieldsHelper::get_error_msg( $field, 'invalid' );
		$this->assertSame( 'Please fix Comment', $error_message );
	}

	/**
	 * @covers FrmFieldsHelper::has_custom_input_mask
	 */
	public function test_has_custom_input_mask() {
		$tests = array(
			array(
				'type'     => 'text',
				'format'   => '(999) 999-9999',
				'expected' => true,
			),
			array(
				'type'     => 'text',
				'format'   => 'currency',
				'expected' => false,
			),
			array(
				'type'     => 'text',
				'format'   => 'number',
				'expected' => false,
			),
			array(
				'type'     => 'text',
				'format'   => '',
				'expected' => false,
			),
			array(
				'type'     => 'phone',
				'format'   => 'international',
				'expected' => false,
			),
			array(
				'type'     => 'phone',
				'format'   => '999-9999',
				'expected' => true,
			),
			array(
				'type'     => 'phone',
				'format'   => '',
				'expected' => false,
			),
			array(
				'type'     => 'number',
				'format'   => '999',
				'expected' => false,
			),
		);

		foreach ( $tests as $test ) {
			$field = array(
				'type'          => $test['type'],
				'field_options' => array( 'format' => $test['format'] ),
			);
			$this->assertSame( $test['expected'], FrmFieldsHelper::has_custom_input_mask( $field ), $test['type'] . ' ' . $test['format'] );
		}
	}

	/**
	 * @covers FrmFieldsHelper::echo_dependent_setting_attributes
	 */
	public function test_echo_dependent_setting_attributes() {
		$attributes = array( 'class' => 'frm_required_details12' );
		$control    = ' data-frm-setting-control="field_options[required_12]"';
		$html       = $this->get_dependent_setting_attributes( array( 'required' => '0' ), 'required', $attributes );
		$this->assertSame( ' class="frm_required_details12 frm_hidden"' . $control . ' data-frm-setting-value="1"', $html );

		$html = $this->get_dependent_setting_attributes( array( 'required' => '1' ), 'required', $attributes );
		$this->assertSame( ' class="frm_required_details12"' . $control . ' data-frm-setting-value="1"', $html );

		// A boolean option is compared as the string the checkbox submits.
		$html = $this->get_dependent_setting_attributes( array( 'required' => true ), 'required', $attributes );
		$this->assertSame( ' class="frm_required_details12"' . $control . ' data-frm-setting-value="1"', $html );

		// With no value, any nonempty option shows the row.
		$control = ' data-frm-setting-control="field_options[conf_field_12]"';
		$html    = $this->get_dependent_setting_attributes( array( 'conf_field' => 'inline' ), 'conf_field', $attributes, null );
		$this->assertSame( ' class="frm_required_details12"' . $control, $html );

		$html = $this->get_dependent_setting_attributes( array( 'conf_field' => '' ), 'conf_field', $attributes, null );
		$this->assertSame( ' class="frm_required_details12 frm_hidden"' . $control, $html );
	}

	/**
	 * @param array       $options    Field options keyed by option name.
	 * @param string      $option     Controlling field option.
	 * @param array       $attributes Row attributes.
	 * @param string|null $value      Value that shows the row.
	 *
	 * @return string
	 */
	private function get_dependent_setting_attributes( $options, $option, $attributes, $value = '1' ) {
		$field = array_merge( array( 'id' => 12 ), $options );
		ob_start();
		FrmFieldsHelper::echo_dependent_setting_attributes( $field, $option, $attributes, $value );
		return ob_get_clean();
	}
}
