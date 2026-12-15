<?php

/**
 * @group forms
 * @group forms-controller
 *
 * @covers FrmFormsController
 */
#[\PHPUnit\Framework\Attributes\Group( 'forms' )]
#[\PHPUnit\Framework\Attributes\Group( 'forms-controller' )]
#[\PHPUnit\Framework\Attributes\CoversClass( FrmFormsController::class )]
class test_FrmFormsController extends FrmUnitTest {

	public function test_register_widgets() {
		global $wp_widget_factory;
		$this->assertArrayHasKey( 'FrmShowForm', $wp_widget_factory->widgets );
	}

	public function test_head() {
		$this->set_front_end();
		$edit_in_place = wp_script_is( 'formidable-editinplace', 'enqueued' );
		$this->assertFalse( $edit_in_place, 'The edit-in-place script should not be enqueued' );

		/*
		$this->set_admin_screen( 'formidable-edit' );

		$edit_in_place = wp_script_is( 'formidable-editinplace', 'enqueued' );
		$this->assertTrue( $edit_in_place, 'The edit-in-place script was not enqueued' );

		if ( wp_is_mobile() ) {
			$touchpunch = wp_script_is( 'jquery-touch-punch', 'enqueued' );
			$this->assertTrue( $touchpunch, 'The touch punch script was not enqueued' );
		}
		*/
	}

	public function test_get_form_shortcode() {
		$form = FrmFormsController::get_form_shortcode( array( 'id' => $this->contact_form_key ) );
		$this->assertNotEmpty( strpos( $form, '<form ' ), 'The form is missing' );
	}

	public function test_post_exceeds_max_size() {
		$limit = wp_convert_hr_to_bytes( (string) ini_get( 'post_max_size' ) );

		if ( $limit <= 0 ) {
			$this->markTestSkipped( 'post_max_size is unlimited' );
		}

		$server = $_SERVER;
		$post   = $_POST;

		$_SERVER['REQUEST_METHOD'] = 'POST';
		$_POST                     = array();

		$_SERVER['CONTENT_LENGTH'] = $limit + 1;
		$this->assertTrue( FrmFormsController::post_exceeds_max_size(), 'An empty POST larger than the limit should be flagged' );

		$_SERVER['CONTENT_LENGTH'] = $limit;
		$this->assertFalse( FrmFormsController::post_exceeds_max_size(), 'A POST within the limit should not be flagged' );

		$_SERVER['CONTENT_LENGTH'] = $limit + 1;
		$_POST                     = array( 'id' => 1 );
		$this->assertFalse( FrmFormsController::post_exceeds_max_size(), 'A POST that PHP parsed should not be flagged' );

		$_POST                     = array();
		$_SERVER['REQUEST_METHOD'] = 'GET';
		$this->assertFalse( FrmFormsController::post_exceeds_max_size(), 'A GET request should not be flagged' );

		$_SERVER = $server;
		$_POST   = $post;
	}

	/**
	 * A builder save larger than post_max_size redraws the builder with a message instead of silently dropping the changes.
	 *
	 * @see https://github.com/Strategy11/formidable-pro/issues/6921
	 *
	 * @covers FrmFormsController::route
	 *
	 * @return void
	 */
	public function test_route_shows_post_max_size_error() {
		$html = $this->route_oversized_post( 'edit' );

		$this->assertStringContainsString( 'Your changes were not saved', $html );
		$this->assertStringContainsString( 'post_max_size', $html );
	}

	/**
	 * The form Settings tab posts frm_action=settings in the URL and update_settings in the body, so it needs the same message.
	 *
	 * @see https://github.com/Strategy11/formidable-pro/issues/6921
	 *
	 * @covers FrmFormsController::route
	 *
	 * @return void
	 */
	public function test_route_shows_post_max_size_error_on_settings() {
		$html = $this->route_oversized_post( 'settings' );

		$this->assertStringContainsString( 'Your changes were not saved', $html );
		$this->assertStringContainsString( 'post_max_size', $html );
		$this->assertStringContainsString( 'frm_form_settings', $html, 'The settings page should be redrawn' );
	}

	/**
	 * Runs route() for an empty POST that is larger than post_max_size.
	 *
	 * @param string $action The frm_action in the URL.
	 *
	 * @return string The page output.
	 */
	private function route_oversized_post( $action ) {
		$limit = wp_convert_hr_to_bytes( (string) ini_get( 'post_max_size' ) );

		if ( $limit <= 0 ) {
			$this->markTestSkipped( 'post_max_size is unlimited' );
		}

		$this->set_current_user_to_1();
		$form_id = $this->factory->form->create();
		$server  = $_SERVER;
		$get     = $_GET;
		$post    = $_POST;
		$request = $_REQUEST;

		$_SERVER['REQUEST_METHOD'] = 'POST';
		$_SERVER['CONTENT_LENGTH'] = $limit + 1;
		$_POST                     = array();
		$_GET                      = array(
			'page'       => 'formidable',
			'frm_action' => $action,
			'id'         => $form_id,
		);
		$_REQUEST                  = $_GET;

		ob_start();
		FrmFormsController::route();
		$html     = ob_get_clean();
		$_SERVER  = $server;
		$_GET     = $get;
		$_POST    = $post;
		$_REQUEST = $request;

		return $html;
	}

	/**
	 * @see FrmFormsController::update
	 * without ajax
	 */
	public function test_form_update_no_ajax() {
		if ( FrmAppHelper::doing_ajax() ) {
			$this->markTestSkipped( 'Run with --filter test_form_update_no_ajax' );
		}

		// Allow for Pro hooks to load.
		FrmHooksController::trigger_load_form_hooks();

		$form_id = $this->factory->form->get_id_by_key( $this->contact_form_key );
		$this->set_current_user_to_1();
		self::_setup_post_values( $form_id );
		self::_check_doing_ajax();

		ob_start();
		FrmFormsController::update();
		ob_end_clean();

		self::_check_updated_values( $form_id );
	}

	private function _setup_post_values( $form_id ) {
		$fields = FrmField::get_all_for_form( $form_id );
		$form   = FrmForm::getOne( $form_id );

		$_POST = array(
			'page'                 => 'formidable',
			'frm_action'           => 'update',
			'id'                   => $form_id,
			'action'               => 'update',
			'frm_save_form'        => wp_create_nonce( 'frm_save_form_nonce' ),
			'status'               => 'published',
			'new_status'           => '',
			'name'                 => $form->name,
			'frm_fields_submitted' => array(),
			'item_meta'            => array(),
			'field_options'        => array(),
		);

		foreach ( $fields as $field ) {
			$_POST['frm_fields_submitted'][]        = $field->id;
			$_POST[ 'default_value_' . $field->id ] = 'default';

			$field_options = array(
				'description_' . $field->id        => '',
				'type_' . $field->id               => '',
				'required_indicator_' . $field->id => '*',
				'field_key_' . $field->id          => $field->field_key,
				'classes_' . $field->id            => '',
				'label_' . $field->id              => '',
				'size_' . $field->id               => '',
				'max_' . $field->id                => '',
				'admin_only_' . $field->id         => '',
				'use_calc_' . $field->id           => 1,
				'calc_' . $field->id               => '',
				'calc_dec_' . $field->id           => '',
				'show_hide_' . $field->id          => 'show',
				'any_all_' . $field->id            => 'any',
				'blank_' . $field->id              => 'This field cannot be blank.',
				'unique_msg_' . $field->id         => '',
			);

			$_POST['field_options'] = array_merge( $_POST['field_options'], $field_options );
			$_REQUEST               = $_POST;
		}
	}

	/**
	 * Make sure DOING_AJAX is false.
	 */
	private function _check_doing_ajax() {
		$doing_ajax = defined( 'DOING_AJAX' );
		$this->assertFalse( $doing_ajax, 'DOING_AJAX must be false for this test to work. Maybe run this test individually to make sure DOING_AJAX is false.' );
	}

	private function _check_updated_values( $form_id ) {
		$fields = FrmField::get_all_for_form( $form_id );

		// Compare to posted values
		foreach ( $fields as $field ) {
			if ( FrmField::is_no_save_field( $field->type ) ) {
				continue;
			}

			// Check default value
			$posted_val = $_POST[ 'default_value_' . $field->id ];
			$actual_val = $field->default_value;
			$this->assertSame( $posted_val, $actual_val, 'The default value was not updated correctly for field ' . $field->field_key . '.' );
		}
	}

	public function test_front_head() {
		$this->assertTrue( FrmFormsController::has_combo_js_file(), 'The combo file was not created' );

		FrmFormsController::front_head();
		$this->assertTrue( wp_script_is( 'formidable', 'registered' ), 'The formidable js was not registered' );

		global $wp_scripts;
		$formidable_js = $wp_scripts->registered['formidable'];

		if ( FrmAppHelper::js_suffix() === '.min' ) {
			$file = 'frm.min.js';

			if ( ! str_contains( $formidable_js->src, $file ) ) {
				$file = 'formidable.min.js';
			}
		} else {
			$file = 'formidable.js';
		}
		$this->assertSame( FrmAppHelper::plugin_url() . '/js/' . $file, $formidable_js->src, $file . ' was not loaded' );
	}

	/**
	 * @param array $post_content
	 */
	private function create_on_submit_action( $form_id, $post_content ) {
		$post_data = array(
			'post_type'    => FrmFormActionsController::$action_post_type,
			'menu_order'   => $form_id,
			'post_excerpt' => FrmOnSubmitAction::$slug,
			'post_status'  => 'publish',
			'post_content' => FrmAppHelper::prepare_and_encode( $post_content ),
		);

		return $this->factory->post->create_and_get( $post_data );
	}

	public function test_multiple_on_submit_actions() {
		$test_page_id = $this->factory->post->create(
			array(
				'post_type'    => 'page',
				'post_content' => 'Test page content',
			)
		);

		$form_id = $this->factory->form->create();

		$message_action = $this->create_on_submit_action(
			$form_id,
			array(
				'event'          => array( 'create' ),
				'success_action' => 'message',
				'success_msg'    => 'Done!',
			)
		);

		$page_action = $this->create_on_submit_action(
			$form_id,
			array(
				'event'           => array( 'create', 'update' ),
				'success_action'  => 'page',
				'success_page_id' => $test_page_id,
			)
		);

		$redirect_action_1 = $this->create_on_submit_action(
			$form_id,
			array(
				'event'          => array( 'create' ),
				'success_action' => 'redirect',
				'success_url'    => 'http://example.com',
			)
		);

		$redirect_action_2 = $this->create_on_submit_action(
			$form_id,
			array(
				'event'          => array( 'create', 'update' ),
				'success_action' => 'redirect',
				'success_url'    => 'https://abc2.test',
			)
		);

		// Update form object from cache.
		wp_cache_delete( $form_id, 'frm_form' );
		$this->trigger_migrate_actions( $form_id );
		$form = FrmForm::getOne( $form_id );

		// Create entry.
		$entry_key = 'submit-actions';
		$response  = $this->post_new_entry( $form, $entry_key );

		$this->assertEmpty( $response );

		$entry_id = FrmEntry::get_id_by_key( $entry_key );
		$this->assertNotEmpty( $entry_id, 'No entry found with key ' . $entry_key );

		// Test get_met_on_submit_actions.
		$actions = FrmFormsController::get_met_on_submit_actions( compact( 'form', 'entry_id' ) );
		$this->assertSame( wp_list_pluck( $actions, 'ID' ), array( $message_action->ID, $page_action->ID, $redirect_action_1->ID ) );

		$actions = FrmFormsController::get_met_on_submit_actions( compact( 'form', 'entry_id' ), 'update' );
		$this->assertSame( wp_list_pluck( $actions, 'ID' ), array( $page_action->ID, $redirect_action_2->ID ) );

		// Test the output.
		$response = FrmFormsController::show_form( $form->id ); // This is where the message is returned
		$contains = array(
			'frmFrontForm.scrollMsg(' . $form->id . ')',
			'Done!',
			'window.location="http://example.com"',
			'Test page content',
		);

		foreach ( $contains as $c ) {
			$this->assertStringContainsString( $c, $response );
		}
	}

	/**
	 * Test redirect after create
	 *
	 * @see FrmFormsController::redirect_after_submit
	 */
	public function test_redirect_after_create() {
		$form_id  = $this->factory->form->create();
		$field_id = FrmDb::get_var( 'frm_fields', array( 'form_id' => $form_id ) );

		$this->create_on_submit_action(
			$form_id,
			array(
				'event'          => array( 'create' ),
				'success_action' => 'redirect',
				'success_url'    => 'http://example.com?param=[' . $field_id . ']',
			)
		);

		wp_cache_delete( $form_id, 'frm_form' );
		$this->trigger_migrate_actions( $form_id );

		$form             = $this->factory->form->get_object_by_id( $form_id );
		$entry_key        = 'submit-redirect';
		$response         = $this->post_new_entry( $form, $entry_key );
		$created_entry_id = FrmEntry::get_id_by_key( $entry_key );
		$this->assertNotEmpty( $created_entry_id, 'No entry found with key ' . $entry_key );

		$entry        = FrmEntry::getOne( $created_entry_id, true );
		$expected_url = 'http://example.com?param=' . $entry->metas[ $field_id ];

		$this->assertTrue( headers_sent() );

		// Since headers are sent by phpunit, we will get the js redirect.
		$this->assertStringContainsString( 'window.location="' . $expected_url . '"', $response );
	}

	/**
	 * Trigger migration check and the flag.
	 *
	 * @param int|string $form_id
	 *
	 * @return void
	 */
	private function trigger_migrate_actions( $form_id ) {
		FrmOnSubmitHelper::maybe_migrate_submit_settings_to_action( $form_id );
	}

	public function test_message_after_create() {
		$this->run_message_after_create( 0 );
	}

	public function test_message_with_form_after_create() {
		$this->run_message_after_create( 1 );
	}

	/**
	 * @param int $show_form
	 */
	public function run_message_after_create( $show_form = 0 ) {
		$form = $this->factory->form->create_and_get(
			array(
				'options' => array(
					'success_action' => 'message',
					'success_msg'    => 'Done!',
					'show_form'      => $show_form,
				),
			)
		);

		// Test default action.
		$this->assertSame( 'message', $form->options['success_action'] );

		$this->create_on_submit_action(
			$form->id,
			array(
				'event'          => array( 'create' ),
				'success_action' => 'message',
				'success_msg'    => 'Done!',
				'show_form'      => $show_form,
			)
		);

		// Update $form object after action is created.
		wp_cache_delete( $form->id, 'frm_form' );

		$entry_key = 'submit-message';
		$response  = $this->post_new_entry( $form, $entry_key );

		$this->assertEmpty( $response );

		$created_entry = FrmEntry::get_id_by_key( $entry_key );
		$this->assertNotEmpty( $created_entry, 'No entry found with key ' . $entry_key );

		$response = FrmFormsController::show_form( $form->id ); // This is where the message is returned
		$this->assertStringContainsString( '<div class="frm_message" role="status">Done!</div>', $response );
		$this->assertStringContainsString( 'frmFrontForm.scrollMsg(' . $form->id . ')', $response );

		if ( $show_form ) {
			$this->assertStringContainsString( '<input type="hidden" name="form_id" value="' . $form->id . '" />', $response );
		} else {
			$this->assertStringNotContainsString( '<input type="hidden" name="form_id" value="' . $form->id . '" />', $response );
		}
	}

	private function post_new_entry( $form, $entry_key ) {
		$fields       = FrmField::get_all_for_form( $form->id, '', 'include' );
		$class        = class_exists( 'FrmProFormState' ) ? 'FrmProFormState' : 'FrmFormState';
		$max_field_id = 0;

		foreach ( $fields as $field ) {
			$max_field_id = max( (int) $field->id, $max_field_id );
		}
		$class::set_initial_value( 'honeypot_field_id', $max_field_id + 1 );

		$_POST               = $this->factory->field->generate_entry_array( $form );
		$_POST['item_key']   = $entry_key;
		$_POST['frm_action'] = 'create';
		$_POST['action']     = 'create';

		ob_start();
		FrmEntriesController::process_entry();
		return ob_get_clean();
	}

	public function test_redirect_in_new_tab() {
		$form_id = $this->factory->form->create();

		$this->create_on_submit_action(
			$form_id,
			array(
				'event'           => array( 'create' ),
				'success_action'  => 'redirect',
				'success_url'     => 'http://example.com',
				'open_in_new_tab' => 1,
			)
		);

		wp_cache_delete( $form_id, 'frm_form' );
		$this->trigger_migrate_actions( $form_id );
		$form      = $this->factory->form->get_object_by_id( $form_id );
		$entry_key = 'submit-redirect';
		$response  = $this->post_new_entry( $form, $entry_key );

		$this->assertTrue( headers_sent() );

		// Since headers are sent by phpunit, we will get the js redirect.
		$this->assertStringContainsString( 'window.open("http://example.com"', $response );
		$this->assertStringContainsString( 'target="_blank">Click here</a>', $response );
	}

	/**
	 * A draft form placed on a page is hidden from visitors without form editing access. Editors and shared previews can still render it.
	 *
	 * @see https://github.com/Strategy11/formidable-pro/issues/6861
	 *
	 * @covers FrmFormsController::show_form
	 *
	 * @return void
	 */
	public function test_show_form_hides_a_draft_form_outside_the_preview_page() {
		global $pagenow;

		$invalid   = __( 'Please select a valid form', 'formidable' );
		$draft_id  = $this->factory->form->create( array( 'status' => 'draft' ) );
		$published = $this->factory->form->create( array( 'status' => 'published' ) );
		$draft_key = FrmForm::get_key_by_id( $draft_id );

		foreach ( array( $draft_id, $published ) as $form_id ) {
			$this->factory->field->create(
				array(
					'form_id' => $form_id,
					'type'    => 'text',
					'name'    => 'Draft check ' . $form_id,
				)
			);
		}

		wp_set_current_user( 0 );
		$this->assertSame( $invalid, FrmFormsController::show_form( $draft_id ), 'A logged out visitor should not see a draft form.' );
		$this->assertSame( $invalid, FrmFormsController::show_form( '', $draft_key ), 'A logged out visitor should not see a draft form loaded by key.' );
		$this->assertStringContainsString( 'Draft check ' . $published, FrmFormsController::show_form( $published ), 'A published form should still render.' );

		$this->set_current_user_to_1();
		$this->assertStringContainsString( 'Draft check ' . $draft_id, FrmFormsController::show_form( $draft_id ), 'Form editors should see drafts on ordinary pages.' );

		$previous_pagenow = $pagenow;
		$pagenow          = 'admin-ajax.php'; // phpcs:ignore WordPress.WP.GlobalVariablesOverride.Prohibited
		$_GET['action']   = 'frm_forms_preview';
		wp_set_current_user( 0 );
		$preview = FrmFormsController::show_form( $draft_id );
		$this->assertStringContainsString(
			'name="frm_preview_draft_' . $published . '"',
			FrmFormsController::show_form( $published ),
			'Published previews need a nonce for embedded drafts.'
		);
		$pagenow = $previous_pagenow; // phpcs:ignore WordPress.WP.GlobalVariablesOverride.Prohibited
		unset( $_GET['action'] );

		$this->assertStringContainsString( 'Draft check ' . $draft_id, $preview, 'The preview page should still render a draft form.' );
		$this->assertStringContainsString( 'name="frm_preview_draft_' . $draft_id . '"', $preview, 'The preview page should add the draft preview nonce to the form.' );
		$this->assertStringNotContainsString( 'frm_preview_draft_', FrmFormsController::show_form( $published ), 'A published form should not get the draft preview nonce.' );
	}

	/**
	 * An AJAX submit from the preview page renders the draft form again, using the nonce
	 * the preview page added to the form. It must not depend on the Referer, which a
	 * Referrer-Policy of no-referrer or origin strips.
	 *
	 * @see https://github.com/Strategy11/formidable-pro/issues/6861
	 *
	 * @covers FrmFormsController::show_form
	 *
	 * @return void
	 */
	public function test_show_form_renders_a_draft_form_after_an_ajax_submit_from_the_preview_page() {
		$invalid   = __( 'Please select a valid form', 'formidable' );
		$draft_id  = $this->factory->form->create( array( 'status' => 'draft' ) );
		$draft_key = FrmForm::get_key_by_id( $draft_id );
		$field     = 'frm_preview_draft_' . $draft_id;

		$this->factory->field->create(
			array(
				'form_id' => $draft_id,
				'type'    => 'text',
				'name'    => 'Draft check ' . $draft_id,
			)
		);

		wp_set_current_user( 0 );
		add_filter( 'wp_doing_ajax', '__return_true' );
		$_POST['action'] = 'frm_entries_create';
		unset( $_SERVER['HTTP_REFERER'] );

		$without_nonce = FrmFormsController::show_form( $draft_id );

		$_POST[ $field ] = 'not-a-nonce';
		$spoofed_nonce   = FrmFormsController::show_form( $draft_id );

		$_POST[ $field ] = wp_create_nonce( $field );
		$no_referer      = FrmFormsController::show_form( $draft_id );

		$_SERVER['HTTP_REFERER'] = admin_url( 'admin-ajax.php?action=frm_forms_preview&form=' . $draft_key );
		unset( $_POST[ $field ] );
		$referer_only = FrmFormsController::show_form( $draft_id );

		remove_filter( 'wp_doing_ajax', '__return_true' );
		unset( $_POST['action'], $_SERVER['HTTP_REFERER'] );

		$this->assertSame( $invalid, $without_nonce, 'An AJAX submit without the preview nonce should not render a draft form.' );
		$this->assertSame( $invalid, $spoofed_nonce, 'An AJAX submit with an invalid preview nonce should not render a draft form.' );
		$this->assertStringContainsString( 'Draft check ' . $draft_id, $no_referer, 'An AJAX submit from the preview page should render the draft form again without a Referer.' );
		$this->assertSame( $invalid, $referer_only, 'A preview page Referer alone should not render a draft form.' );
	}
	/**
	 * Draft restrictions apply equally to shortcodes and blocks without hiding forms from editors.
	 */
	public function test_draft_shortcode_and_block_visibility() {
		$form_id = $this->factory->form->create( array( 'status' => 'draft' ) );
		$this->factory->field->create(
			array(
				'form_id' => $form_id,
				'type'    => 'text',
				'name'    => 'Editor draft field',
			)
		);
		$shortcode = '[formidable id="' . $form_id . '"]';

		wp_set_current_user( 0 );
		$this->assertStringNotContainsString( 'Editor draft field', do_shortcode( $shortcode ) );
		$this->assertStringNotContainsString( 'Editor draft field', FrmSimpleBlocksController::simple_form_render( array( 'formId' => $form_id ) ) );

		$this->set_current_user_to_1();
		$this->assertStringContainsString( 'Editor draft field', do_shortcode( $shortcode ) );
		$this->assertStringContainsString( 'Editor draft field', FrmSimpleBlocksController::simple_form_render( array( 'formId' => $form_id ) ) );
	}

	/**
	 * The forms list settings dropdown replaces the Screen Options tab on the forms list page only.
	 *
	 * @covers FrmFormsController::maybe_load_listing_hooks
	 */
	public function test_maybe_load_listing_hooks_hides_screen_options() {
		remove_filter( 'screen_options_show_screen', '__return_false' );

		$this->set_admin_screen( 'admin.php?page=formidable&frm_action=edit&id=1' );
		FrmFormsController::maybe_load_listing_hooks();
		$this->assertFalse( has_filter( 'screen_options_show_screen', '__return_false' ), 'Screen Options should stay on pages other than the forms list.' );

		$this->set_admin_screen( 'admin.php?page=formidable' );
		FrmFormsController::maybe_load_listing_hooks();
		$screen_options_filter = has_filter( 'screen_options_show_screen', '__return_false' );
		$settings_last_filter  = has_filter( 'manage_toplevel_page_formidable_columns', 'FrmFormsController::move_settings_column_last' );

		remove_filter( 'screen_options_show_screen', '__return_false' );
		remove_filter( 'get_user_option_managetoplevel_page_formidablecolumnshidden', 'FrmFormsController::hidden_columns' );
		remove_filter( 'manage_toplevel_page_formidable_columns', 'FrmFormsController::get_columns', 0 );
		remove_filter( 'manage_toplevel_page_formidable_columns', 'FrmFormsController::move_settings_column_last', PHP_INT_MAX );
		remove_filter( 'manage_toplevel_page_formidable_sortable_columns', 'FrmFormsController::get_sortable_columns' );

		$this->assertSame( 10, $screen_options_filter, 'Screen Options should be hidden on the forms list page.' );
		$this->assertSame( PHP_INT_MAX, $settings_last_filter, 'The settings column should be moved last after every other column filter.' );
	}

	/**
	 * @covers FrmFormsController::move_settings_column_last
	 */
	public function test_move_settings_column_last() {
		$columns = array(
			'cb'       => '',
			'name'     => 'Form Title',
			'settings' => 'List settings',
			'embeds'   => 'Embeds',
			'custom'   => 'Added by another plugin',
		);

		$this->assertSame(
			array( 'cb', 'name', 'embeds', 'custom', 'settings' ),
			array_keys( FrmFormsController::move_settings_column_last( $columns ) ),
			'The settings column should be last, and the other columns should keep their order.'
		);
		$this->assertSame( 'List settings', FrmFormsController::move_settings_column_last( $columns )['settings'] );

		unset( $columns['settings'] );
		$this->assertSame( $columns, FrmFormsController::move_settings_column_last( $columns ), 'Columns without settings, as in the trash view, should be unchanged.' );
	}

	/**
	 * @covers FrmFormsController::hidden_columns
	 */
	public function test_hidden_columns_never_hides_settings() {
		$this->assertSame( array( 'created_at', 'id' ), FrmFormsController::hidden_columns( array( 'created_at', 'settings', 'id' ) ) );
		$this->assertSame( array(), FrmFormsController::hidden_columns( array( 'settings' ) ) );
		$this->assertSame( array(), FrmFormsController::hidden_columns( false ) );
	}

	/**
	 * Pro's classes exist when Pro is installed but not licensed, yet it prints no currency script.
	 *
	 * @covers FrmFormsController::footer_js
	 */
	public function test_footer_js_prints_currency_js_when_pro_classes_exist_but_pro_is_not_loaded() {
		if ( ! method_exists( 'FrmProFormsHelper', 'load_currency_js' ) ) {
			$this->markTestSkipped( 'Pro classes are not available.' );
		}

		add_filter( 'frm_pro_installed', '__return_false' );

		$this->assertStringContainsString( 'var frmcurrency=', $this->get_footer_js_output() );

		remove_filter( 'frm_pro_installed', '__return_false' );
	}

	/**
	 * @covers FrmFormsController::footer_js
	 */
	public function test_footer_js_leaves_currency_js_to_pro_when_pro_is_loaded() {
		if ( ! method_exists( 'FrmProFormsHelper', 'load_currency_js' ) ) {
			$this->markTestSkipped( 'Pro classes are not available.' );
		}

		add_filter( 'frm_pro_installed', '__return_true' );

		$this->assertStringNotContainsString( 'var frmcurrency=', $this->get_footer_js_output() );

		remove_filter( 'frm_pro_installed', '__return_true' );
	}

	private function get_footer_js_output() {
		global $frm_vars;

		$original_vars = $frm_vars;

		$frm_vars['forms_loaded'] = array( 'form' );
		$frm_vars['currency']     = array( 'thousand_separator' => ',' );

		ob_start();
		FrmFormsController::footer_js();
		$output   = ob_get_clean();
		$frm_vars = $original_vars;

		return $output;
	}
}
