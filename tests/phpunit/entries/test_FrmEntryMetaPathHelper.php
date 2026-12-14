<?php

class test_FrmEntryMetaPathHelper extends FrmUnitTest {

	public function test_nested_reads_and_writes_preserve_other_rows() {
		$_POST['item_meta'] = array(
			10 => array(
				0 => array(
					20 => array(
						0 => array( 30 => 'First' ),
						1 => array( 30 => 'Second' ),
					),
				),
			),
			40 => wp_slash( 'A \\ B' ),
		);
		$args               = array( 'item_meta_path' => array( 10, 0, 20, 0 ) );
		$field              = (object) array( 'id' => 30 );
		$this->assertTrue( FrmEntriesHelper::value_is_posted( $field, $args ), 'A field at the nested path should be posted.' );
		$this->assertSame( 'First', FrmEntriesHelper::get_posted_meta( 30, $args ), 'The helper should read the requested nested row.' );
		FrmEntriesHelper::set_posted_value( $field, 'Updated', $args );
		$this->assertSame( 'Updated', $_POST['item_meta'][10][0][20][0][30], 'The requested field should be updated.' );
		$this->assertSame( 'Second', $_POST['item_meta'][10][0][20][1][30], 'Other rows should be preserved.' );
		$this->assertSame( wp_slash( 'A \\ B' ), $_POST['item_meta'][40], 'Unrelated values should retain their existing slashes.' );
	}

	public function test_saved_row_reads_unslash_only_once_and_preserve_empty_values() {
		$value              = array( 'path' => 'A\\B', 'label' => "Pat's" );
		$_POST['item_meta'] = array(
			10 => array(
				0 => array(
					20 => array(
						'i42' => array( 30 => wp_slash( $value ), 31 => '0', 32 => '' ),
					),
				),
			),
		);
		$args               = array( 'item_meta_path' => array( 10, 0, 20, 'i42' ) );

		$this->assertSame( $value, FrmEntriesHelper::get_posted_meta( 30, $args ) );

		foreach ( array( 31 => '0', 32 => '' ) as $id => $expected ) {
			$this->assertTrue( FrmEntriesHelper::value_is_posted( (object) array( 'id' => $id ), $args ) );
			$this->assertSame( $expected, FrmEntriesHelper::get_posted_meta( $id, $args ) );
		}
	}

	public function test_malformed_paths_are_empty_and_writes_create_arrays() {
		$_POST['item_meta'] = array( 10 => 'malformed' );
		$args               = array( 'item_meta_path' => array( 10, 0, 20, 0 ) );
		$field              = (object) array( 'id' => 30 );
		$this->assertFalse( FrmEntriesHelper::value_is_posted( $field, $args ), 'A malformed parent should not count as a posted field.' );
		$this->assertSame( '', FrmEntriesHelper::get_posted_meta( 30, $args ), 'A malformed parent should return an empty value.' );
		FrmEntriesHelper::set_posted_value( $field, 'Created', $args );
		$this->assertSame( 'Created', $_POST['item_meta'][10][0][20][0][30], 'Writing should initialize missing parent arrays.' );
	}

	public function test_write_initializes_a_null_submission() {
		$posted = null;
		FrmEntryMetaPathHelper::set_posted_value( $posted, 30, 'New', array( 'item_meta_path' => array( 10, 0 ) ) );
		$this->assertSame( array( 'item_meta' => array( 10 => array( 0 => array( 30 => 'New' ) ) ) ), $posted );
	}

	public function test_empty_path_retains_existing_parent_arguments() {
		$_POST['item_meta'] = array();
		$args               = array(
			'parent_field_id' => 10,
			'key_pointer'     => 0,
			'item_meta_path'  => array(),
		);
		FrmEntriesHelper::set_posted_value( (object) array( 'id' => 30 ), 'Legacy row', $args );
		$this->assertSame( 'Legacy row', $_POST['item_meta'][10][0][30], 'An empty path should preserve existing repeater arguments.' );
	}

	public function test_other_values_are_read_from_nested_path_without_parent_arguments() {
		$_POST['item_meta'] = array(
			10 => array(
				0 => array(
					20 => array(
						0 => array(
							'other' => array( 30 => array( 'other_1' => 'Custom' ) ),
						),
					),
				),
			),
		);
		$field              = (object) array(
			'id'            => 30,
			'type'          => 'checkbox',
			'field_options' => array( 'other' => 1 ),
		);
		$value              = array( 'other_1' => 'Other' );
		$args               = array( 'item_meta_path' => array( 10, 0, 20, 0 ) );
		FrmEntriesHelper::set_other_repeating_vals( $field, $value, $args );
		$this->assertTrue( $args['other'], 'An Other value at the nested path should be detected.' );
		$this->assertSame( array( 'other_1' => 'Custom' ), $value, 'The nested Other text should replace the Other choice.' );
	}
}
