<?php

/**
 * Base class for tests that talk to the Square or PayPal Connect server.
 * Requests to the server are answered from $this->responses and logged in $this->requests.
 */
class FrmConnectServerUnitTest extends FrmUnitTest {

	/**
	 * The gateway under test, 'square' or 'paypal'.
	 *
	 * @var string
	 */
	protected $gateway = '';

	/**
	 * The body of every request sent to the Connect server, in order.
	 *
	 * @var array[]
	 */
	protected $requests = array();

	/**
	 * Response data by API action. A callable gets the request body. False makes the request fail.
	 *
	 * @var array
	 */
	protected $responses = array();

	public function setUp(): void {
		parent::setUp();
		( new FrmTransLiteDb() )->upgrade();
		$this->requests  = array();
		$this->responses = array();
		add_filter( 'pre_http_request', array( $this, 'mock_connect_server' ), 10, 3 );
	}

	public function tearDown(): void {
		remove_filter( 'pre_http_request', array( $this, 'mock_connect_server' ), 10 );
		parent::tearDown();
	}

	/**
	 * @param array|false $preempt The response to use instead of a real request.
	 * @param array       $args    The request arguments.
	 * @param string      $url     The request URL.
	 *
	 * @return array|false
	 */
	public function mock_connect_server( $preempt, $args, $url ) {
		if ( 'https://api.strategy11.com/' !== $url ) {
			return $preempt;
		}

		$body             = $args['body'];
		$this->requests[] = $body;
		$action           = $body[ 'frm_' . $this->gateway . '_api_action' ];
		$data             = $this->responses[ $action ] ?? array();

		if ( is_callable( $data ) ) {
			$data = $data( $body );
		}

		$json = wp_json_encode(
			false === $data ? array( 'success' => false ) : array(
				'success' => true,
				'data'    => $data,
			)
		);

		return array(
			'body'          => $json,
			'response'      => array( 'code' => 200 ),
			'http_response' => new class( $json ) {

				/**
				 * @var string
				 */
				private $body;

				/**
				 * @param string $body The response body.
				 */
				public function __construct( $body ) {
					$this->body = $body;
				}

				/**
				 * @return void
				 */
				public function get_response_object() {
					return (object) array( 'body' => $this->body );
				}
			},
		);
	}

	/**
	 * Connect a merchant for each mode.
	 *
	 * @param string[] $modes 'live', 'test' or both.
	 *
	 * @return void
	 */
	protected function connect_modes( $modes ) {
		foreach ( $modes as $mode ) {
			update_option( 'frm_' . $this->gateway . '_connect_merchant_id_' . $mode, 'merchant_' . $mode );
		}
	}

	/**
	 * Get the requests sent for an API action.
	 *
	 * @param string $action The API action.
	 *
	 * @return array[]
	 */
	protected function get_requests_for( $action ) {
		$key = 'frm_' . $this->gateway . '_api_action';
		return array_values(
			array_filter(
				$this->requests,
				function ( $body ) use ( $key, $action ) {
					return $action === $body[ $key ];
				}
			)
		);
	}

	/**
	 * @param string $receipt_id The gateway receipt ID.
	 * @param int    $test       1 for a test mode payment.
	 * @param string $status     The payment status.
	 *
	 * @return int The payment row ID.
	 */
	protected function create_payment( $receipt_id, $test, $status = 'pending' ) {
		return ( new FrmTransLitePayment() )->create(
			array(
				'receipt_id' => $receipt_id,
				'item_id'    => $this->create_entry(),
				'action_id'  => 1,
				'amount'     => '10.00',
				'status'     => $status,
				'paysys'     => $this->gateway,
				'test'       => $test,
			)
		);
	}

	/**
	 * @param string $sub_id The gateway subscription ID.
	 * @param int    $test   1 for a test mode subscription.
	 *
	 * @return int The subscription row ID.
	 */
	protected function create_subscription( $sub_id, $test ) {
		return ( new FrmTransLiteSubscription() )->create(
			array(
				'sub_id'    => $sub_id,
				'item_id'   => $this->create_entry(),
				'action_id' => 1,
				'amount'    => '10.00',
				'status'    => 'active',
				'paysys'    => $this->gateway,
				'test'      => $test,
			)
		);
	}

	/**
	 * Payment status actions load the entry, so the payment needs a real one.
	 *
	 * @return int The entry ID.
	 */
	private function create_entry() {
		return $this->factory->entry->create( array( 'form_id' => $this->factory->form->create() ) );
	}
}
