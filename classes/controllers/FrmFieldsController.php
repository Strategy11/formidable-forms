<?php
if ( ! defined( 'ABSPATH' ) ) {
	die( 'You are not allowed to call this page directly.' );
}

class FrmFieldsController {

	/**
	 * This is stored statically so we can re-use this data for every field.
	 *
	 * @var FrmFieldSelectionData|null
	 */
	private static $field_selection_data;

	/**
	 * Render the fields the form builder asked for over ajax.
	 *
	 * The browser sends field ids only. The fields themselves are read from the form, which is one
	 * indexed query shared with the rest of the request through the field cache, and cheaper than
	 * shipping every field's data down to the page and straight back up again.
	 *
	 * @return void
	 */
	public static function load_field() {
		FrmAppHelper::permission_check( 'frm_edit_forms' );
		check_ajax_referer( 'frm_ajax', 'nonce' );

		$field_ids = FrmAppHelper::get_post_param( 'field_ids', array(), 'absint' );
		$form_id   = FrmAppHelper::get_post_param( 'form_id', 0, 'absint' );

		if ( ! $form_id || ! is_array( $field_ids ) || ! $field_ids ) {
			wp_die();
		}

		$_GET['page']   = 'formidable';
		$fields         = self::get_builder_fields_by_id( $form_id );
		$values         = array(
			'id'         => $form_id,
			'doing_ajax' => true,
		);
		$field_html     = array();
		$defer_settings = FrmAppHelper::get_post_param( 'defer_settings', 0, 'absint' );

		foreach ( $field_ids as $field_id ) {
			if ( ! isset( $fields[ $field_id ] ) ) {
				// This field may have already been loaded, or is no longer in the form.
				continue;
			}

			$field = $fields[ $field_id ];
			unset( $values['deferred_settings'] );

			// Specialized and add-on fields keep their existing AJAX initialization contract.
			if ( $defer_settings && in_array(
				$field->type,
				array( 'text', 'textarea', 'email', 'url', 'password', 'number', 'phone', 'date', 'time', 'checkbox', 'radio', 'select', 'hidden', 'html' ),
				true
			) ) {
				$values['deferred_settings'] = (object) array( 'html' => '' );
			}

			ob_start();
			self::load_single_field( $field, $values );

			$field_html[ $field_id ] = array(
				// The type travels with the html so the js can report it to frm_ajax_loaded_field
				// listeners without a copy of the field.
				'type' => $field->type,
				'html' => ob_get_clean(),
			);

			if ( ! isset( $values['deferred_settings'] ) ) {
				continue;
			}

			$field_html[ $field_id ]['settingsHtml'] = $values['deferred_settings']->html;
			$field_html[ $field_id ]['settingsMeta'] = $values['deferred_settings']->meta;
		}//end foreach

		// admin_footer never fires here, so the deferred tooltip text rides along with the html.
		// Field ids are numeric, so this key can never collide with one.
		$field_html['tooltips']      = self::get_missing_builder_definitions( FrmAppHelper::get_deferred_tooltips(), 'known_tooltips' );
		$field_html['selectOptions'] = self::get_missing_builder_definitions( FrmBuilderSelectHelper::get_templates(), 'known_select_options' );

		echo json_encode( $field_html );

		wp_die();
	}

	/**
	 * Render the settings panels for field previews the browser drew from page data.
	 *
	 * The previews are already on the page, so only the settings are sent back, keyed by field id.
	 *
	 * @since 7.1
	 *
	 * @return void
	 */
	public static function load_field_settings() {
		FrmAppHelper::permission_check( 'frm_edit_forms' );
		check_ajax_referer( 'frm_ajax', 'nonce' );

		$field_ids = FrmAppHelper::get_post_param( 'field_ids', array(), 'absint' );
		$form_id   = FrmAppHelper::get_post_param( 'form_id', 0, 'absint' );

		if ( ! $form_id || ! is_array( $field_ids ) || ! $field_ids ) {
			wp_send_json_error();
		}

		$_GET['page'] = 'formidable';
		$fields       = self::get_builder_fields_by_id( $form_id );
		$values       = array(
			'id'            => $form_id,
			'doing_ajax'    => true,
			'settings_only' => true,
		);
		$settings     = array();

		foreach ( $field_ids as $field_id ) {
			if ( ! isset( $fields[ $field_id ] ) ) {
				continue;
			}

			ob_start();
			self::load_single_field( $fields[ $field_id ], $values );
			$settings[ $field_id ] = ob_get_clean();
		}

		wp_send_json_success(
			array(
				'settings'      => $settings,
				// admin_footer never fires here, so the deferred tooltip text rides along with the html.
				'tooltips'      => self::get_missing_builder_definitions( FrmAppHelper::get_deferred_tooltips(), 'known_tooltips' ),
				'selectOptions' => self::get_missing_builder_definitions( FrmBuilderSelectHelper::get_templates(), 'known_select_options' ),
			)
		);
	}

	/**
	 * Render a field's builder preview with the unsaved settings from its panel.
	 *
	 * The posted settings are applied to a copy of the saved field. Nothing is saved.
	 *
	 * @since x.x
	 *
	 * @return void
	 */
	public static function refresh_field_preview() {
		FrmAppHelper::permission_check( 'frm_edit_forms' );
		check_ajax_referer( 'frm_ajax', 'nonce' );

		$field_id = FrmAppHelper::get_post_param( 'field_id', 0, 'absint' );
		$field    = $field_id ? FrmField::getOne( $field_id ) : null;

		if ( ! is_object( $field ) ) {
			wp_send_json_error();
			return;
		}

		// Work on a copy, so the cached field keeps its saved settings.
		$field                 = clone $field;
		$field->field_options  = is_array( $field->field_options ) ? $field->field_options : array();
		$form_id               = FrmAppHelper::get_post_param( 'form_id', 0, 'absint' );
		$field->parent_form_id = $form_id ? $form_id : $field->form_id;

		self::apply_preview_settings( $field, self::get_preview_settings( $field ) );

		global $frm_vars;
		$frm_vars['is_admin'] = true;
		$_GET['page']         = 'formidable';

		ob_start();
		FrmFieldFactory::get_field_object( $field )->show_on_form_builder();
		$html = ob_get_clean() . '<div class="clear"></div>';

		wp_send_json_success( array( 'html' => $html ) );
	}

	/**
	 * Get the posted settings for a field preview, keyed by setting name.
	 *
	 * @since x.x
	 *
	 * @param object $field The saved field.
	 *
	 * @return array
	 */
	private static function get_preview_settings( $field ) {
		$suffix        = '_' . $field->id;
		$suffix_length = strlen( $suffix );
		$posted        = FrmAppHelper::get_post_param( 'field_options', array(), '' );
		$settings      = array();

		if ( is_array( $posted ) ) {
			foreach ( $posted as $name => $value ) {
				$name = (string) $name;

				if ( strlen( $name ) > $suffix_length && str_ends_with( $name, $suffix ) ) {
					$settings[ substr( $name, 0, -$suffix_length ) ] = $value;
				}
			}
		}

		// The default value input is not named like the other settings.
		$default_value = FrmAppHelper::get_post_param( 'default_value' . $suffix, null, '' );

		if ( null !== $default_value ) {
			$settings['default_value'] = $default_value;
		}

		/**
		 * Filters which posted settings a field preview refresh may use.
		 *
		 * @since x.x
		 *
		 * @param array|null $allowed_keys Setting names without the field ID suffix, like 'size'. Defaults to the field's saved
		 *                                 settings and the default settings for its type. Return null to allow every posted setting.
		 * @param object     $field        The saved field.
		 */
		$allowed_keys = apply_filters( 'frm_refresh_field_preview_settings', self::get_default_preview_setting_keys( $field ), $field );

		if ( is_array( $allowed_keys ) ) {
			$settings = array_intersect_key( $settings, array_flip( array_filter( $allowed_keys, 'is_string' ) ) );
		}

		return self::sanitize_preview_settings( $settings );
	}

	/**
	 * Get the settings a field preview may use when no filter changes them.
	 *
	 * These are the field columns, the field's saved settings and the default settings for its type, including
	 * those added with the frm_default_field_opts filters. Anything else posted with the request is left out.
	 *
	 * @since x.x
	 *
	 * @param object $field The saved field.
	 *
	 * @return array Setting names without the field ID suffix.
	 */
	private static function get_default_preview_setting_keys( $field ) {
		$columns  = array( 'name', 'description', 'required', 'options', 'default_value' );
		$defaults = FrmFieldsHelper::get_default_field_options_from_field( clone $field );
		$keys     = array_merge( $columns, array_keys( $field->field_options ), array_keys( (array) $defaults ) );

		return array_values( array_unique( array_map( 'strval', $keys ) ) );
	}

	/**
	 * Sanitize preview settings the way field settings are sanitized on save.
	 *
	 * @since x.x
	 *
	 * @param array $settings The posted settings.
	 *
	 * @return array
	 */
	private static function sanitize_preview_settings( $settings ) {
		foreach ( $settings as $key => $value ) {
			if ( is_array( $value ) ) {
				$settings[ $key ] = self::sanitize_preview_settings( $value );
			} elseif ( is_scalar( $value ) ) {
				$settings[ $key ] = trim( FrmAppHelper::kses( (string) $value, 'all' ) );
			} else {
				unset( $settings[ $key ] );
			}
		}

		return $settings;
	}

	/**
	 * Apply preview settings to a copy of a field.
	 *
	 * @since x.x
	 *
	 * @param object $field    A copy of the saved field.
	 * @param array  $settings The sanitized settings, keyed by setting name.
	 *
	 * @return void
	 */
	private static function apply_preview_settings( $field, $settings ) {
		// These are field columns rather than field options.
		$columns = array( 'name', 'description', 'required', 'options', 'default_value' );
		// These would change which field is rendered, or how, so they are never previewed.
		$ignored = array( 'id', 'type', 'field_key', 'field_order', 'form_id' );

		foreach ( $settings as $key => $value ) {
			$key = (string) $key;

			if ( in_array( $key, $ignored, true ) ) {
				continue;
			}

			if ( ! in_array( $key, $columns, true ) ) {
				$field->field_options[ $key ] = $value;
				continue;
			}

			if ( 'options' === $key && is_array( $value ) ) {
				// The template for new choices is not a choice.
				unset( $value['000'] );
			}

			$field->{$key} = $value;
		}
	}

	/**
	 * Omit definitions the browser has already received, including from the initial page.
	 *
	 * @since 7.0
	 *
	 * @param array  $definitions Definitions keyed by their content hashes.
	 * @param string $param       POST parameter containing comma-separated known hashes.
	 *
	 * @return array
	 */
	private static function get_missing_builder_definitions( $definitions, $param ) {
		$known_keys = FrmAppHelper::get_post_param( $param, '', 'sanitize_text_field' );

		if ( ! is_string( $known_keys ) || '' === $known_keys ) {
			return $definitions;
		}

		return array_diff_key( $definitions, array_fill_keys( explode( ',', $known_keys ), true ) );
	}

	/**
	 * Get a form's fields, as the form builder sees them, indexed by field id.
	 *
	 * @since 6.35
	 *
	 * @param int $form_id
	 *
	 * @return array Field objects keyed by field id. Empty if the form is gone.
	 */
	private static function get_builder_fields_by_id( $form_id ) {
		$form = FrmForm::getOne( $form_id );

		if ( ! $form ) {
			return array();
		}

		$fields = FrmField::get_all_for_form( $form_id );

		/** This filter is documented in classes/controllers/FrmFormsController.php */
		$fields = apply_filters( 'frm_fields_in_form_builder', $fields, compact( 'form' ) );

		$fields_by_id = array();

		foreach ( (array) $fields as $field ) {
			if ( is_object( $field ) && ! empty( $field->id ) ) {
				$fields_by_id[ (int) $field->id ] = $field;
			}
		}

		return $fields_by_id;
	}

	/**
	 * Create a new field with ajax
	 *
	 * @return void
	 */
	public static function create() {
		FrmAppHelper::permission_check( 'frm_edit_forms' );
		check_ajax_referer( 'frm_ajax', 'nonce' );

		$field_type    = FrmAppHelper::get_post_param( 'field_type', '', 'sanitize_text_field' );
		$form_id       = FrmAppHelper::get_post_param( 'form_id', 0, 'absint' );
		$field_options = FrmAppHelper::get_post_param( 'field_options', array(), 'wp_kses_post' );
		$section_id    = ! empty( $field_options['in_section'] ) ? (int) $field_options['in_section'] : FrmAppHelper::get_post_param( 'section_id', 0, 'absint' );

		if ( ! FrmFieldPlacementHelper::is_allowed( $field_type, $form_id, $section_id ) ) {
			wp_die( esc_html__( 'This field type cannot be placed in this section or repeater.', 'formidable' ), '', array( 'response' => 400 ) );
		}

		do_action( 'frm_before_create_field', $field_type, $form_id );

		$field = self::include_new_field( $field_type, $form_id, $field_options );

		// This hook will allow for multiple fields to be added at once
		do_action( 'frm_after_field_created', $field, $form_id );

		wp_die();
	}

	/**
	 * Set up and create a new field
	 *
	 * @param string $field_type
	 * @param int    $form_id
	 * @param array  $field_options
	 *
	 * @return array|false
	 */
	public static function include_new_field( $field_type, $form_id, $field_options = array() ) {
		if ( ! FrmFieldPlacementHelper::is_allowed( $field_type, $form_id, (int) ( $field_options['in_section'] ?? 0 ) ) ) {
			return false;
		}

		$field_values = FrmFieldsHelper::setup_new_vars( $field_type, $form_id );

		if ( $field_options ) {
			$field_values['field_options'] = array_merge( $field_values['field_options'], $field_options );
		}

		// When a new field is added to the form, flag it as draft and hide it from the front-end.
		$field_values['field_options']['draft'] = 1;

		/**
		 * @param array $field_values
		 */
		$field_values = apply_filters( 'frm_before_field_created', $field_values );
		$field_id     = FrmField::create( $field_values );

		if ( ! $field_id ) {
			return false;
		}

		$field  = self::get_field_array_from_id( $field_id );
		$values = array();

		if ( FrmAppHelper::pro_is_installed() ) {
			$values['post_type'] = FrmProFormsHelper::post_type( $form_id );
			$parent_form_id      = FrmDb::get_var( 'frm_forms', array( 'id' => $form_id ), 'parent_form_id' );

			if ( $parent_form_id ) {
				$field['parent_form_id'] = $parent_form_id;
			}
		}

		self::load_single_field( $field, $values, $form_id );

		return $field;
	}

	/**
	 * @return void
	 */
	public static function duplicate() {
		FrmAppHelper::permission_check( 'frm_edit_forms' );
		check_ajax_referer( 'frm_ajax', 'nonce' );

		$field_id  = FrmAppHelper::get_post_param( 'field_id', 0, 'absint' );
		$form_id   = FrmAppHelper::get_post_param( 'form_id', 0, 'absint' );
		$new_field = FrmField::duplicate_single_field( $field_id, $form_id );

		if ( is_array( $new_field ) && ! empty( $new_field['field_id'] ) ) {
			self::load_single_field( $new_field['field_id'], $new_field['values'], $form_id );
		}

		wp_die();
	}

	/**
	 * @since 3.0
	 *
	 * @param int $field_id
	 *
	 * @return array
	 */
	public static function get_field_array_from_id( $field_id ) {
		$field = FrmField::getOne( $field_id );
		return FrmFieldsHelper::setup_edit_vars( $field );
	}

	/**
	 * @since 3.0
	 *
	 * @param array|int|object|string $field_object
	 * @param array                   $values
	 * @param int                     $form_id
	 *
	 * @return void
	 */
	public static function load_single_field( $field_object, $values, $form_id = 0 ) {
		global $frm_vars;
		$frm_vars['is_admin'] = true;

		if ( is_numeric( $field_object ) ) {
			$field_object = FrmField::getOne( $field_object );
		} elseif ( is_array( $field_object ) ) {
			$field        = $field_object;
			$field_object = FrmField::getOne( $field['id'] );
		}

		$field_obj = FrmFieldFactory::get_field_factory( $field_object );
		$display   = self::display_field_options( array(), $field_obj );

		if ( isset( $values['preview_manifest'] ) && ! isset( $field ) && FrmBuilderPreviewHelper::supports( $field_object, $field_obj, $display ) ) {
			self::add_browser_preview( $field_object, $field_obj, $display, $values );
			return;
		}

		$ajax_loading    = ! empty( $values['ajax_load'] );
		$ajax_this_field = isset( $values['count'] ) && $values['count'] > 10 && ! in_array( $field_object->type, array( 'divider', 'end_divider' ), true );
		/**
		 * Filters deferred loading for a builder field.
		 *
		 * @since 7.1
		 *
		 * @param bool $ajax_this_field Whether to defer rendering the field.
		 * @param object $field_object The builder field.
		 */
		$ajax_this_field = apply_filters( 'frm_builder_field_ajax', $ajax_this_field, $field_object );

		if ( $ajax_loading && $ajax_this_field ) {
			$li_classes = self::get_classes_for_builder_field( array(), $display, $field_obj );

			if ( isset( $values['placeholder_manifest'] ) ) {
				self::add_builder_placeholder_to_manifest( $field_object, $display, $li_classes, $values['placeholder_manifest'] );
				return;
			}

			include FrmAppHelper::plugin_path() . '/classes/views/frm-fields/back-end/ajax-field-placeholder.php';
			return;
		}

		if ( ! isset( $field ) && is_object( $field_object ) ) {
			// Prefer the explicit form id. $values['id'] is not always a form id (for example when
			// duplicating a field it is the copied field's id), so trusting it would set parent_form_id
			// to a field id and break settings that resolve fields against the parent form.
			$field_object->parent_form_id = $form_id ? $form_id : ( $values['id'] ?? $field_object->form_id );
			$field                        = FrmFieldsHelper::setup_edit_vars( $field_object );
		}

		if ( ! empty( $values['settings_only'] ) && isset( $field ) ) {
			self::load_single_field_settings( compact( 'field', 'field_obj', 'values', 'display' ) );
			return;
		}

		/**
		 * Filter for adding extra attributes to the field container.
		 *
		 * @since 6.23
		 *
		 * @param array $extra_field_attributes
		 * @param array $field
		 * @param array $display
		 */
		$extra_field_attributes = apply_filters( 'frm_field_container_extra_attributes', array(), $field, $display );

		$li_classes  = self::get_classes_for_builder_field( $field, $display, $field_obj );
		$li_classes .= ' ui-state-default widgets-holder-wrap';

		$previous_field_vars = FrmFieldsHelper::set_builder_field_vars( $field_object, $field );

		try {
			require FrmAppHelper::plugin_path() . '/classes/views/frm-forms/add_field.php';
		} finally {
			FrmFieldsHelper::set_builder_field_vars( $field_object, $previous_field_vars );
		}
	}

	/**
	 * Leave a field preview for the browser to draw, and its settings for a later request.
	 *
	 * The classes and attributes still come from the same filters as a preview rendered here.
	 *
	 * @since 7.1
	 *
	 * @param object       $field_object The field being added to the form builder.
	 * @param FrmFieldType $field_obj    The field type object.
	 * @param array        $display      The field display settings.
	 * @param array        $values       The form values, including the preview manifest.
	 *
	 * @return void
	 */
	private static function add_browser_preview( $field_object, $field_obj, $display, $values ) {
		$field_object->parent_form_id = $values['id'] ?? $field_object->form_id;
		$field                        = FrmFieldsHelper::setup_edit_vars( $field_object );
		$saved_field                  = $field_object;

		/** This filter is documented in classes/controllers/FrmFieldsController.php */
		$extra_field_attributes = apply_filters( 'frm_field_container_extra_attributes', array(), $field, $display );

		$li_classes  = self::get_classes_for_builder_field( $field, $display, $field_obj );
		$li_classes .= ' ui-state-default widgets-holder-wrap';

		FrmBuilderPreviewHelper::add_to_manifest(
			compact( 'field', 'saved_field', 'field_obj', 'display', 'li_classes', 'extra_field_attributes' ),
			$values['preview_manifest']
		);
	}

	/**
	 * Record shared attributes and leave a minimal placeholder in its grid row.
	 *
	 * @since 7.0
	 *
	 * @param object                                              $field      Field object with its id and owning form.
	 * @param array                                               $display    Field display options, including the builder type.
	 * @param string                                              $li_classes Classes used by the original placeholder.
	 * @param object{definitions: array, fields: array}&\stdClass $manifest Shared attribute definitions and ordered field records.
	 *
	 * @return void
	 */
	private static function add_builder_placeholder_to_manifest( $field, array $display, $li_classes, $manifest ) {
		$definition = array( $li_classes . ' frm_field_loading', (int) $field->form_id, $display['type'] );
		$index      = array_search( $definition, $manifest->definitions, true );

		if ( false === $index ) {
			$index                   = count( $manifest->definitions );
			$manifest->definitions[] = $definition;
		}

		$placeholder        = count( $manifest->fields );
		$height             = FrmBuilderPreviewHelper::get_placeholder_height( $field );
		$layout_classes     = (string) FrmField::get_option( $field, 'classes' );
		$manifest->fields[] = array( (int) $field->id, $index, $layout_classes );
		$attributes         = array(
			'data-frm-placeholder' => $placeholder,
			'class'                => 'frm-preview-placeholder ' . $layout_classes,
			'style'                => '--frm-preview-height:' . $height . 'px',
		);
		echo '<li ';
		FrmAppHelper::array_to_html_params( $attributes, true );
		echo '></li>';
	}

	/**
	 * @since 3.0
	 *
	 * @param array        $field
	 * @param array        $display
	 * @param FrmFieldType $field_info
	 *
	 * @return string
	 */
	private static function get_classes_for_builder_field( $field, $display, $field_info ) {
		$li_classes  = $field_info->form_builder_classes( $display['type'] );
		$li_classes .= ' frm_form_field frmstart ';

		$style_align_class = self::get_builder_field_style_align_class( $field, $field_info );

		if ( $style_align_class ) {
			$li_classes .= $style_align_class . ' ';
		}

		if ( isset( $field['classes'] ) ) {
			$li_classes .= trim( $field['classes'] ) . ' ';
		}

		$li_classes .= 'frmend';

		if ( $field ) {
			return apply_filters( 'frm_build_field_class', $li_classes, $field );
		}

		return $li_classes;
	}

	/**
	 * Apply the active style alignment to a radio or checkbox builder preview on load.
	 *
	 * The per-field alignment setting only exists in Pro, so on load the style setting is
	 * used. When the field has an explicit alignment (Pro), the frm_build_field_class filter
	 * applies it instead. When Pro is not installed, any saved alignment is treated as empty.
	 *
	 * @since 6.32
	 *
	 * @param array        $field
	 * @param FrmFieldType $field_info
	 *
	 * @return string
	 */
	private static function get_builder_field_style_align_class( $field, $field_info ) {
		if ( ! $field || ! is_array( $field ) || ( ! FrmField::is_radio( $field ) && ! FrmField::is_checkbox( $field ) ) ) {
			return '';
		}

		$align = FrmAppHelper::pro_is_installed() ? FrmField::get_option( $field, 'align' ) : '';

		if ( $align ) {
			return '';
		}

		$align = FrmStylesHelper::get_align_from_active_style( $field );
		$field_info->prepare_align_class( $align );

		return $align;
	}

	/**
	 * @return void
	 */
	public static function destroy() {
		FrmAppHelper::permission_check( 'frm_edit_forms' );
		check_ajax_referer( 'frm_ajax', 'nonce' );

		$field_id = FrmAppHelper::get_post_param( 'field_id', 0, 'absint' );
		FrmField::destroy( $field_id );
		wp_die();
	}

	/**
	 * Field Options.
	 *
	 * @return void
	 */
	public static function import_options() {
		FrmAppHelper::permission_check( 'frm_edit_forms' );
		check_ajax_referer( 'frm_ajax', 'nonce' );

		if ( ! is_admin() || ! current_user_can( 'frm_edit_forms' ) ) {
			return;
		}

		$field_id        = FrmAppHelper::get_param( 'field_id', '', 'post', 'absint' );
		$field           = FrmField::getOne( $field_id );
		$bulk_edit_types = array( 'radio', 'checkbox', 'select' );

		/**
		 * Filter to add new fields that will support import_options/Bulk Edit Options.
		 *
		 * @since 6.8.4
		 *
		 * @param array $bulk_edit_types
		 *
		 * @return array
		 */
		$bulk_edit_types = apply_filters( 'frm_bulk_edit_field_types', $bulk_edit_types );

		if ( ! in_array( $field->type, $bulk_edit_types, true ) ) {
			return;
		}

		$field = FrmFieldsHelper::setup_edit_vars( $field );

		// Sanitize each line on its own. A "<" on one line and a ">" on a later line would otherwise read as one tag and drop the lines between them.
		$opts = FrmAppHelper::get_param( 'opts', '', 'post' );
		$opts = explode( "\n", rtrim( $opts, "\n" ) );
		$opts = array_map(
			static function ( $opt ) {
				return trim( FrmAppHelper::kses_post( $opt ) );
			},
			$opts
		);

		$separate                = FrmAppHelper::get_param( 'separate', '', 'post', 'sanitize_text_field' );
		$field['separate_value'] = $separate === 'true';

		if ( $field['separate_value'] ) {
			foreach ( $opts as $opt_key => $opt ) {
				if ( str_contains( $opt, '|' ) && ! FrmOptionGroupsController::is_bulk_edit_group_line( $opt, $field ) ) {
					$vals             = explode( '|', $opt );
					$opts[ $opt_key ] = array(
						'label' => trim( $vals[0] ),
						'value' => trim( $vals[1] ),
					);
					unset( $vals );
				}
				unset( $opt_key, $opt );
			}
		}

		$opts = FrmOptionGroupsController::bulk_edit_options( $opts, $field );

		// Keep other options after bulk update.
		if ( ! empty( $field['field_options']['other'] ) ) {
			$other_array = array();

			foreach ( $field['options'] as $opt_key => $opt ) {
				if ( FrmFieldsHelper::is_other_opt( $opt_key ) ) {
					$other_array[ $opt_key ] = $opt;
				}
				unset( $opt_key, $opt );
			}

			if ( $other_array ) {
				$opts = array_merge( $opts, $other_array );
			}
		}

		$field['options'] = $opts;

		FrmFieldsHelper::show_single_option( $field );

		wp_die();
	}

	/**
	 * @since 4.0
	 *
	 * @param array $atts - Includes field array, field_obj, display array, values array.
	 *
	 * @return void
	 */
	public static function load_single_field_settings( $atts ) {
		$field     = $atts['field'];
		$field_obj = $atts['field_obj'];
		$values    = $atts['values'];
		$display   = $atts['display'];
		unset( $atts );

		$field['unique']    = $field['unique'] ?? false;
		$field['read_only'] = $field['read_only'] ?? false;

		$field_selection_data = self::maybe_define_field_selection_data();
		$all_field_types      = $field_selection_data->all_field_types;
		$disabled_fields      = $field_selection_data->disabled_fields;
		$frm_settings         = FrmAppHelper::get_settings();
		$field_types          = FrmFieldTypeOptionData::get_field_types( $field['type'] );

		if ( ! isset( $all_field_types[ $field['type'] ] ) ) {
			// Add fallback for an add-on field type that has been deactivated.
			$all_field_types[ $field['type'] ] = array(
				'name' => ucfirst( $field['type'] ),
				'icon' => 'frmfont frm_pencil_icon',
			);
		} elseif ( ! is_array( $all_field_types[ $field['type'] ] ) ) {
			// Fallback for fields added in a more basic way.
			FrmFormsHelper::prepare_field_type( $all_field_types[ $field['type'] ] );
		}

		$type_name = $all_field_types[ $field['type'] ]['name'];

		if ( $field['type'] === 'divider' && FrmField::is_option_true( $field, 'repeat' ) ) {
			$type_name = $all_field_types['divider|repeat']['name'];
		}

		if ( $display['default'] ) {
			$default_value_types = self::default_value_types( $field, compact( 'display' ) );
		}

		if ( $display['clear_on_focus'] && is_array( $field['placeholder'] ) ) {
			$field['placeholder'] = implode( ', ', $field['placeholder'] );
		}

		$pro_is_installed = FrmAppHelper::pro_is_installed();

		$unique_values_label_atts = array_merge(
			array(
				'for'          => 'frm_uniq_field_' . $field['id'],
				'class'        => 'frm_help frm-mb-0',
				'data-trigger' => 'hover',
			),
			FrmAppHelper::get_tooltip_attr(
				__(
					'Unique: Do not allow the same response multiple times. For example, if one user enters \'Joe\', then no one else will be allowed to enter the same name.',
					'formidable'
				)
			)
		);

		$read_only_label_atts = array_merge(
			array(
				'for'          => 'frm_read_only_field_' . $field['id'],
				'class'        => 'frm_help frm-mb-0',
				'data-trigger' => 'hover',
			),
			FrmAppHelper::get_tooltip_attr( __( 'Read Only: Show this field but do not allow the field value to be edited from the front-end.', 'formidable' ) )
		);

		if ( ! $pro_is_installed ) {
			$visibility_upsell_atts = FrmSettingsUpsellHelper::add_upgrade_modal_atts(
				array(
					'id'       => 'field_options_admin_only_' . $field['id'],
					'readonly' => '1',
				),
				'field_visibility',
				__( 'Visibility options', 'formidable' ),
				'/field-options/#kb-visibility'
			);

			$before_after_content_upsell_atts = FrmSettingsUpsellHelper::add_upgrade_modal_atts(
				array(
					'type'     => 'text',
					'readonly' => '1',
				),
				'before_after_contents',
				__( 'Before and after field contents', 'formidable' ),
				'/field-options/#kb-before-after-input'
			);

			$show_upsell_for_unique_value          = in_array(
				$field['type'],
				array( 'checkbox', 'email', 'name', 'number', 'phone', 'radio', 'text', 'textarea', 'url' ),
				true
			);
			$show_upsell_for_read_only             = in_array( $field['type'], array( 'address', 'email', 'hidden', 'number', 'phone', 'radio', 'text', 'textarea', 'url' ), true );
			$show_upsell_for_before_after_contents = in_array( $field['type'], array( 'email', 'number', 'phone', 'quantity', 'select', 'tag', 'text', 'total', 'url' ), true );
			$show_upsell_for_visibility            = $field['type'] !== 'hidden';

			$unique_values_label_atts = FrmSettingsUpsellHelper::add_upgrade_modal_atts(
				$unique_values_label_atts,
				'unique_values',
				__( 'Unique Values', 'formidable' ),
				'/field-options/#kb-unique'
			);
			$read_only_label_atts     = FrmSettingsUpsellHelper::add_upgrade_modal_atts(
				$read_only_label_atts,
				'read_only',
				__( 'Read Only Values', 'formidable' ),
				'/field-options/#kb-read-only'
			);
		}//end if

		include FrmAppHelper::plugin_path() . '/classes/views/frm-fields/back-end/settings.php';
	}

	/**
	 * Display the autocomplete attribute setting.
	 *
	 * @since 7.0 This was moved from FrmProFieldsController::show_autocomplete_option.
	 *
	 * @param array $field The field settings.
	 *
	 * @return void
	 */
	public static function show_autocomplete_option( $field ) {
		include FrmAppHelper::plugin_path() . '/classes/views/frm-fields/back-end/autocomplete.php';
	}

	/**
	 * @since 6.9.1
	 *
	 * @return FrmFieldSelectionData
	 */
	private static function maybe_define_field_selection_data() {
		if ( ! isset( self::$field_selection_data ) ) {
			self::$field_selection_data = new FrmFieldSelectionData();
		}
		return self::$field_selection_data;
	}

	/**
	 * Get the list of default value types that can be toggled in the builder.
	 *
	 * @since 4.0
	 *
	 * @param array $field
	 * @param array $atts
	 *
	 * @return array
	 */
	private static function default_value_types( $field, $atts ) {
		$types = array(
			'default_value'    => array(
				'class' => '',
				'icon'  => 'frmfont frm_text2_icon',
				'title' => __( 'Default Value', 'formidable' ),
				'data'  => array(
					'frmshow' => '#default-value-for-',
				),
			),
			'calc'             => array(
				'class'   => 'frm_show_upgrade frm_noallow',
				'title'   => __( 'Calculate Value', 'formidable' ),
				'icon'    => 'frmfont frm_calculator_icon',
				'data'    => array(
					'medium'  => 'calculations',
					'upgrade' => __( 'Calculator forms', 'formidable' ),
				),
				'tooltip' => __( 'Automatically calculate the value of this field based on values from other fields.', 'formidable' ),
			),
			'get_values_field' => array(
				'class'   => 'frm_show_upgrade frm_noallow',
				'title'   => __( 'Lookup', 'formidable' ),
				'icon'    => 'frmfont frm_search_icon',
				'data'    => array(
					'medium'  => 'lookup',
					'upgrade' => __( 'Lookup fields', 'formidable' ),
				),
				'tooltip' => __( 'Dynamically retrieve the value of this field from a lookup field.', 'formidable' ),
			),
		);

		$types = apply_filters( 'frm_default_value_types', $types, $atts );

		// Set active class.
		$settings = array_keys( $types );
		$active   = 'default_value';

		if ( FrmAppHelper::pro_is_connected() ) {
			foreach ( $settings as $type ) {
				if ( ! empty( $field[ $type ] ) ) {
					$active = $type;
				}
			}
		}

		$types[ $active ]['class']  .= ' current';
		$types[ $active ]['current'] = true;

		return $types;
	}

	/**
	 * @param string $type
	 *
	 * @return string
	 */
	public static function change_type( $type ) {
		$type_switch = array(
			'scale'   => 'radio',
			'star'    => 'radio',
			'10radio' => 'radio',
			'rte'     => 'textarea',
			'website' => 'url',
			'image'   => 'url',
		);

		if ( isset( $type_switch[ $type ] ) ) {
			$type = $type_switch[ $type ];
		}

		$pro_fields = FrmField::pro_field_selection();
		// We want to keep credit_card types as credit card types for Stripe Lite.
		// The credit_card key is set for backward compatibility.
		FrmField::remove_moved_field_types_from_pro( $pro_fields );

		return array_key_exists( $type, $pro_fields ) ? 'text' : $type;
	}

	/**
	 * @param array             $settings
	 * @param FrmFieldType|null $field_info
	 *
	 * @return array
	 */
	public static function display_field_options( $settings, $field_info = null ) {
		if ( $field_info ) {
			$settings               = $field_info->display_field_settings();
			$settings['field_data'] = $field_info->get_field();
		}

		return apply_filters( 'frm_display_field_options', $settings );
	}

	/**
	 * Display the format option
	 *
	 * @since 3.0
	 *
	 * @param array $field Field data.
	 * @param bool  $is_hidden Whether the format option should be hidden.
	 *
	 * @return void
	 */
	public static function show_format_option( $field, $is_hidden = false ) {
		$attributes = array(
			'class' => 'frm-has-modal',
			'id'    => 'frm-field-format-custom-' . $field['id'],
		);

		if ( $is_hidden ) {
			$attributes['class'] .= ' frm_hidden';
		}

		include FrmAppHelper::plugin_path() . '/classes/views/frm-fields/back-end/value-format.php';
	}

	/**
	 * @param array $field
	 * @param bool  $echo
	 *
	 * @return string
	 */
	public static function input_html( $field, $echo = true ) {
		$class = array();
		self::add_input_classes( $field, $class );

		$add_html = array();
		self::add_html_size( $field, $add_html );
		self::add_html_length( $field, $add_html );
		self::add_html_placeholder( $field, $add_html, $class );
		self::add_validation_messages( $field, $add_html );

		$class = apply_filters( 'frm_field_classes', implode( ' ', $class ), $field );

		FrmFormsHelper::add_html_attr( $class, 'class', $add_html );

		self::add_shortcodes_to_html( $field, $add_html );
		self::add_pattern_attribute( $field, $add_html );
		self::add_currency_field_attributes( $field, $add_html );
		self::add_html_autocomplete( $field, $add_html );

		$add_html = apply_filters( 'frm_field_extra_html', $add_html, $field );
		$add_html = ' ' . implode( ' ', $add_html ) . '  ';

		if ( $echo ) {
			echo $add_html; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped
		}

		return $add_html;
	}

	/**
	 * @param array $field
	 * @param array $class
	 *
	 * @return void
	 */
	private static function add_input_classes( $field, array &$class ) {
		if ( ! empty( $field['input_class'] ) ) {
			$class[] = $field['input_class'];
		}

		if ( $field['type'] === 'hidden' || $field['type'] === 'user_id' ) {
			return;
		}

		if ( isset( $field['size'] ) && $field['size'] > 0 ) {
			$class[] = 'auto_width';
		}
	}

	/**
	 * @param array $field
	 * @param array $add_html
	 *
	 * @return void
	 */
	private static function add_html_size( $field, array &$add_html ) {
		$size_fields = array(
			'select',
			'data',
			'time',
			'hidden',
			'file',
			'lookup',
		);

		if ( ! isset( $field['size'] ) || $field['size'] <= 0 || in_array( $field['type'], $size_fields, true ) ) {
			return;
		}

		if ( FrmAppHelper::is_admin_page( 'formidable' ) ) {
			return;
		}

		if ( is_numeric( $field['size'] ) ) {
			$field['size'] .= 'px';
		}

		$important = apply_filters( 'frm_use_important_width', 1, $field );
		// Note: This inline styling must stay since we cannot realistically set a class for every possible field size.
		$add_html['style'] = 'style="width:' . esc_attr( $field['size'] ) . ( $important ? ' !important' : '' ) . '"';

		self::add_html_cols( $field, $add_html );
	}

	/**
	 * @param array $field
	 * @param array $add_html
	 *
	 * @return void
	 */
	private static function add_html_cols( $field, array &$add_html ) {
		if ( ! in_array( $field['type'], array( 'textarea', 'rte' ), true ) ) {
			return;
		}

		// Convert to cols for textareas.
		$calc = array(
			''    => 9,
			'px'  => 9,
			'rem' => 0.444,
			'em'  => 0.544,
		);

		// Include "col" for valid html
		$unit = trim( preg_replace( '/[0-9]+/', '', $field['size'] ) );

		if ( ! isset( $calc[ $unit ] ) ) {
			return;
		}

		$size             = (float) str_replace( $unit, '', $field['size'] ) / $calc[ $unit ];
		$add_html['cols'] = 'cols="' . absint( $size ) . '"';
	}

	/**
	 * @param array $field
	 * @param array $add_html
	 *
	 * @return void
	 */
	private static function add_html_length( $field, array &$add_html ) {
		// Check for max setting and if this field accepts maxlength.
		$fields = array(
			'textarea',
			'rte',
			'hidden',
			'file',
		);

		if ( FrmField::is_option_empty( $field, 'max' ) || in_array( $field['type'], $fields, true ) ) {
			return;
		}

		if ( FrmAppHelper::is_admin_page( 'formidable' ) ) {
			// Don't load on form builder page.
			return;
		}

		$add_html['maxlength'] = 'maxlength="' . esc_attr( $field['max'] ) . '"';
	}

	/**
	 * @param array $field
	 * @param array $add_html
	 * @param array $class
	 *
	 * @return void
	 */
	private static function add_html_placeholder( $field, array &$add_html, array &$class ) {
		// phpcs:ignore Universal.Operators.StrictComparisons
		if ( $field['default_value'] != '' ) {
			if ( is_array( $field['default_value'] ) ) {
				$add_html['data-frmval'] = 'data-frmval="' . esc_attr( json_encode( $field['default_value'] ) ) . '"';
			} else {
				self::add_frmval_to_input( $field, $add_html );
			}
		}

		$field['placeholder'] = self::prepare_placeholder( $field );

		// phpcs:ignore Universal.Operators.StrictComparisons
		if ( $field['placeholder'] == '' || is_array( $field['placeholder'] ) ) {
			// Don't include a json placeholder
			return;
		}

		self::add_placeholder_to_input( $field, $add_html );
	}

	/**
	 * Prepares field placeholder.
	 *
	 * @since 5.4 This doesn't call `FrmFieldsController::get_default_value_from_name()` anymore.
	 *
	 * @param array $field Field array.
	 *
	 * @return string
	 */
	private static function prepare_placeholder( $field ) {
		return $field['placeholder'] ?? '';
	}

	/**
	 * If the label position is "inside",
	 * get the label to use as the placeholder
	 *
	 * @since 2.05
	 * @since 5.4 Remove the logic code for "inside" label position.
	 *
	 * @param array $field
	 *
	 * @return string
	 */
	public static function get_default_value_from_name( $field ) {
		return '';
	}

	/**
	 * Maybe add a blank placeholder option before any options
	 * in a dropdown.
	 *
	 * @since 4.04
	 *
	 * @param array|object $field
	 *
	 * @return bool True if placeholder was added.
	 */
	public static function add_placeholder_to_select( $field ) {
		$placeholder = FrmField::get_option( $field, 'placeholder' );

		if ( ! $placeholder ) {
			$placeholder = self::get_default_value_from_name( $field );
		}

		$use_placeholder = $placeholder;
		$autocomplete    = FrmField::get_option( $field, 'autocom' );

		if ( $autocomplete ) {
			$use_chosen = ! FrmLoadedProHelper::is_callable( 'FrmProAppHelper::use_chosen_js' ) || FrmProAppHelper::use_chosen_js();

			if ( $use_chosen ) {
				$use_placeholder = '';
			}
		}

		if ( $placeholder !== '' ) {
			$placeholder_attributes = array(
				'class'            => 'frm-select-placeholder',
				'value'            => '',
				'data-placeholder' => 'true',
			);

			FrmHtmlHelper::echo_dropdown_option( $use_placeholder, false, $placeholder_attributes );
			return true;
		}

		return false;
	}

	/**
	 * Use HTML5 placeholder with js fallback.
	 *
	 * @param array $field
	 * @param array $add_html
	 *
	 * @return void
	 */
	private static function add_placeholder_to_input( $field, &$add_html ) {
		if ( FrmFieldsHelper::is_placeholder_field_type( $field['type'] ) ) {
			$add_html['placeholder'] = 'placeholder="' . esc_attr( $field['placeholder'] ) . '"';
		}
	}

	/**
	 * @param array $field
	 * @param array $add_html
	 *
	 * @return void
	 */
	private static function add_frmval_to_input( $field, &$add_html ) {
		// phpcs:ignore Universal.Operators.StrictComparisons
		if ( $field['placeholder'] != '' ) {
			$add_html['data-frmval'] = 'data-frmval="' . esc_attr( $field['placeholder'] ) . '"';

			if ( 'select' === $field['type'] ) {
				$add_html['data-frmplaceholder'] = 'data-frmplaceholder="' . esc_attr( $field['placeholder'] ) . '"';
			}
		}

		// phpcs:ignore Universal.Operators.StrictComparisons
		if ( $field['default_value'] != '' ) {
			$add_html['data-frmval'] = 'data-frmval="' . esc_attr( $field['default_value'] ) . '"';
		}
	}

	/**
	 * @param array $field
	 * @param array $add_html
	 *
	 * @return void
	 */
	private static function add_validation_messages( $field, array &$add_html ) {
		$field_validation_messages_status = self::get_validation_data_attribute_visibility_info( $field );

		if ( FrmField::is_required( $field ) && ! empty( $field_validation_messages_status['data-reqmsg'] ) ) {
			if ( empty( $field['subfield_label'] ) ) {
				$required_message = FrmFieldsHelper::get_error_msg( $field, 'blank' );
			} else {
				// A combo sub field, like a first name, is named on its own in its required message.
				$required_message = FrmFieldsHelper::get_error_msg_for_name( $field, 'blank', $field['subfield_label'] );
			}

			$add_html['data-reqmsg'] = 'data-reqmsg="' . esc_attr( $required_message ) . '"';
			self::maybe_add_html_required( $field, $add_html );
		}

		if ( ! FrmField::is_option_empty( $field, 'invalid' ) && ! empty( $field_validation_messages_status['data-invmsg'] ) ) {
			$invalid_message         = FrmFieldsHelper::get_error_msg( $field, 'invalid' );
			$add_html['data-invmsg'] = 'data-invmsg="' . esc_attr( $invalid_message ) . '"';
		}

		if ( ! empty( $add_html['data-reqmsg'] ) || ! empty( $add_html['data-invmsg'] ) ) {
			self::maybe_add_error_html_for_js_validation( $field, $add_html );
		}
	}

	/**
	 * Returns an array that contains field validation messages status.
	 *
	 * @since 6.9
	 *
	 * @param array|object $field
	 *
	 * @return array
	 */
	private static function get_validation_data_attribute_visibility_info( $field ) {
		if ( FrmField::get_field_type( $field ) === 'hidden' ) {
			$field_validation_data_attributes = array(
				'data-invmsg' => false,
				'data-reqmsg' => false,
			);
		} else {
			$field_validation_data_attributes = array(
				'data-invmsg' => true,
				'data-reqmsg' => true,
			);
		}

		/**
		 * Allows controlling which field validation messages would be included in the field html.
		 *
		 * @since 6.9
		 *
		 * @param array $field_validation_messages_status
		 * @param array|object $field
		 */
		return apply_filters( 'frm_field_validation_include_data_attributes', $field_validation_data_attributes, $field );
	}

	/**
	 * @since 5.0.03
	 *
	 * @param array $field
	 * @param array $add_html
	 *
	 * @return void
	 */
	private static function maybe_add_error_html_for_js_validation( $field, array &$add_html ) {
		$form = self::get_form_for_js_validation( $field );

		if ( false === $form ) {
			return;
		}

		$error_body = self::pull_custom_error_body_from_custom_html( $form, $field );

		if ( false === $error_body ) {
			return;
		}

		$error_body                  = urlencode( $error_body );
		$add_html['data-error-html'] = 'data-error-html="' . esc_attr( $error_body ) . '"';
	}

	/**
	 * @since 5.0.03
	 *
	 * @param array $field
	 *
	 * @return false|stdClass false if there is no form object found with JS validation active.
	 */
	private static function get_form_for_js_validation( $field ) {
		global $frm_vars;

		if ( ! empty( $frm_vars['js_validate_forms'] ) ) {
			if ( isset( $frm_vars['js_validate_forms'][ $field['form_id'] ] ) ) {
				return $frm_vars['js_validate_forms'][ $field['form_id'] ];
			}

			if ( ! empty( $field['parent_form_id'] ) && isset( $frm_vars['js_validate_forms'][ $field['parent_form_id'] ] ) ) {
				return $frm_vars['js_validate_forms'][ $field['parent_form_id'] ];
			}
		}

		return false;
	}

	/**
	 * @param stdClass $form
	 * @param array    $field
	 * @param array    $errors
	 *
	 * @return false|string
	 */
	public static function pull_custom_error_body_from_custom_html( $form, $field, $errors = array() ) {
		if ( empty( $field['custom_html'] ) ) {
			return false;
		}

		$custom_html = $field['custom_html'];
		$custom_html = apply_filters( 'frm_before_replace_shortcodes', $custom_html, $field, $errors, $form );
		$start       = strpos( $custom_html, '[if error]' );

		if ( false === $start ) {
			return false;
		}

		$end = strpos( $custom_html, '[/if error]' );

		if ( false === $end || $end < $start ) {
			return false;
		}

		$error_body   = substr( $custom_html, $start + 10, $end - $start - 10 );
		$default_html = array(
			'<div class="frm_error" id="frm_error_field_[key]">[error]</div>',
			'<div class="frm_error" role="alert" id="frm_error_field_[key]">[error]</div>',
			'<div class="frm_error">[error]</div>',
			'<div class="frm_error" role="alert">[error]</div>',
		);

		return in_array( $error_body, $default_html, true ) ? false : $error_body;
	}

	/**
	 * If 'required' is added to a conditionally hidden field, the form won't
	 * submit in many browsers. Check to make sure the javascript to conditionally
	 * remove it is present if needed.
	 *
	 * @since 3.06.01
	 *
	 * @param array $field
	 * @param array $add_html
	 *
	 * @return void
	 */
	private static function maybe_add_html_required( $field, array &$add_html ) {
		// phpcs:disable Generic.WhiteSpace.ScopeIndent
		$excluded_field_types =
			FrmField::is_radio( $field ) ||
			FrmField::is_checkbox( $field ) ||
			FrmField::is_field_type( $field, 'file' ) ||
			FrmField::is_field_type( $field, 'nps' ) ||
			FrmField::is_field_type( $field, 'scale' );
		// phpcs:enable Generic.WhiteSpace.ScopeIndent

		if ( $excluded_field_types ) {
			return;
		}

		$add_html['aria-required'] = 'aria-required="true"';
	}

	/**
	 * Add the autocomplete attribute to the field HTML.
	 * Older versions of Pro add this attribute themselves, so it is skipped while Pro is active.
	 *
	 * @since 7.0
	 *
	 * @param array $field    The field settings.
	 * @param array $add_html The HTML attributes, keyed by attribute name.
	 *
	 * @return void
	 */
	private static function add_html_autocomplete( $field, array &$add_html ) {
		if ( empty( $field['autocomplete'] ) || FrmAppHelper::pro_is_installed() || FrmAppHelper::is_admin_page( 'formidable' ) ) {
			return;
		}

		$add_html['autocomplete'] = 'autocomplete="' . esc_attr( $field['autocomplete'] ) . '"';
	}

	/**
	 * @param array $field
	 * @param array $add_html
	 *
	 * @return void
	 */
	private static function add_shortcodes_to_html( $field, array &$add_html ) {
		if ( FrmField::is_option_empty( $field, 'shortcodes' ) ) {
			return;
		}

		if ( ! empty( $field['autocomplete'] ) ) {
			unset( $field['shortcodes']['autocomplete'] );
		}

		foreach ( $field['shortcodes'] as $k => $v ) {
			if ( isset( $field['subfield_name'] ) && str_starts_with( $k, 'aria-invalid' ) ) {
				$subfield_name = $field['subfield_name'];

				if ( ! isset( $field['shortcodes'][ 'aria-invalid-' . $subfield_name ] ) ) {
					continue;
				}
				// Change the key to the correct aria-invalid value so that $add_html is set correctly for the current subfield of a combo field.
				$k = 'aria-invalid';
				$v = $field['shortcodes'][ 'aria-invalid-' . $subfield_name ];
				unset( $field['shortcodes'][ 'aria-invalid-' . $subfield_name ] );
			}

			if ( 'opt' === $k || ! self::should_allow_input_attribute( $k ) ) {
				continue;
			}

			if ( is_numeric( $k ) && str_contains( $v, '=' ) ) {
				$add_html[] = $v;
			} elseif ( ! empty( $k ) && isset( $add_html[ $k ] ) ) {
				$add_html[ $k ] = str_replace( $k . '="', $k . '="' . $v, $add_html[ $k ] );
			} else {
				$add_html[ $k ] = $k . '="' . esc_attr( $v ) . '"';
			}

			unset( $k, $v );
		}//end foreach
	}

	/**
	 * Disallow possibly unsafe attributees (that trigger JavaScript) when unasfe HTML is not allowed.
	 *
	 * @since 6.11.2
	 *
	 * @param string $key The option key.
	 *
	 * @return bool
	 */
	private static function should_allow_input_attribute( $key ) {
		if ( ! FrmAppHelper::should_never_allow_unfiltered_html() ) {
			return true;
		}
		return FrmAppHelper::input_key_is_safe( $key );
	}

	/**
	 * Add pattern attribute.
	 *
	 * @since 3.0
	 *
	 * @param array $field
	 * @param array $add_html
	 *
	 * @return void
	 */
	private static function add_pattern_attribute( $field, array &$add_html ) {
		$format_value = FrmField::get_option( $field, 'format' );
		$has_format   = $format_value && ! FrmCurrencyHelper::is_currency_format( $format_value );
		$format_field = FrmField::is_field_type( $field, 'text' );

		if ( $field['type'] !== 'phone' && ( ! $has_format || ! $format_field ) ) {
			return;
		}

		$format = FrmEntryValidate::phone_format( $field );
		$format = substr( $format, 2, - 1 );

		$add_html['pattern'] = 'pattern="' . esc_attr( $format ) . '"';
	}

	/**
	 * Add product attributes to fields in multi-paged forms.
	 *
	 * @param array $field
	 * @param array $add_html
	 *
	 * @return void
	 */
	private static function add_currency_field_attributes( $field, &$add_html ) {
		$type             = $field['original_type'] ?? $field['type'];
		$is_product_field = in_array( $type, array( 'total', 'quantity', 'product' ), true );

		if ( ! $is_product_field ) {
			return;
		}

		if ( $type === 'total' ) {
			$add_html['data-frmtotal'] = 'data-frmtotal';
		} elseif ( $type === 'quantity' ) {
			$product_field               = FrmField::get_option( $field, 'product_field' );
			$add_html['data-frmproduct'] = 'data-frmproduct="' . esc_attr( json_encode( $product_field ) ) . '"';
		} elseif ( $type === 'product' && 'hidden' === $field['type'] ) {
			// We want to do this only for fields that are hidden because it's
			// not their page, hence the check : 'hidden' === $field['type'].
			$price = empty( $field['value'] ) ? 0 : self::get_product_price( $field );

			$add_html['data-frmprice'] = 'data-frmprice="' . esc_attr( $price ) . '"';
		}
	}

	/**
	 * @param array $field
	 *
	 * @return mixed
	 */
	private static function get_product_price( $field ) {
		if ( is_array( $field['value'] ) ) {
			// '' is unlikely though, let's just do it to prevent warnings
			$value = isset( $field['opt_key'] ) && isset( $field['value'][ $field['opt_key'] ] )
			? $field['value'][ $field['opt_key'] ]
			: '';
		} else {
			$value = $field['value'];
		}

		$field_obj = FrmFieldFactory::get_field_object( $field['id'] );

		if ( method_exists( $field_obj, 'get_posted_price' ) ) {
			return $field_obj->get_posted_price( $value );
		}

		return $value;
	}

	/**
	 * @param mixed        $opt
	 * @param mixed        $opt_key
	 * @param array|object $field
	 *
	 * @return mixed
	 */
	public static function check_value( $opt, $opt_key, $field ) {
		if ( is_array( $opt ) ) {
			if ( FrmField::is_option_true( $field, 'separate_value' ) ) {
				$opt = $opt['value'] ?? $opt['label'] ?? reset( $opt );
			} else {
				$opt = $opt['label'] ?? reset( $opt );
			}
		}

		return $opt;
	}

	/**
	 * @param mixed $opt
	 *
	 * @return mixed
	 */
	public static function check_label( $opt ) {
		return is_array( $opt ) ? ( $opt['label'] ?? reset( $opt ) ) : $opt;
	}
}
