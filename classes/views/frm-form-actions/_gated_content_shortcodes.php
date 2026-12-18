<?php
/**
 * Gated Content shortcode reference section
 *
 * @package Formidable
 *
 * @since 6.33
 *
 * @var int $frm_gc_action_id Gated content action post ID.
 */

if ( ! defined( 'ABSPATH' ) ) {
	die( 'You are not allowed to call this page directly.' );
}

$frm_gc_shortcodes = FrmGatedContentAction::get_shortcodes( $frm_gc_action_id );
?>
<div class="frm_form_field frm_gc_shortcodes_section" style="margin-top: 20px;">
	<h3 class="frm-mb-xs"><?php esc_html_e( 'Access Link Shortcodes', 'formidable' ); ?></h3>
	<p class="frm_description">
		<?php esc_html_e( 'Add these shortcodes to a Confirmation or Send Email action to include the access link.', 'formidable' ); ?>
	</p>
	<div class="frm_gc_shortcode_table">
		<div class="frm_gc_shortcode_header frm_grid_container">
			<div class="frm6"><?php esc_html_e( 'Shortcode', 'formidable' ); ?></div>
			<div class="frm6"><?php esc_html_e( 'Output', 'formidable' ); ?></div>
		</div>
		<div class="frm_gc_shortcode_body">
			<?php foreach ( $frm_gc_shortcodes as $frm_gc_shortcode ) : ?>
				<div class="frm_gc_shortcode_row frm_grid_container">
					<div class="frm6">
						<code><?php echo esc_html( $frm_gc_shortcode['code'] ); ?></code>
						<?php
						// Keep the original class for add-ons that style or select it.
						FrmAppHelper::copy_shortcode_button( $frm_gc_shortcode['code'], array( 'class' => 'frm_gc_copy_shortcode' ) );
						?>
					</div>
					<div class="frm6"><?php echo esc_html( $frm_gc_shortcode['output'] ); ?></div>
				</div>
			<?php endforeach; ?>
		</div>
	</div><!-- .frm_gc_shortcode_table -->
</div><!-- .frm_gc_shortcodes_section -->
<?php unset( $frm_gc_shortcodes, $frm_gc_shortcode ); ?>
