<?php

/**
 * @group square
 *
 * @covers FrmSquareLiteEventsController
 * @covers FrmSquareLiteConnectHelper::get_event_queue
 * @covers FrmSquareLiteConnectHelper::set_last_processed_event_id
 */
#[\PHPUnit\Framework\Attributes\Group( 'square' )]
#[\PHPUnit\Framework\Attributes\CoversClass( FrmSquareLiteEventsController::class )]
class test_FrmSquareLiteEventsController extends FrmConnectServerUnitTest {

	/**
	 * @var string
	 */
	protected $gateway = 'square';

	/**
	 * How many times the local payment complete action ran.
	 *
	 * @var int
	 */
	private $completed_count = 0;

	public function setUp(): void {
		parent::setUp();
		$this->completed_count = 0;
		add_action( 'frm_payment_status_complete', array( $this, 'count_completed' ) );
	}

	public function tearDown(): void {
		remove_action( 'frm_payment_status_complete', array( $this, 'count_completed' ) );
		parent::tearDown();
	}

	/**
	 * @return void
	 */
	public function count_completed() {
		++$this->completed_count;
	}

	/**
	 * A payment that only exists in test mode must not be completed by a live event,
	 * and the live event must stay on the queue for the site that owns it.
	 */
	public function test_event_for_other_environment_is_not_handled_or_acknowledged() {
		$this->connect_modes( array( 'live' ) );
		$payment_id = $this->create_payment( 'sq_pay_test_only', 1 );
		$this->queue_events( array( 'evt_other' ) );
		$this->responses['get_event'] = $this->get_payment_updated_event( 'sq_pay_test_only' );

		$this->poll();

		$this->assertSame( 'pending', ( new FrmTransLitePayment() )->get_one( $payment_id )->status );
		$this->assertSame( 0, $this->completed_count );
		$this->assertCount( 0, $this->get_requests_for( 'process_event' ), 'An event this site does not own must not be acknowledged.' );
		$this->assertArrayHasKey( 'live_evt_other', $this->get_skip_list() );
	}

	/**
	 * When the acknowledgement fails, the next poll retries only the acknowledgement.
	 */
	public function test_failed_acknowledgement_is_retried_without_repeating_local_actions() {
		$this->connect_modes( array( 'live' ) );
		$payment_id = $this->create_payment( 'sq_pay_live', 0 );
		$this->queue_events( array( 'evt_owned' ) );
		$this->responses['get_event']     = $this->get_payment_updated_event( 'sq_pay_live' );
		$this->responses['process_event'] = false;

		$this->poll();

		$frm_payment = new FrmTransLitePayment();
		$this->assertSame( 'complete', $frm_payment->get_one( $payment_id )->status );
		$this->assertSame( 1, $this->completed_count );
		$this->assertCount( 1, $this->get_requests_for( 'process_event' ) );
		$this->assertArrayNotHasKey( 'live_evt_owned', $this->get_skip_list() );
		$this->assertArrayHasKey( 'pending_ack_live_evt_owned', $this->get_skip_list() );
		$this->assertFalse( get_option( 'frm_square_connect_last_processed_event_id_live' ), 'The cursor must not pass an event that was not acknowledged.' );

		// Reset the status so a second run of the local action would be visible.
		$frm_payment->update( $payment_id, array( 'status' => 'pending' ) );
		delete_transient( 'frm_square_last_process_live_evt_owned' );
		$this->responses['process_event'] = array();
		$this->requests                   = array();

		$this->poll();

		$this->assertSame( 'pending', $frm_payment->get_one( $payment_id )->status, 'The payment action must not run again.' );
		$this->assertSame( 1, $this->completed_count );
		$this->assertCount( 0, $this->get_requests_for( 'get_event' ) );
		$process_requests = $this->get_requests_for( 'process_event' );
		$this->assertCount( 1, $process_requests );
		$this->assertSame( 'evt_owned', $process_requests[0]['event_id'] );
		$this->assertArrayHasKey( 'live_evt_owned', $this->get_skip_list() );
		$this->assertArrayNotHasKey( 'pending_ack_live_evt_owned', $this->get_skip_list(), 'The pending acknowledgement must be cleared once it succeeds.' );
		$this->assertSame( 'evt_owned', get_option( 'frm_square_connect_last_processed_event_id_live' ) );
	}

	/**
	 * When the acknowledgement fails and the transients are lost (for example an object cache flush),
	 * the next poll still retries only the acknowledgement.
	 */
	public function test_pending_acknowledgement_survives_lost_transients() {
		$this->connect_modes( array( 'live' ) );
		$payment_id = $this->create_payment( 'sq_pay_live', 0 );
		$this->queue_events( array( 'evt_owned' ) );
		$this->responses['get_event']     = $this->get_payment_updated_event( 'sq_pay_live' );
		$this->responses['process_event'] = false;

		$this->poll();

		$frm_payment = new FrmTransLitePayment();
		$this->assertSame( 1, $this->completed_count );
		$frm_payment->update( $payment_id, array( 'status' => 'pending' ) );

		// Simulate an object cache flush that drops every transient the first poll set.
		delete_transient( 'frm_square_last_process_live_evt_owned' );
		delete_transient( 'frm_square_pending_ack_live_evt_owned' );
		$this->responses['process_event'] = array();
		$this->requests                   = array();

		$this->poll();

		$this->assertSame( 'pending', $frm_payment->get_one( $payment_id )->status, 'The payment action must not run again.' );
		$this->assertSame( 1, $this->completed_count );
		$this->assertCount( 0, $this->get_requests_for( 'get_event' ) );
		$this->assertCount( 1, $this->get_requests_for( 'process_event' ) );
		$this->assertArrayHasKey( 'live_evt_owned', $this->get_skip_list() );
	}

	/**
	 * The cursor advances through consecutive completed events and stops before the first one that
	 * did not complete. Events from the other environment and legacy skip entries count as completed.
	 */
	public function test_cursor_stops_at_first_incomplete_event() {
		$this->connect_modes( array( 'live' ) );
		update_option( 'frm_square_connect_last_processed_event_id_live', 'evt_previous', false );
		update_option( FrmSquareLiteEventsController::$events_to_skip_option_name, array( 'evt_legacy' ), false );
		$this->queue_events( array( 'evt_unowned', 'evt_test_mode', 'evt_legacy', 'evt_fails', 'evt_after' ), array( 'evt_test_mode' ) );
		$this->responses['get_event'] = function ( $body ) {
			return 'evt_fails' === $body['event_id'] ? false : $this->get_payment_updated_event( 'sq_pay_unknown' );
		};

		$this->poll();

		$queue_requests = $this->get_requests_for( 'get_unprocessed_event_ids' );
		$this->assertSame( 'evt_previous', $queue_requests[0]['last_processed_event_id'] );
		$this->assertSame( 'live', $queue_requests[0]['frm_square_api_mode'] );
		$fetched = wp_list_pluck( $this->get_requests_for( 'get_event' ), 'event_id' );
		$this->assertSame( array( 'evt_unowned', 'evt_fails', 'evt_after' ), $fetched );
		$this->assertSame( 'evt_legacy', get_option( 'frm_square_connect_last_processed_event_id_live' ) );
	}

	/**
	 * Skip entries are kept until the Connect server can no longer return the event,
	 * however many there are, so an unacknowledged event is never fetched again.
	 */
	public function test_skip_list_only_drops_events_older_than_the_connect_window() {
		$this->connect_modes( array( 'live' ) );
		$skip = array( 'live_evt_expired' => time() - 6 * DAY_IN_SECONDS );

		for ( $i = 0; $i < 1100; $i++ ) {
			$skip[ 'live_evt_recent_' . $i ] = time() - DAY_IN_SECONDS;
		}

		update_option( FrmSquareLiteEventsController::$events_to_skip_option_name, $skip, false );
		$this->queue_events( array( 'evt_recent_0', 'evt_new' ) );
		$this->responses['get_event'] = $this->get_payment_updated_event( 'sq_pay_unknown' );

		$this->poll();

		$skip_list = $this->get_skip_list();
		$this->assertSame( array( 'evt_new' ), wp_list_pluck( $this->get_requests_for( 'get_event' ), 'event_id' ) );
		$this->assertArrayHasKey( 'live_evt_recent_0', $skip_list, 'The oldest pending event must not be evicted by size.' );
		$this->assertArrayHasKey( 'live_evt_new', $skip_list );
		$this->assertArrayNotHasKey( 'live_evt_expired', $skip_list );
		$this->assertCount( 1101, $skip_list );
	}

	/**
	 * @param string[] $event_ids      The queued events.
	 * @param string[] $test_event_ids The queued events that belong to test mode.
	 *
	 * @return void
	 */
	private function queue_events( $event_ids, $test_event_ids = array() ) {
		$this->responses['get_unprocessed_event_ids'] = array(
			'event_ids'      => $event_ids,
			'events_by_mode' => array(
				'live'    => array_values( array_diff( $event_ids, $test_event_ids ) ),
				'test'    => $test_event_ids,
				'unknown' => array(),
			),
		);
	}

	/**
	 * @param string $payment_id The Square payment ID.
	 *
	 * @return array
	 */
	private function get_payment_updated_event( $payment_id ) {
		return array(
			'event' => array(
				'type' => 'payment.updated',
				'data' => array(
					'id'     => $payment_id,
					'object' => array(
						'payment' => array( 'status' => 'COMPLETED' ),
					),
				),
			),
		);
	}

	/**
	 * @return void
	 */
	private function poll() {
		$this->run_private_method( array( new FrmSquareLiteEventsController(), 'poll_connect_events' ) );
	}

	/**
	 * @return array
	 */
	private function get_skip_list() {
		return (array) get_option( FrmSquareLiteEventsController::$events_to_skip_option_name );
	}
}
