<?php
if ( ! defined( 'ABSPATH' ) ) {
	die( 'You are not allowed to call this page directly.' );
}
?>
.<?php echo esc_html( $control_style_class ); ?> .frm_inline_container.frm_dynamic_select_container .frm_data_container,
.<?php echo esc_html( $control_style_class ); ?> .frm_inline_container.frm_dynamic_select_container .frm_opt_container{
	display:inline<?php echo esc_html( $control_important ); ?>;
}

.<?php echo esc_html( $control_style_class ); ?> .frm_pos_right{
	display:inline<?php echo esc_html( $control_important ); ?>;
	width:var(--width)<?php echo esc_html( $control_important ); ?>;
}

.<?php echo esc_html( $control_style_class ); ?> .frm_none_container .frm_primary_label,
.<?php echo esc_html( $control_style_class ); ?> .frm_pos_none{
	display:none<?php echo esc_html( $control_important ); ?>;
}

.<?php echo esc_html( $control_style_class ); ?> input::placeholder,
.<?php echo esc_html( $control_style_class ); ?> textarea::placeholder{
	color:var(--text-color-disabled)<?php echo esc_html( $control_important ); ?>;
}

.<?php echo esc_html( $control_style_class ); ?> .frm_default,
.<?php echo esc_html( $control_style_class ); ?> input.frm_default,
.<?php echo esc_html( $control_style_class ); ?> textarea.frm_default,
.<?php echo esc_html( $control_style_class ); ?> select.frm_default,
<?php if ( $use_chosen_js ) { ?>
.<?php echo esc_html( $control_style_class ); ?> .chosen-container-multi .chosen-choices li.search-field .default,
.<?php echo esc_html( $control_style_class ); ?> .chosen-container-single .chosen-default,
<?php } ?>
.<?php echo esc_html( $control_style_class ); ?> .placeholder {
	color:var(--text-color-disabled)<?php echo esc_html( $control_important ); ?>;
}
