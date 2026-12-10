<?php

/**
 * Payment and setup intents are saved for the rest of the request, so a submission that checks
 * the same intent from several places only asks the Connect server once. A saved intent has to be
 * dropped as soon as it can go stale.
 *
 * These tests answer the Connect server requests locally and count them per action.
 *
 * @group stripe
 */
#[\PHPUnit\Framework\Attributes\Group( 'stripe' )]
class test_FrmStrpLiteConnectRequestCache extends FrmUnitTest {

	/**
	 * The Connect server actions requested during the test, in order.
	 *
	 * @var array<string>
	 */
	private $requests = array();

	/**
	 * What the fake Connect server sends back as the data for each action.
	 *
	 * @var array<string, array>
	 */
	private $responses = array();

	public function setUp(): void {
		parent::setUp();
		FrmStrpLiteAppHelper::get_settings()->settings->test_mode = 1;

		foreach ( array( 'account_id', 'client_password', 'server_password', 'details_submitted' ) as $key ) {
			update_option( 'frm_strp_connect_' . $key . '_test', 'test_fixture' );
		}

		// The adapter is only loaded on demand, so a test running on its own has to include it.
		if ( ! class_exists( 'FrmStrpLiteConnectApiAdapter', false ) ) {
			require FrmAppHelper::plugin_path() . '/stripe/helpers/FrmStrpLiteConnectApiAdapter.php';
		}

		FrmStrpLiteConnectApiAdapter::forget_intents();
		add_filter( 'pre_http_request', array( $this, 'fake_connect_server' ), 10, 3 );
	}

	public function tearDown(): void {
		remove_filter( 'pre_http_request', array( $this, 'fake_connect_server' ), 10 );
		FrmStrpLiteConnectApiAdapter::forget_intents();
		parent::tearDown();
	}

	/**
	 * @param array|false|WP_Error $response
	 * @param array                $args
	 * @param string               $url
	 *
	 * @return array|false|WP_Error
	 */
	public function fake_connect_server( $response, $args, $url ) {
		if ( ! str_starts_with( $url, 'https://api.strategy11.com/' ) ) {
			return $response;
		}

		$action           = $args['body']['frm_strp_connect_action'];
		$this->requests[] = $action;

		if ( ! array_key_exists( $action, $this->responses ) ) {
			return new WP_Error( 'http_request_failed', 'Connection timed out' );
		}

		$requests_response       = new \WpOrg\Requests\Response();
		$requests_response->body = wp_json_encode(
			array(
				'success' => true,
				'data'    => $this->responses[ $action ],
			)
		);

		return array(
			'headers'       => array(),
			'body'          => $requests_response->body,
			'response'      => array(
				'code'    => 200,
				'message' => 'OK',
			),
			'cookies'       => array(),
			'http_response' => new WP_HTTP_Requests_Response( $requests_response ),
		);
	}

	/**
	 * @param string $action
	 *
	 * @return int
	 */
	private function count_requests( $action ) {
		return count( array_keys( $this->requests, $action, true ) );
	}

	/**
	 * @param string $id
	 * @param string $status
	 *
	 * @return array
	 */
	private function intent_data( $id, $status = 'requires_payment_method' ) {
		return array(
			'id'     => $id,
			'object' => 'payment_intent',
			'status' => $status,
			'amount' => 1000,
		);
	}

	/**
	 * @covers FrmStrpLiteConnectApiAdapter::get_intent
	 */
	public function test_get_intent_is_requested_once_per_request() {
		$this->responses['get_intent'] = $this->intent_data( 'pi_cached' );

		FrmStrpLiteConnectApiAdapter::get_intent( 'pi_cached' );
		$intent = FrmStrpLiteConnectApiAdapter::get_intent( 'pi_cached' );

		$this->assertSame( 'pi_cached', $intent->id );
		$this->assertSame( 1, $this->count_requests( 'get_intent' ), 'A second lookup of the same intent should reuse the first.' );
	}

	/**
	 * @covers FrmStrpLiteConnectApiAdapter::get_intent
	 */
	public function test_get_intent_does_not_save_a_failed_lookup() {
		$this->assertFalse( FrmStrpLiteConnectApiAdapter::get_intent( 'pi_failed' ) );

		$this->responses['get_intent'] = $this->intent_data( 'pi_failed' );
		$intent                        = FrmStrpLiteConnectApiAdapter::get_intent( 'pi_failed' );

		$this->assertIsObject( $intent, 'A failed lookup should be retried, not served again.' );
		$this->assertSame( 2, $this->count_requests( 'get_intent' ) );
	}

	/**
	 * @covers FrmStrpLiteConnectApiAdapter::update_intent
	 */
	public function test_update_intent_drops_the_saved_intent() {
		$this->responses['get_intent']    = $this->intent_data( 'pi_changed' );
		$this->responses['update_intent'] = array();
		FrmStrpLiteConnectApiAdapter::get_intent( 'pi_changed' );

		FrmStrpLiteConnectApiAdapter::update_intent( 'pi_changed', array( 'amount' => 2000 ) );

		$this->responses['get_intent'] = $this->intent_data( 'pi_changed', 'succeeded' );
		$intent                        = FrmStrpLiteConnectApiAdapter::get_intent( 'pi_changed' );

		$this->assertSame( 'succeeded', $intent->status, 'An updated intent should not be served from the saved copy.' );
		$this->assertSame( 2, $this->count_requests( 'get_intent' ) );
	}

	/**
	 * @covers FrmStrpLiteConnectApiAdapter::forget_intents
	 */
	public function test_forget_intents_drops_every_saved_intent() {
		$this->responses['get_intent']       = $this->intent_data( 'pi_forgotten' );
		$this->responses['get_setup_intent'] = array(
			'id'     => 'seti_forgotten',
			'object' => 'setup_intent',
		);
		FrmStrpLiteConnectApiAdapter::get_intent( 'pi_forgotten' );
		FrmStrpLiteConnectApiAdapter::get_setup_intent( 'seti_forgotten' );

		FrmStrpLiteConnectApiAdapter::forget_intents();

		FrmStrpLiteConnectApiAdapter::get_intent( 'pi_forgotten' );
		FrmStrpLiteConnectApiAdapter::get_setup_intent( 'seti_forgotten' );

		$this->assertSame( 2, $this->count_requests( 'get_intent' ) );
		$this->assertSame( 2, $this->count_requests( 'get_setup_intent' ) );
	}

	/**
	 * @covers FrmStrpLiteConnectApiAdapter::get_setup_intent
	 */
	public function test_get_setup_intent_is_requested_once_per_request() {
		$this->responses['get_setup_intent'] = array(
			'id'     => 'seti_cached',
			'object' => 'setup_intent',
		);

		FrmStrpLiteConnectApiAdapter::get_setup_intent( 'seti_cached' );
		$setup_intent = FrmStrpLiteConnectApiAdapter::get_setup_intent( 'seti_cached' );

		$this->assertSame( 'seti_cached', $setup_intent->id );
		$this->assertSame( 1, $this->count_requests( 'get_setup_intent' ) );
	}
}
