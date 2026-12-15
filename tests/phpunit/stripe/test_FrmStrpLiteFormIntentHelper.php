<?php

/**
 * A form shares one intent per intent type between its Stripe actions, so something has to decide
 * which action is paying and whether an intent coming back from the browser belongs to the action
 * that is running.
 *
 * @group stripe
 */
#[\PHPUnit\Framework\Attributes\Group( 'stripe' )]
class test_FrmStrpLiteFormIntentHelper extends FrmUnitTest {

	/**
	 * @var int Incremented so each action in a test gets a higher id than the last.
	 */
	private $action_order = 0;

	/**
	 * Build a payment action with the settings a test cares about.
	 *
	 * @param array $post_content The action settings to override.
	 *
	 * @return WP_Post
	 */
	private function make_action( $post_content = array() ) {
		++$this->action_order;

		$action               = $this->factory->post->create_and_get(
			array(
				'post_title'   => 'Collect a Payment',
				'post_excerpt' => 'payment',
				'menu_order'   => $this->action_order,
			)
		);
		$action->post_content = array_merge(
			array(
				'type'     => 'single',
				'amount'   => '10',
				'currency' => 'usd',
			),
			$post_content
		);

		return $action;
	}

	/**
	 * Build the conditional logic for an action, matching how the form settings store it.
	 *
	 * @param int|string $field_id The field the condition reads.
	 * @param string     $value    The value the condition compares against.
	 *
	 * @return array
	 */
	private function make_conditions( $field_id, $value ) {
		return array(
			'send_stop' => 'send',
			'any_all'   => 'any',
			array(
				'hide_field'      => (string) $field_id,
				'hide_field_cond' => '==',
				'hide_opt'        => $value,
			),
		);
	}

	/**
	 * Build the false entry conditional logic is evaluated against.
	 *
	 * @param array $metas Field id => value.
	 *
	 * @return stdClass
	 */
	private function make_false_entry( $metas ) {
		$entry           = new stdClass();
		$entry->id       = 0;
		$entry->post_id  = 0;
		$entry->item_key = '';
		$entry->form_id  = 7;
		$entry->metas    = $metas;

		return $entry;
	}

	/**
	 * Skip a test that needs Pro to evaluate conditional logic.
	 *
	 * @return void
	 */
	private function require_pro_conditional_logic() {
		if ( ! is_callable( 'FrmProFormActionsController::action_conditions_met' ) ) {
			$this->markTestSkipped( 'Action conditional logic is evaluated by Pro.' );
		}
	}

	/**
	 * A one time and a recurring action can't share an intent, so the form gets one of each.
	 */
	public function test_group_actions_by_intent_type_keeps_recurring_actions_apart() {
		$one_time  = $this->make_action();
		$recurring = $this->make_action( array( 'type' => 'recurring' ) );
		$second    = $this->make_action();
		$groups    = FrmStrpLiteFormIntentHelper::group_actions_by_intent_type( array( $one_time, $recurring, $second ) );

		$this->assertSame( array( $one_time->ID, $second->ID ), wp_list_pluck( $groups[ FrmStrpLiteFormIntentHelper::PAYMENT_TYPE ], 'ID' ) );
		$this->assertSame( array( $recurring->ID ), wp_list_pluck( $groups[ FrmStrpLiteFormIntentHelper::SETUP_TYPE ], 'ID' ) );
		$this->assertArrayNotHasKey( FrmStrpLiteFormIntentHelper::SETUP_TYPE, FrmStrpLiteFormIntentHelper::group_actions_by_intent_type( array( $one_time ) ) );
	}

	/**
	 * Without conditional logic, the first action is the one paying.
	 */
	public function test_get_active_action_uses_the_first_action_without_conditions() {
		$first  = $this->make_action();
		$second = $this->make_action();

		$this->assertSame( $first->ID, FrmStrpLiteFormIntentHelper::get_active_action( array( $first, $second ), $this->make_false_entry( array() ) )->ID );
		$this->assertFalse( FrmStrpLiteFormIntentHelper::get_active_action( array(), $this->make_false_entry( array() ) ) );
	}

	/**
	 * Choosing the one time option must select the payment intent, even when the recurring action
	 * is listed first. This is the form from https://github.com/Strategy11/formidable-pro/issues/6898.
	 */
	public function test_get_active_action_picks_across_both_intent_types() {
		$this->require_pro_conditional_logic();

		$recurring      = $this->make_action(
			array(
				'type'       => 'recurring',
				'amount'     => '12',
				'conditions' => $this->make_conditions( 25, 'Monthly' ),
			)
		);
		$one_time       = $this->make_action(
			array(
				'amount'     => '5',
				'conditions' => $this->make_conditions( 25, 'One-time' ),
			)
		);
		$actions        = array( $recurring, $one_time );
		$chose_one_time = FrmStrpLiteFormIntentHelper::get_active_action( $actions, $this->make_false_entry( array( 25 => 'One-time' ) ) );
		$this->assertSame( $one_time->ID, $chose_one_time->ID );
		$this->assertSame( FrmStrpLiteFormIntentHelper::PAYMENT_TYPE, FrmStrpLiteFormIntentHelper::get_intent_type( $chose_one_time ) );

		$chose_monthly = FrmStrpLiteFormIntentHelper::get_active_action( $actions, $this->make_false_entry( array( 25 => 'Monthly' ) ) );
		$this->assertSame( $recurring->ID, $chose_monthly->ID );
		$this->assertSame( FrmStrpLiteFormIntentHelper::SETUP_TYPE, FrmStrpLiteFormIntentHelper::get_intent_type( $chose_monthly ) );
	}

	/**
	 * When no action's logic passes, the first is used so the intent keeps a usable amount.
	 */
	public function test_get_active_action_falls_back_to_the_first_action_when_none_pass() {
		$this->require_pro_conditional_logic();

		$first  = $this->make_action( array( 'conditions' => $this->make_conditions( 25, 'First' ) ) );
		$second = $this->make_action( array( 'conditions' => $this->make_conditions( 25, 'Second' ) ) );

		$this->assertSame( $second->ID, FrmStrpLiteFormIntentHelper::get_active_action( array( $first, $second ), $this->make_false_entry( array( 25 => 'Second' ) ) )->ID );
		$this->assertSame( $first->ID, FrmStrpLiteFormIntentHelper::get_active_action( array( $first, $second ), $this->make_false_entry( array( 25 => 'Neither' ) ) )->ID );
	}

	/**
	 * An intent shared by several actions matches each of them, and no unrelated action.
	 */
	public function test_intent_matches_action_reads_shared_and_single_action_metadata() {
		$first     = $this->make_action();
		$second    = $this->make_action();
		$unrelated = $this->make_action();
		$metadata  = FrmStrpLiteFormIntentHelper::prepare_intent_metadata( 7, $first, array( $first, $second ) );
		$shared    = (object) array( 'metadata' => (object) $metadata );
		$single    = (object) array( 'metadata' => (object) array( 'action' => $first->ID ) );

		$this->assertSame( $first->ID . ',' . $second->ID, $metadata['actions'] );
		$this->assertSame( 7, $metadata['form'] );
		$this->assertTrue( FrmStrpLiteFormIntentHelper::intent_matches_action( $shared, $first ) );
		$this->assertTrue( FrmStrpLiteFormIntentHelper::intent_matches_action( $shared, $second ) );
		$this->assertFalse( FrmStrpLiteFormIntentHelper::intent_matches_action( $shared, $unrelated ) );
		$this->assertTrue( FrmStrpLiteFormIntentHelper::intent_matches_action( $single, $first ) );
		$this->assertFalse( FrmStrpLiteFormIntentHelper::intent_matches_action( $single, $second ) );
		$this->assertTrue( FrmStrpLiteFormIntentHelper::intent_matches_action( (object) array(), $second ), 'A setup intent carries no metadata to check.' );
	}

	/**
	 * Only the condition rows name fields, not the group settings.
	 */
	public function test_get_logic_field_ids_reads_only_the_condition_rows() {
		$conditions      = $this->make_conditions( 25, 'One-time' );
		$conditions[]    = array(
			'hide_field' => 'plan_key',
			'hide_opt'   => 'x',
		);
		$conditions[]    = array(
			'hide_field' => '25',
			'hide_opt'   => 'y',
		);
		$with_conditions = $this->make_action( array( 'conditions' => $conditions ) );

		$this->assertSame( array( '25', 'plan_key' ), FrmStrpLiteFormIntentHelper::get_logic_field_ids( $with_conditions ) );
		$this->assertSame( array(), FrmStrpLiteFormIntentHelper::get_logic_field_ids( $this->make_action() ) );
	}

	/**
	 * The posted secret is matched to the action by intent type.
	 */
	public function test_find_posted_client_secret_picks_the_intent_the_action_needs() {
		$secrets = array( 'seti_1_secret_a', array( 'pi_1_secret_b' ) );

		$this->assertSame( 'pi_1_secret_b', FrmStrpLiteFormIntentHelper::find_posted_client_secret( $secrets, $this->make_action() ) );
		$this->assertSame( 'seti_1_secret_a', FrmStrpLiteFormIntentHelper::find_posted_client_secret( $secrets, $this->make_action( array( 'type' => 'recurring' ) ) ) );
		$this->assertFalse( FrmStrpLiteFormIntentHelper::find_posted_client_secret( array( 'pi_1_secret_b' ), $this->make_action( array( 'type' => 'recurring' ) ) ) );
	}
}
