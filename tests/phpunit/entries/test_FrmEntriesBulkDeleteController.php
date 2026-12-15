<?php

/**
 * @group entries
 *
 * @covers FrmEntriesBulkDeleteController
 */
#[\PHPUnit\Framework\Attributes\Group( 'entries' )]
#[\PHPUnit\Framework\Attributes\CoversClass( FrmEntriesBulkDeleteController::class )]
class test_FrmEntriesBulkDeleteController extends FrmUnitTest {

	/**
	 * The request keys a test sets, cleared after each test.
	 *
	 * @var string[]
	 */
	private $request_keys = array(
		'page',
		'form',
		'action',
		'action2',
		'filter_action',
		'item-action',
		'select_all',
		'frm_bulk_delete_nonce',
		's',
		'message',
		'deleted',
		'entry_status',
	);

	public function setUp(): void {
		parent::setUp();
		wp_set_current_user( self::factory()->user->create( array( 'role' => 'administrator' ) ) );
		wp_get_current_user()->add_cap( 'frm_delete_entries' );
	}

	public function tearDown(): void {
		global $pagenow;
		$pagenow = ''; // phpcs:ignore WordPress.WP.GlobalVariablesOverride.Prohibited

		foreach ( $this->request_keys as $key ) {
			unset( $_GET[ $key ], $_POST[ $key ], $_REQUEST[ $key ] );
		}
		unset( $_SERVER['REQUEST_METHOD'] );
		remove_all_filters( 'frm_pre_bulk_delete_entries' );
		remove_all_filters( 'frm_show_delete_all' );
		remove_filter( 'wp_redirect', array( $this, 'stop_redirect' ) );
		remove_action( 'frm_entry_action_route', 'FrmProEntriesController::route' );
		parent::tearDown();
	}

	/**
	 * Without Pro, Lite handles bulk delete. A Pro that handles it on its own, which lacks the
	 * method an updated Pro hooks in with, keeps doing so.
	 */
	public function test_is_enabled_steps_aside_for_an_older_pro() {
		if ( is_callable( 'FrmProEntriesController::delete_all_matching_entries' ) ) {
			$this->markTestSkipped( 'Pro is loaded and up to date, so an older Pro cannot be simulated.' );
		}

		$this->assertTrue( FrmEntriesBulkDeleteController::is_enabled(), 'Lite should handle bulk delete without Pro.' );

		add_action( 'frm_entry_action_route', 'FrmProEntriesController::route' );
		$this->assertFalse( FrmEntriesBulkDeleteController::is_enabled(), 'An older Pro should keep handling bulk delete.' );
		$this->assertFalse( FrmEntriesBulkDeleteController::can_bulk_delete() );
		$this->assertSame( array( 'a' => 'A' ), FrmEntriesBulkDeleteController::add_checkbox_column( array( 'a' => 'A' ) ), 'No checkbox column while Pro adds its own.' );
	}

	public function test_checkbox_column_needs_permission() {
		$columns = FrmEntriesBulkDeleteController::add_checkbox_column( array( 'a' => 'A' ) );
		$this->assertSame( array( 'cb', 'a' ), array_keys( $columns ), 'The checkbox column should come first.' );

		wp_set_current_user( self::factory()->user->create( array( 'role' => 'subscriber' ) ) );
		$this->assertSame( array( 'a' => 'A' ), FrmEntriesBulkDeleteController::add_checkbox_column( array( 'a' => 'A' ) ) );
		$this->assertNull( FrmEntriesBulkDeleteController::get_script_data(), 'The script needs no data without permission.' );
	}

	public function test_deletes_the_ticked_entries() {
		$form_id   = $this->factory->form->create();
		$entry_ids = $this->create_entries( $form_id, 3 );

		$this->set_request(
			array(
				'form'        => $form_id,
				'item-action' => array( $entry_ids[0], $entry_ids[1] ),
			)
		);

		$query = $this->get_redirect_query();

		$this->assertSame( 'bulk_deleted', $query['message'] );
		$this->assertSame( '2', $query['deleted'] );
		$this->assertSame( (string) $form_id, $query['form'], 'The redirect should keep the form.' );
		$this->assertArrayNotHasKey( 'action', $query, 'The redirect should not repeat the action.' );
		$this->assertSame( array( $entry_ids[2] ), $this->get_entry_ids( $form_id ) );
	}

	public function test_refuses_a_missing_nonce() {
		$form_id   = $this->factory->form->create();
		$entry_ids = $this->create_entries( $form_id, 2 );

		$this->set_request(
			array(
				'form'        => $form_id,
				'item-action' => $entry_ids,
			)
		);
		unset( $_POST['frm_bulk_delete_nonce'], $_REQUEST['frm_bulk_delete_nonce'] );

		$this->assertSame( 'bulk_permission_error', $this->get_redirect_query()['message'] );
		$this->assertCount( 2, $this->get_entry_ids( $form_id ), 'Nothing should be deleted.' );
	}

	public function test_refuses_a_user_who_cannot_delete_entries() {
		$form_id   = $this->factory->form->create();
		$entry_ids = $this->create_entries( $form_id, 2 );

		$this->set_request(
			array(
				'form'        => $form_id,
				'item-action' => $entry_ids,
			)
		);
		wp_get_current_user()->remove_cap( 'frm_delete_entries' );
		wp_get_current_user()->remove_role( 'administrator' );

		$this->assertSame( 'bulk_permission_error', $this->get_redirect_query()['message'] );
		$this->assertCount( 2, $this->get_entry_ids( $form_id ) );
	}

	public function test_reports_when_no_entries_are_ticked() {
		$this->set_request( array( 'form' => $this->factory->form->create() ) );
		$this->assertSame( 'no_entries_selected', $this->get_redirect_query()['message'] );
	}

	/**
	 * A delete changes data, so a GET request for one does nothing. Reloading a list URL, or a
	 * request repeated by the server, cannot delete entries.
	 */
	public function test_ignores_a_get_request() {
		$form_id = $this->factory->form->create();
		$this->set_request(
			array(
				'form'        => $form_id,
				'item-action' => $this->create_entries( $form_id, 2 ),
			)
		);
		$_SERVER['REQUEST_METHOD'] = 'GET';

		$this->assertSame( array(), $this->get_redirect_query(), 'A GET request should not be handled.' );
		$this->assertCount( 2, $this->get_entry_ids( $form_id ) );
	}

	/**
	 * The Filter button submits the same form as the bulk actions, and filtering never deletes.
	 */
	public function test_ignores_the_filter_button() {
		$form_id = $this->factory->form->create();
		$this->set_request(
			array(
				'form'          => $form_id,
				'filter_action' => 'Filter',
				'item-action'   => $this->create_entries( $form_id, 1 ),
			)
		);

		$this->assertSame( array(), $this->get_redirect_query() );
		$this->assertCount( 1, $this->get_entry_ids( $form_id ) );
	}

	/**
	 * Select all deletes every entry the list shows, on every page: the form's entries without
	 * spam, and nothing from other forms.
	 */
	public function test_select_all_deletes_every_matching_entry() {
		global $wpdb;

		$form_id   = $this->factory->form->create();
		$other_id  = $this->factory->form->create();
		$entry_ids = $this->create_entries( $form_id, 4 );
		$this->create_entries( $other_id, 2 );
		$wpdb->update( $wpdb->prefix . 'frm_items', array( 'is_draft' => FrmSpamEntriesHelper::SPAM_ENTRY_STATUS ), array( 'id' => $entry_ids[0] ) );
		FrmEntry::clear_cache();

		$this->set_request(
			array(
				'form'       => $form_id,
				'select_all' => '1',
			)
		);

		$this->assertSame( '3', $this->get_redirect_query()['deleted'] );
		$this->assertSame( array( $entry_ids[0] ), $this->get_entry_ids( $form_id ), 'The spam entry should be kept.' );
		$this->assertCount( 2, $this->get_entry_ids( $other_id ), 'Another form should keep its entries.' );
	}

	public function test_select_all_needs_a_form() {
		$this->set_request( array( 'select_all' => '1' ) );
		$this->assertSame( 'no_entries_selected', $this->get_redirect_query()['message'] );
	}

	public function test_select_all_respects_frm_show_delete_all() {
		$form_id = $this->factory->form->create();
		$this->create_entries( $form_id, 2 );
		add_filter( 'frm_show_delete_all', '__return_false' );

		$this->set_request(
			array(
				'form'       => $form_id,
				'select_all' => '1',
			)
		);

		$this->assertSame( 'bulk_permission_error', $this->get_redirect_query()['message'] );
		$this->assertCount( 2, $this->get_entry_ids( $form_id ) );
	}

	/**
	 * A site that hides deleting every entry should not see the select all option either.
	 */
	public function test_script_data_hides_select_all_with_frm_show_delete_all() {
		$form_id      = $this->factory->form->create();
		$_GET['form'] = $form_id;
		$data         = FrmEntriesBulkDeleteController::get_script_data();
		$this->assertTrue( $data['selectAll'], 'Select all should be offered on a form\'s list.' );
		$this->assertNotSame( '', $data['selectAllNonce'] );

		$filtered_form_id = 0;
		add_filter(
			'frm_show_delete_all',
			function ( $show, $filter_form_id ) use ( &$filtered_form_id ) {
				$filtered_form_id = $filter_form_id;
				return false;
			},
			10,
			2
		);

		$data = FrmEntriesBulkDeleteController::get_script_data();
		$this->assertFalse( $data['selectAll'], 'Select all should be hidden when frm_show_delete_all returns false.' );
		$this->assertSame( '', $data['selectAllNonce'] );
		$this->assertSame( $form_id, $filtered_form_id, 'The filter should receive the form ID.' );
	}

	/**
	 * Select all is not offered in the Spam tab, so a request from it only deletes ticked rows.
	 */
	public function test_select_all_is_ignored_in_the_spam_tab() {
		$form_id = $this->factory->form->create();
		$this->create_entries( $form_id, 2 );

		$this->set_request(
			array(
				'form'         => $form_id,
				'select_all'   => '1',
				'entry_status' => FrmSpamEntriesController::TAB_VALUE,
			)
		);

		$query = $this->get_redirect_query();
		$this->assertSame( 'no_entries_selected', $query['message'] );
		$this->assertSame( FrmSpamEntriesController::TAB_VALUE, $query['entry_status'], 'The redirect should stay on the Spam tab.' );
		$this->assertCount( 2, $this->get_entry_ids( $form_id ) );
	}

	/**
	 * Pro can delete the entries itself, and Lite then reports the number Pro returns.
	 */
	public function test_pre_filter_can_delete_the_entries_instead() {
		$form_id   = $this->factory->form->create();
		$entry_ids = $this->create_entries( $form_id, 2 );
		$received  = array();

		add_filter(
			'frm_pre_bulk_delete_entries',
			function ( $deleted, $args ) use ( &$received ) {
				$received = $args;
				return 7;
			},
			10,
			2
		);

		$this->set_request(
			array(
				'form'       => $form_id,
				'select_all' => '1',
			)
		);

		$this->assertSame( '7', $this->get_redirect_query()['deleted'] );
		$this->assertSame( $entry_ids, $this->get_entry_ids( $form_id ), 'Lite should not delete what the filter handled.' );
		$this->assertTrue( $received['select_all'] );
		$this->assertSame( $form_id, $received['form_id'] );
		$this->assertSame( array(), $received['entry_ids'] );
	}

	public function test_list_notices() {
		$_GET['message'] = 'bulk_deleted';
		$_GET['deleted'] = '1';
		$this->assertSame( array( '1 entry was deleted.', array() ), FrmEntriesBulkDeleteController::get_list_notices() );

		$_GET['deleted'] = '3';
		$this->assertSame( '3 entries were deleted.', FrmEntriesBulkDeleteController::get_list_notices()[0] );

		$_GET['message'] = 'no_entries_selected';
		$this->assertSame( array( '', array( 'No entries were selected.' ) ), FrmEntriesBulkDeleteController::get_list_notices() );

		$_GET['message'] = 'something_else';
		$this->assertSame( array( '', array() ), FrmEntriesBulkDeleteController::get_list_notices() );
	}

	/**
	 * @param array $values The posted fields, besides the action and nonce.
	 *
	 * @return void
	 */
	private function set_request( $values ) {
		$values = array_merge(
			array(
				'action'                => 'bulk_delete',
				'action2'               => '-1',
				'frm_bulk_delete_nonce' => wp_create_nonce( FrmEntriesBulkDeleteController::NONCE ),
			),
			$values
		);

		global $pagenow;
		$pagenow = 'admin.php'; // phpcs:ignore WordPress.WP.GlobalVariablesOverride.Prohibited

		$_SERVER['REQUEST_METHOD'] = 'POST';
		$_GET['page']              = 'formidable-entries';
		$_REQUEST['page']          = 'formidable-entries';

		if ( isset( $values['entry_status'] ) ) {
			// The tab is part of the list's URL.
			$_GET['entry_status'] = $values['entry_status'];
		}

		foreach ( $values as $key => $value ) {
			$_POST[ $key ]    = $value;
			$_REQUEST[ $key ] = $value;
		}
	}

	/**
	 * Run the bulk delete handler and return the query of the URL it redirected to.
	 *
	 * @return array Empty when it did not redirect.
	 */
	private function get_redirect_query() {
		add_filter( 'wp_redirect', array( $this, 'stop_redirect' ) );

		try {
			FrmEntriesBulkDeleteController::maybe_bulk_delete();
		} catch ( RuntimeException $e ) {
			parse_str( (string) wp_parse_url( $e->getMessage(), PHP_URL_QUERY ), $query );
			return $query;
		} finally {
			remove_filter( 'wp_redirect', array( $this, 'stop_redirect' ) );
		}

		return array();
	}

	/**
	 * Stop a redirect before exit, carrying the location out in the exception.
	 *
	 * @param string $location The redirect location.
	 *
	 * @throws RuntimeException When there is a location to redirect to.
	 *
	 * @return string
	 */
	public function stop_redirect( $location ) {
		if ( $location ) {
			throw new RuntimeException( $location ); // phpcs:ignore WordPress.Security.EscapeOutput.ExceptionNotEscaped
		}

		return $location;
	}

	/**
	 * @param int $form_id
	 * @param int $count
	 *
	 * @return int[]
	 */
	private function create_entries( $form_id, $count ) {
		$entry_ids = array();

		for ( $index = 0; $index < $count; $index++ ) {
			$entry_ids[] = (int) $this->factory->entry->create(
				array(
					'form_id'   => $form_id,
					'item_meta' => array(),
				)
			);
		}

		return $entry_ids;
	}

	/**
	 * @param int $form_id
	 *
	 * @return int[]
	 */
	private function get_entry_ids( $form_id ) {
		FrmEntry::clear_cache();
		return array_map( 'intval', FrmDb::get_col( 'frm_items', array( 'form_id' => $form_id ), 'id', array( 'order_by' => 'id ASC' ) ) );
	}
}
