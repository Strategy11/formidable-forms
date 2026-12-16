<?php

/**
 * @group stripe
 *
 * @covers FrmTransLitePayment
 */
#[\PHPUnit\Framework\Attributes\Group( 'stripe' )]
#[\PHPUnit\Framework\Attributes\CoversClass( FrmTransLitePayment::class )]
class test_FrmTransLitePayment extends FrmUnitTest {

	public function setUp(): void {
		parent::setUp();
		( new FrmTransLiteDb() )->upgrade();
	}

	public function tearDown(): void {
		remove_all_actions( 'frm_after_create_payment' );
		parent::tearDown();
	}

	/**
	 * @covers FrmTransLitePayment::create
	 */
	public function test_create_fires_after_create_payment() {
		$calls = array();
		add_action(
			'frm_after_create_payment',
			function ( $payment_id, $values ) use ( &$calls ) {
				$calls[] = compact( 'payment_id', 'values' );
			},
			10,
			2
		);

		$values     = $this->get_payment_values();
		$payment_id = ( new FrmTransLitePayment() )->create( $values );

		$this->assertGreaterThan( 0, $payment_id );
		$this->assertCount( 1, $calls );
		$this->assertSame( $payment_id, $calls[0]['payment_id'] );
		$this->assertSame( $values, $calls[0]['values'], 'The values passed to create() should be passed to the hook unchanged.' );
	}

	/**
	 * @covers FrmTransLitePayment::create
	 */
	public function test_create_does_not_fire_after_failed_insert() {
		$fired = false;
		add_action(
			'frm_after_create_payment',
			function () use ( &$fired ) {
				$fired = true;
			}
		);

		// An empty query makes wpdb skip the insert and reset insert_id to 0.
		$block_payment_insert = function ( $query ) {
			return str_starts_with( $query, 'INSERT INTO' ) && str_contains( $query, 'frm_payments' ) ? '' : $query;
		};
		add_filter( 'query', $block_payment_insert );
		$payment_id = ( new FrmTransLitePayment() )->create( $this->get_payment_values() );
		remove_filter( 'query', $block_payment_insert );

		$this->assertSame( 0, $payment_id );
		$this->assertFalse( $fired, 'The hook should not fire when no payment was stored.' );
	}

	/**
	 * A retry can reuse an intent, so more than one row can hold the same receipt id, often created in
	 * the same second. The newest row is the attempt that matters.
	 *
	 * @covers FrmTransLiteDb::get_one_by
	 */
	public function test_get_one_by_returns_the_newest_row_created_in_the_same_second() {
		global $wpdb;

		$model  = new FrmTransLitePayment();
		$first  = $model->create( $this->get_payment_values() );
		$second = $model->create( $this->get_payment_values() );

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
		$wpdb->query( $wpdb->prepare( 'UPDATE %i SET created_at = %s WHERE id IN (%d, %d)', $wpdb->prefix . 'frm_payments', '2026-01-01 10:00:00', $first, $second ) );

		$this->assertSame( $second, (int) $model->get_one_by( 'pi_test' )->id );
	}

	/**
	 * A gateway event only matches a row for the same gateway, ID column and environment.
	 *
	 * @covers FrmTransLiteDb::get_gateway_record
	 */
	public function test_get_gateway_record_matches_gateway_id_and_environment() {
		$model = new FrmTransLitePayment();
		$live  = $model->create(
			array(
				'receipt_id' => 'gw_live',
				'sub_id'     => 'gw_sub',
				'item_id'    => 1,
				'paysys'     => 'square',
				'test'       => 0,
			)
		);
		$test  = $model->create(
			array(
				'receipt_id' => 'gw_test',
				'sub_id'     => 'gw_sub',
				'paysys'     => 'square',
				'test'       => 1,
			)
		);

		$this->assertSame( $live, (int) $model->get_gateway_record( 'gw_live', 'receipt_id', 'square', 'live' )->id );
		$this->assertSame( $test, (int) $model->get_gateway_record( 'gw_test', 'receipt_id', 'square', 'test' )->id );
		$this->assertSame( $live, (int) $model->get_gateway_record( 'gw_sub', 'sub_id', 'square', 'live' )->id );
		$this->assertSame( $test, (int) $model->get_gateway_record( 'gw_sub', 'sub_id', 'square', 'test' )->id );
		$this->assertNull( $model->get_gateway_record( 'gw_live', 'receipt_id', 'square', 'test' ), 'A live row must not match a test event.' );
		$this->assertNull( $model->get_gateway_record( 'gw_test', 'receipt_id', 'square', 'live' ), 'A test row must not match a live event.' );
		$this->assertNull( $model->get_gateway_record( 'gw_live', 'receipt_id', 'paypal', 'live' ), 'A row for another gateway must not match.' );
		$this->assertNull( $model->get_gateway_record( 'gw_live', 'sub_id', 'square', 'live' ), 'The ID must match the requested column.' );
		$this->assertNull( $model->get_gateway_record( '1', 'item_id', 'square', 'live' ), 'Only receipt_id and sub_id can be matched.' );
		$this->assertNull( $model->get_gateway_record( '', 'receipt_id', 'square', 'live' ) );
	}

	/**
	 * @return array
	 */
	private function get_payment_values() {
		return array(
			'receipt_id' => 'pi_test',
			'item_id'    => 1,
			'action_id'  => 1,
			'amount'     => '10.00',
			'status'     => 'complete',
			'paysys'     => 'stripe',
			'test'       => 1,
		);
	}
}
