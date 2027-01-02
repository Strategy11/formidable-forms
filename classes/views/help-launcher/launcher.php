<?php
/**
 * Help launcher: the Help button, its menu and the inbox slide-in card.
 *
 * @package Formidable
 *
 * @since x.x
 *
 * @var array      $links    Menu links.
 * @var array|null $promo    Inbox slide-in message.
 * @var array      $settings Data for the script.
 */

if ( ! defined( 'ABSPATH' ) ) {
	die( 'You are not allowed to call this page directly.' );
}
?>
<div id="frm-launcher" class="frm-launcher" data-settings="<?php echo esc_attr( wp_json_encode( $settings ) ); ?>">
	<div id="frm-launcher-menu" class="frm-launcher__menu" role="menu" aria-label="<?php esc_attr_e( 'Help', 'formidable' ); ?>">
		<div class="frm-launcher__group" data-group="prompts" role="group" aria-labelledby="frm-launcher-for-you" hidden>
			<p id="frm-launcher-for-you" class="frm-launcher__menu-title" role="presentation"><?php esc_html_e( 'For you', 'formidable' ); ?></p>
			<button type="button" role="menuitem" class="frm-launcher__item" data-open="tour" hidden>
				<?php FrmHelpLauncherController::icon( 'check' ); ?>
				<span class="frm-launcher__item-text">
					<strong><?php esc_html_e( 'Setup checklist', 'formidable' ); ?></strong>
					<small><?php esc_html_e( 'Pick up where you left off.', 'formidable' ); ?></small>
				</span>
				<span class="frm-launcher__pill" data-tour-pill></span>
			</button>
			<button type="button" role="menuitem" class="frm-launcher__item" data-open="promo" hidden>
				<?php FrmHelpLauncherController::icon( 'sparkle' ); ?>
				<span class="frm-launcher__item-text">
					<strong><?php echo esc_html( $promo ? $promo['title'] : '' ); ?></strong>
				</span>
				<span class="frm-launcher__pill is-dot"><span class="screen-reader-text"><?php esc_html_e( 'New', 'formidable' ); ?></span></span>
			</button>
			<button type="button" role="menuitem" class="frm-launcher__item" data-open="survey" hidden>
				<?php FrmHelpLauncherController::icon( 'smile' ); ?>
				<span class="frm-launcher__item-text">
					<strong><?php esc_html_e( 'Quick feedback', 'formidable' ); ?></strong>
					<small><?php esc_html_e( 'One question, about 10 seconds.', 'formidable' ); ?></small>
				</span>
				<span class="frm-launcher__pill is-dot"><span class="screen-reader-text"><?php esc_html_e( 'New', 'formidable' ); ?></span></span>
			</button>
			<div class="frm-launcher__sep" role="separator"></div>
		</div>
		<?php foreach ( $links as $link ) : ?>
			<?php
			$link_attrs = array(
				'role'     => 'menuitem',
				'class'    => 'frm-launcher__item' . ( ! empty( $link['featured'] ) ? ' is-featured' : '' ),
				'href'     => esc_url( $link['url'] ),
				'target'   => '_blank',
				'rel'      => 'noopener',
				'data-key' => $link['key'],
			);

			if ( ! empty( $link['modal'] ) ) {
				$link_attrs['data-modal']    = 'whats-new';
				$link_attrs['aria-haspopup'] = 'dialog';
			}
			?>
			<a<?php FrmAppHelper::array_to_html_params( $link_attrs, true ); ?>>
				<?php FrmHelpLauncherController::icon( $link['icon'] ); ?>
				<span class="frm-launcher__item-text">
					<strong><?php echo esc_html( $link['title'] ); ?></strong>
					<small><?php echo esc_html( $link['description'] ); ?></small>
				</span>
				<?php if ( ! empty( $link['modal'] ) ) : ?>
					<span class="frm-launcher__pill is-dot" data-whats-new-dot hidden><span class="screen-reader-text"><?php esc_html_e( 'New', 'formidable' ); ?></span></span>
				<?php else : ?>
					<span class="frm-launcher__out"><?php FrmHelpLauncherController::icon( 'arrow' ); ?></span>
					<span class="screen-reader-text"><?php esc_html_e( '(opens in a new tab)', 'formidable' ); ?></span>
				<?php endif; ?>
			</a>
		<?php endforeach; ?>
	</div>

	<?php if ( $promo ) : ?>
		<div id="frm-launcher-promo" class="frm-launcher__card" role="dialog" aria-labelledby="frm-launcher-promo-title" data-key="<?php echo esc_attr( $promo['key'] ); ?>">
			<?php if ( $promo['image'] ) : ?>
				<img class="frm-launcher__card-image" src="<?php echo esc_url( $promo['image'] ); ?>" alt="" />
			<?php endif; ?>
			<div class="frm-launcher__card-head">
				<?php FrmHelpLauncherController::icon( 'sparkle' ); ?>
				<p id="frm-launcher-promo-title" class="frm-launcher__card-title"><?php echo esc_html( $promo['title'] ); ?></p>
				<button type="button" class="frm-launcher__card-close" data-dismiss aria-label="<?php esc_attr_e( 'Dismiss', 'formidable' ); ?>">
					<?php FrmHelpLauncherController::icon( 'close' ); ?>
				</button>
			</div>
			<p class="frm-launcher__card-body"><?php echo esc_html( $promo['body'] ); ?></p>
			<?php if ( $promo['cta'] ) : ?>
				<div class="frm-launcher__card-actions">
					<?php
					$cta_attrs = array(
						'class' => 'frm-launcher__card-cta',
						'href'  => esc_url( $promo['cta']['url'] ),
					);

					if ( ! $promo['cta']['internal'] ) {
						$cta_attrs['target'] = '_blank';
						$cta_attrs['rel']    = 'noopener';
					}

					if ( $promo['cta']['dismiss'] ) {
						$cta_attrs['data-dismiss'] = '1';
					}
					?>
					<a<?php FrmAppHelper::array_to_html_params( $cta_attrs, true ); ?>>
						<?php echo esc_html( $promo['cta']['text'] ); ?>
						<?php if ( ! $promo['cta']['internal'] ) : ?>
							<?php FrmHelpLauncherController::icon( 'arrow' ); ?>
							<span class="screen-reader-text"><?php esc_html_e( '(opens in a new tab)', 'formidable' ); ?></span>
						<?php endif; ?>
					</a>
				</div>
			<?php endif; ?>
		</div>
	<?php endif; ?>

	<button type="button" class="frm-launcher__button" aria-haspopup="menu" aria-expanded="false" aria-controls="frm-launcher-menu">
		<span class="frm-launcher__icons" aria-hidden="true">
			<span class="frm-launcher__icon is-help"><?php FrmHelpLauncherController::icon( 'help' ); ?></span>
			<span class="frm-launcher__icon is-close"><?php FrmHelpLauncherController::icon( 'close' ); ?></span>
		</span>
		<span class="frm-launcher__label"><?php esc_html_e( 'Help', 'formidable' ); ?></span>
		<span class="frm-launcher__chip"></span>
		<span class="frm-launcher__badge" hidden><span class="screen-reader-text"><?php esc_html_e( 'New', 'formidable' ); ?></span></span>
	</button>
</div>
