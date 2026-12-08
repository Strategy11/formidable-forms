<?php
if ( ! defined( 'ABSPATH' ) ) {
	die( 'You are not allowed to call this page directly.' );
}

class FrmStrpLiteConnectHelper {

	/**
	 * Track the latest error when calling stripe connect.
	 *
	 * @since 6.5
	 *
	 * @var string|null
	 */
	public static $latest_error_from_stripe_connect;

	/**
	 * @return void
	 */
	public static function check_for_stripe_connect_webhooks() {
		if ( wp_doing_ajax() ) {
			self::check_for_stripe_connect_ajax_actions();
		} elseif ( self::user_landed_on_the_return_url() ) {
			self::redirect();
		} elseif ( self::user_landed_on_the_oauth_return_url() ) {
			self::redirect_oauth();
		}
	}

	/**
	 * @return void
	 */
	private static function check_for_stripe_connect_ajax_actions() {
		$action = FrmAppHelper::get_param( 'action', '', 'post', 'sanitize_text_field' );
		$prefix = 'frm_stripe_connect_';

		if ( ! $action || ! str_starts_with( $action, $prefix ) ) {
			if ( 'frm_strp_connect_get_settings_button' === $action ) {
				FrmAppHelper::permission_check( 'frm_change_settings' );
				self::render_settings();
			}

			return;
		}

		FrmAppHelper::permission_check( 'frm_change_settings' );

		$action   = str_replace( $prefix, '', $action );
		$function = 'handle_' . $action;

		if ( ! is_callable( self::class . '::' . $function ) || ! check_admin_referer( 'frm_ajax', 'nonce' ) ) {
			wp_send_json_error();
		}

		self::$function();
	}

	/**
	 * @return bool
	 */
	private static function user_landed_on_the_return_url() {
		return isset( $_GET['frm_stripe_connect_return'] );
	}

	/**
	 * @return bool
	 */
	private static function user_landed_on_the_oauth_return_url() {
		return isset( $_GET['frm_stripe_connect_return_oauth'] );
	}

	/**
	 * Generate a new client password for authenticating with Connect Service and save it locally as an option.
	 *
	 * @param string $mode 'live' or 'test'.
	 *
	 * @return string the client password.
	 */
	private static function generate_client_password( $mode ) {
		$client_password = wp_generate_password();
		update_option( self::get_client_side_token_option_name( $mode ), $client_password, false );
		return $client_password;
	}

	/**
	 * @param string $action
	 * @param array  $additional_body
	 *
	 * @return object|string
	 */
	private static function post_to_connect_server( $action, $additional_body = array() ) {
		$body    = array(
			'frm_strp_connect_action' => $action,
			'frm_strp_connect_mode'   => FrmStrpLiteAppHelper::active_mode(),
		);
		$body    = array_merge( $body, $additional_body );
		$url     = self::get_url_to_connect_server();
		$headers = self::build_headers_for_post();

		// (Seconds) default timeout is 5. we want a bit more time to work with.
		$timeout = 45;

		self::try_to_extend_server_timeout( $timeout );

		$args     = compact( 'body', 'headers', 'timeout' );
		$response = wp_remote_post( $url, $args );

		if ( ! self::validate_response( $response ) ) {
			return 'Response from server is invalid';
		}

		$body = self::pull_response_body( $response );

		if ( empty( $body->success ) ) {
			if ( ! empty( $body->data ) && is_string( $body->data ) ) {
				return $body->data;
			}

			return 'Response from server was not successful';
		}

		return $body->data ?? array();
	}

	/**
	 * Try to make sure the server time limit exceeds the request time limit.
	 *
	 * @param int $timeout seconds.
	 *
	 * @return void
	 */
	private static function try_to_extend_server_timeout( $timeout ) {
		if ( function_exists( 'set_time_limit' ) ) {
			set_time_limit( $timeout + 10 );
		}
	}

	/**
	 * @param string $mode either 'auto', 'live', or 'test'.
	 *
	 * @return string either _test or _live.
	 */
	private static function get_active_mode_option_name_suffix( $mode = 'auto' ) {
		if ( 'auto' !== $mode ) {
			return '_' . $mode;
		}
		return '_' . FrmStrpLiteAppHelper::active_mode();
	}

	/**
	 * @param string $key 'account_id', 'client_password', 'server_password', 'details_submitted', 'site_url'.
	 * @param string $mode either 'auto', 'live', or 'test'.
	 *
	 * @return string
	 */
	private static function get_strp_connect_option_name( $key, $mode = 'auto' ) {
		return 'frm_strp_connect_' . $key . self::get_active_mode_option_name_suffix( $mode );
	}

	/**
	 * @param string $mode either 'auto', 'live', or 'test'.
	 *
	 * @return string
	 */
	private static function get_account_id_option_name( $mode = 'auto' ) {
		return self::get_strp_connect_option_name( 'account_id', $mode );
	}

	/**
	 * @param string $mode either 'auto', 'live', or 'test'.
	 *
	 * @return string
	 */
	private static function get_client_side_token_option_name( $mode = 'auto' ) {
		return self::get_strp_connect_option_name( 'client_password', $mode );
	}

	/**
	 * @param string $mode either 'auto', 'live', or 'test'.
	 *
	 * @return string
	 */
	private static function get_server_side_token_option_name( $mode = 'auto' ) {
		return self::get_strp_connect_option_name( 'server_password', $mode );
	}

	/**
	 * @param string $mode either 'auto', 'live', or 'test'.
	 *
	 * @return string
	 */
	private static function get_stripe_details_submitted_option_name( $mode = 'auto' ) {
		return self::get_strp_connect_option_name( 'details_submitted', $mode );
	}

	/**
	 * Save the current site URL as the URL this Stripe connection belongs to.
	 *
	 * @since x.x
	 *
	 * @param string $mode 'live' or 'test'.
	 *
	 * @return void
	 */
	private static function save_connected_site_url( $mode ) {
		update_option( self::get_strp_connect_option_name( 'site_url', $mode ), self::get_site_url_for_connect_server(), false );
	}

	/**
	 * Save the current site URL for connections made before it was tracked. This runs from the database upgrade.
	 * It is best-effort, since a database copied before the update records the URL of the copy instead.
	 *
	 * @since x.x
	 *
	 * @return void
	 */
	public static function save_missing_connected_site_urls() {
		foreach ( array( 'test', 'live' ) as $mode ) {
			if ( self::get_account_id( $mode ) && ! get_option( self::get_strp_connect_option_name( 'site_url', $mode ) ) ) {
				self::save_connected_site_url( $mode );
			}
		}
	}

	/**
	 * Get the site URL saved on connect when it no longer matches, usually because the database was copied from another site.
	 *
	 * @since x.x
	 *
	 * @param string $mode 'live' or 'test'.
	 *
	 * @return false|string The site URL the account was connected on, or false when it matches or no URL is saved. A trailing slash (WPML can add one) is ignored.
	 */
	public static function get_mismatched_site_url( $mode ) {
		$connected_url = self::get_account_id( $mode ) ? get_option( self::get_strp_connect_option_name( 'site_url', $mode ) ) : false;

		// The database upgrade saves a URL for older connections. Without one there is nothing to compare.
		if ( ! $connected_url || ! is_string( $connected_url ) ) {
			return false;
		}

		return untrailingslashit( $connected_url ) === untrailingslashit( self::get_site_url_for_connect_server() ) ? false : $connected_url;
	}

	/**
	 * @return string
	 */
	private static function get_url_to_connect_server() {
		return 'https://api.strategy11.com/';
	}

	/**
	 * @return void
	 */
	private static function handle_disconnect() {
		self::disconnect();
		self::reset_stripe_connect_integration();
		FrmTransLiteAppHelper::trigger_gateway_disconnected_hook( 'stripe', self::get_mode_value_from_post() );
		wp_send_json_success();
	}

	/**
	 * Delete every Stripe connect option, calling when disconnecting.
	 *
	 * @return void
	 */
	public static function reset_stripe_connect_integration() {
		$mode = self::get_mode_value_from_post();
		delete_option( self::get_account_id_option_name( $mode ) );
		delete_option( self::get_server_side_token_option_name( $mode ) );
		delete_option( self::get_client_side_token_option_name( $mode ) );
		delete_option( self::get_stripe_details_submitted_option_name( $mode ) );
		delete_option( self::get_strp_connect_option_name( 'site_url', $mode ) );
		// A reconnected account may be a different Stripe account, where the saved event ID doesn't exist.
		delete_option( self::get_strp_connect_option_name( 'last_processed_event_id', $mode ) );
	}

	/**
	 * @return false|object
	 */
	private static function disconnect() {
		$mode            = self::get_mode_value_from_post();
		$additional_body = self::get_body_for_mode( $mode );
		return self::post_with_authenticated_body( 'disconnect', $additional_body );
	}

	/**
	 * @since 6.5
	 *
	 * @return bool
	 */
	public static function at_least_one_mode_is_setup() {
		return self::stripe_connect_is_setup( 'test' ) || self::stripe_connect_is_setup( 'live' );
	}

	/**
	 * @return void
	 */
	private static function handle_reauth() {
		$mode            = self::get_mode_value_from_post();
		$additional_body = self::get_body_for_mode( $mode );
		$data            = self::post_with_authenticated_body( 'reauth', $additional_body );

		if ( false === $data ) {
			// Check account status.
			if ( self::check_server_for_connected_account_status( $mode ) ) {
				wp_send_json_success();
			}

			wp_send_json_error();
		}

		$response_data = array(
			'connect_url' => $data->connect_url,
		);
		wp_send_json_success( $response_data );
	}

	/**
	 * @return array
	 */
	private static function get_standard_authenticated_body() {
		return self::get_body_for_mode( FrmStrpLiteAppHelper::active_mode() );
	}

	/**
	 * Get the standard body with account id, mode, and passwords to send to the connect server.
	 *
	 * @since 6.32.1
	 *
	 * @param string $mode 'live' or 'test'.
	 *
	 * @return array
	 */
	private static function get_body_for_mode( $mode ) {
		return array(
			'account_id'            => get_option( self::get_account_id_option_name( $mode ) ),
			'server_password'       => get_option( self::get_server_side_token_option_name( $mode ) ),
			'client_password'       => get_option( self::get_client_side_token_option_name( $mode ) ),
			'frm_strp_connect_mode' => $mode,
		);
	}

	/**
	 * @return void
	 */
	private static function redirect() {
		$connected = self::check_server_for_connected_account_status();
		wp_safe_redirect( self::get_url_for_stripe_settings( $connected ) );
		exit;
	}

	/**
	 * @return void
	 */
	private static function redirect_oauth() {
		$connected = self::check_server_for_oauth_account_id();

		if ( $connected ) {
			// Onboarding is done, so the verify endpoint can stop answering.
			FrmTransLiteConnectVerifyHelper::clear_request( 'stripe' );
		}

		wp_safe_redirect( self::get_url_for_stripe_settings( $connected ) );
		exit;
	}

	/**
	 * @return bool
	 */
	private static function check_server_for_oauth_account_id() {
		$mode = FrmAppHelper::get_param( 'mode', '', 'get', 'sanitize_text_field' );

		if ( 'live' !== $mode ) {
			$mode = 'test';
		}

		if ( self::get_account_id( $mode ) ) {
			// Do not allow for initialize if there is already a configured account id.
			return false;
		}

		$body = array(
			'server_password'       => get_option( self::get_server_side_token_option_name( $mode ) ),
			'client_password'       => get_option( self::get_client_side_token_option_name( $mode ) ),
			'frm_strp_connect_mode' => $mode,
		);
		$data = self::post_to_connect_server( 'oauth_account_status', $body );

		if ( is_object( $data ) && ! empty( $data->account_id ) ) {
			update_option( self::get_account_id_option_name( $mode ), $data->account_id, false );
			self::save_connected_site_url( $mode );

			if ( ! empty( $data->details_submitted ) ) {
				self::set_stripe_details_as_submitted( $mode );
			}

			return true;
		}

		return false;
	}

	/**
	 * On a successful account status check, set details_submitted option.
	 *
	 * @param string $mode 'live' or 'test'.
	 *
	 * @return void
	 */
	private static function set_stripe_details_as_submitted( $mode ) {
		update_option( self::get_stripe_details_submitted_option_name( $mode ), true, false );
		FrmTransLiteAppController::install();
	}

	/**
	 * @return void
	 */
	private static function handle_oauth() {
		$redirect_url = self::get_oauth_redirect_url();

		if ( false === $redirect_url ) {
			// Nothing to redirect to — let the button re-render instead of sending a
			// falsy redirect_url the frontend would otherwise navigate to as a string.
			wp_send_json_success();
		}

		wp_send_json_success( array( 'redirect_url' => $redirect_url ) );
	}

	/**
	 * @return false|string
	 */
	private static function get_oauth_redirect_url() {
		$mode = self::get_mode_value_from_post();

		if ( self::get_account_id( $mode ) ) {
			// Do not allow for initialize if there is already a configured account id.
			return false;
		}

		$additional_body = array(
			'password'              => self::generate_client_password( $mode ),
			'user_id'               => get_current_user_id(),
			'frm_strp_connect_mode' => $mode,
			// The Connect server sends this back when it verifies the site identifier.
			'verify_token'          => FrmTransLiteConnectVerifyHelper::start_request( 'stripe' ),
		);

		$data = self::post_to_connect_server( 'oauth_request', $additional_body );

		if ( is_string( $data ) ) {
			return false;
		}

		if ( ! empty( $data->password ) ) {
			update_option( self::get_server_side_token_option_name( $mode ), $data->password, false );
		}

		if ( ! is_object( $data ) || empty( $data->redirect_url ) ) {
			return false;
		}

		return $data->redirect_url;
	}

	/**
	 * @param string $mode
	 *
	 * @return bool true if our account is onboarded
	 */
	public static function check_server_for_connected_account_status( $mode = 'check_get' ) {
		if ( 'check_get' === $mode ) {
			$mode = FrmAppHelper::get_param( 'mode', '', 'get', 'sanitize_text_field' );

			if ( 'live' !== $mode ) {
				$mode = 'test';
			}
		}

		if ( self::stripe_connect_is_setup( $mode ) ) {
			return false;
		}

		$additional_body = self::get_body_for_mode( $mode );
		$data            = self::post_with_authenticated_body( 'account_status', $additional_body );
		$success         = false !== $data && ! empty( $data->details_submitted );

		if ( $success ) {
			self::set_stripe_details_as_submitted( $mode );
		}

		return $success;
	}

	/**
	 * @param string $mode
	 *
	 * @return bool
	 */
	public static function stripe_connect_is_setup( $mode = 'auto' ) {
		return get_option( self::get_stripe_details_submitted_option_name( $mode ) );
	}

	/**
	 * @param mixed $response
	 *
	 * @return bool
	 */
	private static function validate_response( $response ) {
		return ! is_wp_error( $response ) && is_array( $response ) && isset( $response['http_response'] );
	}

	/**
	 * @param array $response
	 *
	 * @return object|null
	 */
	private static function pull_response_body( $response ) {
		$http_response   = $response['http_response'];
		$response_object = $http_response->get_response_object();
		return json_decode( $response_object->body );
	}

	/**
	 * @return array
	 */
	private static function build_headers_for_post() {
		$password = self::maybe_get_pro_license();

		if ( false === $password ) {
			$password = 'lite_' . self::get_uuid();
		}

		$site_url = self::get_site_url_for_connect_server();

		// $password is either a Pro license or a uuid (See FrmUsage::uuid).
		return array(
			'Authorization' => 'Basic ' . base64_encode( $site_url . ':' . $password ),
		);
	}

	/**
	 * Get the site URL the way the connect server identifies this site.
	 *
	 * @since x.x
	 *
	 * @return string
	 */
	private static function get_site_url_for_connect_server() {
		$site_url = home_url();
		$site_url = self::maybe_fix_wpml_url( $site_url );
		// Remove protocol from url (our url cannot include the colon).
		$site_url = preg_replace( '#^https?://#', '', $site_url );
		// Remove port from url (mostly helpful in development).
		$site_url = preg_replace( '/:[0-9]+/', '', $site_url );
		return self::strip_lang_from_url( $site_url );
	}

	/**
	 * WPML alters the output of home_url.
	 * If it is active, use the WPML "absolute home" URL which is not modified.
	 *
	 * @param string $url
	 *
	 * @return string
	 */
	private static function maybe_fix_wpml_url( $url ) {
		if ( defined( 'ICL_SITEPRESS_VERSION' ) && ! ICL_PLUGIN_INACTIVE && class_exists( 'SitePress' ) ) {
			global $wpml_url_converter;
			$url = $wpml_url_converter->get_abs_home();
		}
		return $url;
	}

	/**
	 * WPML might add a language to the url. Don't send that to the server.
	 *
	 * @param string $url URL.
	 *
	 * @return string
	 */
	private static function strip_lang_from_url( $url ) {
		$split_on_language = explode( '/?lang=', $url );
		return 2 === count( $split_on_language ) ? $split_on_language[0] : $url;
	}

	/**
	 * Get a Pro license when Pro is active.
	 * Otherwise we'll use a uuid to support Lite.
	 *
	 * @return false|string
	 */
	private static function maybe_get_pro_license() {
		if ( FrmAppHelper::pro_is_installed() ) {
			$pro_license = FrmAddonsController::get_pro_license();

			if ( $pro_license ) {
				$password = $pro_license;
			}
		}

		return ! empty( $password ) ? $password : false;
	}

	/**
	 * Get a unique ID to use for connecting Lite users.
	 *
	 * @return string
	 */
	private static function get_uuid() {
		$usage = new FrmUsage();
		return $usage->uuid();
	}

	/**
	 * @param bool $connected
	 *
	 * @return string
	 */
	private static function get_url_for_stripe_settings( $connected ) {
		return admin_url( 'admin.php?page=formidable-settings&t=stripe_settings&connected=' . (int) $connected );
	}

	/**
	 * @return void
	 */
	public static function render_stripe_connect_settings_container() {
		self::register_settings_scripts();
		// phpcs:disable Generic.WhiteSpace.ScopeIndent
		?>
			<tr>
				<td>
					<?php esc_html_e( 'Connection Status', 'formidable' ); ?>
				</td>
				<td>
					<div id="frm_strp_settings_container"></div>
				</td>
			</tr>
		<?php
		// phpcs:enable Generic.WhiteSpace.ScopeIndent
	}

	/**
	 * @return void
	 */
	private static function render_settings() {
		$modes = array( 'test', 'live' );
		$html  = '';

		foreach ( $modes as $mode ) {
			$account_id     = self::get_account_id( $mode );
			$connected      = self::stripe_connect_is_setup( $mode );
			$test           = 'test' === $mode;
			$title          = $test ? __( 'TEST', 'formidable' ) : __( 'LIVE', 'formidable' );
			$mismatched_url = self::get_mismatched_site_url( $mode );
			$current_url    = self::get_site_url_for_connect_server();

			ob_start();
			require FrmStrpLiteAppHelper::plugin_path() . '/views/settings/connect.php';
			$html .= ob_get_clean();
		}

		$response_data = array(
			'html' => $html,
		);
		wp_send_json_success( $response_data );
	}

	/**
	 * @return void
	 */
	public static function stripe_icon() {
		// phpcs:disable Generic.WhiteSpace.ScopeIndent
		?>
		<svg height="16" aria-hidden="true" style="vertical-align:text-bottom" xmlns="http://www.w3.org/2000/svg" viewBox="0 0 384 512"><path fill="currentColor" d="M155.3 154.6c0-22.3 18.6-30.9 48.4-30.9a320 320 0 01141.9 36.7V26.1A376.2 376.2 0 00203.8 0C88.1 0 11 60.4 11 161.4c0 157.9 216.8 132.3 216.8 200.4 0 26.4-22.9 34.9-54.7 34.9-47.2 0-108.2-19.5-156.1-45.5v128.5a396 396 0 00156 32.4c118.6 0 200.3-51 200.3-153.6 0-170.2-218-139.7-218-203.9z"/></svg><?php // phpcs:ignore SlevomatCodingStandard.Files.LineLength.LineTooLong ?>
		<?php
		// phpcs:enable Generic.WhiteSpace.ScopeIndent
	}

	/**
	 * Check $_POST for live or test mode value as it can be updated in real time from Stripe Settings and can be configured before the update is saved.
	 *
	 * @return string 'test' or 'live'
	 */
	private static function get_mode_value_from_post() {
		// phpcs:ignore WordPress.Security.NonceVerification.Missing
		if ( empty( $_POST ) || ! array_key_exists( 'testMode', $_POST ) ) {
			return FrmStrpLiteAppHelper::active_mode();
		}

		$test_mode = FrmAppHelper::get_param( 'testMode', '', 'post', 'absint' );
		return $test_mode ? 'test' : 'live';
	}

	/**
	 * @return void
	 */
	private static function register_settings_scripts() {
		wp_register_script( 'formidable_stripe_settings', FrmStrpLiteAppHelper::plugin_url() . '/js/connect_settings.js', array( 'formidable_dom' ), FrmAppHelper::plugin_version(), true ); // phpcs:ignore SlevomatCodingStandard.Files.LineLength.LineTooLong
		wp_enqueue_script( 'formidable_stripe_settings' );
	}

	/**
	 * @param string $mode
	 *
	 * @return bool|string
	 */
	public static function get_account_id( $mode = 'auto' ) {
		return get_option( self::get_account_id_option_name( $mode ) );
	}

	/**
	 * @since x.x Added the $mode parameter.
	 *
	 * @param array  $options
	 * @param string $mode    'auto', 'live', or 'test'.
	 *
	 * @return false|string
	 */
	public static function get_customer_id( $options, $mode = 'auto' ) {
		$data    = self::post_with_authenticated_body( 'get_customer', compact( 'options' ), $mode );
		$success = false !== $data;

		if ( ! $success ) {
			return self::$latest_error_from_stripe_connect ? self::$latest_error_from_stripe_connect : false;
		}

		return ! empty( $data->customer_id ) ? $data->customer_id : false;
	}

	/**
	 * @since x.x Added the $mode parameter.
	 *
	 * @param string $customer_id
	 * @param string $mode        'auto', 'live', or 'test'.
	 *
	 * @return bool
	 */
	public static function validate_customer( $customer_id, $mode = 'auto' ) {
		$data = self::post_with_authenticated_body( 'validate_customer', compact( 'customer_id' ), $mode );
		return is_object( $data ) && ! empty( $data->valid );
	}

	/**
	 * @param string $action
	 * @param array  $additional_body
	 * @param string $mode Stripe mode.
	 *
	 * @return false|object
	 */
	private static function post_with_authenticated_body( $action, $additional_body = array(), $mode = 'auto' ) {
		// Clear any error from an earlier call, so it is not shown after this one succeeds.
		self::$latest_error_from_stripe_connect = '';

		$resolved_mode = 'auto' === $mode ? FrmStrpLiteAppHelper::active_mode() : $mode;
		$body          = array_merge( self::get_body_for_mode( $resolved_mode ), $additional_body );

		if ( 'disconnected' === FrmTransLiteAppHelper::get_gateway_connection_state( 'stripe', $body['frm_strp_connect_mode'] ) ) {
			// There are no credentials for this mode, so the connect server would reject the request
			// with an error about the signature. Report the missing connection instead.
			// An account that has credentials but never finished onboarding is not blocked here,
			// since the account status check is what moves it out of that state.
			self::$latest_error_from_stripe_connect = FrmTransLiteAppHelper::get_gateway_connection_error( 'stripe', $body['frm_strp_connect_mode'] );
			FrmTransLiteLog::log_message( 'Stripe Connect Error', self::$latest_error_from_stripe_connect );
			return false;
		}

		$response = self::post_to_connect_server( $action, $body );

		if ( is_object( $response ) ) {
			return $response;
		}

		if ( is_array( $response ) ) {
			// Reformat empty arrays as empty objects
			// If the response is an array, it's because it's empty. Everything with data is already an object.
			return new stdClass();
		}

		if ( is_string( $response ) ) {
			self::$latest_error_from_stripe_connect = $response;
			FrmTransLiteLog::log_message( 'Stripe Connect Error', $response );
		} else {
			self::$latest_error_from_stripe_connect = '';
		}

		return false;
	}

	/**
	 * @since x.x Added the $mode parameter.
	 *
	 * @param array  $new_charge
	 * @param string $mode       'auto', 'live', or 'test'.
	 *
	 * @return mixed
	 */
	public static function create_intent( $new_charge, $mode = 'auto' ) {
		$data    = self::post_with_authenticated_body( 'create_intent', compact( 'new_charge' ), $mode );
		$success = false !== $data;

		return $success ? $data : false;
	}

	/**
	 * @since x.x Added the $mode parameter.
	 *
	 * @param string $payment_id
	 * @param string $mode       'auto', 'live', or 'test'.
	 *
	 * @return bool
	 */
	public static function refund_payment( $payment_id, $mode = 'auto' ) {
		$data = self::post_with_authenticated_body( 'refund_payment', compact( 'payment_id' ), $mode );
		return is_object( $data );
	}

	/**
	 * @since x.x Added the $mode parameter.
	 *
	 * @param array  $new_charge
	 * @param string $mode       'auto', 'live', or 'test'.
	 *
	 * @return mixed
	 */
	public static function create_subscription( $new_charge, $mode = 'auto' ) {
		$data = self::post_with_authenticated_body( 'create_subscription', compact( 'new_charge' ), $mode );

		if ( is_object( $data ) ) {
			return $data;
		}

		if ( isset( self::$latest_error_from_stripe_connect ) && self::is_missing_plan_error( self::$latest_error_from_stripe_connect ) ) {
			return self::$latest_error_from_stripe_connect;
		}

		return false;
	}

	/**
	 * @param string       $sub_id
	 * @param false|string $customer_id if specified, this will enforce a customer id match (bypassed for users with administrator permission).
	 * @param string       $mode        'auto', 'live', or 'test'.
	 *
	 * @return bool
	 */
	public static function cancel_subscription( $sub_id, $customer_id = false, $mode = 'auto' ) {
		$cancel_at_period_end = FrmStrpLiteSubscriptionHelper::should_cancel_at_period_end();
		$data                 = self::post_with_authenticated_body( 'cancel_subscription', compact( 'sub_id', 'customer_id', 'cancel_at_period_end' ), $mode );
		return false !== $data;
	}

	/**
	 * @since x.x Added the $mode parameter.
	 *
	 * @param string $payment_id
	 * @param string $mode       'auto', 'live', or 'test'.
	 *
	 * @return mixed
	 */
	public static function get_intent( $payment_id, $mode = 'auto' ) {
		return self::post_with_authenticated_body( 'get_intent', compact( 'payment_id' ), $mode );
	}

	/**
	 * @return false|object
	 */
	public static function get_customer_subscriptions() {
		$meta_name   = FrmStrpLiteAppHelper::get_customer_id_meta_name();
		$customer_id = get_user_meta( get_current_user_id(), $meta_name, true );
		$data        = self::post_with_authenticated_body( 'get_customer_subscriptions', compact( 'customer_id' ) );

		return false === $data ? false : $data->subscriptions;
	}

	/**
	 * @param string $event_id
	 * @param string $mode Stripe mode.
	 *
	 * @return false|object
	 */
	public static function get_event( $event_id, $mode = 'auto' ) {
		$resolved_mode = 'auto' === $mode ? FrmStrpLiteAppHelper::active_mode() : $mode;
		$cache_key     = $resolved_mode . '_' . $event_id;
		$event         = wp_cache_get( $cache_key, 'frm_strp' );

		if ( is_object( $event ) ) {
			return $event;
		}

		$event = self::post_with_authenticated_body( 'get_event', compact( 'event_id' ), $resolved_mode );

		if ( false === $event || empty( $event->event ) ) {
			return false;
		}

		wp_cache_set( $cache_key, $event->event, 'frm_strp' );
		return $event->event;
	}

	/**
	 * @param string $event_id
	 * @param string $mode Stripe mode.
	 *
	 * @return mixed
	 */
	public static function process_event( $event_id, $mode = 'auto' ) {
		return self::post_with_authenticated_body( 'process_event', compact( 'event_id' ), $mode );
	}

	/**
	 * @since x.x Added the $mode parameter.
	 *
	 * @param array  $plan
	 * @param string $mode 'auto', 'live', or 'test'.
	 *
	 * @return false|string
	 */
	public static function maybe_create_plan( $plan, $mode = 'auto' ) {
		$data = self::post_with_authenticated_body( 'maybe_create_plan', compact( 'plan' ), $mode );

		if ( false === $data || empty( $data->plan_id ) ) {
			return false;
		}

		return $data->plan_id;
	}

	/**
	 * @since x.x Added the $mode parameter.
	 *
	 * @param array  $plan
	 * @param string $mode 'auto', 'live', or 'test'.
	 *
	 * @return mixed
	 */
	public static function create_plan( $plan, $mode = 'auto' ) {
		return self::post_with_authenticated_body( 'create_plan', compact( 'plan' ), $mode );
	}

	/**
	 * @param string $intent_id
	 * @param array  $data
	 * @param string $mode      'auto', 'live', or 'test'.
	 *
	 * @return bool
	 */
	public static function update_intent( $intent_id, $data, $mode = 'auto' ) {
		$data = self::post_with_authenticated_body( 'update_intent', compact( 'intent_id', 'data' ), $mode );
		return false !== $data;
	}

	/**
	 * @param string $mode 'auto', 'live', or 'test'.
	 *
	 * @return array
	 */
	public static function get_unprocessed_event_ids( $mode = 'auto' ) {
		return self::get_unprocessed_events_by_mode( $mode )['event_ids'];
	}

	/**
	 * Get the pending events for the account, in the order they were logged, grouped by the mode each event happened in.
	 * Events recorded before the Stripe Connect server tracked the mode are listed as "unknown".
	 * When the server does not group events by mode, every event is listed as "unknown".
	 *
	 * @since x.x
	 *
	 * @param string $mode 'auto', 'live', or 'test'. The credentials to poll with.
	 *
	 * @return array{event_ids: array<string>, events_by_mode: array{live: array<string>, test: array<string>, unknown: array<string>}}
	 */
	public static function get_unprocessed_events_by_mode( $mode = 'auto' ) {
		$events = array(
			'event_ids'      => array(),
			'events_by_mode' => array(
				'live'    => array(),
				'test'    => array(),
				'unknown' => array(),
			),
		);

		$last_processed_event_id = self::get_last_processed_event_id( $mode );
		$additional_body         = $last_processed_event_id ? compact( 'last_processed_event_id' ) : array();
		$data                    = self::post_with_authenticated_body( 'get_unprocessed_event_ids', $additional_body, $mode );

		if ( false === $data || empty( $data->event_ids ) || ! is_array( $data->event_ids ) ) {
			return $events;
		}

		$events['event_ids'] = array_values( array_filter( $data->event_ids, 'is_string' ) );

		if ( isset( $data->events_by_mode ) && is_object( $data->events_by_mode ) ) {
			foreach ( array( 'live', 'test', 'unknown' ) as $event_mode ) {
				if ( ! empty( $data->events_by_mode->$event_mode ) && is_array( $data->events_by_mode->$event_mode ) ) {
					$events['events_by_mode'][ $event_mode ] = array_values( array_filter( $data->events_by_mode->$event_mode, 'is_string' ) );
				}
			}
		}

		// An event the server did not group, or a server that does not group events by mode, is checked in the polled mode.
		$grouped_event_ids = array_merge( $events['events_by_mode']['live'], $events['events_by_mode']['test'], $events['events_by_mode']['unknown'] );

		$events['events_by_mode']['unknown'] = array_merge(
			$events['events_by_mode']['unknown'],
			array_values( array_diff( $events['event_ids'], $grouped_event_ids ) )
		);

		return $events;
	}

	/**
	 * Get the most recently processed event ID for a mode.
	 * The connect server uses it to only return events that were logged after this one.
	 *
	 * @since x.x
	 *
	 * @param string $mode 'auto', 'live', or 'test'.
	 *
	 * @return string
	 */
	public static function get_last_processed_event_id( $mode = 'auto' ) {
		$event_id = get_option( self::get_strp_connect_option_name( 'last_processed_event_id', $mode ) );
		return is_string( $event_id ) ? $event_id : '';
	}

	/**
	 * Save the most recently processed event ID for a mode.
	 *
	 * @since x.x
	 *
	 * @param string $event_id The Stripe event ID.
	 * @param string $mode     'auto', 'live', or 'test'.
	 *
	 * @return void
	 */
	public static function set_last_processed_event_id( $event_id, $mode = 'auto' ) {
		update_option( self::get_strp_connect_option_name( 'last_processed_event_id', $mode ), $event_id, false );
	}

	/**
	 * Forget the most recently processed event ID when a mode is disconnected. A reconnected
	 * account may be a different Stripe account, where the saved event ID doesn't exist.
	 *
	 * @since x.x
	 *
	 * @param string $gateway 'stripe', 'square', or 'paypal'.
	 * @param string $mode    'live' or 'test'.
	 *
	 * @return void
	 */
	public static function forget_last_processed_event_id( $gateway, $mode ) {
		if ( 'stripe' !== $gateway || ! in_array( $mode, array( 'live', 'test' ), true ) ) {
			return;
		}

		delete_option( self::get_strp_connect_option_name( 'last_processed_event_id', $mode ) );
	}

	/**
	 * Create a setup intent for a Stripe link recurring payment.
	 * This is called when a form is loaded.
	 *
	 * @since 6.5, introduced in v3.0 of the Stripe add on.
	 *
	 * @since x.x Added the $mode parameter.
	 *
	 * @param string      $customer_id
	 * @param array|false $payment_method_types
	 * @param string      $mode                 'auto', 'live', or 'test'.
	 *
	 * @return false|object|string
	 */
	public static function create_setup_intent( $customer_id, $payment_method_types = false, $mode = 'auto' ) {
		$charge_data = array( 'customer' => $customer_id );

		if ( $payment_method_types ) {
			$charge_data['payment_method_types'] = $payment_method_types;
		} elseif ( false === $payment_method_types ) {
			$charge_data['payment_method_types'] = array( 'card', 'link' );
		} else {
			$charge_data['automatic_payment_methods'] = array( 'enabled' => true );
		}

		return self::post_with_authenticated_body( 'create_setup_intent', compact( 'charge_data' ), $mode );
	}

	/**
	 * Get a setup intent (used for Stripe link recurring payments).
	 *
	 * @since 6.5, introduced in v3.0 of the Stripe add on.
	 *
	 * @since x.x Added the $mode parameter.
	 *
	 * @param string $setup_id
	 * @param string $mode     'auto', 'live', or 'test'.
	 *
	 * @return false|object|string
	 */
	public static function get_setup_intent( $setup_id, $mode = 'auto' ) {
		return self::post_with_authenticated_body( 'get_setup_intent', compact( 'setup_id' ), $mode );
	}

	/**
	 * Verify a site identifier is a match.
	 *
	 * @since 7.0 Moved the checks into FrmTransLiteConnectVerifyHelper.
	 *
	 * @return void
	 */
	public static function verify() {
		FrmTransLiteConnectVerifyHelper::handle_request( 'stripe' );
	}

	/**
	 * Check whether a Stripe error string means the plan used to create a subscription does not
	 * exist yet.
	 *
	 * Stripe's error used to always read "No such plan: '...'". Newer API versions describe the
	 * same missing legacy Plan as "No such price: '...'" instead, even though the request used the
	 * `plan` parameter, so both forms have to be recognized.
	 *
	 * @since 7.0
	 *
	 * @param string $message
	 *
	 * @return bool
	 */
	private static function is_missing_plan_error( $message ) {
		return str_starts_with( $message, 'No such plan: ' ) || str_starts_with( $message, 'No such price: ' );
	}
}
