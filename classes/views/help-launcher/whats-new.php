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

$hero_icons = array(
	// A form and a bolt (improvements) beside the sparkle: true of every release, not tied to one feature.
	'form'    => '<path fill-rule="evenodd" clip-rule="evenodd" d="M7 3a3 3 0 0 0-3 3v12a3 3 0 0 0 3 3h10a3 3 0 0 0 3-3V6a3 3 0 0 0-3-3H7Zm1.75 4a1.25 1.25 0 1 0 0 2.5h6.5a1.25 1.25 0 1 0 0-2.5h-6.5Zm0 4.5a1.25 1.25 0 1 0 0 2.5h6.5a1.25 1.25 0 1 0 0-2.5h-6.5ZM8.5 16a1 1 0 1 0 0 2h3a1 1 0 1 0 0-2h-3Z" fill="currentColor"/>',
	'sparkle' => '<path d="M12.9578 2.71265C12.8309 2.28967 12.4416 2 12 2C11.5584 2 11.1691 2.28967 11.0422 2.71265C10.3228 5.11046 9.39036 6.82042 8.10539 8.10539C6.82042 9.39036 5.11046 10.3228 2.71265 11.0422C2.28967 11.1691 2 11.5584 2 12C2 12.4416 2.28967 12.8309 2.71265 12.9578C5.11046 13.6772 6.82042 14.6096 8.10539 15.8946C9.39036 17.1796 10.3228 18.8895 11.0422 21.2873C11.1691 21.7103 11.5584 22 12 22C12.4416 22 12.8309 21.7103 12.9578 21.2873C13.6772 18.8895 14.6096 17.1796 15.8946 15.8946C17.1796 14.6096 18.8895 13.6772 21.2873 12.9578C21.7103 12.8309 22 12.4416 22 12C22 11.5584 21.7103 11.1691 21.2873 11.0422C18.8895 10.3228 17.1796 9.39036 15.8946 8.10539C14.6096 6.82042 13.6772 5.11046 12.9578 2.71265Z" fill="currentColor"/>',
	'bolt'    => '<path d="M13.6 2.2a.75.75 0 0 1 .73.9L13 9.5h6.25a.75.75 0 0 1 .58 1.22l-8.5 10.5a.75.75 0 0 1-1.31-.65L11.3 14.5H5a.75.75 0 0 1-.58-1.22l8.5-10.5a.75.75 0 0 1 .68-.28Z" fill="currentColor"/>',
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
					<span class="frm-whats-new__tile is-left"><?php $hero_svg( 'form' ); ?></span>
					<span class="frm-whats-new__tile is-main"><?php $hero_svg( 'sparkle' ); ?></span>
					<span class="frm-whats-new__tile is-right"><?php $hero_svg( 'bolt' ); ?></span>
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
