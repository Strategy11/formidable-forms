<?php

/**
 * @group forms
 *
 * @covers FrmForm
 */
#[\PHPUnit\Framework\Attributes\Group( 'forms' )]
#[\PHPUnit\Framework\Attributes\CoversClass( FrmForm::class )]
class test_FrmForm extends FrmUnitTest {

	public function setUp(): void {
		parent::setUp();
		$this->create_users();
	}

	public function test_partial_builder_save_preserves_unsubmitted_field_settings() {
		$form_id   = $this->factory->form->create();
		$edited    = $this->factory->field->create_and_get(
			array(
				'form_id' => $form_id,
				'type'    => 'text',
			)
		);
		$untouched = $this->factory->field->create_and_get(
			array(
				'form_id'       => $form_id,
				'type'          => 'text',
				'name'          => 'Untouched field',
				'default_value' => 'Keep this default',
				'field_options' => array(
					'classes'     => 'frm_half',
					'placeholder' => 'Keep this placeholder',
				),
			)
		);
		$before    = FrmField::getOne( $untouched->id );
		FrmForm::update_fields(
			$form_id,
			array(
				'frm_fields_submitted' => array( $edited->id ),
				'field_options'        => array( 'name_' . $edited->id => 'Changed field' ),
			)
		);

		$this->assertSame( 'Changed field', FrmField::getOne( $edited->id )->name );
		$after = FrmField::getOne( $untouched->id );
		$this->assertSame( $before->name, $after->name );
		$this->assertSame( $before->default_value, $after->default_value );
		$this->assertSame( $before->field_options, $after->field_options );
	}

	public function test_settings_save_only_updates_fields_with_changed_custom_html() {
		$this->set_current_user_to_1();

		$form_id   = $this->factory->form->create();
		$unchanged = $this->factory->field->create_and_get(
			array(
				'form_id' => $form_id,
				'type'    => 'text',
			)
		);
		$changed   = $this->factory->field->create_and_get(
			array(
				'form_id' => $form_id,
				'type'    => 'text',
			)
		);
		$html      = '<div id="frm_field_[id]_container">[input]</div>';
		$values    = array(
			'options'       => array(),
			'field_options' => array(
				// Posted values are slashed, like they are in $_POST.
				'custom_html_' . $unchanged->id => wp_slash( $html ),
				'custom_html_' . $changed->id   => wp_slash( $html ),
			),
		);

		$field_ids = array( $unchanged->id, $changed->id );

		// The first save stores the posted HTML for both fields.
		$this->save_settings_page_html( $values, $field_ids );

		$values['field_options'][ 'custom_html_' . $changed->id ] = wp_slash( '<div class="changed">[input]</div>' );

		$updates = did_action( 'frm_field_updated' );
		$this->save_settings_page_html( $values, $field_ids );

		$this->assertSame( 1, did_action( 'frm_field_updated' ) - $updates, 'Only the field whose custom HTML changed should be updated.' );
		$this->assertSame( $html, FrmField::getOne( $unchanged->id )->field_options['custom_html'], 'The unchanged field should keep its custom HTML.' );
		$this->assertSame(
			'<div class="changed">[input]</div>',
			FrmField::getOne( $changed->id )->field_options['custom_html'],
			'The changed field should store the new custom HTML.'
		);
	}

	/**
	 * Run the settings page step of FrmForm::update_fields() for each field.
	 *
	 * The test bootstrap defines WP_IMPORTING, and with it defined update_fields() also runs the
	 * builder update for every field. That hides the settings page step, so it is called directly.
	 *
	 * @param array $values    The posted form settings.
	 * @param array $field_ids The IDs of the fields to save.
	 *
	 * @return void
	 */
	private function save_settings_page_html( $values, $field_ids ) {
		foreach ( $field_ids as $field_id ) {
			$field = FrmField::getOne( $field_id );
			$this->run_private_method( array( 'FrmForm', 'get_settings_page_html' ), array( $values, &$field ) );
		}
	}

	public function test_settings_page_save_keeps_posted_item_meta() {
		$form_id  = $this->factory->form->create();
		$existing = $this->factory->field->create_and_get(
			array(
				'form_id' => $form_id,
				'type'    => 'text',
			)
		);
		$missing  = $this->factory->field->create_and_get(
			array(
				'form_id' => $form_id,
				'type'    => 'text',
			)
		);

		$values = FrmForm::update_fields(
			$form_id,
			array(
				'options'   => array(),
				'item_meta' => array( $existing->id => 'posted' ),
			)
		);

		$this->assertSame( 'posted', $values['item_meta'][ $existing->id ] );
		$this->assertArrayHasKey( $missing->id, $values['item_meta'] );
		$this->assertSame( '', $values['item_meta'][ $missing->id ] );
	}

	public function test_create() {
		$values  = FrmFormsHelper::setup_new_vars( false );
		$form_id = FrmForm::create( $values );
		$this->assertIsNumeric( $form_id );
		$this->assertNotEmpty( $form_id );
	}

	public function test_duplicate() {
		$form = $this->factory->form->get_object_by_id( $this->all_fields_form_key );
		$id   = FrmForm::duplicate( $form->id );
		$this->assertIsNumeric( $id );
		$this->assertNotEmpty( $id );

		// Check the number of form actions
		$original_actions = FrmFormAction::get_action_for_form( $form->id );
		$new_actions      = FrmFormAction::get_action_for_form( $id );
		$this->assertCount( count( $original_actions ), $new_actions );
	}

	protected function _check_if_child_fields_duplicate( $old_child_forms, $new_child_forms ) {
		// Just check the first form
		$old_child_form = reset( $old_child_forms );
		$new_child_form = reset( $new_child_forms );

		// Get all fields in each form
		$old_child_form_fields = FrmField::get_all_for_form( $old_child_form->id );
		$new_child_form_fields = FrmField::get_all_for_form( $new_child_form->id );

		// Check if there are the same number of child form fields in the duplicated child form
		$this->assertCount( count( $old_child_form_fields ), $new_child_form_fields, 'When a form is duplicated, the fields in the repeating section are not duplicated correctly.' ); // phpcs:ignore SlevomatCodingStandard.Files.LineLength.LineTooLong
	}

	public function test_destroy() {
		$forms = FrmForm::getAll();
		$this->assertNotEmpty( count( $forms ) );

		foreach ( $forms as $form ) {
			if ( $form->is_template ) {
				continue;
			}

			FrmForm::destroy( $form->id );
			$form_exists = FrmForm::getOne( $form->id );
			$this->assertNotInstanceOf( \stdClass::class, $form_exists, 'Failed to delete form ' . $form->form_key );

			$subforms_exist = FrmForm::getAll( array( 'parent_form_id' => $form->id ) );
			$this->assertEmpty( $subforms_exist, 'Failed to delete child forms for parent form ' . $form->form_key );
		}
	}

	/**
	 * A key that starts with a form ID must not be read as that ID.
	 */
	public function test_trash_with_form_key() {
		$other_id = $this->factory->form->create();
		$form_id  = $this->factory->form->create( array( 'form_key' => $other_id . 'abc' ) );
		$other    = $this->get_stored_form( $other_id );

		$this->assertSame( 1, FrmForm::trash( $other_id . 'abc' ) );
		$this->assertSame( 'trash', $this->get_stored_form( $form_id )->status );
		$this->assertSame( (array) $other, (array) $this->get_stored_form( $other_id ) );
	}

	public function test_trash_with_plain_form_key() {
		$other_id = $this->factory->form->create();
		$form_id  = $this->factory->form->create( array( 'form_key' => 'my-form-key' ) );

		// A key read as a number is 0, which is the parent ID of every top-level form.
		$this->assertSame( 1, FrmForm::trash( 'my-form-key' ) );
		$this->assertSame( 'trash', $this->get_stored_form( $form_id )->status );
		$this->assertSame( 'published', $this->get_stored_form( $other_id )->status );
	}

	public function test_trash_keeps_child_form_options() {
		$parent_id = $this->factory->form->create( array( 'options' => array( 'submit_value' => 'Send parent' ) ) );
		$child_id  = $this->factory->form->create(
			array(
				'parent_form_id' => $parent_id,
				'options'        => array( 'submit_value' => 'Send child' ),
			)
		);

		FrmForm::trash( $parent_id );

		$child   = $this->get_stored_form( $child_id );
		$options = maybe_unserialize( $child->options );

		$this->assertSame( 'trash', $child->status );
		$this->assertSame( 'Send child', $options['submit_value'] );
		$this->assertArrayHasKey( 'trash_time', $options, 'A trashed form with no trash_time is deleted by the next cleanup.' );
	}

	public function test_set_status_with_form_key() {
		$form_id  = $this->factory->form->create( array( 'form_key' => 'status-by-key' ) );
		$other_id = $this->factory->form->create();

		FrmForm::set_status( 'status-by-key', 'draft' );
		$this->assertSame( 'draft', $this->get_stored_form( $form_id )->status );
		$this->assertSame( 'published', $this->get_stored_form( $other_id )->status );

		FrmForm::set_status( array( 'status-by-key' ), 'published' );
		$this->assertSame( 'published', $this->get_stored_form( $form_id )->status );

		$this->assertFalse( FrmForm::set_status( 'no-such-key', 'draft' ) );
		$this->assertFalse( FrmForm::set_status( array( 'no-such-key' ), 'draft' ) );
		$this->assertSame( 'published', $this->get_stored_form( $other_id )->status );

		// sanitize_title() would turn this key into the first one.
		$look_alike_id = $this->factory->form->create( array( 'form_key' => 'double-dash' ) );
		$dash_id       = $this->factory->form->create( array( 'form_key' => 'double--dash' ) );

		FrmForm::set_status( 'double--dash', 'draft' );
		$this->assertSame( 'draft', $this->get_stored_form( $dash_id )->status );
		$this->assertSame( 'published', $this->get_stored_form( $look_alike_id )->status );
	}

	/**
	 * @param int $form_id
	 *
	 * @return stdClass The stored row, read without the cache.
	 */
	private function get_stored_form( $form_id ) {
		global $wpdb;
		return $wpdb->get_row( $wpdb->prepare( 'SELECT status, options FROM %i WHERE id = %d', $wpdb->prefix . 'frm_forms', $form_id ) );
	}

	public function test_set_status() {
		$form_id_1 = $this->factory->form->create();
		$form_id_2 = $this->factory->form->create();

		FrmForm::set_status( $form_id_1, 'draft' );
		FrmForm::set_status( $form_id_2, 'draft' );

		$this->assertSame( 'draft', FrmForm::getOne( $form_id_1 )->status );
		$this->assertSame( 'draft', FrmForm::getOne( $form_id_2 )->status );

		// An array of ids runs a single prepared query.
		$result = FrmForm::set_status( array( $form_id_1, $form_id_2 ), 'published' );

		$this->assertNotFalse( $result );
		$this->assertSame( 'published', FrmForm::getOne( $form_id_1 )->status );
		$this->assertSame( 'published', FrmForm::getOne( $form_id_2 )->status );
	}

	/**
	 * @group visibility
	 *
	 * @see FrmForm::is_visible_to_user
	 */
	#[\PHPUnit\Framework\Attributes\Group( 'visibility' )]
	public function test_is_form_visible_to_user() {
		$this->assert_form_is_visible( 'administrator', 'editor', 'Administrator can view a form set to editor' );
		$this->assert_form_is_hidden( 'editor', 'administrator', 'Editor cannot view form set to administrator' );
		$this->assert_form_is_visible( 'editor', array( 'administrator', 'editor' ), 'Editor can view form set to both administrator and editor' );

		// The Logged-In Users option is actually an empty string
		$this->assert_form_is_visible( 'editor', '', 'Editor can view form set to logged in users' );
		$this->assert_form_is_visible( 'subscriber', '', 'Subscriber can view form set to logged in users' );
		$this->assert_form_is_visible( 'subscriber', '', 'Subscriber can view form set to logged in users' );
		$this->assert_form_is_hidden( 'loggedout', '', 'Logged out user cannot view form set to logged in users' );

		$this->assert_form_is_hidden( 'loggedout', 'editor', 'Logged out user cannot view form set to editors' );

		// Array options are expected to only match directly
		$this->assert_form_is_hidden( 'editor', array( 'subscriber' ), 'Editors should not set a form assigned to subscribers' );
		$this->assert_form_is_hidden( 'editor', array( 'contributor', 'author' ), 'Editors should not set a form assigned to contributors and authors' );
		$this->assert_form_is_hidden( 'subscriber', array( 'editor', 'author' ), 'Contributors should not set a form assigned to editors and authors' );
		$this->assert_form_is_hidden( 'subscriber', array( 'author', 'administrator' ), 'Contributors should not set a form assigned to authors and administrators' );

		// Test custom roles
		$this->assert_form_is_visible( 'formidable_custom_role', 'formidable_custom_role', 'Custom role should be able to see a form assigned to it' );
		$this->assert_form_is_visible( 'formidable_custom_role', '', 'Custom role should be able to see a form assigned to logged in users' );
		$this->assert_form_is_hidden( 'formidable_custom_role', array( 'administrator' ), 'Custom role should not be able to see a form not assigned to it' );
		$this->assert_form_is_hidden( 'formidable_custom_role', array( 'editor', 'subscriber' ), 'Custom role should not be able to see a form not assigned to it' );
	}

	/**
	 * @param string       $capability
	 * @param array|string $visibility
	 *
	 * @return bool
	 */
	private function form_is_visible( $capability, $visibility ) {
		$form = FrmForm::getOne( 'contact-db12' );

		$this->use_frm_role( $capability );

		$form->logged_in                 = 1;
		$form->options['logged_in_role'] = $visibility;
		return FrmForm::is_visible_to_user( $form );
	}

	/**
	 * @param string       $capability
	 * @param array|string $visibility
	 * @param string       $message
	 */
	private function assert_form_is_visible( $capability, $visibility, $message = '' ) {
		$this->assertTrue( $this->form_is_visible( $capability, $visibility ), $message );
	}

	/**
	 * @param string       $capability
	 * @param array|string $visibility
	 * @param string       $message
	 */
	private function assert_form_is_hidden( $capability, $visibility, $message = '' ) {
		$this->assertFalse( $this->form_is_visible( $capability, $visibility ), $message );
	}

	public function test_sanitize_field_opt() {
		$this->assert_sanitize_field_opt_calc( '', '<div></div>', 'HTML should be stripped from calculations' );

		$original_value = '[189] > 1 && [189] < 5 ? 20 : [189] > 5 && [189] < 8 ? 21 : 0';
		$this->assert_sanitize_field_opt_calc( $original_value, $original_value, 'comparisons should not be detected as unsafe html tags' );

		$safe_less_than_comparison = '50 < 100 ? 1 : 0';
		$this->assert_sanitize_field_opt_calc( $safe_less_than_comparison, $safe_less_than_comparison );
		$this->assert_sanitize_field_opt_calc( $safe_less_than_comparison, '50<100 ? 1 : 0', 'unspaced comparisons will be padded by a space to avoid strip_tags issues.' );
		$this->assert_sanitize_field_opt_calc( $safe_less_than_comparison, '50 <100 ? 1 : 0' );
		$this->assert_sanitize_field_opt_calc( $safe_less_than_comparison, '50< 100 ? 1 : 0' );

		$original_value = '50>100 ? 1 : 0';
		$this->assert_sanitize_field_opt_calc( $original_value, $original_value, 'greater than comparisons do not get stripped, so they do not get any additional string padding.' ); // phpcs:ignore SlevomatCodingStandard.Files.LineLength.LineTooLong

		$original_value = '50 >100 ? 1 : 0';
		$this->assert_sanitize_field_opt_calc( $original_value, $original_value );

		$safe_less_than_equals_comparison = '50 <= 100 ? 1 : 0';
		$this->assert_sanitize_field_opt_calc( $safe_less_than_equals_comparison, $safe_less_than_equals_comparison );
		$this->assert_sanitize_field_opt_calc( '50 <= 100 ? 1 : 0', '50<=100 ? 1 : 0' );

		$original_value = '50 >=100 ? 1 : 0';
		$this->assert_sanitize_field_opt_calc( $original_value, $original_value );

		$original_value = '50>= 100 ? 1 : 0';
		$this->assert_sanitize_field_opt_calc( $original_value, $original_value );

		$original_value = '50>=100 ? 1 : 0';
		$this->assert_sanitize_field_opt_calc( $original_value, $original_value );
	}

	/**
	 * @param string $expected
	 * @param string $original_value
	 * @param string $message
	 */
	private function assert_sanitize_field_opt_calc( $expected, $original_value, $message = '' ) {
		$value = $original_value;
		$this->sanitize_field_opt( 'calc', $value );
		$this->assertSame( $expected, $value, $message );
	}

	/**
	 * @param string $opt
	 */
	private function sanitize_field_opt( $opt, &$value ) {
		return $this->run_private_method(
			array( 'FrmForm', 'sanitize_field_opt' ),
			array( $opt, &$value )
		);
	}

	public function test_normalize_calc_spaces() {
		$this->assertSame( '5 < 10', $this->normalize_calc_spaces( '5<10' ) );
		$this->assertSame( '5 < 10', $this->normalize_calc_spaces( '5 <10' ) );
		$this->assertSame( '5 < 10', $this->normalize_calc_spaces( '5< 10' ) );
		$this->assertSame( '1 < 2 && 3 < 4 && 5 < 6', $this->normalize_calc_spaces( '1<2 && 3<4 && 5<6' ) );
		$this->assertSame( '5 <= 10', $this->normalize_calc_spaces( '5<=10' ) );
		$this->assertSame( '5 <= 10', $this->normalize_calc_spaces( '5 <=10' ) );
		$this->assertSame( '5 <= 10', $this->normalize_calc_spaces( '5<= 10' ) );
		$this->assertSame( '1 <= 2 && 3 <= 4 && 5 <= 6', $this->normalize_calc_spaces( '1<=2 && 3<=4 && 5<=6' ) );
	}

	/**
	 * @param string $calc
	 */
	private function normalize_calc_spaces( $calc ) {
		return $this->run_private_method( array( 'FrmForm', 'normalize_calc_spaces' ), array( $calc ) );
	}

	public function test_getName() {
		$form_name = 'Test form';
		$form_id   = $this->factory->form->create( array( 'name' => $form_name ) );
		$name      = FrmForm::getName( (string) $form_id );
		$this->assertSame( $form_name, $name );
	}

	public function test_getOne() {
		// Test to make sure a form with no options column value still has an array $form->options value.
		$form_id = $this->create_a_form_with_an_empty_options_column();
		$form    = FrmForm::getOne( $form_id );
		$this->assertIsArray( $form->options );
		$this->assertArrayHasKey( 'custom_style', $form->options );

		// Test a regular form. $form->options should be an array and it should not be empty.
		$form = FrmForm::getOne( 'contact-with-email' );
		$this->assertIsArray( $form->options );
		$this->assertNotEmpty( $form->options );
	}

	public function test_getone_caches_decoded_options() {
		$form = $this->factory->form->create_and_get();
		$this->clear_form_object_cache( $form->id );

		FrmForm::getOne( $form->id );

		$cached = wp_cache_get( $form->id, 'frm_form' );
		$this->assertIsObject( $cached );
		$this->assertIsArray( $cached->options );
	}

	public function test_getall_caches_decoded_options() {
		$form = $this->factory->form->create_and_get();
		$this->clear_form_object_cache( $form->id );

		FrmForm::getAll( array( 'id' => $form->id ) );

		$cached = wp_cache_get( $form->id, 'frm_form' );
		$this->assertIsObject( $cached );
		$this->assertIsArray( $cached->options );
	}

	public function test_getone_returns_same_options_on_cache_miss_and_hit() {
		$description = 'Say "hello" to C:\\path\\file and it\'s done';
		$form_id     = $this->factory->form->create(
			array(
				'options' => array(
					// Form saves receive slashed $_POST data.
					'description' => wp_slash( $description ),
				),
			)
		);
		$this->clear_form_object_cache( $form_id );

		$miss   = FrmForm::getOne( $form_id );
		$cached = wp_cache_get( $form_id, 'frm_form' );
		$this->assertIsObject( $cached, 'The first read should prime the form cache.' );
		$hit = FrmForm::getOne( $form_id );

		$this->assertSame( $description, $miss->options['description'] );
		$this->assertSame( $miss->options, $hit->options );
		$this->assertSame( $miss->options, wp_unslash( $cached->options ), 'The cache should hold the decoded options.' );
	}

	/**
	 * Remove every cached copy of a form so the next read queries the database.
	 *
	 * @param int|string $form_id The form id.
	 *
	 * @return void
	 */
	private function clear_form_object_cache( $form_id ) {
		FrmDb::cache_delete_group( 'frm_form' );
		wp_cache_delete( $form_id, 'frm_form' );
	}

	/**
	 * Create a form with no options column value.
	 *
	 * @return int
	 */
	private function create_a_form_with_an_empty_options_column() {
		global $wpdb;
		$form_id = $this->factory->form->create();
		$wpdb->update(
			$wpdb->prefix . 'frm_forms',
			array(
				'options' => '',
			),
			array(
				'id' => $form_id,
			)
		);
		FrmForm::clear_form_cache();
		return $form_id;
	}
}
