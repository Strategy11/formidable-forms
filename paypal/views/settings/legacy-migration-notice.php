<?php
if ( ! defined( 'ABSPATH' ) ) {
	die( 'You are not allowed to call this page directly.' );
}

// Notice shown inside a legacy PayPal action, offering to convert it to PayPal Commerce.
// $form_action is the legacy action. $blocker explains why it cannot be converted yet, and is empty when it can.

$button_attrs = array(
	'type'           => 'button',
	'class'          => 'button frm-button-primary frm-paypal-migrate-legacy',
	'data-action-id' => (int) $form_action->ID,
);

if ( $blocker ) {
	$button_attrs['disabled']         = 'disabled';
	$button_attrs['aria-describedby'] = 'frm-paypal-blocker-' . (int) $form_action->ID;
}
?>
<div class="frm_note_style frm-paypal-legacy-migration">
	<div class="frm-paypal-migration-intro">
		<p class="frm-mt-0 frm-mb-xs">
			<strong class="frm-text-grey-900"><?php esc_html_e( 'Convert to PayPal Commerce', 'formidable' ); ?></strong>
		</p>
		<p class="frm-mt-0 frm-mb-xs">
			<?php esc_html_e( 'Collect payments directly on your form with PayPal Commerce. Converting copies your settings to a new payment action and turns off this legacy action.', 'formidable' ); ?>
		</p>
		<p class="frm-mt-0 frm-mb-sm">
			<?php esc_html_e( 'Save your form changes before converting. You can review the result before reloading.', 'formidable' ); ?>
		</p>
		<?php if ( $blocker ) : ?>
			<div class="frm_warning_style frm-with-icon frm-mt-0 frm-mb-sm">
				<?php FrmAppHelper::icon_by_class( 'frmfont frm_alert_icon', array( 'style' => 'width:24px' ) ); ?>
				<span id="<?php echo esc_attr( $button_attrs['aria-describedby'] ); ?>"><?php echo esc_html( $blocker ); ?></span>
			</div>
		<?php endif; ?>
		<button <?php FrmAppHelper::array_to_html_params( $button_attrs, true ); ?>>
			<?php esc_html_e( 'Convert to PayPal Commerce', 'formidable' ); ?>
		</button>
	</div>
	<div class="frm-paypal-migration-result" role="status" aria-live="polite"></div>
</div>
