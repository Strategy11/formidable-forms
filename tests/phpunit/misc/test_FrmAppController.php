<?php
/**
 * @group app
 *
 * @covers FrmAppController
 */
#[\PHPUnit\Framework\Attributes\Group( 'app' )]
#[\PHPUnit\Framework\Attributes\CoversClass( FrmAppController::class )]
class test_FrmAppController extends FrmUnitTest {

	public function setUp(): void {
		parent::setUp();
		$this->create_users();
	}

	public function test_class_is_tested() {
		$this->assertTrue( true );
	}

	/**
	 * Back-end tests
	 */
	public function test_menu() {
		$this->set_admin_screen();
		$this->set_user_by_role( 'administrator' );

		$this->markTestIncomplete( 'Needs work' );

		ob_start();
		require ABSPATH . 'wp-admin/menu.php';
		$menu = ob_get_clean();
		echo $menu;
		$this->assertTrue( current_user_can( 'frm_view_forms' ), 'The user cannot frm_view_forms' );

		$this->check_menu();
	}

	public function test_block_menu() {
		$this->set_user_by_role( 'subscriber' );
		$this->assertFalse( current_user_can( 'frm_view_forms' ) );

		$this->check_menu( 'block' );
	}

	/**
	 * @param string $allow
	 */
	private function check_menu( $allow = 'allow' ) {
		$url = get_option( 'siteurl', true );
		do_action( 'admin_menu' );

		$expected = array(
			'formidable' => $url . '/wp-admin/admin.php?page=formidable',
		);

		foreach ( $expected as $name => $value ) {
			$menu_page = menu_page_url( $name, false );

			if ( $allow === 'allow' ) {
				$this->assertSame( $value, $menu_page );
			} else {
				$this->assertNotSame( $value, $menu_page );
			}
		}
	}

	public function test_add_admin_class() {
		$this->set_admin_screen();
		$class          = 'other-class';
		$filtered_class = apply_filters( 'admin_body_class', $class );
		$this->assertStringContainsString( $class, $filtered_class, '"' . $class . '" is missing from admin classes' );
		$this->assertStringNotContainsString( 'frm-white-body', $filtered_class, '"frm-white-body" was added to admin classes' );

		$this->set_admin_screen( 'admin.php?page=formidable' );
		$class          = 'other-class';
		$filtered_class = apply_filters( 'admin_body_class', $class );
		$this->assertStringContainsString( $class, $filtered_class, '"' . $class . '" is missing from admin classes' );
		$this->assertStringContainsString( ' frm-white-body', $filtered_class, '"frm-white-body" is missing from admin classes' );
	}

	public function test_load_wp_admin_style() {
		$this->set_admin_screen();

		ob_start();
		do_action( 'admin_enqueue_scripts' );
		do_action( 'admin_print_styles' );
		$styles = ob_get_clean();

		$this->assertNotEmpty( $styles );
		$this->assertStringContainsString( FrmAppHelper::plugin_url() . '/css/frm_fonts.css', $styles, 'The frm_fonts stylesheet is missing' );
	}

	public function test_needs_update() {
		update_option( 'frm_db_version', 1 );
		$this->assertTrue( FrmAppController::needs_update(), 'The DB needs update but is skipping it' );
	}

	public function test_compare_for_update() {
		$tests = array(
			array(
				'version'  => '',
				'db'       => 74,
				'expected' => true,
			),
			array(
				'version'  => '',
				'db'       => 50,
				'expected' => true,
			),
			array(
				'version'  => '2.05.09',
				'db'       => 75,
				'expected' => true,
			),
			array(
				'version'  => '3.0',
				'db'       => 51,
				'expected' => true,
			),
			array(
				'version'  => '5.0',
				'db'       => 98,
				'expected' => true,
			),
			array(
				'version'  => '8.0', // This version should be later than the current version (Bump this to 9 when v8.0 is released).
				'db'       => FrmAppHelper::$db_version + 1,
				'expected' => false,
			),
			array(
				'version'  => '7.01.10',
				'target'   => '7.1.1',
				'db'       => 900,
				'expected' => false,
			),
			array(
				'version'  => FrmAppHelper::plugin_version(),
				'db'       => FrmAppHelper::$db_version,
				'expected' => false,
			),
			array(
				'version'  => FrmAppHelper::plugin_version(),
				'db'       => FrmAppHelper::$db_version - 1, // Previous version
				'expected' => true,
			),
			array(
				'version'  => FrmAppHelper::plugin_version(),
				'db'       => FrmAppHelper::$db_version + 1, // Next version
				'expected' => false,
			),
		);

		foreach ( $tests as $test ) {
			$current = $test['version'] . '-' . $test['db'];
			update_option( 'frm_db_version', $current );
			$option = get_option( 'frm_db_version' );
			$this->assertSame( $current, $option );

			$upgrade = FrmAppController::compare_for_update(
				array(
					'option'             => 'frm_db_version',
					'new_db_version'     => FrmAppHelper::$db_version,
					'new_plugin_version' => $test['target'] ?? FrmAppHelper::plugin_version(),
				)
			);
			$this->assertSame( $test['expected'], $upgrade, $test['version'] . ' db: ' . $test['db'] . ' => ' . $current . ( $upgrade ? ' needs an update ' : ' needs no update ' ) . ' from ' . $option ); // phpcs:ignore SlevomatCodingStandard.Files.LineLength.LineTooLong
		}
	}

	public function test_api_install() {
		delete_option( 'frm_install_running' );

		if ( FrmAppHelper::doing_ajax() ) {
			$this->markTestSkipped( 'Run without ajax' );
		}

		$current_db  = FrmAppHelper::plugin_version() . '-' . FrmAppHelper::$db_version;
		$previous_db = FrmAppHelper::plugin_version() . '-' . ( absint( FrmAppHelper::$db_version ) - 1 );
		update_option( 'frm_db_version', $previous_db );
		FrmAppController::admin_init();
		$new_db = get_option( 'frm_db_version' );
		$this->assertSame( $current_db, $new_db, 'The DB did not update correctly' );
	}

	public function test_network_upgrade_site() {
		FrmAppController::network_upgrade_site();
		$this->addToAssertionCount( 1 );
	}

	public function test_drop_tables() {
		global $wpdb;

		$tables = FrmAppController::drop_tables( array() );

		foreach ( array( 'frm_fields', 'frm_forms', 'frm_items', 'frm_item_metas', 'frm_payments', 'frm_subscriptions', 'frm_gated_tokens' ) as $table ) {
			$this->assertContains( $wpdb->prefix . $table, $tables, $table . ' is not dropped with the site.' );
		}
	}

	/**
	 * The currency list is only built for the Global Settings page, the only page with the currency selector.
	 *
	 * @covers FrmAppController::admin_js
	 * @covers FrmAppController::enqueue_global_settings_scripts
	 *
	 * @return void
	 */
	public function test_currencies_are_only_localized_on_global_settings() {
		$this->set_admin_screen();
		$saved_page = $_GET['page'] ?? null;

		try {
			foreach ( array(
				''                    => false,
				'formidable'          => false,
				'formidable-settings' => true,
			) as $page => $expected ) {
				// Start from a fresh registration so data from an earlier call does not carry over.
				wp_deregister_script( 'formidable_settings' );
				$_GET['page'] = $page;

				FrmAppController::admin_js();

				$data = (string) wp_scripts()->get_data( 'formidable_settings', 'data' );

				if ( $expected ) {
					$this->assertStringContainsString( 'var frmSettings', $data, 'The currency list is missing on the Global Settings page.' );
					$this->assertStringContainsString( '"USD"', $data );
				} else {
					$this->assertStringNotContainsString( 'frmSettings', $data, 'The currency list was localized on the "' . $page . '" page.' );
				}
			}
		} finally {
			if ( null === $saved_page ) {
				unset( $_GET['page'] );
			} else {
				$_GET['page'] = $saved_page;
			}
		}
	}

	/**
	 * @covers FrmAppController::get_admin_page_script
	 *
	 * @dataProvider admin_page_script_cases
	 *
	 * @param string $page     The admin page slug.
	 * @param array  $query    The query string parameters.
	 * @param string $expected The script handle.
	 */
	#[\PHPUnit\Framework\Attributes\DataProvider( 'admin_page_script_cases' )]
	public function test_get_admin_page_script( $page, $query, $expected ) {
		$saved_get = $_GET;
		$_GET      = $query;

		try {
			$script = $this->run_private_method( array( 'FrmAppController', 'get_admin_page_script' ), array( $page ) );
		} finally {
			$_GET = $saved_get;
		}

		$this->assertSame( $expected, $script, 'The wrong script was picked for the admin page.' );
	}

	/**
	 * @return array<string, array{string, array, string}>
	 */
	public static function admin_page_script_cases() {
		return array(
			'form builder'                 => array( 'formidable', array( 'frm_action' => 'edit' ), 'formidable_builder' ),
			'new form'                     => array( 'formidable', array( 'frm_action' => 'create' ), 'formidable_builder' ),
			'saved form builder'           => array( 'formidable', array( 'frm_action' => 'update' ), 'formidable_builder' ),
			'duplicated form'              => array( 'formidable', array( 'frm_action' => 'duplicate' ), 'formidable_builder' ),
			'action instead of frm_action' => array( 'formidable', array( 'action' => 'edit' ), 'formidable_builder' ),
			'frm_action wins over action'  => array(
				'formidable',
				array(
					'frm_action' => 'settings',
					'action'     => 'edit',
				),
				'formidable-form-settings',
			),
			'form settings'                => array( 'formidable', array( 'frm_action' => 'settings' ), 'formidable-form-settings' ),
			'saved form settings'          => array( 'formidable', array( 'frm_action' => 'update_settings' ), 'formidable-form-settings' ),
			'global settings'              => array( 'formidable-settings', array(), 'formidable-global-settings' ),
			'import and export'            => array( 'formidable-import', array(), 'formidable-import-export' ),
			'form list'                    => array( 'formidable', array( 'frm_action' => 'list' ), '' ),
			'form list without an action'  => array( 'formidable', array(), '' ),
			'other page'                   => array( 'formidable-entries', array( 'frm_action' => 'edit' ), '' ),
		);
	}

	/**
	 * @covers FrmAppController::get_admin_js_dependencies
	 * @covers FrmAppController::page_has_embed_modal
	 *
	 * @dataProvider admin_js_dependency_cases
	 *
	 * @param string $admin_file          The admin file being loaded.
	 * @param array  $query               The query string parameters.
	 * @param bool   $expect_embed        True if the embed modal script should load.
	 * @param bool   $expect_autocomplete True if jQuery UI autocomplete should load, directly or through the embed modal script.
	 */
	#[\PHPUnit\Framework\Attributes\DataProvider( 'admin_js_dependency_cases' )]
	public function test_get_admin_js_dependencies( $admin_file, $query, $expect_embed, $expect_autocomplete ) {
		global $pagenow;
		$saved_pagenow = $pagenow;
		$saved_get     = $_GET;
		$_GET          = $query;
		$pagenow       = $admin_file; // phpcs:ignore WordPress.WP.GlobalVariablesOverride.Prohibited
		$page          = $query['page'] ?? '';

		try {
			$dependencies = $this->run_private_method(
				array( 'FrmAppController', 'get_admin_js_dependencies' ),
				array( $page, FrmAppHelper::plugin_url(), FrmAppHelper::plugin_version() )
			);
		} finally {
			$_GET    = $saved_get;
			$pagenow = $saved_pagenow; // phpcs:ignore WordPress.WP.GlobalVariablesOverride.Prohibited
		}

		$this->assertSame( $expect_embed, in_array( 'formidable_embed', $dependencies, true ), 'The embed modal script was loaded on the wrong screen.' );

		$has_autocomplete = in_array( 'jquery-ui-autocomplete', $dependencies, true ) || in_array( 'formidable_embed', $dependencies, true );
		$this->assertSame( $expect_autocomplete, $has_autocomplete, 'jQuery UI autocomplete was loaded on the wrong screen.' );
		$this->assertContains( 'wp-a11y', $dependencies, 'Copy shortcode buttons announce through wp.a11y on every screen.' );
	}

	/**
	 * @return array<string, array{string, array, bool, bool}>
	 */
	public static function admin_js_dependency_cases() {
		return array(
			'forms list'      => array( 'admin.php', array( 'page' => 'formidable' ), true, true ),
			'form builder'    => array(
				'admin.php',
				array(
					'page'       => 'formidable',
					'frm_action' => 'edit',
				),
				true,
				true,
			),
			'style editor'    => array( 'admin.php', array( 'page' => 'formidable-styles' ), true, true ),
			'views list'      => array( 'edit.php', array( 'post_type' => 'frm_display' ), true, true ),
			'form templates'  => array( 'admin.php', array( 'page' => 'formidable-form-templates' ), false, true ),
			'entries'         => array( 'admin.php', array( 'page' => 'formidable-entries' ), false, false ),
			'global settings' => array( 'admin.php', array( 'page' => 'formidable-settings' ), false, false ),
			'import export'   => array( 'admin.php', array( 'page' => 'formidable-import' ), false, false ),
			'add-ons'         => array( 'admin.php', array( 'page' => 'formidable-addons' ), false, false ),
			'dashboard'       => array( 'admin.php', array( 'page' => 'formidable-dashboard' ), false, false ),
			'unknown page'    => array( 'admin.php', array( 'page' => 'formidable-something-new' ), false, false ),
		);
	}

	/**
	 * @covers FrmAppController::maybe_remove_command_palette
	 *
	 * @dataProvider command_palette_cases
	 *
	 * @param string $page          The admin page slug.
	 * @param bool   $filter_value  The value returned by the frm_load_command_palette filter.
	 * @param bool   $expect_loaded True if the command palette should still load.
	 */
	#[\PHPUnit\Framework\Attributes\DataProvider( 'command_palette_cases' )]
	public function test_maybe_remove_command_palette( $page, $filter_value, $expect_loaded ) {
		$saved_get = $_GET;
		$_GET      = array( 'page' => $page );
		$callback  = $filter_value ? '__return_true' : '__return_false';

		remove_action( 'admin_enqueue_scripts', 'wp_enqueue_command_palette_assets' );
		add_action( 'admin_enqueue_scripts', 'wp_enqueue_command_palette_assets' );
		add_filter( 'frm_load_command_palette', $callback );

		try {
			$this->run_private_method( array( 'FrmAppController', 'maybe_remove_command_palette' ) );
			$priority = has_action( 'admin_enqueue_scripts', 'wp_enqueue_command_palette_assets' );
		} finally {
			$_GET = $saved_get;
			remove_filter( 'frm_load_command_palette', $callback );
			remove_action( 'admin_enqueue_scripts', 'wp_enqueue_command_palette_assets' );
			add_action( 'admin_enqueue_scripts', 'wp_enqueue_command_palette_assets' );
		}

		if ( $expect_loaded ) {
			$this->assertSame( 10, $priority, 'The command palette should still load on the "' . $page . '" page.' );
		} else {
			$this->assertFalse( $priority, 'The command palette should not load on the "' . $page . '" page.' );
		}
	}

	/**
	 * The admin_init hook is what removes the command palette, so a Formidable page load skips it.
	 *
	 * @covers FrmAppController::admin_init
	 *
	 * @return void
	 */
	public function test_admin_init_removes_command_palette() {
		if ( FrmAppHelper::doing_ajax() ) {
			$this->markTestSkipped( 'Run without ajax' );
		}

		$saved_get = $_GET;
		$_GET      = array( 'page' => 'formidable' );

		remove_action( 'admin_enqueue_scripts', 'wp_enqueue_command_palette_assets' );
		add_action( 'admin_enqueue_scripts', 'wp_enqueue_command_palette_assets' );

		try {
			FrmAppController::admin_init();
			$priority = has_action( 'admin_enqueue_scripts', 'wp_enqueue_command_palette_assets' );
		} finally {
			$_GET = $saved_get;
			remove_action( 'admin_enqueue_scripts', 'wp_enqueue_command_palette_assets' );
			add_action( 'admin_enqueue_scripts', 'wp_enqueue_command_palette_assets' );
		}

		$this->assertFalse( $priority, 'admin_init should remove the command palette on Formidable pages.' );
	}

	/**
	 * @return array<string, array{string, bool, bool}>
	 */
	public static function command_palette_cases() {
		return array(
			'form list'          => array( 'formidable', false, false ),
			'form templates'     => array( 'formidable-form-templates', false, false ),
			'applications'       => array( 'formidable-applications', false, false ),
			'filter turns it on' => array( 'formidable-form-templates', true, true ),
			'other plugin page'  => array( 'some-other-plugin', false, true ),
			'no page parameter'  => array( '', false, true ),
		);
	}

	/**
	 * @covers FrmAppController::maybe_remove_unused_core_styles
	 *
	 * @dataProvider unused_core_styles_cases
	 *
	 * @param string             $page            The admin page slug.
	 * @param array<string>|false|null $filter_value The value returned by the frm_unused_core_admin_styles filter, or null to leave it unfiltered.
	 * @param array<string>      $expect_removed  Handles that should no longer be wp-admin dependencies.
	 * @param array<string>      $expect_kept     Handles that should still be wp-admin dependencies.
	 */
	#[\PHPUnit\Framework\Attributes\DataProvider( 'unused_core_styles_cases' )]
	public function test_maybe_remove_unused_core_styles( $page, $filter_value, $expect_removed, $expect_kept ) {
		$saved_deps = $this->reset_wp_admin_style_deps();
		$saved_get  = $_GET;
		$_GET       = array( 'page' => $page );
		$callback   = static function () use ( $filter_value ) {
			return $filter_value;
		};

		if ( null !== $filter_value ) {
			add_filter( 'frm_unused_core_admin_styles', $callback );
		}

		try {
			$this->run_private_method( array( 'FrmAppController', 'maybe_remove_unused_core_styles' ) );
			$deps = wp_styles()->query( 'wp-admin', 'registered' )->deps;
		} finally {
			$_GET = $saved_get;
			wp_styles()->query( 'wp-admin', 'registered' )->deps = $saved_deps;
			remove_filter( 'frm_unused_core_admin_styles', $callback );
		}

		foreach ( $expect_removed as $handle ) {
			$this->assertNotContains( $handle, $deps, 'The "' . $handle . '" style should not load on the "' . $page . '" page.' );
		}

		foreach ( $expect_kept as $handle ) {
			$this->assertContains( $handle, $deps, 'The "' . $handle . '" style should still load on the "' . $page . '" page.' );
		}

		$this->assertSame( array_values( $deps ), $deps, 'The wp-admin dependencies should stay a list.' );
	}

	/**
	 * The admin_init hook is what removes the unused core styles, so a Formidable page load skips them.
	 *
	 * @covers FrmAppController::admin_init
	 *
	 * @return void
	 */
	public function test_admin_init_removes_unused_core_styles() {
		if ( FrmAppHelper::doing_ajax() ) {
			$this->markTestSkipped( 'Run without ajax' );
		}

		$saved_deps = $this->reset_wp_admin_style_deps();
		$saved_get  = $_GET;
		$_GET       = array( 'page' => 'formidable' );

		try {
			FrmAppController::admin_init();
			$deps = wp_styles()->query( 'wp-admin', 'registered' )->deps;
		} finally {
			$_GET = $saved_get;
			wp_styles()->query( 'wp-admin', 'registered' )->deps = $saved_deps;
		}

		$this->assertNotContains( 'revisions', $deps, 'admin_init should remove the revisions style on Formidable pages.' );
		$this->assertContains( 'common', $deps, 'admin_init should keep the common style on Formidable pages.' );
	}

	/**
	 * Give the wp-admin style its default WordPress dependencies, so earlier admin_init calls in the run cannot hide a removed style.
	 *
	 * @return array<string> The wp-admin dependencies before the reset, to put back when the test ends.
	 */
	private function reset_wp_admin_style_deps() {
		$wp_admin_style = wp_styles()->query( 'wp-admin', 'registered' );
		$default_style  = ( new WP_Styles() )->query( 'wp-admin', 'registered' );

		$this->assertInstanceOf( '_WP_Dependency', $wp_admin_style );
		$this->assertInstanceOf( '_WP_Dependency', $default_style );

		$saved_deps           = $wp_admin_style->deps;
		$wp_admin_style->deps = $default_style->deps;

		return $saved_deps;
	}

	/**
	 * @return array<string, array{string, array<string>|false|null, array<string>, array<string>}>
	 */
	public static function unused_core_styles_cases() {
		$unused = array( 'about', 'dashboard', 'media', 'nav-menus', 'revisions', 'site-icon', 'themes' );
		$used   = array( 'common', 'forms', 'admin-menu', 'list-tables', 'edit', 'widgets', 'l10n' );

		return array(
			'form list'           => array( 'formidable', null, $unused, $used ),
			'entries'             => array( 'formidable-entries', null, $unused, $used ),
			'filter keeps all'    => array( 'formidable', array(), array(), array_merge( $unused, $used ) ),
			'filter not an array' => array( 'formidable', false, array(), array_merge( $unused, $used ) ),
			'filter removes one'  => array( 'formidable', array( 'revisions' ), array( 'revisions' ), array_merge( array( 'themes', 'media' ), $used ) ),
			'other plugin page'   => array( 'some-other-plugin', null, array(), array_merge( $unused, $used ) ),
			'no page parameter'   => array( '', null, array(), array_merge( $unused, $used ) ),
		);
	}

	/**
	 * Formidable modals use js/admin/dialog.js in place of the jQuery UI dialog.
	 *
	 * @covers FrmAppController::register_dialog_script
	 *
	 * @return void
	 */
	public function test_register_dialog_script() {
		wp_deregister_script( 'formidable_dialog' );

		FrmAppController::register_dialog_script();

		$script = wp_scripts()->registered['formidable_dialog'] ?? null;
		$this->assertNotNull( $script, 'The dialog script is not registered.' );
		$this->assertSame( FrmAppHelper::plugin_url() . '/js/admin/dialog.js', $script->src );
		$this->assertSame( array( 'jquery', 'jquery-ui-core' ), $script->deps );
		$this->assertSame( FrmAppHelper::plugin_version(), $script->ver );
		$this->assertSame( 1, $script->extra['group'] ?? 0, 'The dialog script should load in the footer.' );

		// A registration made earlier, for example by an add-on, is left alone.
		wp_deregister_script( 'formidable_dialog' );
		wp_register_script( 'formidable_dialog', 'https://example.com/dialog.js', array(), '1.0', true );
		FrmAppController::register_dialog_script();
		$this->assertSame( 'https://example.com/dialog.js', wp_scripts()->registered['formidable_dialog']->src );

		wp_deregister_script( 'formidable_dialog' );
	}

	/**
	 * Formidable admin pages load the dialog replacement through formidable_dom, and no longer
	 * load the jQuery UI dialog or the widgets it depends on.
	 *
	 * @covers FrmAppController::admin_js
	 *
	 * @return void
	 */
	public function test_admin_js_loads_the_dialog_replacement_instead_of_jquery_ui_dialog() {
		$this->set_admin_screen();
		wp_deregister_script( 'formidable_dom' );
		wp_deregister_script( 'formidable_dialog' );

		FrmAppController::admin_js();

		$this->assertContains( 'formidable_dialog', wp_scripts()->registered['formidable_dom']->deps );
		$this->assertTrue( wp_script_is( 'formidable_dialog', 'registered' ) );

		$dependencies = $this->get_script_dependencies( 'formidable_admin' );
		$this->assertContains( 'formidable_dialog', $dependencies );
		$this->assertContains( 'jquery-ui-core', $dependencies );
		$this->assertNotContains( 'jquery-ui-dialog', $dependencies );
		$this->assertNotContains( 'jquery-ui-button', $dependencies );
		$this->assertNotContains( 'jquery-ui-resizable', $dependencies );
	}

	/**
	 * The Bootstrap, Popper and multiselect files are part of formidable_admin now. The old handles load
	 * the same code from its own small file, so a screen without formidable_admin, like the application
	 * taxonomy pages, does not load and initialize the whole admin script.
	 *
	 * @covers FrmAppController::admin_js
	 * @covers FrmAppController::register_bootstrap_handles
	 *
	 * @return void
	 */
	public function test_admin_js_registers_bootstrap_handles_for_formidable_admin() {
		$this->set_admin_screen();
		wp_deregister_script( 'bootstrap_tooltip' );
		wp_deregister_script( 'bootstrap-multiselect' );

		FrmAppController::admin_js();

		$tooltip = wp_scripts()->registered['bootstrap_tooltip'];
		$this->assertStringEndsWith( '/js/formidable-bootstrap.js', $tooltip->src );
		$this->assertSame( array( 'jquery' ), $tooltip->deps );

		$multiselect = wp_scripts()->registered['bootstrap-multiselect'];
		$this->assertFalse( $multiselect->src, 'bootstrap-multiselect should not load a file.' );
		$this->assertSame( array( 'bootstrap_tooltip' ), $multiselect->deps );

		$dependencies = $this->get_script_dependencies( 'formidable_admin' );
		$this->assertNotContains( 'bootstrap_tooltip', $dependencies );
		$this->assertNotContains( 'bootstrap-multiselect', $dependencies );
		$this->assertNotContains( 'popper', $dependencies );
	}

	/**
	 * @covers FrmAppController::maybe_register_popper_handle
	 * @covers FrmAppController::empty_removed_popper_handle
	 *
	 * @return void
	 */
	public function test_maybe_register_popper_handle() {
		$saved_get = $_GET;

		try {
			$_GET = array( 'page' => 'formidable' );
			wp_deregister_script( 'popper' );
			FrmAppController::maybe_register_popper_handle();
			$this->assertTrue( wp_script_is( 'popper', 'registered' ) );
			$this->assertFalse( wp_scripts()->registered['popper']->src, 'The popper handle should not load a file.' );

			// Another plugin's popper is left alone.
			wp_deregister_script( 'popper' );
			wp_register_script( 'popper', 'https://example.com/popper.js', array(), '1.0', true );
			FrmAppController::maybe_register_popper_handle();
			$this->assertSame( 'https://example.com/popper.js', wp_scripts()->registered['popper']->src );

			// Other admin pages get nothing.
			$_GET = array( 'page' => 'another-plugin' );
			wp_deregister_script( 'popper' );
			FrmAppController::maybe_register_popper_handle();
			$this->assertFalse( wp_script_is( 'popper', 'registered' ) );

			// An older add-on's popper handle for the file this plugin no longer ships loads nothing.
			wp_register_script( 'popper', FrmAppHelper::plugin_url() . '/js/popper.min.js', array( 'jquery' ), '1.16.0', true );
			FrmAppController::maybe_register_popper_handle();
			$this->assertFalse( wp_scripts()->registered['popper']->src );
			$this->assertSame( array(), wp_scripts()->registered['popper']->deps );
		} finally {
			$_GET = $saved_get;
			wp_deregister_script( 'popper' );
		}
	}

	/**
	 * @covers FrmAppController::enqueue_dialog_assets
	 *
	 * @return void
	 */
	public function test_enqueue_dialog_assets() {
		wp_dequeue_script( 'jquery-ui-dialog' );
		wp_deregister_script( 'formidable_dialog' );

		FrmAppController::enqueue_dialog_assets();

		$this->assertTrue( wp_script_is( 'formidable_dialog', 'enqueued' ) );
		$this->assertFalse( wp_script_is( 'jquery-ui-dialog', 'enqueued' ) );

		wp_dequeue_script( 'formidable_dialog' );
	}

	/**
	 * Test mode loads formidable_dom on the front end, so it needs the dialog replacement too.
	 *
	 * @covers FrmTestModeController::register_and_enqueue_multiselect_dropdown_requirements
	 *
	 * @return void
	 */
	public function test_test_mode_loads_the_dialog_replacement() {
		wp_deregister_script( 'formidable_dom' );
		wp_deregister_script( 'formidable_dialog' );

		$this->run_private_method( array( 'FrmTestModeController', 'register_and_enqueue_multiselect_dropdown_requirements' ) );

		$this->assertTrue( wp_script_is( 'formidable_dom', 'enqueued' ) );
		$dependencies = $this->get_script_dependencies( 'formidable_dom' );
		$this->assertContains( 'formidable_dialog', $dependencies );
		$this->assertNotContains( 'jquery-ui-dialog', $dependencies );

		wp_dequeue_script( 'formidable_dom' );
	}

	/**
	 * Collects every script a registered script needs, directly or through other scripts.
	 *
	 * @param string $handle The script handle.
	 *
	 * @return string[]
	 */
	private function get_script_dependencies( $handle ) {
		$registered   = wp_scripts()->registered;
		$dependencies = array();
		$pending      = isset( $registered[ $handle ] ) ? $registered[ $handle ]->deps : array();

		while ( $pending ) {
			$dependency = array_shift( $pending );

			if ( in_array( $dependency, $dependencies, true ) ) {
				continue;
			}

			$dependencies[] = $dependency;

			if ( isset( $registered[ $dependency ] ) ) {
				$pending = array_merge( $pending, $registered[ $dependency ]->deps );
			}
		}

		return $dependencies;
	}
}
