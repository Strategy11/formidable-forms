<?php

/**
 * @group ajax
 * @group free
 *
 * @covers FrmAppHelper
 * @covers FrmField
 * @covers FrmFieldsController
 */
#[\PHPUnit\Framework\Attributes\Group( 'ajax' )]
#[\PHPUnit\Framework\Attributes\Group( 'free' )]
#[\PHPUnit\Framework\Attributes\CoversClass( FrmAppHelper::class )]
#[\PHPUnit\Framework\Attributes\CoversClass( FrmField::class )]
#[\PHPUnit\Framework\Attributes\CoversClass( FrmFieldsController::class )]
class test_FrmFieldsAjax extends FrmAjaxUnitTest {

	protected $form_id = 0;

	protected $user_id = 0;

	public function setUp(): void {
		parent::setUp();

		// Set a user so the $post has 'post_author'
		$this->user_id = $this->factory->user->create( array( 'role' => 'administrator' ) );
		wp_set_current_user( $this->user_id );
		FrmAppHelper::maybe_add_permissions();
		// maybe_add_permissions() grants the cap via a separate WP_User
		// instance, which doesn't refresh the cached current user - add it
		// directly so current_user_can() (used by import_options()'s own
		// is_admin()/current_user_can() gate) sees it.
		wp_get_current_user()->add_cap( 'frm_edit_forms' );

		$form = $this->factory->form->create_and_get();
		$this->assertNotEmpty( $form );
		$this->form_id = $form->id;
		$this->assertIsNumeric( $this->form_id );
	}

	public function test_create() {
		$_POST = array(
			'action'     => 'frm_insert_field',
			'nonce'      => wp_create_nonce( 'frm_ajax' ),
			'form_id'    => $this->form_id,
			'field_type' => 'text', // Create text field.
		);

		try {
			$this->_handleAjax( 'frm_insert_field' );
		} catch ( WPAjaxDieContinueException $e ) {
			unset( $e );
		}

		global $wpdb;
		$this->field_id = $wpdb->insert_id;

		$this->assertIsNumeric( $this->field_id );
		$this->assertNotEmpty( $this->field_id );

		// Make sure the field exists
		$field = FrmField::getOne( $this->field_id );
		$this->assertIsObject( $field );
	}

	/**
	 * Test duplicating a text field
	 *
	 * @see FrmFieldsController::duplicate
	 * @see FrmField::duplicate
	 */
	public function test_duplicating_text_field() {
		$this->assertTrue( current_user_can( 'frm_edit_forms' ), 'User does not have permission' );

		$format         = '^([a-zA-Z]\d{4})$';
		$original_field = $this->factory->field->create_and_get(
			array(
				'form_id'       => $this->form_id,
				'type'          => 'text',
				'field_options' => array(
					'format'     => $format,
					'in_section' => 0,
				),
			)
		);
		$this->assertNotEmpty( $original_field->id );
		$this->assertSame( $format, $original_field->field_options['format'] );

		$_POST = array(
			'action'   => 'frm_duplicate_field',
			'nonce'    => wp_create_nonce( 'frm_ajax' ),
			'field_id' => $original_field->id,
			'form_id'  => $original_field->form_id,
		);

		$response = $this->trigger_action( 'frm_duplicate_field' );
		$this->assertStringContainsString( '<input type="hidden" name="frm_fields_submitted[]" ', $response, 'Field was not created in form ' . $original_field->form_id . ' duplicated from field ' . $original_field->id ); // phpcs:ignore SlevomatCodingStandard.Files.LineLength.LineTooLong

		global $frm_duplicate_ids;
		$this->assertNotEmpty( $frm_duplicate_ids );
		$this->assertTrue( isset( $frm_duplicate_ids[ $original_field->id ] ), 'No id saved for duplicated field.' );
		$newest_field_id = $frm_duplicate_ids[ $original_field->id ];

		// Make sure the field exists.
		$field = FrmField::getOne( $newest_field_id );
		$this->assertIsObject( $field, 'Field id ' . $newest_field_id . ' does not exist' );
		$this->assertSame( $format, $field->field_options['format'] );

		self::check_in_section_variable( $field, 0 );
	}

	public function test_load_field_separates_settings_only_for_supported_fields_when_requested() {
		$field_ids = array();

		foreach ( array( 'text', 'submit', 'textarea' ) as $type ) {
			$field_ids[ $type ] = $this->factory->field->create(
				array(
					'form_id' => $this->form_id,
					'type'    => $type,
				)
			);
		}

		$_POST    = array(
			'action'         => 'frm_load_field',
			'nonce'          => wp_create_nonce( 'frm_ajax' ),
			'form_id'        => $this->form_id,
			'field_ids'      => array_values( $field_ids ),
			'defer_settings' => 1,
		);
		$response = json_decode( $this->trigger_action( 'frm_load_field' ), true );
		$this->assertIsArray( $response );

		foreach ( $field_ids as $type => $field_id ) {
			$loaded = $response[ $field_id ];
			$this->assertSame( $type, $loaded['type'] );

			if ( 'submit' === $type ) {
				$this->assertArrayNotHasKey( 'settingsHtml', $loaded );
				$this->assertStringContainsString( 'id="frm-single-settings-' . $field_id . '"', $loaded['html'] );
				continue;
			}
			$this->assertStringNotContainsString( 'id="frm-single-settings-', $loaded['html'] );
			$this->assertStringContainsString( 'id="frm-single-settings-' . $field_id . '"', $loaded['settingsHtml'] );
			$this->assertStringNotContainsString( 'frm-deferred-settings-meta', $loaded['html'] );
			$this->assertSame( $type, $loaded['settingsMeta']['type'] );
		}
	}

	/**
	 * The batch field load defers tooltip text and ships it in its own JSON response,
	 * since admin_footer never runs to print it on admin-ajax.php.
	 *
	 * @see FrmFieldsController::load_field
	 * @see FrmAppHelper::get_tooltip_attr
	 */
	public function test_load_field_defers_tooltips() {
		$field_ids = array(
			$this->factory->field->create(
				array(
					'form_id' => $this->form_id,
					'type'    => 'text',
				)
			),
			$this->factory->field->create(
				array(
					'form_id' => $this->form_id,
					'type'    => 'text',
				)
			),
		);

		$_POST = array(
			'action'    => 'frm_load_field',
			'nonce'     => wp_create_nonce( 'frm_ajax' ),
			'form_id'   => $this->form_id,
			'field_ids' => $field_ids,
		);

		$response = json_decode( $this->trigger_action( 'frm_load_field' ), true );
		$this->assertIsArray( $response );
		$this->assertArrayHasKey( 'tooltips', $response );
		$this->assertNotEmpty( $response['tooltips'] );

		foreach ( $response['tooltips'] as $key => $text ) {
			$this->assertMatchesRegularExpression( '/^t[0-9a-f]{8}$/', $key );
			$this->assertSame( 't' . substr( md5( $text ), 0, 8 ), $key, 'The key must be a hash of the text so batches never collide.' );
		}

		$keys_per_field = array();

		foreach ( $field_ids as $field_id ) {
			$html = $response[ $field_id ]['html'];
			$this->assertArrayNotHasKey( 'settingsHtml', $response[ $field_id ] );
			$this->assertStringContainsString( 'id="frm-single-settings-' . $field_id . '"', $html );
			preg_match_all( '/data-tip-key="([^"]+)"/', $html, $matches );
			$this->assertNotEmpty( $matches[1], 'Field ' . $field_id . ' has no deferred tooltips.' );

			foreach ( $matches[1] as $key ) {
				$this->assertArrayHasKey( $key, $response['tooltips'], 'The response is missing the text for ' . $key . '.' );
			}

			$keys_per_field[] = $matches[1];
		}

		// Two fields of the same type carry the same tooltips, so they share every key.
		$this->assertSame( $keys_per_field[0], $keys_per_field[1] );
	}

	/**
	 * Other builder ajax requests have nothing to ship deferred text with, so they keep the title.
	 *
	 * @see FrmAppHelper::get_tooltip_attr
	 */
	public function test_insert_field_keeps_tooltip_title() {
		$_POST = array(
			'action'     => 'frm_insert_field',
			'nonce'      => wp_create_nonce( 'frm_ajax' ),
			'form_id'    => $this->form_id,
			'field_type' => 'text',
		);

		$response = $this->trigger_action( 'frm_insert_field' );
		$this->assertStringContainsString( 'frm_help', $response );
		$this->assertStringNotContainsString( 'data-tip-key', $response );
	}

	public function test_import_options_drops_blanks_without_disturbing_other_key() {
		$field = $this->factory->field->create_and_get(
			array(
				'form_id'       => $this->form_id,
				'type'          => 'checkbox',
				'field_options' => array( 'other' => '1' ),
				'options'       => array(
					array(
						'label' => 'Existing',
						'value' => 'existing-value',
					),
					'other_2' => 'Other',
				),
			)
		);

		$_POST = array(
			'action'   => 'frm_import_options',
			'nonce'    => wp_create_nonce( 'frm_ajax' ),
			'field_id' => $field->id,
			'opts'     => "One\n\nTwo",
			'separate' => 'false',
		);

		$response = $this->trigger_action( 'frm_import_options' );

		// The merged-back "other_2" option renders via a Pro-only view
		// (FrmProAppHelper's other-option.php), a no-op with Pro inactive
		// here, so it never appears as its own row - but if blank-line
		// filtering reindexed it into a plain integer key, it would leak
		// through as a normal option labeled "Other" instead. Asserting
		// its exact absence from a normal render is what proves the
		// "other_" key survived the filtering intact.
		preg_match_all( '/\[label\]" value="([^"]*)"/', $response, $matches );
		// First match is always the hidden "New Option" template row
		// (FrmFieldsHelper::hidden_field_option()), not a real option.
		$this->assertSame( array( 'One', 'Two' ), array_slice( $matches[1], 1 ) );
	}

	public function test_import_options_separate_value_drops_blank_value_but_keeps_blank_label() {
		$field = $this->factory->field->create_and_get(
			array(
				'form_id'       => $this->form_id,
				'type'          => 'radio',
				'field_options' => array( 'other' => '1' ),
				'options'       => array(
					array(
						'label' => 'Existing',
						'value' => 'existing-value',
					),
					'other_2' => 'Other',
				),
			)
		);

		$_POST = array(
			'action'   => 'frm_import_options',
			'nonce'    => wp_create_nonce( 'frm_ajax' ),
			'field_id' => $field->id,
			// "Blank|" (blank value) drops; "|no-label" (blank label, real
			// value) survives - it's a legitimate option, not a collision.
			'opts'     => "One|1\nBlank|\n|no-label\nTwo|2",
			'separate' => 'true',
		);

		$response = $this->trigger_action( 'frm_import_options' );

		preg_match_all( '/\[label\]" value="([^"]*)"/', $response, $matches );
		$this->assertSame( array( 'One', '', 'Two' ), array_slice( $matches[1], 1 ) );
	}

	public function test_import_options_keeps_leading_blank_for_select_with_or_without_placeholder() {
		foreach ( array( array(), array( 'placeholder' => 'Choose one' ) ) as $field_options ) {
			$field = $this->factory->field->create_and_get(
				array(
					'form_id'       => $this->form_id,
					'type'          => 'select',
					'field_options' => $field_options,
				)
			);

			$this->assertSame( array( '', 'One', 'Two' ), $this->import_options_labels( $field->id, "\nOne\n\nTwo", 'false' ) );
		}
	}

	public function test_import_options_drops_leading_blank_for_multiple_select_and_radio() {
		$multiple = $this->factory->field->create_and_get(
			array(
				'form_id'       => $this->form_id,
				'type'          => 'select',
				'field_options' => array( 'multiple' => '1' ),
			)
		);
		$radio    = $this->factory->field->create_and_get(
			array(
				'form_id' => $this->form_id,
				'type'    => 'radio',
			)
		);

		$this->assertSame( array( 'One', 'Two' ), $this->import_options_labels( $multiple->id, "\nOne\nTwo", 'false' ) );
		$this->assertSame( array( 'One', 'Two' ), $this->import_options_labels( $radio->id, "\nOne\nTwo", 'false' ) );
	}

	public function test_import_options_keeps_leading_label_only_row_for_separate_value_select() {
		$field = $this->factory->field->create_and_get(
			array(
				'form_id' => $this->form_id,
				'type'    => 'select',
			)
		);

		$this->assertSame( array( 'Select', 'One', 'Two' ), $this->import_options_labels( $field->id, "Select|\nOne|1\nTwo|2", 'true' ) );
		$this->assertSame( array( '', 'Yes', 'No' ), $this->import_options_labels( $field->id, "|\nYes|1\nNo|0", 'true' ) );
		// A blank-value row anywhere but first is the pre-selected collision.
		$this->assertSame( array( 'One', 'Two' ), $this->import_options_labels( $field->id, "One|1\nMaybe|\nTwo|2", 'true' ) );
	}

	public function test_import_options_drops_leading_label_only_row_for_separate_value_radio() {
		$field = $this->factory->field->create_and_get(
			array(
				'form_id' => $this->form_id,
				'type'    => 'radio',
			)
		);

		$this->assertSame( array( 'One', 'Two' ), $this->import_options_labels( $field->id, "Select|\nOne|1\nTwo|2", 'true' ) );
	}

	public function test_import_options_all_blank_textarea_keeps_saved_options() {
		$saved = array(
			array(
				'label' => 'Alpha',
				'value' => 'a',
			),
			array(
				'label' => 'Beta',
				'value' => 'b',
			),
		);

		foreach ( array( 'radio', 'checkbox', 'select' ) as $type ) {
			$field = $this->factory->field->create_and_get(
				array(
					'form_id' => $this->form_id,
					'type'    => $type,
					'options' => $saved,
				)
			);

			foreach ( array( '', "\n", "\n \n" ) as $opts ) {
				$this->assertSame( array( 'Alpha', 'Beta' ), $this->import_options_labels( $field->id, $opts, 'false' ), $type );
			}

			// Separate values with no value on any row, including a lone "Select|" first row on a dropdown.
			foreach ( array( '|', "Select|\nMaybe|", "\n|\n" ) as $opts ) {
				$this->assertSame( array( 'Alpha', 'Beta' ), $this->import_options_labels( $field->id, $opts, 'true' ), $type );
			}
		}
	}

	public function test_import_options_all_blank_textarea_keeps_saved_options_and_other_option() {
		$field = $this->factory->field->create_and_get(
			array(
				'form_id'       => $this->form_id,
				'type'          => 'checkbox',
				'field_options' => array( 'other' => '1' ),
				'options'       => array(
					array(
						'label' => 'Existing',
						'value' => 'existing-value',
					),
					'other_1' => 'Other',
				),
			)
		);

		// The "Other" option renders through a Pro-only view, so only "Existing" is listed here, and not twice.
		$this->assertSame( array( 'Existing' ), $this->import_options_labels( $field->id, "\n", 'false' ) );
	}

	public function test_import_options_all_blank_textarea_without_saved_options_keeps_one_blank_option() {
		$field = $this->factory->field->create_and_get(
			array(
				'form_id' => $this->form_id,
				'type'    => 'radio',
				'options' => array(),
			)
		);

		$this->assertSame( array( '' ), $this->import_options_labels( $field->id, "\n \n", 'false' ) );
	}

	/**
	 * Runs frm_import_options for a field and returns the rendered option
	 * labels, dropping the hidden "New Option" template row.
	 *
	 * @param int    $field_id
	 * @param string $opts
	 * @param string $separate
	 *
	 * @return array
	 */
	private function import_options_labels( $field_id, $opts, $separate ) {
		$_POST = array(
			'action'   => 'frm_import_options',
			'nonce'    => wp_create_nonce( 'frm_ajax' ),
			'field_id' => $field_id,
			'opts'     => $opts,
			'separate' => $separate,
		);

		// The AJAX harness appends to the last response across calls.
		$this->_last_response = '';
		$response             = $this->trigger_action( 'frm_import_options' );

		preg_match_all( '/\[label\]" value="([^"]*)"/', $response, $matches );

		return array_slice( $matches[1], 1 );
	}

	/**
	 * @see FrmFieldsController::load_field_settings
	 */
	public function test_load_field_settings_requires_permission() {
		wp_set_current_user( $this->factory->user->create( array( 'role' => 'subscriber' ) ) );

		$_POST    = $this->get_load_field_settings_request( array( $this->create_text_field() ) );
		$response = $this->trigger_action( 'frm_load_field_settings' );
		$this->assertSame( FrmAppHelper::get_settings()->admin_permission, $response );
		$this->assertStringNotContainsString( 'frm-single-settings-', (string) $this->_last_response );
	}

	/**
	 * @see FrmFieldsController::load_field_settings
	 */
	public function test_load_field_settings_requires_nonce() {
		$field_id = $this->create_text_field();

		foreach ( array( 'invalid', null ) as $nonce ) {
			$_POST = $this->get_load_field_settings_request( array( $field_id ) );

			if ( null === $nonce ) {
				unset( $_POST['nonce'] );
			} else {
				$_POST['nonce'] = $nonce;
			}

			$_REQUEST = $_POST;

			$this->_last_response = '';
			$this->assertSame( '-1', $this->trigger_action( 'frm_load_field_settings' ) );
		}
	}

	/**
	 * @see FrmFieldsController::load_field_settings
	 */
	public function test_load_field_settings_rejects_incomplete_request() {
		$field_id = $this->create_text_field();
		$requests = array(
			'missing form id'   => array( 'form_id' => 0 ),
			'empty field ids'   => array( 'field_ids' => array() ),
			'missing field ids' => array( 'field_ids' => null ),
		);

		foreach ( $requests as $label => $changes ) {
			$_POST = array_filter(
				array_merge( $this->get_load_field_settings_request( array( $field_id ) ), $changes ),
				static function ( $value ) {
					return null !== $value;
				}
			);

			$this->_last_response = '';
			$response             = json_decode( $this->trigger_action( 'frm_load_field_settings' ), true );
			$this->assertSame( array( 'success' => false ), $response, $label );
		}
	}

	/**
	 * @see FrmFieldsController::load_field_settings
	 */
	public function test_load_field_settings_returns_requested_fields() {
		$field_ids     = array( $this->create_text_field(), $this->create_text_field( 'textarea' ) );
		$other_form_id = $this->factory->form->create();
		$other_field   = $this->create_text_field( 'text', $other_form_id );
		$_POST         = $this->get_load_field_settings_request( array_merge( $field_ids, array( $other_field ) ) );
		$response      = json_decode( $this->trigger_action( 'frm_load_field_settings' ), true );
		$this->assertTrue( $response['success'] );

		$settings = $response['data']['settings'];
		$this->assertSame( $field_ids, array_keys( $settings ) );
		$this->assertArrayNotHasKey( $other_field, $settings, 'A field from another form must not be returned.' );

		foreach ( $field_ids as $field_id ) {
			$this->assertStringContainsString( 'id="frm-single-settings-' . $field_id . '"', $settings[ $field_id ] );
			// Only the settings are sent, since the browser already drew the preview.
			$this->assertStringNotContainsString( 'id="frm_field_id_' . $field_id . '"', $settings[ $field_id ] );
		}

		$this->assertArrayHasKey( 'tooltips', $response['data'] );
		$this->assertArrayHasKey( 'selectOptions', $response['data'] );
	}

	/**
	 * @param string $type    The field type.
	 * @param int    $form_id The form to add the field to. Defaults to the test form.
	 *
	 * @return int
	 */
	private function create_text_field( $type = 'text', $form_id = 0 ) {
		return $this->factory->field->create(
			array(
				'form_id' => $form_id ? $form_id : $this->form_id,
				'type'    => $type,
			)
		);
	}

	/**
	 * @param int[] $field_ids The fields to request settings for.
	 *
	 * @return array
	 */
	private function get_load_field_settings_request( $field_ids ) {
		return array(
			'action'    => 'frm_load_field_settings',
			'nonce'     => wp_create_nonce( 'frm_ajax' ),
			'form_id'   => $this->form_id,
			'field_ids' => $field_ids,
		);
	}

	/**
	 * Since WordPress 7.2, kses drops all text after a "<" followed by a letter, and a "<" at the end of its input.
	 * Bulk Edit Options lost every option after the first such line, and the text after "<" on that line.
	 * The pre_kses filter runs before core's own callbacks and reproduces that on every WordPress version.
	 *
	 * @see https://github.com/Strategy11/formidable-pro/issues/7027
	 */
	public function test_import_options_keeps_text_after_less_than() {
		add_filter( 'pre_kses', array( $this, 'drop_text_after_unclosed_tag' ), 1 );

		$labels = $this->get_imported_option_labels( "Option A\nUnder<eighteen\n<\nOption C\nAdults 18+ & <65" );

		remove_filter( 'pre_kses', array( $this, 'drop_text_after_unclosed_tag' ), 1 );

		$this->assertSame( array( 'Option A', 'Under&lt;eighteen', '&lt;', 'Option C', 'Adults 18+ &amp; &lt;65' ), $labels );
	}

	/**
	 * A "<" on one line and a ">" on a later line must not read as one tag that removes the lines between them.
	 * This happens on every WordPress version when the whole textarea goes through kses at once.
	 *
	 * @see https://github.com/Strategy11/formidable-pro/issues/7027
	 */
	public function test_import_options_keeps_lines_between_less_than_and_greater_than() {
		$labels = $this->get_imported_option_labels( "Option A\nUnder<eighteen\nOption C\nOver>65\n<b>Bold</b>\n<script>alert(1)</script>" );

		$this->assertSame( array( 'Option A', 'Under&lt;eighteen', 'Option C', 'Over&gt;65', '&lt;b&gt;Bold&lt;/b&gt;' ), array_slice( $labels, 0, 5 ) );
		$this->assertStringNotContainsString( 'script', implode( '', $labels ) );
	}

	/**
	 * Send a Bulk Edit Options request for a new checkbox field and return the option labels in the response.
	 *
	 * @param string $opts The Bulk Edit Options textarea value, one option per line.
	 *
	 * @return array
	 */
	private function get_imported_option_labels( $opts ) {
		$field_id = $this->factory->field->create(
			array(
				'form_id' => $this->form_id,
				'type'    => 'checkbox',
			)
		);

		wp_get_current_user()->add_cap( 'frm_edit_forms' );

		$_POST = array(
			'action'   => 'frm_import_options',
			'nonce'    => wp_create_nonce( 'frm_ajax' ),
			'field_id' => $field_id,
			'opts'     => $opts,
		);

		$response = $this->trigger_action( 'frm_import_options' );

		// Skip the hidden "000" row that JavaScript copies to add an option.
		preg_match_all( '/(?<!\[000)\]\[label\]" value="([^"]*)"/', $response, $matches );

		return $matches[1];
	}

	/**
	 * Mimic the WordPress 7.2 kses result for a "<" followed by a letter with no closing ">", or a "<" at the end.
	 *
	 * @param string $content Content about to be filtered by kses.
	 *
	 * @return string
	 */
	public function drop_text_after_unclosed_tag( $content ) {
		return preg_replace( '/<(?:[a-zA-Z][^>]*)?\z/', '', $content );
	}

	/**
	 * Get a field object by key.
	 *
	 * @param string $field_key
	 *
	 * @return object
	 */
	protected function get_field_by_key( $field_key ) {
		$divider_field_id = FrmField::get_id_by_key( $field_key );
		$field            = FrmField::getOne( $divider_field_id );
		self::check_field_prior_to_duplication( $field );

		return $field;
	}

	/**
	 * Check in_section variable prior to duplication.
	 *
	 * @param mixed $field
	 *
	 * @return void
	 */
	protected function check_field_prior_to_duplication( $field ) {
		$this->assertTrue( isset( $field->field_options['in_section'] ), 'The in_section variable is not set correctly on import.' );
	}

	/**
	 * Check if a field is created correctly.
	 *
	 * @param int|string $newest_field_id
	 *
	 * @return void
	 */
	protected function check_if_field_id_is_created_correctly( $newest_field_id ) {
		$this->assertIsNumeric( $newest_field_id );
		$this->assertNotEmpty( $newest_field_id );
	}

	/**
	 * Check for a specific in section value.
	 *
	 * @param mixed $field
	 * @param mixed $expected
	 *
	 * @return void
	 */
	protected function check_in_section_variable( $field, $expected ) {
		$message = 'The in_section variable is not set correctly when a ' . $field->type . ' field is duplicated.';
		$this->assertTrue( isset( $field->field_options['in_section'] ), $message );

		$message = 'The in_section variable is not set to the correct value when a ' . $field->type . ' field is duplicated.';
		$this->assertSame( $expected, $field->field_options['in_section'], $message );
	}
}
