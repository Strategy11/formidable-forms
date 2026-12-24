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

		$disallowed_download_urls = array(
			'https://unsafeurl.com?empty_my_whole_wallet&something_to_bypass_this_check=https://downloads.wordpress.org/plugin',
			'https://downloads.wordpress.org/plugin/dangerous_script.py',
			// A wordpress.org URL with a version downloads that older release, so only the URL without a version is allowed.
			'https://downloads.wordpress.org/plugin/wp-mail-smtp.4.0.0.zip',
			'https://downloads.wordpress.org/plugin/formidable-gravity-forms-importer.1.0.zip',
			'https://downloads.wordpress.org/plugin/wp-mail-smtp.zip?version=4.0.0',
		);

		foreach ( $allowed_download_urls as $download_url ) {
			$allowed = FrmAddonsController::url_is_allowed( $download_url );
			$this->assertTrue( $allowed );
		}

		foreach ( $disallowed_download_urls as $download_url ) {
			$allowed = FrmAddonsController::url_is_allowed( $download_url );
			$this->assertFalse( $allowed, $download_url . ' should not be allowed.' );
		}
	}

	/**
	 * A zip in our bucket is only allowed when it is the current version listed in the API data,
	 * and the listed URL is the one downloaded.
	 *
	 * @covers FrmAddonsController::url_is_allowed
	 * @covers FrmAddonsController::get_allowed_download_url
	 *
	 * @return void
	 */
	public function test_only_the_current_version_in_the_api_data_is_allowed() {
		$listed_url = 'https://s3.amazonaws.com/fp.strategy11.com/releases/acf/formidable-acf-1.0.4.zip?X-Amz-Expires=21600&X-Amz-Signature=listed';
		$api        = $this->set_api_download_urls( '', array( $listed_url ) );

		try {
			$this->assertTrue( FrmAddonsController::url_is_allowed( $listed_url ) );

			// The page may hold a URL signed before the API data was refreshed. The file is the same, so the listed URL is used.
			$this->assertSame(
				$listed_url,
				$this->run_private_method(
					array( 'FrmAddonsController', 'get_allowed_download_url' ),
					array( 'https://s3.amazonaws.com/fp.strategy11.com/releases/acf/formidable-acf-1.0.4.zip?X-Amz-Signature=older' )
				)
			);

			$disallowed_download_urls = array(
				// An older version, which is still in the bucket.
				'https://s3.amazonaws.com/fp.strategy11.com/releases/acf/formidable-acf-1.0.zip',
				'https://s3.amazonaws.com/fp.strategy11.com/releases/acf/formidable-acf-1.0.zip?X-Amz-Signature=listed',
				// An add-on that is not in the API data.
				'https://s3.amazonaws.com/fp.strategy11.com/releases/other/formidable-other-1.0.zip',
				// The listed file, but outside our bucket.
				'https://example.com/fp.strategy11.com/releases/acf/formidable-acf-1.0.4.zip',
				'',
			);

			foreach ( $disallowed_download_urls as $download_url ) {
				$this->assertFalse( FrmAddonsController::url_is_allowed( $download_url ), $download_url . ' should not be allowed.' );
			}
		} finally {
			$api->reset_cached();
		}
	}

	/**
	 * @covers FrmAddonsController::install_addon
	 */
	public function test_installer_receives_the_listed_signature() {
		$base     = 'https://s3.amazonaws.com/fp.strategy11.com/releases/acf/formidable-acf-1.0.4.zip?X-Amz-Signature=';
		$api      = $this->set_api_download_urls( '', array( $base . 'listed' ) );
		$previous = $this->get_private_property( 'FrmAddonsController', 'plugin' );
		$stop     = new RuntimeException( 'Stop before downloading.' );
		$capture  = function ( $reply, $package ) use ( $base, $stop ) {
			$this->assertSame( $base . 'listed', $package, 'The installer should use the current signature.' );
			throw $stop;
		};

		add_filter( 'upgrader_pre_download', $capture, 10, 2 );

		try {
			$this->set_private_property( 'FrmAddonsController', 'plugin', $base . 'posted' );
			$this->run_private_method( array( 'FrmAddonsController', 'install_addon' ) );
			$this->fail( 'The installer should attempt a download.' );
		} catch ( RuntimeException $exception ) {
			$this->assertSame( $stop, $exception, 'The download should stop at the filter.' );
		} finally {
			remove_filter( 'upgrader_pre_download', $capture, 10 );
			$this->set_private_property( 'FrmAddonsController', 'plugin', $previous );
			$api->reset_cached();
		}
	}

	/**
	 * @covers FrmFormApi::get_connect_addons
	 */
	public function test_connect_lookup_does_not_store_a_license_option() {
		$api          = new FrmFormApi( 'TEST-ONE-TIME-KEY' );
		$previous_key = $this->get_private_property( 'FrmAddonsController', 'connect_license' );
		$base         = $this->set_api_download_urls( '', array() );
		$url          = 'https://s3.amazonaws.com/fp.strategy11.com/releases/acf/formidable-acf-1.0.4.zip';
		$request      = static function () use ( $url ) {
			return array(
				'response' => array( 'code' => 200 ),
				'body'     => wp_json_encode( array( array( 'url' => $url ) ) ),
			);
		};
		add_filter( 'pre_http_request', $request );

		try {
			$this->set_private_property( 'FrmAddonsController', 'connect_license', 'TEST-ONE-TIME-KEY' );
			$this->assertTrue( FrmAddonsController::url_is_allowed( $url ), 'The Connect feed should supply the package.' );
			$this->assertFalse( get_site_option( $api->get_cache_key() ), 'A temporary key should leave no cache option.' );
		} finally {
			remove_filter( 'pre_http_request', $request );
			$this->set_private_property( 'FrmAddonsController', 'connect_license', $previous_key );
			$base->reset_cached();
		}
	}

	/**
	 * A package in the update_plugins transient is the current version WordPress would update to, so it is allowed.
	 *
	 * @covers FrmAddonsController::get_current_download_urls
	 *
	 * @return void
	 */
	public function test_update_package_is_allowed() {
		$package  = 'https://s3.amazonaws.com/fp.strategy11.com/releases/dates/formidable-dates-3.0.zip?X-Amz-Signature=update';
		$api      = $this->set_api_download_urls( '', array() );
		$previous = get_site_transient( 'update_plugins' );
		$updates  = new stdClass();

		$updates->response = array(
			'formidable-dates/formidable-dates.php' => (object) array( 'package' => $package ),
		);
		set_site_transient( 'update_plugins', $updates );

		try {
			$this->assertTrue( FrmAddonsController::url_is_allowed( $package ) );
			$this->assertFalse( FrmAddonsController::url_is_allowed( 'https://s3.amazonaws.com/fp.strategy11.com/releases/dates/formidable-dates-2.0.zip' ) );
		} finally {
			set_site_transient( 'update_plugins', $previous );
			$api->reset_cached();
		}
	}

	/**
	 * A Connect install sends the license before it is saved, and the Pro download is looked up with it.
	 *
	 * @covers FrmAddonsController::get_current_download_urls
	 *
	 * @return void
	 */
	public function test_connect_license_is_used_to_find_the_pro_download() {
		$pro_url      = 'https://s3.amazonaws.com/fp.strategy11.com/releases/formidable-pro/formidable-pro-7.2.zip?X-Amz-Signature=pro';
		$unlicensed   = $this->set_api_download_urls( '', array() );
		$licensed     = $this->set_api_download_urls( 'TEST-CONNECT-LICENSE', array( $pro_url ) );
		$previous_key = $this->get_private_property( 'FrmAddonsController', 'connect_license' );

		try {
			$this->assertFalse( FrmAddonsController::url_is_allowed( $pro_url ) );

			$this->set_private_property( 'FrmAddonsController', 'connect_license', 'TEST-CONNECT-LICENSE' );
			$this->assertTrue( FrmAddonsController::url_is_allowed( $pro_url ) );
		} finally {
			$this->set_private_property( 'FrmAddonsController', 'connect_license', $previous_key );
			$unlicensed->reset_cached();
			$licensed->reset_cached();
		}
	}

	/**
	 * Save add-on API data that lists the given download URLs.
	 *
	 * @param string   $license The license the data is cached for. Empty for the data without a license.
	 * @param string[] $urls    The download URLs to list.
	 *
	 * @return FrmFormApi The API whose cache was set, to reset after the test.
	 */
	private function set_api_download_urls( $license, $urls ) {
		$api    = new FrmFormApi( $license );
		$addons = array();

		foreach ( $urls as $index => $url ) {
			$addons[ 1000 + $index ] = array(
				'title'   => 'Test add-on ' . $index,
				'url'     => $url,
				'version' => '1.0',
			);
		}

		update_option(
			$api->get_cache_key(),
			array(
				'timeout' => time() + HOUR_IN_SECONDS,
				'value'   => wp_json_encode( $addons ),
				'version' => FrmAppHelper::plugin_version(),
			),
			false
		);

		return $api;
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
	 * A Connect link made within the hour keeps the saved token, and an older one gets a new token.
	 *
	 * @covers FrmAddonsController::connect_link
	 *
	 * @return void
	 */
	public function test_connect_link_replaces_a_token_that_expired() {
		$this->set_connect_admin();
		FrmAddonsController::delete_connect_token();

		try {
			$first = $this->get_connect_token_from_link();
			$this->assertSame( 128, strlen( $first ), 'The token was not made.' );
			$this->assertEqualsWithDelta( time(), (int) get_option( 'frm_connect_time' ), 5, 'The token needs a creation time.' );
			$this->assertSame( $first, $this->get_connect_token_from_link(), 'A token under an hour old should be reused.' );

			update_option( 'frm_connect_time', time() - HOUR_IN_SECONDS - 5, false );
			$second = $this->get_connect_token_from_link();

			$this->assertNotSame( $first, $second, 'A token over an hour old should be replaced.' );
			$this->assertSame( $second, get_option( 'frm_connect_token' ) );
			$this->assertEqualsWithDelta( time(), (int) get_option( 'frm_connect_time' ), 5 );
		} finally {
			FrmAddonsController::delete_connect_token();
		}
	}

	/**
	 * A Connect link with less than half the token lifetime left gets a new token, but the install check still accepts the old one.
	 *
	 * @covers FrmAddonsController::connect_link
	 * @covers FrmAddonsController::can_install_addon_api
	 *
	 * @return void
	 */
	public function test_connect_link_replaces_a_token_that_is_nearly_expired() {
		$this->set_connect_admin();
		FrmAddonsController::delete_connect_token();

		try {
			$first = $this->get_connect_token_from_link();

			update_option( 'frm_connect_time', time() - HOUR_IN_SECONDS / 2 + 60, false );
			$this->assertSame( $first, $this->get_connect_token_from_link(), 'A token with more than half its life left should be reused.' );

			update_option( 'frm_connect_time', time() - HOUR_IN_SECONDS + 10, false );
			$this->assertTrue( $this->can_install_with_token( $first ), 'The install check still allows the full hour.' );
			$this->assertSame( $first, get_option( 'frm_connect_token' ) );

			$second = $this->get_connect_token_from_link();
			$this->assertNotSame( $first, $second, 'A token with 10 seconds left should be replaced when the link is shown.' );
		} finally {
			FrmAddonsController::delete_connect_token();
		}
	}

	/**
	 * A token saved before tokens had a creation time cannot be used, and a Connect link replaces it.
	 *
	 * @covers FrmAddonsController::can_install_addon_api
	 * @covers FrmAddonsController::connect_link
	 *
	 * @return void
	 */
	public function test_token_without_a_creation_time_is_not_accepted() {
		$admin = $this->set_connect_admin();
		FrmAddonsController::delete_connect_token();
		update_option( 'frm_connect_token', 'legacy-token', false );
		update_option( 'frm_connect_user', $admin->ID, false );

		try {
			$this->assertSame( 'frm_connect_token_expired', $this->get_refusal_code( 'legacy-token' ) );
			$this->assertFalse( get_option( 'frm_connect_token' ), 'The stale token should be deleted.' );

			update_option( 'frm_connect_token', 'legacy-token', false );
			update_option( 'frm_connect_user', $admin->ID, false );
			$this->assertNotSame( 'legacy-token', $this->get_connect_token_from_link() );
		} finally {
			FrmAddonsController::delete_connect_token();
		}
	}

	/**
	 * The REST permission check accepts the token for an hour and not after.
	 *
	 * @covers FrmAddonsController::can_install_addon_api
	 *
	 * @return void
	 */
	public function test_token_is_only_accepted_for_an_hour() {
		$this->set_connect_admin();
		FrmAddonsController::delete_connect_token();

		try {
			$token = $this->get_connect_token_from_link();

			$this->assertSame( 'frm_connect_token_mismatch', $this->get_refusal_code( 'not-the-token' ) );
			$this->assertTrue( $this->can_install_with_token( $token ), 'A new token was refused.' );

			update_option( 'frm_connect_time', time() - HOUR_IN_SECONDS + 60, false );
			$this->assertTrue( $this->can_install_with_token( $token ), 'A token with time left was refused.' );

			update_option( 'frm_connect_time', time() - HOUR_IN_SECONDS - 5, false );
			$this->assertSame( 'frm_connect_token_expired', $this->get_refusal_code( $token ), 'An expired token was accepted.' );
			$this->assertFalse( get_option( 'frm_connect_token' ), 'The expired token should be deleted.' );
			$this->assertFalse( get_option( 'frm_connect_user' ) );
			$this->assertFalse( get_option( 'frm_connect_time' ) );
		} finally {
			FrmAddonsController::delete_connect_token();
		}
	}

	/**
	 * A refused push names its reason, and only the token holder learns about the connect user.
	 *
	 * @covers FrmAddonsController::can_install_addon_api
	 *
	 * @return void
	 */
	public function test_a_refused_install_says_why() {
		$this->set_connect_admin();
		FrmAddonsController::delete_connect_token();

		try {
			$this->assertSame( 'frm_connect_token_missing', $this->get_refusal_code( 'any-token' ), 'No token is saved.' );

			$token = $this->get_connect_token_from_link();
			$this->assertSame( 'frm_connect_token_missing', $this->get_refusal_code( '' ), 'No token was sent.' );

			update_option( 'frm_connect_user', $this->factory->user->create( array( 'role' => 'subscriber' ) ), false );
			$this->assertSame( 'frm_connect_no_permission', $this->get_refusal_code( $token ) );
			$this->assertSame( 'frm_connect_token_mismatch', $this->get_refusal_code( 'not-the-token' ) );
		} finally {
			FrmAddonsController::delete_connect_token();
		}
	}

	/**
	 * A failed install leaves the token, so the push can be sent again.
	 *
	 * @covers FrmAddonsController::install_addon_api
	 *
	 * @return void
	 */
	public function test_a_failed_install_keeps_the_token() {
		$this->set_connect_admin();
		FrmAddonsController::delete_connect_token();

		try {
			$token    = $this->get_connect_token_from_link();
			$response = FrmAddonsController::install_addon_api();

			$this->assertFalse( $response['success'], 'There is no plugin to download.' );
			$this->assertSame( $token, get_option( 'frm_connect_token' ) );
		} finally {
			FrmAddonsController::delete_connect_token();
		}
	}

	/**
	 * A throttled license check does not fail a finished install, and other license errors do.
	 *
	 * @covers FrmAddonsController::finish_connect_install
	 *
	 * @return void
	 */
	public function test_finish_connect_install() {
		$this->set_connect_admin();
		FrmAddonsController::delete_connect_token();
		$finish = array( 'FrmAddonsController', 'finish_connect_install' );

		try {
			$token  = $this->get_connect_token_from_link();
			$failed = array(
				'success' => false,
				'message' => 'Invalid license.',
			);

			$this->assertSame( $failed, $this->run_private_method( $finish, array( $failed ) ) );
			$this->assertSame( $token, get_option( 'frm_connect_token' ), 'A failed license keeps the token.' );

			$rejected = array(
				'success'   => false,
				'throttled' => true,
				'rejected'  => true,
			);

			$this->assertSame( $rejected, $this->run_private_method( $finish, array( $rejected ) ) );
			$this->assertSame( $token, get_option( 'frm_connect_token' ), 'A rejected license keeps the token.' );

			$response = $this->run_private_method(
				$finish,
				array(
					array(
						'success'   => false,
						'throttled' => true,
					),
				)
			);

			$this->assertTrue( $response['success'] );
			$this->assertNotEmpty( $response['message'], 'The note about the license is missing.' );
			$this->assertFalse( get_option( 'frm_connect_token' ), 'A finished install uses up the token.' );
		} finally {
			FrmAddonsController::delete_connect_token();
		}
	}

	/**
	 * WordPress returns an error for stray output, but the plugin is still activated.
	 *
	 * @covers FrmAddonsController::download_and_activate
	 *
	 * @return void
	 */
	public function test_output_during_activation_is_not_a_failure() {
		$this->assertNull( $this->install_and_activate_fixture( 'frm-noisy-fixture', '', "echo 'Hello';" ) );
	}

	/**
	 * @covers FrmAddonsController::download_and_activate
	 *
	 * @return void
	 */
	public function test_a_plugin_that_cannot_activate_is_a_failure() {
		// WordPress reads dependency headers once, so make it read the new plugin's.
		$this->set_private_property( 'WP_Plugin_Dependencies', 'plugins', null );
		$this->set_private_property( 'WP_Plugin_Dependencies', 'initialized', false );

		$result = $this->install_and_activate_fixture( 'frm-needy-fixture', 'Requires Plugins: frm-missing-plugin' );

		$this->assertFalse( $result['success'] );
	}

	/**
	 * Install a one-file plugin from a local zip, then activate it.
	 *
	 * @param string $slug   The plugin folder and file name.
	 * @param string $header An extra plugin header line.
	 * @param string $code   PHP to run when the plugin loads.
	 *
	 * @return mixed The result of download_and_activate.
	 */
	private function install_and_activate_fixture( $slug, $header, $code = '' ) {
		$url      = 'https://s3.amazonaws.com/fp.strategy11.com/releases/' . $slug . '.zip';
		$api      = $this->set_api_download_urls( '', array( $url ) );
		$previous = $this->get_private_property( 'FrmAddonsController', 'plugin' );
		$active   = $GLOBALS['wp_tests_options']['active_plugins'];
		$zip_path = get_temp_dir() . $slug . '.zip';
		$zip      = new ZipArchive();
		$zip->open( $zip_path, ZipArchive::CREATE | ZipArchive::OVERWRITE );
		$zip->addFromString( "$slug/$slug.php", "<?php\n/*\nPlugin Name: $slug\n$header\n*/\n$code\n" );
		$zip->close();

		$download = static function () use ( $zip_path ) {
			return $zip_path;
		};
		// The test bootstrap pins active_plugins, so pass the new value on to it.
		$sync = static function ( $value ) {
			$GLOBALS['wp_tests_options']['active_plugins'] = $value;
			return $value;
		};

		add_filter( 'upgrader_pre_download', $download );
		add_filter( 'pre_update_option_active_plugins', $sync );
		add_filter( 'wp_doing_ajax', '__return_false' );

		try {
			$this->set_private_property( 'FrmAddonsController', 'plugin', $url );
			return $this->run_private_method( array( 'FrmAddonsController', 'download_and_activate' ) );
		} finally {
			remove_filter( 'upgrader_pre_download', $download );
			remove_filter( 'pre_update_option_active_plugins', $sync );
			remove_filter( 'wp_doing_ajax', '__return_false' );
			$GLOBALS['wp_tests_options']['active_plugins'] = $active;
			$this->set_private_property( 'FrmAddonsController', 'plugin', $previous );
			$api->reset_cached();

			wp_delete_file( WP_PLUGIN_DIR . "/$slug/$slug.php" );

			if ( is_dir( WP_PLUGIN_DIR . "/$slug" ) ) {
				rmdir( WP_PLUGIN_DIR . "/$slug" );
			}
			wp_delete_file( $zip_path );
			wp_clean_plugins_cache();
		}
	}

	/**
	 * @param string $token
	 *
	 * @return string The error code of a refused install.
	 */
	private function get_refusal_code( $token ) {
		$result = $this->can_install_with_token( $token );
		$this->assertWPError( $result );
		return $result->get_error_code();
	}

	/**
	 * Log in as an administrator who can start a Connect.
	 *
	 * @return WP_User
	 */
	private function set_connect_admin() {
		$admin = $this->get_user_by_role( 'administrator' );
		wp_set_current_user( $admin->ID );
		return $admin;
	}

	/**
	 * @return string The token in the Connect link.
	 */
	private function get_connect_token_from_link() {
		$link = FrmAddonsController::connect_link();
		$this->assertNotSame( '', $link, 'The Connect link was not made.' );

		parse_str( (string) wp_parse_url( $link, PHP_URL_QUERY ), $args );
		return $args['token'];
	}

	/**
	 * @param string $token
	 *
	 * @return true|WP_Error
	 */
	private function can_install_with_token( $token ) {
		$_REQUEST['token']    = $token;
		$_REQUEST['file_url'] = 'https://downloads.formidableforms.com/fixture.zip';

		try {
			return FrmAddonsController::can_install_addon_api();
		} finally {
			unset( $_REQUEST['token'], $_REQUEST['file_url'] );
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
