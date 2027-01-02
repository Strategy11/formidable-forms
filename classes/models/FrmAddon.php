<?php
if ( ! defined( 'ABSPATH' ) ) {
	die( 'You are not allowed to call this page directly.' );
}

/** @phpstan-consistent-constructor */
class FrmAddon {

	/**
	 * @var string
	 */
	public $store_url = 'https://formidableforms.com';

	/**
	 * @var int|string|null
	 */
	public $download_id;

	/**
	 * @var string|null
	 */
	public $plugin_file;

	/**
	 * @var string
	 */
	public $plugin_folder;

	/**
	 * @var string
	 */
	public $plugin_name;

	/**
	 * @var string
	 */
	public $plugin_slug;

	/**
	 * @var string
	 */
	public $option_name;

	/**
	 * @var string|null
	 */
	public $version;

	/**
	 * @var string
	 */
	public $author = 'Strategy11';

	/**
	 * @var bool
	 */
	public $is_parent_licence = false;

	/**
	 * Boosts are added to a customer account and run on the Pro license, so they never
	 * have a license key of their own. Set from the add-ons feed, or by the Boost itself.
	 *
	 * @since 7.2
	 *
	 * @var bool
	 */
	public $is_boost = false;

	/**
	 * @var bool
	 */
	public $needs_license = true;

	/**
	 * @var bool
	 */
	private $is_expired_addon = false;

	/**
	 * @var string|null
	 */
	public $license;

	/**
	 * Whether the license came from Pro rather than a key saved for this add-on.
	 *
	 * @since x.x
	 *
	 * @var bool
	 */
	private $uses_pro_license = false;

	/**
	 * @var bool
	 */
	protected $get_beta = false;

	/**
	 * @var array|null
	 */
	protected $save_status;

	/**
	 * Whether the last license request returned a decoded JSON response.
	 *
	 * @since 7.0
	 *
	 * @var bool
	 */
	private $license_response_is_json = false;

	/**
	 * This is used to decide whether the license checks should continue.
	 * The point is to avoid license issues when a site url changes.
	 *
	 * @since 6.8.3
	 *
	 * @var array
	 */
	private $save_response = array();

	/**
	 * This is used to flag other add ons not to send a request.
	 * We only want to send a single API request per page load.
	 *
	 * @since 6.8.3
	 *
	 * @var string
	 */
	private $transient_lock_key = 'frm_activate_request_lock';

	/**
	 * @since 6.8.3
	 *
	 * @var bool
	 */
	protected $should_clear_cache = true;

	/**
	 * Cached for the request, since every add-on asks for the same values.
	 *
	 * @since 6.35
	 *
	 * @var array<string,string>|null
	 */
	private static $lite_requirements;

	/**
	 * Add-ons that require more than Lite does, keyed by plugin slug.
	 *
	 * Nearly every add-on is plain PHP with no dependency of its own, so it runs anywhere Lite
	 * runs and Lite's own requirements describe it. The exceptions bundle a third party
	 * library, which sets a floor of its own. PDFs bundles Dompdf, which needs PHP 7.1.
	 *
	 * Values here are floors, never ceilings, so raising Lite's minimum still raises every
	 * add-on's. Keys match the names WordPress uses, requires and requires_php.
	 *
	 * @since 6.35
	 *
	 * @var array<string,array<string,string>>
	 */
	private static $addon_requirements = array(
		'pdfs' => array( 'requires_php' => '7.1' ),
	);

	public function __construct() {
		if ( ! $this->plugin_slug ) {
			$this->plugin_slug = preg_replace( '/[^a-zA-Z0-9_\s]/', '', str_replace( ' ', '_', strtolower( $this->plugin_name ) ) );
		}

		if ( ! $this->option_name ) {
			$this->option_name = 'edd_' . $this->plugin_slug . '_license_';
		}

		$this->plugin_folder = plugin_basename( $this->plugin_file );
		$this->license       = $this->get_license();

		add_filter( 'frm_installed_addons', array( &$this, 'insert_installed_addon' ) );
		$this->edd_plugin_updater();
	}

	/**
	 * @return void
	 */
	public static function load_hooks() {
		add_filter( 'frm_include_addon_page', '__return_true' );
		new static();
	}

	/**
	 * @param array $plugins
	 *
	 * @return array
	 */
	public function insert_installed_addon( $plugins ) {
		$plugins[ $this->plugin_slug ] = $this;
		return $plugins;
	}

	/**
	 * @param string $plugin_slug
	 *
	 * @return false|FrmAddon
	 */
	public static function get_addon( $plugin_slug ) {
		$plugins = apply_filters( 'frm_installed_addons', array() );
		return $plugins[ $plugin_slug ] ?? false;
	}

	/**
	 * @return void
	 */
	public function edd_plugin_updater() {
		$this->is_license_revoked();
		$license = $this->license;

		add_action( 'after_plugin_row_' . plugin_basename( $this->plugin_file ), array( $this, 'maybe_show_license_message' ), 10, 2 );

		$is_addon = 'formidable/formidable.php' !== $this->plugin_folder;

		if ( $is_addon ) {
			// Lite gets its tested and required versions from wordpress.org, add-ons have no
			// such source. Added before the license check, since a site without a license
			// still needs to know what its add-ons support.
			add_filter( 'site_transient_update_plugins', array( $this, 'add_version_requirements' ), 20 );
			add_filter( 'plugins_api', array( $this, 'add_requirements_to_plugin_info' ), 20, 3 );
		}

		if ( ! $license ) {
			return;
		}

		if ( $is_addon ) {
			add_filter( 'plugins_api', array( &$this, 'plugins_api_filter' ), 10, 3 );
		}

		add_filter( 'site_transient_update_plugins', array( &$this, 'clear_expired_download' ) );
	}

	/**
	 * Updates information on the "View version 6.15 details" page with custom data.
	 *
	 * @uses api_request()
	 *
	 * @param mixed       $_data
	 * @param string      $_action
	 * @param object|null $_args
	 *
	 * @return object Data.
	 */
	public function plugins_api_filter( $_data, $_action = '', $_args = null ) {
		if ( $_action !== 'plugin_information' ) {
			return $_data;
		}

		if ( empty( $_args->slug ) || ! $this->is_plugin_slug( $_args->slug ) ) {
			return $_data;
		}

		$item_id = $this->download_id;
		$addon   = array();

		if ( $item_id ) {
			$api = new FrmFormApi( $this->license );

			// Change log data is intentionally omitted from the cached API response
			// To help reduce the size of the autoloaded option, so it is requested separately.
			$addon = $api->get_addon_with_changelog( $item_id );

			if ( $addon ) {
				$_data = $addon;
			}
		}

		if ( ! $addon ) {
			$_data = array(
				'name'      => $this->plugin_name,
				'excerpt'   => '',
				'changelog' => 'See the full changelog at <a href="' . esc_url( $this->store_url . '/changelog/' ) . '"></a>',
				'banners'   => array(
					'high' => '',
					'low'  => 'https://ps.w.org/formidable/assets/banner-1544x500.png',
				),
			);
		}

		$_data['sections'] = array(
			'description' => $_data['excerpt'],
			'changelog'   => $_data['changelog'],
		);
		$_data['author']   = '<a href="' . esc_url( $this->store_url ) . '">' . esc_html( $this->author ) . '</a>';
		$_data['homepage'] = $this->store_url;

		return (object) $_data;
	}

	/**
	 * Checks if a requested plugin_information slug refers to this plugin.
	 *
	 * Either the plugin file name or the plugin folder may be used as an add-on's slug.
	 *
	 * @since 6.35
	 *
	 * @param string $slug The requested slug.
	 *
	 * @return bool
	 */
	private function is_plugin_slug( $slug ) {
		$file_slug   = basename( $this->plugin_file, '.php' );
		$folder_slug = str_replace( '/' . $file_slug . '.php', '', $this->plugin_folder );

		return $slug === $file_slug || $slug === $folder_slug;
	}

	/**
	 * Adds the versions this add-on supports to its update data.
	 *
	 * The API reports no tested or required versions, so anything reading the update transient
	 * has no way to tell whether an add-on has been tried with the WordPress release in use, or
	 * whether the site meets what the add-on needs.
	 *
	 * @since 6.35
	 *
	 * @param mixed $transient The update_plugins site transient.
	 *
	 * @return mixed
	 */
	public function add_version_requirements( $transient ) {
		if ( ! is_object( $transient ) ) {
			return $transient;
		}

		$requirements = $this->get_version_requirements();

		if ( ! $requirements ) {
			return $transient;
		}

		foreach ( array( 'response', 'no_update' ) as $group ) {
			$plugins = $transient->$group ?? false;

			if ( ! is_array( $plugins ) || empty( $plugins[ $this->plugin_folder ] ) ) {
				continue;
			}

			// The entries are objects, so this updates the transient in place.
			$plugin = $plugins[ $this->plugin_folder ];

			if ( ! is_object( $plugin ) ) {
				continue;
			}

			foreach ( $requirements as $key => $value ) {
				if ( empty( $plugin->$key ) ) {
					$plugin->$key = $value;
				}
			}
		}

		return $transient;
	}

	/**
	 * Adds the versions this add-on supports to its plugin information.
	 *
	 * This is where WordPress itself reads the values, for the "Compatible up to" and
	 * "Requires PHP" lines and the compatibility warnings in the plugin details modal. It is
	 * separate from plugins_api_filter because that filter is only added when a license is set.
	 *
	 * @since 6.35
	 *
	 * @param mixed       $data   Plugin information from an earlier filter, or false if none.
	 * @param string      $action The requested action.
	 * @param object|null $args   Arguments for the request, including the slug.
	 *
	 * @return mixed
	 */
	public function add_requirements_to_plugin_info( $data, $action = '', $args = null ) {
		if ( 'plugin_information' !== $action || empty( $args->slug ) || ! $this->is_plugin_slug( $args->slug ) ) {
			return $data;
		}

		$requirements = $this->get_version_requirements();

		if ( ! $requirements ) {
			return $data;
		}

		$is_object = is_object( $data ) && ! is_wp_error( $data );

		if ( ! $is_object && ! is_array( $data ) ) {
			return $data;
		}

		foreach ( $requirements as $key => $value ) {
			if ( ! $is_object ) {
				if ( empty( $data[ $key ] ) ) {
					$data[ $key ] = $value;
				}
				continue;
			}

			if ( empty( $data->$key ) ) {
				$data->$key = $value;
			}
		}

		return $data;
	}

	/**
	 * Gets the versions this add-on reports to WordPress.
	 *
	 * Lite's own values describe every add-on, apart from the few that bundle a library with a
	 * higher floor of its own.
	 *
	 * @since 6.35
	 *
	 * @return array<string,string> Keyed by the names WordPress uses, tested, requires and requires_php.
	 */
	public function get_version_requirements() {
		$requirements = self::get_lite_requirements();
		$addon        = self::$addon_requirements[ $this->plugin_slug ] ?? array();

		foreach ( $addon as $key => $version ) {
			$is_higher = empty( $requirements[ $key ] ) || version_compare( $version, $requirements[ $key ], '>' );

			if ( $is_higher ) {
				$requirements[ $key ] = $version;
			}
		}

		/**
		 * Filters the versions a single add-on reports to WordPress.
		 *
		 * @since 6.35
		 *
		 * @param array<string,string> $requirements Keyed by tested, requires and requires_php.
		 * @param string               $plugin_slug  The add-on's slug, for example pdfs.
		 */
		$requirements = apply_filters( 'frm_addon_version_requirements', $requirements, $this->plugin_slug );

		return is_array( $requirements ) ? array_filter( $requirements ) : array();
	}

	/**
	 * Gets the WordPress version the add-ons report as tested.
	 *
	 * @since 6.35
	 *
	 * @return string The tested version, or an empty string if the readme has none.
	 */
	public static function get_tested_wp_version() {
		return self::get_lite_requirements()['tested'];
	}

	/**
	 * Gets the versions Lite declares, which the add-ons report as their own.
	 *
	 * Read from Lite's readme, which is the same place wordpress.org reads them from, so the
	 * add-ons report what Lite reports without anything being added to the API.
	 *
	 * @since 6.35
	 *
	 * @return array<string,string> Keyed by tested, requires and requires_php. Values may be empty.
	 */
	public static function get_lite_requirements() {
		if ( null !== self::$lite_requirements ) {
			return self::$lite_requirements;
		}

		$headers = array(
			'tested'       => 'Tested up to',
			'requires'     => 'Requires at least',
			'requires_php' => 'Requires PHP',
		);

		$versions = array(
			'tested'       => '',
			'requires'     => '',
			'requires_php' => '',
		);

		$readme = FrmAppHelper::plugin_path() . '/readme.txt';

		if ( is_readable( $readme ) ) {
			$data = get_file_data( $readme, $headers );

			foreach ( $versions as $key => $version ) {
				$versions[ $key ] = isset( $data[ $key ] ) ? trim( $data[ $key ] ) : '';
			}
		}

		/**
		 * Filters the versions read from Lite's readme before the add-ons report them.
		 *
		 * @since 6.35
		 *
		 * @param array<string,string> $versions Keyed by tested, requires and requires_php.
		 */
		$versions = apply_filters( 'frm_lite_version_requirements', $versions );

		if ( ! is_array( $versions ) ) {
			$versions = array();
		}

		$versions['tested'] = self::expand_tested_branch( $versions['tested'] ?? '' );

		self::$lite_requirements = $versions;

		return self::$lite_requirements;
	}

	/**
	 * Expands a tested release branch to the release running on this site.
	 *
	 * A readme names a branch, like 7.0, while wordpress.org reports the newest release in
	 * that branch, like 7.0.4. The difference matters because WordPress compares the tested
	 * version to the current one exactly, so a site on 7.0.4 reading 7.0 is warned that the
	 * plugin is untested when it is not. Only versions within the tested branch are expanded,
	 * so a genuinely older tested version is still reported as older.
	 *
	 * @since 6.35
	 *
	 * @param string $tested The tested version from the readme.
	 *
	 * @return string
	 */
	private static function expand_tested_branch( $tested ) {
		if ( ! $tested ) {
			return $tested;
		}

		// Drop any pre-release suffix, since 7.1-RC4 is not a release to report as tested.
		$current = preg_replace( '/[^0-9.].*$/', '', get_bloginfo( 'version' ) );

		if ( self::get_version_branch( $current ) !== self::get_version_branch( $tested ) ) {
			return $tested;
		}

		return version_compare( $current, $tested, '>' ) ? $current : $tested;
	}

	/**
	 * Reduces a version to its major.minor release branch.
	 *
	 * @since 6.35
	 *
	 * @param string $version A WordPress version.
	 *
	 * @return string The branch, or an empty string if the version cannot be read.
	 */
	private static function get_version_branch( $version ) {
		if ( ! preg_match( '/^(\d+)\.(\d+)/', $version, $matches ) ) {
			return '';
		}

		return $matches[1] . '.' . $matches[2];
	}

	/**
	 * @return string
	 */
	public function get_license() {
		$license                = $this->maybe_get_pro_license();
		$this->uses_pro_license = (bool) $license;

		if ( $license ) {
			return $license;
		}

		if ( $this->is_boost ) {
			// A Boost the Pro license does not cover has no saved key to fall back on.
			return '';
		}

		$license = trim( get_option( $this->option_name . 'key' ) );

		return $license ? $license : $this->activate_defined_license();
	}

	/**
	 * @since 3.04.03
	 *
	 * @return false|string
	 */
	protected function maybe_get_pro_license() {
		// Prevent a loop if $this is the pro plugin
		$get_license = FrmLoadedProHelper::is_callable( 'FrmProAppHelper::get_updater' ) && $this->plugin_name !== 'Formidable Pro';

		if ( ! $get_license ) {
			return false;
		}

		$api = new FrmFormApi();
		$api->get_pro_updater();
		$license = $api->get_license();

		if ( ! $license ) {
			return false;
		}

		$this->get_api_info( $license );

		return $this->is_parent_licence ? $license : false;
	}

	/**
	 * Activate the license in wp-config.php
	 *
	 * @since 2.04
	 *
	 * @return string
	 */
	public function activate_defined_license() {
		$license = $this->get_defined_license();

		if ( $license && ! $this->is_active() && ! $this->checked_recently( '1 day' ) ) {
			$response = $this->activate_license( $license );

			// Drop the license only when the API reported on it. An unreachable API says
			// nothing, so the defined license is kept and checked again later.
			if ( ! $response['success'] && empty( $response['inconclusive'] ) ) {
				$license = '';
			}
		}

		return $license;
	}

	/**
	 * Check the wp-config.php for the license key
	 *
	 * @since 2.04
	 *
	 * @return false|string
	 */
	public function get_defined_license() {
		$constant_name = 'FRM_' . strtoupper( $this->plugin_slug ) . '_LICENSE';
		return defined( $constant_name ) ? constant( $constant_name ) : false;
	}

	/**
	 * @param string $license
	 *
	 * @return void
	 */
	public function set_license( $license ) {
		update_option( $this->option_name . 'key', $license );
	}

	/**
	 * @return mixed
	 */
	public function is_active() {
		return get_option( $this->option_name . 'active' );
	}

	/**
	 * @since 3.04.03
	 *
	 * @param array|string $error
	 *
	 * @return void
	 */
	public function maybe_clear_license( $error ) {
		if ( is_array( $error ) && $error['code'] === 'disabled' && $error['license'] === $this->license ) {
			$this->clear_license();
		}
	}

	/**
	 * @return void
	 */
	public function clear_license() {
		delete_option( $this->option_name . 'active' );
		delete_option( $this->option_name . 'key' );

		if ( ! $this->should_clear_cache ) {
			return;
		}

		delete_site_option( $this->transient_key() );
		delete_option( $this->transient_key() );
		$this->delete_cache();
		$this->should_clear_cache = true;
	}

	/**
	 * Don't save an invalid license.
	 *
	 * @since 6.8.3
	 * @since 7.0 Added the $is_conclusive param.
	 *
	 * @param bool|string $is_valid      If license activation was successful. May be a string 'valid'.
	 * @param bool        $is_conclusive Whether the API reported on the license. False when the
	 *                                   check could not reach a verdict, such as a connection
	 *                                   error, in which case the saved license is left alone.
	 *
	 * @return void
	 */
	protected function maybe_set_active( $is_valid, $is_conclusive = true ) {
		if ( ! $is_valid && ! $is_conclusive ) {
			// Nothing came back about this license, so don't discard what is saved.
			return;
		}

		update_option( $this->option_name . 'active', $is_valid );

		if ( $is_valid ) {
			$this->set_active( $is_valid );
			return;
		}

		// Don't save the license if it's invalid.
		$this->should_clear_cache = false;
		$this->clear_license();
		delete_option( $this->option_name . 'key' );
		$this->license = '';
	}

	/**
	 * @param bool|string $is_active Value may include 'valid'.
	 *
	 * @return void
	 */
	public function set_active( $is_active ) {
		$this->delete_cache();
		FrmAppHelper::save_combined_js();
		$this->update_pro_capabilities();
	}

	/**
	 * Updates roles capabilities after pro license is active.
	 *
	 * @since 5.0
	 *
	 * @return void
	 */
	protected function update_pro_capabilities() {
		global $wp_roles;

		if ( ! function_exists( 'get_editable_roles' ) ) {
			require_once ABSPATH . 'wp-admin/includes/user.php';
		}

		$caps     = FrmAppHelper::frm_capabilities( 'pro_only' );
		$roles    = get_editable_roles();
		$settings = new FrmSettings();

		foreach ( $caps as $cap => $cap_desc ) {
			$cap_roles = (array) ( $settings->$cap ?? 'administrator' );

			// Make sure administrators always have permissions.
			if ( ! in_array( 'administrator', $cap_roles, true ) ) {
				array_push( $cap_roles, 'administrator' );
			}

			foreach ( $roles as $role => $details ) {
				if ( in_array( $role, $cap_roles, true ) ) {
					$wp_roles->add_cap( $role, $cap );
				} else {
					$wp_roles->remove_cap( $role, $cap );
				}
			}
		}
	}

	/**
	 * @since 3.04.03
	 *
	 * @return void
	 */
	protected function delete_cache() {
		delete_transient( 'frm_api_licence' );

		// Cleanup option that has been removed.
		delete_option( $this->option_name . 'last_activate' );

		$api = new FrmFormApi( $this->license );
		$api->reset_cached();

		$api = new FrmFormTemplateApi( $this->license );
		$api->reset_cached();

		$api = new FrmApplicationApi( $this->license );
		$api->reset_cached();

		// The Sales API tries to pull API data in the constructor.
		// But we do not need sales data here.
		FrmSalesApi::prevent_new_sales_requests();

		$api = new FrmSalesApi();
		$api->reset_cached();

		FrmSalesApi::allow_new_sales_requests();

		$api = new FrmStyleApi();
		$api->reset_cached();
	}

	/**
	 * The Pro version includes the show_license_message function.
	 * We need an extra check before we allow it to show a message.
	 *
	 * @since 3.04.03
	 *
	 * @param string $file File path of the plugin.
	 * @param array  $plugin Plugin data.
	 *
	 * @return void
	 */
	public function maybe_show_license_message( $file, $plugin ) {
		if ( $this->is_expired_addon || isset( $plugin['package'] ) ) {
			// Let's not show a ton of duplicate messages
			return;
		}

		$this->show_license_message( $file, $plugin );
	}

	/**
	 * @param string $file File path of the plugin.
	 * @param array  $plugin Plugin data.
	 *
	 * @return void
	 */
	public function show_license_message( $file, $plugin ) {
		$message = '';

		if ( $this->license ) {
			$api    = new FrmFormApi( $this->license );
			$errors = $api->error_for_license();

			if ( $errors ) {
				$message = reset( $errors );
			}
		} else {
			/* translators: %1$s: Plugin name, %2$s: Start link HTML, %3$s: end link HTML */
			$message = sprintf( esc_html__( 'Your %1$s license key is missing. Please add it on the %2$slicenses page%3$s.', 'formidable' ), esc_html( $this->plugin_name ), '<a href="' . esc_url( admin_url( 'admin.php?page=formidable-settings' ) ) . '">', '</a>' ); // phpcs:ignore SlevomatCodingStandard.Files.LineLength.LineTooLong
		}

		if ( ! $message ) {
			return;
		}

		$wp_list_table = _get_list_table( 'WP_Plugins_List_Table' );
		$id            = sanitize_title( $plugin['Name'] ) . '-next';

		echo '<tr class="plugin-update-tr active" id="' . esc_attr( $id ) . '"><td colspan="' . esc_attr( $wp_list_table->get_column_count() ) . '" class="plugin-update colspanchange"><div class="update-message notice error inline notice-error notice-alt"><p>'; // phpcs:ignore SlevomatCodingStandard.Files.LineLength.LineTooLong
		FrmAppHelper::kses_echo( $message, 'a' );
		echo '<script type="text/javascript">var d = document.getElementById("' . esc_attr( $id ) . '").previousSibling;if ( d !== null ){ d.className = d.className + " update"; }</script>'; // phpcs:ignore SlevomatCodingStandard.Files.LineLength.LineTooLong
		echo '</p></div></td></tr>';
	}

	/**
	 * @param mixed $transient
	 *
	 * @return mixed
	 */
	public function clear_expired_download( $transient ) {
		if ( ! is_object( $transient ) ) {
			return $transient;
		}

		if ( $this->is_current_version( $transient ) ) {
			// Make sure it doesn't show there is an update if plugin is up-to-date.
			if ( isset( $transient->response[ $this->plugin_folder ] ) ) {
				unset( $transient->response[ $this->plugin_folder ] );
			}
		} elseif ( isset( $transient->response, $transient->response[ $this->plugin_folder ] ) ) {
			$this->prepare_update_details( $transient->response[ $this->plugin_folder ] );

			// If the transient has expired, clear the update and trigger it again
			if ( $transient->response[ $this->plugin_folder ] === false ) {
				if ( ! $this->has_been_cleared() ) {
					$this->cleared_plugins();
					$this->manually_queue_update();
				}
				unset( $transient->response[ $this->plugin_folder ] );
			}
		}

		return $transient;
	}

	/**
	 * Check if the plugin information is correct to allow an update
	 *
	 * @since 3.04.03
	 *
	 * @param object $transient The current plugin info saved for update.
	 *
	 * @return void
	 */
	private function prepare_update_details( &$transient ) {
		$version_info = $transient;
		$has_beta_url = ! empty( $version_info->beta );

		if ( $this->get_beta && ! $has_beta_url ) {
			$version_info = (object) $this->get_api_info( $this->license );
		}

		if ( empty( $version_info->new_version ) ) {
			return;
		}

		$this->clear_old_plugin_version( $version_info );

		if ( $version_info === false ) {
			// Was cleared with timeout.
			$transient = false;

			return;
		}

		$this->maybe_use_beta_url( $version_info );

		if ( version_compare( $version_info->new_version, $this->version, '>' ) ) {
			$transient = $version_info;
		}
	}

	/**
	 * Get the API info for this plugin
	 *
	 * @since 3.04.03
	 *
	 * @param string $license The license key.
	 *
	 * @return array The API info for the plugin.
	 */
	protected function get_api_info( $license ) {
		$api   = new FrmFormApi( $license );
		$addon = $api->get_addon_for_license( $this );

		if ( is_array( $addon ) && FrmAddonsHelper::is_boost( $addon ) ) {
			$this->is_boost = true;
		}

		// If there is no download url, this license does not apply to the addon
		if ( isset( $addon['package'] ) ) {
			$this->is_parent_licence = true;
		} elseif ( isset( $addon['error'] ) ) {
			// If the license is expired, we must assume all add-ons were packaged
			$this->is_parent_licence = true;
			$this->is_expired_addon  = true;
		}

		return $addon;
	}

	/**
	 * Make sure transients don't stick around on sites that
	 * don't save the transient expiration
	 *
	 * @since 2.05.05
	 *
	 * @param object $version_info The version info for the plugin.
	 *
	 * @return void
	 */
	private function clear_old_plugin_version( &$version_info ) {
		$timeout = ! empty( $version_info->timeout ) ? $version_info->timeout : 0;

		if ( ! $timeout || time() <= $timeout ) {
			return;
		}

		// Cache is expired.
		$version_info = false;
		$api          = new FrmFormApi( $this->license );
		$api->reset_cached();
	}

	/**
	 * The beta url is always included if the download has a beta.
	 * Check if the beta should be downloaded.
	 *
	 * @since 3.04.03
	 *
	 * @param object $version_info The version info for the plugin.
	 *
	 * @return void
	 */
	private function maybe_use_beta_url( &$version_info ) {
		if ( ! $this->get_beta || empty( $version_info->beta ) ) {
			return;
		}

		$version_info->new_version = $version_info->beta['version'];
		$version_info->package     = $version_info->beta['package'];

		if ( ! empty( $version_info->plugin ) ) {
			$version_info->plugin = $version_info->beta['plugin'];
		}
	}

	/**
	 * @param object $transient
	 *
	 * @return bool
	 */
	private function is_current_version( $transient ) {
		if ( empty( $transient->checked ) || ! isset( $transient->checked[ $this->plugin_folder ] ) ) {
			return false;
		}

		$response = empty( $transient->response );

		if ( $response ) {
			return true;
		}

		return isset( $transient->response ) && isset( $transient->response[ $this->plugin_folder ] ) && $transient->checked[ $this->plugin_folder ] === $transient->response[ $this->plugin_folder ]->new_version; // phpcs:ignore SlevomatCodingStandard.Files.LineLength.LineTooLong
	}

	/**
	 * @return bool
	 */
	private function has_been_cleared() {
		$last_cleared = get_option( 'frm_last_cleared' );
		return $last_cleared && $last_cleared > gmdate( 'Y-m-d H:i:s', strtotime( '-5 minutes' ) );
	}

	/**
	 * @return void
	 */
	private function cleared_plugins() {
		update_option( 'frm_last_cleared', gmdate( 'Y-m-d H:i:s' ) );
	}

	/**
	 * @return void
	 */
	private function is_license_revoked() {
		if ( ! $this->license || ! $this->plugin_slug || isset( $_POST['license'] ) ) { // phpcs:ignore WordPress.Security.NonceVerification.Missing
			return;
		}

		if ( $this->get_defined_license() ) {
			// Don't check if the license is defined in wp-config.php since we can't remove it.
			return;
		}

		if ( $this->uses_pro_license ) {
			// Pro checks its own license, and clearing this add-on would not remove it.
			return;
		}

		// Only check weekly.
		if ( $this->checked_recently( '7 days' ) || $this->is_running() ) {
			return;
		}

		$response = $this->get_license_status();

		if ( ! empty( $response['inconclusive'] ) ) {
			// The API did not report on this license, so there is nothing to act on. A
			// license that activated before stays in place until the API says otherwise.
			return;
		}

		if ( 'revoked' === $response['status'] || 'blocked' === $response['status'] || 'disabled' === $response['status'] || 'missing' === $response['status'] ) {
			$this->clear_license();
		}
	}

	/**
	 * Has this been checked too recently?
	 *
	 * @param string $time ie. '1 day'.
	 *
	 * @return bool True if the last check time was recent.
	 */
	private function checked_recently( $time ) {
		$last_checked = $this->last_checked();

		if ( ! $last_checked ) {
			return false;
		}

		$is_429 = isset( $last_checked['response_code'] ) && 429 === $last_checked['response_code'];

		// If the last check was a a rate limit error, adjust the check time.
		if ( $is_429 ) {
			// If the time is 2 minutes, do not adjust it so people
			// can still try to activate again in 2 minutes (and not 5).
			switch ( $time ) {
				case '7 days':
					// 7 days is used to check for license revocation.
					$time = '30 minutes';
					break;
				case '1 day':
					// 1 day is used for defined license constants.
					// The response won't change often, so we can check less frequently.
					$time = '2 hours';
					break;
			}
		}

		if ( empty( $last_checked['time'] ) ) {
			// If we do not have time, data is really old.
			return false;
		}

		$time_ago = gmdate( 'Y-m-d H:i:s', strtotime( '-' . $time ) );
		return $last_checked['time'] > $time_ago;
	}

	/**
	 * @since 6.8.3 Switched to an array to store extra response info.
	 *
	 * @return array
	 */
	private function last_checked() {
		$last_checked = is_multisite() ? get_site_option( $this->transient_key() ) : get_option( $this->transient_key() );

		if ( $last_checked && ! is_array( $last_checked ) ) {
			// Get string into array for existing values.
			$last_checked = array( 'time' => $last_checked );
		}

		return $last_checked ? $last_checked : array();
	}

	/**
	 * @since 6.30 Added the $is_valid param.
	 *
	 * @param bool $is_valid
	 *
	 * @return void
	 */
	private function update_last_checked( $is_valid ) {
		$this->save_response['time']     = gmdate( 'Y-m-d H:i:s' );
		$this->save_response['is_valid'] = $is_valid;

		if ( is_multisite() ) {
			update_site_option( $this->transient_key(), $this->save_response );
		} else {
			update_option( $this->transient_key(), $this->save_response );
		}
	}

	/**
	 * Use a new cache after the license is changed, or Formidable is updated.
	 *
	 * @return string
	 */
	private function transient_key() {
		return 'frm_' . md5( sanitize_key( $this->license . '_' . $this->plugin_slug ) );
	}

	/**
	 * @return void
	 */
	public static function activate() {
		FrmAppHelper::permission_check( 'frm_change_settings' );
		check_ajax_referer( 'frm_ajax', 'nonce' );

		$license = stripslashes( FrmAppHelper::get_param( 'license', '', 'post', 'sanitize_text_field' ) );

		if ( ! $license ) {
			wp_send_json(
				array(
					'message' => __( 'Oops! You forgot to enter your license number.', 'formidable' ),
					'success' => false,
				)
			);
		}

		$plugin_slug = FrmAppHelper::get_param( 'plugin', '', 'post', 'sanitize_text_field' );
		$response    = self::activate_license_for_plugin( $license, $plugin_slug );

		FrmInbox::clear_cache();

		wp_send_json( $response );
	}

	/**
	 * @since 4.08
	 *
	 * @param string $license     The license key.
	 * @param string $plugin_slug The plugin slug.
	 *
	 * @return array The response from the license activation.
	 */
	public static function activate_license_for_plugin( $license, $plugin_slug ) {
		$this_plugin = self::get_addon( $plugin_slug );
		return $this_plugin->activate_license( $license );
	}

	/**
	 * @param string $license The license key.
	 *
	 * @return array The response from the license activation.
	 */
	private function activate_license( $license ) {
		$previous_license = $this->license;
		$this->license    = $license;

		// Don't check the same license again within two minutes.
		if ( $this->checked_recently( '2 minutes' ) ) {
			// Read before the license is restored, since the last check is stored per license.
			$last_checked  = $this->last_checked();
			$this->license = $previous_license;

			return array(
				'message'      => __( 'Please wait two minutes before trying again.', 'formidable' ),
				'success'      => false,
				'inconclusive' => true,
				'throttled'    => true,
				'rejected'     => empty( $last_checked['is_valid'] ) && empty( $last_checked['inconclusive'] ),
			);
		}

		$response            = $this->get_license_status();
		$response['message'] = '';
		$response['success'] = false;

		$is_valid = false;

		if ( $response['inconclusive'] ) {
			$response['message'] = $response['status'] ? $response['status'] : __( 'You had an error communicating with the Formidable API.', 'formidable' );
			$this->license       = $previous_license;
		} else {
			$this->set_license( $license );
			$messages = $this->get_messages();

			if ( is_string( $response['status'] ) && isset( $messages[ $response['status'] ] ) ) {
				$response['message'] = $messages[ $response['status'] ];
			} else {
				$response['message'] = FrmAppHelper::kses( $response['status'], array( 'a' ) );
			}

			if ( 'valid' === $response['status'] ) {
				$is_valid            = 'valid';
				$response['success'] = true;
			}
		}

		$this->maybe_set_active( $is_valid, ! $response['inconclusive'] );

		// Record the check under the license now in place, even when the API gave no
		// verdict. Otherwise a defined license is retried, and refused, on the next page load.
		$this->update_last_checked( (bool) $is_valid );

		if ( $is_valid ) {
			// Setting the license active clears the license caches, so the new license details are available here.
			return $this->add_activation_response_data( $response );
		}

		return $response;
	}

	/**
	 * Add extra details to the response for a license that just activated.
	 * Pro overrides this to include the license type, so the license message
	 * can be updated without reloading the page.
	 *
	 * @since 7.0
	 *
	 * @param array $response The activation response.
	 *
	 * @return array
	 */
	protected function add_activation_response_data( $response ) {
		return $response;
	}

	/**
	 * @since 7.0 Added the inconclusive key, so a check that never reached the API
	 *            can be told apart from one where the API reported on the license.
	 *
	 * @return array
	 */
	private function get_license_status() {
		$this->set_running();

		$response = array(
			'status'       => '',
			'error'        => true,
			'inconclusive' => true,
		);

		if ( ! $this->license ) {
			$response['status']       = 'missing';
			$response['error']        = false;
			$response['inconclusive'] = false;
			return $response;
		}

		$is_valid = false;

		try {
			$license_data = $this->send_mothership_request( 'activate_license' );
			$status       = '';

			// $license_data['license'] will be a status such as "valid" or "invalid". A
			// string response is an error message rather than a license status.
			if ( is_array( $license_data ) ) {
				if ( ! empty( $license_data['license'] ) && is_string( $license_data['license'] ) ) {
					$status = $license_data['license'];
				}
			} elseif ( is_string( $license_data ) ) {
				$status = $license_data;
			}

			if ( $status ) {
				$response['status'] = $status;
			}

			if ( $status && $this->license_response_is_json && 429 !== (int) ( $this->save_status['response_code'] ?? 0 ) ) {
				$response['error']        = false;
				$response['inconclusive'] = false;
				$is_valid                 = 'valid' === $status;

				if ( in_array( $status, array( 'valid', 'invalid' ), true ) ) {
					$this->save_status['status'] = $status;
				}
			}
		} catch ( Exception $e ) {
			$response['status'] = $e->getMessage();
		}//end try

		// Kept with the check, so a retry can tell a refused license from an unanswered check.
		$this->save_response['inconclusive'] = $response['inconclusive'];
		$this->update_last_checked( $is_valid );
		$this->done_running();
		return $response;
	}

	/**
	 * @return array
	 */
	private function get_messages() {
		return array(
			'valid'               => __( 'Your license has been activated. Enjoy!', 'formidable' ),
			'invalid'             => __( 'That license key is invalid', 'formidable' ),
			'expired'             => __( 'That license is expired', 'formidable' ),
			'revoked'             => __( 'That license has been refunded', 'formidable' ),
			'no_activations_left' => __( 'That license has been used on too many sites', 'formidable' ),
			'invalid_item_id'     => __( 'Oops! That is the wrong license key for this plugin.', 'formidable' ),
			'missing'             => __( 'That license key is invalid', 'formidable' ),
		);
	}

	/**
	 * @since 4.03
	 *
	 * @return void
	 */
	public static function reset_cache() {
		FrmAppHelper::permission_check( 'frm_change_settings' );
		check_ajax_referer( 'frm_ajax', 'nonce' );

		$this_plugin = self::set_license_from_post();
		$this_plugin->delete_cache();

		$response = array(
			'success' => true,
			'message' => __( 'Cache cleared', 'formidable' ),
		);

		wp_send_json( $response );
	}

	/**
	 * @return void
	 */
	public static function deactivate() {
		FrmAppHelper::permission_check( 'frm_change_settings' );
		check_ajax_referer( 'frm_ajax', 'nonce' );

		$this_plugin = self::set_license_from_post();

		$response = array(
			'success' => false,
			'message' => '',
		);

		try {
			// $license_data->license will be either "deactivated" or "failed"
			$license_data = $this_plugin->send_mothership_request( 'deactivate_license' );

			if ( is_array( $license_data ) && 'deactivated' === $license_data['license'] ) {
				$response['success'] = true;
				$response['message'] = __( 'That license was removed successfully', 'formidable' );
			} else {
				$response['message'] = __( 'There was an error deactivating your license.', 'formidable' );
			}
		} catch ( Exception $e ) {
			$response['message'] = $e->getMessage();
		}

		$this_plugin->clear_license();
		FrmInbox::clear_cache();

		wp_send_json( $response );
	}

	/**
	 * @since 4.03
	 *
	 * @return FrmAddon
	 */
	private static function set_license_from_post() {
		$plugin_slug          = FrmAppHelper::get_param( 'plugin', '', 'post', 'sanitize_text_field' );
		$this_plugin          = self::get_addon( $plugin_slug );
		$this_plugin->license = $this_plugin->get_license();
		return $this_plugin;
	}

	/**
	 * @since 7.0 The return type covers the decoded body, which is an array when the
	 *            API answers with JSON, and an error message string otherwise.
	 *
	 * @param string $action The request to send, such as activate_license.
	 *
	 * @return array|string
	 */
	public function send_mothership_request( $action ) {
		$this->license_response_is_json = false;
		$api_params                     = array(
			'edd_action' => $action,
			'license'    => $this->license,
			'url'        => home_url(),
		);

		if ( is_numeric( $this->download_id ) ) {
			$api_params['item_id'] = absint( $this->download_id );
		} else {
			$api_params['item_name'] = rawurlencode( $this->plugin_name );
		}

		$arg_array = array(
			'body'       => $api_params,
			'timeout'    => 25,
			'user-agent' => $this->plugin_slug . '/' . $this->version . '; ' . get_bloginfo( 'url' ),
		);

		$resp                                 = wp_remote_post(
			$this->store_url . '?l=' . urlencode( base64_encode( $this->license ) ),
			$arg_array
		);
		$response_code                        = wp_remote_retrieve_response_code( $resp );
		$body                                 = wp_remote_retrieve_body( $resp );
		$this->save_status                    = array( 'response_code' => $response_code );
		$this->save_response['response_code'] = $response_code;

		$message = __( 'Your License Key was invalid', 'formidable' );

		if ( is_wp_error( $resp ) ) {
			$link = FrmAppHelper::admin_upgrade_link( 'api', 'knowledgebase/why-cant-i-activate-formidable-pro/' );
			/* translators: %1$s: Start link HTML, %2$s: End link HTML */
			$message  = sprintf( __( 'You had an error communicating with the Formidable API. %1$sClick here%2$s for more information.', 'formidable' ), '<a href="' . esc_url( $link ) . '" target="_blank">', '</a>' ); // phpcs:ignore SlevomatCodingStandard.Files.LineLength.LineTooLong
			$message .= ' ' . $resp->get_error_message();
		} elseif ( 'error' === $body || is_wp_error( $body ) ) {
			$message = __( 'You had an HTTP error connecting to the Formidable API', 'formidable' );
		} else {
			$json_res = json_decode( $body, true );

			if ( null !== $json_res ) {
				$this->license_response_is_json = true;
				$message                        = is_array( $json_res ) && isset( $json_res['error'] ) ? $json_res['error'] : $json_res;
			} elseif ( ! empty( $resp['response']['code'] ) ) {
				$resp['body'] = wp_strip_all_tags( $resp['body'] );

				$message = sprintf(
					/* translators: %1$s: Error code, %2$s: Error message */
					esc_html__( 'There was a %1$s error: %2$s', 'formidable' ),
					esc_html( $resp['response']['code'] ),
					$resp['response']['message'] . ' ' . $resp['body']
				);
			}
		}//end if

		return $message;
	}

	/**
	 * @return void
	 */
	public function manually_queue_update() {
		$updates               = new stdClass();
		$updates->last_checked = 0;
		$updates->response     = array();
		$updates->translations = array();
		$updates->no_update    = array();
		$updates->checked      = array();
		set_site_transient( 'update_plugins', $updates );
	}

	/**
	 * Set the transient key for the lock. It should be unique to the license.
	 *
	 * @since 6.8.3
	 *
	 * @return bool
	 */
	protected function lock_key() {
		return $this->transient_lock_key . '_' . $this->license;
	}

	/**
	 * Prevent multiple requests from running at the same time.
	 *
	 * @since 6.8.3
	 *
	 * @return bool
	 */
	protected function is_running() {
		return get_transient( $this->lock_key() );
	}

	/**
	 * @since 6.8.3
	 *
	 * @return void
	 */
	protected function set_running() {
		set_transient( $this->lock_key(), true, 2 * MINUTE_IN_SECONDS );
	}

	/**
	 * @since 6.8.3
	 *
	 * @return void
	 */
	protected function done_running() {
		delete_transient( $this->lock_key() );
	}
}
