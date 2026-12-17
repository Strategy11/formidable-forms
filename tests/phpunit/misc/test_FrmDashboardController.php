<?php

/**
 * @group dashboard
 *
 * @covers FrmDashboardController
 */
#[\PHPUnit\Framework\Attributes\Group( 'dashboard' )]
#[\PHPUnit\Framework\Attributes\CoversClass( FrmDashboardController::class )]
class test_FrmDashboardController extends FrmUnitTest {

	/**
	 * @covers FrmDashboardController::get_add_entry_link
	 */
	public function test_get_add_entry_link_with_form_and_no_entries() {
		$this->factory->form->create();
		FrmForm::clear_form_cache();
		$latest_form = FrmForm::get_latest_form();

		$this->assertIsObject( $latest_form, 'A form should exist for the Add Entry link.' );
		$this->assertSame(
			admin_url( 'admin.php?page=formidable-entries&frm_action=new&form=' . $latest_form->id ),
			$this->get_add_entry_link( 0 ),
			'The Add Entry link should open a new entry for the latest form when there are no entries.'
		);
	}

	/**
	 * @covers FrmDashboardController::get_add_entry_link
	 */
	public function test_get_add_entry_link_with_entries() {
		$this->factory->form->create();
		FrmForm::clear_form_cache();

		$this->assertSame( '', $this->get_add_entry_link( 3 ), 'The Add Entry link should be hidden when entries exist.' );
	}

	/**
	 * @covers FrmDashboardController::get_add_entry_link
	 */
	public function test_get_add_entry_link_without_forms() {
		global $wpdb;

		$wpdb->query( $wpdb->prepare( 'UPDATE %i SET status = %s', $wpdb->prefix . 'frm_forms', 'trash' ) );
		FrmForm::clear_form_cache();

		$this->assertEmpty( FrmForm::get_latest_form(), 'No form should be available after trashing every form.' );
		$this->assertSame( '', $this->get_add_entry_link( 0 ), 'The Add Entry link should be hidden when no form exists.' );
	}

	/**
	 * @param int $entry_count Total entries across all forms.
	 *
	 * @return string
	 */
	private function get_add_entry_link( $entry_count ) {
		return $this->run_private_method( array( 'FrmDashboardController', 'get_add_entry_link' ), array( $entry_count ) );
	}
}
