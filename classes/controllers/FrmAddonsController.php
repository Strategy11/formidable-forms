<?php
if ( ! defined( 'ABSPATH' ) ) {
	die( 'You are not allowed to call this page directly.' );
}

class FrmAddonsController {

	/**
	 * @var string
	 */
	const SCRIPT_HANDLE = 'frm-addons-page';

	/**
	 * How long, in seconds, a Connect token can be used after it is made.
	 *
	 * @since 7.3
	 *
	 * @var int
	 */
	const CONNECT_TOKEN_LIFETIME = 3600;

	/**
	 * @var array
	 */
	private static $categories = array();

	/**
	 * @var string
	 */
	protected static $plugin;

	/**
	 * A license key sent with a Connect install, used to look up the Pro download before the license is saved.
	 *
	 * @since 7.3
	 *
	 * @var string
	 */
	private static $connect_license = '';

	/**
	 * The last list prepared by get_prepared_api_addons(), with the state it was built from.
	 *
	 * @since 7.2
	 *
	 * @var array
	 */
	private static $prepared_addons = array();

	/**
	 * Add Pro and add-on updates to the update_plugins transient on every request.
	 * WP-Cron, WP-CLI and automatic updates rebuild it outside of wp-admin.
	 *
	 * @since 7.2
	 *
	 * @return void
	 */
	public static function load_hooks() {
		add_filter( 'pre_set_site_transient_update_plugins', self::class . '::check_update' );
	}

	/**
	 * @since 6.15
	 *
	 * @return void
	 */
	public static function load_admin_hooks() {
		add_action( 'admin_menu', self::class . '::menu', 100 );
		add_action( 'admin_footer', self::class . '::open_upgrade_submenu_in_new_tab' );

		if ( ! FrmAppHelper::is_admin_page( 'formidable-addons' ) ) {
			return;
		}

		add_action( 'admin_enqueue_scripts', self::class . '::enqueue_assets', 15 );
		add_filter( 'frm_show_footer_links', '__return_false' );
	}

	/**
	 * Enqueues the Add-Ons page scripts and styles.
	 *
	 * @since 6.15
	 *
	 * @return void
	 */
	public static function enqueue_assets() {
		$plugin_url      = FrmAppHelper::plugin_url();
		$version         = FrmAppHelper::plugin_version();
		$js_dependencies = array(
			'wp-i18n',
			'wp-dom-ready',
			// This prevents a console error "wp.hooks is undefined" in WP versions older than 5.7.
			'wp-hooks',
			'formidable_dom',
		);

		// Enqueue styles that needed.
		wp_enqueue_style( 'formidable-admin' );
		wp_enqueue_style( 'formidable-grids' );

		// Register and enqueue Add-Ons page style.
		wp_register_style( self::SCRIPT_HANDLE, $plugin_url . '/css/admin/addons-page.css', array(), $version );
		wp_enqueue_style( self::SCRIPT_HANDLE );

		// Register and enqueue Add-Ons page script.
		wp_register_script( self::SCRIPT_HANDLE, $plugin_url . '/js/addons-page.js', $js_dependencies, $version, true );
		wp_localize_script( self::SCRIPT_HANDLE, 'frmAddonsVars', self::get_js_variables() );
		wp_enqueue_script( self::SCRIPT_HANDLE );
		wp_set_script_translations( self::SCRIPT_HANDLE, 'formidable' );

		FrmAppHelper::dequeue_extra_global_scripts();
	}

	/**
	 * Get the Add-Ons page JS variables as an array.
	 *
	 * @since 6.15
	 *
	 * @return array
	 */
	private static function get_js_variables() {
		return array(
			'proIsIncluded' => FrmAppHelper::pro_is_included(),
		);
	}

	/**
	 * WordPress can't set a link target on a submenu item, so the Upgrade link is updated in the browser.
	 * This runs on every admin page since the Formidable menu shows everywhere.
	 *
	 * @since 7.2
	 *
	 * @return void
	 */
	public static function open_upgrade_submenu_in_new_tab() {
		if ( FrmAppHelper::pro_is_installed() || ! current_user_can( 'frm_view_forms' ) || ! current_user_can( 'activate_plugins' ) ) {
			return;
		}

		wp_print_inline_script_tag(
			'document.querySelectorAll( \'#adminmenu a[href$="page=formidable-pro-upgrade"]\' ).forEach( function( link ) { link.target = "_blank"; link.rel = "noopener"; } );'
		);
	}

	/**
	 * @return void
	 */
	public static function menu() {
		if ( ! current_user_can( 'activate_plugins' ) ) {
			return;
		}

		$label = __( 'Add-Ons/Boosts', 'formidable' );
		$label = '<span style="color:#3FCA89">' . esc_html( $label ) . '</span>';

		add_submenu_page(
			'formidable',
			'Formidable | ' . __( 'Add-Ons/Boosts', 'formidable' ),
			$label,
			'frm_view_forms',
			'formidable-addons',
			'FrmAddonsController::list_addons'
		);

		// Remove default created subpage, make the page with highest priority as default.
		remove_submenu_page( 'formidable', 'formidable' );

		if ( ! FrmAppHelper::pro_is_installed() ) {
			$cta_text = FrmSalesApi::get_best_sale_value( 'menu_cta_text' );

			if ( ! $cta_text ) {
				$cta_text = __( 'Upgrade', 'formidable' );
			}

			add_submenu_page(
				'formidable',
				'Formidable | ' . __( 'Upgrade', 'formidable' ),
				'<span class="frm-upgrade-submenu">' . esc_html( $cta_text ) . '</span>',
				'frm_view_forms',
				'formidable-pro-upgrade',
				function () {
					// This function doesn't need to do anything.
					// The redirect is handled earlier to avoid issues with the headers being sent.
				}
			);
		} elseif ( 'formidable-pro-upgrade' === FrmAppHelper::get_param( 'page' ) ) {
			wp_safe_redirect( admin_url( 'admin.php?page=formidable' ) );
			exit;
		}//end if
	}

	/**
	 * @return void
	 */
	public static function list_addons() {
		FrmAppHelper::include_svg();

		$view_path        = FrmAppHelper::plugin_path() . '/classes/views/addons/';
		$installed_addons = apply_filters( 'frm_installed_addons', array() );
		$addons           = self::get_api_addons();
		$errors           = array();
		$license_type     = '';

		if ( isset( $addons['error'] ) ) {
			$api          = new FrmFormApi();
			$errors       = $api->get_error_from_response( $addons );
			$license_type = $addons['error']['type'] ?? '';
			unset( $addons['error'] );
		}

		$pro    = array(
			'pro' => array(
				'title'      => 'Formidable Forms Pro',
				'slug'       => 'formidable-pro',
				'released'   => '2011-02-05',
				'docs'       => 'knowledgebase/what-is-the-difference-between-the-lite-free-and-pro-version/',
				'docs_label' => __( 'Why Upgrade', 'formidable' ),
				'categories' => array( 'basic', 'plus', 'business', 'elite' ),
				'excerpt'    => 'Create calculators, surveys, smart forms, and data-driven applications. Build directories, real estate listings, job boards, and much more.',
			),
		);
		$addons = $pro + self::get_built_in_addons() + $addons;
		$addons = self::move_addon_after( $addons, 'stripe', 'stripe-payments' );
		self::prepare_addons( $addons );

		$pricing = FrmAppHelper::admin_upgrade_link( 'addons' );

		self::organize_and_get_categories();
		$categories = self::$categories;

		include $view_path . 'index.php';
	}

	/**
	 * Get the payment gateways that ship inside Lite so they render as active add-on cards.
	 *
	 * These are not installable plugins. The `built_in` flag gives them an active
	 * status, keeps them unlocked, and limits the card footer to the docs link.
	 *
	 * @since 7.0
	 *
	 * @return array<string,array<string,mixed>>
	 */
	protected static function get_built_in_addons() {
		return array(
			'stripe-payments' => array(
				'slug'       => 'stripe-payments',
				'title'      => 'Stripe',
				'built_in'   => true,
				'categories' => array( 'Ecommerce' ),
				'docs'       => 'knowledgebase/stripe/',
				'excerpt'    => 'Any Formidable forms on your site can accept credit card payments without users ever leaving your site.',
			),
			'square-payments' => array(
				'slug'       => 'square-payments',
				'title'      => 'Square',
				'built_in'   => true,
				'categories' => array( 'Ecommerce' ),
				'docs'       => 'knowledgebase/square/',
				'excerpt'    => 'Take one-time payments with Square, with support for Apple Pay and Google Pay.',
			),
			'paypal-commerce' => array(
				'slug'       => 'paypal-commerce',
				'title'      => 'PayPal Commerce',
				'built_in'   => true,
				'categories' => array( 'Ecommerce' ),
				'docs'       => 'knowledgebase/formidable-paypal/',
				'excerpt'    => 'Collect instant payments and recurring payments with PayPal Commerce on any Formidable form.',
			),
		);
	}

	/**
	 * Move an add-on to display immediately after another one.
	 *
	 * Used to keep "Stripe Pro" next to the always-on "Stripe" card, since
	 * the API add-ons are otherwise appended after all built-in gateways.
	 * Add-ons are matched by their normalized slug rather than their array
	 * key, because API-sourced add-ons are keyed by a numeric download id
	 * with the real slug in their `slug` field.
	 *
	 * @since 7.0
	 *
	 * @param array<int|string,array<string,mixed>> $addons     The full addons array, keyed by slug or id.
	 * @param string                                $slug       Normalized slug of the add-on to move.
	 * @param string                                $after_slug Normalized slug of the add-on it should follow.
	 *
	 * @return array<int|string,array<string,mixed>>
	 */
	protected static function move_addon_after( $addons, $slug, $after_slug ) {
		$target_id = self::find_addon_id_by_slug( $addons, $slug );
		$after_id  = self::find_addon_id_by_slug( $addons, $after_slug );

		if ( null === $target_id || null === $after_id ) {
			return $addons;
		}

		$addon = $addons[ $target_id ];
		unset( $addons[ $target_id ] );

		$reordered = array();

		foreach ( $addons as $id => $value ) {
			$reordered[ $id ] = $value;

			if ( $id === $after_id ) {
				$reordered[ $target_id ] = $addon;
			}
		}

		return $reordered;
	}

	/**
	 * Find an add-on's array key by its normalized slug.
	 *
	 * Mirrors the slug derivation in prepare_addons(): a numeric key names
	 * an API-sourced add-on whose real slug lives in its `slug` field,
	 * while a string key (built-in gateways, the fallback list) already is
	 * the slug.
	 *
	 * @since 7.0
	 *
	 * @param array<int|string,array<string,mixed>> $addons The full addons array, keyed by slug or id.
	 * @param string                                $slug   Normalized slug to find.
	 *
	 * @return int|string|null
	 */
	protected static function find_addon_id_by_slug( $addons, $slug ) {
		foreach ( $addons as $id => $addon ) {
			$addon_slug = is_numeric( $id )
			? str_replace( array( '-wordpress-plugin', '-wordpress' ), '', $addon['slug'] )
			: $id;

			if ( $addon_slug === $slug ) {
				return $id;
			}
		}

		return null;
	}

	/**
	 * Override how an add-on is presented on the Add-Ons page.
	 *
	 * The built-in gateways cover base payment processing, so the add-ons that
	 * extend them are presented as their Pro/Legacy tiers until the API reflects
	 * it. Boost excerpts use temporary defaults when the API has none. Unmapped Boosts
	 * remain listed without a description paragraph when no excerpt is available.
	 *
	 * @since 7.0
	 *
	 * @param array  $addon The addon array that will be modified by reference.
	 * @param string $slug  The addon slug.
	 *
	 * @return void
	 */
	protected static function override_addon_display( &$addon, $slug ) {
		$overrides = array(
			'stripe'          => array(
				'display_name' => 'Stripe Pro',
			),
			'paypal-standard' => array(
				'display_name' => 'PayPal Legacy',
			),
		);

		if ( isset( $overrides[ $slug ] ) ) {
			$addon = array_merge( $addon, $overrides[ $slug ] );
		}

		if ( ! FrmAddonsHelper::is_boost( $addon ) || ! empty( $addon['excerpt'] ) ) {
			return;
		}

		$excerpts = array(
			'formidable-advanced-modals' => __( 'Open forms and content in smart popups with various trigger options.', 'formidable' ),
			'formidable-color-picker'    => __( 'Select custom or pre-set colors, including optional transparency', 'formidable' ),
			'formidable-bulk-edit'       => __( 'Update multiple entries at once, no CSV export/import needed.', 'formidable' ),
			'formidable-celebrations'    => __( 'Reward submissions with emoji fountains and celebratory sounds.', 'formidable' ),
			'formidable-tooltips'        => __( 'Add customized hover-and-tap help to any field.', 'formidable' ),
		);

		if ( isset( $excerpts[ $slug ] ) ) {
			$addon['excerpt'] = $excerpts[ $slug ];
		}
	}

	/**
	 * Organize and set categories.
	 *
	 * @since 6.15
	 *
	 * @return void
	 */
	protected static function organize_and_get_categories() {
		unset( self::$categories['strategy11'], self::$categories['add-on-category'] );
		ksort( self::$categories );

		$bottom_categories = array();
		$plans             = FrmFormsHelper::get_license_types(
			array(
				'include_all' => false,
				'case_lower'  => true,
			)
		);

		$plans[] = 'boosts';

		// Extract the elements to move
		foreach ( $plans as $plan ) {
			if ( ! isset( self::$categories[ $plan ] ) ) {
				continue;
			}

			$bottom_categories[ $plan ] = self::$categories[ $plan ];
			unset( self::$categories[ $plan ] );
		}

		$special_categories = array();

		if ( 'elite' !== self::license_type() ) {
			$special_categories['available-addons'] = array(
				'name'  => __( 'Available', 'formidable' ),
				// To be assigned via JavaScript.
				'count' => 0,
			);
		}

		$special_categories['active-addons'] = array(
			'name'  => __( 'Active', 'formidable' ),
			// To be assigned via JavaScript.
			'count' => 0,
		);

		$special_categories['all-items'] = array(
			'name'  => __( 'All Add-Ons', 'formidable' ),
			// To be assigned via JavaScript.
			'count' => 0,
		);

		self::$categories = array_merge(
			$special_categories,
			self::$categories,
			$bottom_categories
		);
	}

	/**
	 * Organize and set categories.
	 *
	 * @since 6.15
	 *
	 * @param array $addon The addon array that will be modified by reference.
	 *
	 * @return void
	 */
	protected static function set_categories( &$addon ) {
		$is_boost = FrmAddonsHelper::is_boost( $addon );

		if ( ! $is_boost && ! isset( $addon['categories'] ) ) {
			return;
		}

		$categories              = $is_boost ? array( __( 'Boosts', 'formidable' ) ) : $addon['categories'];
		$addon['category-slugs'] = array();

		foreach ( $categories as $category ) {
			$category      = FrmFormsHelper::convert_legacy_package_names( $category );
			$category_slug = $is_boost ? 'boosts' : sanitize_title( $category );

			// Add the slug to the new array.
			$addon['category-slugs'][] = $category_slug;

			if ( ! isset( self::$categories[ $category_slug ] ) ) {
				self::$categories[ $category_slug ] = array(
					'name'  => $category,
					'count' => 0,
				);
			}

			++self::$categories[ $category_slug ]['count'];
		}
	}

	/**
	 * @return void
	 */
	public static function license_settings() {
		$plugins = self::get_plugins_for_license_settings();

		if ( ! $plugins ) {
			esc_html_e( 'There are no plugins on your site that require a license', 'formidable' );
			return;
		}

		ksort( $plugins );

		include FrmAppHelper::plugin_path() . '/classes/views/addons/settings.php';
	}

	/**
	 * Gets installed add-ons that accept a separate license key.
	 *
	 * @since 7.2
	 *
	 * @return array
	 */
	public static function get_plugins_for_license_settings() {
		$plugins = apply_filters( 'frm_installed_addons', array() );

		foreach ( $plugins as $slug => $plugin ) {
			$is_pro = 'formidable_pro' === $slug || 'Formidable Pro' === $plugin->plugin_name;

			if ( $is_pro || $plugin->is_parent_licence || ! $plugin->needs_license || ! empty( $plugin->is_boost ) ) {
				unset( $plugins[ $slug ] );
			}
		}

		return $plugins;
	}

	/**
	 * @return array
	 */
	protected static function get_api_addons() {
		$api    = new FrmFormApi();
		$addons = $api->get_api_info();

		if ( ! $addons ) {
			return self::fallback_plugin_list();
		}

		foreach ( $addons as $k => $addon ) {
			if ( $k !== 'error' && empty( $addon['excerpt'] ) && ! FrmAddonsHelper::is_boost( $addon ) ) {
				unset( $addons[ $k ] );
			}
		}

		return $addons;
	}

	/**
	 * Retrieves the count of available addons.
	 *
	 * @since 6.9
	 *
	 * @return int Count of addons.
	 */
	public static function get_addons_count() {
		$addons = array_filter(
			self::get_api_addons(),
			function ( $addon ) {
				// Boosts are purchased separately, so they are not counted with the add-ons a license unlocks.
				return ! is_array( $addon ) || ! FrmAddonsHelper::is_boost( $addon );
			}
		);

		return count( $addons );
	}

	/**
	 * If the API is unable to connect, show something on the addons page
	 *
	 * @since 3.04.03
	 *
	 * @return array
	 */
	protected static function fallback_plugin_list() {
		$list = array(
			'formidable-pro' => array(
				'title'   => 'Formidable Forms Pro',
				'link'    => 'pricing/',
				'docs'    => '',
				'excerpt' => 'Enhance your basic Formidable forms with a plethora of Pro field types and features. Create advanced forms and data-driven applications in minutes.',
			),
			'mailchimp'      => array(
				'title'   => 'Mailchimp Forms',
				'excerpt' => 'Get on the path to more sales and leads in a matter of minutes. Add leads to a Mailchimp mailing list when they submit forms and update their information along with the entry.', // phpcs:ignore SlevomatCodingStandard.Files.LineLength.LineTooLong
			),
			'registration'   => array(
				'title'   => 'User Registration Forms',
				'link'    => 'downloads/user-registration/',
				'excerpt' => 'Give new users access to your site as quickly and painlessly as possible. Allow users to register, edit and be able to login to their profiles on your site from the front end in a clean, customized registration form.', // phpcs:ignore SlevomatCodingStandard.Files.LineLength.LineTooLong
			),
			'paypal'         => array(
				'title'   => 'PayPal Standard Forms',
				'link'    => 'downloads/paypal-standard/',
				'excerpt' => 'Automate your business by collecting instant payments from your clients. Collect information, calculate a total, and send them on to PayPal. Require a payment before publishing content on your site.', // phpcs:ignore SlevomatCodingStandard.Files.LineLength.LineTooLong
			),
			'stripe'         => array(
				'title'   => 'Stripe Forms',
				'docs'    => 'knowledgebase/stripe/',
				'excerpt' => 'Any Formidable forms on your site can accept credit card payments without users ever leaving your site.',
			),
			'authorize-net'  => array(
				'title'   => 'Authorize.net AIM Forms',
				'link'    => 'downloads/authorize-net-aim/',
				'docs'    => 'knowledgebase/authorize-net-aim/',
				'excerpt' => 'Accept one-time payments directly on your site, using Authorize.net AIM.',
			),
			'woocommerce'    => array(
				'title'   => 'WooCommerce Forms',
				'excerpt' => 'Use a Formidable form on your WooCommerce product pages.',
			),
			'autoresponder'  => array(
				'title'   => 'Form Action Automation',
				'docs'    => 'knowledgebase/schedule-autoresponder/',
				'excerpt' => 'Schedule email notifications, SMS messages, and API actions.',
			),
			'modal'          => array(
				'title'   => 'Bootstrap Modal Forms',
				'link'    => 'downloads/bootstrap-modal/',
				'docs'    => 'knowledgebase/bootstrap-modal/',
				'excerpt' => 'Open a view or form in a Bootstrap popup.',
			),
			'bootstrap'      => array(
				'title'   => 'Bootstrap Style Forms',
				'excerpt' => 'Instantly add Bootstrap styling to all your Formidable forms.',
			),
			'zapier'         => array(
				'title'   => 'Zapier Forms',
				'excerpt' => 'Connect with hundreds of different applications through Zapier. Insert a new row in a Google docs spreadsheet, post on Twitter, or add a new Dropbox file with your form.', // phpcs:ignore SlevomatCodingStandard.Files.LineLength.LineTooLong
			),
			'signature'      => array(
				'title'   => 'Digital Signature Forms',
				'excerpt' => 'Add a signature field to your form. The user may write their signature with a trackpad/mouse or just type it.',
			),
			'api'            => array(
				'title'   => 'Formidable Forms API',
				'link'    => 'downloads/formidable-api/',
				'excerpt' => 'Send entry results to any other site that has a Rest API. This includes the option of sending entries from one Formidable site to another.',
			),
			'twilio'         => array(
				'title'   => 'Twilio SMS Forms',
				'docs'    => 'knowledgebase/twilio-add-on/',
				'excerpt' => 'Allow users to text their votes for polls created by Formidable Forms, or send SMS notifications when entries are submitted or updated.',
			),
			'views'          => array(
				'title'   => 'Formidable Views',
				'excerpt' => 'Add the power of views to your Formidable Forms to display your form submissions in listings, tables, calendars, and more.',
			),
			'quiz_maker'     => array(
				'title'   => 'Quiz Maker',
				'link'    => 'downloads/quiz-maker/',
				'excerpt' => 'Make quizzes, automatically score them and show user scores.',
			),
		);

		$defaults = array(
			'released' => '',
		);

		foreach ( $list as $k => $info ) {
			$info['slug'] = $k;
			$list[ $k ]   = array_merge( $defaults, $info );
		}

		return $list;
	}

	/**
	 * If Pro is missing but has been authenticated, include a download URL
	 *
	 * @since 3.04.03
	 *
	 * @return string
	 */
	public static function get_pro_download_url() {
		$api       = new FrmFormApi( self::get_pro_license() );
		$downloads = $api->get_api_info();
		$pro       = self::get_pro_from_addons( $downloads );

		return $pro['url'] ?? '';
	}

	/**
	 * @since 4.08
	 *
	 * @return string
	 */
	public static function get_pro_license() {
		$pro_cred_store = 'frmpro-credentials';
		$pro_wpmu_store = 'frmpro-wpmu-sitewide';

		if ( is_multisite() && get_site_option( $pro_wpmu_store ) ) {
			$creds = get_site_option( $pro_cred_store );
		} else {
			$creds = get_option( $pro_cred_store );
		}

		if ( empty( $creds ) || ! is_array( $creds ) || ! isset( $creds['license'] ) ) {
			return '';
		}

		$license = $creds['license'];

		if ( ! $license ) {
			return '';
		}

		if ( str_contains( $license, '-' ) ) {
			// This is a fix for licenses saved in the past
			return strtoupper( $license );
		}

		return $license;
	}

	/**
	 * @since 4.08
	 *
	 * @param array $addons
	 *
	 * @return array
	 */
	protected static function get_pro_from_addons( $addons ) {
		return $addons['93790'] ?? array();
	}

	/**
	 * @since 4.06
	 * @since 6.31 Added the $force_type param.
	 *
	 * @param bool $force_type Whether to resolve grandfathered licenses to their real license type.
	 *
	 * @return string
	 */
	public static function license_type( $force_type = false ) {
		if ( is_callable( 'FrmProAddonsController::license_type' ) ) {
			return FrmProAddonsController::license_type( $force_type );
		}

		return 'free';
	}

	/**
	 * Determine the license status for payment fee decisions.
	 *
	 * Mirrors determine_status_from_license_details in the Stripe Connect service,
	 * including its 2016-04-26 grandfathered cutoff. Square and PayPal Commerce use a
	 * later cutoff, so read their fees through payment_fees_apply instead.
	 *
	 * @since 6.31
	 *
	 * @return string 'active', 'expired', or 'free'.
	 */
	public static function get_payment_license_status() {
		$version_info = self::get_primary_license_info();

		if ( ! $version_info ) {
			return 'free';
		}

		$error = $version_info['error'] ?? array();

		if ( is_array( $error ) && 'expired' === ( $error['code'] ?? '' ) ) {
			return 'expired';
		}

		if ( self::is_grandfathered_license() ) {
			$expires = self::get_grandfathered_expiration( $version_info );

			if ( $expires && gmdate( 'Y-m-d', $expires ) < '2016-04-26' ) {
				return 'free';
			}
		}

		if ( in_array( self::license_type( true ), array( 'elite', 'business' ), true ) ) {
			return 'active';
		}

		return 'free';
	}

	/**
	 * Check if a connect service charges its per-transaction fee for this license.
	 *
	 * Square and PayPal Commerce launched long after lifetime licenses stopped being
	 * sold, so their services charge every grandfathered license. Stripe's predates
	 * them and exempts most of them, which get_payment_license_status mirrors.
	 *
	 * @since 6.34
	 *
	 * @param string $service The connect service: 'stripe', 'square', or 'paypal'.
	 *
	 * @return bool
	 */
	public static function payment_fees_apply( $service ) {
		if ( 'active' !== self::get_payment_license_status() ) {
			return true;
		}

		if ( in_array( $service, array( 'square', 'paypal' ), true ) ) {
			return self::is_grandfathered_license();
		}

		return false;
	}

	/**
	 * Check if the primary license is grandfathered.
	 *
	 * The API reports this on the Pro add-on itself, the same place
	 * FrmProAddonsController::license_type reads it from. Older responses put it
	 * in the top level error instead, so check both.
	 *
	 * @since 6.34
	 *
	 * @return bool
	 */
	public static function is_grandfathered_license() {
		$version_info = self::get_primary_license_info();

		if ( ! $version_info ) {
			return false;
		}

		$error = $version_info['error'] ?? array();

		if ( is_array( $error ) && 'grandfathered' === ( $error['code'] ?? '' ) ) {
			return true;
		}

		$pro = self::get_pro_from_addons( $version_info );

		return 'grandfathered' === ( $pro['code'] ?? '' );
	}

	/**
	 * Get the expiration timestamp reported alongside a grandfathered license.
	 *
	 * @since 6.34
	 *
	 * @param array $version_info The license info from get_primary_license_info.
	 *
	 * @return int
	 */
	private static function get_grandfathered_expiration( $version_info ) {
		$error = $version_info['error'] ?? array();

		if ( is_array( $error ) && ! empty( $error['expires'] ) ) {
			return (int) $error['expires'];
		}

		$pro = self::get_pro_from_addons( $version_info );

		return (int) ( $pro['expires'] ?? 0 );
	}

	/**
	 * @since 4.0.01
	 *
	 * @return bool
	 */
	public static function is_license_expired() {
		$version_info = self::get_primary_license_info();

		if ( ! isset( $version_info['error'] ) ) {
			return false;
		}

		$expires = $version_info['error']['expires'] ?? 0;

		if ( ! $expires || $expires > time() ) {
			return false;
		}

		$rate_limited = ! empty( $version_info['response_code'] ) && 429 === (int) $version_info['response_code'];

		if ( $rate_limited ) {
			// Do not return false positives for rate limited responses.
			return false;
		}

		return $version_info['error'];
	}

	/**
	 * @since 4.08
	 * @since 6.7 This is public.
	 *
	 * @return array|false
	 */
	public static function get_primary_license_info() {
		$installed_addons = apply_filters( 'frm_installed_addons', array() );

		if ( ! $installed_addons || ! isset( $installed_addons['formidable_pro'] ) ) {
			return false;
		}

		$installed_addons = array(
			'formidable_pro' => $installed_addons['formidable_pro'],
		);

		return self::fill_update_addon_info( $installed_addons );
	}

	/**
	 * @since 3.04.03
	 *
	 * @param mixed $transient
	 *
	 * @return object
	 */
	public static function check_update( $transient ) {
		if ( ! FrmAppHelper::pro_is_installed() ) {
			// Don't make any changes if only Lite is installed.
			return $transient;
		}

		if ( ! is_object( $transient ) ) {
			$transient = new stdClass();
		}

		$installed_addons = apply_filters( 'frm_installed_addons', array() );

		if ( ! $installed_addons ) {
			return $transient;
		}

		$version_info            = self::fill_update_addon_info( $installed_addons );
		$transient->last_checked = time();
		$wp_plugins              = self::get_plugins();

		foreach ( $version_info as $plugin ) {
			$plugin = (object) $plugin;

			if ( ! isset( $plugin->new_version ) || ! isset( $plugin->package ) ) {
				continue;
			}

			$folder = $plugin->plugin;

			if ( ! $folder ) {
				continue;
			}

			if ( ! self::is_installed( $folder ) ) {
				// Don't show an update if the plugin isn't installed
				continue;
			}

			$wp_plugin    = $wp_plugins[ $folder ] ?? array();
			$wp_version   = $wp_plugin['Version'] ?? '1.0';
			$plugin->slug = explode( '/', $folder )[0];

			if ( version_compare( $wp_version, $plugin->new_version, '<' ) ) {
				$transient->response[ $folder ] = $plugin;
			} else {
				$transient->no_update[ $folder ] = $plugin;
			}

			$transient->checked[ $folder ] = $wp_version;
		}//end foreach

		return $transient;
	}

	/**
	 * Copy of FrmAppHelper::get_plugins.
	 * Because this gets called on "pre_set_site_transient_update_plugins" an old version of FrmAppHelper may be loaded on plugin update.
	 * This means that trying to access FrmAppHelper::get_plugins when upgrading from a Lite version before v5.5 results in a one-off error.
	 *
	 * @since 5.5.2
	 *
	 * @return array
	 */
	protected static function get_plugins() {
		if ( ! function_exists( 'get_plugins' ) ) {
			require_once ABSPATH . 'wp-admin/includes/plugin.php';
		}
		return get_plugins();
	}

	/**
	 * Check if a plugin is installed before showing an update for it
	 *
	 * @since 3.05
	 *
	 * @param string $plugin The folder/filename.php for a plugin.
	 *
	 * @return bool - True if installed
	 */
	protected static function is_installed( $plugin ) {
		$all_plugins = self::get_plugins();
		return isset( $all_plugins[ $plugin ] );
	}

	/**
	 * @since 3.04.03
	 *
	 * @param array $installed_addons
	 *
	 * @return array
	 */
	protected static function fill_update_addon_info( $installed_addons ) {
		$checked_licenses = array();
		$version_info     = array();

		foreach ( $installed_addons as $addon ) {
			if ( $addon->store_url !== 'https://formidableforms.com' ) {
				// Check if this is a third-party addon
				continue;
			}

			$new_license = $addon->license;

			if ( ! $new_license || in_array( $new_license, $checked_licenses, true ) ) {
				continue;
			}

			$checked_licenses[] = $new_license;
			$api                = new FrmFormApi( $new_license );

			if ( ! $version_info ) {
				$version_info = $api->get_api_info();
				continue;
			}

			$plugin = $api->get_addon_for_license( $addon, $version_info );

			if ( ! $plugin ) {
				continue;
			}

			$download_id = $plugin['id'] ?? 0;

			if ( ! $download_id || isset( $version_info[ $download_id ]['package'] ) ) {
				continue;
			}

			// If this addon is using its own license, get the update url
			$addon_info = $api->get_api_info();

			$version_info[ $download_id ] = $addon_info[ $download_id ];

			if ( isset( $addon_info['error'] ) ) {
				$version_info[ $download_id ]['error'] = array(
					'message' => $addon_info['error']['message'],
					'code'    => $addon_info['error']['code'],
				);
			}
		}//end foreach

		return $version_info;
	}

	/**
	 * Get the action link for an addon that isn't active.
	 *
	 * @since 3.06.03
	 *
	 * @param string $plugin The plugin slug.
	 *
	 * @return array
	 */
	public static function install_link( $plugin ) {
		$link  = array();
		$addon = self::get_addon( $plugin );

		if ( $addon ) {
			if ( $addon['status']['type'] === 'installed' && ! empty( $addon['activate_url'] ) ) {
				$link = array(
					'url'   => $addon['plugin'],
					'class' => 'frm-activate-addon',
				);
			} elseif ( ! empty( $addon['url'] ) ) {
				$link = array(
					'url'   => $addon['url'],
					'class' => 'frm-install-addon',
				);
			} elseif ( ! empty( $addon['categories'] ) ) {
				$link = array(
					'categories' => $addon['categories'],
				);
			}

			if ( $link ) {
				$link['status'] = $addon['status']['type'];
			}
		} elseif ( current_user_can( 'activate_plugins' ) && self::is_installed( 'formidable-' . $plugin . '/formidable-' . $plugin . '.php' ) ) {
			$link = array(
				'url'   => 'formidable-' . $plugin . '/formidable-' . $plugin . '.php',
				'class' => 'frm-activate-addon',
			);
		}//end if

		return $link;
	}

	/**
	 * Get the JSON-encoded install data for a plugin update.
	 *
	 * @since 6.29
	 *
	 * @param string $addon_slug The addon slug (e.g. 'pro', 'dates').
	 *
	 * @return string JSON-encoded install data, or empty string if no URL is available.
	 */
	public static function get_update_install_data( $addon_slug ) {
		$upgrading = self::install_link( $addon_slug );

		if ( isset( $upgrading['class'] ) && 'frm-install-addon' === $upgrading['class'] ) {
			return (string) json_encode( $upgrading );
		}

		if ( 'pro' === $addon_slug ) {
			$download_url = self::get_pro_download_url();
			$plugin_file  = 'formidable-pro/formidable-pro.php';
		} else {
			$addon_data   = self::get_addon( $addon_slug );
			$download_url = $addon_data && ! empty( $addon_data['url'] ) ? $addon_data['url'] : '';
			$plugin_file  = $addon_data && ! empty( $addon_data['plugin'] ) ? $addon_data['plugin'] : 'formidable-' . $addon_slug . '/formidable-' . $addon_slug . '.php';
		}

		if ( ! $download_url ) {
			$update_plugins = get_site_transient( 'update_plugins' );
			$plugin_update  = $update_plugins->response[ $plugin_file ] ?? null;
			$download_url   = $plugin_update && ! empty( $plugin_update->package ) ? $plugin_update->package : '';
		}

		return $download_url ? (string) json_encode(
			array(
				'url'   => $download_url,
				'class' => 'frm-install-addon',
			)
		) : '';
	}

	/**
	 * @since 4.09
	 *
	 * @param string $plugin The plugin slug.
	 *
	 * @return array|false
	 */
	public static function get_addon( $plugin ) {
		$addons = self::get_prepared_api_addons();

		foreach ( $addons as $addon ) {
			$slug = explode( '/', $addon['plugin'] );

			if ( $slug[0] === 'formidable-' . $plugin ) {
				return $addon;
			}
		}

		return false;
	}

	/**
	 * Get the API add-ons after prepare_addons(), reusing the prepared list within a request.
	 *
	 * Preparing the list checks the install and activation status of every add-on and builds
	 * its links, and get_addon() runs once per action icon and upgrade button on a page. The
	 * reuse is keyed on everything the prepared data depends on: the API list, the current user,
	 * and the installed and active plugins. So an add-on installed, activated or deactivated
	 * earlier in the same request is picked up on the next call instead of being masked.
	 *
	 * @since 7.2
	 *
	 * @return array
	 */
	private static function get_prepared_api_addons() {
		$addons = self::get_api_addons();
		$state  = array(
			'addons'  => $addons,
			'user'    => get_current_user_id(),
			'plugins' => array_keys( self::get_plugins() ),
			'active'  => get_option( 'active_plugins' ),
			'network' => is_multisite() ? get_site_option( 'active_sitewide_plugins' ) : array(),
		);

		if ( self::$prepared_addons && self::$prepared_addons['state'] === $state ) {
			return self::$prepared_addons['prepared'];
		}

		self::prepare_addons( $addons );

		self::$prepared_addons = array(
			'state'    => $state,
			'prepared' => $addons,
		);

		return $addons;
	}

	/**
	 * @since 4.09
	 *
	 * @return string
	 */
	protected static function get_license_type() {
		return self::get_api_addons()['error']['type'] ?? '';
	}

	/**
	 * @since 3.04.03
	 *
	 * @param array  $addons
	 * @param object $license The FrmAddon object.
	 *
	 * @return array
	 */
	public static function get_addon_for_license( $addons, $license ) {
		$download_id = $license->download_id;
		$plugin      = array();

		if ( ! $download_id && $addons ) {
			foreach ( $addons as $addon ) {
				if ( 0 === strcasecmp( $license->plugin_name, $addon['title'] ) ) {
					return $addon;
				}
			}
		} elseif ( isset( $addons[ $download_id ] ) ) {
			$plugin = $addons[ $download_id ];
		}

		return $plugin;
	}

	/**
	 * @param array $addons
	 *
	 * @return void
	 */
	protected static function prepare_addons( &$addons ) {
		// Reset categories to prevent count accumulation across multiple calls.
		self::$categories = array();

		$activate_url = '';

		if ( current_user_can( 'activate_plugins' ) ) {
			$activate_url = add_query_arg( array( 'action' => 'activate' ), admin_url( 'plugins.php' ) );
		}

		$loop_addons = $addons;

		foreach ( $loop_addons as $id => $addon ) {
			if ( is_numeric( $id ) ) {
				$slug      = str_replace( array( '-wordpress-plugin', '-wordpress' ), '', $addon['slug'] );
				$file_name = $addon['plugin'];
			} else {
				$slug      = $id;
				$base_file = $addon['file'] ?? 'formidable-' . $slug;
				$file_name = $base_file . '/' . $base_file . '.php';

				if ( ! isset( $addon['plugin'] ) ) {
					$addon['plugin'] = $file_name;
				}
			}

			self::override_addon_display( $addon, $slug );

			if ( FrmAddonsHelper::is_boost( $addon ) ) {
				$file_name       = self::get_boost_plugin_file( $addon, $file_name );
				$addon['plugin'] = $file_name;
			}

			$addon['installed'] = self::is_installed( $file_name );

			if ( 'highrise' === $slug && ! $addon['installed'] ) {
				unset( $addons[ $id ] );
				continue;
			}

			if ( $addon['installed'] && 'formidable-views/formidable-views.php' === $file_name ) {
				$active_views_version = self::get_active_views_version();

				if ( false !== $active_views_version && $slug !== $active_views_version ) {
					$addon['installed'] = false;
				}
			}

			$addon['activate_url'] = '';

			if ( $addon['installed'] && $activate_url && ! self::is_plugin_active( $file_name, $slug ) ) {
				$addon['activate_url'] = add_query_arg(
					array(
						'_wpnonce' => wp_create_nonce( 'activate-plugin_' . $file_name ),
						'plugin'   => $file_name,
					),
					$activate_url
				);
			}

			if ( ! isset( $addon['docs'] ) ) {
				$addon['docs'] = 'knowledgebase/formidable-' . $slug . '/';
			}
			self::prepare_addon_link( $addon['docs'] );

			if ( ! isset( $addon['link'] ) ) {
				$addon['link'] = 'downloads/' . $slug . '/';
			}

			self::prepare_addon_link( $addon['link'] );
			self::set_addon_status( $addon );
			self::set_categories( $addon );

			$addons[ $id ] = $addon;
		}//end foreach
	}

	/**
	 * Find the plugin file of an installed Boost.
	 *
	 * The plugin path the API sends for a Boost does not always match the folder
	 * it is installed in. When it does not, match the installed copy by its
	 * updater download id (active Boosts), then by its plugin name (inactive Boosts).
	 *
	 * @since 7.1
	 *
	 * @param array  $addon     The Boost data from the API.
	 * @param string $file_name The plugin file the API sends for the Boost.
	 *
	 * @return string The installed plugin file, or the API plugin file when the Boost is not installed.
	 */
	private static function get_boost_plugin_file( $addon, $file_name ) {
		if ( self::is_installed( $file_name ) ) {
			return $file_name;
		}

		if ( ! empty( $addon['id'] ) ) {
			foreach ( apply_filters( 'frm_installed_addons', array() ) as $installed_addon ) {
				if ( $installed_addon instanceof FrmAddon && $installed_addon->plugin_folder && (string) $installed_addon->download_id === (string) $addon['id'] ) {
					return $installed_addon->plugin_folder;
				}
			}
		}

		if ( empty( $addon['title'] ) ) {
			return $file_name;
		}

		$plugin_names = array( 'Formidable ' . $addon['title'], $addon['title'] );

		foreach ( self::get_plugins() as $plugin_file => $plugin_data ) {
			if ( in_array( $plugin_data['Name'] ?? '', $plugin_names, true ) ) {
				return $plugin_file;
			}
		}

		return $file_name;
	}

	/**
	 * @param string $file_name
	 * @param string $slug
	 *
	 * @return bool
	 */
	private static function is_plugin_active( $file_name, $slug ) {
		if ( 'formidable-views/formidable-views.php' === $file_name ) {
			return self::get_active_views_version() === $slug;
		}
		return is_plugin_active( $file_name );
	}

	/**
	 * @return false|string either 'visual-views' or 'views', false if one is not found.
	 */
	private static function get_active_views_version() {
		if ( ! is_callable( 'FrmViewsAppHelper::plugin_version' ) ) {
			return false;
		}

		return self::get_views_slug_for_version( FrmViewsAppHelper::plugin_version() );
	}

	/**
	 * Map a Views plugin version to its catalog product slug.
	 * Both Legacy Views and Visual Views ship in the same plugin file, so the version tells them apart.
	 *
	 * @since 7.3
	 *
	 * @param string $version The Views plugin version.
	 *
	 * @return string Either 'visual-views' or 'views'.
	 */
	public static function get_views_slug_for_version( $version ) {
		return version_compare( $version, '5.0', '>=' ) ? 'visual-views' : 'views';
	}

	/**
	 * @since 3.04.02
	 *
	 * @param string $link
	 *
	 * @return void
	 */
	protected static function prepare_addon_link( &$link ) {
		$site_url = 'https://formidableforms.com/';

		if ( ! str_starts_with( $link, 'http' ) ) {
			$link = $site_url . $link;
		}

		$link = FrmAppHelper::make_affiliate_url( $link );

		$utm  = array(
			'campaign' => 'addons',
		);
		$link = FrmAppHelper::maybe_add_missing_utm( $link, $utm );
	}

	/**
	 * Add the status to the addon array. Status options are:
	 * installed, active, not installed
	 *
	 * @since 3.04.02
	 *
	 * @param array $addon
	 *
	 * @return void
	 */
	protected static function set_addon_status( &$addon ) {
		if ( ! empty( $addon['built_in'] ) ) {
			$addon['status'] = array(
				'type'  => 'active',
				'label' => __( 'Active', 'formidable' ),
			);
		} elseif ( ! empty( $addon['activate_url'] ) ) {
			$addon['status'] = array(
				'type'  => 'installed',
				'label' => __( 'Installed', 'formidable' ),
			);
		} elseif ( $addon['installed'] ) {
			$addon['status'] = array(
				'type'  => 'active',
				'label' => __( 'Active', 'formidable' ),
			);
		} else {
			$addon['status'] = array(
				'type'  => 'not-installed',
				'label' => __( 'Not Installed', 'formidable' ),
			);
		}//end if
	}

	/**
	 * @since 5.5.2
	 *
	 * @param string $plugin
	 * @param string $redirect
	 * @param bool   $network_wide
	 * @param bool   $silent
	 *
	 * @return WP_Error|null Null on success, WP_Error on invalid file.
	 */
	protected static function activate_plugin( $plugin, $redirect = '', $network_wide = false, $silent = false ) {
		if ( ! function_exists( 'activate_plugin' ) ) {
			require_once ABSPATH . 'wp-admin/includes/plugin.php';
		}
		return activate_plugin( $plugin, $redirect, $network_wide, $silent );
	}

	/**
	 * Deactivate a specified plugin.
	 *
	 * @since 6.8
	 *
	 * @param string $plugin
	 * @param bool   $silent
	 *
	 * @return void
	 */
	protected static function deactivate_plugin( $plugin, $silent = false ) {
		if ( ! function_exists( 'deactivate_plugins' ) ) {
			require_once ABSPATH . 'wp-admin/includes/plugin.php';
		}
		deactivate_plugins( $plugin, $silent );
	}

	/**
	 * Uninstall a specified plugin.
	 *
	 * @since 6.8
	 *
	 * @param string $plugin
	 *
	 * @return true|WP_Error True on success, WP_Error on invalid file.
	 */
	protected static function uninstall_plugin( $plugin ) {
		if ( ! current_user_can( 'delete_plugins' ) ) {
			return new WP_Error( 'uninstall_failed', __( 'Current user cannot delete plugins.', 'formidable' ) );
		}

		if ( ! function_exists( 'delete_plugins' ) ) {
			require_once ABSPATH . 'wp-admin/includes/plugin.php';
		}

		self::deactivate_plugin( $plugin, true );
		$result = delete_plugins( array( $plugin ) );

		return is_wp_error( $result ) ? $result : true;
	}

	/**
	 * @since 5.0.10
	 *
	 * @return string
	 */
	protected static function get_current_plugin() {
		if ( ! self::$plugin ) {
			self::$plugin = FrmAppHelper::get_param( 'plugin', '', 'post', 'esc_url_raw' );
		}
		return self::$plugin;
	}

	/**
	 * @since 4.08
	 *
	 * @return mixed[]|null
	 */
	protected static function download_and_activate() {
		if ( is_admin() ) {
			FrmAppHelper::set_current_screen_and_hook_suffix();
		}

		self::maybe_show_cred_form();

		$installed = self::install_addon();

		if ( is_array( $installed ) && isset( $installed['message'] ) ) {
			return $installed;
		}

		$activated = self::handle_addon_action( $installed, 'activate' );

		// WordPress returns an error for stray output even though the plugin did activate.
		return is_array( $activated ) && ! is_plugin_active( $installed ) ? $activated : null;
	}

	/**
	 * @since 3.04.02
	 *
	 * @return void
	 */
	protected static function maybe_show_cred_form() {
		if ( ! function_exists( 'request_filesystem_credentials' ) ) {
			include_once ABSPATH . 'wp-admin/includes/file.php';
		}

		// Start output buffering to catch the filesystem form if credentials are needed.
		ob_start();

		$show_form = false;
		$method    = '';
		$url       = add_query_arg( array( 'page' => 'formidable-settings' ), admin_url( 'admin.php' ) );
		$url       = esc_url_raw( $url );
		$creds     = request_filesystem_credentials( $url, $method, false, false, null );

		if ( false === $creds ) {
			$show_form = true;
		} elseif ( ! WP_Filesystem( $creds ) ) {
			request_filesystem_credentials( $url, $method, true, false, null );
			$show_form = true;
		}

		if ( $show_form ) {
			$form     = ob_get_clean();
			$message  = __( 'Sorry, your site requires FTP authentication. Please download plugins from FormidableForms.com and install them manually.', 'formidable' );
			$response = array(
				'success' => false,
				'message' => $message,
				'form'    => $form,
			);
			wp_send_json( $response );
		}

		ob_end_clean();
	}

	/**
	 * Checks if an addon download url is allowed.
	 *
	 * @since 6.2
	 * @since 7.3 A zip in our bucket is only allowed when it is the current version in our API or update data.
	 *
	 * @param string $download_url
	 *
	 * @return bool
	 */
	public static function url_is_allowed( $download_url ) {
		return '' !== self::get_allowed_download_url( $download_url );
	}

	/**
	 * Get the URL to download in place of a requested add-on URL.
	 *
	 * A wordpress.org URL must exactly match one in the allowed list. Those URLs have no
	 * version, so they always download the current stable release. A zip in our bucket
	 * has the version in its file name, so it is only allowed when the same file is listed
	 * in the add-on API data or the plugin update data. The listed URL is returned, so the
	 * download uses the signed URL from our own data and not the one that was posted.
	 *
	 * @since 7.3
	 *
	 * @param string $download_url The requested download URL.
	 *
	 * @return string The URL to download, or an empty string if the download is not allowed.
	 */
	private static function get_allowed_download_url( $download_url ) {
		if ( ! is_string( $download_url ) || '' === $download_url ) {
			return '';
		}

		if ( in_array( $download_url, self::allowed_external_urls(), true ) ) {
			return $download_url;
		}

		if ( ! FrmAppHelper::validate_url_is_in_s3_bucket( $download_url, 'zip' ) ) {
			return '';
		}

		$requested_file = self::remove_query_from_url( $download_url );

		foreach ( self::get_current_download_urls() as $current_url ) {
			if ( self::remove_query_from_url( $current_url ) === $requested_file ) {
				return $current_url;
			}
		}

		return '';
	}

	/**
	 * Get the download URLs of the current Pro and add-on versions.
	 *
	 * These come from the add-on API data, for the saved license and any license sent
	 * with a Connect install, and from the packages in the update_plugins transient.
	 *
	 * @since 7.3
	 *
	 * @return string[]
	 */
	private static function get_current_download_urls() {
		$saved    = self::get_pro_license();
		$licenses = array_unique( array_filter( array( $saved, self::$connect_license ) ) );
		$apis     = array( new FrmFormApi() );

		foreach ( $licenses as $license ) {
			$apis[] = new FrmFormApi( $license );
		}

		$urls = array();

		foreach ( $apis as $api ) {
			$is_connect = self::$connect_license && self::$connect_license !== $saved && $api->get_license() === self::$connect_license;
			$addons     = $is_connect ? $api->get_connect_addons() : $api->get_api_info();

			foreach ( $addons as $addon ) {
				if ( is_array( $addon ) && ! empty( $addon['url'] ) && is_string( $addon['url'] ) ) {
					$urls[] = $addon['url'];
				}
			}
		}

		$update_plugins = get_site_transient( 'update_plugins' );

		if ( is_object( $update_plugins ) && ! empty( $update_plugins->response ) && is_array( $update_plugins->response ) ) {
			foreach ( $update_plugins->response as $plugin_update ) {
				if ( is_object( $plugin_update ) && ! empty( $plugin_update->package ) && is_string( $plugin_update->package ) ) {
					$urls[] = $plugin_update->package;
				}
			}
		}

		return array_unique( $urls );
	}

	/**
	 * Remove the query string and fragment from a URL, leaving the file it points to.
	 *
	 * @since 7.3
	 *
	 * @param string $url The URL.
	 *
	 * @return string
	 */
	private static function remove_query_from_url( $url ) {
		return strtok( strtok( $url, '?' ), '#' );
	}

	/**
	 * We do not need any extra credentials if we have gotten this far,
	 * so let's install the plugin.
	 *
	 * @since 3.04.02
	 *
	 * @return array|string
	 */
	protected static function install_addon() {
		require_once ABSPATH . 'wp-admin/includes/class-wp-upgrader.php';

		$download_url = self::get_allowed_download_url( self::get_current_plugin() );

		if ( ! $download_url ) {
			return array(
				'message' => 'Plugin URL is not valid',
				'success' => false,
			);
		}

		// Create the plugin upgrader with our custom skin.
		$installer = new Plugin_Upgrader( new FrmInstallerSkin() );
		$installer->install( $download_url, array( 'overwrite_package' => true ) );

		// Flush the cache and return the newly installed plugin basename.
		wp_cache_flush();

		$plugin = $installer->plugin_info();

		if ( ! $plugin ) {
			return array(
				'message' => 'Plugin was not installed. ' . $installer->result,
				'success' => false,
			);
		}

		return $plugin;
	}

	/**
	 * Handle the AJAX request to activate an add-on.
	 *
	 * @since 6.8
	 *
	 * @return void
	 */
	public static function ajax_activate_addon() {
		self::process_addon_action(
			function ( $plugin ) {
				return self::handle_addon_action( $plugin, 'activate' );
			},
			array( 'FrmAddonsController', 'get_addon_activation_response' )
		);
	}

	/**
	 * @since 3.04.02
	 *
	 * @param string $installed The plugin folder name with file name.
	 *
	 * @return void
	 */
	protected static function maybe_activate_addon( $installed ) {
		self::ajax_activate_addon();
	}

	/**
	 * Handle the AJAX request to deactivate an add-on.
	 *
	 * @since 6.8
	 *
	 * @return void
	 */
	public static function ajax_deactivate_addon() {
		self::process_addon_action(
			function ( $plugin ) {
				return self::handle_addon_action( $plugin, 'deactivate' );
			}
		);
	}

	/**
	 * Handle the AJAX request to uninstall an add-on.
	 *
	 * @since 6.8
	 *
	 * @return void
	 */
	public static function ajax_uninstall_addon() {
		self::process_addon_action(
			function ( $plugin ) {
				return self::handle_addon_action( $plugin, 'uninstall' );
			}
		);
	}

	/**
	 * Process a specific action (activate, deactivate, uninstall) on an add-on.
	 *
	 * @since 6.8
	 *
	 * @param callable      $action_callback The specific add-on action to be executed.
	 * @param callable|null $response_callback Optional. The response handling callback. Default null.
	 *
	 * @return void
	 */
	private static function process_addon_action( $action_callback, $response_callback = null ) {
		self::install_addon_permissions();
		FrmAppHelper::set_current_screen_and_hook_suffix();

		$plugin = FrmAppHelper::get_param( 'plugin', '', 'post', 'sanitize_text_field' );
		call_user_func( $action_callback, $plugin );

		if ( is_callable( $response_callback ) ) {
			wp_send_json_success( call_user_func( $response_callback ) );
			return;
		}

		wp_send_json_success();
	}

	/**
	 * Attempt to perform a specific action (activate, deactivate, uninstall) on an add-on.
	 *
	 * @since 6.8
	 *
	 * @param string $installed The plugin folder name with file name.
	 * @param string $action The action type ('activate', 'deactivate', 'uninstall').
	 *
	 * @return mixed[]|null
	 */
	protected static function handle_addon_action( $installed, $action ) {
		if ( ! $installed || ! $action ) {
			return null;
		}

		$result = null;
		switch ( $action ) {
			case 'activate':
				$result = self::activate_plugin( $installed );
				break;
			case 'deactivate':
				self::deactivate_plugin( $installed );
				break;
			case 'uninstall':
				$result = self::uninstall_plugin( $installed );
				break;
		}

		if ( is_wp_error( $result ) ) {
			// Ignore the invalid header message that shows with nested plugins.
			if ( $result->get_error_code() !== 'no_plugin_header' ) {
				if ( wp_doing_ajax() ) {
					wp_send_json_error( array( 'error' => $result->get_error_message() ) );
				}

				return array(
					'message' => $result->get_error_message(),
					'success' => false,
				);
			}
		}

		return $result;
	}

	/**
	 * @return array
	 */
	private static function get_addon_activation_response() {
		$activating_page = self::get_activating_page();
		$message         = $activating_page ? __( 'Your plugin has been activated. Would you like to save and reload the page now?', 'formidable' ) : __( 'Your plugin has been activated.', 'formidable' ); // phpcs:ignore SlevomatCodingStandard.Files.LineLength.LineTooLong

		return array(
			'message'       => $message,
			'saveAndReload' => $activating_page,
		);
	}

	/**
	 * Return a string that reflects the page from which the addon is being activated on,
	 * if it is from settings or form builder, otherwise return empty string.
	 *
	 * @return string
	 */
	private static function get_activating_page() {
		$referer = FrmAppHelper::get_server_value( 'HTTP_REFERER' );

		if ( str_contains( $referer, 'frm_action=settings' ) ) {
			return 'settings';
		}

		return str_contains( $referer, 'frm_action=edit' ) ? 'form_builder' : '';
	}

	/**
	 * Run security checks before installing
	 *
	 * @since 3.04.02
	 *
	 * @return void
	 */
	protected static function install_addon_permissions() {
		check_ajax_referer( 'frm_ajax', 'nonce' );

		if ( current_user_can( 'activate_plugins' ) && self::get_current_plugin() ) {
			return;
		}

		echo json_encode( true );
		wp_die();
	}

	/**
	 * @since 4.08
	 *
	 * @return string
	 */
	public static function connect_link() {
		$user_id = get_current_user_id();

		if ( ! self::user_can_connect_account( $user_id ) ) {
			return '';
		}

		$auth = get_option( 'frm_connect_token' );

		if ( ! $auth || self::connect_token_expired( self::CONNECT_TOKEN_LIFETIME / 2 ) || ! self::user_can_connect_account( (int) get_option( 'frm_connect_user' ) ) ) {
			$auth = hash( 'sha512', wp_generate_password( 64, true, true ) );
			update_option( 'frm_connect_token', $auth, false );
			update_option( 'frm_connect_user', $user_id, false );
			update_option( 'frm_connect_time', time(), false );
		}

		$page = FrmAppHelper::simple_get( 'page', 'sanitize_title', 'formidable-settings' );
		$link = 'https://formidableforms.com/api-connect/';
		$args = array(
			'v'       => 2,
			'siteurl' => FrmAppHelper::site_url(),
			'url'     => get_rest_url(),
			'inst'    => (int) FrmAppHelper::pro_is_included(),
			'return'  => $page,
			'token'   => $auth,
			'l'       => self::get_pro_license(),
		);

		return add_query_arg( $args, $link );
	}

	/**
	 * Check whether the saved Connect token is older than its lifetime.
	 *
	 * A token saved without a creation time (one from before it expired) counts as expired.
	 *
	 * @since 7.3
	 *
	 * @param int $min_time_left Seconds the token must have left to count as usable. Default 0.
	 *
	 * @return bool
	 */
	private static function connect_token_expired( $min_time_left = 0 ) {
		$created = (int) get_option( 'frm_connect_time' );
		return ! $created || time() - $created > self::CONNECT_TOKEN_LIFETIME - $min_time_left;
	}

	/**
	 * Remove the saved Connect token and the details stored with it.
	 *
	 * @since 7.3
	 *
	 * @return void
	 */
	public static function delete_connect_token() {
		delete_option( 'frm_connect_token' );
		delete_option( 'frm_connect_user' );
		delete_option( 'frm_connect_time' );
	}

	/**
	 * Check whether a user can authorize the account connection.
	 *
	 * @since 7.0
	 *
	 * @param int $user_id The user authorizing the account connection.
	 *
	 * @return bool
	 */
	private static function user_can_connect_account( $user_id ) {
		if ( ! $user_id || ! user_can( $user_id, 'activate_plugins' ) ) {
			return false;
		}

		return user_can( $user_id, 'install_plugins' ) || FrmAppHelper::pro_is_included() || self::is_installed( 'formidable-pro/formidable-pro.php' );
	}

	/**
	 * Check the auth value for install permission.
	 *
	 * The connect user is checked after the token, so only the token holder learns about them.
	 *
	 * @since 4.08
	 * @since x.x Returns a WP_Error naming the reason instead of false.
	 *
	 * @return true|WP_Error
	 */
	public static function can_install_addon_api() {
		// Verify params present (auth & download link).
		$post_auth = FrmAppHelper::get_param( 'token', '', 'request', 'sanitize_text_field' );
		$auth      = get_option( 'frm_connect_token' );

		if ( ! $post_auth || ! $auth ) {
			return self::connect_error( 'frm_connect_token_missing', __( 'There is no Connect token. Start Connect again from your site.', 'formidable' ) );
		}

		if ( self::connect_token_expired() ) {
			// Do not leave an expired token behind. The next Connect link makes a new one.
			self::delete_connect_token();
			return self::connect_error( 'frm_connect_token_expired', __( 'The Connect token expired. Start Connect again from your site.', 'formidable' ) );
		}

		if ( ! hash_equals( $auth, $post_auth ) ) {
			return self::connect_error( 'frm_connect_token_mismatch', __( 'The Connect token does not match. Start Connect again from your site.', 'formidable' ) );
		}

		// The external callback uses the permissions of the user who initiated the connection.
		if ( ! self::user_can_connect_account( (int) get_option( 'frm_connect_user' ) ) ) {
			return self::connect_error( 'frm_connect_no_permission', __( 'The user who started Connect cannot install plugins.', 'formidable' ) );
		}

		// The download link is not required if already installed.
		$is_installed = FrmAppHelper::pro_is_included() || self::is_installed( 'formidable-pro/formidable-pro.php' );

		if ( ! $is_installed && ! FrmAppHelper::get_param( 'file_url', '', 'request', 'sanitize_text_field' ) ) {
			return self::connect_error( 'frm_connect_file_missing', __( 'The plugin download was not found.', 'formidable' ) );
		}

		return true;
	}

	/**
	 * @since x.x
	 *
	 * @param string $code    The reason formidableforms.com reads.
	 * @param string $message The reason for a person.
	 *
	 * @return WP_Error
	 */
	private static function connect_error( $code, $message ) {
		return new WP_Error( $code, $message, array( 'status' => rest_authorization_required_code() ) );
	}

	/**
	 * Install and/or activate the add-on file.
	 *
	 * @since 4.08
	 *
	 * @return array
	 */
	public static function install_addon_api() {
		self::$plugin          = FrmAppHelper::get_param( 'file_url', '', 'request', 'esc_url_raw' );
		self::$connect_license = stripslashes( FrmAppHelper::get_param( 'key', '', 'request', 'sanitize_text_field' ) );
		$can_install_plugins   = user_can( (int) get_option( 'frm_connect_user' ), 'install_plugins' );

		// It's already installed and active.
		$active = self::activate_plugin( 'formidable-pro/formidable-pro.php', false, false, true );

		if ( is_wp_error( $active ) ) {
			if ( ! $can_install_plugins ) {
				return array(
					'success' => false,
					'message' => __( 'You do not have permission to install plugins.', 'formidable' ),
				);
			}

			$response = self::maybe_download_and_activate();

			if ( is_array( $response ) ) {
				// The download failed.
				return $response;
			}
		}

		// If empty license, save it now.
		if ( ! self::get_pro_license() && function_exists( 'load_formidable_pro' ) ) {
			load_formidable_pro();
			$license = stripslashes( FrmAppHelper::get_param( 'key', '', 'request', 'sanitize_text_field' ) );

			if ( ! $license ) {
				return array(
					'success' => false,
					'error'   => 'That site does not have a valid license key.',
				);
			}

			return self::finish_connect_install( FrmAddon::activate_license_for_plugin( $license, 'formidable_pro' ) );
		}

		return self::finish_connect_install();
	}

	/**
	 * Use up the Connect token once the install has succeeded, so a failed try can be sent again.
	 *
	 * @since x.x
	 *
	 * @param array $license_response The license activation response, if one was tried.
	 *
	 * @return array
	 */
	private static function finish_connect_install( $license_response = array() ) {
		$response = array(
			'success' => true,
		);

		if ( isset( $license_response['success'] ) && ! $license_response['success'] ) {
			if ( empty( $license_response['throttled'] ) || ! empty( $license_response['rejected'] ) ) {
				// Could not activate license.
				return $license_response;
			}

			// The plugin is installed. Only the license check has to wait.
			$response['message'] = __( 'The plugin is installed, but the license could not be checked yet. Please activate it in two minutes.', 'formidable' );
		}

		self::delete_connect_token();

		return $response;
	}

	/**
	 * @since 6.8.3
	 *
	 * @return array|true
	 */
	private static function maybe_download_and_activate() {
		if ( ! self::$plugin ) {
			return array(
				'success' => false,
				'message' => __( 'The plugin download was not found.', 'formidable' ),
			);
		}

		// Download plugin now.
		$response = self::download_and_activate();

		if ( is_array( $response ) && isset( $response['success'] ) ) {
			// The download failed.
			return $response;
		}

		return true;
	}

	/**
	 * Render a conditional action button for a specified plugin
	 *
	 * @since 4.09
	 *
	 * @param string       $plugin
	 * @param array|string $upgrade_link_args
	 *
	 * @return void
	 */
	public static function conditional_action_button( $plugin, $upgrade_link_args ) {
		if ( is_callable( 'FrmProAddonsController::conditional_action_button' ) ) {
			FrmProAddonsController::conditional_action_button( $plugin, $upgrade_link_args );
			return;
		}

		$addon        = self::get_addon( $plugin );
		$upgrade_link = FrmAppHelper::admin_upgrade_link( $upgrade_link_args );

		if ( ! is_array( $upgrade_link_args ) ) {
			// A string $upgrade_link_args is used for the utm-medium value when calling
			// FrmAppHelper::admin_upgrade_link above.
			// For self::addon_upgrade_link, we'll pass just an empty array with the link key (set below).
			$upgrade_link_args = array();
		}

		$upgrade_link_args['link'] = $upgrade_link;

		self::addon_upgrade_link( $addon, $upgrade_link_args );
	}

	/**
	 * Render a conditional action button for an add on
	 *
	 * @since 4.09.01
	 *
	 * @param array $atts {
	 *     Button attributes.
	 *
	 *     @type array $addon
	 *     @type false|string $license_type
	 *     @type string $plan_required
	 *     @type string $upgrade_link
	 * }
	 *
	 * @return void
	 */
	public static function show_conditional_action_button( $atts ) {
		if ( is_callable( 'FrmProAddonsController::show_conditional_action_button' ) ) {
			FrmProAddonsController::show_conditional_action_button( $atts );
			return;
		}

		self::addon_upgrade_link( $atts['addon'], $atts['upgrade_link'] );
	}

	/**
	 * @since 4.09.01
	 *
	 * @param array|false  $addon
	 * @param array|string $upgrade_link
	 *
	 * @return void
	 */
	public static function addon_upgrade_link( $addon, $upgrade_link ) {
		$atts         = is_array( $upgrade_link ) ? $upgrade_link : array();
		$upgrade_link = is_array( $upgrade_link ) ? $upgrade_link['link'] : $upgrade_link;
		$text         = ! empty( $atts['text'] ) ? $atts['text'] : __( 'Upgrade Now', 'formidable' );

		if ( $addon ) {
			$upgrade_link .= '&utm_content=' . $addon['slug'];
		}

		if ( $addon && FrmAddonsHelper::is_boost( $addon ) ) {
			$text         = ! empty( $atts['text'] ) ? $atts['text'] : __( 'Get Boost', 'formidable' );
			$upgrade_link = ! empty( $addon['buy_url'] ) ? $addon['buy_url'] : ( $addon['link'] ?? $upgrade_link );
			self::prepare_addon_link( $upgrade_link );
			$upgrade_link = add_query_arg( 'utm_content', $addon['slug'], $upgrade_link );
		} elseif ( $addon && isset( $addon['categories'] ) && in_array( 'Solution', $addon['categories'], true ) ) {
			// Solutions will go to a separate page.
			$upgrade_link = FrmAppHelper::admin_upgrade_link( 'addons', $addon['link'] );
		}

		$class = ! empty( $atts['class'] ) ? $atts['class'] : '';

		if ( ! str_contains( $class, 'frm-button' ) ) {
			$class .= ' frm-button-secondary frm-button-sm';
		}

		$button_class = $addon && FrmAddonsHelper::is_boost( $addon ) ? 'frm-boost-buy ' : 'install-now button ';
		// phpcs:disable Generic.WhiteSpace.ScopeIndent
		?>
		<a class="<?php echo esc_attr( $button_class . $class ); ?>" href="<?php echo esc_url( $upgrade_link ); ?>" target="_blank" rel="noopener" aria-label="<?php echo esc_attr( $text ); ?>"><?php // phpcs:ignore SlevomatCodingStandard.Files.LineLength.LineTooLong ?>
			<?php echo esc_html( $text ); ?>
		</a>
		<?php
		// phpcs:enable Generic.WhiteSpace.ScopeIndent
	}

	/**
	 * @since 3.04.02
	 *
	 * @return void
	 */
	public static function ajax_install_addon() {
		self::install_addon_permissions();

		$result = self::download_and_activate();

		if ( isset( $result['success'] ) && ! $result['success'] ) {
			echo json_encode( $result );
			wp_die();
		}

		echo json_encode( self::get_addon_activation_response() );
		wp_die();
	}

	/**
	 * Allowed URLs used for internal source of plugins installation.
	 *
	 * @since 6.3.1
	 *
	 * @return array
	 */
	private static function allowed_external_urls() {
		$allowed_url_list = array(
			'https://downloads.wordpress.org/plugin/formidable-gravity-forms-importer.zip',
			'https://downloads.wordpress.org/plugin/formidable-import-pirate-forms.zip',
			'https://downloads.wordpress.org/plugin/wp-mail-smtp.zip',
		);

		/**
		 * List of URLs used in plugin formidable internal installation.
		 *
		 * @since 6.3.1
		 *
		 * @param array $allowed_url_list List of URLs.
		 */
		$allowed_url_list = apply_filters( 'frm_allowed_external_urls', $allowed_url_list );

		if ( ! is_array( $allowed_url_list ) ) {
			_doing_it_wrong( __METHOD__, 'Only an array of URLs could be used within this filter.', '6.3.1' );
			return array();
		}

		return $allowed_url_list;
	}

	/**
	 * Gets required plan for an addon.
	 *
	 * @since 6.4.2
	 *
	 * @param int|string $addon_id
	 *
	 * @return string Empty string if no plan is required for active license.
	 */
	public static function get_addon_required_plan( $addon_id ) {
		$api    = new FrmFormApi();
		$addons = $api->get_api_info();

		if ( is_array( $addons ) && array_key_exists( $addon_id, $addons ) ) {
			$dates    = $addons[ $addon_id ];
			$requires = FrmFormsHelper::get_plan_required( $dates );
		}

		if ( ! isset( $requires ) || ! is_string( $requires ) ) {
			return '';
		}

		return $requires;
	}
}
