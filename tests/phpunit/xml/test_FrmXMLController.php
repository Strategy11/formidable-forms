<?php

/**
 * @covers FrmXMLController
 */
#[\PHPUnit\Framework\Attributes\CoversClass( FrmXMLController::class )]
class test_FrmXMLController extends FrmUnitTest {

	public function test_validate_xml_url() {
		$example_access_key_id = 'ABC123';
		$expires               = time();
		$signature             = 'DEF456';
		$example_url           = "https://s3.amazonaws.com/fp.strategy11.com/form-templates/contact-us-form.xml?AWSAccessKeyId={$example_access_key_id}&Expires={$expires}&Signature={$signature}"; // phpcs:ignore SlevomatCodingStandard.Files.LineLength.LineTooLong

		$this->assertTrue( $this->validate_xml_url( $example_url ) );
		$this->assertFalse( $this->validate_xml_url( 'https://example.com' ), 'We want to block any requests that are not from our S3 Bucket' );
	}

	/**
	 * @param string $url
	 *
	 * @return bool
	 */
	private function validate_xml_url( $url ) {
		return $this->run_private_method( array( 'FrmXMLController', 'validate_xml_url' ), array( $url ) );
	}

	/**
	 * The Import/Export page renders two <form> elements (Import, Export). Both
	 * need distinct accessible names or they violate the aria_landmark_name_unique
	 * a11y rule.
	 *
	 * @see FrmXMLController::form
	 */
	public function test_form_has_unique_landmark_names_for_import_and_export_forms() {
		ob_start();
		FrmXMLController::form();
		$html = ob_get_clean();

		// Assert the two specific labels directly rather than a bare form count — a hook fired inside
		// FrmXMLController::form() (e.g. frm_import_settings) adding its own <form> is a real extension
		// point other add-ons already use here, and shouldn't fail this test as long as Import/Export
		// themselves still have distinct, non-empty accessible names.
		preg_match_all( '/<form\b[^>]*aria-label="([^"]*)"[^>]*>/', $html, $matches );
		$this->assertContains( 'Import', $matches[1], 'Import form is missing its aria-label' );
		$this->assertContains( 'Export', $matches[1], 'Export form is missing its aria-label' );
		$this->assertSame( array_unique( $matches[1] ), $matches[1], 'Form landmarks must have distinct accessible names' );
	}

	/**
	 * @covers FrmXMLController::form
	 */
	public function test_export_table_headers_are_th() {
		$this->set_user_by_role( 'administrator' );

		ob_start();
		FrmXMLController::form();
		$html  = ob_get_clean();
		$thead = substr( $html, strpos( $html, '<thead>' ), strpos( $html, '</thead>' ) - strpos( $html, '<thead>' ) );

		$this->assertStringContainsString(
			'<th scope="col" class="column-cb check-column">',
			$thead,
			'The Export table\'s cb column header cell must be a real <th scope="col">, not a <td>, for IBM table_headers_exists.'
		);
		$this->assertStringNotContainsString( '<td', $thead );
	}

	/**
	 * The export table counts entries in one grouped query, excludes spam, and shows 0 for a form with no entries.
	 *
	 * @see FrmXMLController::form
	 */
	public function test_form_groups_entry_counts_and_excludes_spam() {
		$forms   = $this->create_forms_for_entry_counts();
		$grouped = 0;
		$counter = $this->count_grouped_entry_queries( $grouped );

		add_filter( 'query', $counter );
		$counts = $this->get_rendered_entry_counts();
		remove_filter( 'query', $counter );

		$this->assertSame( 1, $grouped, 'Entry counts should be fetched with one grouped query.' );
		$this->assertSame( 2, $counts[ $forms['with_spam'] ] ?? null, 'The count should include drafts and exclude spam.' );
		$this->assertSame( 0, $counts[ $forms['empty'] ] ?? null, 'A form with no entries should show 0.' );
	}

	/**
	 * A registered frm_exclude_spam_entries filter can vary by form, so each form is counted on its own.
	 *
	 * @see FrmXMLController::form
	 */
	public function test_form_counts_entries_per_form_when_spam_filter_is_registered() {
		$forms   = $this->create_forms_for_entry_counts();
		$grouped = 0;
		$counter = $this->count_grouped_entry_queries( $grouped );
		$spam_id = $forms['with_spam'];
		$include = static function ( $exclude, $where ) use ( $spam_id ) {
			if ( is_array( $where ) && isset( $where['form_id'] ) && is_numeric( $where['form_id'] ) && (int) $where['form_id'] === $spam_id ) {
				return false;
			}
			return $exclude;
		};

		add_filter( 'query', $counter );
		add_filter( 'frm_exclude_spam_entries', $include, 10, 2 );
		$counts = $this->get_rendered_entry_counts();
		remove_filter( 'frm_exclude_spam_entries', $include, 10 );
		remove_filter( 'query', $counter );

		$this->assertSame( 0, $grouped, 'A registered spam filter should skip the grouped query.' );
		$this->assertSame( 3, $counts[ $forms['with_spam'] ] ?? null, 'The per-form filter result should include spam for this form.' );
		$this->assertSame( 0, $counts[ $forms['empty'] ] ?? null, 'A form with no entries should show 0.' );
	}

	/**
	 * Create one form with a published, a draft and a spam entry, and one form with no entries.
	 *
	 * @return array<string, int>
	 */
	private function create_forms_for_entry_counts() {
		global $wpdb;
		$with_spam = (int) $this->factory->form->create();
		$empty     = (int) $this->factory->form->create();

		$this->factory->entry->create( array( 'form_id' => $with_spam ) );
		$this->factory->entry->create(
			array(
				'form_id'  => $with_spam,
				'is_draft' => 1,
			)
		);
		$spam = $this->factory->entry->create( array( 'form_id' => $with_spam ) );
		$wpdb->update( $wpdb->prefix . 'frm_items', array( 'is_draft' => FrmEntriesHelper::SPAM_ENTRY_STATUS ), array( 'id' => $spam ) );
		FrmEntry::clear_cache();

		return array(
			'with_spam' => $with_spam,
			'empty'     => $empty,
		);
	}

	/**
	 * Build a query filter that counts grouped entry count queries.
	 *
	 * @param int $grouped Number of grouped entry count queries run so far.
	 *
	 * @return Closure
	 */
	private function count_grouped_entry_queries( &$grouped ) {
		return static function ( $query ) use ( &$grouped ) {
			if ( str_contains( $query, 'frm_items' ) && false !== stripos( $query, 'GROUP BY form_id' ) ) {
				++$grouped;
			}
			return $query;
		};
	}

	/**
	 * Render the Import/Export page and read the entry count shown for each form.
	 *
	 * @return array<int, int> Entry counts keyed by form ID.
	 */
	private function get_rendered_entry_counts() {
		$warnings = array();
		// A missing count row must not reach the view as an undefined array key.
		set_error_handler(
			static function ( $errno, $errstr ) use ( &$warnings ) {
				$warnings[] = $errstr;
				return true;
			},
			E_WARNING
		);
		ob_start();
		FrmXMLController::form();
		$html = ob_get_clean();
		restore_error_handler();

		$this->assertSame( array(), $warnings, 'Rendering the entry counts should not raise warnings.' );

		preg_match_all( '/page=formidable-entries(?:&|&#038;|&amp;)form=(\d+)"[^>]*>\s*(\d+)\s*</', $html, $matches, PREG_SET_ORDER );
		$counts = array();

		foreach ( $matches as $match ) {
			$counts[ (int) $match[1] ] = (int) $match[2];
		}

		return $counts;
	}
}
