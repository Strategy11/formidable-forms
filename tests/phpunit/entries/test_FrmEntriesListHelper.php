<?php

/**
 * @group entries
 *
 * @covers FrmEntriesListHelper
 */
#[\PHPUnit\Framework\Attributes\Group( 'entries' )]
#[\PHPUnit\Framework\Attributes\CoversClass( FrmEntriesListHelper::class )]
class test_FrmEntriesListHelper extends FrmUnitTest {

	public function test_column_value() {
		FrmAppHelper::set_current_screen_and_hook_suffix();

		$item = new stdClass();

		// This doesn't need to be accurate for this test. This ID doesn't match the database.
		$item->id             = 1;
		$item->name           = 'My entry name';
		$item->description    = array(
			'browser'  => 'Mozilla/5.0 (Macintosh; Intel Mac OS X 10.15; rv:107.0) Gecko/20100101 Firefox/107.0',
			'referrer' => 'http://example.com',
		);
		$item->post_id        = 0;
		$item->form_id        = $this->factory->form->create();
		$description_field_id = $this->factory->field->create(
			array(
				'form_id'   => $item->form_id,
				'field_key' => 'description',
			)
		);
		$item->metas          = array(
			$description_field_id => 'Description field value',
		);

		$column_value = $this->column_value( $item, 'description' );
		$this->assertIsString( $column_value );
		$this->assertSame( 'Description field value', $column_value );

		$column_value = $this->column_value( $item, 'id' );
		$this->assertSame( 1, $column_value );

		$column_value = $this->column_value( $item, 'name' );
		$this->assertSame( 'My entry name', $column_value );
	}

	/**
	 * Reasons support stored metadata, manual moderation, and missing sources.
	 */
	public function test_spam_reason_column() {
		FrmAppHelper::set_current_screen_and_hook_suffix();
		$cases = array(
			array( wp_json_encode( array( 'spam_source' => 'akismet' ) ), 'Akismet spam' ),
			array( array( 'spam_source' => 'akismet_discard' ), 'Akismet blatant spam' ),
			array( array( 'spam_source' => 'denylist' ), 'Denylist' ),
			array( array( 'spam_source' => 'manual' ), 'Manual review' ),
			array( array(), 'Not recorded' ),
			array( array( 'spam_source' => 'unknown' ), 'Not recorded' ),
		);

		foreach ( $cases as $case ) {
			$item = (object) array( 'description' => $case[0] );
			$this->assertSame( $case[1], $this->column_value( $item, 'spam_reason' ) );
		}
	}

	/**
	 * The form column prints its own link, so the entry link must not wrap it. A link inside a link
	 * leaves the outer one empty, which the dashboard's all forms list showed.
	 */
	public function test_single_row_keeps_entry_link_out_of_form_column() {
		FrmAppHelper::set_current_screen_and_hook_suffix();
		wp_set_current_user( self::factory()->user->create( array( 'role' => 'administrator' ) ) );

		$form_id     = $this->factory->form->create( array( 'name' => 'Contact' ) );
		$list_helper = new FrmEntriesListHelper( array( 'params' => array( 'form' => 0 ) ) );
		$columns     = array(
			'cb'        => '',
			'0_form_id' => 'Form',
			'0_name'    => 'Entry Name',
		);
		$this->set_private_property( $list_helper, '_column_headers', array( $columns, array(), array(), '0_form_id' ) );

		$item = (object) array(
			'id'          => 7,
			'form_id'     => $form_id,
			'name'        => 'My entry',
			'post_id'     => 0,
			'description' => array(),
			'metas'       => array(),
		);
		$row  = $list_helper->single_row( $item );

		$this->assertStringNotContainsString( 'class="row-title" ><a', $row );
		// The form column shows the form name, linked when the user can edit forms, and nothing else.
		$this->assertMatchesRegularExpression( '/column-0_form_id[^>]*>(<a href="[^"]*">)?Contact(<\/a>)?<\/td>/', $row );
		$this->assertMatchesRegularExpression( '/column-0_name[^>]*><a href="[^"]*" class="row-title" >My entry<\/a>/', $row );
	}

	/**
	 * The row title link must never contain a nested link or be left without text,
	 * whichever column ends up as the row title column.
	 *
	 * @see https://github.com/Strategy11/formidable-pro/issues/6662
	 *
	 * @covers FrmEntriesListHelper::single_row
	 */
	public function test_single_row_title_link_has_no_nested_link() {
		FrmAppHelper::set_current_screen_and_hook_suffix();
		wp_set_current_user( 1 );

		$item = (object) array(
			'id'      => 5,
			'name'    => '',
			'ip'      => '&nbsp;',
			'form_id' => $this->factory->form->create( array( 'name' => 'My Form' ) ),
		);

		// A custom column value with its own link is reduced to its text.
		$custom_column = static function () {
			return '<a title="Priority > normal" href="https://example.com">Custom value</a>';
		};
		add_filter( 'frm_entries_custom_column', $custom_column );
		$row = $this->single_row( $item, array( '0_custom' => 'Custom' ) );
		remove_filter( 'frm_entries_custom_column', $custom_column );
		$this->assertStringContainsString( 'class="row-title" >Custom value</a>', $row );
		$this->assertStringNotContainsString( 'example.com', $row );

		// An empty value still gives the link an accessible name.
		$row = $this->single_row( $item, array( '0_ip' => 'IP' ) );
		$this->assertStringContainsString( 'class="row-title" >&nbsp;<span class="screen-reader-text">Entry 5</span></a>', $row );
	}

	/**
	 * @param stdClass $item
	 * @param array    $columns
	 *
	 * @return string
	 */
	private function single_row( $item, $columns ) {
		$list_helper = new FrmEntriesListHelper( array( 'params' => array( 'form' => 0 ) ) );
		$this->set_private_property( $list_helper, '_column_headers', array( $columns, array(), array(), key( $columns ) ) );
		return $list_helper->single_row( $item );
	}

	/**
	 * @param stdClass $item
	 * @param string   $column_name
	 */
	private function column_value( $item, $column_name ) {
		$list_helper = new FrmEntriesListHelper( array() );
		$this->set_private_property( $list_helper, 'column_name', $column_name );
		return $this->run_private_method( array( $list_helper, 'column_value' ), array( $item ) );
	}
}
