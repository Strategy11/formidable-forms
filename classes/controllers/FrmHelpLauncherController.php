<?php
/**
 * Help Launcher Controller class.
 *
 * @package Formidable
 */

if ( ! defined( 'ABSPATH' ) ) {
	die( 'You are not allowed to call this page directly.' );
}

/**
 * The Help button in the bottom right of Formidable admin pages.
 *
 * It replaces the floating links and is the one home for everything that opens in that corner:
 * the welcome tour checklist, inbox slide-in messages and the Pro feedback survey.
 * Only one of them is open at a time, and closing one tucks it into the button instead of losing it.
 *
 * @since x.x
 */
class FrmHelpLauncherController {

	/**
	 * The script and style handle.
	 *
	 * @var string
	 */
	const SCRIPT_HANDLE = 'frm-help-launcher';

	/**
	 * Option that remembers the last feature release (x.y) and when the site moved to it.
	 *
	 * @var string
	 */
	const VERSION_OPTION = 'frm_help_launcher_version';

	/**
	 * User meta with the last feature release whose What's new the user opened.
	 *
	 * @var string
	 */
	const WHATS_NEW_SEEN_META = 'frm_whats_new_seen';

	/**
	 * How long the What's new dot shows after an update.
	 *
	 * @var int
	 */
	const WHATS_NEW_DAYS = 30;

	/**
	 * Hooks the launcher into Formidable admin pages.
	 *
	 * @return void
	 */
	public static function admin_init() {
		if ( wp_doing_ajax() ) {
			return;
		}

		if ( ! self::should_show() ) {
			return;
		}

		self::track_version();

		add_filter( 'admin_body_class', self::class . '::add_admin_body_class', 999 );
		add_action( 'admin_enqueue_scripts', self::class . '::enqueue_assets', 20 );
		// After the welcome tour (999), so the launcher can take over its checklist.
		add_action( 'admin_footer', self::class . '::render', 1000 );
	}

	/**
	 * Whether the launcher shows on the current page.
	 *
	 * @return bool
	 */
	private static function should_show() {
		$should_show = FrmAppHelper::is_formidable_branding()
		&& FrmAppHelper::is_formidable_admin()
		&& ! FrmAppHelper::is_admin_page( 'formidable-views-editor' )
		&& ! FrmOnboardingWizardController::is_onboarding_wizard_page();

		/**
		 * Filters whether the Help launcher shows on the current page.
		 *
		 * @since x.x
		 *
		 * @param bool $should_show
		 */
		return (bool) apply_filters( 'frm_should_show_help_launcher', $should_show );
	}

	/**
	 * Remembers when the site moved to a new feature release, so What's new can show a dot for a while.
	 * Patch releases (x.y.z) don't count. A new install starts without a dot: the welcome tour comes first.
	 * A site that had Formidable before this was added counts as just updated.
	 *
	 * @return void
	 */
	private static function track_version() {
		$release = self::get_feature_release();
		$saved   = get_option( self::VERSION_OPTION );

		if ( ! is_array( $saved ) || empty( $saved['v'] ) ) {
			update_option(
				self::VERSION_OPTION,
				array(
					'v'  => $release,
					'at' => self::is_existing_install() ? time() : 0,
				),
				false
			);
			return;
		}

		if ( $saved['v'] !== $release ) {
			update_option(
				self::VERSION_OPTION,
				array(
					'v'  => $release,
					'at' => time(),
				),
				false
			);
		}
	}

	/**
	 * Whether Formidable was activated on this site before today, so a missing version record means an update.
	 *
	 * @return bool
	 */
	private static function is_existing_install() {
		$first = (int) get_option( 'frm_first_activation' );
		return $first && $first < time() - DAY_IN_SECONDS;
	}

	/**
	 * The feature release of the running plugin, e.g. 7.1 for 7.1.2.
	 *
	 * @since x.x
	 *
	 * @return string
	 */
	public static function get_feature_release() {
		$parts = explode( '.', FrmAppHelper::plugin_version() );
		return implode( '.', array_slice( $parts, 0, 2 ) );
	}

	/**
	 * Adds a body class so the welcome tour and survey know the launcher hosts them.
	 *
	 * @param string $classes
	 *
	 * @return string
	 */
	public static function add_admin_body_class( $classes ) {
		// The style editor keeps its own "View sample form" button in the corner: Help stacks above it.
		return $classes . ' frm-launcher-on' . ( FrmAppHelper::is_style_editor_page() ? ' frm-launcher-stacked' : '' );
	}

	/**
	 * Enqueues the launcher assets.
	 *
	 * @return void
	 */
	public static function enqueue_assets() {
		$plugin_url = FrmAppHelper::plugin_url();
		$version    = FrmAppHelper::plugin_version();

		wp_enqueue_style( self::SCRIPT_HANDLE, $plugin_url . '/css/admin/help-launcher.css', array(), $version );
		wp_enqueue_script( self::SCRIPT_HANDLE, $plugin_url . '/js/help-launcher.js', array( 'wp-dom-ready' ), $version, true );
	}

	/**
	 * Prints the launcher and, when there is one for this release, the What's new modal.
	 *
	 * @return void
	 */
	public static function render() {
		$is_lite   = ! FrmAppHelper::pro_is_installed();
		$whats_new = self::get_whats_new();
		$links     = self::get_links( $is_lite, $whats_new );
		$promo     = self::get_promo();
		$settings  = array(
			'ajaxUrl'     => admin_url( 'admin-ajax.php' ),
			'nonce'       => wp_create_nonce( 'frm_ajax' ),
			'tour'        => self::get_tour_state(),
			'whatsNewDot' => $whats_new && $whats_new['dot'],
		);

		$view_path = FrmAppHelper::plugin_path() . '/classes/views/help-launcher/';
		include $view_path . 'launcher.php';

		if ( $whats_new ) {
			include $view_path . 'whats-new.php';
		}
	}

	/**
	 * The menu links. Lite leads with the free WordPress.org forum; Pro keeps its ticket support.
	 *
	 * @param bool       $is_lite
	 * @param array|null $whats_new
	 *
	 * @return array
	 */
	private static function get_links( $is_lite, $whats_new ) {
		$utm = array( 'campaign' => 'help-launcher' );

		$docs = array(
			'key'         => 'docs',
			'icon'        => 'docs',
			'title'       => __( 'Search the docs', 'formidable' ),
			'description' => __( 'Step-by-step guides for every feature.', 'formidable' ),
			'url'         => FrmAppHelper::admin_upgrade_link( $utm + array( 'content' => 'help-launcher-docs' ), 'knowledgebase/' ),
		);

		if ( $is_lite ) {
			$support = array(
				'key'         => 'forum',
				'icon'        => 'forum',
				'title'       => __( 'Ask in the support forum', 'formidable' ),
				'description' => __( 'Free help on the WordPress.org forum.', 'formidable' ),
				'url'         => 'https://wordpress.org/support/plugin/formidable/#new-post',
				'featured'    => true,
			);
			$links   = array( $support, $docs );
		} else {
			$support = array(
				'key'         => 'support',
				'icon'        => 'forum',
				'title'       => __( 'Contact support', 'formidable' ),
				'description' => __( 'Open a ticket with our team.', 'formidable' ),
				'url'         => FrmAppHelper::maybe_add_missing_utm( 'https://formidableforms.com/new-topic/', $utm + array( 'content' => 'help-launcher-support' ) ),
			);
			$links   = array( $docs, $support );
		}

		$links[] = array(
			'key'         => 'whats-new',
			'icon'        => 'sparkle',
			'title'       => __( 'What’s new', 'formidable' ),
			'description' => $whats_new
				/* translators: %s: Version number, e.g. 7.1 */
				? sprintf( __( 'See what changed in version %s.', 'formidable' ), $whats_new['release'] )
				: __( 'See what changed in each version.', 'formidable' ),
			'url'         => self::get_changelog_url(),
			'modal'       => (bool) $whats_new,
		);

		if ( $is_lite ) {
			$links[] = array(
				'key'         => 'upgrade',
				'icon'        => 'bolt',
				'title'       => __( 'Upgrade to Pro', 'formidable' ),
				'description' => __( 'Unlock Views, calculations and more.', 'formidable' ),
				'url'         => FrmAppHelper::admin_upgrade_link( $utm + array( 'content' => 'help-launcher-upgrade' ) ),
			);
		}

		/**
		 * Filters the links in the Help launcher menu.
		 *
		 * @since x.x
		 *
		 * @param array[] $links Each with key, icon, title, description, url and optional featured and modal.
		 * @param bool    $is_lite
		 */
		return (array) apply_filters( 'frm_help_launcher_links', $links, $is_lite );
	}

	/**
	 * @return string
	 */
	private static function get_changelog_url() {
		return FrmAppHelper::maybe_add_missing_utm(
			'https://formidableforms.com/changelog/',
			array(
				'campaign' => 'help-launcher',
				'content'  => 'help-launcher-changelog',
			)
		);
	}

	/**
	 * What's new in the running release, from the Lite changelog and, with Pro active, the Pro changelog.
	 * Until it's been fetched, or when it can't be, What's new is a plain link to the changelog.
	 *
	 * @return array|null
	 */
	private static function get_whats_new() {
		$data = FrmWhatsNew::get();

		if ( ! $data ) {
			return null;
		}

		$release = self::get_feature_release();
		$saved   = get_option( self::VERSION_OPTION );
		$updated = is_array( $saved ) && ! empty( $saved['at'] ) && $saved['at'] > time() - self::WHATS_NEW_DAYS * DAY_IN_SECONDS;
		$seen    = get_user_meta( get_current_user_id(), self::WHATS_NEW_SEEN_META, true ) === $release;

		$data['url']     = FrmAppHelper::maybe_add_missing_utm(
			'https://formidableforms.com/changelog/',
			array(
				'campaign' => 'help-launcher',
				'content'  => 'help-launcher-whats-new',
			)
		);
		$data['release'] = $release;
		$data['dot']     = $updated && ! $seen;

		return $data;
	}

	/**
	 * AJAX: remembers that the user opened What's new for this release.
	 *
	 * @return void
	 */
	public static function ajax_whats_new_seen() {
		check_ajax_referer( 'frm_ajax', 'nonce' );
		FrmAppHelper::permission_check( 'frm_view_forms' );

		update_user_meta( get_current_user_id(), self::WHATS_NEW_SEEN_META, self::get_feature_release() );
		wp_send_json_success();
	}

	/**
	 * Where the welcome tour stands, so every page can offer to pick it up.
	 * The checklist itself only shows on the page of its current step.
	 *
	 * @return array|null
	 */
	private static function get_tour_state() {
		if ( empty( FrmAppHelper::get_settings()->installed_after_welcome_tour_update ) ) {
			return null;
		}

		$checklist = FrmWelcomeTourController::get_checklist();

		if ( ! empty( $checklist['dismissed'] ) || ! empty( $checklist['done'] ) ) {
			return null;
		}

		$total = FrmWelcomeTourController::get_step_count();
		$done  = isset( $checklist['completed_steps'] ) ? count( (array) $checklist['completed_steps'] ) : 0;

		if ( $done >= $total ) {
			return null;
		}

		$step = $checklist['active_step_key'] ?? 'create-form';
		$url  = admin_url( 'admin.php?page=' . FrmFormTemplatesController::PAGE_SLUG );

		if ( 'create-form' !== $step ) {
			// The tour continues in the builder of the newest form; without one, the forms list.
			$form_id = self::get_newest_form_id();
			$url     = $form_id ? admin_url( 'admin.php?page=formidable&frm_action=edit&id=' . $form_id ) : admin_url( 'admin.php?page=formidable' );
		}

		return array(
			'done'  => $done,
			'total' => $total,
			'url'   => $url,
		);
	}

	/**
	 * The most recently created form, where the welcome tour carries on after "Create a form".
	 *
	 * @return int
	 */
	private static function get_newest_form_id() {
		$form = FrmForm::getAll(
			array(
				'is_template'    => 0,
				'status'         => 'published',
				'parent_form_id' => array( null, 0 ),
			),
			'created_at DESC',
			1
		);
		return is_object( $form ) ? (int) $form->id : 0;
	}

	/**
	 * The inbox message that used to slide in next to the floating links: a sales campaign, for example.
	 *
	 * @return array|null
	 */
	private static function get_promo() {
		$message = FrmInbox::get_inbox_slide_in_value_for_js();

		if ( ! is_array( $message ) || empty( $message['key'] ) || empty( $message['slidein'] ) ) {
			return null;
		}

		$cta = null;

		if ( ! empty( $message['cta'] ) && preg_match_all( '/<a\s[^>]*href=["\']([^"\']*)["\'][^>]*>(.*?)<\/a>/is', $message['cta'], $matches, PREG_SET_ORDER ) ) {
			foreach ( $matches as $match ) {
				// Skip the plain "Dismiss" link; a real link can carry the dismiss class too (e.g. usage tracking).
				if ( '' === trim( $match[1] ) || '#' === $match[1][0] ) {
					continue;
				}

				$url      = self::absolute_admin_url( html_entity_decode( $match[1] ) );
				$internal = self::is_admin_url( $url );

				$cta = array(
					// Same tracking the floating links added: the click came from the slide-in.
					'url'      => $internal ? $url : add_query_arg( 'utm_medium', 'slidein', $url ),
					'text'     => trim( wp_strip_all_tags( html_entity_decode( $match[2] ) ), " \u{00bb}" ),
					'internal' => $internal,
					// Like the floating links: following the link only dismisses the message when its markup says so.
					'dismiss'  => str_contains( $match[0], 'frm_inbox_dismiss' ),
				);
				break;
			}
		}//end if

		return array(
			'key'   => (string) $message['key'],
			'title' => wp_strip_all_tags( html_entity_decode( $message['subject'] ) ),
			'body'  => wp_strip_all_tags( html_entity_decode( $message['slidein'] ) ),
			'image' => ! empty( $message['image'] ) && is_string( $message['image'] ) ? $message['image'] : '',
			'cta'   => $cta,
		);
	}

	/**
	 * Resolves a relative link (admin.php?page=...) against wp-admin.
	 *
	 * @param string $url
	 *
	 * @return string
	 */
	private static function absolute_admin_url( $url ) {
		return wp_parse_url( $url, PHP_URL_HOST ) || str_starts_with( $url, '/' ) ? $url : admin_url( $url );
	}

	/**
	 * Whether a link points into this site's wp-admin, whatever its scheme or www prefix.
	 *
	 * @param string $url
	 *
	 * @return bool
	 */
	private static function is_admin_url( $url ) {
		$host = wp_parse_url( $url, PHP_URL_HOST );

		if ( $host && preg_replace( '/^www\./', '', strtolower( $host ) ) !== preg_replace( '/^www\./', '', strtolower( (string) wp_parse_url( admin_url(), PHP_URL_HOST ) ) ) ) {
			return false;
		}

		$path = (string) wp_parse_url( $url, PHP_URL_PATH );

		return str_starts_with( $path, (string) wp_parse_url( admin_url(), PHP_URL_PATH ) );
	}

	/**
	 * Prints one of the launcher's line icons.
	 *
	 * @param string $name
	 *
	 * @return void
	 */
	public static function icon( $name ) {
		$paths = array(
			'help'    => '<circle cx="12" cy="12" r="7.25"/><path d="M9.75 10a2.25 2.25 0 1 1 3.1 2.08c-.5.21-.85.7-.85 1.25v.42M12 16.5v.01"/>',
			'close'   => '<path d="m7.75 7.75 8.5 8.5M16.25 7.75l-8.5 8.5"/>',
			'docs'    => '<path d="M5.75 5.75a1 1 0 0 1 1-1h10.5a1 1 0 0 1 1 1v12.5a1 1 0 0 1-1 1H6.75a1 1 0 0 1-1-1V5.75Z"/><path d="M9.25 8.75h5.5M9.25 11.75h5.5M9.25 14.75h3"/>', // phpcs:ignore SlevomatCodingStandard.Files.LineLength.LineTooLong
			'forum'   => '<path d="M4.75 6.75a2 2 0 0 1 2-2h10.5a2 2 0 0 1 2 2v7.5a2 2 0 0 1-2 2h-3.5l-3.5 3v-3h-3.5a2 2 0 0 1-2-2v-7.5Z"/><path d="M8.75 9.75h6.5M8.75 12.25h4"/>',
			'sparkle' => '<path d="m12 4.75 1.75 4.5 4.5 1.75-4.5 1.75L12 17.25l-1.75-4.5-4.5-1.75 4.5-1.75L12 4.75Z"/>',
			'check'   => '<rect x="4.75" y="4.75" width="14.5" height="14.5" rx="3"/><path d="m8.75 12.25 2.25 2.25 4.25-4.5"/>',
			'smile'   => '<circle cx="12" cy="12" r="7.25"/><path d="M9.25 13.75s1 1.5 2.75 1.5 2.75-1.5 2.75-1.5M9.75 9.75v.01M14.25 9.75v.01"/>',
			'bolt'    => '<path d="M13.25 4.75 6.75 13.25h5l-1 6 6.5-8.5h-5l1-6Z"/>',
			'arrow'   => '<path d="M9.75 7.75h6.5v6.5M16 8 7.75 16.25"/>',
			'eye'     => '<path d="M4.75 12S7.25 6.75 12 6.75 19.25 12 19.25 12 16.75 17.25 12 17.25 4.75 12 4.75 12Z"/><circle cx="12" cy="12" r="2.25"/>',
			'layers'  => '<path d="m12 4.75 7.25 4-7.25 4-7.25-4 7.25-4Z"/><path d="m4.75 12.25 7.25 4 7.25-4M4.75 15.75l7.25 4 7.25-4"/>',
			'palette' => '<path d="M12 4.75a7.25 7.25 0 0 0 0 14.5c1.1 0 1.75-.75 1.75-1.6 0-1.25-1.25-1.4-1.25-2.4 0-.85.7-1.5 1.5-1.5h1.75a3.5 3.5 0 0 0 3.5-3.5c0-3.05-3.25-5.5-7.25-5.5Z"/><path d="M8.75 11.25v.01M10.75 8.25v.01M14.25 8.5v.01"/>', // phpcs:ignore SlevomatCodingStandard.Files.LineLength.LineTooLong
			'shield'  => '<path d="M12 4.75 5.75 7v4.5c0 3.9 2.6 6.9 6.25 7.75 3.65-.85 6.25-3.85 6.25-7.75V7L12 4.75Z"/><path d="m9.75 12 1.5 1.5 3-3"/>',
			'phone'   => '<rect x="7.75" y="4.75" width="8.5" height="14.5" rx="2"/><path d="M11.25 16.25h1.5"/>',
			'wrench'  => '<path d="M14.25 5.25a3.75 3.75 0 0 0-3.6 4.8l-5.4 5.4a1.6 1.6 0 0 0 2.3 2.3l5.4-5.4a3.75 3.75 0 0 0 4.8-3.6l-2 2-2.25-.5-.5-2.25 2-2-.75-.75Z"/>',
			'alert'   => '<path d="M10.7 5.5a1.5 1.5 0 0 1 2.6 0l6 10.5a1.5 1.5 0 0 1-1.3 2.25H6a1.5 1.5 0 0 1-1.3-2.25l6-10.5Z"/><path d="M12 9.75v3M12 15.5v.01"/>',
		);

		if ( ! isset( $paths[ $name ] ) ) {
			return;
		}

		echo '<svg width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.5" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true" focusable="false">' . $paths[ $name ] . '</svg>'; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped, SlevomatCodingStandard.Files.LineLength.LineTooLong
	}
}
