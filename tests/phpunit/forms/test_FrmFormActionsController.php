<?php

/**
 * @group forms
 *
 * @covers FrmFormActionsController
 */
#[\PHPUnit\Framework\Attributes\Group( 'forms' )]
#[\PHPUnit\Framework\Attributes\CoversClass( FrmFormActionsController::class )]
class test_FrmFormActionsController extends FrmUnitTest {

	/**
	 * Make sure the form action post type exists
	 *
	 * @todo check for taxonomies and other settings
	 * @todo create an action and get_post and check for expected values $this->factory->post->create
	 */
	public function test_register_post_types() {
		$action_post_type = FrmFormActionsController::$action_post_type;
		$this->assertContains( $action_post_type, get_post_types(), 'The ' . $action_post_type . ' is missing' );
	}

	public function test_limit_warning_tags_the_doc_link_and_drops_the_raw_url_as_anchor_text() {
		$form_id      = $this->factory->form->create();
		$form_actions = array_fill( 0, 99, null );

		ob_start();
		$this->run_private_method( array( 'FrmFormActionsController', 'maybe_show_limit_warning' ), array( $form_id, $form_actions ) );
		$output = ob_get_clean();

		$this->assertStringContainsString( 'utm_source=', $output );
		$this->assertStringContainsString( 'utm_campaign=form-action-limit', $output );
		$this->assertStringContainsString(
			'>' . esc_html__( 'Increase Limit of Form Actions', 'formidable' ) . '<',
			$output,
			'The visible anchor text should be the translated title, not the raw URL'
		);
	}

	/**
	 * Installed actions show as their own link, never also as a locked upgrade card.
	 *
	 * @return void
	 */
	public function test_email_settings_skips_upgrade_cards_for_installed_actions() {
		$this->set_current_user_to_1();
		$form_id = $this->factory->form->create();

		$set_groups = static function () {
			return array(
				'crm'  => array(
					'name'    => 'CRM',
					'actions' => array( 'email', 'frm_test_locked_in_crm' ),
				),
				'misc' => array(
					'name'    => 'Misc',
					'actions' => array( 'email', 'frm_test_locked_in_group' ),
				),
			);
		};
		add_filter( 'frm_action_groups', $set_groups );

		ob_start();
		FrmFormActionsController::email_settings( array( 'id' => $form_id ) );
		$output = ob_get_clean();

		remove_filter( 'frm_action_groups', $set_groups );

		$this->assertStringContainsString( 'data-actiontype="frm_test_locked_in_crm"', $output );
		$this->assertStringContainsString( 'data-actiontype="frm_test_locked_in_group"', $output );
		$this->assertSame( 2, substr_count( $output, 'data-actiontype="email"' ), 'The installed email action should render once per group, as its own link only.' );
		$this->assertStringNotContainsString( 'data-medium="settings-email"', $output, 'An installed action should not also get a locked upgrade card.' );
	}

	/**
	 * Every registered action lands in exactly one catalog group, so no card shows twice
	 * in All Actions and no action is left without a card.
	 *
	 * @return void
	 */
	public function test_every_registered_action_is_in_exactly_one_group() {
		$action_controls = FrmFormActionsController::get_form_actions();
		$groups          = FrmFormActionsController::form_action_groups();
		$args            = array( $action_controls, &$groups );
		$this->run_private_method( array( 'FrmFormActionsController', 'maybe_add_action_to_group' ), $args );

		$counts = array();

		foreach ( $groups as $group ) {
			$group_actions = $group['actions'] ?? array();

			foreach ( $group['sections'] ?? array() as $section ) {
				$group_actions = array_merge( $group_actions, $section['actions'] ?? array() );
			}

			foreach ( $group_actions as $action_id ) {
				$counts[ $action_id ] = ( $counts[ $action_id ] ?? 0 ) + 1;
			}
		}

		$this->assertNotEmpty( $action_controls );

		foreach ( array_keys( $action_controls ) as $action_id ) {
			$this->assertSame( 1, $counts[ $action_id ] ?? 0, 'The ' . $action_id . ' action should be in exactly one group.' );
		}
	}

	/**
	 * The payment setup prompt shows only when no payment gateway can take payments yet.
	 *
	 * @return void
	 */
	public function test_payment_setup_prompt_shows_only_without_a_gateway() {
		$form_id = $this->factory->form->create();
		$user    = new WP_User( $this->factory->user->create( array( 'role' => 'administrator' ) ) );
		$user->add_cap( 'frm_change_settings' );
		wp_set_current_user( $user->ID );
		$this->assertTrue( current_user_can( 'frm_change_settings' ) );

		$this->assertStringContainsString( 'frm-payment-setup', $this->get_email_settings_output( $form_id ), 'The prompt should show when no gateway is set up.' );

		$connected_options = array(
			'stripe' => $this->run_private_method( array( 'FrmStrpLiteConnectHelper', 'get_stripe_details_submitted_option_name' ), array( 'test' ) ),
			'square' => $this->run_private_method( array( 'FrmSquareLiteConnectHelper', 'get_merchant_id_option_name' ), array( 'live' ) ),
			'paypal' => $this->run_private_method( array( 'FrmPayPalLiteConnectHelper', 'get_merchant_id_option_name' ), array( 'test' ) ),
		);

		foreach ( $connected_options as $gateway => $option_name ) {
			update_option( $option_name, 'frm_test_connected', false );
			$output = $this->get_email_settings_output( $form_id );
			delete_option( $option_name );

			$this->assertStringNotContainsString( 'frm-payment-setup', $output, 'The prompt should be hidden once ' . $gateway . ' is connected.' );
		}

		$add_gateway = static function ( $gateways ) {
			$gateways['authnet_aim'] = array(
				'label' => 'Authorize.net',
			);
			return $gateways;
		};
		add_filter( 'frm_payment_gateways', $add_gateway );
		$output = $this->get_email_settings_output( $form_id );
		remove_filter( 'frm_payment_gateways', $add_gateway );

		$this->assertStringNotContainsString( 'frm-payment-setup', $output, 'The prompt should be hidden when a gateway add-on is active.' );
		$this->assertStringContainsString( 'frm-payment-setup', $this->get_email_settings_output( $form_id ), 'The prompt should come back once the gateway is gone.' );

		$is_setup = $this->run_private_method(
			array( 'FrmFormActionsController', 'payment_gateway_is_setup' ),
			array( array( 'paypal-legacy' => new stdClass() ) )
		);
		$this->assertTrue( $is_setup, 'The legacy PayPal add-on should count as a payment gateway.' );
	}

	/**
	 * The payment setup prompt links to Global Settings, so it is hidden from users who cannot change settings.
	 *
	 * @return void
	 */
	public function test_payment_setup_prompt_is_hidden_without_settings_capability() {
		$form_id = $this->factory->form->create();
		wp_set_current_user( $this->factory->user->create( array( 'role' => 'editor' ) ) );
		$this->assertFalse( current_user_can( 'frm_change_settings' ) );

		$this->assertStringNotContainsString( 'frm-payment-setup', $this->get_email_settings_output( $form_id ) );
	}

	/**
	 * @param int $form_id The form to render the action settings for.
	 *
	 * @return string
	 */
	private function get_email_settings_output( $form_id ) {
		ob_start();
		FrmFormActionsController::email_settings( array( 'id' => $form_id ) );
		return (string) ob_get_clean();
	}
}
