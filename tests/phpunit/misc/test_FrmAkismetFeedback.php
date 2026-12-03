<?php

/**
 * @covers FrmEntryValidate::get_akismet_values_for_entry
 * @covers FrmSpamEntriesHelper
 * @covers FrmSpamEntriesController
 */
class test_FrmAkismetFeedback extends FrmUnitTest {

	/**
	 * A report uses the submitter's details saved with the entry, not the moderator's request.
	 *
	 * @return void
	 */
	public function test_values_come_from_the_entry() {
		wp_set_current_user( $this->factory->user->create( array( 'role' => 'administrator' ) ) );
		$form_id   = $this->factory->form->create();
		$text_id   = $this->factory->field->create(
			array(
				'form_id' => $form_id,
				'type'    => 'text',
			)
		);
		$email_id  = $this->factory->field->create(
			array(
				'form_id' => $form_id,
				'type'    => 'email',
			)
		);
		$hidden_id = $this->factory->field->create(
			array(
				'form_id' => $form_id,
				'type'    => 'hidden',
			)
		);
		$entry     = (object) array(
			'id'          => 1,
			'form_id'     => $form_id,
			'user_id'     => 0,
			'ip'          => '203.0.113.7',
			'created_at'  => '2026-11-30 12:00:00',
			'description' => wp_json_encode(
				array(
					'browser'     => 'Spam Bot 1.0',
					'referrer'    => 'https://example.com/contact',
					'spam_source' => 'manual',
				)
			),
			'metas'       => array(
				$text_id   => 'Buy cheap watches',
				$email_id  => 'spammer@example.com',
				$hidden_id => 'secret-tracking-value',
			),
		);

		$values = FrmEntryValidate::get_akismet_values_for_entry( $entry );

		$this->assertSame( 'formidable', $values['comment_type'] );
		$this->assertSame( '203.0.113.7', $values['user_ip'] );
		$this->assertSame( 'Spam Bot 1.0', $values['user_agent'] );
		$this->assertSame( 'https://example.com/contact', $values['referrer'] );
		$this->assertSame( '2026-11-30T12:00:00+00:00', $values['comment_date_gmt'] );
		$this->assertSame( 'spammer@example.com', $values['comment_author_email'], 'A guest entry should report the email from its values, not the moderator.' );
		$this->assertArrayNotHasKey( 'user_ID', $values );
		$this->assertStringContainsString( 'Buy cheap watches', $values['comment_content'] );
		$this->assertStringNotContainsString( 'spammer@example.com', $values['comment_content'], 'The author email is sent once, as the author.' );
		$this->assertStringNotContainsString( 'secret-tracking-value', $values['comment_content'], 'Hidden fields are never sent to Akismet.' );
	}

	/**
	 * Entries submitted by a logged in user report that user.
	 *
	 * @return void
	 */
	public function test_values_report_the_entry_user() {
		$submitter = $this->factory->user->create(
			array(
				'role'         => 'subscriber',
				'display_name' => 'Entry Author',
				'user_email'   => 'author@example.com',
			)
		);
		wp_set_current_user( $this->factory->user->create( array( 'role' => 'administrator' ) ) );
		$form_id = $this->factory->form->create();
		$text_id = $this->factory->field->create(
			array(
				'form_id' => $form_id,
				'type'    => 'text',
			)
		);
		$entry   = (object) array(
			'id'          => 1,
			'form_id'     => $form_id,
			'user_id'     => $submitter,
			'ip'          => '203.0.113.7',
			'created_at'  => '2026-11-30 12:00:00',
			'description' => '',
			'metas'       => array( $text_id => 'Hello' ),
		);

		$values = FrmEntryValidate::get_akismet_values_for_entry( $entry );

		$this->assertSame( $submitter, $values['user_ID'] );
		$this->assertSame( 'Entry Author', $values['comment_author'] );
		$this->assertSame( 'author@example.com', $values['comment_author_email'] );
		$this->assertSame( '', $values['user_agent'], 'A missing browser should not fall back to the moderator\'s browser.' );
	}

	/**
	 * Entries without an IP address or values have nothing useful to report.
	 *
	 * @return void
	 */
	public function test_values_are_empty_without_ip_or_metas() {
		$entry = (object) array(
			'id'          => 1,
			'form_id'     => 1,
			'ip'          => '',
			'created_at'  => '2026-11-30 12:00:00',
			'description' => '',
			'metas'       => array( 1 => 'Hello' ),
		);
		$this->assertSame( array(), FrmEntryValidate::get_akismet_values_for_entry( $entry ) );

		$entry->ip    = '203.0.113.7';
		$entry->metas = array();
		$this->assertSame( array(), FrmEntryValidate::get_akismet_values_for_entry( $entry ) );
	}

	/**
	 * Entries flagged by Akismet, or reported to it as spam, can be reported as not spam.
	 *
	 * @return void
	 */
	public function test_is_akismet_spam() {
		$cases = array(
			array( array( 'spam_source' => 'akismet' ), true ),
			array( array( 'spam_source' => 'akismet_discard' ), true ),
			array(
				array(
					'spam_source'    => 'manual',
					'akismet_report' => 'spam',
				),
				true,
			),
			array(
				array(
					'spam_source'    => 'manual',
					'akismet_report' => 'ham',
				),
				false,
			),
			array( array( 'spam_source' => 'manual' ), false ),
			array( array( 'spam_source' => 'honeypot' ), false ),
			array( '', false ),
		);

		foreach ( $cases as $case ) {
			$entry = (object) array( 'description' => is_array( $case[0] ) ? wp_json_encode( $case[0] ) : $case[0] );
			$this->assertSame( $case[1], FrmSpamEntriesHelper::is_akismet_spam( $entry ), wp_json_encode( $case[0] ) );
		}
	}

	/**
	 * Without Akismet, nothing is reported and "Mark as spam" stays a single click.
	 *
	 * @return void
	 */
	public function test_inactive_akismet_keeps_single_click_mark_spam() {
		if ( FrmSpamEntriesHelper::is_akismet_available() ) {
			$this->markTestSkipped( 'This test requires Akismet to be inactive.' );
		}

		wp_set_current_user( $this->factory->user->create( array( 'role' => 'administrator' ) ) );
		wp_get_current_user()->add_cap( 'frm_delete_entries' );
		wp_get_current_user()->add_cap( 'frm_view_entries' );
		$entry_id = $this->factory->entry->create( array( 'form_id' => $this->factory->form->create() ) );
		$entry    = FrmEntry::getOne( $entry_id );

		$this->assertFalse( FrmSpamEntriesHelper::report_to_akismet( $entry_id, 'spam' ) );

		$rows = FrmSpamEntriesController::row_actions( array(), $entry );
		$this->assertStringNotContainsString( 'frm-open-mark-spam-modal', $rows['mark_spam'] );
		$sidebar = FrmSpamEntriesController::sidebar_actions( array(), array( 'entry' => $entry ) );
		$this->assertArrayNotHasKey( 'class', $sidebar['frm_mark_spam'] );

		ob_start();
		FrmSpamEntriesController::show_mark_spam_modal();
		$this->assertSame( '', ob_get_clean() );
	}

	/**
	 * Asking for an Akismet report that cannot be sent still marks the entry, and explains the report failed.
	 *
	 * @return void
	 */
	public function test_failed_report_still_marks_spam() {
		if ( FrmSpamEntriesHelper::is_akismet_available() ) {
			$this->markTestSkipped( 'This test requires Akismet to be inactive.' );
		}

		wp_set_current_user( $this->factory->user->create( array( 'role' => 'administrator' ) ) );
		wp_get_current_user()->add_cap( 'frm_delete_entries' );
		wp_get_current_user()->add_cap( 'frm_view_entries' );
		$entry_id     = $this->factory->entry->create( array( 'form_id' => $this->factory->form->create() ) );
		$original_get = $_GET;
		$_GET         = array(
			'id'          => $entry_id,
			'frm_akismet' => '1',
			'_wpnonce'    => wp_create_nonce( 'frm_mark_spam_' . $entry_id ),
		);
		ob_start();

		try {
			FrmSpamEntriesController::mark_spam();
			$html = ob_get_contents();
			ob_clean();

			// A reload does not try to report the entry again.
			FrmSpamEntriesController::mark_spam();
			$reload = ob_get_contents();
		} finally {
			ob_end_clean();
			$_GET = $original_get;
		}

		$this->assertTrue( FrmSpamEntriesHelper::is_spam( FrmEntry::getOne( $entry_id ) ) );
		$this->assertStringContainsString( 'The entry was marked as spam.', $html );
		$this->assertStringContainsString( 'could not be reported to Akismet', $html );
		$this->assertStringNotContainsString( 'could not be reported to Akismet', $reload );
	}

	/**
	 * Marking an entry as spam and then as not spam sends each report with the submitter's details.
	 *
	 * @runInSeparateProcess
	 *
	 * @preserveGlobalState disabled
	 *
	 * @return void
	 */
	#[\PHPUnit\Framework\Attributes\RunInSeparateProcess]
	#[\PHPUnit\Framework\Attributes\PreserveGlobalState( false )]
	public function test_moderation_reports_spam_and_ham() {
		$entry_id = $this->set_up_active_akismet();
		$html     = $this->run_mark_spam( $entry_id, true );
		$this->assertStringContainsString( 'The entry was marked as spam.', $html );
		$this->assertStringNotContainsString( 'could not be reported to Akismet', $html );
		$requests = $this->get_akismet_requests();
		$this->assertCount( 1, $requests );
		$this->assertSame( 'submit-spam', $requests[0]['path'] );

		parse_str( $requests[0]['request'], $sent );
		$this->assertSame( '203.0.113.7', $sent['user_ip'] );
		$this->assertSame( 'Spam Bot 1.0', $sent['user_agent'] );
		$this->assertSame( 'spammer@example.com', $sent['comment_author_email'] );
		$this->assertStringContainsString( 'Buy cheap watches', $sent['comment_content'] );
		$this->assertSame( 'spam', $this->get_akismet_report( $entry_id ) );

		$html = $this->run_not_spam( $entry_id, true );
		$this->assertStringContainsString( 'The entry was marked as not spam.', $html );
		$this->assertStringNotContainsString( 'could not be reported to Akismet', $html );
		$requests = $this->get_akismet_requests();
		$this->assertCount( 2, $requests );
		$this->assertSame( 'submit-ham', $requests[1]['path'] );
		$this->assertSame( 'ham', $this->get_akismet_report( $entry_id ) );
	}

	/**
	 * Nothing is sent when the moderator leaves the Akismet boxes unchecked,
	 * and entries Akismet never treated as spam are not reported as not spam.
	 *
	 * @runInSeparateProcess
	 *
	 * @preserveGlobalState disabled
	 *
	 * @return void
	 */
	#[\PHPUnit\Framework\Attributes\RunInSeparateProcess]
	#[\PHPUnit\Framework\Attributes\PreserveGlobalState( false )]
	public function test_reports_only_when_chosen() {
		$entry_id = $this->set_up_active_akismet();

		$this->run_mark_spam( $entry_id, false );
		$this->assertTrue( FrmSpamEntriesHelper::is_spam( FrmEntry::getOne( $entry_id ) ) );
		$this->assertSame( array(), Akismet::$requests, 'An unchecked box should not report the entry.' );

		// The entry was never reported, so a posted checkbox is ignored.
		$this->run_not_spam( $entry_id, true );
		$this->assertFalse( FrmSpamEntriesHelper::is_spam( FrmEntry::getOne( $entry_id ) ) );
		$this->assertSame( array(), Akismet::$requests, 'An entry Akismet never saw as spam should not be reported as not spam.' );
	}

	/**
	 * A report Akismet does not accept still marks the entry, explains the failure, and is not remembered.
	 *
	 * @runInSeparateProcess
	 *
	 * @preserveGlobalState disabled
	 *
	 * @return void
	 */
	#[\PHPUnit\Framework\Attributes\RunInSeparateProcess]
	#[\PHPUnit\Framework\Attributes\PreserveGlobalState( false )]
	public function test_rejected_report_is_not_saved() {
		$entry_id          = $this->set_up_active_akismet();
		Akismet::$response = array( array(), 'invalid' );

		$html = $this->run_mark_spam( $entry_id, true );

		$this->assertCount( 1, $this->get_akismet_requests() );
		$this->assertTrue( FrmSpamEntriesHelper::is_spam( FrmEntry::getOne( $entry_id ) ) );
		$this->assertStringContainsString( 'could not be reported to Akismet', $html );
		$this->assertStringNotContainsString( 'no IP address', $html );
		$this->assertSame( '', $this->get_akismet_report( $entry_id ) );
	}

	/**
	 * A change another moderator saves while the Akismet request runs is kept when the report is saved.
	 *
	 * @runInSeparateProcess
	 *
	 * @preserveGlobalState disabled
	 *
	 * @return void
	 */
	#[\PHPUnit\Framework\Attributes\RunInSeparateProcess]
	#[\PHPUnit\Framework\Attributes\PreserveGlobalState( false )]
	public function test_report_keeps_concurrent_changes() {
		global $wpdb;

		$entry_id = $this->set_up_active_akismet();

		// The other moderator's request saves to the database, but cannot clear this request's entry cache.
		Akismet::$during_request = static function () use ( $wpdb, $entry_id ) {
			$wpdb->update(
				$wpdb->prefix . 'frm_items',
				array(
					'description' => wp_json_encode(
						array(
							'browser'        => 'Spam Bot 1.0',
							'spam_source'    => 'manual',
							'spam_marked_at' => '2026-01-01 00:00:00',
						)
					),
				),
				array( 'id' => $entry_id )
			);
		};

		$this->assertTrue( FrmSpamEntriesHelper::report_to_akismet( $entry_id, 'spam' ) );

		FrmEntry::clear_cache();
		$description = FrmEntry::getOne( $entry_id )->description;
		FrmAppHelper::unserialize_or_decode( $description );

		$this->assertSame( 'spam', $description['akismet_report'] ?? '' );
		$this->assertSame( 'manual', $description['spam_source'] ?? '' );
		$this->assertSame( '2026-01-01 00:00:00', $description['spam_marked_at'] ?? '' );
	}

	/**
	 * An entry saved without an IP address is not sent, and the moderator is told why.
	 *
	 * @runInSeparateProcess
	 *
	 * @preserveGlobalState disabled
	 *
	 * @return void
	 */
	#[\PHPUnit\Framework\Attributes\RunInSeparateProcess]
	#[\PHPUnit\Framework\Attributes\PreserveGlobalState( false )]
	public function test_entry_without_ip_explains_failure() {
		global $wpdb;

		$entry_id = $this->set_up_active_akismet();
		$wpdb->update( $wpdb->prefix . 'frm_items', array( 'ip' => '' ), array( 'id' => $entry_id ) );
		FrmEntry::clear_cache();

		$html = $this->run_mark_spam( $entry_id, true );

		$this->assertTrue( FrmSpamEntriesHelper::is_spam( FrmEntry::getOne( $entry_id ) ) );
		$this->assertSame( array(), $this->get_akismet_requests() );
		$this->assertStringContainsString( 'could not be reported to Akismet because no IP address was saved with it.', $html );
	}

	/**
	 * With Akismet active, "Mark as spam" opens the modal and "Not spam" offers the Akismet checkbox.
	 *
	 * @runInSeparateProcess
	 *
	 * @preserveGlobalState disabled
	 *
	 * @return void
	 */
	#[\PHPUnit\Framework\Attributes\RunInSeparateProcess]
	#[\PHPUnit\Framework\Attributes\PreserveGlobalState( false )]
	public function test_active_akismet_shows_modal_and_checkbox() {
		$entry_id = $this->set_up_active_akismet();
		$entry    = FrmEntry::getOne( $entry_id );
		$rows     = FrmSpamEntriesController::row_actions( array(), $entry );
		$this->assertStringContainsString( 'class="frm-open-mark-spam-modal"', $rows['mark_spam'] );
		$sidebar = FrmSpamEntriesController::sidebar_actions( array(), array( 'entry' => $entry ) );
		$this->assertSame( 'frm-open-mark-spam-modal', $sidebar['frm_mark_spam']['class'] );

		$original_get = $_GET;
		$_GET         = array( 'page' => 'formidable-entries' );
		set_current_screen( 'dashboard' );
		ob_start();

		try {
			FrmSpamEntriesController::show_mark_spam_modal();
			$modal = ob_get_contents();
		} finally {
			ob_end_clean();
			$_GET = $original_get;
		}

		$this->assertStringContainsString( 'id="frm-mark-spam-modal"', $modal );
		$this->assertStringContainsString( 'id="frm-mark-spam-akismet"', $modal );

		$this->run_mark_spam( $entry_id, false );
		$this->assertStringNotContainsString(
			'frm_not_spam_akismet',
			$this->get_spam_notice( $entry_id ),
			'A manually marked entry that was not reported has nothing to correct.'
		);

		$this->run_not_spam( $entry_id, false );
		$this->run_mark_spam( $entry_id, true );
		$this->assertStringContainsString( 'name="frm_not_spam_akismet"', $this->get_spam_notice( $entry_id ) );
	}

	/**
	 * Load the Akismet stand-in, sign in a moderator and create an entry with submitter details.
	 *
	 * @return int The entry ID.
	 */
	private function set_up_active_akismet() {
		global $wpdb;

		require dirname( __DIR__ ) . '/fixtures/akismet/active-akismet.php';
		update_option( 'wordpress_api_key', 'test-key' );
		$this->assertTrue( FrmSpamEntriesHelper::is_akismet_available() );

		wp_set_current_user( $this->factory->user->create( array( 'role' => 'administrator' ) ) );
		wp_get_current_user()->add_cap( 'frm_delete_entries' );
		wp_get_current_user()->add_cap( 'frm_view_entries' );

		$form_id  = $this->factory->form->create();
		$text_id  = $this->factory->field->create(
			array(
				'form_id' => $form_id,
				'type'    => 'text',
			)
		);
		$email_id = $this->factory->field->create(
			array(
				'form_id' => $form_id,
				'type'    => 'email',
			)
		);
		$entry_id = $this->factory->entry->create(
			array(
				'form_id'   => $form_id,
				'item_meta' => array(
					$text_id  => 'Buy cheap watches',
					$email_id => 'spammer@example.com',
				),
			)
		);

		$wpdb->update(
			$wpdb->prefix . 'frm_items',
			array(
				'ip'          => '203.0.113.7',
				'user_id'     => 0,
				'description' => wp_json_encode(
					array(
						'browser'  => 'Spam Bot 1.0',
						'referrer' => 'https://example.com/contact',
					)
				),
			),
			array( 'id' => $entry_id )
		);
		FrmEntry::clear_cache();

		return $entry_id;
	}

	/**
	 * @param int  $entry_id The entry to mark.
	 * @param bool $report   Whether the Akismet box was checked.
	 *
	 * @return string The page output.
	 */
	private function run_mark_spam( $entry_id, $report ) {
		$original_get = $_GET;
		$_GET         = array(
			'id'       => $entry_id,
			'_wpnonce' => wp_create_nonce( 'frm_mark_spam_' . $entry_id ),
		);

		if ( $report ) {
			$_GET['frm_akismet'] = '1';
		}

		ob_start();

		try {
			FrmSpamEntriesController::mark_spam();
			return (string) ob_get_contents();
		} finally {
			ob_end_clean();
			$_GET = $original_get;
		}
	}

	/**
	 * @param int  $entry_id The entry to restore.
	 * @param bool $report   Whether the Akismet box was checked.
	 *
	 * @return string The page output.
	 */
	private function run_not_spam( $entry_id, $report ) {
		$original_post = $_POST;
		$_POST         = array(
			'id'                 => $entry_id,
			'frm_not_spam_nonce' => wp_create_nonce( 'frm_not_spam' ),
		);

		if ( $report ) {
			$_POST['frm_not_spam_akismet'] = '1';
		}

		ob_start();

		try {
			FrmSpamEntriesController::not_spam();
			return (string) ob_get_contents();
		} finally {
			ob_end_clean();
			$_POST = $original_post;
		}
	}

	/**
	 * @param int $entry_id The spam entry.
	 *
	 * @return string The notice and "Not spam" modal.
	 */
	private function get_spam_notice( $entry_id ) {
		$entry = FrmEntry::getOne( $entry_id );
		ob_start();

		try {
			FrmSpamEntriesController::show_spam_notice(
				array(
					'id'   => $entry_id,
					'form' => FrmForm::getOne( $entry->form_id ),
				)
			);
			return (string) ob_get_contents();
		} finally {
			ob_end_clean();
		}
	}

	/**
	 * Get the requests the Akismet stand-in recorded.
	 *
	 * @return array<int, array{request: string, path: string}>
	 */
	private function get_akismet_requests() {
		$requests = Akismet::$requests;
		return is_array( $requests ) ? $requests : array();
	}

	/**
	 * @param int $entry_id The entry.
	 *
	 * @return string The last report sent to Akismet, or an empty string.
	 */
	private function get_akismet_report( $entry_id ) {
		$description = FrmEntry::getOne( $entry_id )->description;
		FrmAppHelper::unserialize_or_decode( $description );

		return is_array( $description ) ? (string) ( $description['akismet_report'] ?? '' ) : '';
	}
}
