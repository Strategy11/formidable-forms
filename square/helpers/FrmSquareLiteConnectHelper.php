<?php
if ( ! defined( 'ABSPATH' ) ) {
	die( 'You are not allowed to call this page directly.' );
}

class FrmSquareLiteConnectHelper {

	/**
	 * Track the latest error when calling the Square API.
	 *
	 * @since 6.22
	 *
	 * @var string|null
	 */
	public static $latest_error_from_square_api;

	/**
	 * @return void
	 */
	public static function render_settings_container() {
		$settings = FrmSquareLiteAppHelper::get_settings();

		self::register_settings_scripts();

		FrmSquareLiteAppHelper::fee_education( 'square-global-settings-tip' );

		// phpcs:disable Generic.WhiteSpace.ScopeIndent
		?>
		<table class="form-table" style="width: 400px;">
			<tr class="form-field">
				<td>
					<?php esc_html_e( 'Test Mode', 'formidable' ); ?>
				</td>
				<td>
					<label>
						<input type="checkbox" name="frm_square_test_mode" id="frm_square_test_mode" value="1" <?php checked( $settings->settings->test_mode, 1 ); ?> />
						<?php esc_html_e( 'Use the Square test mode', 'formidable' ); ?>
					</label>
				</td>
			</tr>
		</table>

		<div>
			<div class="frm_grid_container">
			<?php

			$modes = array( 'live', 'test' );

			foreach ( $modes as $mode ) {
				self::render_settings_for_mode( $mode );
			}
			?>
			</div>
		</div>
		<?php if ( ! is_ssl() ) { ?>
			<div>
				<em>
					<?php esc_html_e( 'Your site is not using SSL. Before using Square to collect payments, you will need to install an SSL certificate on your site.', 'formidable' ); // phpcs:ignore SlevomatCodingStandard.Files.LineLength.LineTooLong ?>
				</em>
			</div>
		<?php } ?>
		<?php
		// phpcs:enable Generic.WhiteSpace.ScopeIndent
	}

	/**
	 * @param string $mode
	 *
	 * @return void
	 */
	private static function render_settings_for_mode( $mode ) {
		$connected              = (bool) self::get_merchant_id( $mode );
		$column_class           = 'frm4';
		$gateway_slug           = 'square';
		$icon_font_class        = 'frmfont';
		$extra_content_callback = null;
		include FrmAppHelper::plugin_path() . '/classes/views/shared/payment-connect-mode-box.php';
	}

	/**
	 * @return void
	 */
	private static function register_settings_scripts() {
		$script_url   = FrmSquareLiteAppHelper::plugin_url() . '/js/settings.js';
		$dependencies = array( 'formidable_dom' );
		wp_register_script( 'formidable_square_settings', $script_url, $dependencies, FrmAppHelper::plugin_version(), true );
		wp_enqueue_script( 'formidable_square_settings' );
	}

	/**
	 * @return false|string
	 */
	public static function get_oauth_redirect_url() {
		$mode = self::get_mode_value_from_post();

		if ( self::get_merchant_id( $mode ) ) {
			// Do not allow for initialize if there is already a configured account id.
			return false;
		}

		$additional_body = array(
			'password'            => self::generate_client_password( $mode ),
			'user_id'             => get_current_user_id(),
			'frm_square_api_mode' => $mode,
			// The Connect server sends this back when it verifies the site identifier.
			'verify_token'        => FrmTransLiteConnectVerifyHelper::start_request( 'square' ),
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
	 * @param string $action
	 * @param array  $additional_body
	 *
	 * @return object|string
	 */
	private static function post_to_connect_server( $action, $additional_body = array() ) {
		$body    = array(
			'frm_square_api_action' => $action,
			'frm_square_api_mode'   => FrmSquareLiteAppHelper::active_mode(),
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
	 * @param array $response
	 *
	 * @return mixed
	 */
	private static function pull_response_body( $response ) {
		$http_response   = $response['http_response'];
		$response_object = $http_response->get_response_object();
		return json_decode( $response_object->body );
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
	 * @return string
	 */
	private static function get_url_to_connect_server() {
		return 'https://api.strategy11.com/';
	}

	/**
	 * @return array
	 */
	private static function build_headers_for_post() {
		$password = self::maybe_get_pro_license();

		if ( false === $password ) {
			$password = 'lite_' . self::get_uuid();
		}

		$site_url = home_url();
		$site_url = self::maybe_fix_wpml_url( $site_url );
		// Remove protocol from url (our url cannot include the colon).
		$site_url = preg_replace( '#^https?://#', '', $site_url );
		// Remove port from url (mostly helpful in development).
		$site_url = preg_replace( '/:[0-9]+/', '', $site_url );
		$site_url = self::strip_lang_from_url( $site_url );

		// $password is either a Pro license or a uuid (See FrmUsage::uuid).
		return array(
			'Authorization' => 'Basic ' . base64_encode( $site_url . ':' . $password ),
		);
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
	 * WPML might add a language to the url. Don't send that to the server.
	 *
	 * @param string $url URL to strip language from.
	 *
	 * @return string
	 */
	private static function strip_lang_from_url( $url ) {
		$split_on_language = explode( '/?lang=', $url );
		return 2 === count( $split_on_language ) ? $split_on_language[0] : $url;
	}

	/**
	 * WPML alters the output of home_url.
	 * If it is active, use the WPML "absolute home" URL which is not modified.
	 *
	 * @param string $url URL to maybe fix.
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
	 * @return string
	 */
	private static function get_server_side_token_option_name( $mode = 'auto' ) {
		return self::get_square_connect_option_name( 'server_password', $mode );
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
	 * @param string $mode either 'auto', 'live', or 'test'.
	 *
	 * @return string
	 */
	private static function get_client_side_token_option_name( $mode = 'auto' ) {
		return self::get_square_connect_option_name( 'client_password', $mode );
	}

	/**
	 * @param string $mode either 'auto', 'live', or 'test'.
	 *
	 * @return bool|string
	 */
	public static function get_merchant_id( $mode = 'auto' ) {
		if ( 'auto' === $mode ) {
			$mode = FrmSquareLiteAppHelper::active_mode();
		}
		return get_option( self::get_merchant_id_option_name( $mode ) );
	}

	/**
	 * @param string $mode either 'auto', 'live', or 'test'.
	 *
	 * @return string
	 */
	private static function get_merchant_id_option_name( $mode = 'auto' ) {
		return self::get_square_connect_option_name( 'merchant_id', $mode );
	}

	/**
	 * @param string $mode either 'auto', 'live', or 'test'.
	 *
	 * @return string
	 */
	private static function get_location_id_option_name( $mode = 'auto' ) {
		return self::get_square_connect_option_name( 'merchant_location_id', $mode );
	}

	/**
	 * @param string $mode either 'auto', 'live', or 'test'.
	 *
	 * @return string
	 */
	private static function get_merchant_currency_option_name( $mode = 'auto' ) {
		return self::get_square_connect_option_name( 'merchant_currency', $mode );
	}

	/**
	 * @param string $key  'merchant_id', 'client_password', 'server_password'.
	 * @param string $mode either 'auto', 'live', or 'test'.
	 *
	 * @return string
	 */
	private static function get_square_connect_option_name( $key, $mode = 'auto' ) {
		return 'frm_square_connect_' . $key . self::get_active_mode_option_name_suffix( $mode );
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
		return '_' . FrmSquareLiteAppHelper::active_mode();
	}

	/**
	 * @return void
	 */
	public static function check_for_redirects() {
		if ( self::user_landed_on_the_oauth_return_url() ) {
			self::redirect_oauth();
		}
	}

	/**
	 * @return bool
	 */
	private static function user_landed_on_the_oauth_return_url() {
		return isset( $_GET['frm_square_api_return_oauth'] );
	}

	/**
	 * @return void
	 */
	private static function redirect_oauth() {
		$connected = self::check_server_for_oauth_merchant_id();

		if ( $connected ) {
			// Onboarding is done, so the verify endpoint can stop answering.
			FrmTransLiteConnectVerifyHelper::clear_request( 'square' );
		}

		wp_safe_redirect( self::get_url_for_square_settings( $connected ) );
		exit;
	}

	/**
	 * @param bool $connected
	 *
	 * @return string
	 */
	private static function get_url_for_square_settings( $connected ) {
		return admin_url( 'admin.php?page=formidable-settings&t=square_settings&connected=' . (int) $connected );
	}

	/**
	 * @return bool
	 */
	private static function check_server_for_oauth_merchant_id() {
		$mode = 'test' === FrmAppHelper::simple_get( 'mode' ) ? 'test' : 'live';

		if ( self::get_merchant_id( $mode ) ) {
			// Do not allow for initialize if there is already a configured merchant id.
			return false;
		}

		$body = array(
			'server_password'     => get_option( self::get_server_side_token_option_name( $mode ) ),
			'client_password'     => get_option( self::get_client_side_token_option_name( $mode ) ),
			'frm_square_api_mode' => $mode,
		);
		$data = self::post_to_connect_server( 'oauth_merchant_status', $body );

		if ( is_object( $data ) && ! empty( $data->merchant_id ) ) {
			update_option( self::get_merchant_id_option_name( $mode ), $data->merchant_id, false );

			$currency    = self::get_merchant_currency( true, $mode );
			$location_id = self::get_location_id( true, $mode );

			if ( $currency ) {
				update_option( self::get_merchant_currency_option_name( $mode ), $currency, false );
			}

			if ( $location_id ) {
				update_option( self::get_location_id_option_name( $mode ), $location_id, false );
			}

			FrmTransLiteAppController::install();

			return true;
		}

		return false;
	}

	/**
	 * @param string $amount
	 * @param string $currency
	 * @param string $square_token
	 * @param string $verification_token
	 * @param string $description
	 *
	 * @return false|object
	 */
	public static function create_payment( $amount, $currency, $square_token, $verification_token, $description ) {
		return self::post_with_authenticated_body(
			'create_payment',
			array(
				'amount'             => $amount,
				'currency'           => $currency,
				'square_token'       => $square_token,
				'verification_token' => $verification_token,
				'description'        => $description,
			)
		);
	}

	/**
	 * @param string $action
	 * @param array  $additional_body
	 * @param string $mode The merchant environment, or auto.
	 *
	 * @return false|object
	 */
	private static function post_with_authenticated_body( $action, $additional_body = array(), $mode = 'auto' ) {
		$body = array_merge( self::get_body_for_mode( 'auto' === $mode ? FrmSquareLiteAppHelper::active_mode() : $mode ), $additional_body );

		if ( 'disconnected' === FrmTransLiteAppHelper::get_gateway_connection_state( 'square', $body['frm_square_api_mode'] ) ) {
			// There are no credentials for this mode, so the connect server would reject the request
			// with an error about the signature. Report the missing connection instead.
			self::$latest_error_from_square_api = FrmTransLiteAppHelper::get_gateway_connection_error( 'square', $body['frm_square_api_mode'] );
			FrmTransLiteLog::log_message( 'Square API Error', self::$latest_error_from_square_api );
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
			self::$latest_error_from_square_api = $response;
			FrmTransLiteLog::log_message( 'Square API Error', $response );
		} else {
			self::$latest_error_from_square_api = '';
		}

		return false;
	}

	/**
	 * Check $_POST for live or test mode value as it can be updated in real time from Square Settings and can be configured before the update is saved.
	 * The connect request sends a 'mode' string, and the disconnect request sends a 'testMode' flag, so check for both.
	 *
	 * @return string 'test' or 'live'
	 */
	private static function get_mode_value_from_post() {
		// phpcs:ignore WordPress.Security.NonceVerification.Missing
		if ( array_key_exists( 'mode', $_POST ) ) {
			$mode = FrmAppHelper::get_post_param( 'mode', '', 'sanitize_text_field' );
			return 'test' === $mode ? 'test' : 'live';
		}

		// phpcs:ignore WordPress.Security.NonceVerification.Missing
		if ( array_key_exists( 'testMode', $_POST ) ) {
			$test_mode = FrmAppHelper::get_post_param( 'testMode', '', 'absint' );
			return $test_mode ? 'test' : 'live';
		}

		return FrmSquareLiteAppHelper::active_mode();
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
			'merchant_id'         => get_option( self::get_merchant_id_option_name( $mode ) ),
			'server_password'     => get_option( self::get_server_side_token_option_name( $mode ) ),
			'client_password'     => get_option( self::get_client_side_token_option_name( $mode ) ),
			'frm_square_api_mode' => $mode,
		);
	}

	/**
	 * @return string|null
	 */
	public static function get_latest_error_from_square_api() {
		return self::$latest_error_from_square_api;
	}

	/**
	 * @param string $receipt_id
	 * @param string $mode The merchant environment, or auto.
	 *
	 * @return bool
	 */
	public static function refund_payment( $receipt_id, $mode = 'auto' ) {
		if ( 'auto' === $mode ) {
			$record = ( new FrmTransLitePayment() )->get_one_by( $receipt_id, 'receipt_id' );
			$mode   = isset( $record->test ) ? ( $record->test ? 'test' : 'live' ) : 'auto';
		}

		$data = self::post_with_authenticated_body( 'refund_payment', compact( 'receipt_id' ), $mode );
		return is_object( $data );
	}

	/**
	 * @param array $info
	 *
	 * @return false|object
	 */
	public static function create_subscription( $info ) {
		return self::post_with_authenticated_body( 'create_subscription', compact( 'info' ) );
	}

	/**
	 * @param bool   $force Whether to force refreshing the location id.
	 * @param string $mode  Either 'auto', 'live', or 'test'.
	 *
	 * @return false|string
	 */
	public static function get_location_id( $force = false, $mode = 'auto' ) {
		if ( ! $force ) {
			$location_id = get_option( self::get_location_id_option_name( $mode ) );

			if ( $location_id ) {
				return $location_id;
			}
		}

		$request_body = array();

		if ( 'auto' !== $mode ) {
			$request_body = self::get_body_for_mode( $mode );
		}

		$response = self::post_with_authenticated_body( 'get_location_id', $request_body );

		if ( is_object( $response ) ) {
			update_option( self::get_location_id_option_name( $mode ), $response->id, false );
			return $response->id;
		}

		return false;
	}

	/**
	 * @return array
	 */
	public static function get_unprocessed_event_ids() {
		$queue = self::get_event_queue( FrmSquareLiteAppHelper::active_mode() );
		return array_values( array_diff( $queue['ids'], $queue['other_mode_ids'] ) );
	}

	/**
	 * Get the queue in server order. Older servers only return event IDs.
	 *
	 * @since x.x
	 *
	 * @param string $mode The merchant environment.
	 *
	 * @return array
	 */
	public static function get_event_queue( $mode ) {
		$cursor = get_option( self::get_square_connect_option_name( 'last_processed_event_id', $mode ) );
		$body   = $cursor ? array( 'last_processed_event_id' => $cursor ) : array();
		$data   = self::post_with_authenticated_body( 'get_unprocessed_event_ids', $body, $mode );
		$other  = 'test' === $mode ? 'live' : 'test';
		return array(
			'ids'            => (array) ( $data->event_ids ?? array() ),
			'other_mode_ids' => (array) ( $data->events_by_mode->$other ?? array() ),
		);
	}

	/**
	 * @since x.x
	 *
	 * @param string $event_id The last consecutive completed event.
	 * @param string $mode The merchant environment.
	 *
	 * @return void
	 */
	public static function set_last_processed_event_id( $event_id, $mode ) {
		update_option( self::get_square_connect_option_name( 'last_processed_event_id', $mode ), $event_id, false );
	}

	/**
	 * @param string $event_id
	 * @param string $mode The merchant environment, or auto.
	 *
	 * @return false|object
	 */
	public static function get_event( $event_id, $mode = 'auto' ) {
		$mode      = 'auto' === $mode ? FrmSquareLiteAppHelper::active_mode() : $mode;
		$cache_key = $mode . '_' . $event_id;
		$event     = wp_cache_get( $cache_key, 'frm_square' );

		if ( is_object( $event ) ) {
			return $event;
		}

		$event = self::post_with_authenticated_body( 'get_event', compact( 'event_id' ), $mode );

		if ( false === $event || empty( $event->event ) ) {
			return false;
		}

		wp_cache_set( $cache_key, $event->event, 'frm_square' );

		return $event->event;
	}

	/**
	 * @param string $event_id
	 * @param string $mode The merchant environment, or auto.
	 *
	 * @return false|object
	 */
	public static function process_event( $event_id, $mode = 'auto' ) {
		return self::post_with_authenticated_body( 'process_event', compact( 'event_id' ), $mode );
	}

	/**
	 * @param string $payment_id
	 *
	 * @return false|object
	 */
	public static function get_payment( $payment_id ) {
		return self::post_with_authenticated_body( 'get_payment', compact( 'payment_id' ) );
	}

	/**
	 * @param string $payment_id
	 * @param string $mode The merchant environment, or auto.
	 *
	 * @return false|object
	 */
	public static function get_subscription_id_for_payment( $payment_id, $mode = 'auto' ) {
		return self::post_with_authenticated_body( 'get_subscription_id_for_payment', compact( 'payment_id' ), $mode );
	}

	/**
	 * @param string $subscription_id
	 * @param string $mode The merchant environment, or auto.
	 *
	 * @return bool
	 */
	public static function cancel_subscription( $subscription_id, $mode = 'auto' ) {
		if ( 'auto' === $mode ) {
			$record = ( new FrmTransLiteSubscription() )->get_one_by( $subscription_id, 'sub_id' );
			$mode   = isset( $record->test ) ? ( $record->test ? 'test' : 'live' ) : 'auto';
		}

		return false !== self::post_with_authenticated_body( 'cancel_subscription', compact( 'subscription_id' ), $mode );
	}

	/**
	 * @return void
	 */
	public static function handle_disconnect() {
		self::disconnect();
		self::reset_square_api_integration();
		FrmTransLiteAppHelper::trigger_gateway_disconnected_hook( 'square', self::get_mode_value_from_post() );
		wp_send_json_success();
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
	 * Delete every Square API option, calling when disconnecting.
	 *
	 * @return void
	 */
	public static function reset_square_api_integration() {
		$mode = self::get_mode_value_from_post();
		delete_option( self::get_square_connect_option_name( 'last_processed_event_id', $mode ) );
		delete_option( self::get_merchant_id_option_name( $mode ) );
		delete_option( self::get_server_side_token_option_name( $mode ) );
		delete_option( self::get_client_side_token_option_name( $mode ) );
		delete_option( self::get_merchant_currency_option_name( $mode ) );
		delete_option( self::get_location_id_option_name( $mode ) );
	}

	/**
	 * @param bool   $force
	 * @param string $mode
	 *
	 * @return false|string
	 */
	public static function get_merchant_currency( $force = false, $mode = 'auto' ) {
		if ( ! $force ) {
			$currency = get_option( self::get_merchant_currency_option_name( $mode ) );

			if ( $currency ) {
				return $currency;
			}
		}

		$request_body = array();

		if ( 'auto' !== $mode ) {
			$request_body = self::get_body_for_mode( $mode );
		}

		$response = self::post_with_authenticated_body( 'get_merchant_currency', $request_body );

		if ( is_object( $response ) && ! empty( $response->currency ) ) {
			update_option( self::get_merchant_currency_option_name( $mode ), $response->currency, false );
			return $response->currency;
		}

		return false;
	}

	/**
	 * @since 6.22
	 *
	 * @return bool
	 */
	public static function at_least_one_mode_is_setup() {
		return self::get_merchant_id( 'test' ) || self::get_merchant_id( 'live' );
	}

	/**
	 * Verify a site identifier is a match.
	 *
	 * @since 7.0 Moved the checks into FrmTransLiteConnectVerifyHelper.
	 *
	 * @return void
	 */
	public static function verify() {
		FrmTransLiteConnectVerifyHelper::handle_request( 'square' );
	}

	/**
	 * @param string $subscription_id
	 * @param string $mode The merchant environment, or auto.
	 *
	 * @return false|object
	 */
	public static function get_subscription( $subscription_id, $mode = 'auto' ) {
		$response = self::post_with_authenticated_body( 'get_subscription', array( 'subscription_id' => $subscription_id ), $mode );

		if ( is_object( $response ) && is_object( $response->subscription ) ) {
			return $response->subscription;
		}

		return false;
	}
}
