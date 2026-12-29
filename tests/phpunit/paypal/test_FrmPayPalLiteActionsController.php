<?php

/**
 * @group paypal
 *
 * @covers FrmPayPalLiteActionsController
 */
#[\PHPUnit\Framework\Attributes\Group( 'paypal' )]
#[\PHPUnit\Framework\Attributes\CoversClass( FrmPayPalLiteActionsController::class )]
class test_FrmPayPalLiteActionsController extends FrmUnitTest {

	/**
	 * @var string|null The capture status returned by Connect.
	 */
	private $capture_status = 'COMPLETED';

	/**
	 * @var bool Whether the response includes a capture.
	 */
	private $has_capture = true;

	/**
	 * @var array The original posted values.
	 */
	private $original_post;

	/**
	 * @var mixed The original PayPal test mode setting.
	 */
	private $original_test_mode;

	public function setUp(): void {
		parent::setUp();
		( new FrmTransLiteDb() )->upgrade();
		$this->original_post                                        = $_POST;
		$this->original_test_mode                                   = FrmPayPalLiteAppHelper::get_settings()->settings->test_mode;
		FrmPayPalLiteAppHelper::get_settings()->settings->test_mode = 1;
		update_option( 'frm_paypal_connect_merchant_id_test', 'merchant_fixture' );
		update_option( 'frm_paypal_connect_server_password_test', 'password_fixture' );
		$_POST['paypal_order_id'] = 'order_fixture';
		$this->reset_payment_state();
		add_filter( 'pre_http_request', array( $this, 'mock_connect' ), 10, 2 );
	}

	public function tearDown(): void {
		remove_filter( 'pre_http_request', array( $this, 'mock_connect' ), 10 );
		$this->reset_payment_state();
		$_POST = $this->original_post;
		FrmPayPalLiteAppHelper::get_settings()->settings->test_mode = $this->original_test_mode;
		parent::tearDown();
	}

	/**
	 * @return void
	 */
	private function reset_payment_state() {
		foreach ( array( 'active_order_id', 'active_payment_source', 'active_subscription' ) as $property ) {
			$this->set_private_property( 'FrmPayPalLiteActionsController', $property, null );
		}
		$this->set_private_property( 'FrmPayPalLiteActionsController', 'pending_capture', false );
	}

	/**
	 * @param mixed $response The response supplied by another filter.
	 * @param array $args The HTTP request options.
	 *
	 * @return mixed
	 */
	public function mock_connect( $response, $args ) {
		$action = $args['body']['frm_paypal_api_action'] ?? '';

		if ( ! in_array( $action, array( 'get_order', 'capture_order' ), true ) ) {
			return $response;
		}

		$order = (object) array(
			'id'             => 'order_fixture',
			'status'         => 'get_order' === $action ? 'APPROVED' : 'COMPLETED',
			'purchase_units' => array(
				(object) array(
					'amount' => (object) array(
						'value'         => '10.00',
						'currency_code' => 'USD',
					),
				),
			),
		);

		if ( 'capture_order' === $action && $this->has_capture ) {
			$capture = (object) array( 'id' => 'capture_fixture' );

			if ( null !== $this->capture_status ) {
				$capture->status = $this->capture_status;
			}
			$order->purchase_units[0]->payments = (object) array( 'captures' => array( $capture ) );
		}

		$http_response       = new \WpOrg\Requests\Response();
		$http_response->body = wp_json_encode(
			array(
				'success' => true,
				'data'    => $order,
			)
		);
		return array(
			'http_response' => new WP_HTTP_Requests_Response( $http_response, '' ),
			'headers'       => array(),
			'body'          => $http_response->body,
			'response'      => array(
				'code'    => 200,
				'message' => 'OK',
			),
			'cookies'       => array(),
		);
	}

	/**
	 * @return array The gateway result and the saved payment.
	 */
	private function submit_payment() {
		$form   = $this->factory->form->create_and_get();
		$entry  = $this->factory->entry->create_and_get( $this->factory->field->generate_entry_array( $form ) );
		$action = $this->factory->post->create_and_get(
			array(
				'post_type'    => FrmFormActionsController::$action_post_type,
				'post_excerpt' => 'payment',
				'post_status'  => 'publish',
				'menu_order'   => $form->id,
				'post_content' => wp_json_encode(
					array(
						'gateway'  => array( 'paypal' ),
						'amount'   => '10',
						'currency' => 'USD',
						'type'     => 'single',
					)
				),
			)
		);
		FrmFormAction::clear_cache();
		$action = FrmFormAction::get_single_action_type( $action->ID, 'payment' );
		$result = FrmPayPalLiteActionsController::trigger_gateway( $action, $entry, $form );
		return array( $result, ( new FrmTransLitePayment() )->get_one_by( $entry->id, 'item_id' ) );
	}

	public function test_declined_capture_does_not_create_a_payment_or_run_success_actions() {
		$this->capture_status     = 'DECLINED';
		$before                   = did_action( 'frm_payment_status_complete' );
		list( $result, $payment ) = $this->submit_payment();
		$this->assertFalse( $result['success'] );
		$this->assertStringContainsString( 'declined', $result['error'] );
		$this->assertFalse( (bool) $payment );
		$this->assertSame( $before, did_action( 'frm_payment_status_complete' ) );
	}

	public function test_pending_capture_waits_for_the_completion_webhook() {
		$this->capture_status     = 'PENDING';
		$before                   = did_action( 'frm_payment_status_complete' );
		list( $result, $payment ) = $this->submit_payment();
		$this->assertTrue( $result['success'] );
		$this->assertSame( 'pending', $payment->status );
		$this->assertSame( 'capture_fixture', $payment->receipt_id );
		$this->assertTrue( $this->get_private_property( 'FrmPayPalLiteActionsController', 'pending_capture' ) );
		$this->assertSame( $before, did_action( 'frm_payment_status_complete' ) );

		$this->handle_capture_event( 'PAYMENT.CAPTURE.COMPLETED' );
		$this->assertSame( 'complete', ( new FrmTransLitePayment() )->get_one( $payment->id )->status );
		$this->assertSame( $before + 1, did_action( 'frm_payment_status_complete' ) );
		$this->handle_capture_event( 'PAYMENT.CAPTURE.COMPLETED' );
		$this->assertSame( $before + 1, did_action( 'frm_payment_status_complete' ) );
	}

	public function test_pending_capture_can_be_denied_without_success_actions() {
		$this->capture_status     = 'PENDING';
		$before                   = did_action( 'frm_payment_status_complete' );
		list( $result, $payment ) = $this->submit_payment();
		$this->assertTrue( $result['success'] );
		$this->handle_capture_event( 'PAYMENT.CAPTURE.DENIED' );
		$this->assertSame( 'failed', ( new FrmTransLitePayment() )->get_one( $payment->id )->status );
		$this->assertSame( $before, did_action( 'frm_payment_status_complete' ) );
	}

	public function test_completed_capture_runs_success_actions() {
		$before                   = did_action( 'frm_payment_status_complete' );
		list( $result, $payment ) = $this->submit_payment();
		$this->assertTrue( $result['success'] );
		$this->assertSame( 'complete', $payment->status );
		$this->assertSame( 'capture_fixture', $payment->receipt_id );
		$this->assertSame( $before + 1, did_action( 'frm_payment_status_complete' ) );
	}

	public function test_missing_capture_status_preserves_legacy_behavior() {
		$this->capture_status     = null;
		list( $result, $payment ) = $this->submit_payment();
		$this->assertTrue( $result['success'] );
		$this->assertSame( 'complete', $payment->status );
	}

	public function test_missing_capture_preserves_the_order_id_fallback() {
		$this->has_capture        = false;
		list( $result, $payment ) = $this->submit_payment();
		$this->assertTrue( $result['success'] );
		$this->assertSame( 'complete', $payment->status );
		$this->assertSame( 'order_fixture', $payment->receipt_id );
	}

	/**
	 * @param string $event_type The PayPal capture event type.
	 *
	 * @return void
	 */
	private function handle_capture_event( $event_type ) {
		$controller = new FrmPayPalLiteEventsController();
		$this->set_private_property( $controller, 'mode', 'test' );
		$this->set_private_property(
			$controller,
			'event',
			(object) array(
				'event_type' => $event_type,
				'resource'   => (object) array( 'id' => 'capture_fixture' ),
			)
		);
		$this->run_private_method( array( $controller, 'handle_event' ) );
	}

	/**
	 * @see FrmPayPalLiteActionsController::get_billing_address_type
	 */
	public function test_get_billing_address_type_reads_the_address_field_type() {
		$form_id = $this->factory->form->create();

		foreach ( array( 'us', 'international', 'europe', 'generic' ) as $address_type ) {
			$field_id = $this->factory->field->create(
				array(
					'form_id'       => $form_id,
					'type'          => 'address',
					'field_options' => array( 'address_type' => $address_type ),
				)
			);

			$this->assertSame( $address_type, $this->get_billing_address_type( $field_id ), 'The address type should be read from the mapped field.' );
		}
	}

	/**
	 * @see FrmPayPalLiteActionsController::get_billing_address_type
	 */
	public function test_get_billing_address_type_defaults_to_international() {
		$field_id = $this->factory->field->create(
			array(
				'form_id' => $this->factory->form->create(),
				'type'    => 'address',
			)
		);

		$field_options = FrmField::getOne( $field_id )->field_options;
		unset( $field_options['address_type'] );
		FrmField::update( $field_id, array( 'field_options' => $field_options ) );

		$this->assertSame( 'international', $this->get_billing_address_type( $field_id ), 'An address field with no stored type should be treated as international.' );
	}

	/**
	 * @see FrmPayPalLiteActionsController::get_billing_address_type
	 */
	public function test_get_billing_address_type_is_empty_without_an_address_field() {
		$text_field_id = $this->factory->field->create(
			array(
				'form_id' => $this->factory->form->create(),
				'type'    => 'text',
			)
		);

		$this->assertSame( '', $this->get_billing_address_type( $text_field_id ), 'A non-address field has no address type.' );
		$this->assertSame( '', $this->get_billing_address_type( 0 ), 'An empty field id has no address type.' );
		$this->assertSame( '', $this->get_billing_address_type( $text_field_id + 1000000 ), 'A missing field has no address type.' );
	}

	/**
	 * @see FrmPayPalLiteActionsController::get_country_codes_for_js
	 */
	public function test_get_country_codes_for_js_only_returns_the_map_for_international_and_europe() {
		foreach ( array( 'international', 'europe' ) as $address_type ) {
			$codes = $this->get_country_codes_for_js( array( array( 'addressType' => $address_type ) ) );
			$this->assertSame( FrmAddressesController::get_country_codes(), $codes, 'The map should be localized for ' . $address_type . ' addresses.' );
			$this->assertNotEmpty( $codes );
		}

		$no_map = array(
			'us'         => array( array( 'addressType' => 'us' ) ),
			'generic'    => array( array( 'addressType' => 'generic' ) ),
			'no address' => array( array( 'addressType' => '' ) ),
			'no key'     => array( array( 'address' => '' ) ),
			'no actions' => array(),
		);

		foreach ( $no_map as $name => $action_settings ) {
			$this->assertSame( array(), $this->get_country_codes_for_js( $action_settings ), 'No map is needed for: ' . $name );
		}
	}

	/**
	 * One international action is enough, even when another action maps a US address.
	 *
	 * @see FrmPayPalLiteActionsController::get_country_codes_for_js
	 */
	public function test_get_country_codes_for_js_returns_the_map_when_any_action_needs_it() {
		$action_settings = array(
			array( 'addressType' => 'us' ),
			array( 'addressType' => 'europe' ),
		);

		$this->assertSame( FrmAddressesController::get_country_codes(), $this->get_country_codes_for_js( $action_settings ) );
	}

	/**
	 * @param int|string $field_id
	 *
	 * @return string
	 */
	private function get_billing_address_type( $field_id ) {
		return $this->run_private_method( array( 'FrmPayPalLiteActionsController', 'get_billing_address_type' ), array( $field_id ) );
	}

	/**
	 * @param array $action_settings
	 *
	 * @return array
	 */
	private function get_country_codes_for_js( $action_settings ) {
		return $this->run_private_method( array( 'FrmPayPalLiteActionsController', 'get_country_codes_for_js' ), array( $action_settings ) );
	}

	/**
	 * Subscriptions always show PayPal buttons, so their button settings stay visible with a saved card only layout.
	 *
	 * @covers FrmPayPalLiteActionsController::add_button_settings_section
	 */
	public function test_button_settings_stay_visible_for_recurring_card_only_actions() {
		$this->assertStringNotContainsString( 'frm_hidden', $this->get_button_settings_wrapper_class( 'recurring', 'card_only' ), 'Recurring actions always show PayPal buttons.' );
		$this->assertStringContainsString( 'frm_hidden', $this->get_button_settings_wrapper_class( 'single', 'card_only' ), 'One time card only actions show no PayPal buttons.' );

		$wrapper_class = $this->get_button_settings_wrapper_class( 'single', 'card_and_checkout' );
		$this->assertStringNotContainsString( 'frm_hidden', $wrapper_class, 'Actions with PayPal buttons show their settings.' );
	}

	/**
	 * Every button setting label points to its control, with IDs unique to the action.
	 *
	 * @covers FrmPayPalLiteActionsController::add_button_settings_section
	 */
	public function test_button_settings_labels_point_to_their_controls() {
		$html = $this->render_button_settings( array( 'type' => 'single' ) );

		foreach ( array( 'button_color', 'button_label', 'button_border_radius' ) as $setting ) {
			$id = $setting . '_7';
			$this->assertStringContainsString( '<label for="' . $id . '">', $html, 'The ' . $setting . ' label should point to its control.' );
			$this->assertSame( 1, substr_count( $html, 'id="' . $id . '"' ), 'The ' . $setting . ' control should have the ID the label points to.' );
		}

		$this->assertStringNotContainsString( 'id="button_border_radius"', $html, 'The border radius ID should be unique to the action.' );
	}

	/**
	 * @param string $type   The payment type.
	 * @param string $layout The PayPal layout.
	 *
	 * @return string The class attribute of the button settings wrapper.
	 */
	private function get_button_settings_wrapper_class( $type, $layout ) {
		$html = $this->render_button_settings(
			array(
				'type'          => $type,
				'paypal_layout' => $layout,
			)
		);
		$this->assertSame( 1, preg_match( '/<div class="([^"]*frm_paypal_button_settings[^"]*)"/', $html, $matches ), 'The button settings wrapper should be printed.' );
		return $matches[1];
	}

	/**
	 * @param array $post_content Payment action settings.
	 *
	 * @return string
	 */
	private function render_button_settings( $post_content ) {
		$action_control         = new FrmTransLiteAction();
		$action_control->number = 7;
		$form_action            = (object) array(
			'post_content' => array_merge( array( 'gateway' => array( 'paypal' ) ), $post_content ),
		);

		ob_start();
		FrmPayPalLiteActionsController::add_button_settings_section( $action_control, $form_action );
		return (string) ob_get_clean();
	}
}
