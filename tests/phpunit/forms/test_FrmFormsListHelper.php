<?php

/**
 * @group forms
 *
 * @covers FrmFormsListHelper
 */
#[\PHPUnit\Framework\Attributes\Group( 'forms' )]
#[\PHPUnit\Framework\Attributes\CoversClass( FrmFormsListHelper::class )]
class test_FrmFormsListHelper extends FrmUnitTest {

	/**
	 * @dataProvider date_search_terms
	 */
	#[\PHPUnit\Framework\Attributes\DataProvider( 'date_search_terms' )]
	public function test_prepare_items_skips_impossible_date_searches( $term, $date_search ) {
		global $wpdb;

		$this->set_current_user_to_1();
		$form          = $this->factory->form->create_and_get(
			array(
				'name'       => 'multi test',
				'created_at' => '2026-09-29 12:30:00',
			)
		);
		$request       = $_REQUEST;
		$_REQUEST['s'] = $term;
		$queries       = array();
		$capture_query = static function ( $query ) use ( &$queries ) {
			$queries[] = $query;
			return $query;
		};
		add_filter( 'query', $capture_query );

		try {
			$list_helper = new FrmFormsListHelper( array( 'params' => FrmForm::get_admin_params( $form->id ) ) );
			$list_helper->prepare_items();
			$this->assertSame( '', $wpdb->last_error, 'Form searches should run without datetime errors.' );
			$this->assertContains(
				(string) $form->id,
				array_map( 'strval', wp_list_pluck( $list_helper->items, 'id' ) ),
				'Text and partial-date searches should still find the form.'
			);
			$this->assertSame(
				$date_search,
				str_contains( implode( '\n', $queries ), 'CAST(created_at as CHAR)' ),
				'Only terms that can occur in a datetime should search the date column.'
			);
		} finally {
			remove_filter( 'query', $capture_query );
			$_REQUEST = $request;
		}
	}

	public static function date_search_terms() {
		yield 'text' => array( 'multi', false );
		yield 'partial date' => array( '2026-09', true );
		yield 'partial time' => array( '12:30', true );
	}

	/**
	 * The entries column reads one batched count per page and matches the per-form count.
	 */
	public function test_prepare_items_batches_entry_counts() {
		$this->set_current_user_to_1();
		$form_ids = $this->create_forms_with_entries();
		$counts   = $this->get_entry_column_counts( $form_ids );

		$this->assertSame( array( 0, 2, 3 ), array_values( $counts['values'] ), 'Spam entries should be excluded and drafts counted.' );

		foreach ( $form_ids as $form_id ) {
			$this->assertSame( (int) FrmEntry::getRecordCount( $form_id ), $counts['values'][ $form_id ] );
		}

		$this->assertSame( array(), $counts['queries'], 'The entries column should not run a count query per form.' );
	}

	/**
	 * A frm_exclude_spam_entries filter keeps the per-form count, so spam entries are counted when the filter allows them.
	 */
	public function test_prepare_items_uses_per_form_count_when_spam_filter_is_set() {
		$this->set_current_user_to_1();
		$form_ids = $this->create_forms_with_entries();
		add_filter( 'frm_exclude_spam_entries', '__return_false' );

		try {
			$counts = $this->get_entry_column_counts( $form_ids );
		} finally {
			remove_filter( 'frm_exclude_spam_entries', '__return_false' );
		}

		$this->assertSame( array( 0, 2, 4 ), array_values( $counts['values'] ), 'The filter should include the spam entry.' );
		$this->assertCount( count( $form_ids ), $counts['queries'], 'Each form should fall back to its own count query.' );
	}

	/**
	 * Creates three forms with 0, 2 and 4 entries. The last form has one spam entry and one draft.
	 *
	 * @return int[]
	 */
	private function create_forms_with_entries() {
		$form_ids = array();

		foreach ( array( 'empty', 'two', 'mixed' ) as $name ) {
			$form_ids[] = $this->factory->form->create( array( 'name' => 'batchcount ' . $name ) );
		}

		$statuses = array(
			array( $form_ids[1], 0 ),
			array( $form_ids[1], 0 ),
			array( $form_ids[2], 0 ),
			array( $form_ids[2], 0 ),
			array( $form_ids[2], 1 ),
			array( $form_ids[2], FrmSpamEntriesHelper::SPAM_ENTRY_STATUS ),
		);

		foreach ( $statuses as $status ) {
			$entry_id = $this->factory->entry->create( array( 'form_id' => $status[0] ) );

			if ( $status[1] ) {
				$this->assertTrue( FrmSpamEntriesHelper::try_set_status( $entry_id, $status[1] ) );
			}
		}

		return $form_ids;
	}

	/**
	 * Prepares the forms list page and reads the entries column of each form.
	 *
	 * @param int[] $form_ids The forms to read.
	 *
	 * @return array The count shown per form and the entry count queries run while reading the column.
	 */
	private function get_entry_column_counts( $form_ids ) {
		global $wpdb;

		$request       = $_REQUEST;
		$_REQUEST['s'] = 'batchcount';
		$queries       = array();
		$capture_query = static function ( $query ) use ( &$queries, $wpdb ) {
			if ( str_contains( $query, 'COUNT(' ) && str_contains( $query, $wpdb->prefix . 'frm_items' ) ) {
				$queries[] = $query;
			}
			return $query;
		};

		try {
			$list_helper = new FrmFormsListHelper( array( 'params' => FrmForm::get_admin_params() ) );
			$list_helper->prepare_items();
			$items = array();

			foreach ( $list_helper->items as $item ) {
				$items[ (int) $item->id ] = $item;
			}

			$this->assertEmpty( array_diff_key( array_flip( $form_ids ), $items ), 'Every test form should be on the list page.' );

			add_filter( 'query', $capture_query );
			$values = array();

			foreach ( $form_ids as $form_id ) {
				$html               = $this->run_private_method( array( $list_helper, 'get_entries_column_value' ), array( $items[ $form_id ] ) );
				$values[ $form_id ] = (int) wp_strip_all_tags( $html );
			}
		} finally {
			remove_filter( 'query', $capture_query );
			$_REQUEST = $request;
		}

		return compact( 'values', 'queries' );
	}

	public function test_get_posts_contain_form() {
		$form = $this->factory->form->create_and_get();

		$post_with_form = $this->factory->post->create(
			array(
				'post_type'    => 'page',
				'post_status'  => 'publish',
				'post_content' => 'Before [formidable id=' . $form->id . '] after',
			)
		);

		$post_without_form = $this->factory->post->create(
			array(
				'post_type'    => 'page',
				'post_status'  => 'publish',
				'post_content' => 'No form embedded here',
			)
		);

		$list_helper = new FrmFormsListHelper(
			array( 'params' => FrmForm::get_admin_params( $form->id ) )
		);

		$posts    = $this->run_private_method( array( $list_helper, 'get_posts_contain_form' ), array( $form ) );
		$post_ids = array_map( 'intval', wp_list_pluck( $posts, 'ID' ) );

		$this->assertContains( $post_with_form, $post_ids );
		$this->assertNotContains( $post_without_form, $post_ids );
	}

	/**
	 * @covers FrmFormsListHelper::print_column_headers
	 */
	public function test_checkbox_column_header_is_th() {
		$this->set_user_by_role( 'administrator' );
		$this->set_admin_screen( 'admin.php?page=formidable' );
		FrmFormsController::maybe_load_listing_hooks();

		// Prime WP core's per-screen `get_column_headers()` cache the same way admin-header.php's
		// Screen Options rendering does in a real page load, before the list table's own instance
		// filter is registered - otherwise that instance filter (a back-compat no-op) runs second
		// and wipes the controller's real columns back to an empty array.
		get_column_headers( 'toplevel_page_formidable' );

		$list_helper = new FrmFormsListHelper(
			array(
				'params' => FrmForm::get_admin_params( 0 ),
				'screen' => 'toplevel_page_formidable',
			)
		);
		$list_helper->prepare_items();

		ob_start();
		$list_helper->display();
		$html  = ob_get_clean();
		$thead = substr( $html, 0, strpos( $html, '</thead>' ) );

		$this->assertMatchesRegularExpression(
			'/<th[^>]*scope="col"[^>]*id=[\'"]cb[\'"][^>]*>/',
			$thead,
			'The cb column header cell must be a real <th scope="col">, not a <td>, for IBM table_headers_exists.'
		);
	}

	/**
	 * The footer hides header labels when there are fewer than 5 forms, but each header cell keeps a name.
	 */
	public function test_footer_headers_keep_screen_reader_labels_with_few_items() {
		$this->set_current_user_to_1();
		$form        = $this->factory->form->create_and_get();
		$list_helper = new FrmFormsListHelper( array( 'params' => FrmForm::get_admin_params( $form->id ) ) );

		$list_helper->items       = array( $form );
		$list_helper->total_items = 1;
		$this->set_private_property(
			$list_helper,
			'_column_headers',
			array(
				array(
					'cb'   => '<input type="checkbox" />',
					'name' => 'Form Title',
					'id'   => 'ID',
				),
				array(),
				array( 'name' => array( 'name', false ) ),
				'name',
			)
		);

		ob_start();
		$list_helper->print_column_headers( false );
		$footer = ob_get_clean();

		$this->assertStringContainsString( '<span class="screen-reader-text">Form Title</span></th>', $footer, 'The sortable footer header should keep its label.' );
		$this->assertStringContainsString( '<span class="screen-reader-text">ID</span></th>', $footer, 'The footer header should keep its label.' );
		$this->assertStringNotContainsString( '<a href=', $footer, 'The hidden footer header should not contain a focusable sort link.' );
		$this->assertStringNotContainsString( 'type="checkbox"', $footer, 'The footer checkbox cell should not render a checkbox.' );
		$this->assertMatchesRegularExpression(
			'/<th[^>]*column-cb[^>]*><span class="screen-reader-text">Select All<\/span><\/th>/',
			$footer,
			'The footer checkbox header cell should keep a screen reader name.'
		);
	}
}
