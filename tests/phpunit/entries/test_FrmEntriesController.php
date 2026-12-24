<?php

/**
 * @group entries
 *
 * @covers FrmEntriesController
 */
#[\PHPUnit\Framework\Attributes\Group( 'entries' )]
#[\PHPUnit\Framework\Attributes\CoversClass( FrmEntriesController::class )]
class test_FrmEntriesController extends FrmUnitTest {

	public function test_delete_entry_after_save() {
		$save_form = $this->create_form();
		$this->assertEmpty( $save_form->options['no_save'] );

		$entry_key = 'test' . $save_form->id . 'entry1';
		$post_id   = $this->create_post_entry( $save_form, $entry_key );
		$this->assertNotEmpty( FrmEntry::getOne( $entry_key ) );

		$post = get_post( $post_id );
		$this->assertNotEmpty( $post );
		$this->assertSame( 'publish', $post->post_status );

		$no_save_form = $this->create_form( array( 'no_save' => 1 ) );
		$this->assertNotEmpty( $no_save_form->options['no_save'] );

		$entry_key    = 'test' . $no_save_form->id . 'entry2';
		$created_post = $this->create_post_entry( $no_save_form, $entry_key );
		$this->assertEmpty( FrmEntry::getOne( $entry_key ), 'Entry was not deleted' );

		$post = get_post( $created_post );
		$this->assertNotEmpty( $post );
		$this->assertSame( 'publish', $post->post_status );
	}

	/**
	 * @param array $options
	 */
	private function create_form( $options = array() ) {
		return $this->factory->form->create_and_get(
			array(
				'options' => $options,
			)
		);
	}

	private function create_post_entry( $form, $entry_key ) {
		$exists = FrmEntry::get_id_by_key( $entry_key );

		if ( $exists ) {
			FrmEntry::destroy( $exists );
		}

		$new_post          = $this->factory->post->create_and_get();
		$_POST             = $this->factory->field->generate_entry_array( $form );
		$_POST['item_key'] = $entry_key;
		$_POST['action']   = 'create';

		// Link the post in code, the way a post action does.
		$add_post_id = function ( $values ) use ( $new_post ) {
			$values['post_id'] = $new_post->ID;
			return $values;
		};
		add_filter( 'frm_pre_create_entry', $add_post_id );
		FrmEntriesController::process_entry();
		remove_filter( 'frm_pre_create_entry', $add_post_id );

		$entry = FrmEntry::getOne( $entry_key );
		$this->assertNotEmpty( $entry );
		$this->assertSame( (int) $entry->post_id, $new_post->ID );

		FrmFormsController::get_form( $form, false, false ); // This is where the entry is deleted

		return $new_post->ID;
	}

	/**
	 * A POST that PHP truncated at max_input_vars has no item_key and must show an error, not the failed message.
	 */
	public function test_process_entry_adds_error_when_input_vars_truncated() {
		global $frm_vars;
		$form_id        = $this->factory->form->create();
		$original_post  = $_POST;
		$original_state = $frm_vars['created_entries'] ?? null;

		try {
			unset( $frm_vars['created_entries'] );
			$_POST = array(
				'form_id'   => $form_id,
				'item_meta' => array_fill( 0, (int) ini_get( 'max_input_vars' ), 'a' ),
			);
			FrmEntriesController::process_entry();

			$this->assertNotEmpty( $frm_vars['created_entries'][ $form_id ]['errors']['form'] );
			$this->assertArrayNotHasKey( 'entry_id', $frm_vars['created_entries'][ $form_id ] );
		} finally {
			$_POST = $original_post;
			unset( $frm_vars['created_entries'] );

			if ( null !== $original_state ) {
				$frm_vars['created_entries'] = $original_state;
			}
		}
	}

	/**
	 * A POST under the limit with no item_key is not a truncated request.
	 */
	public function test_process_entry_ignores_missing_item_key_under_input_limit() {
		global $frm_vars;
		$form_id        = $this->factory->form->create();
		$original_post  = $_POST;
		$original_state = $frm_vars['created_entries'] ?? null;

		try {
			unset( $frm_vars['created_entries'] );
			$_POST = array(
				'form_id'   => $form_id,
				'item_meta' => array( 'a' ),
			);
			FrmEntriesController::process_entry();

			$this->assertArrayNotHasKey( $form_id, $frm_vars['created_entries'] ?? array() );
		} finally {
			$_POST = $original_post;
			unset( $frm_vars['created_entries'] );

			if ( null !== $original_state ) {
				$frm_vars['created_entries'] = $original_state;
			}
		}
	}

	/**
	 * A trashed form never accepts a front-end entry. A draft form only accepts one from a visitor
	 * allowed to see it.
	 *
	 * @see https://github.com/Strategy11/formidable-pro/issues/7087
	 *
	 * @covers FrmEntriesController::process_entry
	 * @covers FrmFormsController::form_accepts_front_end_entries
	 */
	public function test_process_entry_skips_trashed_and_hidden_draft_forms() {
		wp_set_current_user( 0 );
		$this->assertTrue( $this->submit_entry_to_form_with_status( 'published' ), 'A published form should accept an entry.' );
		$this->assertFalse( $this->submit_entry_to_form_with_status( 'draft' ), 'A draft form should not accept an entry from a visitor.' );
		$this->assertFalse( $this->submit_entry_to_form_with_status( 'trash' ), 'A trashed form should not accept an entry.' );

		$this->set_current_user_to_1();
		wp_get_current_user()->add_cap( 'frm_edit_forms' );
		$this->assertTrue( $this->submit_entry_to_form_with_status( 'draft' ), 'A draft form should accept an entry from a form editor.' );
		$this->assertFalse( $this->submit_entry_to_form_with_status( 'trash' ), 'A trashed form should not accept an entry from a form editor.' );
	}

	/**
	 * A form limited to logged-in users, or to a role, only accepts a front-end entry from a visitor
	 * allowed to see it.
	 *
	 * @covers FrmEntriesController::process_entry
	 * @covers FrmFormsController::form_accepts_front_end_entries
	 */
	public function test_process_entry_skips_forms_hidden_from_the_user() {
		$logged_in_only = array(
			'logged_in' => 1,
			'options'   => array( 'logged_in_role' => '' ),
		);
		$admin_only     = array(
			'logged_in' => 1,
			'options'   => array( 'logged_in_role' => array( 'administrator' ) ),
		);

		wp_set_current_user( 0 );
		$this->assertFalse( $this->submit_entry_to_form( $logged_in_only ), 'A logged-in only form should not accept an entry from a logged-out visitor.' );
		$this->assertFalse( $this->submit_entry_to_form( $admin_only ), 'An administrator only form should not accept an entry from a logged-out visitor.' );

		wp_set_current_user( self::factory()->user->create( array( 'role' => 'subscriber' ) ) );
		$this->assertTrue( $this->submit_entry_to_form( $logged_in_only ), 'A logged-in only form should accept an entry from a subscriber.' );
		$this->assertFalse( $this->submit_entry_to_form( $admin_only ), 'An administrator only form should not accept an entry from a subscriber.' );

		$this->set_current_user_to_1();
		$this->assertTrue( $this->submit_entry_to_form( $admin_only ), 'An administrator only form should accept an entry from an administrator.' );
	}

	public function test_process_entry_respects_filtered_form_visibility() {
		wp_set_current_user( 0 );
		add_filter( 'frm_form_is_visible', '__return_false' );

		try {
			$this->assertFalse( $this->submit_entry_to_form( array( 'status' => 'published' ) ) );
		} finally {
			remove_filter( 'frm_form_is_visible', '__return_false' );
		}

		$this->assertTrue( $this->submit_entry_to_form( array( 'status' => 'published' ) ) );
	}

	/**
	 * @param string $status The form status.
	 *
	 * @return bool True when the posted entry was saved.
	 */
	private function submit_entry_to_form_with_status( $status ) {
		return $this->submit_entry_to_form( array( 'status' => $status ) );
	}

	/**
	 * @param array $form_args The arguments used to create the form.
	 *
	 * @return bool True when the posted entry was saved.
	 */
	private function submit_entry_to_form( $form_args ) {
		$form              = $this->factory->form->create_and_get( $form_args );
		$entry_key         = 'entry' . $form->id . 'user' . get_current_user_id();
		$_POST             = $this->factory->field->generate_entry_array( $form );
		$_POST['item_key'] = $entry_key;
		$_POST['action']   = 'create';

		FrmEntriesController::process_entry();
		$_POST = array();

		return (bool) FrmEntry::get_id_by_key( $entry_key );
	}

	public function test_hidden_columns() {
		// Confirm that a string option value doesn't trigger a fatal error.
		$columns = FrmEntriesController::hidden_columns( '' );
		$this->assertIsArray( $columns );
	}
	/**
	 * Only the Spam tab replaces entry status with the reason column.
	 */
	public function test_spam_tab_columns() {
		FrmAppHelper::set_current_screen_and_hook_suffix();
		$original = $_GET;

		try {
			$_GET    = array();
			$columns = FrmEntriesController::manage_columns( array() );
			$this->assertArrayHasKey( '0_is_draft', $columns );
			$this->assertArrayNotHasKey( '0_spam_reason', $columns );
			$_GET['entry_status'] = 'spam';
			$columns              = FrmEntriesController::manage_columns( array() );
			$this->assertArrayHasKey( '0_spam_reason', $columns );
			$this->assertArrayNotHasKey( '0_is_draft', $columns );
		} finally {
			$_GET = $original;
		}
	}
	/**
	 * Stored source keys are presented as readable spam reasons in the sidebar.
	 */
	public function test_spam_reason_in_sidebar() {
		wp_set_current_user( $this->factory->user->create( array( 'role' => 'administrator' ) ) );
		wp_get_current_user()->add_cap( 'frm_edit_entries' );
		$form_id  = $this->factory->form->create();
		$entry_id = $this->factory->entry->create(
			array(
				'form_id'     => $form_id,
				'is_draft'    => 4,
				'description' => array(
					'spam_source' => 'denylist',
					'test_sample' => true,
				),
			)
		);
		ob_start();

		try {
			FrmEntriesController::entry_sidebar( FrmEntry::getOne( $entry_id ) );
			$html = ob_get_contents();
		} finally {
			ob_end_clean();
		}
		$this->assertStringContainsString( 'Spam reason', $html );
		$this->assertStringContainsString( 'Denylist', $html );
		$this->assertStringNotContainsString( 'Spam_source', $html );
		$this->assertStringNotContainsString( 'Test_sample', $html );
	}
}
