<?php

/**
 * @group entries
 *
 * @covers FrmEntry
 */
#[\PHPUnit\Framework\Attributes\Group( 'entries' )]
#[\PHPUnit\Framework\Attributes\CoversClass( FrmEntry::class )]
class test_FrmEntry extends FrmUnitTest {

	public static function wpSetUpBeforeClass() {
		$_POST = array();
		self::empty_tables();
		self::frm_install();
	}

	public function test_entry_order_validation() {
		$method = new ReflectionMethod( FrmEntry::class, 'sanitize_entry_order' );
		$method->setAccessible( true );

		$orders = array(
			'it.created_at desc, it.id desc',
			'parent_item_id desc, id asc',
			'meta_42+0 asc',
			'field(it.id,9,5,3)',
			'it.id=9 desc, it.id=5 desc',
			'rand()',
		);

		foreach ( $orders as $order ) {
			$this->assertSame( ' ORDER BY ' . $order, $method->invoke( null, 'ORDER BY ' . strtoupper( $order ) ), 'Preserve ' . $order . '.' );
		}

		$invalid = array(
			'id desc extra',
			'id, unknown',
			'field(it.id,1,x)',
			'meta_4+2',
			'id asc,',
			'it.id, (SELECT SLEEP(1))',
			'it.id /* comment */ desc',
			'it.id desc; DROP TABLE wp_frm_items',
		);

		foreach ( $invalid as $order ) {
			$this->assertSame( '', $method->invoke( null, ' ORDER BY ' . $order ), 'Discard the entire invalid sort.' );
		}
	}

	public function test_getAll_discards_invalid_order() {
		$form       = $this->factory->form->get_object_by_id( $this->contact_form_key );
		$entry_data = $this->factory->field->generate_entry_array( $form );
		$this->factory->entry->create_many( 3, $entry_data );

		$where   = array( 'it.form_id' => $form->id );
		$queries = array();
		$capture = static function ( $query ) use ( &$queries ) {
			if ( str_contains( $query, 'frm_items it' ) ) {
				$queries[] = $query;
			}
			return $query;
		};

		add_filter( 'query', $capture );

		wp_cache_flush();
		FrmEntry::getAll( $where, ' ORDER BY it.id, (SELECT SLEEP(1))' );

		wp_cache_flush();
		FrmEntry::getAll( $where, ' ORDER BY it.created_at DESC, it.id DESC' );

		remove_filter( 'query', $capture );

		$this->assertCount( 2, $queries, 'Each getAll() call should run one entries query.' );
		$this->assertStringNotContainsString( 'SLEEP', $queries[0], 'An injected sort must not reach the query.' );
		$this->assertStringNotContainsString( 'ORDER BY', $queries[0], 'An invalid sort is dropped entirely.' );
		$this->assertStringContainsString( 'ORDER BY it.created_at desc, it.id desc', $queries[1], 'A valid compound sort is kept.' );
	}

	public function test_is_duplicate() {
		$form = $this->factory->form->get_object_by_id( $this->contact_form_key );
		$this->assertNotEmpty( $form, 'Form not found with id ' . $this->contact_form_key );
		$entry_data = $this->factory->field->generate_entry_array( $form );
		$entry      = $this->factory->entry->create_object( $entry_data );

		$this->assertNotEmpty( $entry );
		$this->assertIsNumeric( $entry );

		$entry = $this->factory->entry->create_object( $entry_data );
		$this->assertEmpty( $entry, 'Failed to detect duplicate entry' );

		// test an empty field in second entry: A + B != A
		$website_field = $this->factory->field->get_id_by_key( 'contact-website' );
		$entry_data    = $this->factory->field->generate_entry_array( $form );
		$entry         = $this->factory->entry->create_object( $entry_data );

		$this->assertNotEmpty( $entry, 'False Positive duplicate entry (A + B != A)' );

		unset( $entry_data['item_meta'][ $website_field ] );
		$entry = $this->factory->entry->create_object( $entry_data );
		$this->assertNotEmpty( $entry, 'False Positive for duplicate entry' );

		// test an empty field in first entry: A != A + B
		$entry_data = $this->factory->field->generate_entry_array( $form );
		unset( $entry_data['item_meta'][ $website_field ] );
		$this->factory->entry->create_object( $entry_data );
		$entry_data['item_meta'][ $website_field ] = 'http://test.com';
		$entry                                     = $this->factory->entry->create_object( $entry_data );
		$this->assertNotEmpty( $entry, 'False Positive for duplicate entry (A != A + B)' );
	}

	public function test_getAll() {
		$form       = $this->factory->form->get_object_by_id( $this->contact_form_key );
		$entry_data = $this->factory->field->generate_entry_array( $form );
		$this->factory->entry->create_many( 10, $entry_data );

		// Test with $meta = false.
		$items = FrmEntry::getAll( array( 'it.form_id' => $form->id ) );
		$this->assertGreaterThanOrEqual( 10, count( $items ), 'There should be more entries in form ' . $form->id );

		$first_item = reset( $items );

		$this->assertIsObject( $first_item );
		$this->assertObjectNotHasProperty( 'metas', $first_item, 'Entries should not include metas unless $meta = true is set.' );

		// Test with $meta = true.
		$items      = FrmEntry::getAll( array( 'it.form_id' => $form->id ), '', '', true, false );
		$first_item = reset( $items );

		$this->assertIsObject( $first_item );
		$this->assertNotEmpty( $first_item->metas );
		$this->assertIsArray( $first_item->metas );

		$email_field = FrmField::getOne( 'contact-email' );
		$this->assertArrayHasKey( $email_field->id, $first_item->metas );

		$email = $first_item->metas[ $email_field->id ];
		$this->assertIsString( $email );
		$this->assertStringContainsString( '@', $email );

		// Test $meta = true with a serialized array in a checkbox field.
		$form_id           = $this->factory->form->create();
		$checkbox_field_id = $this->factory->field->create(
			array(
				'form_id' => $form_id,
				'type'    => 'checkbox',
				'options' => serialize( array( 'Option 1', 'Option 2', 'Option 3' ) ),
			)
		);

		$entry_data                                    = $this->factory->field->generate_entry_array( FrmForm::getOne( $form_id ) );
		$entry_data['item_meta'][ $checkbox_field_id ] = array( 'Option 1', 'Option 2' );
		$this->factory->entry->create( $entry_data );

		$items = FrmEntry::getAll( array( 'it.form_id' => $form_id ), '', '', true, false );
		$item  = reset( $items );

		$this->assertIsObject( $item );
		$this->assertNotEmpty( $item->metas );
		$this->assertIsArray( $item->metas );
		$this->assertArrayHasKey( $checkbox_field_id, $item->metas );

		$checkbox_value = $item->metas[ $checkbox_field_id ];
		$this->assertIsArray( $checkbox_value );
		$this->assertSame( array( 'Option 1', 'Option 2' ), $checkbox_value );
	}

	/**
	 * @covers FrmEntry::update
	 */
	public function test_update_keeps_columns_that_are_not_passed() {
		$form_id  = $this->factory->form->create();
		$entry_id = $this->create_named_entry( $form_id );

		$this->update_in_new_request( $entry_id, array( 'name' => 'Renamed' ) );
		$entry = FrmEntry::getOne( $entry_id );
		$this->assertSame( $form_id, (int) $entry->form_id );
		$this->assertSame( 'Renamed', $entry->name );

		$this->update_in_new_request( $entry_id, array( 'form_id' => $form_id ) );
		$this->assertSame( 'Renamed', FrmEntry::getOne( $entry_id )->name );

		$this->update_in_new_request( $entry_id, array( 'item_name' => '' ) );
		$this->assertSame( '', FrmEntry::getOne( $entry_id )->name, 'A blank name that is passed should be saved.' );
	}

	/**
	 * @param int $form_id
	 *
	 * @return int
	 */
	private function create_named_entry( $form_id ) {
		return $this->factory->entry->create(
			array(
				'form_id' => $form_id,
				'name'    => 'Original',
			)
		);
	}

	/**
	 * Updates are skipped for entries already saved in the same request.
	 *
	 * @param int   $entry_id
	 * @param array $values
	 */
	private function update_in_new_request( $entry_id, $values ) {
		global $frm_vars;
		$frm_vars['saved_entries'] = array();

		$this->assertNotFalse( FrmEntry::update( $entry_id, $values ) );
	}
}
