<?php

/**
 * @covers FrmAppHelper
 * @covers FrmXMLHelper
 */
#[\PHPUnit\Framework\Attributes\CoversClass( FrmAppHelper::class )]
#[\PHPUnit\Framework\Attributes\CoversClass( FrmXMLHelper::class )]
class test_FrmXMLHelper extends FrmUnitTest {

	/**
	 * Imported views use the new field IDs while retaining references to unmapped fields.
	 *
	 * @see FrmXMLHelper::populate_postmeta
	 */
	public function test_imported_view_options_remap_field_ids() {
		global $frm_duplicate_ids;

		$previous_ids = $frm_duplicate_ids;
		$options      = array(
			'date_field_id'      => '12',
			'edate_field_id'     => '13',
			'map_address_fields' => array( 'city' => 12 ),
			'calendar_options'   => array( array( 'value' => 13 ) ),
			'timeline_options'   => array( array( 12, 99 ) ),
			'order_by'           => array( 13, 99 ),
			'where'              => array( 12, 99 ),
		);
		$meta         = (object) array(
			'meta_key'   => 'frm_options',
			'meta_value' => wp_json_encode( $options ),
		);
		$post         = array();

		try {
			$frm_duplicate_ids = array(
				12 => 120,
				13 => 130,
			);
			$this->run_private_method( array( 'FrmXMLHelper', 'populate_postmeta' ), array( &$post, $meta, array() ) );
		} finally {
			$frm_duplicate_ids = $previous_ids;
		}

		$this->assertSame(
			array(
				'date_field_id'      => 120,
				'edate_field_id'     => 130,
				'map_address_fields' => array( 'city' => 120 ),
				'calendar_options'   => array( array( 'value' => 130 ) ),
				'timeline_options'   => array( array( 120, 99 ) ),
				'order_by'           => array( 130, 99 ),
				'where'              => array( 120, 99 ),
			),
			$post['postmeta']['frm_options']
		);
	}

	public function test_remove_defaults() {
		$defaults = array();
		$saved    = array();

		$this->run_private_method(
			array( 'FrmXMLHelper', 'remove_defaults' ),
			array( $defaults, &$saved )
		);
		$this->assertSame( array(), $saved );

		$defaults = array(
			'x'    => 'X',
			'y'    => 'Y',
			'z'    => 'Z',
			'b'    => 'B',
			'arr2' => array(
				'x' => 'X',
				'z' => 'Z',
			),
		);

		$saved = array(
			'a'   => 'A',
			'b'   => 'B',
			'c'   => 'C',
			'arr' => array(
				'x' => 'X',
				'y' => 'Y',
			),
		);

		$this->run_private_method(
			array( 'FrmXMLHelper', 'remove_defaults' ),
			array( $defaults, &$saved )
		);
		$this->assertSame(
			array(
				'a'   => 'A',
				'c'   => 'C',
				'arr' => array(
					'x' => 'X',
					'y' => 'Y',
				),
			),
			$saved
		);

		$defaults = array(
			'a'   => 'A',
			'b'   => 'B',
			'arr' => array(
				'x' => 'X',
			),
		);

		$saved = array(
			'a'   => 'A',
			'b'   => 'B',
			'c'   => 'C',
			'arr' => array(
				'x' => 'X',
				'y' => 'Y',
			),
		);

		$this->run_private_method(
			array( 'FrmXMLHelper', 'remove_defaults' ),
			array( $defaults, &$saved )
		);
		$this->assertSame(
			array(
				'c'   => 'C',
				'arr' => array(
					'x' => 'X',
					'y' => 'Y',
				),
			),
			$saved
		);
	}

	public function test_populate_postmeta() {
		/**
		 * Set the duplicate IDs this test relies on.
		 *
		 * The method under test reads this global and takes an extra path when it is set,
		 * running the view content through maybe_prepare_json_view_content() and
		 * switch_field_ids(). The expected value below is the output of that path, so set the
		 * global here instead of depending on an import test having left it populated. The
		 * IDs are dummies: this content has no field shortcodes for switch_field_ids() to map.
		 */
		global $frm_duplicate_ids;

		$frm_duplicate_ids = array( 999 => 999 );
		$post              = array();
		$meta              = new stdClass();
		$meta->meta_key    = 'frm_dyncontent';
		$meta->meta_value  = '[{"box":1,"content":"<div id=\"box_1\">Box 1 Content<\/div>"},{"box":2,"content":"Box 2 Content\nBox 2 Line 2"}]';
		$imported          = array(
			'forms' => array(),
		);

		$this->populate_postmeta( $post, $meta, $imported );

		$this->assertArrayHasKey( 'postmeta', $post );
		$this->assertNotEmpty( $post['postmeta'] );
		$this->assertArrayHasKey( 'frm_dyncontent', $post['postmeta'] );
		$this->assertIsArray( $post['postmeta']['frm_dyncontent'] );
		$this->assertSame(
			array(
				array(
					'box'     => 1,
					'content' => '<div id=\"box_1\">Box 1 Content<\/div>',
				),
				array(
					'box'     => 2,
					'content' => 'Box 2 Content\nBox 2 Line 2',
				),
			),
			$post['postmeta']['frm_dyncontent']
		);
	}

	private function populate_postmeta( &$post, $meta, $imported ) {
		$this->run_private_method( array( 'FrmXMLHelper', 'populate_postmeta' ), array( &$post, $meta, $imported ) );
	}

	public function test_maybe_fix_xml() {
		$wp_comment        = '<!-- generator="WordPress/5.2.4" created="2019-10-23 19:33" -->';
		$simple_xml_string = '<?xml version="1.0" encoding="UTF-8" ?>' . PHP_EOL . $wp_comment . PHP_EOL . '<channel></channel>';
		$xml_string        = chr( 13 ) . $simple_xml_string;
		$this->maybe_fix_xml( $xml_string );

		$this->assertSame( $simple_xml_string, $xml_string );

		$conflicting_meta_tag = '<meta name="generator" content="Equity 1.7.13" />';
		$xml_string           = '<?xml version="1.0" encoding="UTF-8" ?>' . PHP_EOL . $wp_comment . PHP_EOL . $conflicting_meta_tag . '<channel></channel>';
		$this->maybe_fix_xml( $xml_string );

		$this->assertSame( $simple_xml_string, $xml_string );
	}

	private function maybe_fix_xml( &$xml_string ) {
		$this->run_private_method( array( 'FrmXMLHelper', 'maybe_fix_xml' ), array( &$xml_string ) );
	}

	public function test_cdata() {
		$this->assertSame( '<![CDATA[Name]]>', FrmXMLHelper::cdata( 'Name' ) );
		$this->assertSame( '<![CDATA[29yf4d]]>', FrmXMLHelper::cdata( '29yf4d' ) );
		$this->assertSame( '<![CDATA[United States]]>', FrmXMLHelper::cdata( 'United States' ) );
		$this->assertSame( '<![CDATA[["Red","Blue"]]]>', FrmXMLHelper::cdata( serialize( array( 'Red', 'Blue' ) ) ) );
		$this->assertSame( '<![CDATA[[60418,60419,60420]]]>', FrmXMLHelper::cdata( serialize( array( 60418, 60419, 60420 ) ) ) );
		$this->assertSame(
			'<![CDATA[{"browser":"Mozilla\/5.0 (Macintosh; Intel Mac OS X 10.10; rv:37.0) Gecko\/20100101 Firefox\/37.0","referrer":"http:\/\/localhost:8888\/features\/wp-admin\/admin-ajax.php?action=frm_forms_preview&form=boymfd"}]]>', // phpcs:ignore SlevomatCodingStandard.Files.LineLength.LineTooLong
			FrmXMLHelper::cdata(
				serialize(
					array(
						'browser'  => 'Mozilla/5.0 (Macintosh; Intel Mac OS X 10.10; rv:37.0) Gecko/20100101 Firefox/37.0',
						'referrer' => 'http://localhost:8888/features/wp-admin/admin-ajax.php?action=frm_forms_preview&form=boymfd',
					)
				)
			)
		);
		$this->assertSame( '5', FrmXMLHelper::cdata( '5' ), 'Numbers do not need to be wrapped' );
		$this->assertSame( '<![CDATA[2023-05-21]]>', FrmXMLHelper::cdata( '2023-05-21' ) );

		// Test that a ISO-8859-1 characters (\xC1 and \xE9) convert to UTF-8.
		$this->assertSame( '<![CDATA[HelloÁWorld]]>', FrmXMLHelper::cdata( "Hello\xC1World" ) ); // \xC1 is the Á character.
		$this->assertSame( '<![CDATA[é]]>', FrmXMLHelper::cdata( "\xE9" ) ); // \xE9 is the é character.
	}

	/**
	 * Field options are a settings map, and every step of an import reads them as
	 * one. A file whose value there cannot be read used to end the whole import
	 * with a fatal error on the first field it reached, so anything unreadable
	 * becomes an empty set of options and the field type's defaults fill the gaps.
	 *
	 * @see FrmXMLHelper::fill_field_options
	 *
	 * @dataProvider unreadable_field_options_provider
	 *
	 * @param string $stored Value as it appears in the file.
	 *
	 * @return void
	 */
	#[\PHPUnit\Framework\Attributes\DataProvider( 'unreadable_field_options_provider' )]
	public function test_fill_field_options_always_returns_an_array( $stored ) {
		$field   = new SimpleXMLElement( '<field><field_options>' . $stored . '</field_options></field>' );
		$options = $this->run_private_method( array( 'FrmXMLHelper', 'fill_field_options' ), array( $field ) );

		$this->assertIsArray( $options, "Options stored as '{$stored}' should be read as an array." );
	}

	/**
	 * @return \Iterator<string, array<string>>
	 */
	public static function unreadable_field_options_provider(): \Iterator {
		yield 'serialized null' => array( 'N;' );
		yield 'empty' => array( '' );
		yield 'not json' => array( 'not json' );
		yield 'a bare number' => array( '0' );
	}

	/**
	 * Options written by an older version are serialized rather than JSON, so
	 * they are read rather than thrown away for not being JSON.
	 *
	 * @see FrmXMLHelper::fill_field_options
	 *
	 * @return void
	 */
	public function test_fill_field_options_reads_serialized_options() {
		$serialized = 'a:2:{s:10:"start_year";s:4:"1990";s:8:"end_year";s:4:"2050";}';
		$field      = new SimpleXMLElement( '<field><field_options>' . $serialized . '</field_options></field>' );
		$options    = $this->run_private_method( array( 'FrmXMLHelper', 'fill_field_options' ), array( $field ) );

		$this->assertSame( '1990', $options['start_year'], 'Serialized options should survive the import.' );
		$this->assertSame( '2050', $options['end_year'], 'Serialized options should survive the import.' );
	}

	/**
	 * JSON options, which is what an export writes today.
	 *
	 * @see FrmXMLHelper::fill_field_options
	 *
	 * @return void
	 */
	public function test_fill_field_options_reads_json_options() {
		$field   = new SimpleXMLElement( '<field><field_options>{"start_year":"1990"}</field_options></field>' );
		$options = $this->run_private_method( array( 'FrmXMLHelper', 'fill_field_options' ), array( $field ) );

		$this->assertSame( '1990', $options['start_year'], 'JSON options should be read as an array.' );
	}

	/**
	 * Re-importing a form with a changed form key must not move or delete the existing repeater form.
	 *
	 * @dataProvider repeater_import_provider
	 *
	 * @see FrmXMLHelper::import_xml_forms
	 *
	 * @param int  $repeaters  Number of repeaters in the file.
	 * @param bool $admin_hook Whether to load the hooks from an admin request. Pro deletes repeater forms there.
	 *
	 * @return void
	 */
	#[\PHPUnit\Framework\Attributes\DataProvider( 'repeater_import_provider' )]
	public function test_import_with_changed_parent_key_keeps_repeater_data( $repeaters, $admin_hook ) {
		$this->maybe_load_admin_hooks( $admin_hook );

		$this->import_repeater_xml( 'trial_parent_a', $repeaters );
		$this->add_repeater_entries( 'trial_parent_a', $repeaters );
		$before = $this->get_form_tree_snapshot( 'trial_parent_a' );

		for ( $pass = 1; $pass <= 3; $pass++ ) {
			$this->import_repeater_xml( 'trial_parent_b', $repeaters );

			$this->assertSame( $before, $this->get_form_tree_snapshot( 'trial_parent_a' ), "Import {$pass} of the changed file should leave the first form alone." );
			$this->assert_repeaters_have_forms( 'trial_parent_b', $repeaters );
		}
	}

	/**
	 * @return \Iterator<string, array<bool|int>>
	 */
	public static function repeater_import_provider(): \Iterator {
		yield 'one repeater' => array( 1, false );
		yield 'one repeater with admin hooks' => array( 1, true );
		yield 'two repeaters' => array( 2, false );
		yield 'two repeaters with admin hooks' => array( 2, true );
	}

	/**
	 * Importing an unchanged file again updates the same forms and fields.
	 *
	 * @dataProvider repeater_import_provider
	 *
	 * @see FrmXMLHelper::import_xml_forms
	 *
	 * @param int  $repeaters  Number of repeaters in the file.
	 * @param bool $admin_hook Whether to load the hooks from an admin request.
	 *
	 * @return void
	 */
	#[\PHPUnit\Framework\Attributes\DataProvider( 'repeater_import_provider' )]
	public function test_import_same_repeater_file_again_changes_nothing( $repeaters, $admin_hook ) {
		$this->maybe_load_admin_hooks( $admin_hook );

		$this->import_repeater_xml( 'trial_parent_a', $repeaters );
		$this->add_repeater_entries( 'trial_parent_a', $repeaters );
		$before = $this->get_form_tree_snapshot( 'trial_parent_a' );
		$forms  = FrmDb::get_count( 'frm_forms' );

		$this->import_repeater_xml( 'trial_parent_a', $repeaters );
		$this->import_repeater_xml( 'trial_parent_a', $repeaters );

		$this->assertSame( $before, $this->get_form_tree_snapshot( 'trial_parent_a' ) );
		$this->assertSame( $forms, FrmDb::get_count( 'frm_forms' ) );
	}

	/**
	 * Entries added to the new parent form are also kept when its file is imported again.
	 *
	 * @dataProvider repeater_import_provider
	 *
	 * @see FrmXMLHelper::maybe_use_existing_field_key
	 *
	 * @param int  $repeaters  Number of repeaters in the file.
	 * @param bool $admin_hook Whether to load the hooks from an admin request.
	 *
	 * @return void
	 */
	#[\PHPUnit\Framework\Attributes\DataProvider( 'repeater_import_provider' )]
	public function test_import_with_changed_parent_key_again_keeps_new_entries( $repeaters, $admin_hook ) {
		$this->maybe_load_admin_hooks( $admin_hook );

		$this->import_repeater_xml( 'trial_parent_a', $repeaters );
		$this->import_repeater_xml( 'trial_parent_b', $repeaters );
		$this->add_repeater_entries( 'trial_parent_b', $repeaters );
		$before = $this->get_form_tree_snapshot( 'trial_parent_b' );

		$this->import_repeater_xml( 'trial_parent_b', $repeaters );
		$this->import_repeater_xml( 'trial_parent_a', $repeaters );
		$this->import_repeater_xml( 'trial_parent_b', $repeaters );

		$this->assertSame( $before, $this->get_form_tree_snapshot( 'trial_parent_b' ) );
	}

	/**
	 * The admin is told about a separate repeater form once, when it is created.
	 *
	 * @see FrmXMLHelper::parse_message
	 *
	 * @return void
	 */
	public function test_import_shows_notice_for_separate_repeater_form() {
		$this->assertStringNotContainsString( 'separate copy', $this->get_import_message( $this->import_repeater_xml( 'trial_parent_a' ) ) );
		$this->assertStringContainsString(
			'The repeater form &quot;trial_childa&quot; is already used in the form &quot;trial_parent_a&quot;.',
			$this->get_import_message( $this->import_repeater_xml( 'trial_parent_b' ) )
		);
		$this->assertStringNotContainsString( 'separate copy', $this->get_import_message( $this->import_repeater_xml( 'trial_parent_b' ) ) );
	}

	/**
	 * A repeater that was removed from the file stays at the end of the form.
	 *
	 * @see FrmXMLHelper::delete_removed_fields
	 *
	 * @return void
	 */
	public function test_import_keeps_repeater_that_is_not_in_the_file() {
		$this->maybe_load_admin_hooks( true );

		$this->import_repeater_xml( 'trial_parent_a', 2 );
		$this->add_repeater_entries( 'trial_parent_a', 2 );
		$parent_id   = FrmForm::get_id_by_key( 'trial_parent_a' );
		$before      = $this->get_form_tree_snapshot( 'trial_parent_a' );
		$submit_id   = FrmField::create(
			array(
				'form_id'     => $parent_id,
				'type'        => 'submit',
				'field_key'   => 'trial_submit',
				'field_order' => 6,
			)
		);
		$submit_xml  = $this->get_field_xml( $submit_id, 900010, 'trial_submit', 'submit', 4 );
		$message     = $this->get_import_message( $this->import_repeater_xml( 'trial_parent_a', 1, $submit_xml ) );
		$field_order = wp_list_pluck( FrmField::get_all_for_form( $parent_id, '', 'exclude', 'exclude' ), 'field_key' );

		$this->assertStringContainsString( 'The repeater &quot;trial_rowsb&quot; is not in the imported file.', $message );
		$this->assertSame(
			array( 'trial_label', 'trial_rowsa', 'trial_rows_enda', 'trial_rowsb', 'trial_rows_endb', 'trial_submit' ),
			array_values( $field_order )
		);

		FrmField::destroy( $submit_id );
		$this->assertSame( $before, $this->get_form_tree_snapshot( 'trial_parent_a' ) );
	}

	/**
	 * A plain field that was removed from the file is still deleted.
	 *
	 * @see FrmXMLHelper::delete_removed_fields
	 *
	 * @return void
	 */
	public function test_import_deletes_plain_field_that_is_not_in_the_file() {
		$this->import_repeater_xml( 'trial_parent_a', 1, $this->get_field_xml( 900002, 900010, 'trial_extra', 'text', 9 ) );
		$this->assertNotEmpty( FrmField::get_id_by_key( 'trial_extra' ) );

		$this->import_repeater_xml( 'trial_parent_a' );
		$this->assertEmpty( FrmField::get_id_by_key( 'trial_extra' ) );
	}

	/**
	 * A site may have already had its repeater form moved to another parent. Both forms still use the repeater form.
	 *
	 * @see FrmXMLHelper::maybe_switch_child_form_match
	 *
	 * @return void
	 */
	public function test_import_keeps_repeater_form_that_was_already_moved() {
		$this->maybe_load_admin_hooks( true );

		list( $parent_a, $parent_b, $child_id ) = $this->add_shared_repeater_form();

		foreach ( array( 'trial_parent_b', 'trial_parent_a', 'trial_parent_b' ) as $parent_key ) {
			$this->import_repeater_xml( $parent_key );

			$this->assertSame( array( (int) $child_id ), array_values( $this->get_repeater_form_ids( $parent_a ) ) );
			$this->assertSame( array( (int) $child_id ), array_values( $this->get_repeater_form_ids( $parent_b ) ) );
			$this->assertSame( (int) $parent_b, (int) FrmDb::get_var( 'frm_forms', array( 'id' => $child_id ), 'parent_form_id' ) );
			$this->assertSame( 1, (int) FrmDb::get_count( 'frm_items', array( 'form_id' => $child_id ) ) );
		}
	}

	/**
	 * A field that got a suffix is matched again when sanitize_title() would change its key.
	 *
	 * @dataProvider unusual_key_provider
	 *
	 * @see FrmXMLHelper::maybe_use_existing_field_key
	 *
	 * @param string $key
	 *
	 * @return void
	 */
	#[\PHPUnit\Framework\Attributes\DataProvider( 'unusual_key_provider' )]
	public function test_import_again_keeps_suffixed_field_with_unusual_key( $key ) {
		$field_xml = $this->get_field_xml( 900002, 900010, $key, 'text', 9 );
		$this->import_repeater_xml( 'trial_parent_a', 1, $field_xml );
		$this->import_repeater_xml( 'trial_parent_b', 1, $field_xml );

		$field_id = FrmDb::get_var( 'frm_fields', array( 'field_key' => $key . '2' ) );
		$this->assertNotEmpty( $field_id );

		$this->import_repeater_xml( 'trial_parent_b', 1, $field_xml );
		$this->assertSame( $field_id, FrmDb::get_var( 'frm_fields', array( 'field_key' => $key . '2' ) ) );
	}

	/**
	 * @return \Iterator<string, array<string>>
	 */
	public static function unusual_key_provider(): \Iterator {
		yield 'double dash' => array( 'trial--extra' );
		yield 'trailing dash' => array( 'trial-' );
	}

	/**
	 * A parent ID in the file can match the ID of another form on this site by chance.
	 *
	 * @see FrmXMLHelper::import_xml_forms
	 *
	 * @return void
	 */
	public function test_import_does_not_move_shared_repeater_form_when_ids_match() {
		$this->maybe_load_admin_hooks( true );

		list( $parent_a, $parent_b, $child_id ) = $this->add_shared_repeater_form();

		$this->import_repeater_xml( 'trial_parent_a', 1, '', $parent_b );

		$this->assertSame( array( $child_id ), array_values( $this->get_repeater_form_ids( $parent_a ) ) );
		$this->assertSame( $parent_b, (int) FrmDb::get_var( 'frm_forms', array( 'id' => $child_id ), 'parent_form_id' ) );
	}

	/**
	 * A half finished import can leave a repeater form with a parent that does not exist.
	 *
	 * @see FrmXMLHelper::import_xml_forms
	 *
	 * @return void
	 */
	public function test_import_moves_repeater_form_with_missing_parent() {
		$this->import_repeater_xml( 'trial_parent_a' );
		$parent_id = (int) FrmForm::get_id_by_key( 'trial_parent_a' );
		$child_id  = FrmForm::get_id_by_key( 'trial_childa' );
		FrmForm::update( $child_id, array( 'parent_form_id' => 900010 ) );

		$this->import_repeater_xml( 'trial_parent_a' );

		$this->assertSame( $parent_id, (int) FrmDb::get_var( 'frm_forms', array( 'id' => $child_id ), 'parent_form_id' ) );
	}

	/**
	 * Give two parent forms the same repeater form, owned by the second one.
	 *
	 * @return array<int> The first parent ID, the second parent ID, and the repeater form ID.
	 */
	private function add_shared_repeater_form() {
		$this->import_repeater_xml( 'trial_parent_a' );
		$this->add_repeater_entries( 'trial_parent_a', 1 );
		$parent_a = (int) FrmForm::get_id_by_key( 'trial_parent_a' );
		$child_id = (int) FrmForm::get_id_by_key( 'trial_childa' );
		$this->import_repeater_xml( 'trial_parent_b' );
		$parent_b = (int) FrmForm::get_id_by_key( 'trial_parent_b' );

		// Recreate the state that an import used to leave behind.
		FrmForm::update( $child_id, array( 'parent_form_id' => $parent_b ) );
		$repeater                               = current( FrmField::get_all_types_in_form( $parent_b, 'divider' ) );
		$repeater->field_options['form_select'] = $child_id;
		FrmField::update( $repeater->id, array( 'field_options' => $repeater->field_options ) );

		return array( $parent_a, $parent_b, $child_id );
	}

	/**
	 * Load the hooks from an admin request. When Pro is not active, repeaters are deleted the way Pro does it.
	 *
	 * @param bool $load
	 *
	 * @return void
	 */
	private function maybe_load_admin_hooks( $load ) {
		if ( ! $load ) {
			return;
		}

		if ( class_exists( 'FrmProField' ) ) {
			FrmHooksController::trigger_load_hook( 'load_admin_hooks' );
			return;
		}

		add_action(
			'frm_before_destroy_field',
			function ( $field_id ) {
				$field = FrmField::getOne( $field_id );

				if ( $field && FrmField::is_repeating_field( $field ) ) {
					FrmForm::destroy( $field->field_options['form_select'] );
				}
			}
		);
	}

	/**
	 * @param array $result
	 *
	 * @return string
	 */
	private function get_import_message( $result ) {
		$message = '';
		$errors  = array();
		FrmXMLHelper::parse_message( $result, $message, $errors );
		$this->assertSame( array(), $errors );

		return $message;
	}

	/**
	 * Import a parent form with a text field and repeaters. Only the parent form key changes between files.
	 *
	 * @param string $parent_key
	 * @param int    $repeaters
	 * @param string $extra_fields XML for more fields in the parent form.
	 * @param int    $parent_id    The parent form ID in the file.
	 *
	 * @return array
	 */
	private function import_repeater_xml( $parent_key, $repeaters = 1, $extra_fields = '', $parent_id = 900010 ) {
		$parent_fields = $this->get_field_xml( 900001, $parent_id, 'trial_label', 'text', 1 );
		$children      = '';

		for ( $i = 1; $i <= $repeaters; $i++ ) {
			$child_id       = 900010 + $i;
			$parent_fields .= $this->get_field_xml(
				900100 + $i,
				$parent_id,
				'trial_rows' . chr( 96 + $i ),
				'divider',
				$i * 2,
				array(
					'repeat'      => 1,
					'form_select' => $child_id,
				)
			);
			$parent_fields .= $this->get_field_xml( 900200 + $i, $parent_id, 'trial_rows_end' . chr( 96 + $i ), 'end_divider', $i * 2 + 1 );
			$children      .= $this->get_form_xml(
				$child_id,
				'trial_child' . chr( 96 + $i ),
				$parent_id,
				$this->get_field_xml( 900300 + $i, $child_id, 'trial_name' . chr( 96 + $i ), 'text', 1 )
			);
		}

		$xml = '<?xml version="1.0" encoding="UTF-8"?><channel>' . $this->get_form_xml( $parent_id, $parent_key, 0, $parent_fields . $extra_fields ) . $children . '</channel>';

		return FrmXMLHelper::import_xml_now( simplexml_load_string( $xml ) );
	}

	/**
	 * @param int    $id
	 * @param string $key
	 * @param int    $parent_id
	 * @param string $fields
	 *
	 * @return string
	 */
	private function get_form_xml( $id, $key, $parent_id, $fields ) {
		return '<form><id>' . $id . '</id><form_key>' . $key . '</form_key><name>' . $key . '</name><description></description>'
		. '<created_at>2026-01-02 03:04:05</created_at><logged_in>0</logged_in><is_template>0</is_template><editable>0</editable>'
		. '<options>{"custom_style":"1"}</options><status>published</status><parent_form_id>' . $parent_id . '</parent_form_id>' . $fields . '</form>';
	}

	/**
	 * @param int    $id
	 * @param int    $form_id
	 * @param string $key
	 * @param string $type
	 * @param int    $order
	 * @param array  $options
	 *
	 * @return string
	 */
	private function get_field_xml( $id, $form_id, $key, $type, $order, $options = array() ) {
		return '<field><id>' . $id . '</id><field_key>' . $key . '</field_key><name>' . $key . '</name><description></description>'
		. '<type>' . $type . '</type><default_value></default_value><field_order>' . $order . '</field_order><form_id>' . $form_id . '</form_id>'
		. '<required>0</required><options></options><field_options><![CDATA[' . wp_json_encode( $options ) . ']]></field_options></field>';
	}

	/**
	 * Add one parent entry, with one child entry in each repeater.
	 *
	 * @param string $parent_key
	 * @param int    $repeaters
	 *
	 * @return void
	 */
	private function add_repeater_entries( $parent_key, $repeaters ) {
		$parent_id = FrmForm::get_id_by_key( $parent_key );
		$entry_id  = $this->add_entry( $parent_id );
		$children  = FrmDb::get_col( 'frm_forms', array( 'parent_form_id' => $parent_id ) );

		$this->assertCount( $repeaters, $children );

		foreach ( $children as $child_id ) {
			$this->add_entry( $child_id, $entry_id );
		}
	}

	/**
	 * @param int|string $form_id
	 * @param int        $parent_item_id
	 *
	 * @return int
	 */
	private function add_entry( $form_id, $parent_item_id = 0 ) {
		$item_meta = array();
		$field_ids = FrmDb::get_col(
			'frm_fields',
			array(
				'form_id' => $form_id,
				'type'    => 'text',
			)
		);

		foreach ( $field_ids as $field_id ) {
			$item_meta[ $field_id ] = 'Value ' . $field_id;
		}

		$entry_id = FrmEntry::create( compact( 'form_id', 'parent_item_id', 'item_meta' ) );
		$this->assertIsNumeric( $entry_id );

		return (int) $entry_id;
	}

	/**
	 * Read a form, its repeater forms, and all of their fields, entries and entry metas from the database.
	 *
	 * @param string $parent_key
	 *
	 * @return array
	 */
	private function get_form_tree_snapshot( $parent_key ) {
		$parent_id = FrmForm::get_id_by_key( $parent_key );
		$in_tree   = array(
			'or'             => 1,
			'id'             => $parent_id,
			'parent_form_id' => $parent_id,
		);
		wp_cache_flush();
		$form_ids  = FrmDb::get_col( 'frm_forms', array( $in_tree ) );
		$entry_ids = FrmDb::get_col( 'frm_items', array( 'form_id' => $form_ids ) );

		return array(
			'forms'       => $this->get_rows( 'frm_forms', array( $in_tree ), 'id, form_key, parent_form_id' ),
			'fields'      => $this->get_rows( 'frm_fields', array( 'form_id' => $form_ids ), 'id, field_key, form_id' ),
			'entries'     => $this->get_rows( 'frm_items', array( 'form_id' => $form_ids ), 'id, form_id, parent_item_id' ),
			'metas'       => $entry_ids ? $this->get_rows( 'frm_item_metas', array( 'item_id' => $entry_ids ), 'id, field_id, item_id, meta_value' ) : array(),
			'form_select' => $this->get_repeater_form_ids( $parent_id ),
		);
	}

	/**
	 * @param string $table
	 * @param array  $where
	 * @param string $columns
	 *
	 * @return array<array>
	 */
	private function get_rows( $table, $where, $columns ) {
		wp_cache_flush();
		return array_map( 'get_object_vars', FrmDb::get_results( $table, $where, $columns, array( 'order_by' => 'id' ) ) );
	}

	/**
	 * @param int|string $form_id
	 *
	 * @return array<int> Repeater form ids, indexed by repeater field id.
	 */
	private function get_repeater_form_ids( $form_id ) {
		$form_ids = array();

		foreach ( FrmField::get_all_types_in_form( $form_id, 'divider', '', 'exclude' ) as $field ) {
			$form_ids[ (int) $field->id ] = (int) $field->field_options['form_select'];
		}

		ksort( $form_ids );

		return $form_ids;
	}

	/**
	 * @param string $parent_key
	 * @param int    $repeaters
	 *
	 * @return void
	 */
	private function assert_repeaters_have_forms( $parent_key, $repeaters ) {
		$child_ids = $this->get_repeater_form_ids( FrmForm::get_id_by_key( $parent_key ) );

		$this->assertCount( $repeaters, $child_ids, 'Every repeater should be imported once.' );

		foreach ( $child_ids as $child_id ) {
			$this->assertIsObject( FrmForm::getOne( $child_id ), 'Every repeater should point at a form that exists.' );
		}
	}
}
