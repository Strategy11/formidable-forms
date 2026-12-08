<?php
/**
 * What's new modal: the "New" lines of the running feature release, from the changelog on formidableforms.com.
 *
 * @package Formidable
 *
 * @since x.x
 *
 * @var array $whats_new Release, url of the release post and items (plain text lines).
 */

if ( ! defined( 'ABSPATH' ) ) {
	die( 'You are not allowed to call this page directly.' );
}

// The header art is the same for every release.
$hero_icons = array(
	'eye'     => '<path fill-rule="evenodd" clip-rule="evenodd" d="M12.0001 4C15.7434 4.00003 19.3963 6.16075 21.9147 10.2948C22.5514 11.34 22.5514 12.66 21.9147 13.7052C19.3963 17.8393 15.7434 20 12.0001 19.9999C8.25676 19.9999 4.60378 17.8392 2.08543 13.7051C1.44874 12.6599 1.44873 11.3399 2.08544 10.2947C4.60378 6.16064 8.25676 3.99997 12.0001 4ZM8.37506 12C8.37506 9.99797 9.99803 8.375 12.0001 8.375C14.0021 8.375 15.6251 9.99797 15.6251 12C15.6251 14.002 14.0021 15.625 12.0001 15.625C9.99803 15.625 8.37506 14.002 8.37506 12Z" fill="currentColor"/>',
	'sparkle' => '<path d="M12.9578 2.71265C12.8309 2.28967 12.4416 2 12 2C11.5584 2 11.1691 2.28967 11.0422 2.71265C10.3228 5.11046 9.39036 6.82042 8.10539 8.10539C6.82042 9.39036 5.11046 10.3228 2.71265 11.0422C2.28967 11.1691 2 11.5584 2 12C2 12.4416 2.28967 12.8309 2.71265 12.9578C5.11046 13.6772 6.82042 14.6096 8.10539 15.8946C9.39036 17.1796 10.3228 18.8895 11.0422 21.2873C11.1691 21.7103 11.5584 22 12 22C12.4416 22 12.8309 21.7103 12.9578 21.2873C13.6772 18.8895 14.6096 17.1796 15.8946 15.8946C17.1796 14.6096 18.8895 13.6772 21.2873 12.9578C21.7103 12.8309 22 12.4416 22 12C22 11.5584 21.7103 11.1691 21.2873 11.0422C18.8895 10.3228 17.1796 9.39036 15.8946 8.10539C14.6096 6.82042 13.6772 5.11046 12.9578 2.71265Z" fill="currentColor"/>',
	'email'   => '<path d="M2.38257 6.10024C2.17502 6.52971 2.08627 6.99344 2.04336 7.51853C1.99999 8.04944 1.99999 8.70505 2 9.51788V14.4821C1.99999 15.2949 1.99999 15.9506 2.04336 16.4815C2.08803 17.0281 2.18239 17.5082 2.40873 17.9525C2.76825 18.6581 3.34193 19.2317 4.04754 19.5913C4.49176 19.8176 4.9719 19.912 5.51853 19.9566C6.04944 20 6.70505 20 7.51788 20H16.4821C17.295 20 17.9506 20 18.4815 19.9566C19.0281 19.912 19.5082 19.8176 19.9525 19.5913C20.6581 19.2317 21.2317 18.6581 21.5913 17.9525C21.8176 17.5082 21.912 17.0281 21.9566 16.4815C22 15.9506 22 15.295 22 14.4821V9.51788C22 8.70505 22 8.04944 21.9566 7.51853C21.9137 6.99344 21.825 6.52971 21.6174 6.10024L14.3746 12.0262C12.9933 13.1564 11.0067 13.1564 9.62536 12.0262L2.38257 6.10024Z" fill="currentColor"/><path d="M20.7011 4.9119C20.474 4.7158 20.2229 4.54653 19.9525 4.40873C19.5082 4.18239 19.0281 4.08803 18.4815 4.04336C17.9506 3.99999 17.2949 3.99999 16.4821 4H7.5179C6.70507 3.99999 6.04943 3.99999 5.51853 4.04336C4.9719 4.08803 4.49176 4.18239 4.04754 4.40873C3.77708 4.54653 3.526 4.7158 3.29894 4.9119L10.5752 10.8652C11.404 11.5433 12.596 11.5433 13.4248 10.8652L20.7011 4.9119Z" fill="currentColor"/>',
);
$hero_svg   = static function ( $name ) use ( $hero_icons ) {
	echo '<svg viewBox="0 0 24 24" fill="none" aria-hidden="true" focusable="false">' . $hero_icons[ $name ] . '</svg>'; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped
};
?>
<div id="frm-whats-new" class="frm-whats-new" hidden>
	<div class="frm-whats-new__backdrop" data-close></div>
	<div class="frm-whats-new__dialog" role="dialog" aria-modal="true" aria-labelledby="frm-whats-new-title" tabindex="-1">
		<div class="frm-whats-new__hero" aria-hidden="true">
			<div class="frm-whats-new__panel">
				<div class="frm-whats-new__tiles">
					<span class="frm-whats-new__tile is-left"><?php $hero_svg( 'eye' ); ?></span>
					<span class="frm-whats-new__tile is-main"><?php $hero_svg( 'sparkle' ); ?></span>
					<span class="frm-whats-new__tile is-right"><?php $hero_svg( 'email' ); ?></span>
				</div>
			</div>
		</div>
		<button type="button" class="frm-whats-new__close" data-close aria-label="<?php esc_attr_e( 'Close', 'formidable' ); ?>">
			<?php FrmHelpLauncherController::icon( 'close' ); ?>
		</button>
		<div class="frm-whats-new__head">
			<h2 id="frm-whats-new-title">
				<?php
				/* translators: %s: Version number, e.g. 7.1 */
				echo esc_html( sprintf( __( 'What’s new in Formidable %s', 'formidable' ), $whats_new['release'] ) );
				?>
			</h2>
		</div>
		<ul class="frm-whats-new__list">
			<?php foreach ( $whats_new['items'] as $item ) : ?>
				<li>
					<span class="frm-whats-new__icon"><?php FrmHelpLauncherController::icon( 'sparkle' ); ?></span>
					<p><?php echo esc_html( $item ); ?></p>
				</li>
			<?php endforeach; ?>
		</ul>
		<div class="frm-whats-new__foot">
			<a class="button frm-button-secondary" href="<?php echo esc_url( $whats_new['url'] ); ?>" target="_blank" rel="noopener"><?php esc_html_e( 'See all changes', 'formidable' ); ?></a>
			<button type="button" class="button frm-button-primary" data-close><?php esc_html_e( 'Got it', 'formidable' ); ?></button>
		</div>
	</div>
</div>
