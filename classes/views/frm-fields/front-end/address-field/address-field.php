<?php
/**
 * Frontend template for address field
 *
 * @package Formidable
 *
 * @since 6.34
 *
 * @var array         $args           Data passed to this view. See FrmFieldCombo::load_field_output().
 * @var array         $shortcode_atts Shortcode attributes.
 * @var array         $sub_fields     Sub fields array.
 * @var string        $html_id        HTML ID.
 * @var string        $field_name     Field Name.
 * @var array         $errors         Field errors.
 * @var bool          $remove_names   Remove field name or not.
 * @var FrmFieldCombo $this           Field type object.
 */

if ( ! defined( 'ABSPATH' ) ) {
	die( 'You are not allowed to call this page directly.' );
}

$field        = $args['field'];
$field_id     = $field['id'];
$field_label  = $field['name'];
$field_value  = $field['value'];
$sub_fields   = $args['sub_fields'];
$html_id      = $args['html_id'];
$field_name   = $args['field_name'];
$errors       = $args['errors'];
$remove_names = ! empty( $args['remove_names'] );
$atts         = $args['shortcode_atts'] ?? array();
$inputs_attrs = $this->get_inputs_container_attrs();
?>
<fieldset aria-labelledby="<?php echo esc_attr( $html_id ); ?>_label">
	<legend class="frm_screen_reader frm_hidden">
		<?php echo esc_html( $field_label ); ?>
	</legend>

	<div <?php FrmAppHelper::array_to_html_params( $inputs_attrs, true ); ?>>
		<?php
		foreach ( $sub_fields as $key => $sub_field ) {
			$name              = $key;
			$sub_field['name'] = $name;
			?>
			<div
				id="frm_field_<?php echo esc_attr( $field_id . '-' . $name ); ?>_container"
				class="frm_form_field form-field frm_form_subfield-<?php echo esc_attr( $name ); ?> <?php echo esc_attr( $sub_field['wrapper_classes'] ); ?><?php
				if ( isset( $errors ) ) {
					FrmComboFieldsController::maybe_add_error_class( compact( 'field', 'key', 'errors', 'atts' ) );
				}
				?>"
				data-sub-field-name="<?php echo esc_attr( $name ); ?>"
			>
				<label for="<?php echo esc_attr( $html_id . '_' . $name ); ?>" class="frm_screen_reader frm_hidden">
					<?php echo esc_html( ! empty( $field[ $name . '_desc' ] ) ? $field[ $name . '_desc' ] : $this->get_sub_field_label( $name ) ); ?>
				</label>
				<?php
				if ( 'select' === $sub_field['type'] ) {
					$select_attrs = array(
						'id' => $html_id . '_' . $name,
					);

					if ( ! $remove_names ) {
						$select_attrs['name'] = $field_name . '[' . $name . ']';
					}

					$is_builder_preview = ! empty( $args['builder_preview'] );
					$has_selection      = in_array( (string) ( $field['value'][ $name ] ?? '' ), $sub_field['options'], true );

					if ( $is_builder_preview ) {
						$select_attrs['data-frm-preview-choices'] = wp_json_encode( array_values( $sub_field['options'] ) );
					}
					?>
					<select <?php FrmAppHelper::array_to_html_params( $select_attrs, true ); ?> <?php FrmComboFieldsController::add_atts_to_input( compact( 'field', 'sub_field', 'key' ) ); ?>>
						<?php if ( ! $is_builder_preview || ! $has_selection ) { ?>
						<option value="" class="<?php echo esc_attr( ! empty( $field['placeholder'][ $name ] ) ? 'frm-select-placeholder' : '' ); ?>">
							<?php echo esc_html( FrmComboFieldsController::get_dropdown_label( compact( 'field', 'key', 'sub_field' ) ) ); ?>
						</option>
						<?php
						}

						foreach ( $sub_field['options'] as $option ) {
							$selected = isset( $field['value'][ $name ] ) && (string) $field['value'][ $name ] === (string) $option;

							if ( $is_builder_preview && ! $selected ) {
								continue;
							}
							$params = array( 'value' => $option );

							if ( 'address' === $field['type'] && 'country' === $name ) {
								$code = FrmAddressesController::get_country_code( $option );

								if ( $code ) {
									$params['data-code'] = $code;
								}
							}

							FrmHtmlHelper::echo_dropdown_option( $option, $selected, $params );
						}
						?>
					</select>
				<?php } else { ?>
					<input type="<?php echo esc_attr( $sub_field['type'] ); ?>" id="<?php echo esc_attr( $html_id . '_' . $name ); ?>" value="<?php echo esc_attr( $field['value'][ $name ] ?? '' ); ?>" <?php
					if ( ! $remove_names ) {
						echo 'name="' . esc_attr( $field_name ) . '[' . esc_attr( $name ) . ']" ';
					}
					FrmComboFieldsController::add_atts_to_input( compact( 'field', 'sub_field', 'key' ) );
					?> />
				<?php
				}//end if
 ?>

				<?php
				if ( ! empty( $args['builder_preview'] ) ) {
					?>
					<div class="frm_description" id="field_<?php echo esc_attr( $name . '_desc_' . $field_id ); ?>">
						<span id="frm_field_<?php echo esc_attr( $field_id . '_' . $name ); ?>_desc"><?php echo wp_kses_post( $field[ $name . '_desc' ] ?? '' ); ?></span>
					</div>
					<?php
				} elseif ( $sub_field['label'] ) {
					FrmComboFieldsController::include_sub_label(
						array(
							'field'       => $field,
							'option_name' => $name . '_desc',
						)
					);
				}

				$temp_id = ! empty( $atts['field_id'] ) ? $atts['field_id'] : $field['id'];

				// Don't show individual field errors when there is a combo field error
				if ( $errors && isset( $errors[ 'field' . $temp_id . '-' . $name ] ) && ! isset( $errors[ 'field' . $temp_id ] ) ) {
					?>
					<div class="frm_error" role="alert" id="frm_error_<?php echo esc_attr( $html_id . '_' . $name ); ?>"><?php echo esc_html( $errors[ 'field' . $temp_id . '-' . $name ] ); ?></div>
				<?php } ?>
			</div>
		<?php
		}//end foreach
 ?>
	</div>
</fieldset>
