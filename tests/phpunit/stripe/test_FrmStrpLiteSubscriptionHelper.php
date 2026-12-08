<?php

/**
 * @group stripe
 *
 * @covers FrmStrpLiteSubscriptionHelper
 */
#[\PHPUnit\Framework\Attributes\Group( 'stripe' )]
#[\PHPUnit\Framework\Attributes\CoversClass( FrmStrpLiteSubscriptionHelper::class )]
class test_FrmStrpLiteSubscriptionHelper extends FrmUnitTest {

	/**
	 * The plan ID each request to the connect server responds with.
	 *
	 * @var string
	 */
	private $plan_id_from_server = 'plan_from_server';

	/**
	 * The number of plans requested from the connect server.
	 *
	 * @var int
	 */
	private $plan_requests = 0;

	public function setUp(): void {
		parent::setUp();

		add_filter(
			'frm_strp_active_mode',
			function () {
				return 'live';
			}
		);

		foreach ( array( 'account_id', 'details_submitted' ) as $key ) {
			$option_name = $this->run_private_method( array( 'FrmStrpLiteConnectHelper', 'get_strp_connect_option_name' ), array( $key, 'live' ) );
			update_option( $option_name, 'account_id' === $key ? 'acct_live' : 1, false );
		}

		add_filter( 'pre_http_request', array( $this, 'respond_with_plan' ), 10, 2 );
	}

	public function tearDown(): void {
		remove_all_filters( 'frm_strp_active_mode' );
		remove_filter( 'pre_http_request', array( $this, 'respond_with_plan' ) );
		delete_option( 'frm_strp_saved_plans' );
		parent::tearDown();
	}

	/**
	 * A plan saved for the active mode is reused without asking Stripe again.
	 *
	 * @covers FrmStrpLiteSubscriptionHelper::get_saved_or_new_plan_id
	 */
	public function test_saved_plan_is_reused_for_the_same_mode() {
		update_option(
			'frm_strp_saved_plans',
			array(
				'live_fixture_plan' => 'plan_saved_live',
				'test_other_plan'   => 'plan_saved_test',
			),
			false
		);

		$this->assertSame( 'plan_saved_live', $this->get_saved_or_new_plan_id( 'fixture_plan' ) );
		$this->assertSame( 0, $this->plan_requests );

		// The plan saved for test mode is not used in live mode.
		$this->assertSame( 'plan_from_server', $this->get_saved_or_new_plan_id( 'other_plan' ) );
		$this->assertSame( 1, $this->plan_requests );
		$this->assertSame( 'plan_from_server', get_option( 'frm_strp_saved_plans' )['live_other_plan'] );
	}

	/**
	 * Only the newest plans are kept, so the option doesn't keep growing.
	 *
	 * @covers FrmStrpLiteSubscriptionHelper::get_saved_or_new_plan_id
	 */
	public function test_saved_plans_are_capped() {
		$max   = $this->get_private_property( 'FrmStrpLiteSubscriptionHelper', 'max_saved_plans' );
		$plans = array();

		for ( $i = 0; $i < $max; $i++ ) {
			$plans[ 'live_plan_' . $i ] = 'plan_saved_' . $i;
		}

		update_option( 'frm_strp_saved_plans', $plans, false );

		$this->get_saved_or_new_plan_id( 'newest_plan' );
		$saved = get_option( 'frm_strp_saved_plans' );

		$this->assertCount( $max, $saved );
		$this->assertArrayNotHasKey( 'live_plan_0', $saved, 'The oldest plan should be dropped.' );
		$this->assertSame( 'plan_from_server', $saved['live_newest_plan'] );
	}

	/**
	 * A saved plan that is missing in Stripe is forgotten, so the next request creates it again.
	 *
	 * @covers FrmStrpLiteSubscriptionHelper::forget_saved_plan
	 */
	public function test_forget_saved_plan() {
		update_option(
			'frm_strp_saved_plans',
			array(
				'live_fixture_plan' => 'plan_missing',
				'live_other_plan'   => 'plan_kept',
			),
			false
		);

		$this->run_private_method( array( 'FrmStrpLiteSubscriptionHelper', 'forget_saved_plan' ), array( 'plan_missing' ) );

		$this->assertSame( array( 'live_other_plan' => 'plan_kept' ), get_option( 'frm_strp_saved_plans' ) );
	}

	/**
	 * @param false|array $preempt
	 * @param array       $args
	 *
	 * @return array|false
	 */
	public function respond_with_plan( $preempt, $args ) {
		if ( ! isset( $args['body']['frm_strp_connect_action'] ) || 'maybe_create_plan' !== $args['body']['frm_strp_connect_action'] ) {
			return $preempt;
		}

		++$this->plan_requests;

		$response              = new WpOrg\Requests\Response();
		$response->status_code = 200;
		$response->body        = wp_json_encode(
			array(
				'success' => true,
				'data'    => array( 'plan_id' => $this->plan_id_from_server ),
			)
		);

		return array(
			'http_response' => new WP_HTTP_Requests_Response( $response ),
		);
	}

	/**
	 * @param string $plan_id
	 *
	 * @return false|string
	 */
	private function get_saved_or_new_plan_id( $plan_id ) {
		$plan_opts = array(
			'id'       => $plan_id,
			'amount'   => 1000,
			'currency' => 'usd',
			'interval' => 'month',
		);

		return $this->run_private_method( array( 'FrmStrpLiteSubscriptionHelper', 'get_saved_or_new_plan_id' ), array( $plan_opts ) );
	}
}
