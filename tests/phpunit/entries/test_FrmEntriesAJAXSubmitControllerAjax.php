<?php

/**
 * The front-end AJAX submit response must keep the text/html Content-Type it had before
 * wp_send_json() was preferred elsewhere. An old cached formidable.js reads it as text and
 * calls response.replace(), which throws once jQuery parses a JSON Content-Type into an object.
 *
 * The CLI SAPI records no headers, so headers_list() cannot show the Content-Type here.
 * wp_send_json() is detected by the wp_die( '', '', array( 'response' => null ) ) call it
 * always makes after it sends the application/json header during AJAX. The kept
 * echo json_encode(); wp_die(); sites call wp_die() with no arguments.
 *
 * @group entries
 *
 * @covers FrmEntriesAJAXSubmitController
 */
#[\PHPUnit\Framework\Attributes\Group( 'entries' )]
#[\PHPUnit\Framework\Attributes\CoversClass( FrmEntriesAJAXSubmitController::class )]
class test_FrmEntriesAJAXSubmitControllerAjax extends FrmAjaxUnitTest {

	/**
	 * The $args passed to wp_die() by the handler, or null when wp_die() was not called.
	 *
	 * @var array|null
	 */
	private $wp_die_args;

	public function setUp(): void {
		parent::setUp();

		if ( is_callable( 'FrmProEntriesController::ajax_create' ) ) {
			$this->markTestSkipped( 'Pro handles the AJAX submit when it is active.' );
		}

		$this->wp_die_args = null;
		add_filter( 'wp_die_ajax_handler', array( $this, 'get_recording_die_handler' ), 99 );
	}

	public function tearDown(): void {
		$_REQUEST = array();
		remove_filter( 'wp_die_ajax_handler', array( $this, 'get_recording_die_handler' ), 99 );
		parent::tearDown();
	}

	/**
	 * @return callable
	 */
	public function get_recording_die_handler() {
		return array( $this, 'record_die' );
	}

	/**
	 * @param string $message The wp_die() message.
	 * @param string $title   The wp_die() title.
	 * @param array  $args    The wp_die() arguments. wp_send_json() passes array( 'response' => null ).
	 *
	 * @throws WPAjaxDieContinueException Always, to stop the handler like wp_die() would.
	 *
	 * @return void
	 */
	public function record_die( $message, $title = '', $args = array() ) {
		$this->wp_die_args = $args;
		throw new WPAjaxDieContinueException( esc_html( (string) $message ) );
	}

	public function test_missing_form_id_is_sent_as_text() {
		$_POST    = array( 'action' => 'frm_entries_create' );
		$response = $this->run_ajax_create();

		$this->assert_sent_without_json_content_type();
		$this->assertSame( '{"errors":[],"content":"","pass":false}', $response, 'A request with no form ID should get the empty response.' );
	}

	public function test_unknown_form_is_sent_as_text() {
		$_POST = array(
			'action'  => 'frm_entries_create',
			'form_id' => 999999,
		);

		$response = $this->run_ajax_create();

		$this->assert_sent_without_json_content_type();
		$this->assertSame( '{"errors":[],"content":"","pass":false}', $response, 'A request for a missing form should get the empty response.' );
	}

	public function test_form_without_ajax_submit_is_sent_as_text() {
		$form  = $this->factory->form->create_and_get( array( 'options' => array( 'ajax_submit' => 0 ) ) );
		$_POST = array(
			'action'  => 'frm_entries_create',
			'form_id' => $form->id,
		);

		$response = $this->run_ajax_create();

		$this->assert_sent_without_json_content_type();
		$this->assertSame( '{"errors":[],"content":"","pass":false}', $response, 'A form without AJAX submit should get the empty response.' );
	}

	public function test_validation_errors_are_sent_as_text() {
		$form     = $this->factory->form->create_and_get(
			array(
				'options'       => array( 'ajax_submit' => 1 ),
				'field_options' => array( 'required' => '1' ),
			)
		);
		$field_id = FrmDb::get_var( 'frm_fields', array( 'form_id' => $form->id ) );
		$this->assertTrue( FrmForm::is_ajax_on( $form ), 'The form should have AJAX submit on.' );

		$_POST = array(
			'action'    => 'frm_entries_create',
			'form_id'   => $form->id,
			'item_meta' => array( $field_id => '' ),
		);

		$response = json_decode( $this->run_ajax_create(), true );

		$this->assert_sent_without_json_content_type();
		$this->assertArrayHasKey( $field_id, $response['errors'], 'The blank required field should be reported.' );
	}

	public function test_ajax_redirect_is_sent_as_text() {
		$form = $this->factory->form->create_and_get( array( 'options' => array( 'ajax_submit' => 1 ) ) );
		$this->factory->post->create(
			array(
				'post_type'    => FrmFormActionsController::$action_post_type,
				'menu_order'   => $form->id,
				'post_excerpt' => FrmOnSubmitAction::$slug,
				'post_status'  => 'publish',
				'post_content' => FrmAppHelper::prepare_and_encode(
					array(
						'event'          => array( 'create' ),
						'success_action' => 'redirect',
						'success_url'    => 'http://example.com/thanks',
					)
				),
			)
		);
		wp_cache_delete( $form->id, 'frm_form' );
		FrmOnSubmitHelper::maybe_migrate_submit_settings_to_action( $form->id );
		$form = FrmForm::getOne( $form->id );

		$_POST               = $this->factory->field->generate_entry_array( $form );
		$_POST['action']     = 'frm_entries_create';
		$_POST['frm_action'] = 'create';
		$_POST['item_key']   = 'ajax-redirect-content-type';
		$_REQUEST            = $_POST;

		$response = json_decode( $this->run_ajax_create(), true );

		$this->assert_sent_without_json_content_type();
		$this->assertSame( 'http://example.com/thanks', $response['redirect'] ?? '', 'The AJAX submit should answer with the redirect URL.' );
	}

	/**
	 * @return string The response body.
	 */
	private function run_ajax_create() {
		ob_start();

		try {
			FrmEntriesAJAXSubmitController::ajax_create();
		} catch ( WPAjaxDieContinueException $e ) {
			unset( $e );
		}

		return (string) ob_get_clean();
	}

	/**
	 * @return void
	 */
	private function assert_sent_without_json_content_type() {
		$this->assertNotNull( $this->wp_die_args, 'The handler should end the request with wp_die().' );
		$this->assertArrayNotHasKey( 'response', $this->wp_die_args, 'The response should end with wp_die(), not wp_send_json(), which sends an application/json Content-Type.' );
	}
}
