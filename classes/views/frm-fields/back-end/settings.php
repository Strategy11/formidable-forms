<?php
/**
 * Field settings panel in the form builder.
 *
 * @package Formidable
 *
 * @var array        $field               Field data.
 * @var array        $display             Display options for each setting section.
 * @var array        $values              Form values associated with the field.
 * @var FrmFieldType $field_obj           Field type handler.
 * @var string       $type_name           Human-readable field type name.
 * @var array        $field_types         Available field types this field can switch to.
 * @var array        $disabled_fields     Field types that are disabled in the type dropdown.
 * @var array        $default_value_types Default value types available for this field.
 * @var array        $unique_values_label_atts     Label attributes for the Unique checkbox.
 * @var array        $read_only_label_atts         Label attributes for the Read Only checkbox.
 * @var bool|null    $show_upsell_for_unique_value Whether to show upsell for Unique.
 * @var bool|null    $show_upsell_for_read_only    Whether to show upsell for Read Only.
 * @var bool|null    $show_upsell_for_before_after_contents Whether to show upsell for before/after contents.
 * @var bool         $pro_is_installed             Whether Pro is installed.
 * @var bool|null    $show_upsell_for_visibility   Whether to show upsell for visibility.
 */

if ( ! defined( 'ABSPATH' ) ) {
	die( 'You are not allowed to call this page directly.' );
}
$validation_field = array(
	'id'       => $field['id'],
	'required' => ! empty( $field['required'] ) || ! empty( $display['readonly_required'] ),
	'unique'   => ! empty( $field['unique'] ),
);
?>
<div class="frm-single-settings frm_hidden frm-fields frm-type-<?php echo esc_attr( $field['type'] ); ?>" id="frm-single-settings-<?php echo esc_attr( $field['id'] ); ?>" data-fid="<?php echo esc_attr( $field['id'] ); ?>">
	<input type="hidden" name="frm_fields_submitted[]" value="<?php echo esc_attr( $field['id'] ); ?>" />
	<input type="hidden" name="field_options[field_order_<?php echo esc_attr( $field['id'] ); ?>]" value="<?php echo esc_attr( $field['field_order'] ); ?>" />

	<h3 aria-expanded="true">
		<?php
		printf(
			/* translators: %s: Field type */
			esc_html__( '%s Field', 'formidable' ),
			esc_html( $type_name )
		);
		?>
		<span class="frm-sub-label frm-text-sm frm-text-grey-400">(ID <?php echo esc_html( $field['id'] ); ?>)</span>
	</h3>

	<div class="frm_grid_container frm-collapse-me" role="group">
		<?php
		if ( $field['type'] === 'captcha' && ! FrmFieldCaptcha::should_show_captcha() ) {
			?>
			<div class="frm_warning_style frm-with-icon">
				<?php FrmAppHelper::icon_by_class( 'frmfont frm_alert_icon', array( 'style' => 'width:24px' ) ); ?>
				<span>
					<?php
					/* translators: %1$s: Link HTML, %2$s: End link */
					printf( esc_html__( 'Captchas will not be used until the Site and Secret Keys are %1$sset up%2$s.', 'formidable' ), '<a href="?page=formidable-settings&t=captcha_settings" target="_blank">', '</a>' );
					?>
				</span>
			</div>
			<?php
		}

		if ( $field['type'] === 'credit_card' && ! FrmAppHelper::pro_is_installed() ) {
			if ( ! FrmStrpLiteConnectHelper::at_least_one_mode_is_setup() && ! FrmSquareLiteConnectHelper::at_least_one_mode_is_setup() && ! FrmPayPalLiteConnectHelper::at_least_one_mode_is_setup() ) {
				FrmStrpLiteAppHelper::not_connected_warning();
			} elseif ( ! FrmTransLiteActionsController::get_actions_for_form( $field['form_id'] ) ) {
				?>
				<div class="frm_warning_style frm-with-icon">
					<?php FrmAppHelper::icon_by_class( 'frmfont frm_alert_icon', array( 'style' => 'width:24px' ) ); ?>
					<span>
						<?php
						/* translators: %1$s: Link HTML, %2$s: End link */
						printf( esc_html__( 'Credit Cards will not work without %1$sadding a Stripe, Square, or PayPal action%2$s.', 'formidable' ), '<a href="?page=formidable&frm_action=settings&id=' . absint( $field['form_id'] ) . '&t=email_settings" target="_blank">', '</a>' );
						?>
					</span>
				</div>
				<?php
			}
		}
		?>

		<?php
		if ( $field['type'] === FrmFieldGdprHelper::FIELD_TYPE && FrmFieldGdprHelper::hide_gdpr_field() ) {
			?>
			<div class="frm_note_style">
				<?php FrmAppHelper::icon_by_class( 'frmfont frm_alert_icon', array( 'style' => 'width:24px' ) ); ?>
				<span>
					<?php
					/* translators: %1$s: Link HTML, %2$s: End link */
					printf( esc_html__( 'GDPR field is disabled. Please enable it in the Formidable %1$sSettings%2$s.', 'formidable' ), '<a href="?page=formidable-settings" target="_blank">', '</a>' );
					?>
				</span>
			</div>
			<?php
		}
		?>

		<?php
		/**
		 * Fires before the field label in the field settings.
		 *
		 * @since 6.23
		 *
		 * @param array $field The field settings.
		 * @param array $display The display settings for the field.
		 * @param array $values The values associated with the field.
		 */
		do_action( 'frm_field_options_before_label', $field, $display, $values );
		?>
		<?php if ( $display['label'] ) { ?>
		<p class="frm-mt-xs">
			<label for="frm_name_<?php echo esc_attr( $field['id'] ); ?>">
				<?php
				// skipcq: PHP-W1020
				echo esc_html( apply_filters( 'frm_builder_field_label', __( 'Field Label', 'formidable' ), $field ) );
				?>
			</label>
			<input type="text" name="field_options[name_<?php echo esc_attr( $field['id'] ); ?>]" value="<?php echo esc_attr( $field['name'] ); ?>" id="frm_name_<?php echo esc_attr( $field['id'] ); ?>" data-changeme="field_label_<?php echo esc_attr( $field['id'] ); ?>" />
		</p>
		<?php } else { ?>
			<input type="hidden" name="field_options[name_<?php echo esc_attr( $field['id'] ); ?>]" value="<?php echo esc_attr( $field['name'] ); ?>" id="frm_name_<?php echo esc_attr( $field['id'] ); ?>" />
		<?php } ?>

		<div class="frm-hide-empty frm-inline-flex frm-gap-sm frm-flex-wrap frm-items-center frm-my-xs">
			<?php if ( $display['required'] ) { ?>
				<div class="frm_form_field">
					<label for="frm_req_field_<?php echo esc_attr( $field['id'] ); ?>" class="frm-mb-0">
						<input type="checkbox" id="frm_req_field_<?php echo esc_attr( $field['id'] ); ?>" class="frm_req_field" name="field_options[required_<?php echo esc_attr( $field['id'] ); ?>]" value="1" <?php echo $display['readonly_required'] ? 'readonly onclick="return false;"' : ''; ?> <?php checked( ! empty( $field['required'] ) || ! empty( $display['readonly_required'] ) ); ?> />
						<?php esc_html_e( 'Required', 'formidable' ); ?>
					</label>
				</div>
				<?php
			}

			if ( $display['unique'] || ! empty( $show_upsell_for_unique_value ) ) {
				?>
				<div class="frm_form_field">
					<label <?php FrmAppHelper::array_to_html_params( $unique_values_label_atts, true ); ?>>
						<input <?php FrmAppHelper::array_to_html_params( FrmSettingsUpsellHelper::get_unique_element_atts( $field ), true ); ?> />
						<?php esc_html_e( 'Unique', 'formidable' ); ?>
					</label>
				</div>
				<?php
			}

			if ( $display['read_only'] || ! empty( $show_upsell_for_read_only ) ) {
				?>
				<div class="frm_form_field">
					<label <?php FrmAppHelper::array_to_html_params( $read_only_label_atts, true ); ?>>
						<input <?php FrmAppHelper::array_to_html_params( FrmSettingsUpsellHelper::get_read_only_element_atts( $field ), true ); ?> />
						<?php esc_html_e( 'Read Only', 'formidable' ); ?>
					</label>
				</div>
				<?php
			}
			do_action( 'frm_field_options_form_top', $field, $display, $values );
			?>
		</div>

		<?php
		if ( $display['range'] ) {
			include FrmAppHelper::plugin_path() . '/classes/views/frm-fields/back-end/number-range.php';
		}

		$field_obj->show_primary_options( compact( 'field', 'display', 'values' ) );

		if ( 'address' === $field['type'] ) {
			include FrmAppHelper::plugin_path() . '/classes/views/combo-fields/addresses/preview-templates.php';
		}

		if ( $display['format'] ) {
			include FrmAppHelper::plugin_path() . '/classes/views/frm-fields/back-end/format-dropdown.php';
			FrmFieldsController::show_format_option( $field, ! FrmFieldsHelper::has_custom_input_mask( $field ) );
		}
		?>

		<?php if ( $display['css'] ) { ?>
			<p class="frm-has-modal">
				<label class="frm-h-stack-xs" for="frm_classes_<?php echo esc_attr( $field['id'] ); ?>">
					<span><?php esc_html_e( 'CSS Layout Classes', 'formidable' ); ?></span>
					<?php FrmAppHelper::tooltip_icon( __( 'Add a CSS class to the field container. Use our predefined classes to align multiple fields in single row.', 'formidable' ), array( 'class' => 'frm-flex' ) ); ?>
				</label>
				<span class="frm-with-right-icon frm-block">
					<?php
					$css_layout_classes_attrs = array(
						'type'           => 'text',
						'name'           => 'field_options[classes_' . $field['id'] . ']',
						'value'          => $field['classes'],
						'class'          => 'frm_classes frm-token-input-field',
						'id'             => 'frm_classes_' . $field['id'],
						'data-changeme'  => 'frm_field_id_' . $field['id'],
						'data-changeatt' => 'class',
						'data-sep'       => ' ',
						'data-shortcode' => '0',
					);
					?>
					<input <?php FrmAppHelper::array_to_html_params( $css_layout_classes_attrs, true ); ?> />
					<?php
					FrmAppHelper::icon_by_class(
						'frmfont frm_more_horiz_solid_icon frm-show-inline-modal frm-input-icon',
						array(
							'data-open' => 'frm-layout-classes-box',
							'title'     => esc_attr__( 'Toggle Options', 'formidable' ),
							'tabindex'  => '0',
						)
					);
					?>
				</span>
			</p>
			<?php
		}//end if
		?>
	</div>

<?php

$field_obj->show_field_choices( compact( 'field', 'display', 'values' ) );

if ( $display['clear_on_focus'] ) {
	do_action( 'frm_extra_field_display_options', $field );
}

/**
 * Fires after printing the primary options section of field.
 *
 * @since 5.0.04 Added `$display` and `$values`.
 *
 * @param array                                                      $field Field data.
 * @param array{field_obj:FrmFieldType, display:array, values:array} $data
 */
do_action( 'frm_before_field_options', $field, compact( 'field_obj', 'display', 'values' ) );

?>
	<h3 class="frm-collapsed" aria-expanded="false" tabindex="0" role="button" aria-label="<?php esc_attr_e( 'Collapsible Advanced Settings', 'formidable' ); ?>" aria-controls="collapsible-section">
		<?php esc_html_e( 'Advanced', 'formidable' ); ?>
		<?php FrmAppHelper::icon_by_class( 'frmfont frm_arrowdown8_icon', array( 'aria-hidden' => 'true' ) ); ?>
	</h3>

	<div class="frm_grid_container frm-collapse-me" role="group">
		<?php if ( $display['default'] ) { ?>
			<div class="frm-has-modal frm-flex-col">
				<?php $field_obj->show_default_value_setting( $field, $field_obj, $default_value_types, $display ); ?>

				<div class="frm-hide-empty frm-flex-col frm-gap-sm frm-mb-sm frm-toggle-group">
					<?php
					foreach ( $default_value_types as $type => $default_value_type ) {
						if ( 'default_value' === $type ) {
							continue;
						}

						// Backwards compatibility "@since 6.24".
						if ( FrmAppHelper::pro_is_connected() && ! is_callable( array( 'FrmProHtmlHelper', 'echo_radio_group' ) ) ) {
							switch ( $type ) {
								case 'calc':
									$default_value_type['data'] = array(
										'show'    => '#calc-for-{id}',
										'disable' => '#default-value-for-{id}',
									);
									break;
								case 'get_values_field':
									$default_value_type['class'] = '';
									$default_value_type['data']  = array(
										'show'    => '.frm-lookup-box-{id}',
										'disable' => '#default-value-for-{id}',
									);
									break;
							}
						}

						$toggle_args = array(
							'echo'        => true,
							'show_labels' => true,
							'on_label'    => $default_value_type['title'],
							'checked'     => isset( $default_value_type['current'] ),
							'input_html'  => array(
								'data-group-name' => 'default-value',
								'class'           => $default_value_type['class'],
							),
						);

						foreach ( $default_value_type['data'] as $data_key => $data_value ) {
							$toggle_args['input_html'][ 'data-' . $data_key ] = $data_value . ( str_ends_with( $data_value, '-' ) ? $field['id'] : '' );
						}

						?>
						<div class="frm-flex frm-gap-xs frm-items-center">
							<?php
							FrmHtmlHelper::toggle(
								'frm-default-type-' . $type . '-' . $field['id'],
								'default_type_' . $type . '[' . $field['id'] . ']',
								$toggle_args
							);

							if ( ! empty( $default_value_type['tooltip'] ) ) {
								FrmAppHelper::tooltip_icon( $default_value_type['tooltip'], array( 'class' => 'frm-flex' ) );
							}
							?>
						</div>
						<?php
					}//end foreach
					?>
				</div>

				<?php
				/**
				 * Fires after printing the default value setting.
				 *
				 * @param array $field
				 * @param array $display
				 * @param array $default_value_types
				 */
				do_action( 'frm_default_value_setting', compact( 'field', 'display', 'default_value_types' ) );
				?>
			</div>
			<?php
		}//end if

		$field_obj->show_after_default( compact( 'field', 'display' ) );

		if ( $display['clear_on_focus'] ) {
			?>
			<p class="frm-flex-col">
				<label for="frm_placeholder_<?php echo esc_attr( $field['id'] ); ?>">
				<?php esc_html_e( 'Placeholder Text', 'formidable' ); ?>
				</label>
				<?php
				if ( $display['type'] === 'textarea' || $display['type'] === 'rte' ) {
					?>
					<textarea name="field_options[placeholder_<?php echo esc_attr( $field['id'] ); ?>]" id="frm_placeholder_<?php echo esc_attr( $field['id'] ); ?>" rows="2" data-changeme="field_<?php echo esc_attr( $field['field_key'] ); ?>" data-changeatt="placeholder"><?php
						echo FrmAppHelper::esc_textarea( $field['placeholder'] ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped
					?></textarea>
					<?php
				} else {
					?>
					<input type="text" name="field_options[placeholder_<?php echo esc_attr( $field['id'] ); ?>]" value="<?php echo esc_attr( $field['placeholder'] ); ?>" id="frm_placeholder_<?php echo esc_attr( $field['id'] ); ?>" data-changeme="field_<?php echo esc_attr( $field['field_key'] ); ?>" data-changeatt="placeholder" />
					<?php
				}
				?>
			</p>
				<?php
		}//end if

		if ( $display['description'] ) {
			include FrmAppHelper::plugin_path() . '/classes/views/frm-fields/back-end/field-description.php';
		}

		/**
		 * Fires after displaying the field description in a form settings.
		 *
		 * @since 6.19
		 *
		 * @param array $args {
		 *     Array containing the field data.
		 *
		 *     @type array  $field   The field settings.
		 *     @type array  $display The display settings for the field.
		 *     @type array  $values  The values associated with the field.
		 * }
		 */
		do_action( 'frm_field_options_after_description', compact( 'field', 'display', 'values' ) );

		// Field Size
		if ( $field_obj->should_show_size_setting( $display ) ) {
			$display_max = $display['max'];
			include FrmAppHelper::plugin_path() . '/classes/views/frm-fields/back-end/pixels-wide.php';
		}

		if ( ! empty( $show_upsell_for_before_after_contents ) ) {
			include FrmAppHelper::plugin_path() . '/classes/views/frm-fields/back-end/upsell/before-after-contents.php';
		}

		// Pro shows this setting with its other advanced options. Pro versions that predate this one use their own copy.
		if ( ! empty( $display['autocomplete'] ) && ! $pro_is_installed ) {
			FrmFieldsController::show_autocomplete_option( $field );
		}

		if ( ! empty( $show_upsell_for_visibility ) ) {
			include FrmAppHelper::plugin_path() . '/classes/views/frm-fields/back-end/upsell/visibility.php';
		}

		if ( $display['show_image'] ) {
			?>
			<p class="frm_form_field">
				<label class="frm-force-flex frm-gap-xs" for="frm_show_image_<?php echo esc_attr( $field['id'] ); ?>">
					<input class="frm-m-0" type="checkbox" id="frm_show_image_<?php echo esc_attr( $field['id'] ); ?>" name="field_options[show_image_<?php echo esc_attr( $field['id'] ); ?>]" value="1" <?php checked( $field['show_image'], 1 ); ?> />
					<span class="-frm-mt-2xs"><?php esc_html_e( 'If this URL points to an image, show the image on the entries listing page.', 'formidable' ); ?></span>
				</label>
			</p>
		<?php } ?>

		<?php if ( ! empty( $display['allow_intl_domains'] ) ) { ?>
			<p class="frm_form_field">
				<label class="frm-force-flex frm-gap-xs" for="frm_allow_intl_domains_<?php echo esc_attr( $field['id'] ); ?>">
					<input class="frm-m-0" type="checkbox" id="frm_allow_intl_domains_<?php echo esc_attr( $field['id'] ); ?>" name="field_options[allow_intl_domains_<?php echo esc_attr( $field['id'] ); ?>]" value="1" <?php checked( $field['allow_intl_domains'], 1 ); ?> />
					<span class="-frm-mt-2xs"><?php esc_html_e( 'Allow international domain names with accented or non-Latin characters.', 'formidable' ); ?></span>
				</label>
			</p>
		<?php } ?>

		<?php if ( $display['captcha_size'] ) { ?>
			<p class="frm6 frm_first frm_form_field">
				<label for="field_options_captcha_size_<?php echo esc_attr( $field['id'] ); ?>" class="frm_help" <?php FrmAppHelper::array_to_html_params( FrmAppHelper::get_tooltip_attr( __( 'Set the size of the captcha field. The compact option is best if your form is in a small area.', 'formidable' ) ), true ); ?>>
					<?php esc_html_e( 'Captcha Size', 'formidable' ); ?>
				</label>
				<select name="field_options[captcha_size_<?php echo esc_attr( $field['id'] ); ?>]" id="field_options_captcha_size_<?php echo esc_attr( $field['id'] ); ?>">
					<option value="normal" <?php selected( $field['captcha_size'], 'normal' ); ?>>
						<?php esc_html_e( 'Normal', 'formidable' ); ?>
					</option>
					<option value="compact" <?php selected( $field['captcha_size'], 'compact' ); ?>>
						<?php esc_html_e( 'Compact', 'formidable' ); ?>
					</option>
				</select>
			</p>
		<?php } ?>
		<?php if ( $display['captcha_theme'] ) { ?>
			<p class="frm6 frm_form_field">
				<label for="captcha_theme_<?php echo esc_attr( $field['field_key'] ); ?>">
					<?php esc_html_e( 'Captcha Theme', 'formidable' ); ?>
				</label>
				<select name="field_options[captcha_theme_<?php echo esc_attr( $field['id'] ); ?>]" id="captcha_theme_<?php echo esc_attr( $field['field_key'] ); ?>">
					<option value="light" <?php selected( $field['captcha_theme'], 'light' ); ?>>
						<?php esc_html_e( 'Light', 'formidable' ); ?>
					</option>
					<option value="dark" <?php selected( $field['captcha_theme'], 'dark' ); ?>>
						<?php esc_html_e( 'Dark', 'formidable' ); ?>
					</option>
					<?php if ( $display['captcha_theme_auto_option'] ) { ?>
						<option value="auto" <?php selected( $field['captcha_theme'], 'auto' ); ?>>
							<?php esc_html_e( 'Auto', 'formidable' ); ?>
						</option>
					<?php } ?>
				</select>
			</p>
		<?php } ?>

		<?php do_action( 'frm_field_options', compact( 'field', 'display', 'values' ) ); ?>

		<?php if ( $display['required'] ) { ?>
			<p <?php FrmFieldsHelper::echo_dependent_setting_attributes( $validation_field, 'required', array( 'class' => 'frm6 frm_form_field frm_required_details' . $field['id'] ) ); ?>>
				<label for="field_options_required_indicator_<?php echo esc_attr( $field['id'] ); ?>">
					<?php esc_html_e( 'Required Field Indicator', 'formidable' ); ?>
				</label>
				<input type="text" id="field_options_required_indicator_<?php echo esc_attr( $field['id'] ); ?>" name="field_options[required_indicator_<?php echo esc_attr( $field['id'] ); ?>]" value="<?php echo esc_attr( $field['required_indicator'] ); ?>" data-changeme="frm_required_indicator_<?php echo esc_attr( $field['id'] ); ?>" data-changeatt="textContent" />
			</p>
		<?php } ?>

		<?php if ( $display['label_position'] ) { ?>
			<p class="frm6 frm_form_field">
				<label for="field_options_label_<?php echo esc_attr( $field['id'] ); ?>"><?php esc_html_e( 'Label Position', 'formidable' ); ?></label>
				<?php
				$label_options = array( '' => __( 'Default', 'formidable' ) );

				foreach ( FrmStylesHelper::get_single_label_positions( $field ) as $pos => $pos_label ) {
					if ( ! $display['clear_on_focus'] && 'inside' === $pos ) {
						continue;
					}
					$label_options[ $pos ] = $pos_label;
				}

				if ( 'divider' === $field['type'] ) {
					$label_options['center'] = __( 'Center', 'formidable' );
				}
				FrmBuilderSelectHelper::render(
					array(
						'id'   => 'field_options_label_' . $field['id'],
						'name' => 'field_options[label_' . $field['id'] . ']',
					),
					$label_options,
					$field['label']
				);
				?>
			</p>
			<?php
		}//end if
		?>

		<p class="frm6 frm_form_field">
			<label for="field_options_field_key_<?php echo esc_attr( $field['id'] ); ?>" class="frm_help" <?php FrmAppHelper::array_to_html_params( FrmAppHelper::get_tooltip_attr( __( 'The field key can be used as an alternative to the field ID in many cases.', 'formidable' ) ), true ); ?>>
				<?php esc_html_e( 'Field Key', 'formidable' ); ?>
			</label>
			<input type="text" name="field_options[field_key_<?php echo esc_attr( $field['id'] ); ?>]" value="<?php echo esc_attr( $field['field_key'] ); ?>" id="field_options_field_key_<?php echo esc_attr( $field['id'] ); ?>"/>
		</p>

		<?php if ( count( $field_types ) > 1 ) { ?>
			<p class="frm6 frm_form_field">
				<label for="field_options_type_<?php echo esc_attr( $field['id'] ); ?>">
					<?php esc_html_e( 'Field Type', 'formidable' ); ?>
				</label>
				<?php
				$type_options    = array();
				$type_attributes = array();

				foreach ( $field_types as $fkey => $ftype ) {
					// Avoid the word "select" in POST requests. PHP maps "dropdown" back to "select".
					$type_value                  = 'select' === $fkey ? 'dropdown' : $fkey;
					$type_options[ $type_value ] = is_array( $ftype ) ? $ftype['name'] : $ftype;

					if ( array_key_exists( $fkey, $disabled_fields ) ) {
						$type_attributes[ $type_value ] = array( 'disabled' => 'disabled' );
					}
				}
				FrmBuilderSelectHelper::render(
					array(
						'name' => 'field_options[type_' . $field['id'] . ']',
						'id'   => 'field_options_type_' . $field['id'],
					),
					$type_options,
					'select' === $field['type'] ? 'dropdown' : $field['type'],
					$type_attributes
				);
				?>
			</p>
		<?php } else { ?>
			<input type="hidden" id="field_options_type_<?php echo esc_attr( $field['id'] ); ?>" value="<?php echo esc_attr( $field['type'] ); ?>" />
			<?php
		}//end if
		?>

		<table class="form-table frm-mt-0">
			<?php
			$field_obj->show_options( $field, $display, $values );
			do_action( 'frm_field_options_form', $field, $display, $values );
			?>
		</table>
	</div>

	<?php if ( $display['required'] || $display['invalid'] || $display['unique'] || $display['conf_field'] ) { ?>
		<?php
		$hidden_invalid = FrmField::is_field_type( $field, 'text' ) && ! FrmField::is_option_true( $field, 'format' ) && FrmField::is_option_empty( $field, 'max' );
		$has_validation = ( $display['invalid'] && ! $hidden_invalid )
			|| ( $display['required'] && $validation_field['required'] )
			|| ( $display['unique'] && FrmField::is_option_true( $field, 'unique' ) )
			|| ( $display['conf_field'] && FrmField::is_option_true( $field, 'conf_field' ) )
			|| ( ! empty( $display['choice_limit'] ) && FrmField::is_option_true( $field, 'set_choices_limit' ) );
		?>
		<div class="frm_validation_msg <?php echo esc_attr( $has_validation ? '' : 'frm_hidden' ); ?>">
			<h3 class="frm-collapsed" aria-expanded="false" tabindex="0" role="button" aria-label="<?php esc_attr_e( 'Collapsible Validation Messages Settings', 'formidable' ); ?>" aria-controls="collapsible-section">
				<?php
				esc_html_e( 'Validation Messages', 'formidable' );
				FrmAppHelper::icon_by_class( 'frmfont frm_arrowdown8_icon', array( 'aria-hidden' => 'true' ) );
				?>
			</h3>

			<div class="frm_validation_box frm-collapse-me" role="group">
				<?php if ( $display['required'] ) { ?>
					<p <?php FrmFieldsHelper::echo_dependent_setting_attributes( $validation_field, 'required', array( 'class' => 'frm_required_details' . $field['id'] ) ); ?>>
						<label for="field_options_blank_<?php echo esc_attr( $field['id'] ); ?>">
							<?php esc_html_e( 'Required', 'formidable' ); ?>
						</label>
						<input type="text" name="field_options[blank_<?php echo esc_attr( $field['id'] ); ?>]" value="<?php echo esc_attr( $field['blank'] ); ?>" id="field_options_blank_<?php echo esc_attr( $field['id'] ); ?>" />
					</p>
				<?php } ?>

				<?php if ( $display['invalid'] ) { ?>
					<p class="frm_invalid_msg<?php echo esc_attr( $field['id'] . ( $hidden_invalid ? ' frm_hidden' : '' ) ); ?>">
						<label for="field_options_invalid_<?php echo esc_attr( $field['id'] ); ?>">
							<?php esc_html_e( 'Invalid Format', 'formidable' ); ?>
						</label>
						<input type="text" name="field_options[invalid_<?php echo esc_attr( $field['id'] ); ?>]" value="<?php echo esc_attr( $field['invalid'] ); ?>" id="field_options_invalid_<?php echo esc_attr( $field['id'] ); ?>" />
					</p>
					<?php
				}

				if ( $display['unique'] ) {
					?>
					<p <?php FrmFieldsHelper::echo_dependent_setting_attributes( $validation_field, 'unique', array( 'class' => 'frm_unique_details' . $field['id'] ) ); ?>>
						<label for="field_options_unique_msg_<?php echo esc_attr( $field['id'] ); ?>">
							<?php esc_html_e( 'Unique', 'formidable' ); ?>
						</label>
						<input type="text" name="field_options[unique_msg_<?php echo esc_attr( $field['id'] ); ?>]" value="<?php echo esc_attr( $field['unique_msg'] ); ?>" id="field_options_unique_msg_<?php echo esc_attr( $field['id'] ); ?>" />
					</p>
					<?php
				}

				if ( $display['conf_field'] ) {
					?>
					<p <?php FrmFieldsHelper::echo_dependent_setting_attributes( $field, 'conf_field', array( 'class' => 'frm_conf_details' . $field['id'] ), null ); ?>>
						<label for="field_options_conf_msg_<?php echo esc_attr( $field['id'] ); ?>">
							<?php esc_html_e( 'Confirmation', 'formidable' ); ?>
						</label>
						<input type="text" name="field_options[conf_msg_<?php echo esc_attr( $field['id'] ); ?>]" value="<?php echo esc_attr( $field['conf_msg'] ); ?>" id="field_options_conf_msg_<?php echo esc_attr( $field['id'] ); ?>" />
					</p>
					<?php
				}

				/**
				 * @since 6.28
				 *
				 * @param array $display
				 * @param array $field
				 */
				do_action( 'frm_field_validation_messages', $display, $field );
				?>
			</div>
		</div>
		<?php
	}//end if
	?>

	<?php do_action( 'frm_after_field_options', compact( 'field', 'display', 'values' ) ); ?>

	<?php if ( $display['conf_field'] ) { ?>
		<input type="hidden" name="field_options[conf_desc_<?php echo esc_attr( $field['id'] ); ?>]" value="<?php echo esc_attr( $field['conf_desc'] ); ?>" />
	<?php } ?>
</div>
