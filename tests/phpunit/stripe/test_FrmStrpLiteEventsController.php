<?php

/**
 * @group stripe
 *
 * @covers FrmStrpLiteEventsController
 */
#[\PHPUnit\Framework\Attributes\Group( 'stripe' )]
#[\PHPUnit\Framework\Attributes\CoversClass( FrmStrpLiteEventsController::class )]
class test_FrmStrpLiteEventsController extends FrmUnitTest {

	public function tearDown(): void {
		remove_all_filters( 'frm_strp_active_mode' );
		remove_all_filters( 'pre_http_request' );
		remove_all_actions( 'frm_payment_status_complete' );
		parent::tearDown();
	}

	public function test_reset_customer() {
		$user_id = $this->factory->user->create( array( 'role' => 'subscriber' ) );

		update_user_meta( $user_id, '_frmstrp_customer_id_test', 'cus_abc123' );
		update_user_meta( $user_id, 'unrelated_meta', 'cus_abc123' );

		$controller = new FrmStrpLiteEventsController();
		$this->set_private_property( $controller, 'invoice', (object) array( 'id' => 'cus_abc123' ) );
		$this->run_private_method( array( $controller, 'reset_customer' ), array() );

		// The customer meta is deleted with a direct query, so drop the cached values.
		clean_user_cache( $user_id );

		$this->assertSame( '', get_user_meta( $user_id, '_frmstrp_customer_id_test', true ) );
		$this->assertSame( 'cus_abc123', get_user_meta( $user_id, 'unrelated_meta', true ) );
	}

	/**
	 * @covers FrmStrpLiteConnectHelper::get_event
	 */
	public function test_get_event_cache_is_separate_per_mode() {
		$event_id             = 'evt_shared_id';
		$live_event           = $this->create_event( $event_id );
		$live_event->livemode = true;
		$test_event           = $this->create_event( $event_id );
		$test_event->livemode = false;

		wp_cache_set( 'live_' . $event_id, $live_event, 'frm_strp' );
		wp_cache_set( 'test_' . $event_id, $test_event, 'frm_strp' );

		$this->assertTrue( FrmStrpLiteConnectHelper::get_event( $event_id, 'live' )->livemode );
		$this->assertFalse( FrmStrpLiteConnectHelper::get_event( $event_id, 'test' )->livemode );
	}

	/**
	 * Events polled from one mode must be fetched and reported as processed with that mode's credentials.
	 *
	 * @covers FrmStrpLiteEventsController::process_event_ids
	 */
	public function test_process_event_ids_uses_polled_mode() {
		// The site is live, so anything that falls back to the active mode would use the wrong credentials.
		add_filter(
			'frm_strp_active_mode',
			function () {
				return 'live';
			}
		);

		$event_id = 'evt_polled_from_test';
		wp_cache_set( 'test_' . $event_id, $this->create_event( $event_id ), 'frm_strp' );
		$this->set_connect_account( 'test' );

		$requests   = $this->record_connect_requests();
		$controller = new FrmStrpLiteEventsController();
		$this->run_private_method( array( $controller, 'process_event_ids' ), array( array( $event_id ), 'test' ) );

		$this->assertSame( array( 'process_event' => 'test' ), $requests->getArrayCopy() );
		$this->assertContains( $event_id, get_option( FrmStrpLiteEventsController::$events_to_skip_option_name ) );
	}

	/**
	 * @covers FrmStrpLiteConnectApiAdapter::cancel_subscription_without_customer_check
	 */
	public function test_cancel_subscription_without_customer_check_uses_mode() {
		if ( ! class_exists( 'FrmStrpLiteConnectApiAdapter' ) ) {
			require FrmAppHelper::plugin_path() . '/stripe/helpers/FrmStrpLiteConnectApiAdapter.php';
		}

		// The site is live, so anything that falls back to the active mode would use the wrong credentials.
		add_filter(
			'frm_strp_active_mode',
			function () {
				return 'live';
			}
		);

		$this->set_connect_account( 'test' );
		$this->set_connect_account( 'live' );

		$requests = $this->record_connect_requests();

		$this->assertTrue( FrmStrpLiteConnectApiAdapter::cancel_subscription_without_customer_check( 'sub_test', 'test' ) );
		$this->assertSame( array( 'cancel_subscription' => 'test' ), $requests->getArrayCopy() );
	}

	/**
	 * A delayed event must not undo a full refund or a completed payment.
	 *
	 * @covers FrmStrpLiteEventsController::set_payment_status
	 */
	public function test_set_payment_status_ignores_stale_events() {
		$payment_id = $this->create_payment( 'refunded', 'pi_stale_refunded' );
		$this->run_set_payment_status( 'complete', 'pi_stale_refunded' );
		$this->assertSame( 'refunded', ( new FrmTransLitePayment() )->get_one( $payment_id )->status );

		$payment_id = $this->create_payment( 'complete', 'pi_stale_complete' );
		$this->run_set_payment_status( 'failed', 'pi_stale_complete' );
		$this->assertSame( 'complete', ( new FrmTransLitePayment() )->get_one( $payment_id )->status );
	}

	/**
	 * The status is saved for a payment whose entry was deleted, but the payment actions are skipped.
	 *
	 * @covers FrmStrpLiteEventsController::set_payment_status
	 */
	public function test_set_payment_status_skips_actions_for_a_deleted_entry() {
		$payment_id = $this->create_payment( 'pending', 'pi_deleted_entry', 999999 );
		$fired      = $this->count_status_actions( 'complete' );

		$this->run_set_payment_status( 'complete', 'pi_deleted_entry' );

		$this->assertSame( 'complete', ( new FrmTransLitePayment() )->get_one( $payment_id )->status );
		$this->assertSame( 0, $fired->count() );
	}

	/**
	 * A succeeded PaymentIntent for a different amount than the one submitted does not complete the payment.
	 * The open payment is marked failed, so a later event cannot complete it either.
	 *
	 * @covers FrmStrpLiteEventsController::set_payment_status
	 */
	public function test_set_payment_status_rejects_a_changed_amount() {
		$payment_id = $this->create_payment( 'pending', 'pi_changed_amount' );
		$fired      = $this->count_status_actions( 'complete' );

		$this->run_set_payment_status( 'complete', 'pi_changed_amount', array( 'amount' => 500 ) );

		$this->assertSame( 'failed', ( new FrmTransLitePayment() )->get_one( $payment_id )->status );
		$this->assertSame( 0, $fired->count() );
	}

	/**
	 * The amount Stripe collected is checked when the event includes it, even when the intent amount matches.
	 *
	 * @covers FrmStrpLiteEventsController::set_payment_status
	 */
	public function test_set_payment_status_checks_the_amount_received() {
		$payment_id = $this->create_payment( 'authorized', 'pi_amount_received' );

		$this->run_set_payment_status(
			'complete',
			'pi_amount_received',
			array(
				'amount'          => 1000,
				'amount_received' => 500,
			)
		);

		$this->assertSame( 'failed', ( new FrmTransLitePayment() )->get_one( $payment_id )->status );
	}

	/**
	 * The payment actions run once, even when the same event is handled twice.
	 *
	 * @covers FrmStrpLiteEventsController::set_payment_status
	 */
	public function test_set_payment_status_runs_actions_once() {
		add_filter( 'pre_http_request', array( $this, 'block_http_request' ) );

		$form       = $this->factory->form->create_and_get();
		$entry      = $this->factory->entry->create_and_get( $this->factory->field->generate_entry_array( $form ) );
		$payment_id = $this->create_payment( 'pending', 'pi_run_once', $entry->id );
		$fired      = $this->count_status_actions( 'complete' );

		$this->run_set_payment_status( 'complete', 'pi_run_once' );
		$this->run_set_payment_status( 'complete', 'pi_run_once' );

		$this->assertSame( 'complete', ( new FrmTransLitePayment() )->get_one( $payment_id )->status );
		$this->assertSame( 1, $fired->count() );
	}

	/**
	 * The payment actions still run when the status is claimed but the note and values fail to save.
	 * The claim already changed the status, so no later request could run them.
	 *
	 * @covers FrmStrpLiteEventsController::set_payment_status
	 */
	public function test_set_payment_status_runs_actions_when_update_fails() {
		add_filter( 'pre_http_request', array( $this, 'block_http_request' ) );

		$form       = $this->factory->form->create_and_get();
		$entry      = $this->factory->entry->create_and_get( $this->factory->field->generate_entry_array( $form ) );
		$payment_id = $this->create_payment( 'pending', 'pi_update_fails', $entry->id );
		$fired      = $this->count_status_actions( 'complete' );

		// Drop the full row update that $wpdb->update() builds, and keep the conditional status claim.
		$fail_update = function ( $query ) {
			return str_contains( $query, 'frm_payments` SET `' ) ? '' : $query;
		};
		add_filter( 'query', $fail_update );
		$this->run_set_payment_status( 'complete', 'pi_update_fails' );
		remove_filter( 'query', $fail_update );

		$this->assertSame( 'complete', ( new FrmTransLitePayment() )->get_one( $payment_id )->status );
		$this->assertSame( 1, $fired->count() );
	}

	/**
	 * A failed payment event is ignored while the intent can still finish, so a paid order is not marked failed.
	 *
	 * @covers FrmStrpLiteEventsController::handle_event
	 * @covers FrmStrpLiteEventsController::is_waiting_for_3d_secure_to_finish
	 */
	public function test_failed_payment_event_waits_for_3d_secure() {
		$this->set_connect_account( 'test' );
		$controller = new FrmStrpLiteEventsController();
		$this->set_private_property( $controller, 'mode', 'test' );

		$payment_id = $this->create_payment( 'pending', 'pi_needs_action' );
		$this->respond_to_connect_requests(
			array(
				'id'     => 'pi_needs_action',
				'status' => 'succeeded',
			)
		);
		$this->run_failed_payment_event( $controller, 'pi_needs_action' );
		$this->assertSame( 'pending', ( new FrmTransLitePayment() )->get_one( $payment_id )->status );

		remove_all_filters( 'pre_http_request' );
		$payment_id = $this->create_payment( 'pending', 'pi_needs_method' );
		$this->respond_to_connect_requests(
			array(
				'id'     => 'pi_needs_method',
				'status' => 'requires_payment_method',
			)
		);
		$this->run_failed_payment_event( $controller, 'pi_needs_method' );
		$this->assertSame( 'failed', ( new FrmTransLitePayment() )->get_one( $payment_id )->status );
	}

	/**
	 * Events the server groups by mode are kept in their group. Any others are checked in the polled mode.
	 *
	 * @covers FrmStrpLiteConnectHelper::get_unprocessed_events_by_mode
	 */
	public function test_get_unprocessed_events_by_mode() {
		$this->set_connect_account( 'live' );
		FrmStrpLiteConnectHelper::set_last_processed_event_id( 'evt_previous', 'live' );

		$bodies = $this->respond_to_connect_requests(
			array(
				'event_ids'      => array( 'evt_live', 'evt_test', 'evt_ungrouped', 7 ),
				'events_by_mode' => array(
					'live' => array( 'evt_live' ),
					'test' => array( 'evt_test' ),
				),
			)
		);

		$events = FrmStrpLiteConnectHelper::get_unprocessed_events_by_mode( 'live' );

		$this->assertSame( array( 'evt_live', 'evt_test', 'evt_ungrouped' ), $events['event_ids'] );
		$this->assertSame( array( 'evt_live' ), $events['events_by_mode']['live'] );
		$this->assertSame( array( 'evt_test' ), $events['events_by_mode']['test'] );
		$this->assertSame( array( 'evt_ungrouped' ), $events['events_by_mode']['unknown'] );
		$this->assertSame( 'evt_previous', $bodies[0]['last_processed_event_id'], 'The cursor should be sent so only newer events come back.' );
	}

	/**
	 * Each mode keeps its own cursor, and reconnecting a gateway clears it.
	 *
	 * @covers FrmStrpLiteConnectHelper::set_last_processed_event_id
	 * @covers FrmStrpLiteConnectHelper::forget_last_processed_event_id
	 */
	public function test_last_processed_event_id_is_kept_per_mode() {
		FrmStrpLiteConnectHelper::set_last_processed_event_id( 'evt_live_cursor', 'live' );
		FrmStrpLiteConnectHelper::set_last_processed_event_id( 'evt_test_cursor', 'test' );

		$this->assertSame( 'evt_live_cursor', FrmStrpLiteConnectHelper::get_last_processed_event_id( 'live' ) );
		$this->assertSame( 'evt_test_cursor', FrmStrpLiteConnectHelper::get_last_processed_event_id( 'test' ) );

		FrmStrpLiteConnectHelper::forget_last_processed_event_id( 'stripe', 'test' );

		$this->assertSame( '', FrmStrpLiteConnectHelper::get_last_processed_event_id( 'test' ) );
		$this->assertSame( 'evt_live_cursor', FrmStrpLiteConnectHelper::get_last_processed_event_id( 'live' ) );
	}

	/**
	 * Disconnecting Stripe clears the cursor through the frm_disconnected_gateway hook, since the
	 * account connected next may not have the saved event.
	 *
	 * @covers FrmStrpLiteHooksController::load_hooks
	 */
	public function test_disconnecting_stripe_forgets_the_last_processed_event_id() {
		FrmStrpLiteConnectHelper::set_last_processed_event_id( 'evt_live_cursor', 'live' );
		FrmStrpLiteConnectHelper::set_last_processed_event_id( 'evt_test_cursor', 'test' );

		FrmTransLiteAppHelper::trigger_gateway_disconnected_hook( 'stripe', 'test' );

		$this->assertSame( '', FrmStrpLiteConnectHelper::get_last_processed_event_id( 'test' ) );
		$this->assertSame( 'evt_live_cursor', FrmStrpLiteConnectHelper::get_last_processed_event_id( 'live' ) );
	}

	/**
	 * @return WP_Error
	 */
	public function block_http_request() {
		return new WP_Error( 'http_blocked', 'Requests are blocked in this test.' );
	}

	/**
	 * @param string $status
	 * @param string $receipt_id
	 * @param int    $entry_id
	 *
	 * @return int
	 */
	private function create_payment( $status, $receipt_id, $entry_id = 0 ) {
		( new FrmTransLiteDb() )->upgrade();

		return ( new FrmTransLitePayment() )->create(
			array(
				'item_id'    => $entry_id,
				'action_id'  => 1,
				'amount'     => '10.00',
				'paysys'     => 'stripe',
				'receipt_id' => $receipt_id,
				'status'     => $status,
			)
		);
	}

	/**
	 * @param string $status
	 * @param string $receipt_id
	 * @param array  $invoice    Values that replace the default PaymentIntent values in the event.
	 *
	 * @return void
	 */
	private function run_set_payment_status( $status, $receipt_id, $invoice = array() ) {
		$controller = new FrmStrpLiteEventsController();
		$this->set_private_property( $controller, 'status', $status );
		$this->set_private_property( $controller, 'charge', $receipt_id );
		$this->set_private_property( $controller, 'event', (object) array( 'type' => 'payment_intent.succeeded' ) );
		$this->set_private_property(
			$controller,
			'invoice',
			(object) array_merge(
				array(
					'id'              => $receipt_id,
					'amount'          => 1000,
					'amount_refunded' => 0,
				),
				$invoice
			)
		);
		$this->run_private_method( array( $controller, 'set_payment_status' ), array() );
	}

	/**
	 * @param FrmStrpLiteEventsController $controller
	 * @param string                      $intent_id
	 *
	 * @return void
	 */
	private function run_failed_payment_event( $controller, $intent_id ) {
		$event               = new stdClass();
		$event->type         = 'payment_intent.payment_failed';
		$event->data         = new stdClass();
		$event->data->object = (object) array(
			'id'              => $intent_id,
			'object'          => 'payment_intent',
			'amount'          => 1000,
			'amount_refunded' => 0,
		);

		$this->set_private_property( $controller, 'event', $event );
		$this->set_private_property( $controller, 'charge', null );
		$this->run_private_method( array( $controller, 'handle_event' ), array() );
	}

	/**
	 * @param string $status
	 *
	 * @return ArrayObject The list grows each time the payment actions run for this status.
	 */
	private function count_status_actions( $status ) {
		$fired = new ArrayObject();
		add_action(
			'frm_payment_status_' . $status,
			function () use ( $fired ) {
				$fired->append( 1 );
			}
		);

		return $fired;
	}

	/**
	 * @param array $data The data the connect server responds with.
	 *
	 * @return ArrayObject The body of each request.
	 */
	private function respond_to_connect_requests( $data ) {
		$bodies = new ArrayObject();

		add_filter(
			'pre_http_request',
			function ( $preempt, $args ) use ( $bodies, $data ) {
				if ( ! isset( $args['body']['frm_strp_connect_action'] ) ) {
					return $preempt;
				}

				$bodies->append( $args['body'] );
				$response              = new WpOrg\Requests\Response();
				$response->status_code = 200;
				$response->body        = wp_json_encode(
					array(
						'success' => true,
						'data'    => $data,
					)
				);

				return array(
					'http_response' => new WP_HTTP_Requests_Response( $response ),
				);
			},
			10,
			2
		);

		return $bodies;
	}

	/**
	 * @param string $event_id
	 *
	 * @return stdClass
	 */
	private function create_event( $event_id ) {
		$event               = new stdClass();
		$event->object       = 'event';
		$event->id           = $event_id;
		$event->type         = ''; // Leave this blank so no payment is updated.
		$event->data         = new stdClass();
		$event->data->object = (object) array( 'object' => 'invoice' );

		return $event;
	}

	/**
	 * Store an account id so requests in this mode are sent to the connect server.
	 *
	 * @param string $mode
	 *
	 * @return void
	 */
	private function set_connect_account( $mode ) {
		$option_name = $this->run_private_method( array( 'FrmStrpLiteConnectHelper', 'get_account_id_option_name' ), array( $mode ) );
		update_option( $option_name, 'acct_' . $mode, false );
	}

	/**
	 * Intercept connect server requests and record the mode each action was sent with.
	 *
	 * @return ArrayObject<string, string>
	 */
	private function record_connect_requests() {
		$requests = new ArrayObject();

		add_filter(
			'pre_http_request',
			function ( $preempt, $args ) use ( $requests ) {
				if ( ! isset( $args['body']['frm_strp_connect_action'] ) ) {
					return $preempt;
				}

				$requests[ $args['body']['frm_strp_connect_action'] ] = $args['body']['frm_strp_connect_mode'];
				$response              = new WpOrg\Requests\Response();
				$response->status_code = 200;
				$response->body        = wp_json_encode(
					array(
						'success' => true,
						'data'    => array( 'ok' => 1 ),
					)
				);

				return array(
					'http_response' => new WP_HTTP_Requests_Response( $response ),
				);
			},
			10,
			2
		);

		return $requests;
	}
}
