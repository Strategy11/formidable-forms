<?php

/**
 * Behavior tests for the field abilities: create/list/update/delete through
 * the registered abilities, permission boundaries, and the validation
 * FrmAbilitiesFieldsController enforces before writing.
 */
class test_FrmAbilitiesFieldsController extends FrmUnitTest {

	/**
	 * @var stdClass
	 */
	private $form;

	/**
	 * @return void
	 */
	public function setUp(): void {
		parent::setUp();

		if ( ! function_exists( 'wp_get_abilities' ) ) {
			$this->markTestSkipped( 'The Abilities API is not available in this WordPress install.' );
		}

		$this->set_current_user_to_1();
		$this->enable_abilities();
		$this->form = $this->factory->form->create_and_get();
	}

	/**
	 * @return void
	 */
	private function enable_abilities() {
		if ( ! class_exists( 'WP_Abilities_Registry' ) || ! is_callable( 'FrmMcpController::reset' ) ) {
			$this->markTestSkipped( 'This install has no abilities registry to register into.' );
		}

		$frm_settings      = FrmAppHelper::get_settings();
		$frm_settings->mcp = 1;
		$frm_settings->store();
		FrmMcpController::reset();

		WP_Ability_Categories_Registry::get_instance();
		WP_Abilities_Registry::get_instance();

		remove_all_actions( 'wp_abilities_api_categories_init' );
		remove_all_actions( 'wp_abilities_api_init' );

		add_action( 'wp_abilities_api_categories_init', array( 'FrmAbilitiesController', 'register_categories' ) );
		add_action( 'wp_abilities_api_init', array( 'FrmAbilitiesController', 'register_abilities' ) );

		do_action( 'wp_abilities_api_categories_init' );
		do_action( 'wp_abilities_api_init' );
	}

	/**
	 * @param string $slug  Ability slug, without the formidable-forms prefix.
	 * @param array  $input Ability input parameters.
	 *
	 * @return mixed
	 */
	private function execute( $slug, $input = array() ) {
		$ability = wp_get_ability( 'formidable-forms/' . $slug );

		$this->assertInstanceOf( \WP_Ability::class, $ability, 'The ' . $slug . ' ability should be registered.' );

		return $ability->execute( $input );
	}

	/**
	 * @return void
	 */
	public function test_a_field_round_trips_through_create_list_update_delete() {
		$created = $this->execute(
			'create-field',
			array(
				'form_id'  => $this->form->id,
				'type'     => 'text',
				'name'     => 'Full Name',
				'required' => true,
			)
		);

		$this->assertNotWPError( $created, 'create-field should succeed with a form_id and a type.' );
		$this->assertSame( 'Full Name', $created['name'] );
		$this->assertSame( 'text', $created['type'] );
		$this->assertTrue( (bool) $created['required'] );

		$listed = $this->execute( 'list-fields', array( 'form_id' => $this->form->id ) );
		$this->assertNotWPError( $listed );
		$this->assertArrayHasKey( $created['field_key'], $listed, 'The created field should be in the listing, keyed by field_key.' );

		$updated = $this->execute(
			'update-field',
			array(
				'id'   => $created['id'],
				'name' => 'Renamed Field',
			)
		);

		$this->assertNotWPError( $updated );
		$this->assertSame( 'Renamed Field', $updated['name'] );

		$deleted = $this->execute( 'delete-field', array( 'id' => $created['id'] ) );
		$this->assertNotWPError( $deleted );
		$this->assertSame( $created['id'], $deleted['id'] );

		$after = $this->execute( 'list-fields', array( 'form_id' => $this->form->id ) );
		$this->assertNotWPError( $after );
		$this->assertArrayNotHasKey( $created['field_key'], $after, 'A deleted field should no longer be listed.' );
	}

	/**
	 * Choice options keyed by option text, array defaults and a NULL default are what Formidable
	 * can store, so list-fields must not reject them, or one such field fails the whole form.
	 *
	 * @return void
	 */
	public function test_list_fields_accepts_string_keyed_options_and_array_default_values() {
		$select_id  = FrmField::create(
			array(
				'form_id'       => $this->form->id,
				'type'          => 'select',
				'name'          => 'Location',
				'default_value' => '',
				'options'       => array(
					'1'         => array(
						'label' => '',
						'value' => '',
					),
					'Asheville' => array(
						'label' => 'Asheville',
						'value' => 'asheville',
					),
					'other_1'   => 'Other',
				),
			)
		);
		$address_id = FrmField::create(
			array(
				'form_id'       => $this->form->id,
				'type'          => 'address',
				'name'          => 'Address',
				'default_value' => array(
					'line1' => '1 Main St',
					'city'  => 'Asheville',
				),
			)
		);
		$text_id    = FrmField::create(
			array(
				'form_id' => $this->form->id,
				'type'    => 'text',
				'name'    => 'No default',
			)
		);

		$listed = $this->execute( 'list-fields', array( 'form_id' => $this->form->id ) );

		$this->assertNotWPError( $listed, 'list-fields should validate for string-keyed options, array default values and a NULL default.' );
		$this->assertArrayHasKey( FrmField::getOne( $select_id )->field_key, $listed );
		$this->assertArrayHasKey( FrmField::getOne( $address_id )->field_key, $listed );
		$this->assertArrayHasKey( FrmField::getOne( $text_id )->field_key, $listed );
	}

	/**
	 * @return void
	 */
	public function test_list_fields_requires_a_form_id() {
		$ability = wp_get_ability( 'formidable-forms/list-fields' );
		$result  = $ability->execute( array() );

		$this->assertWPError( $result, 'list-fields should refuse a request with no form_id, through the ability schema\'s own required check.' );
	}

	/**
	 * Star rating and scale fields store their choices as numbers, and the
	 * output schema used to reject the whole listing because of them.
	 *
	 * @return void
	 */
	public function test_numeric_options_pass_create_field_and_list_fields() {
		$created = $this->execute(
			'create-field',
			array(
				'form_id' => $this->form->id,
				'type'    => 'radio',
				'name'    => 'Rating',
				'options' => array( 1, 2, 3, 4, 5 ),
			)
		);

		$this->assertNotWPError( $created, 'create-field should accept numeric options.' );

		$listed = $this->execute( 'list-fields', array( 'form_id' => $this->form->id ) );

		$this->assertNotWPError( $listed, 'list-fields should not fail its output validation on numeric options.' );
		$this->assertSame( array( 1, 2, 3, 4, 5 ), $listed[ $created['field_key'] ]['options'] );
	}

	/**
	 * @return void
	 */
	public function test_create_field_goes_above_an_existing_submit_field() {
		$submit_id = $this->create_submit_field( 9999 );

		$created = $this->execute(
			'create-field',
			array(
				'form_id' => $this->form->id,
				'type'    => 'text',
				'name'    => 'Added later',
			)
		);

		$this->assertNotWPError( $created );
		$this->assertSame( 9999, $created['field_order'], 'The new field should take the submit field\'s place.' );
		$this->assertSame( 10000, (int) FrmField::getOne( $submit_id )->field_order, 'The submit field should move below the new field.' );
	}

	/**
	 * @return void
	 */
	public function test_an_explicit_order_past_the_submit_field_still_leaves_submit_last() {
		$submit_id = $this->create_submit_field( 5 );

		$created = $this->execute(
			'create-field',
			array(
				'form_id'     => $this->form->id,
				'type'        => 'text',
				'name'        => 'Placed by order',
				'field_order' => 20,
			)
		);

		$this->assertNotWPError( $created );
		$this->assertSame( 20, $created['field_order'], 'An explicit order should be kept.' );
		$this->assertSame( 21, (int) FrmField::getOne( $submit_id )->field_order );
	}

	/**
	 * @return void
	 */
	public function test_a_field_ordered_above_the_submit_field_leaves_it_alone() {
		$submit_id = $this->create_submit_field( 50 );

		$this->execute(
			'create-field',
			array(
				'form_id'     => $this->form->id,
				'type'        => 'text',
				'name'        => 'Near the top',
				'field_order' => 1,
			)
		);

		$this->assertSame( 50, (int) FrmField::getOne( $submit_id )->field_order );
	}

	/**
	 * Submit is not a create-field type, so the field is created the way the builder stores one.
	 *
	 * @param int $order Field order for the submit field.
	 *
	 * @return int
	 */
	private function create_submit_field( $order ) {
		$values                = FrmFieldsHelper::setup_new_vars( 'submit', $this->form->id );
		$values['name']        = 'Submit';
		$values['field_order'] = $order;

		return (int) FrmField::create( $values );
	}

	/**
	 * @return void
	 */
	public function test_create_field_requires_a_type() {
		$ability = wp_get_ability( 'formidable-forms/create-field' );
		$result  = $ability->execute( array( 'form_id' => $this->form->id ) );

		$this->assertWPError( $result, 'create-field should refuse a request with no type, through the ability schema\'s own required check.' );
	}

	/**
	 * @return void
	 */
	public function test_create_field_reports_not_found_for_a_missing_form() {
		$result = $this->execute(
			'create-field',
			array(
				'form_id' => 99999999,
				'type'    => 'text',
			)
		);

		$this->assertWPError( $result );
		$this->assertSame( 404, $result->get_error_data()['status'] ?? null );
	}

	/**
	 * @return void
	 */
	public function test_update_field_reports_not_found_for_a_missing_id() {
		$result = $this->execute(
			'update-field',
			array(
				'id'   => 99999999,
				'name' => 'X',
			)
		);

		$this->assertWPError( $result );
		$this->assertSame( 404, $result->get_error_data()['status'] ?? null );
	}

	/**
	 * @return void
	 */
	public function test_delete_field_reports_not_found_for_a_missing_id() {
		$result = $this->execute( 'delete-field', array( 'id' => 99999999 ) );

		$this->assertWPError( $result );
		$this->assertSame( 404, $result->get_error_data()['status'] ?? null );
	}

	/**
	 * A delete denied by frm_can_destroy_field is reported as denied, not as a missing field.
	 *
	 * @return void
	 */
	public function test_delete_field_reports_a_denied_delete() {
		$field = $this->factory->field->create_and_get( array( 'form_id' => $this->form->id ) );
		add_filter( 'frm_can_destroy_field', '__return_false' );

		try {
			$result = $this->execute( 'delete-field', array( 'id' => $field->id ) );
		} finally {
			remove_filter( 'frm_can_destroy_field', '__return_false' );
		}

		$this->assertWPError( $result );
		$this->assertSame( 'frm_field_delete_denied', $result->get_error_code() );
		$this->assertNotNull( FrmField::getOne( $field->id ), 'The field should not have been deleted.' );
	}

	/**
	 * A protected child prevents the whole repeater deletion.
	 */
	public function test_delete_repeater_preserves_all_fields_if_a_child_is_protected() {
		$child_form = $this->factory->form->create();
		$repeater   = $this->factory->field->create_and_get(
			array(
				'form_id'       => $this->form->id,
				'type'          => 'divider',
				'field_options' => array(
					'repeat'      => 1,
					'form_select' => $child_form,
				),
			)
		);
		$child_id   = $this->factory->field->create( array( 'form_id' => $child_form ) );
		$sibling_id = $this->factory->field->create( array( 'form_id' => $child_form ) );
		$protect    = static function ( $allowed, $field_id ) use ( $child_id ) {
			return $allowed && (int) $field_id !== (int) $child_id;
		};

		add_filter( 'frm_can_destroy_field', $protect, 10, 2 );
		try {
			$result = $this->execute( 'delete-field', array( 'id' => $repeater->id ) );
		} finally {
			remove_filter( 'frm_can_destroy_field', $protect, 10 );
		}

		$this->assertWPError( $result );
		$this->assertSame( 'frm_field_delete_denied', $result->get_error_code() );
		$this->assertNotEmpty( FrmField::getOne( $repeater->id ) );
		$this->assertNotEmpty( FrmField::getOne( $child_id ) );
		$this->assertNotEmpty( FrmField::getOne( $sibling_id ) );
	}

	/**
	 * Form_id on delete-field is a guard, not a requirement: it only checks
	 * that the field named actually belongs to the form named, so a field
	 * that belongs to a different form should be refused rather than deleted.
	 *
	 * @return void
	 */
	public function test_delete_field_refuses_a_field_that_does_not_belong_to_the_given_form() {
		$field      = $this->factory->field->create_and_get(
			array(
				'form_id' => $this->form->id,
				'type'    => 'text',
			)
		);
		$other_form = $this->factory->form->create_and_get();
		$result     = $this->execute(
			'delete-field',
			array(
				'id'      => $field->id,
				'form_id' => $other_form->id,
			)
		);

		$this->assertWPError( $result, 'A field belonging to a different form than named should be refused.' );
		$this->assertSame( 404, $result->get_error_data()['status'] ?? null );

		$this->assertNotNull( FrmField::getOne( $field->id ), 'The field should not have been deleted.' );
	}

	/**
	 * The placeholder property is not a real column: FrmField::update() only
	 * writes real columns, so update-field has to fold it into field_options
	 * itself or the value is silently dropped.
	 *
	 * @return void
	 */
	public function test_update_field_stores_the_placeholder_inside_field_options() {
		$field   = $this->factory->field->create_and_get(
			array(
				'form_id' => $this->form->id,
				'type'    => 'text',
			)
		);
		$updated = $this->execute(
			'update-field',
			array(
				'id'          => $field->id,
				'placeholder' => 'Type here',
			)
		);

		$this->assertNotWPError( $updated );

		$stored = FrmField::getOne( $field->id );
		$this->assertSame( 'Type here', $stored->field_options['placeholder'] ?? null, 'The placeholder should be stored inside field_options.' );
	}

	/**
	 * The builder cleans a field's options through frm_clean_{type}_field_options_before_update
	 * when it saves, so create-field has to run the same filter.
	 *
	 * @return void
	 */
	public function test_create_field_runs_the_type_clean_filter() {
		add_filter( 'frm_clean_text_field_options_before_update', array( $this, 'clean_test_option' ), 10, 2 );

		$created = $this->execute(
			'create-field',
			array(
				'form_id'       => $this->form->id,
				'type'          => 'text',
				'field_options' => array( 'test_clean_option' => 'abc' ),
			)
		);

		remove_filter( 'frm_clean_text_field_options_before_update', array( $this, 'clean_test_option' ), 10 );

		$this->assertNotWPError( $created );

		$stored = FrmField::getOne( $created['id'] );
		$this->assertSame( 0, $stored->field_options['test_clean_option'] ?? null, 'The clean filter should run on a field created through MCP.' );
	}

	/**
	 * The create-form ability builds inline fields through the same pipeline as create-field.
	 *
	 * @return void
	 */
	public function test_create_form_runs_the_type_clean_filter_on_inline_fields() {
		add_filter( 'frm_clean_text_field_options_before_update', array( $this, 'clean_test_option' ), 10, 2 );

		$created = $this->execute(
			'create-form',
			array(
				'name'   => 'Inline Clean Form',
				'fields' => array(
					array(
						'type'          => 'text',
						'name'          => 'Inline',
						'field_options' => array( 'test_clean_option' => 'abc' ),
					),
				),
			)
		);

		remove_filter( 'frm_clean_text_field_options_before_update', array( $this, 'clean_test_option' ), 10 );

		$this->assertNotWPError( $created );

		$fields = FrmField::get_all_for_form( $created['id'] );
		$this->assertCount( 1, $fields, 'The inline field should be created.' );

		$stored = reset( $fields );
		$this->assertSame( 0, $stored->field_options['test_clean_option'] ?? null, 'The clean filter should run on inline fields.' );
	}

	/**
	 * The update-field ability sends no type unless the caller changes it, and
	 * FrmField::update() only cleans when it has one.
	 *
	 * @return void
	 */
	public function test_update_field_runs_the_type_clean_filter_without_a_type_in_the_input() {
		$field = $this->factory->field->create_and_get(
			array(
				'form_id' => $this->form->id,
				'type'    => 'text',
			)
		);

		add_filter( 'frm_clean_text_field_options_before_update', array( $this, 'clean_test_option' ), 10, 2 );

		$updated = $this->execute(
			'update-field',
			array(
				'id'            => $field->id,
				'field_options' => array( 'test_clean_option' => 'abc' ),
			)
		);

		remove_filter( 'frm_clean_text_field_options_before_update', array( $this, 'clean_test_option' ), 10 );

		$this->assertNotWPError( $updated );

		$stored = FrmField::getOne( $field->id );
		$this->assertSame( 0, $stored->field_options['test_clean_option'] ?? null, 'The clean filter should run on a field updated through MCP.' );
		$this->assertSame( $field->name, $stored->name, 'The stored name should be unchanged.' );
	}

	/**
	 * A default_value-only or name-only update still reaches the cleaners, with
	 * the stored type and options they expect.
	 *
	 * @return void
	 */
	public function test_update_field_runs_the_type_clean_filter_for_a_top_level_only_update() {
		$field = $this->factory->field->create_and_get(
			array(
				'form_id' => $this->form->id,
				'type'    => 'text',
				'name'    => 'Stored Name',
			)
		);

		$seen = array();
		$spy  = function ( $values ) use ( &$seen ) {
			$seen[] = $values;
			return $values;
		};

		add_filter( 'frm_clean_text_field_options_before_update', $spy );

		$this->execute(
			'update-field',
			array(
				'id'            => $field->id,
				'default_value' => 'abc',
			)
		);
		$this->execute(
			'update-field',
			array(
				'id'   => $field->id,
				'name' => 'New Name',
			)
		);

		remove_filter( 'frm_clean_text_field_options_before_update', $spy );

		$this->assertCount( 2, $seen, 'The clean filter should run for each top level update.' );
		$this->assertArrayNotHasKey( 'name', $seen[0], 'A default_value update should not save the stored name again.' );
		$this->assertSame( 'New Name', $seen[1]['name'], 'A name update should keep the new name.' );
		$this->assertIsArray( $seen[0]['field_options'], 'The cleaners expect field_options.' );

		$stored = FrmField::getOne( $field->id );
		$this->assertSame( 'New Name', $stored->name );
		$this->assertSame( 'abc', $stored->default_value );
	}

	/**
	 * A user without unfiltered_html can change a setting without stripping the markup an admin put in the label.
	 *
	 * @covers FrmAbilitiesFieldsController::execute_update_field
	 *
	 * @return void
	 */
	public function test_update_field_keeps_stored_label_markup_for_users_without_unfiltered_html() {
		global $wpdb;

		$label     = '<script>alert(1)</script>Label';
		$text      = $this->factory->field->create_and_get(
			array(
				'form_id' => $this->form->id,
				'type'    => 'text',
			)
		);
		$section   = $this->factory->field->create_and_get(
			array(
				'form_id' => $this->form->id,
				'type'    => 'divider',
			)
		);
		$field_ids = array( $text->id, $section->id );

		foreach ( $field_ids as $field_id ) {
			$wpdb->update( $wpdb->prefix . 'frm_fields', array( 'name' => $label ), array( 'id' => $field_id ) );
		}

		FrmField::delete_form_transient( $this->form->id );

		$seen = array();
		$spy  = function ( $values ) use ( &$seen ) {
			$seen[] = $values;
			return $values;
		};
		$deny = function ( $caps, $cap ) {
			return 'unfiltered_html' === $cap ? array( 'do_not_allow' ) : $caps;
		};
		add_filter( 'frm_clean_divider_field_options_before_update', $spy );
		add_filter( 'map_meta_cap', $deny, 10, 2 );

		try {
			foreach ( $field_ids as $field_id ) {
				$this->assertNotWPError(
					$this->execute(
						'update-field',
						array(
							'id'       => $field_id,
							'required' => true,
						)
					)
				);
			}
		} finally {
			remove_filter( 'map_meta_cap', $deny, 10 );
			remove_filter( 'frm_clean_divider_field_options_before_update', $spy );
		}

		foreach ( $field_ids as $field_id ) {
			$stored = FrmField::getOne( $field_id );
			$this->assertSame( $label, $stored->name, 'The label markup should be kept.' );
			$this->assertSame( '1', (string) $stored->required );
		}
		$this->assertCount( 0, $seen, 'The section cleaner should be skipped instead of saving a filtered name.' );
	}

	/**
	 * The section and repeater cleaner renames the repeater's child form, so it gets the stored name.
	 *
	 * @covers FrmAbilitiesFieldsController::execute_update_field
	 *
	 * @return void
	 */
	public function test_update_field_gives_the_section_cleaner_the_stored_name() {
		$section = $this->factory->field->create_and_get(
			array(
				'form_id' => $this->form->id,
				'type'    => 'divider',
				'name'    => 'Section Name',
			)
		);

		$seen = array();
		$spy  = function ( $values ) use ( &$seen ) {
			$seen[] = $values;
			return $values;
		};
		add_filter( 'frm_clean_divider_field_options_before_update', $spy );

		$this->execute(
			'update-field',
			array(
				'id'          => $section->id,
				'description' => 'New description',
			)
		);

		remove_filter( 'frm_clean_divider_field_options_before_update', $spy );

		$this->assertCount( 1, $seen );
		$this->assertSame( 'Section Name', $seen[0]['name'] );
		$this->assertSame( 'Section Name', FrmField::getOne( $section->id )->name );
	}

	/**
	 * @param array $values Field values.
	 *
	 * @return array
	 */
	public function clean_test_option( $values ) {
		if ( isset( $values['field_options']['test_clean_option'] ) ) {
			$values['field_options']['test_clean_option'] = absint( $values['field_options']['test_clean_option'] );
		}

		return $values;
	}

	/**
	 * @return void
	 */
	public function test_permission_follows_the_frm_view_and_edit_and_delete_forms_capabilities() {
		$cases = array(
			'list-fields'  => array( 'frm_view_forms', array( 'form_id' => $this->form->id ) ),
			'create-field' => array(
				'frm_edit_forms',
				array(
					'form_id' => $this->form->id,
					'type'    => 'text',
				),
			),
			'update-field' => array(
				'frm_edit_forms',
				array(
					'id'   => $this->factory->field->create(
						array(
							'form_id' => $this->form->id,
							'type'    => 'text',
						)
					),
					'name' => 'X',
				),
			),
			'delete-field' => array(
				'frm_delete_forms',
				array(
					'id' => $this->factory->field->create(
						array(
							'form_id' => $this->form->id,
							'type'    => 'text',
						)
					),
				),
			),
		);

		foreach ( $cases as $slug => list( $capability, $input ) ) {
			$subscriber_id = $this->factory->user->create( array( 'role' => 'subscriber' ) );
			wp_set_current_user( $subscriber_id );

			$ability = wp_get_ability( 'formidable-forms/' . $slug );
			$denied  = $ability->check_permissions( $input );
			$denied  = is_wp_error( $denied ) ? false : $denied;
			$this->assertFalse( $denied, $slug . ' should refuse a subscriber with no ' . $capability . ' capability.' );

			$subscriber = get_user_by( 'id', $subscriber_id );
			$subscriber->add_cap( $capability );
			wp_set_current_user( 0 );
			wp_set_current_user( $subscriber_id );

			$allowed = $ability->check_permissions( $input );
			$this->assertNotWPError( $allowed, $slug . ' should not error once ' . $capability . ' is granted.' );
			$this->assertTrue( $allowed, $slug . ' should allow a non-admin who holds ' . $capability . '.' );
		}

		$this->set_current_user_to_1();
	}
}
