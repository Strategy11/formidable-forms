<?php

/**
 * @group app
 *
 * @covers FrmLoadedProHelper
 */
#[\PHPUnit\Framework\Attributes\Group( 'app' )]
#[\PHPUnit\Framework\Attributes\CoversClass( FrmLoadedProHelper::class )]
class test_FrmLoadedProHelper extends FrmUnitTest {

	/**
	 * @covers FrmLoadedProHelper::is_callable
	 */
	public function test_is_callable() {
		add_filter( 'frm_pro_installed', '__return_false', 99 );
		$not_loaded = FrmLoadedProHelper::is_callable( 'FrmAppHelper::plugin_url' );
		remove_filter( 'frm_pro_installed', '__return_false', 99 );

		add_filter( 'frm_pro_installed', '__return_true', 99 );
		$loaded         = FrmLoadedProHelper::is_callable( 'FrmAppHelper::plugin_url' );
		$loaded_missing = FrmLoadedProHelper::is_callable( 'FrmProNotARealClass::method' );
		remove_filter( 'frm_pro_installed', '__return_true', 99 );

		$this->assertFalse( $not_loaded, 'A callable is not usable as Pro when Pro is not loaded.' );
		$this->assertTrue( $loaded, 'A callable is usable when Pro is loaded.' );
		$this->assertFalse( $loaded_missing, 'A missing method is not usable even when Pro is loaded.' );
	}

	/**
	 * @covers FrmLoadedProHelper::class_exists
	 */
	public function test_class_exists() {
		add_filter( 'frm_pro_installed', '__return_false', 99 );
		$not_loaded = FrmLoadedProHelper::class_exists( 'FrmAppHelper' );
		remove_filter( 'frm_pro_installed', '__return_false', 99 );

		add_filter( 'frm_pro_installed', '__return_true', 99 );
		$loaded         = FrmLoadedProHelper::class_exists( 'FrmAppHelper' );
		$loaded_missing = FrmLoadedProHelper::class_exists( 'FrmProNotARealClass' );
		remove_filter( 'frm_pro_installed', '__return_true', 99 );

		$this->assertFalse( $not_loaded, 'A class is not usable as Pro when Pro is not loaded.' );
		$this->assertTrue( $loaded, 'A class is usable when Pro is loaded.' );
		$this->assertFalse( $loaded_missing, 'A missing class is not usable even when Pro is loaded.' );
	}

	/**
	 * @covers FrmLoadedProHelper::views_is_installed
	 */
	public function test_views_is_installed() {
		add_filter( 'frm_pro_installed', '__return_false', 99 );
		$not_loaded = FrmLoadedProHelper::views_is_installed();
		remove_filter( 'frm_pro_installed', '__return_false', 99 );

		$this->assertFalse( $not_loaded, 'Views is not available when Pro is not loaded, even if its classes exist.' );
	}

	/**
	 * @covers FrmLoadedProHelper::is_turned_off_by_license
	 */
	public function test_is_turned_off_by_license() {
		add_filter( 'frm_pro_installed', '__return_false', 99 );
		$not_loaded = FrmLoadedProHelper::is_turned_off_by_license();
		remove_filter( 'frm_pro_installed', '__return_false', 99 );

		add_filter( 'frm_pro_installed', '__return_true', 99 );
		$loaded = FrmLoadedProHelper::is_turned_off_by_license();
		remove_filter( 'frm_pro_installed', '__return_true', 99 );

		$this->assertSame( FrmAppHelper::pro_is_included(), $not_loaded, 'Pro is turned off when it is active but not loaded.' );
		$this->assertFalse( $loaded, 'Pro is not turned off while it is loaded.' );
	}

	/**
	 * @covers FrmLoadedProHelper::maybe_show_turned_off_notice
	 */
	public function test_maybe_show_turned_off_notice() {
		if ( ! FrmAppHelper::pro_is_included() ) {
			$this->markTestSkipped( 'Pro is not active, so its fields cannot be turned off by the license.' );
		}

		$pro_form  = $this->factory->form->create_and_get();
		$lite_form = $this->factory->form->create_and_get();
		$this->factory->field->create(
			array(
				'form_id' => $pro_form->id,
				'type'    => 'data',
			)
		);
		$this->factory->field->create(
			array(
				'form_id' => $lite_form->id,
				'type'    => 'text',
			)
		);

		$admin = $this->factory->user->create_and_get( array( 'role' => 'administrator' ) );
		$admin->add_cap( 'frm_change_settings' );
		$subscriber_id = $this->factory->user->create( array( 'role' => 'subscriber' ) );

		wp_set_current_user( $admin->ID );
		add_filter( 'frm_pro_installed', '__return_false', 99 );

		try {
			$admin_pro_form  = $this->get_turned_off_notice( $pro_form );
			$admin_lite_form = $this->get_turned_off_notice( $lite_form );

			wp_set_current_user( $subscriber_id );
			$subscriber = $this->get_turned_off_notice( $pro_form );
		} finally {
			remove_filter( 'frm_pro_installed', '__return_false', 99 );
		}

		wp_set_current_user( $admin->ID );
		add_filter( 'frm_pro_installed', '__return_true', 99 );
		$pro_loaded = $this->get_turned_off_notice( $pro_form );
		remove_filter( 'frm_pro_installed', '__return_true', 99 );

		$this->assertStringContainsString( 'frm-pro-disabled-notice', $admin_pro_form, 'A user who can manage the license sees the notice when a Pro field is turned off.' );
		$this->assertSame( '', $admin_lite_form, 'A form without Pro fields is not affected, so no notice is shown.' );
		$this->assertSame( '', $subscriber, 'Visitors who cannot manage the license do not see the notice.' );
		$this->assertSame( '', $pro_loaded, 'No notice is shown while Pro is loaded.' );
	}

	/**
	 * @param stdClass $form The form to check.
	 *
	 * @return string
	 */
	private function get_turned_off_notice( $form ) {
		ob_start();
		FrmLoadedProHelper::maybe_show_turned_off_notice( $form );
		return (string) ob_get_clean();
	}
}
