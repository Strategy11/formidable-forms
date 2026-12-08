<?php
if ( ! defined( 'ABSPATH' ) ) {
	die( 'You are not allowed to call this page directly.' );
}

class FrmFieldsHelper {

	/**
	 * The context is memoized for re-use as the context is checked for each field.
	 *
	 * @var bool|null
	 */
	private static $context_is_safe_to_load_field_options_from_request_data;

	/**
	 * Prepared field arrays shared only while their builder markup is being rendered.
	 *
	 * @since 7.1
	 *
	 * @var array<string,array>
	 */
	private static $builder_field_vars = array();

	/**
	 * @since x.x The $field_order parameter was added.
	 *
	 * @param string     $type
	 * @param int|string $form_id
	 * @param int        $field_order The field order reserved by the form builder.
	 *                                Pass 0 to allocate one from the database instead.
	 *
	 * @return array
	 */
	public static function setup_new_vars( $type = '', $form_id = '', $field_order = 0 ) {
		if ( str_contains( $type, '|' ) ) {
			list( $type, $setting ) = explode( '|', $type );
		}

		$values = self::get_default_field( $type );

		global $wpdb;
		$field_count = FrmDb::get_var(
			'frm_fields',
			array( 'form_id' => $form_id ),
			'MAX(field_order)'
		);

		$field_count = (int) $field_count;

		/*
		 * A reserved order is used exactly as it was given. The form builder reserves
		 * one for every field it adds, because the count above is read in a query of
		 * its own, so requests that overlap, which is what happens when fields are
		 * dragged in faster than the requests come back, all read the same count and
		 * would share an order. Fields sorted on an ambiguous field_order then swap
		 * places between page loads. Reservations are already unique, so falling back
		 * to the count for the ones that arrive out of order would only put two of
		 * them back on the same value. Nothing is reserved when other code creates a
		 * field, which is what the fallback is for.
		 */
		$field_order = $field_order > 0 ? $field_order : $field_count + 1;

		$values['field_key']   = FrmAppHelper::get_unique_key( '', $wpdb->prefix . 'frm_fields', 'field_key' );
		$values['form_id']     = $form_id;
		$values['field_order'] = $field_order;

		if ( ! is_array( $values['field_options'] ) ) {
			$values['field_options'] = array();
		}

		$values['field_options']['custom_html'] = self::get_default_html( $type );

		if ( 'phone' === $type && 'tel' === ( $values['field_options']['autocomplete'] ?? '' ) && self::is_repeater_form( $form_id ) ) {
			// Browser autofill would put the same phone number in every repeater row.
			$values['field_options']['autocomplete'] = '';
		}

		if ( ! empty( $setting ) ) {
			if ( in_array( $type, array( 'data', 'lookup' ), true ) ) {
				$values['field_options']['data_type'] = $setting;
			} else {
				$values['field_options'][ $setting ] = 1;
			}
		}

		/*
		 * Increase the field order of submit field and fields in the same row. They
		 * go directly after the new field, which is where the builder expects them
		 * when it reserves the next order. The highest order wins so that the submit
		 * row stays after every field, even when this request reserved an order below
		 * one that is still in flight.
		 */
		FrmSubmitHelper::update_last_row_fields_order_when_adding_field( max( $field_order - 1, $field_count ) );

		return $values;
	}

	/**
	 * Get the field order the form builder should count up from.
	 *
	 * The builder reserves an order for every field it adds so that overlapping
	 * insert requests cannot share one. This is the value it starts from. Child
	 * forms are included because a single counter covers every form the builder
	 * can add a field to, and that includes the child form behind a repeater.
	 *
	 * @since x.x
	 *
	 * @param int|string $form_id The ID of the form being edited.
	 *
	 * @return int
	 */
	public static function get_next_field_order( $form_id ) {
		$form_ids   = FrmDb::get_col( 'frm_forms', array( 'parent_form_id' => $form_id ), 'id' );
		$form_ids[] = $form_id;

		$highest_order = FrmDb::get_var(
			'frm_fields',
			array( 'form_id' => $form_ids ),
			'field_order',
			array( 'order_by' => 'field_order DESC' )
		);

		return (int) $highest_order;
	}

	/**
	 * Check if a form is the child form of a repeater.
	 *
	 * @since 7.1
	 *
	 * @param int|string $form_id The ID of the form the field is added to.
	 *
	 * @return bool
	 */
	private static function is_repeater_form( $form_id ) {
		return $form_id && FrmDb::get_var( 'frm_forms', array( 'id' => $form_id ), 'parent_form_id' );
	}

	/**
	 * @param array  $field
	 * @param string $plus
	 *
	 * @return string
	 */
	public static function get_html_id( $field, $plus = '' ) {
		return apply_filters( 'frm_field_html_id', 'field_' . $field['field_key'] . $plus, $field );
	}

	/**
	 * @param object $field
	 * @param bool   $doing_ajax
	 *
	 * @return array
	 */
	public static function setup_edit_vars( $field, $doing_ajax = false ) {
		if ( ! $doing_ajax && self::$builder_field_vars && is_object( $field ) ) {
			$key = spl_object_hash( $field );

			if ( isset( self::$builder_field_vars[ $key ] ) ) {
				return self::$builder_field_vars[ $key ];
			}
		}

		$values = self::field_object_to_array( $field );
		return apply_filters( 'frm_setup_edit_field_vars', $values, array( 'doing_ajax' => $doing_ajax ) );
	}

	/**
	 * Share prepared values during a builder render, returning the previous values to restore.
	 *
	 * @since 7.1
	 *
	 * @param object     $field  The field object used by the builder and its field type handler.
	 * @param array|null $values Prepared field values, or null to stop sharing them.
	 *
	 * @return array|null
	 */
	public static function set_builder_field_vars( $field, $values = null ) {
		$key      = spl_object_hash( $field );
		$previous = self::$builder_field_vars[ $key ] ?? null;

		if ( null === $values ) {
			unset( self::$builder_field_vars[ $key ] );
		} else {
			self::$builder_field_vars[ $key ] = $values;
		}

		return $previous;
	}

	/**
	 * @param object $field
	 *
	 * @return array
	 */
	public static function field_object_to_array( $field ) {
		$values = (array) $field;

		self::fill_field_array( $field, $values );

		$values['custom_html'] = $field->field_options['custom_html'] ?? self::get_default_html( $field->type );

		return $values;
	}

	/**
	 * @param object $field
	 * @param array  $field_array
	 *
	 * @return void
	 */
	private static function fill_field_array( $field, array &$field_array ) {
		$field_array['options'] = $field->options;
		$field_array['value']   = $field->default_value;

		self::prepare_edit_front_field( $field_array, $field );

		$field_array = array_merge( (array) $field->field_options, $field_array );
	}

	/**
	 * Prepare field while creating a new entry.
	 *
	 * @since 3.0
	 *
	 * @param array    $field_array Field values array, passed by reference.
	 * @param stdClass $field       Field object.
	 * @param array    $args        Additional arguments.
	 *
	 * @return void
	 */
	public static function prepare_new_front_field( &$field_array, $field, $args = array() ) {
		$args['action'] = 'new';
		self::prepare_front_field( $field_array, $field, $args );
	}

	/**
	 * Prepare field while editing an entry.
	 *
	 * @since 3.0
	 *
	 * @param array          $field_array Field values array, passed by reference.
	 * @param array|stdClass $field       Field object or array.
	 * @param int            $entry_id    Entry ID.
	 * @param array          $args        Additional arguments.
	 *
	 * @return void
	 */
	public static function prepare_edit_front_field( &$field_array, $field, $entry_id = 0, $args = array() ) {
		$args['entry_id'] = $entry_id;
		$args['action']   = 'edit';
		self::prepare_front_field( $field_array, $field, $args );
	}

	/**
	 * Prepare field while creating a new entry
	 *
	 * @since 3.0
	 *
	 * @param array    $field_array
	 * @param stdClass $field
	 * @param array    $args
	 *
	 * @return void
	 */
	private static function prepare_front_field( &$field_array, $field, $args ) {
		self::fill_default_field_opts( $field, $field_array );
		self::fill_cleared_strings( $field, $field_array );

		// Track the original field's type
		$field_array['original_type'] = $field->field_options['original_type'] ?? $field->type;

		self::prepare_field_options_for_display( $field_array, $field, $args );

		if ( $args['action'] === 'edit' ) {
			/**
			 * @param array      $field_array
			 * @param stdClass   $field
			 * @param int|string $entry_id
			 * @param array      $args
			 */
			$field_array = apply_filters( 'frm_setup_edit_fields_vars', $field_array, $field, $args['entry_id'], $args );

			return;
		}

		/**
		 * @param array      $field_array
		 * @param stdClass   $field
		 * @param array      $args
		 */
		$field_array = apply_filters( 'frm_setup_new_fields_vars', $field_array, $field, $args );
	}

	/**
	 * @since 3.0
	 *
	 * @param string $type
	 *
	 * @return array
	 */
	public static function get_default_field_options( $type ) {
		$field_type = FrmFieldFactory::get_field_type( $type );
		return $field_type->get_default_field_options();
	}

	/**
	 * @since 3.0
	 *
	 * @param object $field
	 * @param array  $values
	 *
	 * @return void
	 */
	private static function fill_default_field_opts( $field, array &$values ) {
		$check_post = self::context_is_safe_to_load_field_options_from_request_data();
		$defaults   = self::get_default_field_options_from_field( $field, $values );

		if ( ! $check_post ) {
			$defaults['required_indicator'] = '';
			$defaults['original_type']      = $field->type;
		}

		foreach ( $defaults as $opt => $default ) {
			$values[ $opt ] = $field->field_options[ $opt ] ?? $default;

			if ( $check_post ) {
				self::get_posted_field_setting( $opt . '_' . $field->id, $values[ $opt ] );
			}
		}
	}

	/**
	 * The fill_default_field_opts method is called when loading a field.
	 * This is used to preserve the $_POST data after updating settings for a field.
	 * To prevent this from happening when creating an entry, we need to check the context.
	 *
	 * @return bool
	 */
	private static function context_is_safe_to_load_field_options_from_request_data() {
		if ( isset( self::$context_is_safe_to_load_field_options_from_request_data ) ) {
			return self::$context_is_safe_to_load_field_options_from_request_data;
		}

		$function = function () {
			if ( ! FrmAppHelper::is_admin_page() ) {
				return false;
			}

			if ( ! $_POST || ! isset( $_POST['field_options'] ) ) { // phpcs:ignore WordPress.Security.NonceVerification.Missing
				return false;
			}

			if ( ! current_user_can( 'frm_edit_forms' ) ) {
				return false;
			}

			$action = FrmAppHelper::get_post_param( 'action', '', 'sanitize_title' );

			if ( 'frm_forms_preview' === $action ) {
				// Never trigger when previewing.
				return false;
			}

			// Confirm an allowed action is being used, and that the correct nonce is being used.
			if ( 'update' === $action ) {
				$nonce = FrmAppHelper::get_post_param( 'frm_save_form', '', 'sanitize_text_field' );
				return wp_verify_nonce( $nonce, 'frm_save_form_nonce' );
			}

			$action = FrmAppHelper::get_post_param( 'frm_action', '', 'sanitize_title' );

			if ( 'update_settings' === $action ) {
				$nonce = FrmAppHelper::get_post_param( 'process_form', '', 'sanitize_text_field' );
				return wp_verify_nonce( $nonce, 'process_form_nonce' );
			}
		};

		self::$context_is_safe_to_load_field_options_from_request_data = $function();

		return self::$context_is_safe_to_load_field_options_from_request_data;
	}

	/**
	 * Fill the required message, invalid message,
	 * and refill the HTML when cleared
	 *
	 * @since 3.0
	 *
	 * @param object $field
	 * @param array  $field_array
	 *
	 * @return void
	 */
	private static function fill_cleared_strings( $field, array &$field_array ) {
		// phpcs:ignore Universal.Operators.StrictComparisons
		if ( '' == $field_array['blank'] && '1' === $field_array['required'] ) {
			$field_array['blank'] = self::default_blank_msg();
		}

		if ( '' === $field_array['invalid'] ) {
			if ( 'captcha' === $field->type ) {
				$frm_settings           = FrmAppHelper::get_settings();
				$field_array['invalid'] = $frm_settings->re_msg;
			} else {
				$field_array['invalid'] = self::default_invalid_msg( $field );
			}
		}

		// phpcs:ignore Universal.Operators.StrictComparisons
		if ( '' == $field_array['custom_html'] ) {
			$field_array['custom_html'] = self::get_default_html( $field->type );
		}
	}

	/**
	 * Default "invalid" validation message. Gives field-type-specific correction guidance
	 * for field types where the format requirement isn't obvious from the label alone
	 * (WCAG 3.3.1/3.3.3), and falls back to a generic message for every other type.
	 *
	 * @since 6.8.3
	 * @since 6.35 Added the $field param for a type-specific message.
	 *
	 * @param array|object|null $field Optional. Field to check the type of.
	 *
	 * @return string
	 */
	public static function default_invalid_msg( $field = null ) {
		$type     = $field ? FrmField::get_field_type( $field ) : '';
		$messages = array(
			'email'  => __( 'Enter a valid email address, like name@example.com', 'formidable' ),
			'url'    => __( 'Enter a valid web address, like https://example.com', 'formidable' ),
			'phone'  => __( 'Enter a valid phone number', 'formidable' ),
			'number' => __( 'Enter a number', 'formidable' ),
		);
		// Quantity validates identically to number (FrmFieldQuantity extends FrmFieldNumber) but is a distinct stored type.
		$messages['quantity'] = $messages['number'];

		/* translators: %s: [field_name] shortcode (Which gets replaced by a Field Name) */
		return $messages[ $type ] ?? sprintf( __( '%s is invalid', 'formidable' ), '[field_name]' );
	}

	/**
	 * @since 6.8.3
	 *
	 * @return string
	 */
	public static function default_unique_msg() {
		$frm_settings   = FrmAppHelper::get_settings();
		$unique_message = $frm_settings->unique_msg;
		return str_replace( 'This value', '[field_name]', $unique_message );
	}

	/**
	 * @since 6.8.3
	 *
	 * @return string
	 */
	public static function default_blank_msg() {
		$frm_settings  = FrmAppHelper::get_settings();
		$blank_message = $frm_settings->blank_msg;
		return str_replace( 'This field', '[field_name]', $blank_message );
	}

	/**
	 * When loading settings for a field, check the $_POST data and possibly use that instead of the DB value.
	 *
	 * @since 3.0
	 *
	 * @param string $setting
	 * @param mixed  $value
	 *
	 * @return void
	 */
	private static function get_posted_field_setting( $setting, &$value ) {
		if ( ! isset( $_POST['field_options'][ $setting ] ) ) { // phpcs:ignore WordPress.Security.NonceVerification.Missing
			return;
		}

		if ( str_contains( $setting, 'html' ) ) {
			$value = wp_unslash( $_POST['field_options'][ $setting ] ); // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized, WordPress.Security.NonceVerification.Missing, SlevomatCodingStandard.Files.LineLength.LineTooLong

			// Conditionally strip script tags if the user sending $_POST data is not allowed to use unfiltered HTML.
			if ( ! FrmAppHelper::allow_unfiltered_html() ) {
				$value = FrmAppHelper::kses( $value, 'all' );
			}
		} elseif ( str_starts_with( $setting, 'format_' ) ) {
			// TODO: Remove stripslashes on output, and use on input only.
			$value = sanitize_text_field( $_POST['field_options'][ $setting ] ); // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.MissingUnslash, WordPress.Security.NonceVerification.Missing, SlevomatCodingStandard.Files.LineLength.LineTooLong
		} else {
			$value = wp_unslash( $_POST['field_options'][ $setting ] ); // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized, WordPress.Security.NonceVerification.Missing, SlevomatCodingStandard.Files.LineLength.LineTooLong
			FrmAppHelper::sanitize_value( 'FrmAppHelper::kses_post', $value );
		}
	}

	/**
	 * @since 3.0
	 *
	 * @param object $field
	 * @param array  $values The field array is needed for hooks.
	 *
	 * @return array
	 */
	public static function get_default_field_options_from_field( $field, $values = array() ) {
		$field_type = self::get_original_field( $field );
		$opts       = $field_type->get_default_field_options();
		$opts       = apply_filters( 'frm_default_field_opts', $opts, $values, $field );

		return apply_filters( 'frm_default_' . $field->type . '_field_opts', $opts, $values, $field );
	}

	/**
	 * @since 3.0
	 *
	 * @param object $field
	 *
	 * @return FrmFieldType
	 */
	private static function get_original_field( $field ) {
		$original_type = FrmField::get_option( $field, 'original_type' );

		if ( $original_type && $field->type !== $original_type ) {
			$field->type = $original_type;
		}

		return FrmFieldFactory::get_field_object( $field );
	}

	/**
	 * @since 3.0
	 *
	 * @param array  $field_array
	 * @param object $field
	 * @param array  $atts
	 *
	 * @return void
	 */
	private static function prepare_field_options_for_display( &$field_array, $field, $atts ) {
		$field_obj   = FrmFieldFactory::get_field_object( $field );
		$field_array = $field_obj->prepare_front_field( $field_array, $atts );
	}

	/**
	 * @since 3.0
	 *
	 * @param string $type
	 *
	 * @return array
	 */
	public static function get_default_field( $type ) {
		$field_type = FrmFieldFactory::get_field_type( $type );
		return $field_type->get_new_field_defaults();
	}

	/**
	 * @param array      $values
	 * @param object     $field
	 * @param int|string $form_id
	 * @param string     $new_key
	 *
	 * @return void
	 */
	public static function fill_field( &$values, $field, $form_id, $new_key = '' ) {
		global $wpdb;

		$values['field_key']     = FrmAppHelper::get_unique_key( $new_key, $wpdb->prefix . 'frm_fields', 'field_key' );
		$values['form_id']       = $form_id;
		$values['options']       = maybe_serialize( $field->options );
		$values['default_value'] = FrmAppHelper::maybe_json_encode( $field->default_value );

		foreach ( array( 'name', 'description', 'type', 'field_order', 'field_options', 'required' ) as $col ) {
			$values[ $col ] = $field->{$col};
		}
	}

	/**
	 * Gets an error message with a different name in place of the field name.
	 *
	 * @since 7.0
	 *
	 * @param array|object $field
	 * @param string       $error
	 * @param string       $name  The name to use in the message.
	 *
	 * @return string
	 */
	public static function get_error_msg_for_name( $field, $error, $name ) {
		if ( is_object( $field ) ) {
			$field       = clone $field;
			$field->name = $name;
		} elseif ( is_array( $field ) ) {
			$field['name'] = $name;
		}

		return self::get_error_msg( $field, $error );
	}

	/**
	 * @since 2.0
	 *
	 * @param array|object $field
	 * @param string       $error
	 *
	 * @return string
	 */
	public static function get_error_msg( $field, $error ) {
		$frm_settings = FrmAppHelper::get_settings();
		$conf_msg     = __( 'The entered values do not match', 'formidable' );
		$defaults     = array(
			'unique_msg' => array(
				'full' => self::default_unique_msg(),
				/* translators: %s: Field name */
				'part' => sprintf( __( '%s must be unique', 'formidable' ), '[field_name]' ),
			),
			'invalid'    => array(
				'full' => __( 'This field is invalid', 'formidable' ),
				'part' => self::default_invalid_msg( $field ),
			),
			'blank'      => array(
				'full' => $frm_settings->blank_msg,
				'part' => $frm_settings->blank_msg,
			),
			'conf_msg'   => array(
				'full' => $conf_msg,
				'part' => $conf_msg,
			),
		);

		/**
		 * @since 6.28
		 *
		 * @param array        $defaults
		 * @param array|object $field
		 */
		$defaults = apply_filters( 'frm_default_field_validation_messages', $defaults, $field );

		$msg = FrmField::get_option( $field, $error );
		$msg = $msg ? $msg : $defaults[ $error ]['part'];
		$msg = do_shortcode( $msg );

		return self::maybe_replace_substrings_with_field_name( $msg, $error, $field );
	}

	/**
	 * @since 6.8.3
	 *
	 * @param string       $msg
	 * @param string       $error
	 * @param array|object $field
	 *
	 * @return string
	 */
	private static function maybe_replace_substrings_with_field_name( $msg, $error, $field ) {
		$field_name = is_array( $field ) ? $field['name'] : $field->name;
		$field_name = FrmAppHelper::maybe_kses( $field_name );
		$substrings = self::get_substrings_to_replace_with_field_name( $field_name, compact( 'msg', 'error', 'field' ) );

		// Use the "This value"/"This field" placeholder strings if field name is empty.
		if ( ! $field_name ) {
			$field_name = 'unique_msg' === $error ? __( 'This value', 'formidable' ) : __( 'This field', 'formidable' );
		}

		return str_replace( $substrings, $field_name, $msg );
	}

	/**
	 * @since 6.8.3
	 *
	 * @param string $field_name
	 * @param array  $filter_args {
	 *     Filter arguments.
	 *
	 *     @type string       $msg   The current error message before the substrings are replaced.
	 *     @type string       $error A key including 'unique_msg', 'invalid', 'blank', or 'conf_msg'.
	 *     @type array|object $field The field with the error.
	 * }
	 *
	 * @return array
	 */
	private static function get_substrings_to_replace_with_field_name( $field_name, $filter_args ) {
		$substrings = array( '[field_name]' );

		if ( $field_name ) {
			array_push( $substrings, 'This value', 'This field' );
		}

		/**
		 * @since 6.8.3
		 *
		 * @param array<string> $substrings
		 * @param array         $filter_args
		 */
		$filtered_substrings = apply_filters( 'frm_error_substrings_to_replace_with_field_name', $substrings, $filter_args );

		if ( is_array( $filtered_substrings ) ) {
			$substrings = $filtered_substrings;
		} else {
			_doing_it_wrong( __METHOD__, 'Only arrays should be returned when using the frm_error_substrings_to_replace_with_field_name filter.', '6.8.3' );
		}

		return $substrings;
	}

	/**
	 * @param int|string $form_id
	 * @param array      $error
	 *
	 * @return array
	 */
	public static function get_form_fields( $form_id, $error = array() ) {
		$fields = FrmField::get_all_for_form( $form_id );

		FrmFieldName::track_first_name_field( $fields );

		return apply_filters( 'frm_get_paged_fields', $fields, $form_id, $error );
	}

	/**
	 * @param string $type
	 *
	 * @return string
	 */
	public static function get_default_html( $type = 'text' ) {
		$field        = FrmFieldFactory::get_field_type( $type );
		$default_html = $field->default_html();

		// These hooks are here for reverse compatibility since 3.0
		if ( ! apply_filters( 'frm_normal_field_type_html', true, $type ) ) {
			$default_html = apply_filters( 'frm_other_custom_html', '', $type );
		}

		return apply_filters( 'frm_custom_html', $default_html, $type );
	}

	/**
	 * @param array  $fields
	 * @param array  $errors
	 * @param object $form
	 * @param object $form_action
	 *
	 * @return void
	 */
	public static function show_fields( $fields, $errors, $form, $form_action ) {
		foreach ( $fields as $field ) {
			if ( ! is_array( $field ) ) {
				continue;
			}

			$field_obj = FrmFieldFactory::get_field_type( $field['type'], $field );
			$field_obj->show_field( compact( 'errors', 'form', 'form_action' ) );
		}
	}

	/**
	 * @since 3.0
	 *
	 * @param array        $atts
	 * @param array|string $value
	 *
	 * @return void
	 */
	public static function run_wpautop( $atts, &$value ) {
		$autop = $atts['wpautop'] ?? true;

		if ( ! apply_filters( 'frm_use_wpautop', $autop ) ) {
			return;
		}

		if ( is_array( $value ) ) {
			$value = implode( "\n", $value );
		}

		$value = wpautop( $value );
	}

	/**
	 * Get the class to use for the label position
	 *
	 * @since 2.05
	 *
	 * @param string             $position
	 * @param array              $field
	 * @param bool|object|string $form
	 *
	 * @return string
	 */
	public static function label_position( $position, $field, $form ) {
		if ( $position ) {
			if ( $position === 'inside' && ! self::is_placeholder_field_type( $field['type'] ) ) {
				return 'top';
			}

			return $position;
		}

		$position = FrmStylesController::get_style_val( 'position', $form );

		if ( $position === 'none' ) {
			$position = 'top';
		} elseif ( $position === 'no_label' ) {
			$position = 'none';
		} elseif ( $position === 'inside' && ! self::is_placeholder_field_type( $field['type'] ) ) {
			$position = 'top';
		}

		$position = apply_filters( 'frm_html_label_position', $position, $field, $form );
		return $position ? $position : 'top';
	}

	/**
	 * Check if this field type allows placeholders
	 *
	 * @since 2.05
	 *
	 * @param string $type
	 *
	 * @return bool
	 */
	public static function is_placeholder_field_type( $type ) {
		return ! in_array( $type, array( 'radio', 'checkbox', 'hidden', 'file' ), true );
	}

	/**
	 * @param array      $field
	 * @param int|string $opt_key
	 * @param string     $type
	 *
	 * @return string
	 */
	public static function get_checkbox_id( $field, $opt_key, $type = 'checkbox' ) {
		$id = $field['id'];

		if ( ! empty( $field['in_section'] ) && ! FrmAppHelper::is_admin_page( 'formidable' ) ) {
			$id .= '-' . $field['in_section'];
		}

		return 'frm_' . $type . '_' . $id . '-' . $opt_key;
	}

	/**
	 * @param array $field
	 *
	 * @return void
	 */
	public static function show_single_option( $field ) {
		self::hidden_field_option( $field );

		if ( ! is_array( $field['options'] ) ) {
			return;
		}

		$base_name     = 'default_value_' . $field['id'];
		$html_id       = $field['html_id'] ?? self::get_html_id( $field );
		$default_type  = self::get_default_value_type( $field );
		$options_count = count( $field['options'] );

		foreach ( $field['options'] as $opt_key => $opt ) {
			$field_val  = self::get_value_from_array( $opt, $opt_key, $field );
			$opt        = self::get_label_from_array( $opt, $opt_key, $field );
			$field_name = $base_name . ( $default_type === 'checkbox' ? '[' . $opt_key . ']' : '' );

			// phpcs:ignore WordPress.PHP.StrictInArray.MissingTrueStrict, Universal.Operators.StrictComparisons, SlevomatCodingStandard.Files.LineLength.LineTooLong
			$checked = isset( $field['default_value'] ) && ( is_array( $field['default_value'] ) ? in_array( $field_val, $field['default_value'] ) : $field['default_value'] == $field_val );

			// If this is an "Other" option, get the HTML for it.
			if ( self::is_other_opt( $opt_key ) ) {
				if ( FrmAppHelper::pro_is_installed() ) {
					require FrmProAppHelper::plugin_path() . '/classes/views/frmpro-fields/other-option.php';
				}
			} else {
				require FrmAppHelper::plugin_path() . '/classes/views/frm-fields/single-option.php';
			}

			unset( $checked );
		}
	}

	/**
	 * Include hidden row for javascript to duplicate.
	 *
	 * @since 4.0
	 *
	 * @param array $field
	 *
	 * @return void
	 */
	private static function hidden_field_option( $field ) {
		// Don't duplicate during an ajax add option.
		$ajax_action = FrmAppHelper::get_param( 'action', '', 'post', 'sanitize_text_field' );

		if ( $ajax_action === 'frm_add_field_option' ) {
			return;
		}

		$opt_key      = '000';
		$field_val    = __( 'New Option', 'formidable' );
		$opt          = __( 'New Option', 'formidable' );
		$checked      = false;
		$field_name   = 'default_value_' . $field['id'];
		$html_id      = $field['html_id'] ?? self::get_html_id( $field );
		$default_type = self::get_default_value_type( $field );
		$field_name  .= $default_type === 'checkbox' ? '[' . $opt_key . ']' : '';

		require FrmAppHelper::plugin_path() . '/classes/views/frm-fields/single-option.php';
	}

	/**
	 * @since 4.0
	 *
	 * @param array $field
	 *
	 * @return string radio or checkbox
	 */
	private static function get_default_value_type( $field ) {
		if ( $field['type'] === 'select' ) {
			return FrmField::is_multiple_select( $field ) ? 'checkbox' : 'radio';
		}
		return $field['type'];
	}

	/**
	 * @param array|string $opt
	 * @param int|string   $opt_key
	 * @param array        $field
	 *
	 * @return mixed
	 */
	public static function get_value_from_array( $opt, $opt_key, $field ) {
		$opt = apply_filters( 'frm_field_value_saved', $opt, $opt_key, $field );
		return FrmFieldsController::check_value( $opt, $opt_key, $field );
	}

	/**
	 * @param array|string $opt
	 * @param int|string   $opt_key
	 * @param array        $field
	 *
	 * @return string
	 */
	public static function get_label_from_array( $opt, $opt_key, $field ) {
		$opt = apply_filters( 'frm_field_label_seen', $opt, $opt_key, $field );
		return FrmFieldsController::check_label( $opt );
	}

	/**
	 * Shows the inline modal.
	 *
	 * @since 4.0
	 * @since 6.4.1 Added `inside_class` in the arguments.
	 *
	 * @param array $args The arguments.
	 *
	 * @return void
	 */
	public static function inline_modal( $args ) {
		$defaults = array(
			'id'           => '',
			'class'        => '',
			'show'         => 0,
			'callback'     => array(),
			'args'         => array(),
			'title'        => '',
			'inside_class' => 'inside',
			'dismiss-icon' => true,
		);
		$args     = array_merge( $defaults, $args );

		include FrmAppHelper::plugin_path() . '/classes/views/frm-fields/back-end/inline-modal.php';
	}

	/**
	 * @since 4.0
	 *
	 * @return void
	 */
	public static function smart_values() {
		$continue = apply_filters( 'frm_smart_values_box', true );

		if ( $continue !== true ) {
			return;
		}

		$upgrade_link = array(
			'medium'  => 'builder',
			'content' => 'smart-tags',
		);
		include FrmAppHelper::plugin_path() . '/classes/views/frm-fields/back-end/smart-values.php';
	}

	/**
	 * @since 4.0
	 *
	 * @return void
	 */
	public static function input_mask() {
		include FrmAppHelper::plugin_path() . '/classes/views/frm-fields/back-end/input-mask-info.php';
	}

	/**
	 * @since 4.0
	 *
	 * @return void
	 */
	public static function layout_classes() {
		include FrmAppHelper::plugin_path() . '/classes/views/frm-fields/back-end/layout-classes.php';
	}

	/**
	 * @param int $tax_id
	 *
	 * @return string
	 */
	public static function get_term_link( $tax_id ) {
		$tax = get_taxonomy( $tax_id );

		if ( ! $tax ) {
			return '';
		}

		return sprintf(
			/* translators: %1$s: Start HTML link, %2$s: Content type label, %3$s: Content type, %4$s: End HTML link */
			esc_html__( 'Options are dynamically created from your %1$s%2$s: %3$s%4$s', 'formidable' ),
			'<a href="' . esc_url( admin_url( 'edit-tags.php?taxonomy=' . $tax->name ) ) . '" target="_blank">',
			esc_html__( 'taxonomy', 'formidable' ),
			! empty( $tax->labels->name ) ? $tax->labels->name : esc_html__( 'Categories', 'formidable' ),
			'</a>'
		);
	}

	/**
	 * @param array|string $observed_value
	 * @param string       $cond
	 * @param array|string $hide_opt
	 *
	 * @return bool
	 */
	public static function value_meets_condition( $observed_value, $cond, $hide_opt ) {
		$hide_opt       = self::get_value_for_comparison( $hide_opt );
		$observed_value = self::get_value_for_comparison( $observed_value );

		if ( is_array( $observed_value ) ) {
			return self::array_value_condition( $observed_value, $cond, $hide_opt );
		}

		$m = false;

		if ( $cond === '==' ) {
			$m = $observed_value == $hide_opt; // phpcs:ignore Universal.Operators.StrictComparisons
		} elseif ( $cond === '!=' ) {
			$m = $observed_value != $hide_opt; // phpcs:ignore Universal.Operators.StrictComparisons
		} elseif ( $cond === '>' ) {
			$m = $observed_value > $hide_opt;
		} elseif ( $cond === '>=' ) {
			$m = $observed_value >= $hide_opt;
		} elseif ( $cond === '<' ) {
			$m = $observed_value < $hide_opt;
		} elseif ( $cond === '<=' ) {
			$m = $observed_value <= $hide_opt;
		} elseif ( $cond === 'LIKE' || $cond === 'not LIKE' ) {
			$m = stripos( $observed_value, $hide_opt );
			$m = $cond === 'not LIKE' ? $m === false : $m !== false;
		} elseif ( $cond === '%LIKE' ) {
			// Ends with
			$length = strlen( $hide_opt );
			$substr = substr( $observed_value, strlen( $observed_value ) - $length );
			$m      = 0 === strcasecmp( $substr, $hide_opt );
		} elseif ( 'LIKE%' === $cond ) {
			// Starts with
			$length = strlen( $hide_opt );
			$substr = substr( $observed_value, 0, $length );
			$m      = 0 === strcasecmp( $substr, $hide_opt );
		}//end if

		return $m;
	}

	/**
	 * Trim and sanitize the values
	 *
	 * @since 2.05
	 *
	 * @param array|string $value
	 *
	 * @return array|string
	 */
	private static function get_value_for_comparison( $value ) {
		// Remove white space from hide_opt
		if ( ! is_array( $value ) ) {
			$value = trim( $value );
		}

		FrmAppHelper::sanitize_value( 'FrmAppHelper::kses_post', $value );

		return $value;
	}

	/**
	 * @param array        $observed_value
	 * @param string       $cond
	 * @param array|string $hide_opt
	 *
	 * @return bool
	 */
	public static function array_value_condition( $observed_value, $cond, $hide_opt ) {
		$m = false;

		if ( $cond === '==' ) {
			if ( is_array( $hide_opt ) ) {
				$m = array_intersect( $hide_opt, $observed_value );
				$m = $m !== array();
			} else {
				// phpcs:ignore WordPress.PHP.StrictInArray.MissingTrueStrict
				$m = in_array( $hide_opt, $observed_value );
			}
		} elseif ( $cond === '!=' ) {
			// phpcs:ignore WordPress.PHP.StrictInArray.MissingTrueStrict
			$m = ! in_array( $hide_opt, $observed_value );
		} elseif ( $cond === '>' ) {
			$m = min( $observed_value ) > $hide_opt;
		} elseif ( $cond === '<' ) {
			$m = max( $observed_value ) < $hide_opt;
		} elseif ( $cond === 'LIKE' || $cond === 'not LIKE' ) {
			foreach ( $observed_value as $ob ) {
				$m = strpos( $ob, $hide_opt );

				if ( $m !== false ) {
					$m = true;
					break;
				}
			}

			if ( $cond === 'not LIKE' ) {
				$m = $m === false;
			}
		} elseif ( $cond === '%LIKE' ) {
			// Ends with
			foreach ( $observed_value as $ob ) {
				if ( $hide_opt === substr( $ob, strlen( $ob ) - strlen( $hide_opt ) ) ) {
					$m = true;
					break;
				}
			}
		} elseif ( $cond === 'LIKE%' ) {
			// Starts with
			foreach ( $observed_value as $ob ) {
				if ( str_starts_with( $ob, $hide_opt ) ) {
					$m = true;
					break;
				}
			}
		}//end if

		return $m;
	}

	/**
	 * Replace a few basic shortcodes and field ids
	 *
	 * @since 2.0
	 *
	 * @param string $value
	 * @param object $form
	 * @param object $entry
	 *
	 * @return string
	 */
	public static function basic_replace_shortcodes( $value, $form, $entry ) {
		if ( str_contains( $value, '[sitename]' ) ) {
			$new_value = wp_specialchars_decode( FrmAppHelper::site_name(), ENT_QUOTES );
			$value     = str_replace( '[sitename]', $new_value, $value );
		}

		$value = apply_filters( 'frm_content', $value, $form, $entry );

		return do_shortcode( $value );
	}

	/**
	 * @param string     $content
	 * @param int|string $form_id
	 *
	 * @return array
	 */
	public static function get_shortcodes( $content, $form_id ) {
		if ( FrmAppHelper::pro_is_installed() ) {
			return FrmProDisplaysHelper::get_shortcodes( $content, $form_id );
		}

		$fields = FrmField::getAll(
			array(
				'fi.form_id'  => (int) $form_id,
				'fi.type not' => FrmField::no_save_fields(),
			)
		);

		$tagregexp = self::allowed_shortcodes( $fields );

		preg_match_all( "/\[(if )?($tagregexp)\b(.*?)(?:(\/))?\](?:(.+?)\[\/\2\])?/s", $content, $matches, PREG_PATTERN_ORDER );

		return $matches;
	}

	/**
	 * @param array $fields
	 *
	 * @return string
	 */
	public static function allowed_shortcodes( $fields = array() ) {
		$tagregexp = array(
			'editlink',
			'id',
			'key',
			'ip',
			'siteurl',
			'sitename',
			'admin_email',
			'default-email',
			'default-from-email',
			'post[-|_]id',
			'created[-|_]at',
			'updated[-|_]at',
			'updated[-|_]by',
			'parent[-|_]id',
			'form_name',
		);

		foreach ( $fields as $field ) {
			$tagregexp[] = $field->id;
			$tagregexp[] = $field->field_key;
		}

		return implode( '|', $tagregexp );
	}

	/**
	 * @param string       $content
	 * @param false|object $entry
	 * @param array        $shortcodes
	 *
	 * @return string
	 */
	public static function replace_content_shortcodes( $content, $entry, $shortcodes ) {
		foreach ( $shortcodes[0] as $short_key => $tag ) {
			if ( ! $tag ) {
				continue;
			}

			$atts = FrmShortcodeHelper::get_shortcode_attribute_array( $shortcodes[3][ $short_key ] );
			$tag  = FrmShortcodeHelper::get_shortcode_tag( $shortcodes, $short_key );

			$atts['entry'] = $entry;
			$atts['tag']   = $tag;
			$replace_with  = self::get_value_for_shortcode( $atts );

			if ( $replace_with !== null ) {
				$replace_with = self::trigger_shortcode_atts( $replace_with, $atts );
				self::sanitize_embedded_shortcodes( compact( 'entry' ), $replace_with );
				$content = str_replace( $shortcodes[0][ $short_key ], $replace_with, $content );
			}

			unset( $atts, $replace_with );
		}

		return $content;
	}

	/**
	 * @param string $replace_with
	 * @param array  $atts
	 *
	 * @return string
	 */
	private static function trigger_shortcode_atts( $replace_with, $atts ) {
		$supported_atts = array( 'remove_accents', 'sanitize', 'sanitize_url' );
		$included_atts  = array_intersect( $supported_atts, array_keys( $atts ) );

		foreach ( $included_atts as $included_att ) {
			if ( '0' === $atts[ $included_att ] ) {
				// Skip any option that uses 0 so sanitize_url=0 does not encode.
				continue;
			}

			$function     = 'atts_' . $included_att;
			$replace_with = self::$function( $replace_with );
		}

		return $replace_with;
	}

	/**
	 * Converts all accent characters to ASCII characters.
	 *
	 * @since 6.3.1
	 *
	 * @param string $replace_with The text to remove accents from.
	 *
	 * @return string
	 */
	public static function atts_remove_accents( $replace_with ) {
		return remove_accents( $replace_with );
	}

	/**
	 * @param string $replace_with
	 *
	 * @return string
	 */
	private static function atts_sanitize( $replace_with ) {
		return sanitize_title_with_dashes( $replace_with );
	}

	/**
	 * @param string $replace_with
	 *
	 * @return string
	 */
	private static function atts_sanitize_url( $replace_with ) {
		return urlencode( $replace_with );
	}

	/**
	 * Prevent shortcodes in fields from being processed
	 *
	 * @since 3.01.02
	 *
	 * @param array       $atts  Includes entry object.
	 * @param string|null $value
	 *
	 * @return void
	 */
	public static function sanitize_embedded_shortcodes( $atts, &$value ) {
		if ( null === $value ) {
			return;
		}

		if ( isset( $atts['entry'] ) && FrmSpamEntriesHelper::is_spam( $atts['entry'] ) ) {
			$value = str_replace( '[', '&#91;', esc_html( $value ) );
			return;
		}

		$atts['value']   = $value;
		$should_sanitize = apply_filters( 'frm_sanitize_shortcodes', true, $atts );

		if ( $should_sanitize ) {
			$value = str_replace( '[', '&#91;', $value );
		}
	}

	/**
	 * @since 3.0
	 *
	 * @param array $atts
	 *
	 * @return string
	 */
	private static function get_value_for_shortcode( $atts ) {
		$clean_tag = str_replace( '-', '_', $atts['tag'] );

		$shortcode_values = array(
			'id'  => $atts['entry']->id,
			'key' => $atts['entry']->item_key,
			'ip'  => $atts['entry']->ip,
		);

		$dynamic_default = array( 'admin_email', 'siteurl', 'frmurl', 'sitename', 'get', 'default-email', 'default-from-email' );

		if ( isset( $shortcode_values[ $atts['tag'] ] ) ) {
			$replace_with = $shortcode_values[ $atts['tag'] ];
		} elseif ( in_array( $atts['tag'], $dynamic_default, true ) ) {
			$replace_with = self::dynamic_default_values( $atts['tag'], $atts );
		} elseif ( $clean_tag === 'user_agent' ) {
			$description  = $atts['entry']->description;
			$replace_with = FrmEntriesHelper::get_browser( $description['browser'] );
		} elseif ( $clean_tag === 'created_at' || $clean_tag === 'updated_at' ) {
			$atts['tag']  = $clean_tag;
			$replace_with = self::get_entry_timestamp( $atts );
		} elseif ( $clean_tag === 'created_by' || $clean_tag === 'updated_by' ) {
			$replace_with = self::get_display_value( $atts['entry']->{$clean_tag}, (object) array( 'type' => 'user_id' ), $atts );
		} else {
			$replace_with = self::get_field_shortcode_value( $atts );
		}

		return $replace_with;
	}

	/**
	 * @since 3.0
	 *
	 * @param array $atts
	 *
	 * @return string
	 */
	private static function get_entry_timestamp( $atts ) {
		if ( isset( $atts['format'] ) ) {
			$time_format = ' ';
		} else {
			$atts['format'] = get_option( 'date_format' );
			$time_format    = '';
		}

		return FrmAppHelper::get_formatted_time( $atts['entry']->{$atts['tag']}, $atts['format'], $time_format );
	}

	/**
	 * @since 3.0
	 *
	 * @param array $atts
	 *
	 * @return string|null
	 */
	private static function get_field_shortcode_value( $atts ) {
		$field = FrmField::getOne( $atts['tag'] );

		if ( ! $field ) {
			return null;
		}

		if ( isset( $atts['show'] ) && $atts['show'] === 'field_label' ) {
			$replace_with = $field->name;
		} elseif ( isset( $atts['show'] ) && $atts['show'] === 'description' ) {
			$replace_with = $field->description;
		} else {
			$replace_with = FrmEntryMeta::get_meta_value( $atts['entry'], $field->id );
			$string_value = $replace_with;

			if ( is_array( $replace_with ) ) {
				$sep          = $atts['sep'] ?? ', ';
				$string_value = FrmAppHelper::safe_implode( $sep, $replace_with );
			}

			// phpcs:ignore Universal.Operators.StrictComparisons
			if ( ! $string_value && $string_value != '0' ) {
				$replace_with = '';
			} else {
				$atts['entry_id']  = $atts['entry']->id;
				$atts['entry_key'] = $atts['entry']->item_key;
				$replace_with      = self::get_display_value( $replace_with, $field, $atts );
			}
		}//end if

		return $replace_with;
	}

	/**
	 * Get the value to replace a few standard shortcodes
	 *
	 * @since 2.0
	 *
	 * @param string $tag
	 * @param array  $atts
	 * @param bool   $return_array
	 *
	 * @return string
	 */
	public static function dynamic_default_values( $tag, $atts = array(), $return_array = false ) {
		$new_value = '';
		switch ( $tag ) {
			case 'admin_email':
				$new_value = get_option( 'admin_email' );
				break;
			case 'default-email':
				$frm_settings = FrmAppHelper::get_settings();
				$new_value    = ! empty( $frm_settings->default_email ) && is_email( $frm_settings->default_email ) ? $frm_settings->default_email : get_option( 'admin_email' );
				break;
			case 'default-from-email':
				$frm_settings = FrmAppHelper::get_settings();
				$new_value    = ! empty( $frm_settings->from_email ) && is_email( $frm_settings->from_email ) ? $frm_settings->from_email : get_option( 'admin_email' );
				break;
			case 'siteurl':
				$new_value = FrmAppHelper::site_url();
				break;
			case 'frmurl':
				$new_value = FrmAppHelper::plugin_url();
				break;
			case 'sitename':
				$new_value = FrmAppHelper::site_name();
				break;
			case 'get':
				$new_value = self::process_get_shortcode( $atts, $return_array );
		}//end switch

		return $new_value;
	}

	/**
	 * Process the [get] shortcode
	 *
	 * @since 2.0
	 *
	 * @param array $atts
	 * @param bool  $return_array
	 *
	 * @return array|string
	 */
	public static function process_get_shortcode( $atts, $return_array = false ) {
		if ( ! isset( $atts['param'] ) ) {
			return '';
		}

		if ( str_contains( $atts['param'], '&#91;' ) ) {
			$atts['param'] = str_replace( '&#91;', '[', $atts['param'] );
			$atts['param'] = str_replace( '&#93;', ']', $atts['param'] );
		}

		$new_value = FrmAppHelper::get_param( $atts['param'], '', 'get', 'sanitize_text_field' );
		$new_value = FrmAppHelper::get_query_var( $new_value, $atts['param'] );

		// phpcs:ignore Universal.Operators.StrictComparisons
		if ( $new_value == '' ) {
			if ( ! isset( $atts['prev_val'] ) ) {
				$atts['prev_val'] = '';
			}

			$new_value = $atts['default'] ?? $atts['prev_val'];
		}

		if ( is_array( $new_value ) && ! $return_array ) {
			return implode( ', ', $new_value );
		}

		return $new_value;
	}

	/**
	 * @param mixed  $value
	 * @param object $field
	 * @param array  $atts
	 *
	 * @return mixed
	 */
	public static function get_display_value( $value, $field, $atts = array() ) {
		if ( isset( $atts['entry'] ) && FrmSpamEntriesHelper::is_spam( $atts['entry'] ) ) {
			$value = FrmSpamEntriesHelper::escape_value( $value );
		}

		$value = apply_filters( 'frm_get_' . $field->type . '_display_value', $value, $field, $atts );
		$value = apply_filters( 'frm_get_display_value', $value, $field, $atts );
		$value = self::get_unfiltered_display_value( compact( 'value', 'field', 'atts' ) );

		$value = apply_filters( 'frm_display_value', $value, $field, $atts );

		return isset( $atts['entry'] ) && FrmSpamEntriesHelper::is_spam( $atts['entry'] ) ? FrmSpamEntriesHelper::escape_value( $value ) : $value;
	}

	/**
	 * @param array $atts Includes value, field, and atts.
	 *
	 * @return mixed
	 */
	public static function get_unfiltered_display_value( $atts ) {
		$value = $atts['value'];
		$field = $atts['field'];
		$atts  = $atts['atts'] ?? $atts;

		if ( is_array( $field ) ) {
			$field = $field['id'];
		}

		$field_obj = FrmFieldFactory::get_field_object( $field );

		return $field_obj->get_display_value( $value, $atts );
	}

	/**
	 * Get a value from the user profile from the user ID
	 *
	 * @since 3.0
	 *
	 * @param int|string $user_id
	 * @param string     $user_info
	 * @param array      $args
	 *
	 * @return string
	 */
	public static function get_user_display_name( $user_id, $user_info = 'display_name', $args = array() ) {
		$defaults = array(
			'blank' => false,
			'link'  => false,
			'size'  => 96,
		);

		$args = wp_parse_args( $args, $defaults );
		$user = get_userdata( $user_id );
		$info = '';

		if ( $user ) {
			if ( $user_info === 'avatar' ) {
				$info = get_avatar( $user_id, $args['size'] );
			} elseif ( $user_info === 'author_link' ) {
				$info = get_author_posts_url( $user_id );
			} else {
				$info = $user->$user_info ?? '';
			}

			if ( 'display_name' === $user_info && ! $info && ! $args['blank'] ) {
				$info = $user->user_login;
			}
		}

		if ( $args['link'] ) {
			return '<a href="' . esc_url( admin_url( 'user-edit.php?user_id=' . $user_id ) ) . '">' . $info . '</a>';
		}

		return $info;
	}

	/**
	 * @param string $type
	 *
	 * @return array
	 */
	public static function get_field_types( $type ) {
		$single_input    = self::single_input_fields();
		$multiple_input  = array( 'radio', 'checkbox', 'select', 'scale', 'star', 'lookup' );
		$field_selection = FrmField::all_field_selection();
		$field_types     = array();

		if ( in_array( $type, $single_input, true ) ) {
			self::field_types_for_input( $single_input, $field_selection, $field_types );
		} elseif ( in_array( $type, $multiple_input, true ) ) {
			self::field_types_for_input( $multiple_input, $field_selection, $field_types );
		} elseif ( isset( $field_selection[ $type ] ) ) {
			$field_types[ $type ] = $field_selection[ $type ];
		}

		return apply_filters( 'frm_switch_field_types', $field_types, compact( 'type', 'field_selection' ) );
	}

	/**
	 * Get a list of all fields that use a single value input.
	 *
	 * @since 4.0
	 *
	 * @return array
	 */
	public static function single_input_fields() {
		$fields = array(
			'text',
			'textarea',
			'rte',
			'number',
			'email',
			'url',
			'date',
			'phone',
			'hidden',
			'time',
			'tag',
			'password',
			'gdpr',
		);
		return apply_filters( 'frm_single_input_fields', $fields );
	}

	/**
	 * @param string[] $inputs
	 * @param array    $fields
	 * @param array    $field_types
	 *
	 * @return void
	 */
	private static function field_types_for_input( $inputs, $fields, &$field_types ) {
		foreach ( $inputs as $input ) {
			// This may not be set if a field type was removed using the frm_available_fields or frm_pro_available_fields filters.
			if ( array_key_exists( $input, $fields ) ) {
				$field_types[ $input ] = $fields[ $input ];
			}
			unset( $input );
		}
	}

	/**
	 * Check if current field option is an "other" option
	 *
	 * @since 2.0.6
	 *
	 * @param string $opt_key
	 *
	 * @return bool Returns true if current field option is an "Other" option
	 */
	public static function is_other_opt( $opt_key ) {
		return $opt_key && str_starts_with( $opt_key, 'other_' );
	}

	/**
	 * Get value that belongs in "Other" text box
	 *
	 * @since 2.0.6
	 *
	 * @param array $args
	 *
	 * @return string
	 */
	public static function get_other_val( $args ) { // phpcs:ignore SlevomatCodingStandard.Complexity.Cognitive.ComplexityTooHigh
		$defaults  = array(
			'opt_key' => 0,
			'field'   => array(),
			'parent'  => false,
			'pointer' => false,
		);
		$args      = wp_parse_args( $args, $defaults );
		$opt_key   = $args['opt_key'];
		$field     = $args['field'];
		$parent    = $args['parent'];
		$pointer   = $args['pointer'];
		$other_val = '';

		// If option is an "other" option and there is a value set for this field,
		// Check if the value belongs in the current "Other" option text field
		if ( ! self::is_other_opt( $opt_key ) || ! FrmField::is_option_true( $field, 'value' ) ) {
			return $other_val;
		}

		// Check posted vals before checking saved values
		// For fields inside repeating sections - note, don't check if $pointer is true because it will often be zero
		if ( $parent && isset( $_POST['item_meta'][ $parent ][ $pointer ]['other'][ $field['id'] ] ) ) { // phpcs:ignore WordPress.Security.NonceVerification.Missing
			if ( FrmField::is_field_with_multiple_values( $field ) ) {
				$other_val = isset( $_POST['item_meta'][ $parent ][ $pointer ]['other'][ $field['id'] ][ $opt_key ] ) ? sanitize_text_field( wp_unslash( $_POST['item_meta'][ $parent ][ $pointer ]['other'][ $field['id'] ][ $opt_key ] ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification.Missing, SlevomatCodingStandard.Files.LineLength.LineTooLong
			} else {
				// phpcs:ignore WordPress.Security.NonceVerification.Missing
				$other_val = sanitize_text_field( wp_unslash( $_POST['item_meta'][ $parent ][ $pointer ]['other'][ $field['id'] ] ) );
			}

			return $other_val;
		}

		if ( isset( $field['id'], $_POST['item_meta']['other'][ $field['id'] ] ) ) { // phpcs:ignore WordPress.Security.NonceVerification.Missing
			// For normal fields

			if ( FrmField::is_field_with_multiple_values( $field ) ) {
				// phpcs:ignore WordPress.Security.NonceVerification.Missing, SlevomatCodingStandard.Files.LineLength.LineTooLong
				$other_val = isset( $_POST['item_meta']['other'][ $field['id'] ][ $opt_key ] ) ? sanitize_text_field( wp_unslash( $_POST['item_meta']['other'][ $field['id'] ][ $opt_key ] ) ) : '';
			} else {
				$other_val = sanitize_text_field( wp_unslash( $_POST['item_meta']['other'][ $field['id'] ] ) ); // phpcs:ignore WordPress.Security.NonceVerification.Missing
			}

			return $other_val;
		}//end if

		// For checkboxes
		if ( $field['type'] === 'checkbox' && is_array( $field['value'] ) ) {
			// Check if there is an "other" val in saved value and make sure the
			// "other" val is not equal to the Other checkbox option
			// phpcs:ignore Universal.Operators.StrictComparisons
			if ( isset( $field['value'][ $opt_key ] ) && $field['options'][ $opt_key ] != $field['value'][ $opt_key ] ) {
				$other_val = $field['value'][ $opt_key ];
			}
		} else {
			/**
			 * For radio buttons and dropdowns
			 * Check if saved value equals any of the options. If not, set it as the other value.
			 */
			foreach ( $field['options'] as $opt_val ) {
				$temp_val = is_array( $opt_val ) ? $opt_val['value'] : $opt_val;

				// Multi-select dropdowns - key is not preserved
				if ( is_array( $field['value'] ) ) {
					// phpcs:ignore WordPress.PHP.StrictInArray.MissingTrueStrict
					$o_key = array_search( $temp_val, $field['value'] );

					if ( isset( $field['value'][ $o_key ] ) ) {
						unset( $field['value'][ $o_key ], $o_key );
					}
				} elseif ( $temp_val == $field['value'] ) { // phpcs:ignore Universal.Operators.StrictComparisons
					// For radio and regular dropdowns
					return '';
				} else {
					$other_val = $field['value'];
				}
				unset( $opt_val, $temp_val );
			}

			// For multi-select dropdowns only
			if ( is_array( $field['value'] ) && $field['value'] ) {
				$other_val = reset( $field['value'] );
			}
		}//end if

		return $other_val;
	}

	/**
	 * Check if another plugin handles the text box for "Other" options.
	 * Pro checks that this method exists to know the frm_prepare_other_input and
	 * frm_include_other_input hooks are available.
	 *
	 * @since 7.0
	 *
	 * @return bool
	 */
	public static function other_input_is_handled() {
		return false !== has_filter( 'frm_prepare_other_input' ) && false !== has_action( 'frm_include_other_input' );
	}

	/**
	 * Check if there is a saved value for the "Other" text field. If so, set it as the $other_val.
	 * Intended for front-end use
	 *
	 * @since 2.0.6
	 *
	 * @param array  $args Should include field, opt_key and field name.
	 * @param bool   $other_opt
	 * @param string $checked
	 *
	 * @return array Other args.
	 */
	public static function prepare_other_input( $args, &$other_opt, &$checked ) {
		$other_args = array(
			'name'  => '',
			'value' => '',
		);

		if ( self::other_input_is_handled() ) {
			/**
			 * Prepares the text box for an "Other" option, in place of the fallback below.
			 *
			 * @since 7.0
			 *
			 * @param array $prepared {
			 *
			 *     @type array       $other_args The name and value for the text box.
			 *     @type bool        $other_opt  True when this is an "Other" option.
			 *     @type bool|string $checked    The checked attribute for the option.
			 * }
			 *
			 * @param array $args Includes field, opt_key and field_name.
			 */
			$prepared = apply_filters( 'frm_prepare_other_input', compact( 'other_args', 'other_opt', 'checked' ), $args );

			if ( is_array( $prepared ) && isset( $prepared['other_args'], $prepared['other_opt'] ) ) {
				$other_opt = $prepared['other_opt'];
				$checked   = $prepared['checked'] ?? $checked;

				return $prepared['other_args'];
			}
		}//end if

		// Fallback for when Pro is not active or is older than 7.0. Remove the rest of this method,
		// set_other_name() and set_other_value() once Pro is required for "Other" options.

		// Check if this is an "Other" option.
		if ( ! self::is_other_opt( $args['opt_key'] ) ) {
			return $other_args;
		}

		$other_opt = true;

		self::set_other_name( $args, $other_args );
		self::set_other_value( $args, $other_args );

		if ( '' !== $other_args['value'] ) {
			$checked = 'checked="checked" ';
		}

		// If 'other' is selected as one of the default values for a checkbox field, 'checked' attribute should be on.
		if ( ! $checked &&
			$args['field']['type'] === 'checkbox' &&
			is_array( $args['field']['value'] ) &&
			isset( $args['field_val'] ) &&
			in_array( $args['field_val'], $args['field']['value'], true )
		) {
			$checked = 'checked="checked" ';
		}

		return $other_args;
	}

	/**
	 * @since 2.0.6
	 *
	 * @param array $args
	 * @param array $other_args
	 *
	 * @return void
	 */
	private static function set_other_name( $args, &$other_args ) {
		// Set up name for other field
		$other_args['name'] = str_replace( '[]', '', $args['field_name'] );
		$other_args['name'] = preg_replace( '/\[' . $args['field']['id'] . '\]$/', '', $other_args['name'] );
		$other_args['name'] = $other_args['name'] . '[other][' . $args['field']['id'] . ']';

		// Converts item_meta[field_id] => item_meta[other][field_id] and
		// item_meta[parent][0][field_id] => item_meta[parent][0][other][field_id]
		if ( FrmField::is_field_with_multiple_values( $args['field'] ) ) {
			$other_args['name'] .= '[' . $args['opt_key'] . ']';
		}
	}

	/**
	 * Find the parent and pointer, and get text for "other" text field
	 *
	 * @since 2.0.6
	 *
	 * @param array $args
	 * @param array $other_args
	 *
	 * @return void
	 */
	private static function set_other_value( $args, &$other_args ) {
		$parent  = '';
		$pointer = '';

		// Check for parent ID and pointer
		$temp_array = explode( '[', $args['field_name'] );

		// Count should only be greater than 3 if inside of a repeating section
		if ( count( $temp_array ) > 3 ) {
			$parent  = str_replace( ']', '', $temp_array[1] );
			$pointer = str_replace( ']', '', $temp_array[2] );
		}

		// Get text for "other" text field
		$other_args['value'] = self::get_other_val(
			array(
				'opt_key' => $args['opt_key'],
				'field'   => $args['field'],
				'parent'  => $parent,
				'pointer' => $pointer,
			)
		);
	}

	/**
	 * If this field includes an other option, show it
	 *
	 * @since 2.0.6
	 *
	 * @param array $args
	 *
	 * @return void
	 */
	public static function include_other_input( $args ) {
		if ( ! $args['other_opt'] ) {
			return;
		}

		if ( self::other_input_is_handled() ) {
			/**
			 * Shows the text box for an "Other" option, in place of the fallback below.
			 *
			 * @since 7.0
			 *
			 * @param array $args Includes field, opt_key, html_id, name, value, checked and read_only.
			 */
			do_action( 'frm_include_other_input', $args );
			return;
		}

		// Fallback for when Pro is not active or is older than 7.0. Remove the rest of this method
		// once Pro is required for "Other" options.

		$classes = array( 'frm_other_input' );

		if ( ! $args['checked'] || trim( $args['checked'] ) === '' ) {
			// Hide the field if the other option is not selected
			$classes[] = 'frm_pos_none';
		}

		if ( $args['field']['type'] === 'select' && ! empty( $args['field']['multiple'] ) ) {
			$classes[] = 'frm_other_full';
		}

		// Set up HTML ID for Other field
		$other_id = self::get_other_field_html_id( $args['field']['type'], $args['html_id'], $args['opt_key'] );

		$label = $args['opt_label'] ?? $args['field']['name'];

		// phpcs:disable Generic.WhiteSpace.ScopeIndent
		echo '<label for="' . esc_attr( $other_id ) . '" class="frm_screen_reader frm_hidden">' .
			esc_html( $label ) .
			'</label>' .
			'<input type="text" id="' . esc_attr( $other_id ) . '" class="' . esc_attr( implode( ' ', $classes ) ) . '" ' .
			( $args['read_only'] ? ' readonly="readonly" disabled="disabled"' : '' ) .
			' name="' . esc_attr( $args['name'] ) . '" value="' . esc_attr( $args['value'] ) . '" />';
		// phpcs:enable Generic.WhiteSpace.ScopeIndent
	}

	/**
	 * Get the HTML id for an "Other" text field
	 * Note: This does not affect fields in repeating sections
	 *
	 * @since 2.0.08
	 *
	 * @param string      $type    Field type.
	 * @param string      $html_id
	 * @param bool|string $opt_key
	 *
	 * @return string Other ID.
	 */
	public static function get_other_field_html_id( $type, $html_id, $opt_key = false ) {
		$other_id = $html_id;

		// If hidden radio field, add an opt key of 0
		if ( $type === 'radio' && $opt_key === false ) {
			$opt_key = 0;
		}

		if ( $opt_key !== false ) {
			$other_id .= '-' . $opt_key;
		}

		return $other_id . '-otext';
	}

	/**
	 * @param array|string $val
	 *
	 * @return array|string
	 */
	public static function switch_field_ids( $val ) {
		global $frm_duplicate_ids;
		$replace      = array();
		$replace_with = array();

		foreach ( (array) $frm_duplicate_ids as $old => $new ) {
			$replace[]      = '[if ' . $old . ']';
			$replace_with[] = '[if ' . $new . ']';
			$replace[]      = '[if ' . $old . ' ';
			$replace_with[] = '[if ' . $new . ' ';
			$replace[]      = '[/if ' . $old . ']';
			$replace_with[] = '[/if ' . $new . ']';
			$replace[]      = '[\/if ' . $old . ']';
			$replace_with[] = '[\/if ' . $new . ']';
			$replace[]      = '[foreach ' . $old . ']';
			$replace_with[] = '[foreach ' . $new . ']';
			$replace[]      = '[/foreach ' . $old . ']';
			$replace_with[] = '[/foreach ' . $new . ']';
			$replace[]      = '[\/foreach ' . $old . ']';
			$replace_with[] = '[\/foreach ' . $new . ']';
			$replace[]      = '[' . $old . ']';
			$replace_with[] = '[' . $new . ']';
			$replace[]      = '[' . $old . ' ';
			$replace_with[] = '[' . $new . ' ';
			$replace[]      = 'field_id="' . $old . '"';
			$replace_with[] = 'field_id="' . $new . '"';
			$replace[]      = 'field_id=\"' . $old . '\"';
			$replace_with[] = 'field_id=\"' . $new . '\"';
			// This covers conditional logic.
			$replace[]      = '_field":"' . $old . '","';
			$replace_with[] = '_field":"' . $new . '","';
			unset( $old, $new );
		}//end foreach

		if ( ! is_array( $val ) ) {
			return str_replace( $replace, $replace_with, $val );
		}

		foreach ( $val as $k => $v ) {
			if ( ! is_string( $v ) ) {
				continue;
			}

			if ( 'custom_html' === $k ) {
				$val[ $k ] = self::switch_ids_except_strings( $replace, $replace_with, array( '[if description]', '[description]', '[/if description]' ), $v );
				unset( $k, $v );
				continue;
			}

			$val[ $k ] = str_replace( $replace, $replace_with, $v );
			unset( $k, $v );
		}

		return $val;
	}

	/**
	 * Removes exception strings from replacement arrays and replaces the rest in the provided value string.
	 *
	 * @since 6.14
	 *
	 * @param array  $replace      Values to be replaced.
	 * @param array  $replace_with Replacement values.
	 * @param array  $exceptions   Array of strings to skip.
	 * @param string $value        Value to be updated.
	 *
	 * @return string
	 */
	private static function switch_ids_except_strings( $replace, $replace_with, $exceptions, $value ) {
		foreach ( $exceptions as $exception ) {
			$index = array_search( $exception, $replace, true );

			if ( false === $index ) {
				continue;
			}
			unset( $replace[ $index ], $replace_with[ $index ] );
		}

		return str_replace( $replace, $replace_with, $value );
	}

	/**
	 * @since 4.0
	 *
	 * @return void
	 */
	public static function bulk_options_overlay() {
		$prepop = array();
		self::get_bulk_prefilled_opts( $prepop, true );

		include FrmAppHelper::plugin_path() . '/classes/views/frm-fields/back-end/bulk-options-overlay.php';
	}

	/**
	 * @return array
	 */
	public static function get_us_states() {
		$states = array(
			'AL' => 'Alabama',
			'AK' => 'Alaska',
			'AR' => 'Arkansas',
			'AZ' => 'Arizona',
			'CA' => 'California',
			'CO' => 'Colorado',
			'CT' => 'Connecticut',
			'DE' => 'Delaware',
			'DC' => 'District of Columbia',
			'FL' => 'Florida',
			'GA' => 'Georgia',
			'HI' => 'Hawaii',
			'ID' => 'Idaho',
			'IL' => 'Illinois',
			'IN' => 'Indiana',
			'IA' => 'Iowa',
			'KS' => 'Kansas',
			'KY' => 'Kentucky',
			'LA' => 'Louisiana',
			'ME' => 'Maine',
			'MD' => 'Maryland',
			'MA' => 'Massachusetts',
			'MI' => 'Michigan',
			'MN' => 'Minnesota',
			'MS' => 'Mississippi',
			'MO' => 'Missouri',
			'MT' => 'Montana',
			'NE' => 'Nebraska',
			'NV' => 'Nevada',
			'NH' => 'New Hampshire',
			'NJ' => 'New Jersey',
			'NM' => 'New Mexico',
			'NY' => 'New York',
			'NC' => 'North Carolina',
			'ND' => 'North Dakota',
			'OH' => 'Ohio',
			'OK' => 'Oklahoma',
			'OR' => 'Oregon',
			'PA' => 'Pennsylvania',
			'RI' => 'Rhode Island',
			'SC' => 'South Carolina',
			'SD' => 'South Dakota',
			'TN' => 'Tennessee',
			'TX' => 'Texas',
			'UT' => 'Utah',
			'VT' => 'Vermont',
			'VA' => 'Virginia',
			'WA' => 'Washington',
			'WV' => 'West Virginia',
			'WI' => 'Wisconsin',
			'WY' => 'Wyoming',
		);

		return apply_filters( 'frm_us_states', $states );
	}

	/**
	 * @return array
	 */
	public static function get_countries() {
		$countries = array(
			__( 'Afghanistan', 'formidable' ),
			__( 'Aland Islands', 'formidable' ),
			__( 'Albania', 'formidable' ),
			__( 'Algeria', 'formidable' ),
			__( 'American Samoa', 'formidable' ),
			__( 'Andorra', 'formidable' ),
			__( 'Angola', 'formidable' ),
			__( 'Anguilla', 'formidable' ),
			__( 'Antarctica', 'formidable' ),
			__( 'Antigua and Barbuda', 'formidable' ),
			__( 'Argentina', 'formidable' ),
			__( 'Armenia', 'formidable' ),
			__( 'Aruba', 'formidable' ),
			__( 'Australia', 'formidable' ),
			__( 'Austria', 'formidable' ),
			__( 'Azerbaijan', 'formidable' ),
			__( 'Bahamas', 'formidable' ),
			__( 'Bahrain', 'formidable' ),
			__( 'Bangladesh', 'formidable' ),
			__( 'Barbados', 'formidable' ),
			__( 'Belarus', 'formidable' ),
			__( 'Belgium', 'formidable' ),
			__( 'Belize', 'formidable' ),
			__( 'Benin', 'formidable' ),
			__( 'Bermuda', 'formidable' ),
			__( 'Bhutan', 'formidable' ),
			__( 'Bolivia', 'formidable' ),
			__( 'Bonaire, Sint Eustatius and Saba', 'formidable' ),
			__( 'Bosnia and Herzegovina', 'formidable' ),
			__( 'Botswana', 'formidable' ),
			__( 'Bouvet Island', 'formidable' ),
			__( 'Brazil', 'formidable' ),
			__( 'British Indian Ocean Territory', 'formidable' ),
			__( 'Brunei', 'formidable' ),
			__( 'Bulgaria', 'formidable' ),
			__( 'Burkina Faso', 'formidable' ),
			__( 'Burundi', 'formidable' ),
			__( 'Cambodia', 'formidable' ),
			__( 'Cameroon', 'formidable' ),
			__( 'Canada', 'formidable' ),
			__( 'Cape Verde', 'formidable' ),
			__( 'Cayman Islands', 'formidable' ),
			__( 'Central African Republic', 'formidable' ),
			__( 'Chad', 'formidable' ),
			__( 'Chile', 'formidable' ),
			__( 'China', 'formidable' ),
			__( 'Christmas Island', 'formidable' ),
			__( 'Cocos (Keeling) Islands', 'formidable' ),
			__( 'Colombia', 'formidable' ),
			__( 'Comoros', 'formidable' ),
			__( 'Congo', 'formidable' ),
			__( 'Cook Islands', 'formidable' ),
			__( 'Costa Rica', 'formidable' ),
			__( 'C&ocirc;te d\'Ivoire', 'formidable' ),
			__( 'Croatia', 'formidable' ),
			__( 'Cuba', 'formidable' ),
			__( 'Curacao', 'formidable' ),
			__( 'Cyprus', 'formidable' ),
			__( 'Czech Republic', 'formidable' ),
			__( 'Denmark', 'formidable' ),
			__( 'Djibouti', 'formidable' ),
			__( 'Dominica', 'formidable' ),
			__( 'Dominican Republic', 'formidable' ),
			__( 'East Timor', 'formidable' ),
			__( 'Ecuador', 'formidable' ),
			__( 'Egypt', 'formidable' ),
			__( 'El Salvador', 'formidable' ),
			__( 'Equatorial Guinea', 'formidable' ),
			__( 'Eritrea', 'formidable' ),
			__( 'Estonia', 'formidable' ),
			__( 'Ethiopia', 'formidable' ),
			__( 'Falkland Islands (Malvinas)', 'formidable' ),
			__( 'Faroe Islands', 'formidable' ),
			__( 'Fiji', 'formidable' ),
			__( 'Finland', 'formidable' ),
			__( 'France', 'formidable' ),
			__( 'French Guiana', 'formidable' ),
			__( 'French Polynesia', 'formidable' ),
			__( 'French Southern Territories', 'formidable' ),
			__( 'Gabon', 'formidable' ),
			__( 'Gambia', 'formidable' ),
			__( 'Georgia', 'formidable' ),
			__( 'Germany', 'formidable' ),
			__( 'Ghana', 'formidable' ),
			__( 'Gibraltar', 'formidable' ),
			__( 'Greece', 'formidable' ),
			__( 'Greenland', 'formidable' ),
			__( 'Grenada', 'formidable' ),
			__( 'Guadeloupe', 'formidable' ),
			__( 'Guam', 'formidable' ),
			__( 'Guatemala', 'formidable' ),
			__( 'Guernsey', 'formidable' ),
			__( 'Guinea', 'formidable' ),
			__( 'Guinea-Bissau', 'formidable' ),
			__( 'Guyana', 'formidable' ),
			__( 'Haiti', 'formidable' ),
			__( 'Heard Island and McDonald Islands', 'formidable' ),
			__( 'Holy See', 'formidable' ),
			__( 'Honduras', 'formidable' ),
			__( 'Hong Kong', 'formidable' ),
			__( 'Hungary', 'formidable' ),
			__( 'Iceland', 'formidable' ),
			__( 'India', 'formidable' ),
			__( 'Indonesia', 'formidable' ),
			__( 'Iran', 'formidable' ),
			__( 'Iraq', 'formidable' ),
			__( 'Ireland', 'formidable' ),
			__( 'Israel', 'formidable' ),
			__( 'Isle of Man', 'formidable' ),
			__( 'Italy', 'formidable' ),
			__( 'Jamaica', 'formidable' ),
			__( 'Japan', 'formidable' ),
			__( 'Jersey', 'formidable' ),
			__( 'Jordan', 'formidable' ),
			__( 'Kazakhstan', 'formidable' ),
			__( 'Kenya', 'formidable' ),
			__( 'Kiribati', 'formidable' ),
			__( 'North Korea', 'formidable' ),
			__( 'South Korea', 'formidable' ),
			__( 'Kosovo', 'formidable' ),
			__( 'Kuwait', 'formidable' ),
			__( 'Kyrgyzstan', 'formidable' ),
			__( 'Laos', 'formidable' ),
			__( 'Latvia', 'formidable' ),
			__( 'Lebanon', 'formidable' ),
			__( 'Lesotho', 'formidable' ),
			__( 'Liberia', 'formidable' ),
			__( 'Libya', 'formidable' ),
			__( 'Liechtenstein', 'formidable' ),
			__( 'Lithuania', 'formidable' ),
			__( 'Luxembourg', 'formidable' ),
			__( 'Macao', 'formidable' ),
			__( 'Macedonia', 'formidable' ),
			__( 'Madagascar', 'formidable' ),
			__( 'Malawi', 'formidable' ),
			__( 'Malaysia', 'formidable' ),
			__( 'Maldives', 'formidable' ),
			__( 'Mali', 'formidable' ),
			__( 'Malta', 'formidable' ),
			__( 'Marshall Islands', 'formidable' ),
			__( 'Martinique', 'formidable' ),
			__( 'Mauritania', 'formidable' ),
			__( 'Mauritius', 'formidable' ),
			__( 'Mayotte', 'formidable' ),
			__( 'Mexico', 'formidable' ),
			__( 'Micronesia', 'formidable' ),
			__( 'Moldova', 'formidable' ),
			__( 'Monaco', 'formidable' ),
			__( 'Mongolia', 'formidable' ),
			__( 'Montenegro', 'formidable' ),
			__( 'Montserrat', 'formidable' ),
			__( 'Morocco', 'formidable' ),
			__( 'Mozambique', 'formidable' ),
			__( 'Myanmar', 'formidable' ),
			__( 'Namibia', 'formidable' ),
			__( 'Nauru', 'formidable' ),
			__( 'Nepal', 'formidable' ),
			__( 'Netherlands', 'formidable' ),
			__( 'New Caledonia', 'formidable' ),
			__( 'New Zealand', 'formidable' ),
			__( 'Nicaragua', 'formidable' ),
			__( 'Niger', 'formidable' ),
			__( 'Nigeria', 'formidable' ),
			__( 'Niue', 'formidable' ),
			__( 'Norfolk Island', 'formidable' ),
			__( 'Northern Mariana Islands', 'formidable' ),
			__( 'Norway', 'formidable' ),
			__( 'Oman', 'formidable' ),
			__( 'Pakistan', 'formidable' ),
			__( 'Palau', 'formidable' ),
			__( 'Palestine', 'formidable' ),
			__( 'Panama', 'formidable' ),
			__( 'Papua New Guinea', 'formidable' ),
			__( 'Paraguay', 'formidable' ),
			__( 'Peru', 'formidable' ),
			__( 'Philippines', 'formidable' ),
			__( 'Pitcairn', 'formidable' ),
			__( 'Poland', 'formidable' ),
			__( 'Portugal', 'formidable' ),
			__( 'Puerto Rico', 'formidable' ),
			__( 'Qatar', 'formidable' ),
			__( 'Reunion', 'formidable' ),
			__( 'Romania', 'formidable' ),
			__( 'Russia', 'formidable' ),
			__( 'Rwanda', 'formidable' ),
			__( 'Saint Barthelemy', 'formidable' ),
			__( 'Saint Helena, Ascension and Tristan da Cunha', 'formidable' ),
			__( 'Saint Kitts and Nevis', 'formidable' ),
			__( 'Saint Lucia', 'formidable' ),
			__( 'Saint Martin (French part)', 'formidable' ),
			__( 'Saint Pierre and Miquelon', 'formidable' ),
			__( 'Saint Vincent and the Grenadines', 'formidable' ),
			__( 'Samoa', 'formidable' ),
			__( 'San Marino', 'formidable' ),
			__( 'Sao Tome and Principe', 'formidable' ),
			__( 'Saudi Arabia', 'formidable' ),
			__( 'Senegal', 'formidable' ),
			__( 'Serbia', 'formidable' ),
			__( 'Seychelles', 'formidable' ),
			__( 'Sierra Leone', 'formidable' ),
			__( 'Singapore', 'formidable' ),
			__( 'Sint Maarten (Dutch part)', 'formidable' ),
			__( 'Slovakia', 'formidable' ),
			__( 'Slovenia', 'formidable' ),
			__( 'Solomon Islands', 'formidable' ),
			__( 'Somalia', 'formidable' ),
			__( 'South Africa', 'formidable' ),
			__( 'South Georgia and the South Sandwich Islands', 'formidable' ),
			__( 'South Sudan', 'formidable' ),
			__( 'Spain', 'formidable' ),
			__( 'Sri Lanka', 'formidable' ),
			__( 'Sudan', 'formidable' ),
			__( 'Suriname', 'formidable' ),
			__( 'Svalbard and Jan Mayen', 'formidable' ),
			__( 'Swaziland', 'formidable' ),
			__( 'Sweden', 'formidable' ),
			__( 'Switzerland', 'formidable' ),
			__( 'Syria', 'formidable' ),
			__( 'Taiwan', 'formidable' ),
			__( 'Tajikistan', 'formidable' ),
			__( 'Tanzania', 'formidable' ),
			__( 'Thailand', 'formidable' ),
			__( 'Timor-Leste', 'formidable' ),
			__( 'Togo', 'formidable' ),
			__( 'Tokelau', 'formidable' ),
			__( 'Tonga', 'formidable' ),
			__( 'Trinidad and Tobago', 'formidable' ),
			__( 'Tunisia', 'formidable' ),
			__( 'Turkey', 'formidable' ),
			__( 'Turkmenistan', 'formidable' ),
			__( 'Turks and Caicos Islands', 'formidable' ),
			__( 'Tuvalu', 'formidable' ),
			__( 'Uganda', 'formidable' ),
			__( 'Ukraine', 'formidable' ),
			__( 'United Arab Emirates', 'formidable' ),
			__( 'United Kingdom', 'formidable' ),
			__( 'United States', 'formidable' ),
			__( 'United States Minor Outlying Islands', 'formidable' ),
			__( 'Uruguay', 'formidable' ),
			__( 'Uzbekistan', 'formidable' ),
			__( 'Vanuatu', 'formidable' ),
			__( 'Vatican City', 'formidable' ),
			__( 'Venezuela', 'formidable' ),
			__( 'Vietnam', 'formidable' ),
			__( 'Virgin Islands, British', 'formidable' ),
			__( 'Virgin Islands, U.S.', 'formidable' ),
			__( 'Wallis and Futuna', 'formidable' ),
			__( 'Western Sahara', 'formidable' ),
			__( 'Yemen', 'formidable' ),
			__( 'Zambia', 'formidable' ),
			__( 'Zimbabwe', 'formidable' ),
		);

		sort( $countries, SORT_LOCALE_STRING );
		return apply_filters( 'frm_countries', $countries );
	}

	/**
	 * Gets bulk prefilled options.
	 *
	 * @since 5.0.04 Add `$include_class` param.
	 *
	 * @param array       $prepop        Bulk options.
	 * @param array|false $include_class Include the class in the bulk options.
	 *
	 * @return void
	 */
	public static function get_bulk_prefilled_opts( array &$prepop, $include_class = false ) {
		// Countries.
		$countries = self::get_countries();

		if ( $include_class ) {
			$countries['class'] = 'frm-countries-opts';
		}

		$prepop[ __( 'Countries', 'formidable' ) ] = $countries;

		// State abv.
		$states    = self::get_us_states();
		$state_abv = array_keys( $states );
		sort( $state_abv );

		if ( $include_class ) {
			$state_abv['class'] = 'frm-state-abv-opts';
		}

		$prepop[ __( 'U.S. State Abbreviations', 'formidable' ) ] = $state_abv;

		// States.
		$states = array_values( $states );
		sort( $states );

		if ( $include_class ) {
			$states['class'] = 'frm-states-opts';
		}

		$prepop[ __( 'U.S. States', 'formidable' ) ] = $states;
		unset( $state_abv, $states );

		// Age.
		$ages = array(
			__( 'Under 18', 'formidable' ),
			__( '18-24', 'formidable' ),
			__( '25-34', 'formidable' ),
			__( '35-44', 'formidable' ),
			__( '45-54', 'formidable' ),
			__( '55-64', 'formidable' ),
			__( '65 or Above', 'formidable' ),
			__( 'Prefer Not to Answer', 'formidable' ),
		);

		if ( $include_class ) {
			$ages['class'] = 'frm-age-opts';
		}

		$prepop[ __( 'Age', 'formidable' ) ] = $ages;

		// Satisfaction.
		$satisfaction = array(
			__( 'Very Unsatisfied', 'formidable' ),
			__( 'Unsatisfied', 'formidable' ),
			__( 'Neutral', 'formidable' ),
			__( 'Satisfied', 'formidable' ),
			__( 'Very Satisfied', 'formidable' ),
			__( 'N/A', 'formidable' ),
		);

		if ( $include_class ) {
			$satisfaction['class'] = 'frm-satisfaction-opts';
		}

		$prepop[ __( 'Satisfaction', 'formidable' ) ] = $satisfaction;

		// Importance.
		$importance = array(
			__( 'Not at all Important', 'formidable' ),
			__( 'Somewhat Important', 'formidable' ),
			__( 'Neutral', 'formidable' ),
			__( 'Important', 'formidable' ),
			__( 'Very Important', 'formidable' ),
			__( 'N/A', 'formidable' ),
		);

		if ( $include_class ) {
			$importance['class'] = 'frm-importance-opts';
		}

		$prepop[ __( 'Importance', 'formidable' ) ] = $importance;

		// Agreement.
		$agreement = array(
			__( 'Strongly Disagree', 'formidable' ),
			__( 'Disagree', 'formidable' ),
			__( 'Neutral', 'formidable' ),
			__( 'Agree', 'formidable' ),
			__( 'Strongly Agree', 'formidable' ),
			__( 'N/A', 'formidable' ),
		);

		if ( $include_class ) {
			$agreement['class'] = 'frm-agreement-opts';
		}

		$prepop[ __( 'Agreement', 'formidable' ) ] = $agreement;

		// Likely.
		$likely = array(
			__( 'Extremely Unlikely', 'formidable' ),
			__( 'Unlikely', 'formidable' ),
			__( 'Neutral', 'formidable' ),
			__( 'Likely', 'formidable' ),
			__( 'Extremely Likely', 'formidable' ),
			__( 'N/A', 'formidable' ),
		);

		if ( $include_class ) {
			$likely['class'] = 'frm-likely-opts';
		}

		$prepop[ __( 'Likely', 'formidable' ) ] = $likely;

		$prepop = apply_filters( 'frm_bulk_field_choices', $prepop );
	}

	/**
	 * Display a field value selector
	 *
	 * @since 2.03.05
	 *
	 * @param int   $selector_field_id
	 * @param array $selector_args
	 *
	 * @return void
	 */
	public static function display_field_value_selector( $selector_field_id, $selector_args ) {
		$field_value_selector = FrmFieldFactory::create_field_value_selector( $selector_field_id, $selector_args );
		$field_value_selector->display();
	}

	/**
	 * Convert a field object to a flat array
	 *
	 * @since 2.03.05
	 *
	 * @param object $field
	 *
	 * @return array
	 */
	public static function convert_field_object_to_flat_array( $field ) {
		$field_options = is_array( $field->field_options ) ? $field->field_options : array();
		$field_array   = get_object_vars( $field );
		unset( $field_array['field_options'] );

		return $field_array + $field_options;
	}

	/**
	 * Shows add field link.
	 *
	 * @since 6.30
	 *
	 * @param array $field_type See file `classes/views/frm-forms/add_field_links.php`.
	 *
	 * @return void
	 */
	public static function show_add_field_link( $field_type ) {
		$field_label = FrmFormsHelper::get_field_link_name( $field_type );
		$classes     = 'frmbutton frm6 frm_t' . $field_type['key'];
		$type        = explode( '|', $field_type['key'] )[0];
		$field       = FrmFieldFactory::get_field_type( $type );

		if ( ! $field->allows_in_repeater() ) {
			$classes .= ' frm-no-repeater';
		}

		if ( ! empty( $field_type['hide'] ) ) {
			$classes .= ' frm_hidden';
		}
		?>
<li class="<?php echo esc_attr( $classes ); ?>" id="<?php echo esc_attr( $field_type['key'] ); ?>">
	<a href="#" class="frm_add_field" title="<?php echo esc_attr( $field_label ); ?>" role="button" aria-label="<?php echo esc_attr( $field_label ); ?>">
		<?php FrmAppHelper::icon_by_class( FrmFormsHelper::get_field_link_icon( $field_type ) ); ?>
		<span><?php echo esc_html( $field_label ); ?></span>
		<?php
		if ( 'credit_card' === $field_type['key'] && ! FrmTransLiteAppHelper::payments_table_exists() ) {
			FrmAppHelper::show_pill_text();
		}
		?>
	</a>
</li>
		<?php
	}

	/**
	 * @since 4.04
	 *
	 * @param array $args
	 *
	 * @return void
	 */
	public static function show_add_field_buttons( $args ) {
		$field_key    = $args['field_key'];
		$field_type   = $args['field_type'];
		$field_label  = FrmAppHelper::icon_by_class( FrmFormsHelper::get_field_link_icon( $field_type ), array( 'echo' => false ) );
		$field_name   = FrmFormsHelper::get_field_link_name( $field_type );
		$field_label .= ' <span>' . $field_name . '</span>';

		if ( ! empty( $field_type['is_new'] ) ) {
			ob_start();
			FrmAppHelper::show_pill_text();
			$field_label .= ob_get_clean();
		}

		// If the individual field isn't allowed, disable it.
		$link = isset( $field_type['link'] ) ? esc_url_raw( $field_type['link'] ) : '';

		list(
			$run_filter,
			$single_no_allow,
			$install_data,
			$requires,
			$has_show_upgrade_class,
			$has_show_update_class,
			$upgrading,
			$update_addon_name
		) = self::get_field_upgrade_state( $field_type );

		$show_upgrade    = $has_show_upgrade_class || $has_show_update_class || str_contains( $args['no_allow_class'], 'frm_show_upgrade' );
		$upgrade_label   = '';
		$upgrade_message = '';

		if ( $show_upgrade ) {
			/* translators: %s: Field name */
			$upgrade_label = sprintf( esc_html__( '%s fields', 'formidable' ), $field_name );

			if ( isset( $field_type['message'] ) ) {
				$upgrade_message = FrmAppHelper::kses( $field_type['message'], array( 'a', 'img' ) );
			}
		}

		$li_params = array(
			'class'         => 'frmbutton frm6 ' . $args['no_allow_class'] . $single_no_allow . ' frm_t' . str_replace( '|', '-', $field_key ),
			'id'            => $field_key,
			'data-upgrade'  => $upgrade_label,
			'data-link'     => $link,
			'data-medium'   => 'builder',
			'data-oneclick' => $install_data,
			'data-content'  => $field_key,
			'data-requires' => $requires,
		);

		if ( ! empty( $field_type['hide'] ) ) {
			$li_params['class'] .= ' frm_hidden';
		}

		if ( ! $show_upgrade && ! empty( $field_type['limit'] ) ) {
			$li_params = self::update_params_with_limit_data( $li_params, $args['id'], $field_key, $field_type['limit'] );
		}

		if ( ! empty( $field_type['upsell_image'] ) ) {
			$li_params['data-upsell-image'] = $field_type['upsell_image'];
		}

		if ( ! empty( $field_type['learn-more'] ) ) {
			$li_params['data-learn-more'] = FrmAppHelper::get_doc_url(
				$field_type['learn-more'],
				'form-builder-add-fields',
				str_contains( $field_type['learn-more'], '/' )
			);
		}

		if ( $has_show_update_class ) {
			$li_params['data-message'] = sprintf(
				// translators: %1$s: Add-on name, %2$s: Field type name.
				esc_html__( 'You need a newer version of %1$s for %2$s fields.', 'formidable' ),
				$update_addon_name,
				$field_name
			);
		} elseif ( isset( $upgrading['url'] ) ) {
			$li_params['data-message'] = sprintf(
				// translators: %s: Field name
				esc_html__( 'You already have access to %s fields, you\'ll just need to activate to start using them.', 'formidable' ),
				$field_name
			);
		} elseif ( $upgrade_message ) {
			$li_params['data-message'] = $upgrade_message;
		}
		// phpcs:disable Generic.WhiteSpace.ScopeIndent
		?>
		<li <?php FrmAppHelper::array_to_html_params( $li_params, true ); ?>>
		<?php
		if ( $run_filter ) {
			$field_label = apply_filters( 'frmpro_field_links', $field_label, $args['id'], $field_key );
		}

		FrmAppHelper::kses_echo( $field_label, array( 'a', 'i', 'span', 'use', 'svg' ) );
		?>
		</li>
		<?php
		// phpcs:enable Generic.WhiteSpace.ScopeIndent
	}

	/**
	 * Parse the upgrade and update flags from a field type's icon class.
	 *
	 * @since 6.29
	 *
	 * @param array $field_type Field type configuration, modified in place to strip icon flag classes.
	 *
	 * @return array Upgrade and update state values for the field button, in positional order.
	 */
	private static function get_field_upgrade_state( &$field_type ) {
		$single_no_allow        = ' ';
		$run_filter             = true;
		$has_show_upgrade_class = false;
		$has_show_update_class  = false;
		$install_data           = '';
		$requires               = '';
		$upgrading              = array();
		$update_addon_name      = '';

		if ( isset( $field_type['icon'] ) ) {
			$has_show_upgrade_class = str_contains( $field_type['icon'], ' frm_show_upgrade' );
			$has_show_update_class  = str_contains( $field_type['icon'], ' frm_show_update' );
		}

		if ( $has_show_upgrade_class ) {
			$single_no_allow   .= 'frm_show_upgrade';
			$field_type['icon'] = str_replace( ' frm_show_upgrade', '', $field_type['icon'] );
			$run_filter         = false;

			if ( isset( $field_type['addon'] ) ) {
				$upgrading = FrmAddonsController::install_link( $field_type['addon'] );

				if ( isset( $upgrading['url'] ) ) {
					$install_data = json_encode( $upgrading );
				}

				$requires = FrmFormsHelper::get_plan_required( $upgrading );
			} elseif ( isset( $field_type['require'] ) ) {
				$requires = $field_type['require'];
			}
		}

		if ( $has_show_update_class ) {
			$single_no_allow   .= ' frm_show_update';
			$field_type['icon'] = str_replace( ' frm_show_update', '', $field_type['icon'] );
			$run_filter         = false;
			$addon_slug         = $field_type['addon'] ?? 'pro';

			if ( 'pro' === $addon_slug ) {
				$update_addon_name = __( 'Formidable Pro', 'formidable' );
			} else {
				$addon_data        = FrmAddonsController::get_addon( $addon_slug );
				$update_addon_name = $addon_data && ! empty( $addon_data['title'] ) ? $addon_data['title'] : ucfirst( $addon_slug );
			}

			$install_data = FrmAddonsController::get_update_install_data( $addon_slug );
		}

		return array(
			$run_filter,
			$single_no_allow,
			$install_data,
			$requires,
			$has_show_upgrade_class,
			$has_show_update_class,
			$upgrading,
			$update_addon_name,
		);
	}

	/**
	 * Updates the params with limit data (the data-limit attribute, and possibly the frm_at_limit class).
	 * Some field types are limited to a certain number per form, including coupon fields.
	 *
	 * @since 6.27
	 *
	 * @param array  $li_params  The params.
	 * @param int    $form_id    The form ID.
	 * @param string $field_type The field type.
	 * @param int    $limit      The limit.
	 *
	 * @return array The updated params.
	 */
	private static function update_params_with_limit_data( $li_params, $form_id, $field_type, $limit ) {
		$fields_in_form = FrmDb::get_count(
			'frm_fields',
			array(
				'form_id' => $form_id,
				'type'    => $field_type,
			)
		);

		if ( $fields_in_form >= $limit ) {
			$li_params['class'] .= ' frm_at_limit';
		}

		$li_params['data-limit'] = $limit;

		return $li_params;
	}

	/**
	 * Shows Display format option.
	 *
	 * @since 5.0.04
	 *
	 * @param array $field Field data.
	 *
	 * @return void
	 */
	public static function show_radio_display_format( $field ) {
		$options = self::get_display_format_options( $field );
		$args    = self::get_display_format_args( $field, $options );

		include FrmAppHelper::plugin_path() . '/classes/views/frm-fields/back-end/radio-display-format.php';
	}

	/**
	 * Creates an array that contains variables used for display format options setting.
	 *
	 * @since 6.3.2
	 *
	 * @param array $field The field.
	 *
	 * @return array
	 */
	public static function get_display_format_options( $field ) {
		$options = array(
			'0'       => array(
				'text' => __( 'Simple', 'formidable' ),
				'svg'  => 'frm_simple_radio',
			),
			'1'       => array(
				'text'    => __( 'Images', 'formidable' ),
				'svg'     => 'frm_image_as_option',
				'addon'   => 'pro',
				'upgrade' => __( 'Image Options', 'formidable' ),
				'message' => __( 'Show images instead of radio buttons or check boxes. This is ideal for polls, surveys, segmenting questionnaires and more.', 'formidable' ) . '<img src="' . esc_url( FrmAppHelper::plugin_url() ) . '/images/image-options.png" />', // phpcs:ignore SlevomatCodingStandard.Files.LineLength.LineTooLong
				'content' => 'image-options',
			),
			'buttons' => array(
				'text'    => __( 'Buttons', 'formidable' ),
				'svg'     => 'frm_button_as_option',
				'addon'   => 'surveys',
				'upgrade' => __( 'Button Options', 'formidable' ),
				'message' => __( 'Show buttons for radio buttons or check boxes. This is ideal for polls, surveys, segmenting questionnaires and more.', 'formidable' ),
				'content' => 'button-options',
			),
		);

		if ( 'product' === FrmField::get_field_type( $field ) ) {
			unset( $options['buttons'] );
		}

		/**
		 * Allows modifying the options of Display format setting of Radio field.
		 *
		 * @since 5.0.04
		 *
		 * @param array $options Options.
		 * @param array $field
		 */
		return apply_filters( 'frm_' . $field['type'] . '_display_format_options', $options, $field );
	}

	/**
	 * Gets display format arguments to pass to the images_dropdown() method.
	 *
	 * @since 5.0.04
	 *
	 * @param array $field   Field data.
	 * @param array $options Options array.
	 *
	 * @return array
	 */
	public static function get_display_format_args( $field, $options ) {
		$args = array(
			'selected'    => '0',
			'options'     => array(),
			'name'        => 'field_options[image_options_' . $field['id'] . ']',
			'input_attrs' => array(
				'class' => 'frm_toggle_image_options',
			),
		);

		self::fill_image_setting_options( $options, $args );

		/**
		 * Allows modifying the arguments of Display format setting of Radio field.
		 *
		 * @since 5.0.04
		 *
		 * @param array $args        Arguments.
		 * @param array $method_args The arguments from the method. Contains `field`, `options`.
		 */
		return apply_filters( 'frm_' . $field['type'] . '_display_format_args', $args, compact( 'field', 'options' ) );
	}

	/**
	 * @since 5.0.04
	 *
	 * @param array $options Options.
	 * @param array $args    Arguments.
	 *
	 * @return void
	 */
	private static function fill_image_setting_options( $options, &$args ) {
		foreach ( $options as $key => $option ) {
			$args['options'][ $key ] = $option;

			if ( ! empty( $option['addon'] ) ) {
				$args['options'][ $key ]['custom_attrs'] = self::fill_image_setting_addon_link( $option );
			}

			unset( $args['options'][ $key ]['addon'] );
			$fill = array( 'upgrade', 'message', 'content' );

			foreach ( $fill as $f ) {
				unset( $args['options'][ $key ][ $f ], $f );
			}
		}
	}

	/**
	 * @since 5.0.04
	 *
	 * @param array $option Option.
	 *
	 * @return array
	 */
	private static function fill_image_setting_addon_link( $option ) {
		$custom_attrs = array(
			'class'       => 'frm_noallow frm_show_upgrade',
			'data-medium' => 'builder',
		);

		// translators: Add-on name.
		$custom_attrs['data-upgrade'] = sprintf( __( 'Formidable %s', 'formidable' ), ucwords( $option['addon'] ) );

		$fill = array( 'upgrade', 'message', 'content' );

		foreach ( $fill as $f ) {
			if ( isset( $option[ $f ] ) ) {
				$custom_attrs[ 'data-' . $f ] = $option[ $f ];
			}
		}

		if ( 'pro' === $option['addon'] ) {
			return $custom_attrs;
		}

		$upgrading = FrmAddonsController::install_link( $option['addon'] );

		$custom_attrs['data-oneclick'] = isset( $upgrading['url'] ) ? wp_json_encode( $upgrading ) : '';
		$custom_attrs['data-requires'] = FrmFormsHelper::get_plan_required( $upgrading );

		return $custom_attrs;
	}

	/**
	 * Maybe adjust a field value based on type.
	 * Some types require unserializing an array.
	 * These types are defined by a array_allowed property on their field model class.
	 *
	 * @since 6.2
	 *
	 * @param mixed  $value
	 * @param string $field_type
	 *
	 * @return void
	 */
	public static function prepare_field_value( &$value, $field_type ) {
		$field_object = FrmFieldFactory::get_field_type( $field_type );
		$value        = $field_object->maybe_decode_value( $value );
	}

	/**
	 * @since 6.8
	 *
	 * @param int|string $form_id
	 * @param array      $field_ids If this is not empty, the results will be filtered by field id.
	 *
	 * @return array
	 */
	public static function get_draft_field_results( $form_id, $field_ids = array() ) {
		if ( FrmAppHelper::pro_is_installed() ) {
			$child_form_ids = FrmDb::get_col( 'frm_forms', array( 'parent_form_id' => $form_id ) );
			$form_ids       = array_merge( array( $form_id ), $child_form_ids );
		} else {
			$form_ids = array( $form_id );
		}

		$where = array(
			'form_id'            => $form_ids,
			// Do a soft check for fields that look like drafts only.
			'field_options LIKE' => 's:5:"draft";i:1;',
		);

		if ( $field_ids ) {
			$where['id'] = $field_ids;
		}

		$rows = FrmDb::get_results( 'frm_fields', $where, 'id, field_options' );

		return array_filter(
			$rows,
			function ( $row ) {
				FrmAppHelper::unserialize_or_decode( $row->field_options );
				return is_array( $row->field_options ) && ! empty( $row->field_options['draft'] );
			}
		);
	}

	/**
	 * This is called when loading the form builder.
	 * Any unsaved draft fields get added to a hidden draft_fields input on load.
	 *
	 * The builder has already loaded every field in the form and its repeaters, so this reads them
	 * from the field cache instead of querying for drafts again.
	 *
	 * @since 6.8
	 * @since x.x Reads the cached fields instead of running a separate query.
	 *
	 * @param int|string $form_id
	 *
	 * @return array
	 */
	public static function get_all_draft_field_ids( $form_id ) {
		$draft_field_ids = array();

		foreach ( FrmField::get_all_for_form( $form_id ) as $field ) {
			if ( is_array( $field->field_options ) && ! empty( $field->field_options['draft'] ) ) {
				$draft_field_ids[] = $field->id;
			}
		}

		return $draft_field_ids;
	}

	/**
	 * Render AI generate options button.
	 *
	 * @since 6.24
	 *
	 * @param array $args Field arguments.
	 * @param bool  $should_hide_bulk_edit Whether to hide bulk edit.
	 *
	 * @return void
	 */
	public static function render_ai_generate_options_button( $args, $should_hide_bulk_edit = false ) {
		$attributes = array(
			'type' => 'button',
		);

		$attributes['class'] = ! empty( $args['class'] ) ? $args['class'] : self::get_ai_generate_options_button_class();

		if ( $should_hide_bulk_edit ) {
			$attributes['class'] .= ' frm-force-hidden';
		}

		$data = FrmAppHelper::get_upgrade_data_params(
			'ai',
			array(
				'requires' => 'Business',
				'upgrade'  => $args['upgrade_text'] ?? __( 'Generate options with AI', 'formidable' ),
				'medium'   => 'builder',
				'content'  => 'generate-options-with-ai',
			),
			true
		);

		if ( in_array( FrmAddonsController::license_type(), array( 'elite', 'business' ), true ) && 'active' === $data['plugin-status'] ) {
			// Backwards compatibility "@since 6.24".
			if ( method_exists( 'FrmAIAppController', 'get_ai_generated_options_summary' ) ) {
				$attributes['class']   .= ' frm-ai-generate-options-modal-trigger';
				$attributes['data-fid'] = $args['likert_id'] ?? $args['field']['id'];
			} else {
				$data = array(
					'modal-title'   => __( 'Generate options with AI', 'formidable' ),
					'modal-content' => __( 'Update the Formidable AI add-on to the last version to use this feature.', 'formidable' ),
				);
			}
		}

		if ( empty( $attributes['data-fid'] ) ) {
			unset( $data['plugin-status'] );

			foreach ( $data as $key => $value ) {
				$attributes[ 'data-' . $key ] = $value;
			}
		}

		include FrmAppHelper::plugin_path() . '/classes/views/frm-fields/back-end/generate-options-with-ai.php';
	}

	/**
	 * Get AI generate options button class.
	 *
	 * @since 6.24
	 *
	 * @return string Button class.
	 */
	private static function get_ai_generate_options_button_class() {
		return implode(
			' ',
			array(
				'frm_form_field',
				'frm6',
				'frm6_followed',
				'frm-h-stack',
				'button',
				'frm-button-secondary',
				'frm-button-gradient',
				'frm-rounded-6',
				'frm-max-w-fit',
				'frm-font-normal',
				'frm-py-2xs',
				'frm-px-xs',
				'frm-mt-xs',
				'frm-mb-12',
			)
		);
	}

	/**
	 * Checks if the field choice should be hidden due to choice limit being reached.
	 *
	 * @since 6.28
	 *
	 * @param string $choice_key
	 * @param array  $field
	 *
	 * @return bool
	 */
	public static function should_hide_field_choice( $choice_key, $field ) {
		/**
		 * @since 6.28
		 *
		 * @param bool   $hide_field_choice
		 * @param string $choice_key
		 * @param array  $field
		 */
		return (bool) apply_filters( 'frm_hide_field_choice', false, $choice_key, $field );
	}

	/**
	 * @since 6.28
	 *
	 * @param array $field
	 *
	 * @return bool
	 */
	public static function should_skip_rendering_choices_for_field( $field ) {
		/**
		 * @since 6.28
		 *
		 * @param bool  $skip_rendering_options_for_field
		 * @param array $field
		 */
		return (bool) apply_filters( 'frm_should_skip_rendering_choices_for_field', false, $field );
	}

	/**
	 * Determine if 'disabled' attribute should be echoed in a field choice's HTML.
	 *
	 * @since 6.28
	 *
	 * @param string $choice_key
	 * @param bool   $is_selected_choice
	 * @param array  $field
	 *
	 * @return bool
	 */
	public static function should_disable_choice( $choice_key, $is_selected_choice, $field ) {
		/**
		 * @since 6.28
		 *
		 * @param bool   $echo_disabled_attribute
		 * @param string $choice_key
		 * @param bool   $is_selected_choice
		 * @param array  $field
		 */
		return (bool) apply_filters( 'frm_disable_choice', false, $choice_key, $is_selected_choice, $field );
	}

	/**
	 * @since 6.28
	 *
	 * @param array  $field
	 * @param string $choice_key
	 *
	 * @return void
	 */
	public static function after_choice_input( $field, $choice_key ) {
		/**
		 * Allows adding content after checkbox, radio button, or dropdown fields.
		 *
		 * @since 6.28
		 *
		 * @param array  $field The field data.
		 * @param string $choice_key The option key.
		 */
		do_action( 'frm_after_choice_input', $field, $choice_key );
	}

	/**
	 * Get the values available for the autocomplete HTML attribute.
	 *
	 * @since 7.0 This was moved from FrmProFieldsHelper::get_autocomplete_options.
	 *
	 * @param array<string> $filter_keys Only include these keys. An empty array will include every key.
	 *
	 * @return array<string,string>
	 */
	public static function get_autocomplete_options( $filter_keys = array() ) {
		$options = array(
			'on'                   => __( 'On', 'formidable' ),
			'off'                  => __( 'Off', 'formidable' ),
			'additional-name'      => __( 'Additional name', 'formidable' ),
			'bday'                 => __( 'Birthday', 'formidable' ),
			'bday-day'             => __( 'Birthday day', 'formidable' ),
			'bday-month'           => __( 'Birthday month', 'formidable' ),
			'bday-year'            => __( 'Birthday year', 'formidable' ),
			'country'              => __( 'Country', 'formidable' ),
			'country-name'         => __( 'Country name', 'formidable' ),
			'current-password'     => __( 'Current password', 'formidable' ),
			'email'                => __( 'Email', 'formidable' ),
			'family-name'          => __( 'Family name', 'formidable' ),
			'given-name'           => __( 'Given name', 'formidable' ),
			'honorific-prefix'     => __( 'Honorific prefix', 'formidable' ),
			'honorific-suffix'     => __( 'Honorific suffix', 'formidable' ),
			'impp'                 => __( 'IMPP', 'formidable' ),
			'language'             => __( 'Language', 'formidable' ),
			'name'                 => __( 'Name', 'formidable' ),
			'new-password'         => __( 'New password', 'formidable' ),
			'one-time-code'        => __( 'One time code', 'formidable' ),
			'organization'         => __( 'Organization', 'formidable' ),
			'organization-title'   => __( 'Organization title', 'formidable' ),
			'photo'                => __( 'Photo', 'formidable' ),
			'postal-code'          => __( 'Postal Code', 'formidable' ),
			'sex'                  => __( 'Sex', 'formidable' ),
			'street-address'       => __( 'Street address', 'formidable' ),
			'tel'                  => __( 'Tel', 'formidable' ),
			'tel-area-code'        => __( 'Tel area code', 'formidable' ),
			'tel-country-code'     => __( 'Tel country code', 'formidable' ),
			'tel-extension'        => __( 'Tel extension', 'formidable' ),
			'tel-local'            => __( 'Tel local', 'formidable' ),
			'tel-national'         => __( 'Tel national', 'formidable' ),
			'transaction-amount'   => __( 'Transaction amount', 'formidable' ),
			'transaction-currency' => __( 'Transaction currency', 'formidable' ),
			'url'                  => __( 'URL', 'formidable' ),
			'username'             => __( 'Username', 'formidable' ),
		);

		if ( ! $filter_keys ) {
			return $options;
		}

		return array_intersect_key( $options, array_flip( $filter_keys ) );
	}
}
