<?php

/**
 * @group forms
 *
 * @covers FrmFormsHelper
 */
#[\PHPUnit\Framework\Attributes\Group( 'forms' )]
#[\PHPUnit\Framework\Attributes\CoversClass( FrmFormsHelper::class )]
class test_FrmFormsHelper extends FrmUnitTest {

	/**
	 * @var stdClass|null
	 */
	private $form;

	public function test_maybe_add_sanitize_url_attr() {
		$this->form = $this->factory->form->create_and_get();
		$field_id   = $this->factory->field->create(
			array(
				'form_id' => $this->form->id,
				'type'    => 'text',
			)
		);

		$this->assert_maybe_add_sanitize_url_attr(
			'https://example.org/?param=[' . $field_id . ' sanitize_url=1]',
			'https://example.org/?param=[' . $field_id . ']',
			'The sanitize_url=1 option should get added if it is missing.'
		);

		$this->assert_maybe_add_sanitize_url_attr(
			'https://example.org/?param=[' . $field_id . ' sanitize_url=0]',
			'https://example.org/?param=[' . $field_id . ' sanitize_url=0]',
			'Nothing should change if the setting already exists.'
		);

		$this->assert_maybe_add_sanitize_url_attr(
			'https://example.org/?param=[' . $field_id . ' show="field_label" sanitize_url=1]',
			'https://example.org/?param=[' . $field_id . ' show="field_label"]',
			'Other shortcodes options need to stay when the sanitize_url=1 option is added.'
		);

		$this->assert_maybe_add_sanitize_url_attr(
			'https://example.org/?param=[if ' . $field_id . ' equals="value"][' . $field_id . ' sanitize_url=1][else]redirect2[/if ' . $field_id . ']',
			'https://example.org/?param=[if ' . $field_id . ' equals="value"][' . $field_id . '][else]redirect2[/if ' . $field_id . ']',
			'An if conditional and else shortcode should not be modified by a call to maybe_add_sanitize_url_attr.'
		);

		$this->assert_maybe_add_sanitize_url_attr(
			'[' . $field_id . ']',
			'[' . $field_id . ']',
			'The sanitize_url=1 option should only be automatically applied to URL parameters.'
		);

		$url_field_id = $this->factory->field->create(
			array(
				'form_id' => $this->form->id,
				'type'    => 'url',
			)
		);
		$this->assert_maybe_add_sanitize_url_attr(
			'[' . $url_field_id . ']?param=[' . $field_id . ' sanitize_url=1]',
			'[' . $url_field_id . ']?param=[' . $field_id . ']'
		);
	}

	/**
	 * @param string $expected
	 * @param string $url
	 * @param string $message
	 */
	private function assert_maybe_add_sanitize_url_attr( $expected, $url, $message = '' ) {
		$this->assertSame( $expected, FrmFormsHelper::maybe_add_sanitize_url_attr( $url, (int) $this->form->id ), $message );
	}

	public function test_get_plan_required() {
		$this->assert_get_plan_required( 'free', array( 'Category1', 'free' ) );
		$this->assert_get_plan_required( 'Elite', array( 'Category1', 'Elite', 'Category2' ) );
		$this->assert_get_plan_required( 'Plus', array( 'Category1', 'Creator' ) );
		$this->assert_get_plan_required( 'Plus', array( 'Plus', 'Category2' ) );
	}

	/**
	 * @param string $expected
	 * @param array $categories
	 */
	private function assert_get_plan_required( $expected, $categories ) {
		$link = compact( 'categories' );
		$this->assertSame( $expected, FrmFormsHelper::get_plan_required( $link ) );
	}

	public function test_get_form_style() {
		// Test null and 'default' form values.
		$this->assertSame( 1, FrmFormsHelper::get_form_style( null ) );
		$this->assertSame( 1, FrmFormsHelper::get_form_style( 'default' ) );

		// Test object form values.
		// Test "disable Formidable styling" first.
		$form = $this->create_form_with_custom_style_value( '0' );
		$this->assertSame( '0', FrmFormsHelper::get_form_style( $form ) );

		$form = $this->create_form_with_custom_style_value( '' );
		$this->assertSame( '', FrmFormsHelper::get_form_style( $form ) );

		// Create a style and test a custom style value as well.
		$frm_style = new FrmStyle();
		$style_id  = $this->factory->post->create(
			array(
				'post_type'    => 'frm_styles',
				'post_content' => FrmAppHelper::prepare_and_encode( $frm_style->get_defaults() ),
			)
		);

		$form = $this->create_form_with_custom_style_value( $style_id );
		$this->assertSame( $style_id, FrmFormsHelper::get_form_style( $form ) );

		// Test array form values.
		$form = $form->options;
		$this->assertSame( $style_id, FrmFormsHelper::get_form_style( $form ) );

		unset( $form['custom_style'] );
		$this->assertSame( 1, FrmFormsHelper::get_form_style( $form ) );

		$form['custom_style'] = '';
		$this->assertSame( '', FrmFormsHelper::get_form_style( $form ) );

		$form['custom_style'] = '0';
		$this->assertSame( '0', FrmFormsHelper::get_form_style( $form ) );
	}

	/**
	 * @param string $custom_style
	 */
	private function create_form_with_custom_style_value( $custom_style ) {
		return $this->factory->form->create_and_get(
			array(
				'options' => array(
					'custom_style' => $custom_style,
				),
			)
		);
	}

	/**
	 * The invalid error message should include a list of links that jump to each field that failed validation.
	 *
	 * @see FrmFormsHelper::get_invalid_error_message
	 */
	public function test_get_invalid_error_message_builds_clickable_field_links() {
		$this->form = $this->factory->form->create_and_get();

		$text_id     = $this->create_field_with_key( 'text', 'my_text' );
		$select_id   = $this->create_field_with_key( 'select', 'my_select' );
		$checkbox_id = $this->create_field_with_key( 'checkbox', 'my_checkbox' );
		$radio_id    = $this->create_field_with_key( 'radio', 'my_radio' );

		$message = FrmFormsHelper::get_invalid_error_message(
			array(
				'form'   => $this->form,
				'errors' => array(
					'field' . $text_id     => 'Text is required',
					'field' . $select_id   => 'Select is required',
					'field' . $checkbox_id => 'Checkbox is required',
					'field' . $radio_id    => 'Radio is required',
				),
			)
		);

		// The base invalid message is wrapped in a span, and the links are inside a list.
		$this->assertStringContainsString( '<ul>', $message );

		// Links target the field container, which every field type renders, rather than an input
		// ID that only some field types have.
		$this->assertStringContainsString( $this->error_link_html( $text_id, 'Text is required' ), $message );
		$this->assertStringContainsString( $this->error_link_html( $select_id, 'Select is required' ), $message );
		$this->assertStringContainsString( $this->error_link_html( $checkbox_id, 'Checkbox is required' ), $message );
		$this->assertStringContainsString( $this->error_link_html( $radio_id, 'Radio is required' ), $message );
	}

	/**
	 * Field types that render no input matching the field key, or an input that cannot take focus,
	 * used to produce a link that went nowhere. Every type links to its container instead.
	 *
	 * @see FrmFormsHelper::get_invalid_error_message
	 */
	public function test_get_invalid_error_message_links_every_field_type() {
		$this->form = $this->factory->form->create_and_get();

		// The types reported as having broken links, plus the Lite types that always worked.
		$types = array( 'file', 'name', 'address', 'time', 'star', 'scale', 'nps', 'gdpr', 'ranking', 'likert', 'text', 'email' );

		$errors    = array();
		$field_ids = array();

		foreach ( $types as $type ) {
			$field_id                      = $this->create_field_with_key( $type, 'my_' . $type );
			$field_ids[ $type ]            = $field_id;
			$errors[ 'field' . $field_id ] = ucfirst( $type ) . ' is required';
		}

		$message = FrmFormsHelper::get_invalid_error_message(
			array(
				'form'   => $this->form,
				'errors' => $errors,
			)
		);

		foreach ( $types as $type ) {
			$this->assertStringContainsString(
				$this->error_link_html( $field_ids[ $type ], ucfirst( $type ) . ' is required' ),
				$message,
				'The ' . $type . ' field should link to its container.'
			);
		}

		// The old format guessed at an input ID from the field key. Nothing should use it anymore.
		$this->assertStringNotContainsString( 'href="#field_my_', $message );
	}

	/**
	 * A combo field such as name or address reports an error per sub field, keyed
	 * field{id}-{sub_field}. Those keys have their own container to link to.
	 *
	 * @see FrmFormsHelper::get_invalid_error_message
	 */
	public function test_get_invalid_error_message_handles_combo_sub_field_keys() {
		$this->form = $this->factory->form->create_and_get();
		$name_id    = $this->create_field_with_key( 'name', 'my_name' );

		$message = FrmFormsHelper::get_invalid_error_message(
			array(
				'form'   => $this->form,
				'errors' => array(
					'field' . $name_id . '-first' => 'First name is required',
					'field' . $name_id . '-last'  => 'Last name is required',
				),
			)
		);

		$this->assertStringContainsString(
			'<li><a class="frm_error_link" href="#frm_field_' . $name_id . '-first_container">First name is required</a></li>',
			$message
		);
		$this->assertStringContainsString(
			'<li><a class="frm_error_link" href="#frm_field_' . $name_id . '-last_container">Last name is required</a></li>',
			$message
		);
	}

	/**
	 * A combo sub field inside a repeater row (field{id}-{section_id}-{row}-{sub_field}) has no
	 * container of its own in the markup, so the link falls back to the row's field container.
	 *
	 * @see FrmFormsHelper::get_invalid_error_message
	 */
	public function test_get_invalid_error_message_handles_combo_sub_fields_in_repeater_rows() {
		$this->form = $this->factory->form->create_and_get();
		$name_id    = $this->create_field_with_key( 'name', 'repeated_name' );

		$message = FrmFormsHelper::get_invalid_error_message(
			array(
				'form'   => $this->form,
				'errors' => array(
					'field' . $name_id . '-55-2-first' => 'First name is required',
					'field' . $name_id . '-55-2-last'  => 'Last name is required',
				),
			)
		);

		$this->assertStringContainsString(
			'<li><a class="frm_error_link" href="#frm_field_' . $name_id . '-55-2_container">First name is required</a></li>',
			$message
		);
		$this->assertStringContainsString(
			'<li><a class="frm_error_link" href="#frm_field_' . $name_id . '-55-2_container">Last name is required</a></li>',
			$message
		);
	}

	/**
	 * A combo field flags the sub field that failed with an empty error, as a marker for the input
	 * rather than a message to show. Those must not become empty links in the summary.
	 *
	 * @see FrmFormsHelper::get_invalid_error_message
	 */
	public function test_get_invalid_error_message_skips_errors_with_no_message() {
		$this->form = $this->factory->form->create_and_get();
		$name_id    = $this->create_field_with_key( 'name', 'marker_name' );

		$message = FrmFormsHelper::get_invalid_error_message(
			array(
				'form'   => $this->form,
				'errors' => array(
					'field' . $name_id . '-first' => '',
					'field' . $name_id . '-last'  => '   ',
					'field' . $name_id            => 'Name is required',
				),
			)
		);

		$this->assertStringNotContainsString( '</a></li><li><a', str_replace( "\n", '', $message ) );
		$this->assertSame( 1, substr_count( $message, '<li>' ) );
		$this->assertStringContainsString( $this->error_link_html( $name_id, 'Name is required' ), $message );
	}

	/**
	 * The summary can be turned off entirely with a filter, leaving just the invalid message.
	 *
	 * @see FrmFormsHelper::get_invalid_error_message
	 */
	public function test_get_invalid_error_message_summary_can_be_filtered_off() {
		$this->form = $this->factory->form->create_and_get();
		$text_id    = $this->create_field_with_key( 'text', 'filtered_text' );

		add_filter( 'frm_show_clickable_field_errors', '__return_false' );

		$message = FrmFormsHelper::get_invalid_error_message(
			array(
				'form'   => $this->form,
				'errors' => array(
					'field' . $text_id => 'Text is required',
				),
			)
		);

		remove_filter( 'frm_show_clickable_field_errors', '__return_false' );

		$this->assertStringNotContainsString( '<ul>', $message );
		$this->assertStringNotContainsString( 'Text is required', $message );
	}

	/**
	 * Non-field errors such as 'form' or 'spam' have no input to link to and should be skipped.
	 *
	 * @see FrmFormsHelper::get_invalid_error_message
	 */
	public function test_get_invalid_error_message_skips_non_field_errors() {
		$this->form = $this->factory->form->create_and_get();
		$text_id    = $this->create_field_with_key( 'text', 'linkable_text' );

		$message = FrmFormsHelper::get_invalid_error_message(
			array(
				'form'   => $this->form,
				'errors' => array(
					'form'             => 'There was a problem with your submission.',
					'spam'             => 'Your entry appears to be spam!',
					'field' . $text_id => 'Text is required',
				),
			)
		);

		$this->assertStringContainsString( $this->error_link_html( $text_id, 'Text is required' ), $message );
		$this->assertStringNotContainsString( 'appears to be spam', $message );
		$this->assertStringNotContainsString( 'frm_field_spam', $message );
		$this->assertStringNotContainsString( 'frm_field_form_container', $message );
	}

	/**
	 * With no field errors there should be no list at all, only the base message.
	 *
	 * @see FrmFormsHelper::get_invalid_error_message
	 */
	public function test_get_invalid_error_message_without_errors_has_no_list() {
		$this->form = $this->factory->form->create_and_get();

		$message = FrmFormsHelper::get_invalid_error_message( array( 'form' => $this->form ) );

		$this->assertStringNotContainsString( '<ul>', $message );
		$this->assertStringNotContainsString( '<li>', $message );
	}

	/**
	 * Error messages may contain admin HTML, so unsafe markup is stripped while safe inline
	 * formatting is kept, and anchors are removed so they cannot nest inside the summary link.
	 *
	 * @see FrmFormsHelper::get_invalid_error_message
	 */
	public function test_get_invalid_error_message_sanitizes_error_html() {
		$this->form = $this->factory->form->create_and_get();
		$text_id    = $this->create_field_with_key( 'text', 'escape_test' );

		$message = FrmFormsHelper::get_invalid_error_message(
			array(
				'form'   => $this->form,
				'errors' => array(
					'field' . $text_id => '<strong>Name</strong> is required<script>alert(1)</script><a href="https://evil.test">x</a>',
				),
			)
		);

		// Scripts are removed entirely.
		$this->assertStringNotContainsString( '<script', $message );
		// Anchors in the message are stripped so they cannot nest inside the summary link.
		$this->assertStringNotContainsString( 'https://evil.test', $message );
		// The only anchor present is the summary link itself.
		$this->assertSame( 1, substr_count( $message, '<a ' ) );
		// Safe inline formatting from the admin message is preserved.
		$this->assertStringContainsString( '<strong>Name</strong> is required', $message );
	}

	/**
	 * Hidden and user ID fields render as hidden inputs that cannot receive focus, so their
	 * errors should be listed as plain text instead of a link that would go nowhere.
	 *
	 * @see FrmFormsHelper::get_invalid_error_message
	 */
	public function test_get_invalid_error_message_does_not_link_hidden_fields() {
		$this->form = $this->factory->form->create_and_get();

		$hidden_id = $this->create_field_with_key( 'hidden', 'my_hidden' );
		$user_id   = $this->create_field_with_key( 'user_id', 'my_user_id' );
		$text_id   = $this->create_field_with_key( 'text', 'visible_text' );

		$message = FrmFormsHelper::get_invalid_error_message(
			array(
				'form'   => $this->form,
				'errors' => array(
					'field' . $hidden_id => 'Hidden is required',
					'field' . $user_id   => 'User ID is required',
					'field' . $text_id   => 'Text is required',
				),
			)
		);

		// Hidden and user ID errors appear as plain list items, with no anchor to a non-focusable input.
		$this->assertStringContainsString( '<li>Hidden is required</li>', $message );
		$this->assertStringContainsString( '<li>User ID is required</li>', $message );
		$this->assertStringNotContainsString( 'frm_field_' . $hidden_id . '_container', $message );
		$this->assertStringNotContainsString( 'frm_field_' . $user_id . '_container', $message );

		// A normal field in the same summary is still a link.
		$this->assertStringContainsString( $this->error_link_html( $text_id, 'Text is required' ), $message );
	}

	/**
	 * A repeater style error key (field{id}-{section_id}-{row}) should link to the field in the
	 * correct row. A repeater row container carries the same suffix the error key does.
	 *
	 * @see FrmFormsHelper::get_invalid_error_message
	 */
	public function test_get_invalid_error_message_handles_repeater_row_keys() {
		$this->form = $this->factory->form->create_and_get();
		$text_id    = $this->create_field_with_key( 'text', 'repeated_text' );

		$message = FrmFormsHelper::get_invalid_error_message(
			array(
				'form'   => $this->form,
				'errors' => array(
					'field' . $text_id . '-55-2' => 'Repeated text is required',
				),
			)
		);

		$this->assertStringContainsString(
			'<li><a class="frm_error_link" href="#frm_field_' . $text_id . '-55-2_container">Repeated text is required</a></li>',
			$message
		);
	}

	/**
	 * The message wrapper defaults to role="status" but can be switched to role="alert" for errors,
	 * so the ajax error summary is announced the same way as the non-ajax one.
	 *
	 * @see FrmFormsHelper::get_success_message
	 */
	public function test_get_success_message_role() {
		$form = $this->factory->form->create_and_get();

		$default = FrmFormsHelper::get_success_message(
			array(
				'message'  => 'Saved.',
				'form'     => $form,
				'entry_id' => 0,
				'class'    => 'frm_message',
			)
		);
		$this->assertStringContainsString( 'role="status"', $default );

		$alert = FrmFormsHelper::get_success_message(
			array(
				'message'  => 'Please correct the errors.',
				'form'     => $form,
				'entry_id' => 0,
				'class'    => FrmFormsHelper::form_error_class(),
				'role'     => 'alert',
			)
		);
		$this->assertStringContainsString( 'role="alert"', $alert );
		$this->assertStringNotContainsString( 'role="status"', $alert );
	}

	/**
	 * The list item a linkable field error should produce.
	 *
	 * @param int    $field_id ID of the field the error belongs to.
	 * @param string $error    Error message text.
	 *
	 * @return string
	 */
	private function error_link_html( $field_id, $error ) {
		return '<li><a class="frm_error_link" href="#frm_field_' . $field_id . '_container">' . $error . '</a></li>';
	}

	/**
	 * @param string $type
	 * @param string $field_key
	 *
	 * @return int
	 */
	private function create_field_with_key( $type, $field_key ) {
		return $this->factory->field->create(
			array(
				'form_id'   => $this->form->id,
				'type'      => $type,
				'field_key' => $field_key,
			)
		);
	}

	public function test_is_error_summary_active_for_form() {
		$form = $this->factory->form->create_and_get();

		$this->assertTrue( FrmFormsHelper::is_error_summary_active_for_form( $form ) );

		add_filter( 'frm_show_clickable_field_errors', '__return_false' );
		$this->assertFalse( FrmFormsHelper::is_error_summary_active_for_form( $form ) );
		remove_filter( 'frm_show_clickable_field_errors', '__return_false' );
	}

	public function test_get_error_config_for_form_matches_active_summary() {
		$form = $this->factory->form->create_and_get();

		$this->assertSame(
			array(
				'includeAlertRole'  => false,
				'focusFirstError'   => false,
				'focusErrorSummary' => true,
			),
			FrmFormsHelper::get_error_config_for_form( $form )
		);

		add_filter( 'frm_show_clickable_field_errors', '__return_false' );

		$this->assertSame(
			array(
				'includeAlertRole'  => true,
				'focusFirstError'   => true,
				'focusErrorSummary' => false,
			),
			FrmFormsHelper::get_error_config_for_form( $form )
		);

		remove_filter( 'frm_show_clickable_field_errors', '__return_false' );
	}

	public function test_get_success_message_adds_tabindex_only_for_alert_role() {
		$form = $this->factory->form->create_and_get();

		$alert_html = FrmFormsHelper::get_success_message(
			array(
				'message'  => 'Oops',
				'form'     => $form,
				'entry_id' => 0,
				'class'    => 'frm_error_style',
				'role'     => 'alert',
			)
		);
		$this->assertStringContainsString( 'tabindex="-1"', $alert_html );

		$status_html = FrmFormsHelper::get_success_message(
			array(
				'message'  => 'Thanks',
				'form'     => $form,
				'entry_id' => 0,
				'class'    => 'frm_message',
			)
		);
		$this->assertStringNotContainsString( 'tabindex="-1"', $status_html );
	}

	/**
	 * A non-alert message also becomes focusable when the caller marks it via `focusable`
	 * (the AJAX success path, so js/formidable.js can focus the message after submit) —
	 * on top of, not instead of, the alert-role case above.
	 *
	 * @covers FrmFormsHelper::get_success_message
	 */
	public function test_get_success_message_adds_tabindex_when_focusable() {
		$form = $this->factory->form->create_and_get();

		$focusable_html = FrmFormsHelper::get_success_message(
			array(
				'message'   => 'Thanks',
				'form'      => $form,
				'entry_id'  => 0,
				'class'     => 'frm_message',
				'focusable' => true,
			)
		);
		$this->assertStringContainsString( 'tabindex="-1"', $focusable_html );
	}

	/**
	 * @covers FrmFormsHelper::should_ajax_load_builder
	 */
	public function test_should_ajax_load_builder() {
		$threshold = FrmFormsHelper::AJAX_BUILDER_FIELD_THRESHOLD;

		$this->assertFalse( FrmFormsHelper::should_ajax_load_builder( $threshold, 1 ), 'A form at the threshold should not load with AJAX.' );
		$this->assertTrue( FrmFormsHelper::should_ajax_load_builder( $threshold + 1, 1 ), 'A form over the threshold should load with AJAX.' );

		add_filter( 'frm_ajax_load_form_builder', '__return_false' );
		$this->assertFalse( FrmFormsHelper::should_ajax_load_builder( 1000, 1 ), '__return_false should turn AJAX loading off for long forms.' );
		remove_filter( 'frm_ajax_load_form_builder', '__return_false' );

		add_filter( 'frm_ajax_load_form_builder', '__return_true' );
		$this->assertTrue( FrmFormsHelper::should_ajax_load_builder( 1, 1 ), '__return_true should turn AJAX loading on for short forms.' );
		remove_filter( 'frm_ajax_load_form_builder', '__return_true' );
	}

	/**
	 * @covers FrmFormsHelper::count_fields_without_submit
	 */
	public function test_count_fields_without_submit() {
		$fields = array(
			(object) array( 'type' => 'text' ),
			array( 'type' => 'email' ),
			(object) array( 'type' => FrmSubmitHelper::FIELD_TYPE ),
		);

		$this->assertSame( 2, FrmFormsHelper::count_fields_without_submit( $fields ) );
		$this->assertSame( 0, FrmFormsHelper::count_fields_without_submit( array() ) );
	}

	/**
	 * @covers FrmFormsHelper::get_builder_context
	 */
	public function test_get_builder_context() {
		$fields = array(
			(object) array(
				'id'            => 7,
				'name'          => '<b>Quantity</b>',
				'field_options' => array(
					'calc'            => '[5] * 2',
					'admin_only'      => array( 'administrator' ),
					'adv_logic_rules' => '{"rules":[]}',
					'size'            => '10',
				),
			),
			(object) array(
				'id'            => 8,
				'name'          => 'Notes',
				'field_options' => array(),
			),
		);

		$context = FrmFormsHelper::get_builder_context( $fields );

		$this->assertContains( 'hide_field', $context['keys'] );
		$this->assertContains( 'admin_only', $context['keys'] );
		$this->assertSame( 'Quantity', $context['fields'][7]['name'] );
		$this->assertTrue( $context['fields'][7]['has_rules'] );
		$this->assertSame(
			array(
				'calc'       => '[5] * 2',
				'admin_only' => array( 'administrator' ),
			),
			$context['fields'][7]['options'],
			'Only the listed option keys should be sent to the builder.'
		);
		$this->assertFalse( $context['fields'][8]['has_rules'] );
		$this->assertSame( array(), $context['fields'][8]['options'] );
		$this->assertSame( array(), FrmFormsHelper::get_builder_context( array() )['fields'] );
	}

	/**
	 * @covers FrmFormsHelper::auto_add_end_section_fields
	 */
	public function test_auto_add_end_section_fields_only_builds_values_when_needed() {
		$form_id = $this->factory->form->create();
		$form    = FrmForm::getOne( $form_id );
		$created = 0;
		$counter = function ( $values ) use ( &$created ) {
			++$created;
			return $values;
		};

		$this->factory->field->create(
			array(
				'form_id'     => $form_id,
				'type'        => 'divider',
				'field_order' => 10,
			)
		);
		$this->factory->field->create(
			array(
				'form_id'     => $form_id,
				'type'        => 'end_divider',
				'field_order' => 11,
			)
		);

		add_filter( 'frm_before_field_created', $counter );

		$reset_fields = false;
		FrmFormsHelper::auto_add_end_section_fields( $form, FrmField::get_all_for_form( $form_id ), $reset_fields );

		$this->assertSame( 0, $created, 'A form whose sections are all closed should not build end section values.' );
		$this->assertFalse( $reset_fields );

		// A section without an end needs one, at the position right after it.
		$this->factory->field->create(
			array(
				'form_id'     => $form_id,
				'type'        => 'divider',
				'field_order' => 12,
			)
		);
		$created = 0;

		FrmFormsHelper::auto_add_end_section_fields( $form, FrmField::get_all_for_form( $form_id ), $reset_fields );

		remove_filter( 'frm_before_field_created', $counter );

		$end_sections = FrmField::get_all_types_in_form( $form_id, 'end_divider' );
		$orders       = array_map( 'intval', wp_list_pluck( $end_sections, 'field_order' ) );

		sort( $orders );
		$this->assertSame( 1, $created, 'The end section values should be built once, for the new end section.' );
		$this->assertTrue( $reset_fields );
		$this->assertSame( array( 11, 13 ), $orders );
	}

	/**
	 * @covers FrmFormsHelper::auto_add_end_section_fields
	 */
	public function test_auto_add_end_section_fields_builds_values_once_for_several_sections() {
		$form_id = $this->factory->form->create();
		$form    = FrmForm::getOne( $form_id );
		$created = 0;
		$counter = function ( $values ) use ( &$created ) {
			++$created;
			return $values;
		};

		// Two sections without an end, so two end sections are created in the same pass.
		foreach ( array( 'divider', 'text', 'divider', 'text' ) as $index => $type ) {
			$this->factory->field->create(
				array(
					'form_id'     => $form_id,
					'type'        => $type,
					'field_order' => $index + 1,
				)
			);
		}

		add_filter( 'frm_before_field_created', $counter );

		$reset_fields = false;
		FrmFormsHelper::auto_add_end_section_fields( $form, FrmField::get_all_for_form( $form_id ), $reset_fields );

		remove_filter( 'frm_before_field_created', $counter );

		$this->assertCount( 2, FrmField::get_all_types_in_form( $form_id, 'end_divider' ) );
		$this->assertSame( 1, $created, 'The end section values should be built once and reused for every new end section.' );
		$this->assertTrue( $reset_fields );
	}

	/**
	 * Screens narrower than 1200px hide the form name in the switcher, so the toggle needs a name of its own.
	 */
	public function test_form_switcher_toggle_has_accessible_name() {
		$form_id = $this->factory->form->create( array( 'name' => 'Contact us' ) );
		$this->factory->form->create();

		ob_start();
		FrmFormsHelper::form_switcher( FrmForm::getOne( $form_id ) );
		$html = ob_get_clean();

		$this->assertStringContainsString( 'id="frm-navbarDrop" class="frm-dropdown-toggle" data-toggle="dropdown" aria-label="Contact us"', $html );
	}

	/**
	 * @covers FrmFormsHelper::hide_screen_reader_legend
	 */
	public function test_hide_screen_reader_legend() {
		$this->assertSame(
			'<legend aria-hidden="true" class="frm_screen_reader">Contact</legend><h3 class="frm_form_title">Contact</h3>',
			FrmFormsHelper::hide_screen_reader_legend( '<legend class="frm_screen_reader">Contact</legend><h3 class="frm_form_title">Contact</h3>' ),
			'The screen reader only legend should be hidden from assistive technology.'
		);

		$visible_legend = '<legend class="my_title">Contact</legend>';
		$this->assertSame( $visible_legend, FrmFormsHelper::hide_screen_reader_legend( $visible_legend ), 'A visible custom legend should not change.' );

		$already_hidden = '<legend class="frm_screen_reader" aria-hidden="false">Contact</legend>';
		$this->assertSame( $already_hidden, FrmFormsHelper::hide_screen_reader_legend( $already_hidden ), 'An existing aria-hidden attribute should not be duplicated.' );

		$spaced_hidden = '<legend aria-hidden = "false" class="frm_screen_reader">Contact</legend>';
		$this->assertSame( $spaced_hidden, FrmFormsHelper::hide_screen_reader_legend( $spaced_hidden ), 'An existing aria-hidden with spaces around = should not be duplicated.' );

		$similar_class = '<legend class="frm_screen_reader-custom">Contact</legend>';
		$this->assertSame( $similar_class, FrmFormsHelper::hide_screen_reader_legend( $similar_class ), 'A class that only starts with frm_screen_reader should not change.' );
	}

	/**
	 * @covers FrmFormsHelper::maybe_add_form_aria_label
	 */
	public function test_maybe_add_form_aria_label() {
		$form = (object) array( 'name' => 'Contact "Us" <b>now</b>' );

		$this->assertSame( ' data-x="1" aria-label="Contact &quot;Us&quot; now"', FrmFormsHelper::maybe_add_form_aria_label( ' data-x="1"', $form ) );
		$this->assertSame( ' aria-label="Preview"', FrmFormsHelper::maybe_add_form_aria_label( ' aria-label="Preview"', $form ), 'An existing aria-label should win.' );
		$this->assertSame( ' aria-labelledby="t"', FrmFormsHelper::maybe_add_form_aria_label( ' aria-labelledby="t"', $form ), 'An existing aria-labelledby should win.' );
		$this->assertSame( '', FrmFormsHelper::maybe_add_form_aria_label( '', (object) array( 'name' => '' ) ), 'A form without a name gets no label.' );
		$this->assertSame(
			' aria-label = "Preview"',
			FrmFormsHelper::maybe_add_form_aria_label( ' aria-label = "Preview"', $form ),
			'An existing aria-label with spaces around = should win.'
		);
		$this->assertSame(
			' data-aria-label="x" aria-label="Contact &quot;Us&quot; now"',
			FrmFormsHelper::maybe_add_form_aria_label( ' data-aria-label="x"', $form ),
			'A data-aria-label attribute is not a label.'
		);
	}

	public function test_rendered_form_fieldset_does_not_name_a_group() {
		$form_id = $this->factory->form->get_id_by_key( $this->contact_form_key );
		$form    = FrmForm::getOne( $form_id );
		$html    = FrmFormsController::get_form_shortcode( array( 'id' => $form_id ) );

		$this->assertStringContainsString( '<fieldset role="none">', $html );
		$this->assertStringContainsString( 'aria-label="' . esc_attr( $form->name ) . '"', $html );
		$this->assertStringContainsString( '<legend aria-hidden="true" class="frm_screen_reader">', $html );
	}

	public function test_rendered_form_without_form_tag_keeps_fieldset_group() {
		$form_id = $this->factory->form->get_id_by_key( $this->contact_form_key );

		add_filter( 'frm_include_form_tag', '__return_false' );
		$html = FrmFormsController::get_form_shortcode( array( 'id' => $form_id ) );
		remove_filter( 'frm_include_form_tag', '__return_false' );

		$this->assertStringNotContainsString( '<form ', $html );
		$this->assertStringContainsString( '<fieldset>', $html, 'Without a form tag the fieldset should still name a group.' );
		$this->assertStringNotContainsString( 'role="none"', $html );
		$this->assertStringContainsString( '<legend class="frm_screen_reader">', $html, 'Without a form tag the legend should stay readable.' );
	}
}
