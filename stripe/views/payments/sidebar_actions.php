<?php
if ( ! defined( 'ABSPATH' ) ) {
	die( 'You are not allowed to call this page directly.' );
}
?>

<div class="misc-pub-section">
	<?php FrmAppHelper::icon_by_class( 'frmfont frm_calendar_icon' ); ?>
	<span id="timestamp">
		<?php
		printf(
			// translators: %s: Timestamp.
			esc_html__( 'Created on: %1$s', 'formidable' ),
			'<b>' . esc_html( $created_at ) . '</b>'
		);
		?>
	</span>
</div>

<?php
do_action( 'frm_pay_' . $payment->paysys . '_sidebar', $payment );
?>