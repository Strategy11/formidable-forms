<?php
/**
 * What's new modal: highlights of the running release, from the Lite and Pro changelogs.
 *
 * @package Formidable
 *
 * @since x.x
 *
 * @var array $whats_new Release, url of the changelog and items, each with type (new, breaking, fix) and plain text.
 */

if ( ! defined( 'ABSPATH' ) ) {
	die( 'You are not allowed to call this page directly.' );
}

$hero_icons = array(
	// A form and a bolt (improvements) beside the logo: true of every release, not tied to one feature.
	'form' => '<path fill-rule="evenodd" clip-rule="evenodd" d="M7 3a3 3 0 0 0-3 3v12a3 3 0 0 0 3 3h10a3 3 0 0 0 3-3V6a3 3 0 0 0-3-3H7Zm1.75 4a1.25 1.25 0 1 0 0 2.5h6.5a1.25 1.25 0 1 0 0-2.5h-6.5Zm0 4.5a1.25 1.25 0 1 0 0 2.5h6.5a1.25 1.25 0 1 0 0-2.5h-6.5ZM8.5 16a1 1 0 1 0 0 2h3a1 1 0 1 0 0-2h-3Z" fill="currentColor"/>',
	'bolt' => '<path d="M13.6 2.2a.75.75 0 0 1 .73.9L13 9.5h6.25a.75.75 0 0 1 .58 1.22l-8.5 10.5a.75.75 0 0 1-1.31-.65L11.3 14.5H5a.75.75 0 0 1-.58-1.22l8.5-10.5a.75.75 0 0 1 .68-.28Z" fill="currentColor"/>',
);
$hero_svg   = static function ( $name ) use ( $hero_icons ) {
	echo '<svg viewBox="0 0 24 24" fill="none" aria-hidden="true" focusable="false">' . $hero_icons[ $name ] . '</svg>'; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped
};
// The Formidable mark, all in the tile's white.
$hero_logo = array(
	'fill'   => 'currentColor',
	'orange' => 'currentColor',
	'width'  => 44,
	'height' => 44,
);
?>
<div id="frm-whats-new" class="frm-whats-new" hidden>
	<div class="frm-whats-new__backdrop" data-close></div>
	<div class="frm-whats-new__dialog" role="dialog" aria-modal="true" aria-labelledby="frm-whats-new-title" tabindex="-1">
		<div class="frm-whats-new__hero" aria-hidden="true">
			<div class="frm-whats-new__panel">
				<div class="frm-whats-new__tiles">
					<span class="frm-whats-new__tile is-left"><?php $hero_svg( 'form' ); ?></span>
					<span class="frm-whats-new__tile is-main"><?php FrmAppHelper::show_logo( $hero_logo ); ?></span>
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
				<li class="<?php echo esc_attr( 'is-' . $item['type'] ); ?>">
					<?php if ( 'new' === $item['type'] ) : ?>
						<span class="frm-whats-new__bullet" aria-hidden="true"></span>
					<?php else : ?>
						<span class="frm-whats-new__icon" aria-hidden="true"><?php FrmHelpLauncherController::icon( 'breaking' === $item['type'] ? 'alert' : 'wrench' ); ?></span>
					<?php endif; ?>
					<p>
						<?php if ( 'breaking' === $item['type'] ) : ?>
							<span class="frm-meta-tag frm-orange-tag frm-whats-new__tag"><?php esc_html_e( 'Breaking change', 'formidable' ); ?></span>
						<?php elseif ( 'fix' === $item['type'] ) : ?>
							<span class="screen-reader-text"><?php esc_html_e( 'Fix:', 'formidable' ); ?></span>
						<?php endif; ?>
						<?php echo esc_html( $item['text'] ); ?>
					</p>
				</li>
			<?php endforeach; ?>
		</ul>
		<div class="frm-whats-new__foot">
			<a class="button frm-button-secondary" href="<?php echo esc_url( $whats_new['url'] ); ?>" target="_blank" rel="noopener">
				<?php esc_html_e( 'See all changes', 'formidable' ); ?>
				<span class="screen-reader-text"><?php esc_html_e( '(opens in a new tab)', 'formidable' ); ?></span>
			</a>
			<button type="button" class="button frm-button-primary" data-close><?php esc_html_e( 'Got it', 'formidable' ); ?></button>
		</div>
	</div>
</div>
