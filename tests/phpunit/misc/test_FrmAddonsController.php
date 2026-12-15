<?php

/**
 * @group addons
 *
 * @covers FrmAddonsController
 */
#[\PHPUnit\Framework\Attributes\Group( 'addons' )]
#[\PHPUnit\Framework\Attributes\CoversClass( FrmAddonsController::class )]
class test_FrmAddonsController extends FrmUnitTest {

	/**
	 * The Upgrade submenu link opens in a new tab on any admin page while Pro is not installed.
	 *
	 * @covers FrmAddonsController::open_upgrade_submenu_in_new_tab
	 *
	 * @return void
	 */
	public function test_open_upgrade_submenu_in_new_tab() {
		$previous_user = get_current_user_id();
		$admin         = $this->factory->user->create_and_get( array( 'role' => 'administrator' ) );
		$admin->add_cap( 'frm_view_forms' );
		wp_set_current_user( $admin->ID );
		add_filter( 'frm_pro_installed', '__return_false', 99 );

		try {
			ob_start();
			FrmAddonsController::open_upgrade_submenu_in_new_tab();
			$output = ob_get_clean();

			$this->assertStringContainsString( 'page=formidable-pro-upgrade', $output );
			$this->assertStringContainsString( '"_blank"', $output );
			$this->assertStringContainsString( '"noopener"', $output );

			add_filter( 'frm_pro_installed', '__return_true', 100 );
			ob_start();
			FrmAddonsController::open_upgrade_submenu_in_new_tab();
			$this->assertSame( '', ob_get_clean(), 'The script was printed while Pro is installed.' );
			remove_filter( 'frm_pro_installed', '__return_true', 100 );

			wp_set_current_user( $this->factory->user->create( array( 'role' => 'subscriber' ) ) );
			ob_start();
			FrmAddonsController::open_upgrade_submenu_in_new_tab();
			$this->assertSame( '', ob_get_clean(), 'The script was printed for a user without access to the menu.' );

			// An administrator without frm_view_forms (has activate_plugins only).
			wp_set_current_user( $this->factory->user->create( array( 'role' => 'administrator' ) ) );
			ob_start();
			FrmAddonsController::open_upgrade_submenu_in_new_tab();
			$this->assertSame( '', ob_get_clean(), 'The script was printed for a user without frm_view_forms.' );

			// An editor with frm_view_forms (lacks activate_plugins).
			$editor = $this->factory->user->create_and_get( array( 'role' => 'editor' ) );
			$editor->add_cap( 'frm_view_forms' );
			wp_set_current_user( $editor->ID );
			ob_start();
			FrmAddonsController::open_upgrade_submenu_in_new_tab();
			$this->assertSame( '', ob_get_clean(), 'The script was printed for a user without activate_plugins.' );
		} finally {
			remove_filter( 'frm_pro_installed', '__return_false', 99 );
			wp_set_current_user( $previous_user );
		}
	}

	public function test_url_is_allowed() {
		add_filter( 'frm_allowed_external_urls', '__return_empty_array' );
		$allowed_download_urls = $this->run_private_method( array( 'FrmAddonsController', 'allowed_external_urls' ) );
		$this->assertEmpty( $allowed_download_urls );

		remove_all_actions( 'frm_allowed_external_urls' );
		$allowed_download_urls = $this->run_private_method( array( 'FrmAddonsController', 'allowed_external_urls' ) );
		array_push( $allowed_download_urls, 'https://s3.amazonaws.com/fp.strategy11.com/releases/acf/formidable-acf-1.0.zip' );

		$disallowed_download_urls = array(
			'https://unsafeurl.com?empty_my_whole_wallet&something_to_bypass_this_check=https://downloads.wordpress.org/plugin',
			'https://downloads.wordpress.org/plugin/dangerous_script.py',
		);

		foreach ( $allowed_download_urls as $download_url ) {
			$allowed = FrmAddonsController::url_is_allowed( $download_url );
			$this->assertTrue( $allowed );
		}

		foreach ( $disallowed_download_urls as $download_url ) {
			$allowed = FrmAddonsController::url_is_allowed( $download_url );
			$this->assertFalse( $allowed );
		}
	}

	/**
	 * @covers FrmAddonsController::get_views_slug_for_version
	 */
	public function test_get_views_slug_for_version() {
		$this->assertSame( 'views', FrmAddonsController::get_views_slug_for_version( '4.9.2' ) );
		$this->assertSame( 'visual-views', FrmAddonsController::get_views_slug_for_version( '5.0' ) );
		$this->assertSame( 'visual-views', FrmAddonsController::get_views_slug_for_version( '5.6.1' ) );
	}

	/**
	 * The prepared add-on list is built once and reused by later get_addon() calls.
	 *
	 * @covers FrmAddonsController::get_addon
	 * @covers FrmAddonsController::get_prepared_api_addons
	 *
	 * @return void
	 */
	public function test_get_addon_reuses_the_prepared_list() {
		$prepared = 0;
		$count    = static function ( $affiliate ) use ( &$prepared ) {
			++$prepared;
			return $affiliate;
		};

		$this->with_api_addons(
			function () use ( &$prepared, $count ) {
				// prepare_addons() reads the affiliate id for every add-on link it builds.
				add_filter( 'frm_affiliate_id', $count );

				try {
					$this->assertSame( 'formidable-signature/signature.php', FrmAddonsController::get_addon( 'signature' )['plugin'] );
					$after_first = $prepared;
					$this->assertGreaterThan( 0, $after_first );

					$this->assertSame( 'formidable-api/formidable-api.php', FrmAddonsController::get_addon( 'api' )['plugin'] );
					$this->assertSame( 'formidable-signature/signature.php', FrmAddonsController::get_addon( 'signature' )['plugin'] );
					$this->assertFalse( FrmAddonsController::get_addon( 'missing' ) );
					$this->assertSame( $after_first, $prepared, 'The add-on list was prepared again on a later get_addon() call.' );
				} finally {
					remove_filter( 'frm_affiliate_id', $count );
				}
			}
		);
	}

	/**
	 * An add-on installed or activated earlier in the request is not reported with a stale status.
	 *
	 * @covers FrmAddonsController::get_addon
	 * @covers FrmAddonsController::get_prepared_api_addons
	 *
	 * @return void
	 */
	public function test_get_addon_picks_up_an_install_or_activation_in_the_same_request() {
		$this->set_user_by_role( 'administrator' );

		if ( is_multisite() ) {
			grant_super_admin( get_current_user_id() );
		}

		$plugin_file    = 'formidable-signature/signature.php';
		$cached_plugins = wp_cache_get( 'plugins', 'plugins' );
		// The test bootstrap pins active_plugins with a pre_option filter, so update_option() would not change it.
		$active_plugins = $GLOBALS['wp_tests_options']['active_plugins'];

		try {
			$this->with_api_addons(
				function () use ( $plugin_file ) {
					wp_cache_set( 'plugins', array( '' => array() ), 'plugins' );
					$this->assertSame( 'not-installed', FrmAddonsController::get_addon( 'signature' )['status']['type'] );

					// Installed but not active. Only the installed plugins change here.
					wp_cache_set( 'plugins', array( '' => array( $plugin_file => array( 'Name' => 'Formidable Signature' ) ) ), 'plugins' );
					$this->assertSame( 'installed', FrmAddonsController::get_addon( 'signature' )['status']['type'] );

					// Activated.
					$GLOBALS['wp_tests_options']['active_plugins'] = array( $plugin_file );
					$this->assertSame( 'active', FrmAddonsController::get_addon( 'signature' )['status']['type'] );
				}
			);
		} finally {
			wp_cache_set( 'plugins', $cached_plugins, 'plugins' );
			$GLOBALS['wp_tests_options']['active_plugins'] = $active_plugins;

			if ( is_multisite() ) {
				revoke_super_admin( get_current_user_id() );
			}
		}
	}

	/**
	 * A change of current user in the request rebuilds the activate link for the new user's capabilities.
	 *
	 * @covers FrmAddonsController::get_addon
	 * @covers FrmAddonsController::get_prepared_api_addons
	 *
	 * @return void
	 */
	public function test_get_addon_follows_a_change_of_current_user() {
		$plugin_file    = 'formidable-signature/signature.php';
		$cached_plugins = wp_cache_get( 'plugins', 'plugins' );
		$admin_id       = $this->set_user_by_role( 'administrator' );
		$subscriber_id  = self::factory()->user->create( array( 'role' => 'subscriber' ) );

		if ( is_multisite() ) {
			grant_super_admin( $admin_id );
		}

		try {
			$this->with_api_addons(
				function () use ( $plugin_file, $subscriber_id ) {
					// Installed but not active, so only a user who can activate plugins gets a link.
					wp_cache_set( 'plugins', array( '' => array( $plugin_file => array( 'Name' => 'Formidable Signature' ) ) ), 'plugins' );
					$this->assertNotEmpty( FrmAddonsController::get_addon( 'signature' )['activate_url'] );

					wp_set_current_user( $subscriber_id );
					$this->assertSame( '', FrmAddonsController::get_addon( 'signature' )['activate_url'], 'The administrator activate link was reused for a subscriber.' );
				}
			);
		} finally {
			wp_cache_set( 'plugins', $cached_plugins, 'plugins' );

			if ( is_multisite() ) {
				revoke_super_admin( $admin_id );
			}
		}
	}

	/**
	 * A network activation earlier in the request is picked up on the next get_addon() call.
	 *
	 * @covers FrmAddonsController::get_addon
	 * @covers FrmAddonsController::get_prepared_api_addons
	 *
	 * @return void
	 */
	public function test_get_addon_picks_up_a_network_activation_in_the_same_request() {
		if ( ! is_multisite() ) {
			$this->markTestSkipped( 'Network activation only exists on multisite. Run with WP_MULTISITE=1.' );
		}

		$plugin_file    = 'formidable-signature/signature.php';
		$cached_plugins = wp_cache_get( 'plugins', 'plugins' );
		$network_active = get_site_option( 'active_sitewide_plugins' );
		$admin_id       = $this->set_user_by_role( 'administrator' );
		grant_super_admin( $admin_id );

		try {
			$this->with_api_addons(
				function () use ( $plugin_file ) {
					wp_cache_set( 'plugins', array( '' => array( $plugin_file => array( 'Name' => 'Formidable Signature' ) ) ), 'plugins' );
					$this->assertSame( 'installed', FrmAddonsController::get_addon( 'signature' )['status']['type'] );

					// Network activated. The site's own active_plugins list does not change.
					update_site_option( 'active_sitewide_plugins', array( $plugin_file => time() ) );
					$this->assertSame( 'active', FrmAddonsController::get_addon( 'signature' )['status']['type'] );
				}
			);
		} finally {
			wp_cache_set( 'plugins', $cached_plugins, 'plugins' );
			update_site_option( 'active_sitewide_plugins', $network_active );
			revoke_super_admin( $admin_id );
		}
	}

	/**
	 * Boosts run on the Pro license, so they never get a license row or the Plugin Licenses tab.
	 *
	 * @covers FrmAddonsController::get_plugins_for_license_settings
	 *
	 * @return void
	 */
	public function test_get_plugins_for_license_settings_excludes_boosts() {
		$boost           = $this->make_installed_addon( 'Some Boost' );
		$boost->is_boost = true;
		$addon           = $this->make_installed_addon( 'Some Add-On' );
		$register        = static function ( $plugins ) use ( $boost, $addon ) {
			$plugins['some_boost']  = $boost;
			$plugins['some_add_on'] = $addon;
			return $plugins;
		};
		add_filter( 'frm_installed_addons', $register );

		try {
			$this->assertSame( array( 'some_add_on' => $addon ), FrmAddonsController::get_plugins_for_license_settings() );
		} finally {
			remove_filter( 'frm_installed_addons', $register );
		}
	}

	/**
	 * WP-Cron, WP-CLI and automatic updates rebuild the update_plugins transient outside of wp-admin.
	 *
	 * @covers FrmAddonsController::load_hooks
	 *
	 * @return void
	 */
	public function test_update_check_is_registered_outside_admin() {
		$this->assertFalse( is_admin(), 'This test needs a request outside of wp-admin.' );
		$this->assertSame( 10, has_filter( 'pre_set_site_transient_update_plugins', 'FrmAddonsController::check_update' ) );
	}

	/**
	 * A licensed update must reach the transient when it is rebuilt outside of wp-admin.
	 *
	 * @covers FrmAddonsController::check_update
	 *
	 * @return void
	 */
	public function test_update_is_added_when_the_transient_is_rebuilt_outside_admin() {
		$license_key      = 'fixture-license';
		$addon            = new stdClass();
		$addon->store_url = 'https://formidableforms.com';
		$addon->license   = $license_key;
		$register         = static function ( $plugins ) use ( $addon ) {
			$plugins['formidable_pro'] = $addon;
			return $plugins;
		};
		$feed             = array(
			'93790' => array(
				'title'       => 'Formidable Forms',
				'plugin'      => 'formidable/formidable.php',
				'new_version' => '999.0',
				'package'     => 'https://downloads.formidableforms.com/fixture.zip',
			),
		);
		$request          = static function () use ( $feed ) {
			return array(
				'response' => array( 'code' => 200 ),
				'body'     => wp_json_encode( $feed ),
				'headers'  => array(),
			);
		};
		$api              = new FrmFormApi( $license_key );
		$api->reset_cached();

		add_filter( 'frm_pro_installed', '__return_true' );
		add_filter( 'frm_installed_addons', $register );
		add_filter( 'pre_http_request', $request );

		try {
			set_site_transient( 'update_plugins', new stdClass() );
			$transient = get_site_transient( 'update_plugins' );
		} finally {
			remove_filter( 'frm_pro_installed', '__return_true' );
			remove_filter( 'frm_installed_addons', $register );
			remove_filter( 'pre_http_request', $request );
			$api->reset_cached();
			delete_site_transient( 'update_plugins' );
		}

		$this->assertFalse( is_admin() );
		$this->assertArrayHasKey( 'formidable/formidable.php', $transient->response ?? array(), 'The update should be in the transient.' );
		$this->assertSame( '999.0', $transient->response['formidable/formidable.php']->new_version );
	}

	/**
	 * Build a stand-in for an installed add-on that needs its own license.
	 *
	 * @param string $name The add-on name shown in the license settings.
	 *
	 * @return stdClass
	 */
	private function make_installed_addon( $name ) {
		$addon                    = new stdClass();
		$addon->plugin_name       = $name;
		$addon->is_parent_licence = false;
		$addon->needs_license     = true;
		$addon->is_boost          = false;
		return $addon;
	}

	/**
	 * Serve a fixed add-on list from the API for the length of the callback.
	 *
	 * @param callable $callback The assertions to run while the list is served.
	 *
	 * @return void
	 */
	private function with_api_addons( $callback ) {
		$feed = array(
			'1' => array(
				'title'   => 'Signature',
				'slug'    => 'signature',
				'plugin'  => 'formidable-signature/signature.php',
				'excerpt' => 'Add a signature.',
			),
			'2' => array(
				'title'   => 'Form Rest API',
				'slug'    => 'formidable-api',
				'plugin'  => 'formidable-api/formidable-api.php',
				'excerpt' => 'Send entries to other sites.',
			),
		);
		$api  = new FrmFormApi();
		$api->reset_cached();
		$this->reset_prepared_addons();

		$request = static function () use ( $feed ) {
			return array(
				'response' => array( 'code' => 200 ),
				'body'     => wp_json_encode( $feed ),
				'headers'  => array(),
			);
		};
		add_filter( 'pre_http_request', $request );

		try {
			$callback();
		} finally {
			remove_filter( 'pre_http_request', $request );
			$api->reset_cached();
			$this->reset_prepared_addons();
		}
	}

	/**
	 * Forget the add-on list prepared by an earlier call, so each test starts from the API list.
	 *
	 * @return void
	 */
	private function reset_prepared_addons() {
		if ( property_exists( 'FrmAddonsController', 'prepared_addons' ) ) {
			$this->set_private_property( 'FrmAddonsController', 'prepared_addons', array() );
		}
	}
}
