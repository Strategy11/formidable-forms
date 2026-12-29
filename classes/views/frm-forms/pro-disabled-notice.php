<?php
/**
 * Notice above a form whose Pro fields are turned off because Pro is not authorized.
 * Only users who can manage the license see it.
 *
 * @since 7.3
 *
 * @package Formidable
 *
 * @var string $license_url The settings page where the license is managed.
 */

if ( ! defined( 'ABSPATH' ) ) {
	die( 'You are not allowed to call this page directly.' );
}
?>
<div class="frm_error_style frm-pro-disabled-notice" role="status">
	<p>
		<?php esc_html_e( 'Formidable Forms Pro features are turned off because the Pro license on this site is not active. Pro fields in this form, like Dynamic fields, are shown as plain fields until the license is active again.', 'formidable' ); ?>
		<a href="<?php echo esc_url( $license_url ); ?>"><?php esc_html_e( 'Check the license', 'formidable' ); ?></a>
	</p>
	<p><?php esc_html_e( 'Only users who can manage the license see this message.', 'formidable' ); ?></p>
</div>
