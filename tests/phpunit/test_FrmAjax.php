<?php
/**
 * @group ajax
 */
#[\PHPUnit\Framework\Attributes\Group( 'ajax' )]
class test_FrmAjax extends FrmAjaxUnitTest {

	public function test_plugin_activated() {
		$this->assertTrue( is_plugin_active( 'formidable/formidable.php' ) );
	}

	/**
	 * Prevent unauthorized user from uninstalling
	 */
	public function test_block_uninstall() {
		// Log in as user
		$role    = 'editor';
		$user_id = $this->factory->user->create( compact( 'role' ) );
		wp_set_current_user( $user_id );
		$this->assertTrue( current_user_can( $role ), 'Role not set correctly' );
		$this->assertFalse( current_user_can( 'administrator' ), 'Editor has administrator permissions' );

		$_POST = array(
			'action' => 'frm_uninstall',
		);

		$response     = $this->trigger_action( 'frm_uninstall' );
		$frm_settings = FrmAppHelper::get_settings();
		$expected     = $frm_settings->admin_permission;

		$this->assertSame( $expected, $response );

		global $wpdb;
		$exists = $wpdb->query( 'DESCRIBE ' . $wpdb->prefix . 'frm_fields' );
		$this->assertNotEmpty( $exists );
	}

	/**
	 * A Customizer save changes the inline CSS of themes like Astra and Kadence, so the styler preview must rediscover it.
	 * A scheduled changeset is published from wp-cron.php, so the hook cannot depend on the AJAX loader.
	 */
	public function test_customizer_save_clears_styler_theme_css_discovery() {
		remove_action( 'customize_save_after', 'FrmStylesThemeFilesHelper::clear_discovery_cache' );
		FrmHooksController::load_hooks();
		$this->assertSame( 10, has_action( 'customize_save_after', 'FrmStylesThemeFilesHelper::clear_discovery_cache' ) );
	}
}
