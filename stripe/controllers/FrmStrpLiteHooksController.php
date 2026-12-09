<?php
if ( ! defined( 'ABSPATH' ) ) {
	die( 'You are not allowed to call this page directly.' );
}

class FrmStrpLiteHooksController {

	/**
	 * @return void
	 */
	public static function load_hooks() {
		// Gateway fields are hidden from the entries list whether or not the Stripe add on is active.
		add_filter( 'frm_fields_in_entries_list_table', 'FrmStrpLiteHooksController::remove_gateway_fields_from_entries_list' );

		if ( class_exists( 'FrmStrpHooksController', false ) ) {
			// Exit early, let the Stripe add on handle everything.
			return;
		}

		// Actions.
		add_action( 'frm_entry_form', 'FrmStrpLiteAuth::add_hidden_token_field' );
		add_action( 'frm_enqueue_form_scripts', 'FrmStrpLiteActionsController::maybe_load_scripts' );

		// Only hook this up on requests it can act on. Registering it unconditionally made
		// WordPress autoload FrmStrpLiteConnectHelper on every front end page view.
		if ( self::request_may_be_for_stripe_connect() ) {
			add_action( 'init', 'FrmStrpLiteConnectHelper::check_for_stripe_connect_webhooks' );
		}

		// A reconnect may be to a different Stripe account, so the last processed event no longer applies.
		add_action( 'frm_disconnected_gateway', 'FrmStrpLiteConnectHelper::forget_last_processed_event_id', 10, 2 );

		// Filters.
		add_filter( 'frm_saved_errors', 'FrmStrpLiteAppController::maybe_add_payment_error', 10, 2 );
		add_filter( 'frm_filter_final_form', 'FrmStrpLiteAuth::maybe_show_message' );
		add_filter( 'frm_setup_edit_entry_vars', 'FrmStrpLiteAppController::maybe_delete_pay_entry', 20, 2 );

		add_filter( 'frm_pro_show_card_callback', 'FrmStrpLiteActionsController::maybe_show_card', 10, 2 );
		add_filter( 'frm_trans_settings_for_js', 'FrmStrpLiteActionsController::add_logic_fields_to_js_vars', 10, 2 );

		add_filter( 'frm_payment_gateways', 'FrmStrpLiteAppController::add_gateway' );
		add_filter( 'frm_validate_credit_card_field_entry', 'FrmStrpLiteActionsController::remove_cc_validation', 20, 3 );

		// Stripe link.
		add_filter( 'frm_form_object', 'FrmStrpLiteLinkController::force_ajax_submit_for_stripe_link' );
		add_action( 'frm_form_classes', 'FrmStrpLiteLinkController::add_form_classes' );
	}

	/**
	 * Hide gateway fields from the entries list.
	 *
	 * @since 7.2
	 *
	 * @param array $form_cols The field objects shown as entries list columns.
	 *
	 * @return array
	 */
	public static function remove_gateway_fields_from_entries_list( $form_cols ) {
		return array_filter(
			$form_cols,
			/**
			 * @param stdClass $form_col
			 *
			 * @return bool
			 */
			function ( $form_col ) {
				return 'gateway' !== $form_col->type;
			}
		);
	}

	/**
	 * Could this request be a Stripe Connect return trip or one of the Connect AJAX actions?
	 *
	 * Used to keep FrmStrpLiteConnectHelper out of ordinary page views. The helper still runs
	 * its own narrower checks, this only decides whether it is worth loading at all.
	 *
	 * @since 7.0
	 * @since 7.2 This is public so the Stripe add on can use the same check.
	 *
	 * @return bool
	 */
	public static function request_may_be_for_stripe_connect() {
		// These two query arguments are also checked in FrmStrpLiteConnectHelper, by
		// user_landed_on_the_return_url and user_landed_on_the_oauth_return_url.
		// phpcs:disable WordPress.Security.NonceVerification.Recommended
		return wp_doing_ajax() || isset( $_GET['frm_stripe_connect_return'] ) || isset( $_GET['frm_stripe_connect_return_oauth'] );
		// phpcs:enable WordPress.Security.NonceVerification.Recommended
	}

	/**
	 * @return void
	 */
	public static function load_admin_hooks() {
		if ( defined( 'DOING_AJAX' ) ) {
			// The Stripe Connect server calls this while connecting an account. The Stripe add on
			// connects through Lite too, so it is registered whether or not the add on is active.
			add_action( 'wp_ajax_nopriv_frm_strp_lite_verify', 'FrmStrpLiteConnectHelper::verify' );
		}

		if ( class_exists( 'FrmStrpHooksController', false ) ) {
			// Exit early, let the Stripe add on handle everything.
			return;
		}

		// Actions.
		add_action( 'frm_after_uninstall', 'FrmStrpLiteAppController::uninstall' );
		add_filter( 'frm_add_settings_section', 'FrmStrpLiteSettingsController::add_settings_section' );
		add_action( 'frm_update_settings', 'FrmStrpLiteSettingsController::process_form' );

		// Filters.
		add_filter( 'frm_pay_action_defaults', 'FrmStrpLiteActionsController::add_action_defaults' );
		add_filter( 'frm_before_save_payment_action', 'FrmStrpLiteActionsController::before_save_settings', 10, 2 );
		add_filter( 'frm_pay_stripe_receipt', 'FrmStrpLitePaymentsController::get_receipt_link' );
		add_filter( 'frm_sub_stripe_receipt', 'FrmStrpLitePaymentsController::get_receipt_link' );

		if ( defined( 'DOING_AJAX' ) ) {
			self::load_ajax_hooks();
		}
	}

	/**
	 * @return void
	 */
	private static function load_ajax_hooks() {
		$frm_strp_events_controller = new FrmStrpLiteEventsController();
		add_action( 'wp_ajax_nopriv_frm_failed_payment', 'FrmStrpLiteAuth::check_payment_status' );
		add_action( 'wp_ajax_frm_failed_payment', 'FrmStrpLiteAuth::check_payment_status' );
		add_action( 'wp_ajax_nopriv_frm_strp_process_events', array( &$frm_strp_events_controller, 'process_connect_events' ) );
		add_action( 'wp_ajax_frm_strp_process_events', array( &$frm_strp_events_controller, 'process_connect_events' ) );
		add_action( 'wp_ajax_nopriv_frm_strp_amount', 'FrmStrpLiteAuth::update_intent_ajax' );
		add_action( 'wp_ajax_frm_strp_amount', 'FrmStrpLiteAuth::update_intent_ajax' );

		// Stripe link.
		add_action( 'wp_ajax_nopriv_frmstrplinkreturn', 'FrmStrpLiteLinkController::handle_return_url' );
		add_action( 'wp_ajax_frmstrplinkreturn', 'FrmStrpLiteLinkController::handle_return_url' );
	}
}
