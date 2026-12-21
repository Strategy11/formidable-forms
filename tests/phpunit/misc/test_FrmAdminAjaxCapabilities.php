<?php

/**
 * Admin-only AJAX actions that write site-wide options must refuse users without the matching capability.
 *
 * @group ajax
 *
 * @covers FrmDashboardController::ajax_requests
 * @covers FrmFormMigratorsHelper::dismiss_migrator
 */
#[\PHPUnit\Framework\Attributes\Group( 'ajax' )]
#[\PHPUnit\Framework\Attributes\CoversClass( FrmDashboardController::class )]
#[\PHPUnit\Framework\Attributes\CoversClass( FrmFormMigratorsHelper::class )]
class test_FrmAdminAjaxCapabilities extends FrmAjaxUnitTest {

	public function tearDown(): void {
		delete_option( FrmDashboardController::OPTION_META_NAME );
		delete_option( 'frm_dismissed' );
		$_POST = array();
		parent::tearDown();
	}

	/**
	 * @covers FrmDashboardController::ajax_requests
	 */
	public function test_subscriber_cannot_save_subscribed_email() {
		$this->set_as_user_role( 'subscriber' );
		$this->post_dashboard_email( 'someone@example.com' );

		$this->assertSame( array(), $this->get_subscribed_emails(), 'A Subscriber must not change the dashboard options.' );
	}

	/**
	 * @covers FrmDashboardController::ajax_requests
	 */
	public function test_admin_can_save_subscribed_email() {
		$this->set_as_user_role( 'administrator' );
		$this->post_dashboard_email( 'admin@example.com' );

		$this->assertSame( array( 'admin@example.com' ), $this->get_subscribed_emails(), 'An administrator should still save the e-mail.' );
	}

	/**
	 * @covers FrmFormMigratorsHelper::dismiss_migrator
	 */
	public function test_subscriber_cannot_dismiss_migrator() {
		$this->set_as_user_role( 'subscriber' );
		$this->post_dismiss_migrator( 'gravityforms' );

		$this->assertFalse( get_option( 'frm_dismissed' ), 'A Subscriber must not change frm_dismissed.' );
	}

	/**
	 * @covers FrmFormMigratorsHelper::dismiss_migrator
	 */
	public function test_admin_can_dismiss_migrator() {
		$this->set_as_user_role( 'administrator' );
		$this->post_dismiss_migrator( 'gravityforms' );

		$this->assertSame( array( 'gravityforms' ), get_option( 'frm_dismissed' ), 'An administrator should still dismiss the importer notice.' );
	}

	/**
	 * @param string $email
	 *
	 * @return void
	 */
	private function post_dashboard_email( $email ) {
		$_POST = array(
			'action'           => 'dashboard_ajax_action',
			'dashboard_action' => 'save-subscribed-email',
			'email'            => $email,
		);
		$this->trigger_action( 'dashboard_ajax_action' );
	}

	/**
	 * @param string $plugin
	 *
	 * @return void
	 */
	private function post_dismiss_migrator( $plugin ) {
		$_POST = array(
			'action' => 'frm_dismiss_migrator',
			'nonce'  => wp_create_nonce( 'frm_ajax' ),
			'plugin' => $plugin,
		);
		$this->trigger_action( 'frm_dismiss_migrator' );
	}

	/**
	 * @return array
	 */
	private function get_subscribed_emails() {
		$options = get_option( FrmDashboardController::OPTION_META_NAME, array() );
		return $options['inbox-subscribed-emails'] ?? array();
	}
}
