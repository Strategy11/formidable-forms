<?php
/**
 * "Mark as spam" modal, shown on the entries pages when Akismet is active.
 * Opened from the "Mark as spam" links, and submitted by following the clicked link.
 *
 * @since x.x
 *
 * @package Formidable
 */

if ( ! defined( 'ABSPATH' ) ) {
	die( 'You are not allowed to call this page directly.' );
}
?>
<div id="frm-mark-spam-modal" class="frm_hidden frm-modal frm_common_modal" role="dialog" aria-labelledby="frm-mark-spam-modal-title">
	<div class="postbox">
		<div class="frm_modal_top">
			<div class="frm-modal-title" id="frm-mark-spam-modal-title">
				<?php esc_html_e( 'Mark as spam', 'formidable' ); ?>
			</div>
			<div>
				<a href="#" class="dismiss" title="<?php esc_attr_e( 'Close', 'formidable' ); ?>">
					<?php FrmAppHelper::icon_by_class( 'frmfont frm_close_icon', array( 'aria-label' => __( 'Close', 'formidable' ) ) ); ?>
				</a>
			</div>
		</div>

		<div class="frm_modal_content">
			<div class="inside">
				<p>
					<?php esc_html_e( 'This entry will move to the Spam tab, and it will be hidden from views and other entry lists. Form actions that already ran will not be reversed.', 'formidable' ); ?>
				</p>
				<p>
					<label for="frm-mark-spam-akismet">
						<input type="checkbox" id="frm-mark-spam-akismet" value="1" checked="checked" />
						<?php esc_html_e( 'Also report this entry to Akismet', 'formidable' ); ?>
					</label>
				</p>
				<p class="howto">
					<?php esc_html_e( 'Akismet learns from reports to catch similar spam in the future.', 'formidable' ); ?>
				</p>
			</div>
		</div>

		<div class="frm_modal_footer">
			<a href="#" class="button button-secondary frm-button-secondary dismiss">
				<?php esc_html_e( 'Cancel', 'formidable' ); ?>
			</a>
			<a href="#" class="button button-primary frm-button-primary frm-confirm-mark-spam">
				<?php esc_html_e( 'Mark as spam', 'formidable' ); ?>
			</a>
		</div>
	</div>
</div>
