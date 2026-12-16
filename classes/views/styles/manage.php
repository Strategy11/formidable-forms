<?php
if ( ! defined( 'ABSPATH' ) ) {
	die( 'You are not allowed to call this page directly.' );
}
?>
<div>
	<p class="frm_grid_container">
		<label class="frm4 frm_form_field" for="frm_load_style">
			<?php esc_html_e( 'Load form styling', 'formidable' ); ?>
		</label>
		<select id="frm_load_style" name="frm_load_style" class="frm8 frm_form_field">
			<option value="all" <?php selected( $frm_settings->load_style, 'all' ); ?>>
				<?php esc_html_e( 'on every page of my site', 'formidable' ); ?>
			</option>
			<option value="dynamic" <?php selected( $frm_settings->load_style, 'dynamic' ); ?>>
				<?php esc_html_e( 'only on applicable pages', 'formidable' ); ?>
			</option>
			<option value="none" <?php selected( $frm_settings->load_style, 'none' ); ?>>
				<?php esc_html_e( 'Don\'t use form styling on any page', 'formidable' ); ?>
			</option>
		</select>
	</p>

	<?php do_action( 'frm_style_general_settings', $frm_settings ); ?>

	<p class="howto">
		<?php esc_html_e( 'Easily change which style your forms are using by making changes below.', 'formidable' ); ?>
	</p>

	<?php if ( '' !== $message ) { ?>
		<?php require FrmAppHelper::plugin_path() . '/classes/views/shared/errors.php'; ?>
	<?php } ?>

	<?php
	$style_labels = array();

	foreach ( $styles as $style ) {
		$style_labels[ $style->ID ] = $style->post_title . ( ! empty( $style->menu_order ) ? ' (' . __( 'default', 'formidable' ) . ')' : '' );
	}
	$style_labels[''] = __( 'Styling disabled', 'formidable' );
	?>
	<template id="frm_style_assignment_options">
		<?php foreach ( $style_labels as $style_id => $style_label ) { ?>
			<option value="<?php echo esc_attr( $style_id ); ?>"><?php echo esc_html( $style_label ); ?></option>
		<?php } ?>
	</template>

	<table class="widefat fixed striped">
		<thead>
			<tr>
				<th scope="col" class="column-locations">
					<?php esc_html_e( 'Form Title', 'formidable' ); ?>
				</th>
				<th scope="col">
					<?php esc_html_e( 'Assigned Style Templates', 'formidable' ); ?>
				</th>
			</tr>
		</thead>
		<tbody>
			<?php
			if ( $forms ) {
				$row_view_file_path = FrmAppHelper::plugin_path() . '/classes/views/styles/_manage-styles-row.php';
				array_walk(
					$forms,
					/**
					 * @param stdClass       $form
					 * @param array          $style_labels
					 * @param WP_Post|null   $default_style
					 * @param string         $row_view_file_path
					 *
					 * @return void
					 */
					function ( $form ) use ( $style_labels, $default_style, $row_view_file_path ) {
						$active_style_id = isset( $form->options['custom_style'] ) ? (int) $form->options['custom_style'] : 1;

						if ( 1 === $active_style_id ) {
							// Use the default style
							$active_style_id = $default_style->ID ?? 0;
						}

						include $row_view_file_path;
					}
				);
			} else {
				?>
				<tr>
					<td><?php esc_html_e( 'No Forms Found', 'formidable' ); ?></td>
				</tr>
				<?php
			}//end if
			?>
		</tbody>
	</table>
</div>
