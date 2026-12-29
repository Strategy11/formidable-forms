<?php

/**
 * @group database
 *
 * @covers FrmDb
 */
#[\PHPUnit\Framework\Attributes\Group( 'database' )]
#[\PHPUnit\Framework\Attributes\CoversClass( FrmDb::class )]
class test_FrmDb extends FrmUnitTest {

	/**
	 * Count queries omit the implicit limit while scalar queries and explicit limits keep it.
	 */
	public function test_count_limits() {
		global $wpdb;

		$form_id = $this->factory->form->create();
		$this->factory->entry->create( array( 'form_id' => $form_id ) );
		$this->factory->entry->create( array( 'form_id' => $form_id ) );
		$where = array( 'form_id' => $form_id );

		$this->assertSame( 2, FrmDb::get_count( 'frm_items', $where ) );
		$this->assertStringNotContainsString( 'LIMIT', $wpdb->last_query );
		$this->assertSame( 2, FrmDb::get_count( 'frm_items', $where, array( 'limit' => 1 ) ) );
		$this->assertStringContainsString( 'LIMIT 1', $wpdb->last_query );
		$this->assertSame( 2, FrmDb::get_count( 'frm_items', $where, array( 'group_by' => 'form_id' ) ) );
		$this->assertStringContainsString( 'LIMIT 1', $wpdb->last_query );
		FrmDb::get_var( 'frm_items', $where );
		$this->assertStringContainsString( 'LIMIT 1', $wpdb->last_query );
	}

	/**
	 * @dataProvider datetime_conditions
	 */
	#[\PHPUnit\Framework\Attributes\DataProvider( 'datetime_conditions' )]
	public function test_datetime_conditions_preserve_search_compatibility( $key, $value, $cast ) {
		$args = array( $key => $value );
		FrmDb::get_where_clause_and_values( $args );
		$this->assertSame( $cast, str_contains( $args['where'], 'CAST(' ), 'Only complete, valid datetime comparisons should avoid the cast.' );
	}

	public static function datetime_conditions() {
		yield 'lower bound' => array( 'created_at >', '2026-09-29 00:00:00', false );
		yield 'upper bound' => array( 'updated_at <', '2026-09-29 23:59:59', false );
		yield 'qualified column' => array( 'it.created_at >', '2026-09-29 00:00:00', false );
		yield 'strict comparison' => array( 'created_at >-', '2026-09-29 00:00:00', false );
		yield 'explicit comparison' => array( 'created_at >=-', '2026-09-29 00:00:00', false );
		yield 'equality' => array( 'created_at', '2026-09-29 00:00:00', false );
		yield 'leap day' => array( 'created_at >', '2024-02-29 00:00:00', false );
		yield 'text search' => array( 'created_at LIKE', 'multi', true );
		yield 'partial date search' => array( 'created_at LIKE', '2026-09', true );
		yield 'complete date search' => array( 'created_at LIKE', '2026-09-29 00:00:00', true );
		yield 'partial comparison' => array( 'created_at >', '2026-09', true );
		yield 'date only' => array( 'created_at >', '2026-09-29', true );
		yield 'invalid leap day' => array( 'created_at >', '2026-02-29 00:00:00', true );
		yield 'invalid time' => array( 'created_at >', '2026-09-29 24:00:00', true );
		yield 'zero date' => array( 'created_at >', '0000-00-00 00:00:00', true );
		yield 'out of range year' => array( 'created_at >', '0999-09-29 00:00:00', true );
		yield 'trailing newline' => array( 'created_at >', "2026-09-29 00:00:00\n", true );
		yield 'array' => array( 'created_at', array( '2026-09-29 00:00:00' ), true );
		yield 'null' => array( 'created_at', null, true );
		yield 'numeric' => array( 'created_at >', 0, true );
		yield 'expression' => array( 'DATE(created_at) >', '2026-09-29 00:00:00', true );
	}

	public function test_datetime_count_matches_cast_at_boundaries() {
		global $wpdb;

		$form_id = $this->factory->form->create();

		foreach ( array( '2026-09-28 23:59:59', '2026-09-29 00:00:00', '2026-09-29 00:00:01' ) as $date ) {
			$this->factory->entry->create(
				array(
					'form_id'    => $form_id,
					'created_at' => $date,
				)
			);
		}

		$args       = array(
			'form_id'        => $form_id,
			'created_at >'   => '2026-09-29 00:00:00',
			'is_draft'       => 0,
			'parent_item_id' => 0,
		);
		$count      = FrmDb::get_count( 'frm_items', $args );
		$cast_count = $wpdb->get_var(
			$wpdb->prepare(
				'SELECT COUNT(*) FROM %i WHERE form_id = %d AND CAST(created_at AS CHAR) >= %s AND is_draft = 0 AND parent_item_id = 0',
				$wpdb->prefix . 'frm_items',
				$form_id,
				'2026-09-29 00:00:00'
			)
		);
		$this->assertSame( '', $wpdb->last_error, 'The datetime count should run without a database error.' );
		$this->assertSame( 2, $count, 'The inclusive lower bound should include the exact boundary.' );
		$this->assertSame( (int) $cast_count, $count, 'Native comparisons should preserve the count returned by the cast.' );
	}

	public function test_esc_order() {
		$orders = array(
			'it.created_at ASC'          => ' ORDER BY it.created_at asc',
			'(select+sleep(3)) #'        => ' ORDER BY select+sleep3 asc',
			'count(*) DESC'              => ' ORDER BY count(*) desc',
			'field_order DESC'           => ' ORDER BY field_order desc',
			' ORDER BY field_order DESC' => ' ORDER BY field_order desc',
			'meta_value'                 => ' ORDER BY meta_value ',
			'meta_1754+0 asc'            => ' ORDER BY meta_1754+0 asc',
		);

		foreach ( $orders as $start => $expected ) {
			$actual = FrmDb::esc_order( $start );
			$this->assertSame( $expected, $actual );
		}
	}

	/**
	 * @covers FrmDb::esc_limit
	 */
	public function test_esc_limit() {
		$limits = array(
			''                          => '',
			'10'                        => ' LIMIT 10',
			' LIMIT 10'                 => ' LIMIT 10',
			'5, 10'                     => ' LIMIT 5,10',
			'limit 5,10'                => ' LIMIT 5,10',
			'1 procedure analyse(1,1)'  => '',
			'1 into outfile "/tmp/x"'   => '',
			'1,2 into outfile "/tmp/x"' => '',
			'1,2,3'                     => '',
			'-1'                        => '',
			'1e5'                       => '',
			'1.5'                       => '',
			'5,'                        => '',
			'abc'                       => '',
		);

		foreach ( $limits as $start => $expected ) {
			$this->assertSame( $expected, FrmDb::esc_limit( (string) $start ), 'Failed for: ' . $start );
		}

		$this->assertSame( ' LIMIT 10', FrmDb::esc_limit( 10 ) );
	}

	public function test_db_column_exists() {
		$this->assertTrue( FrmDb::db_column_exists( 'frm_fields', 'field_key' ) );
		$this->assertTrue( FrmDb::db_column_exists( 'frm_items', 'is_draft' ) );
		$this->assertFalse( FrmDb::db_column_exists( 'frm_fields', 'missing_column' ) );
	}

	/**
	 * Queries that differ only in operator, column, JOIN or null must not share a cached result.
	 */
	public function test_get_var_cache_keys_cover_the_whole_query() {
		global $wpdb;

		$form_id  = $this->factory->form->create();
		$entry_id = $this->factory->entry->create( array( 'form_id' => $form_id ) );
		$ids      = array( $entry_id );
		$items    = $wpdb->prefix . 'frm_items i';

		$in     = array(
			'form_id' => $form_id,
			'id'      => $ids,
		);
		$not_in = array(
			'form_id' => $form_id,
			'id NOT'  => $ids,
		);
		$this->assertSame( 1, FrmDb::get_count( 'frm_items', $in ) );
		$this->assertSame( 0, FrmDb::get_count( 'frm_items', $not_in ) );

		$this->assertCount( 1, FrmDb::get_col( 'frm_items', array( 'id' => $ids ) ) );
		$this->assertCount( 0, FrmDb::get_col( 'frm_items', array( 'parent_item_id' => $ids ) ) );

		$join = $items . ' INNER JOIN ' . $wpdb->prefix . 'frm_forms f ON i.form_id = f.id';
		$this->assertCount( 1, FrmDb::get_col( $join, array( 'i.id' => $entry_id ), 'i.id' ) );
		$this->assertCount( 0, FrmDb::get_col( $join . ' AND f.id = 0', array( 'i.id' => $entry_id ), 'i.id' ) );

		$empty = array(
			'id'          => $entry_id,
			'description' => '',
		);
		$null  = array(
			'id'          => $entry_id,
			'description' => null,
		);
		$this->assertSame( 0, FrmDb::get_count( 'frm_items', $empty ) );

		$wpdb->update( $wpdb->prefix . 'frm_items', array( 'description' => null ), array( 'id' => $entry_id ) );
		FrmDb::cache_delete_group( 'frm_item' );

		$this->assertSame( 0, FrmDb::get_count( 'frm_items', $empty ) );
		$this->assertSame( 1, FrmDb::get_count( 'frm_items', $null ) );
	}

	/**
	 * Graph queries that differ only in the date operator must not share a cached result.
	 */
	public function test_associative_array_results_cache_keys_include_the_operator() {
		$form_id = $this->factory->form->create();
		$date    = '2026-12-10 12:00:00';
		$before  = $this->factory->entry->create( array( 'form_id' => $form_id ) );
		$after   = $this->factory->entry->create( array( 'form_id' => $form_id ) );
		$this->set_created_at( $before, '2026-12-01 09:00:00' );
		$this->set_created_at( $after, '2026-12-20 09:00:00' );

		$newer = array(
			'form_id'      => $form_id,
			'created_at >' => $date,
		);
		$older = array(
			'form_id'      => $form_id,
			'created_at <' => $date,
		);

		$this->assertSame( array( $after ), array_keys( FrmDb::get_associative_array_results( 'id, form_id', 'frm_items', $newer ) ) );
		$this->assertSame( array( $before ), array_keys( FrmDb::get_associative_array_results( 'id, form_id', 'frm_items', $older ) ) );
	}

	/**
	 * A repeated query is still read from the cache, including LIKE queries.
	 */
	public function test_repeated_queries_are_cached() {
		global $wpdb;

		$where = array( 'name LIKE' => 'cache-key-test' );
		FrmDb::get_col( 'frm_forms', $where );
		FrmDb::get_associative_array_results( 'id, name', 'frm_forms', $where );
		$queries = $wpdb->num_queries;

		FrmDb::get_col( 'frm_forms', $where );
		FrmDb::get_associative_array_results( 'id, name', 'frm_forms', $where );

		$this->assertSame( $queries, $wpdb->num_queries );
	}

	/**
	 * An XML import clears the cached style ID lookups.
	 */
	public function test_import_clears_style_id_cache() {
		global $wpdb;

		$form_id = $this->factory->form->create();
		$wpdb->update( $wpdb->prefix . 'frm_forms', array( 'options' => serialize( array( 'old_style' => 'imported-style' ) ) ), array( 'id' => $form_id ) );

		$where = array(
			'post_name' => 'imported-style',
			'post_type' => FrmStylesController::$post_type,
		);
		$this->assertNull( FrmDb::get_var( 'posts', $where, 'ID' ) );

		$style_id = $this->factory->post->create(
			array(
				'post_type' => FrmStylesController::$post_type,
				'post_name' => 'imported-style',
			)
		);

		$method = new ReflectionMethod( 'FrmXMLHelper', 'clear_forms_style_caches' );
		$method->setAccessible( true );
		$method->invoke( null, array( $form_id ) );

		$this->assertSame( (string) $style_id, FrmDb::get_var( 'posts', $where, 'ID' ) );
	}

	/**
	 * @param int    $entry_id
	 * @param string $date
	 */
	private function set_created_at( $entry_id, $date ) {
		global $wpdb;
		$wpdb->update( $wpdb->prefix . 'frm_items', array( 'created_at' => $date ), array( 'id' => $entry_id ) );
	}
}
