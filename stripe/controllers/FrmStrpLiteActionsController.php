<?php
if ( ! defined( 'ABSPATH' ) ) {
	die( 'You are not allowed to call this page directly.' );
}

class FrmStrpLiteActionsController extends FrmTransLiteActionsController {

	/**
	 * @var object|string|null A memoized value for the current Stripe customer object.
	 */
	private static $customer;

	/**
	 * Default style setting values, keyed the same as FrmStylesHelper::get_settings_for_output().
	 * Guarantees get_appearance_rules() and its border helpers always have every
	 * key present, including the no-form-context case where there's no style to read settings from.
	 *
	 * @since 7.0
	 *
	 * @var array
	 */
	private static $style_setting_defaults = array(
		'text_color'          => '',
		'font'                => '',
		'field_font_size'     => '',
		'text_color_disabled' => '',
		'required_color'      => '',
		'bg_color'            => '',
		'field_pad'           => '',
		'border_color'        => '',
		'field_border_style'  => '',
		'field_weight'        => '',
		'bg_color_active'     => '',
		'border_color_active' => '',
		'label_color'         => '',
		'font_size'           => '',
		'weight'              => '',
		'label_padding'       => '',
		'border_color_error'  => '',
		'field_shape_type'    => '',
		'field_border_width'  => '',
		'border_radius'       => '',
	);

	/**
	 * @since 6.22
	 *
	 * @param string             $callback
	 * @param array|false|object $field
	 *
	 * @return string
	 */
	public static function maybe_show_card( $callback, $field = false ) {
		if ( false === $field ) {
			// Pro isn't up to date.
			// Fallback to Stripe Lite if we do not know the form.
			// This way we do not display the default credit card field
			// when Pro is not up to version 6.21.
			return self::class . '::show_card';
		}

		$form_id = is_object( $field ) ? $field->form_id : $field['form_id'];
		$actions = self::get_actions_before_submit( $form_id );

		return $actions ? self::class . '::show_card' : $callback;
	}

	/**
	 * Override the credit card field HTML if there is a Stripe action.
	 *
	 * @since 6.5, introduced in v2.0 of the Stripe add on.
	 *
	 * @param array  $field
	 * @param string $field_name
	 * @param array  $atts
	 *
	 * @return void
	 */
	public static function show_card( $field, $field_name, $atts ) {
		$actions = self::get_actions_before_submit( $field['form_id'] );

		// Use the Pro function when there are no Stripe actions.
		// This is required for other gateways like Authorize.Net.
		if ( ! $actions && FrmLoadedProHelper::is_callable( 'FrmProCreditCardsController::show_in_form' ) ) {
			FrmProCreditCardsController::show_in_form( $field, $field_name, $atts );
		}

		$html_id = $atts['html_id'];
		include FrmStrpLiteAppHelper::plugin_path() . '/views/payments/card-field.php';
	}

	/**
	 * Get all published payment actions with the Stripe gateway that have an amount set.
	 *
	 * @since 6.5, introduced in v2.0 of the Stripe add on.
	 *
	 * @param int|string $form_id
	 *
	 * @return WP_Post[]
	 */
	public static function get_actions_before_submit( $form_id ) {
		$payment_actions = self::get_actions_for_form( $form_id );

		foreach ( $payment_actions as $k => $payment_action ) {
			$gateway   = $payment_action->post_content['gateway'];
			$is_stripe = $gateway === 'stripe' || ( is_array( $gateway ) && in_array( 'stripe', $gateway, true ) );

			if ( ! $is_stripe || empty( $payment_action->post_content['amount'] ) ) {
				unset( $payment_actions[ $k ] );
			}
		}

		return $payment_actions;
	}

	/**
	 * Check the Stripe link action for a form. There should only be one.
	 * We want to ignore $action->post_content['stripe_link'].
	 * This way any Stripe action will fall back to Stripe link when the Stripe add on is unavailable.
	 *
	 * @since 6.5, introduced in v3.0 of the Stripe add on.
	 *
	 * @param int|string $form_id
	 *
	 * @return false|WP_Post
	 */
	public static function get_stripe_link_action( $form_id ) {
		$actions = self::get_actions_before_submit( $form_id );
		return reset( $actions );
	}

	/**
	 * Trigger a Stripe payment after a form is submitted.
	 * This is called for both one time and recurring payments.
	 * It is also called when Stripe link is active but the Stripe payment is triggered instead with JavaScript.
	 *
	 * @param WP_Post  $action
	 * @param stdClass $entry
	 * @param mixed    $form
	 *
	 * @return array
	 */
	public static function trigger_gateway( $action, $entry, $form ) {
		$response = array(
			'success'      => false,
			'run_triggers' => false,
			'show_errors'  => true,
		);
		$atts     = compact( 'action', 'entry', 'form' );
		$amount   = self::prepare_amount( $action->post_content['amount'], $atts );

		// phpcs:ignore Universal.Operators.StrictComparisons
		if ( ! $amount || $amount == 000 ) {
			$response['error'] = __( 'Please specify an amount for the payment', 'formidable' );
			return $response;
		}

		$connection_error = FrmTransLiteAppHelper::get_gateway_connection_error( 'stripe' );

		if ( $connection_error ) {
			$response['error'] = $connection_error;
			return $response;
		}

		if ( self::shares_an_intent_with_an_earlier_action( $action, $form, $entry ) ) {
			// The form has one intent of each type, and an earlier action is charging it.
			// Leave the entry alone rather than failing on an intent that is already spoken for.
			$response['success']     = true;
			$response['show_errors'] = false;
			return $response;
		}

		$setup_intent = 'recurring' === $action->post_content['type'] ? self::get_posted_setup_intent( $form->id ) : false;
		$customer_id  = is_object( $setup_intent ) ? $setup_intent->customer : false;
		$customer     = self::set_customer_with_token( $atts, $customer_id );

		if ( ! is_object( $customer ) ) {
			$response['error'] = $customer;
			return $response;
		}

		$one_time_payment_args = compact( 'customer', 'form', 'entry', 'action', 'amount', 'setup_intent' );

		if ( ! FrmStrpLiteLinkController::create_pending_stripe_link_payment( $one_time_payment_args ) ) {
			$response['error'] = __( 'There was something wrong with the payment data.', 'formidable' );
			return $response;
		}

		$response['show_errors'] = false;
		return $response;
	}

	/**
	 * Check whether an earlier action is already charging the intent this action would use.
	 *
	 * Stripe Link actions share one intent of each type, so only one action can charge it. The
	 * action that charges is the first one whose conditional logic passes, which is the same rule
	 * the intent was priced with.
	 *
	 * This is a submit-time question, not a load-time one. By submission time every page has
	 * been reached, so it uses get_actions_sharing_intent() rather than get_intent_actions().
	 *
	 * @since 7.2
	 *
	 * @param WP_Post  $action
	 * @param stdClass $form
	 * @param stdClass $entry
	 *
	 * @return bool
	 */
	private static function shares_an_intent_with_an_earlier_action( $action, $form, $entry ) {
		$type       = FrmStrpLiteFormIntentHelper::get_intent_type( $action );
		$groups     = FrmStrpLiteFormIntentHelper::group_actions_by_intent_type( FrmStrpLiteFormIntentHelper::get_actions_sharing_intent( $form->id ) );
		$candidates = $groups[ $type ] ?? array();

		if ( count( $candidates ) < 2 ) {
			return false;
		}

		$active = FrmStrpLiteFormIntentHelper::get_active_action( $candidates, $entry );

		return $active && absint( $active->ID ) !== absint( $action->ID );
	}

	/**
	 * Get the customer id from a setup intent that was created for this submission.
	 * A Stripe Link subscription builds its subscription from the setup intent's customer,
	 * so reusing that customer here avoids creating a duplicate customer for guests.
	 *
	 * @since 6.35
	 *
	 * @param int|string $form_id
	 *
	 * @return false|string The Stripe customer id, or false if it can't be found.
	 */
	public static function get_customer_id_from_posted_setup_intents( $form_id ) {
		$intent = self::get_posted_setup_intent( $form_id );
		return is_object( $intent ) ? $intent->customer : false;
	}

	/**
	 * Retrieve and verify the posted setup intent once for customer and payment validation.
	 *
	 * @since 7.0
	 *
	 * @param int|string $form_id The submitted form id.
	 *
	 * @return false|object
	 */
	private static function get_posted_setup_intent( $form_id ) {
		$posted_intents = FrmStrpLiteAuth::get_payment_intents( 'frmintent' . $form_id );

		if ( ! is_array( $posted_intents ) || ! $posted_intents ) {
			return false;
		}

		$setup_intent_ids = array_filter(
			FrmStrpLiteFormIntentHelper::flatten_client_secrets( $posted_intents ),
			function ( $intent_id ) {
				return str_starts_with( $intent_id, 'seti_' );
			}
		);

		if ( ! $setup_intent_ids ) {
			return false;
		}

		$first_setup_intent_id = reset( $setup_intent_ids );
		$client_secret         = $first_setup_intent_id;
		$first_setup_intent_id = explode( '_secret_', $client_secret )[0];
		$setup_intent          = FrmStrpLiteAppHelper::call_stripe_helper_class( 'get_setup_intent', $first_setup_intent_id );

		if ( ! is_object( $setup_intent ) || $setup_intent->client_secret !== $client_secret || empty( $setup_intent->customer ) ) {
			return false;
		}

		return $setup_intent;
	}

	/**
	 * Set a customer object to $_POST['customer'] to use later.
	 *
	 * @param array        $atts        The action, entry, and form for the payment.
	 * @param false|string $customer_id The Stripe customer id when it is already known.
	 *
	 * @return object|string
	 */
	private static function set_customer_with_token( $atts, $customer_id = false ) {
		if ( isset( self::$customer ) ) {
			// It's an object if this isn't the first Stripe action running.
			return self::$customer;
		}

		$payment_info = array(
			'user_id' => FrmTransLiteAppHelper::get_user_id_for_current_payment(),
		);

		if ( $customer_id ) {
			$payment_info['customer_id'] = $customer_id;
		}

		if ( ! empty( $atts['action']->post_content['email'] ) ) {
			$payment_info['email'] = apply_filters( 'frm_content', $atts['action']->post_content['email'], $atts['form'], $atts['entry'] );
			$payment_info['email'] = self::replace_email_shortcode( $payment_info['email'] );
		}

		self::add_customer_name( $atts, $payment_info );

		$customer = FrmStrpLiteAppHelper::call_stripe_helper_class( 'get_customer', $payment_info );
		// Set for later use.
		self::$customer = $customer;

		return $customer;
	}

	/**
	 * Replace an [email] shortcode with the current user email.
	 *
	 * @since 7.2 This is public so the Stripe add on can reuse it.
	 *
	 * @param string $email
	 *
	 * @return string
	 */
	public static function replace_email_shortcode( $email ) {
		if ( ! str_contains( $email, '[email]' ) ) {
			return $email;
		}

		global $current_user;
		return str_replace(
			'[email]',
			! empty( $current_user->user_email ) ? $current_user->user_email : '',
			$email
		);
	}

	/**
	 * Set the customer name based on the mapped first and last name fields in the Stripe action.
	 *
	 * @since 6.5, introduced in v2.02 of the Stripe add on.
	 * @since 7.2 This is public so the Stripe add on can reuse it.
	 *
	 * @param array $atts
	 * @param array $payment_info
	 *
	 * @return void
	 */
	public static function add_customer_name( $atts, &$payment_info ) {
		if ( empty( $atts['action']->post_content['billing_first_name'] ) ) {
			return;
		}

		$name = '[' . $atts['action']->post_content['billing_first_name'] . ' show="first"]';

		if ( ! empty( $atts['action']->post_content['billing_last_name'] ) ) {
			$name .= ' [' . $atts['action']->post_content['billing_last_name'] . ' show="last"]';
		}

		$payment_info['name'] = apply_filters( 'frm_content', $name, $atts['form'], $atts['entry'] );
	}

	/**
	 * Get the trial period from the settings or from the connected entry.
	 *
	 * @since 6.5, introduced in v1.16 of the Stripe add on.
	 *
	 * @param array $atts Includes 'customer', 'entry', 'action', 'amount'.
	 *
	 * @return int The timestamp when the trial should end. 0 for no trial
	 */
	public static function get_trial_end_time( $atts ) {
		$settings = $atts['action']->post_content;

		if ( empty( $settings['trial_interval_count'] ) ) {
			return 0;
		}

		$trial = $settings['trial_interval_count'];

		if ( ! is_numeric( $trial ) ) {
			$trial = FrmTransLiteAppHelper::process_shortcodes(
				array(
					'value' => $trial,
					'entry' => $atts['entry'],
				)
			);
		}

		if ( ! $trial ) {
			return 0;
		}

		return strtotime( '+' . absint( $trial ) . ' days' );
	}

	/**
	 * Convert the amount from 10.00 to 1000.
	 *
	 * @param mixed $amount
	 * @param array $atts
	 *
	 * @return string
	 */
	public static function prepare_amount( $amount, $atts = array() ) {
		$amount   = parent::prepare_amount( $amount, $atts );
		$currency = self::get_currency_for_action( $atts );
		return number_format( $amount, $currency['decimals'], '', '' );
	}

	/**
	 * Add defaults for additional Stripe action options.
	 *
	 * @param array $defaults
	 *
	 * @return array
	 */
	public static function add_action_defaults( $defaults ) {
		// Stripe action options.
		$defaults['plan_id']     = '';
		$defaults['capture']     = '';
		$defaults['stripe_link'] = '';

		// PayPal action options.
		$defaults['product_name'] = '';
		$defaults['pay_later']    = '';

		return $defaults;
	}

	/**
	 * Print additional options for Stripe action settings.
	 *
	 * @param array $atts
	 *
	 * @return void
	 */
	public static function add_action_options( $atts ) {
		$form_action    = $atts['form_action'];
		$action_control = $atts['action_control'];
		include FrmStrpLiteAppHelper::plugin_path() . '/views/action-settings/options.php';
	}

	/**
	 * Filter Stripe action on save.
	 *
	 * @param array $settings
	 * @param array $action
	 *
	 * @return array
	 */
	public static function before_save_settings( $settings, $action ) {
		$settings['currency'] = strtolower( $settings['currency'] );

		// Gateway is a radio button but it should always be an array in the database for
		// compatibility with the payments submodule where it is a checkbox (when Authorize.Net is active).
		$settings['gateway'] = ! empty( $settings['gateway'] ) ? (array) $settings['gateway'] : array( 'stripe' );

		$is_stripe = in_array( 'stripe', $settings['gateway'], true );

		if ( ! $is_stripe ) {
			return $settings;
		}

		// In Lite Stripe link is always used.
		$settings['stripe_link'] = 1;

		return self::create_plans( $settings );
	}

	/**
	 * Create any required Stripe plans, used for subscriptions.
	 *
	 * @param array $settings
	 *
	 * @return array
	 */
	public static function create_plans( $settings ) {
		if ( $settings['type'] !== 'recurring' || strpos( $settings['amount'], ']' ) ) {
			// Don't create a plan for one time payments, or for actions with shortcodes in the value.
			$settings['plan_id'] = '';
			return $settings;
		}

		$plan_opts = FrmStrpLiteSubscriptionHelper::prepare_plan_options( $settings );

		// phpcs:ignore Universal.Operators.StrictComparisons
		if ( $plan_opts['id'] != $settings['plan_id'] ) {
			$settings['plan_id'] = FrmStrpLiteSubscriptionHelper::maybe_create_plan( $plan_opts );
		}

		return $settings;
	}

	/**
	 * Include settings in the plan description in order to make sure the correct plan is used.
	 *
	 * @param array $settings
	 *
	 * @return string
	 */
	public static function create_plan_id( $settings ) {
		$amount = self::prepare_amount( $settings['amount'], $settings );
		$parts  = array(
			sanitize_title_with_dashes( $settings['description'] ),
			$amount,
			$settings['interval_count'] . $settings['interval'],
			$settings['currency'],
		);

		if ( isset( $settings['trial_interval_count'] ) && '' !== $settings['trial_interval_count'] ) {
			// Include the trial so two actions that differ only by trial length don't share a plan.
			$parts[] = $settings['trial_interval_count'];
		}

		return implode( '_', $parts );
	}

	/**
	 * Load the scripts on the first page of a form with a credit card field.
	 *
	 * Every Stripe Lite action uses Stripe Link, which turns on AJAX submit for the form
	 * (see FrmStrpLiteLinkController::force_ajax_submit_for_stripe_link()), so a later page with the
	 * Payment field arrives with AJAX and needs the scripts from the first page.
	 *
	 * @param array $params
	 *
	 * @return void
	 */
	public static function maybe_load_scripts( $params ) {
		// phpcs:ignore Universal.Operators.StrictComparisons
		if ( $params['form_id'] == $params['posted_form_id'] ) {
			// This form has already been posted, so we aren't on the first page.
			return;
		}

		$form = FrmForm::getOne( $params['form_id'] );

		if ( ! $form ) {
			return;
		}

		$credit_card_field = FrmField::getAll(
			array(
				'fi.form_id' => $form->id,
				'type'       => 'credit_card',
			)
		);

		if ( ! $credit_card_field ) {
			return;
		}

		self::load_scripts( (int) $form->id );
	}

	/**
	 * Load front end JavaScript for a Stripe form.
	 *
	 * @param int $form_id
	 *
	 * @return void
	 */
	public static function load_scripts( $form_id ) {
		if ( FrmAppHelper::is_admin_page( 'formidable-entries' ) ) {
			return;
		}

		if ( wp_script_is( 'formidable-stripe', 'enqueued' ) ) {
			return;
		}

		$stripe_connect_is_setup = FrmStrpLiteConnectHelper::stripe_connect_is_setup();

		if ( ! $stripe_connect_is_setup ) {
			return;
		}

		if ( ! $form_id || ! is_int( $form_id ) ) {
			_doing_it_wrong( __METHOD__, '$form_id parameter must be a non-zero integer', '6.5' );
			return;
		}

		$settings    = FrmStrpLiteAppHelper::get_settings();
		$publishable = $settings->get_active_publishable_key();

		wp_register_script(
			'stripe',
			'https://js.stripe.com/v3/',
			array(),
			'3.0',
			false
		);

		$suffix       = FrmAppHelper::js_suffix();
		$dependencies = array( 'stripe', 'formidable', 'jquery' );

		if ( '.min' === $suffix && is_readable( FrmAppHelper::plugin_path() . '/js/frmstrp.min.js' ) ) {
			// Use the combined file if it is available.
			$script_url = FrmAppHelper::plugin_url() . '/js/frmstrp.min.js';
		} else {
			if ( ! $suffix && ! is_readable( FrmStrpLiteAppHelper::plugin_path() . 'js/frmstrp.js' ) ) {
				// The unminified file is not included in releases so force the minified script.
				$suffix = '.min';
			}

			$script_url = FrmStrpLiteAppHelper::plugin_url() . 'js/frmstrp' . $suffix . '.js';
		}

		if ( self::script_needs_pro_script( $suffix ) ) {
			$dependencies[] = 'formidablepro';
		}

		$action_settings = self::prepare_settings_for_js( $form_id );
		$found_gateway   = false;

		foreach ( $action_settings as &$action ) {
			$gateways = $action['gateways'];

			if ( ! $gateways || in_array( 'stripe', (array) $gateways, true ) ) {
				$found_gateway = true;
			}

			if ( ! empty( $action['layout'] ) && ! in_array( $action['layout'], array( 'accordion', 'tabs' ), true ) ) {
				$action['layout'] = '';
			}
		}
		unset( $action );

		if ( ! $found_gateway ) {
			return;
		}

		wp_enqueue_script(
			'formidable-stripe',
			$script_url,
			$dependencies,
			FrmAppHelper::plugin_version(),
			false
		);

		$style_settings = self::get_style_settings_for_form( $form_id );
		$stripe_vars    = array(
			'publishable_key'   => $publishable,
			'https_error'       => __( 'Stripe payments require HTTPS. Please use a secure URL or contact the site administrator.', 'formidable' ),
			'load_error'        => __( 'The payment form could not load. Please turn off any content blocker for this page or try again later.', 'formidable' ),
			'default_error'     => __( 'Something went wrong. Please check the form and try again.', 'formidable' ),
			// Used under the Stripe email when the mapped Email field has no message of its own.
			'email_blank_msg'   => __( 'Email cannot be blank.', 'formidable' ),
			'email_invalid_msg' => __( 'Email is invalid.', 'formidable' ),
			'form_id'           => $form_id,
			'nonce'             => wp_create_nonce( 'frm_strp_ajax' ),
			'ajax'              => esc_url_raw( FrmAppHelper::get_ajax_url() ),
			'settings'          => $action_settings,
			'locale'            => self::get_locale(),
			'baseFontSize'      => $style_settings['field_font_size'],
			'appearanceRules'   => self::get_appearance_rules( $style_settings ),
			'account_id'        => FrmStrpLiteConnectHelper::get_account_id(),
		);

		wp_localize_script( 'formidable-stripe', 'frm_stripe_vars', $stripe_vars );
	}

	/**
	 * Check if the Stripe script has to load after Pro's script. That is the case when Pro is
	 * loaded and its script is a separate file, rather than part of the combined file.
	 *
	 * @since x.x
	 *
	 * @param string $suffix The script suffix, '.min' or empty.
	 *
	 * @return bool
	 */
	private static function script_needs_pro_script( $suffix ) {
		if ( ! FrmLoadedProHelper::class_exists( 'FrmProStrpLiteController' ) ) {
			return false;
		}

		return $suffix ? ! FrmProAppController::has_combo_js_file() : true;
	}

	/**
	 * Pass the fields an action's conditional logic reads to JavaScript.
	 *
	 * A change to any of them can select a different action, and so a different intent or amount,
	 * even when no amount uses a field shortcode.
	 *
	 * @since 7.2
	 *
	 * @param array   $js_vars        The action settings passed to JavaScript.
	 * @param WP_Post $payment_action The payment action the settings belong to.
	 *
	 * @return array
	 */
	public static function add_logic_fields_to_js_vars( $js_vars, $payment_action ) {
		$js_vars['logic_fields'] = FrmStrpLiteFormIntentHelper::get_logic_field_ids( $payment_action );
		return $js_vars;
	}

	/**
	 * Get and format the style settings for JavaScript to use with the get_appearance_rules function.
	 *
	 * @since 6.5, introduced in v3.0 of the Stripe add on.
	 * @since 7.2 This is public so the Stripe add on can reuse it.
	 *
	 * @param mixed $form_id
	 *
	 * @return array
	 */
	public static function get_style_settings_for_form( $form_id ) {
		if ( ! $form_id ) {
			return self::$style_setting_defaults;
		}

		$style = FrmStylesController::get_form_style( $form_id );

		if ( ! $style ) {
			return self::$style_setting_defaults;
		}

		$settings   = FrmStylesHelper::get_settings_for_output( $style );
		$disallowed = array( ';', ':', '!important' );

		foreach ( $settings as $k => $s ) {
			if ( is_string( $s ) ) {
				$settings[ $k ] = str_replace( $disallowed, '', $s );
			}
		}

		return wp_parse_args( $settings, self::$style_setting_defaults );
	}

	/**
	 * Get the style rules for Stripe link Authentication and Payment elements.
	 * These settings get set to frm_stripe_vars.appearanceRules.
	 * They're in the format that Stripe accepts.
	 * Documentation for Appearance rules can be found at https://stripe.com/docs/elements/appearance-api?platform=web#rules
	 *
	 * @since 6.5, introduced in v3.0 of the Stripe add on.
	 * @since 7.2 This is public so the Stripe add on can reuse it.
	 *
	 * @param array $settings
	 *
	 * @return array
	 */
	public static function get_appearance_rules( $settings ) {
		$rules = array(
			'.Input'              => array(
				'fontFamily'      => $settings['font'],
				'color'           => $settings['text_color'],
				'backgroundColor' => $settings['bg_color'],
				'padding'         => $settings['field_pad'],
				'lineHeight'      => 1.3,
				'borderColor'     => $settings['border_color'],
				'borderWidth'     => self::get_border_width( $settings ),
				'borderStyle'     => $settings['field_border_style'],
				'borderRadius'    => self::get_border_radius( $settings ),
				'fontWeight'      => $settings['field_weight'],
			),
			'.Input::placeholder' => array(
				'color' => $settings['text_color_disabled'],
			),
			'.Input:focus'        => array(
				'backgroundColor' => $settings['bg_color_active'],
				'borderColor'     => $settings['border_color_active'],
			),
			'.Label'              => array(
				'fontFamily'   => $settings['font'],
				'color'        => $settings['label_color'],
				'fontSize'     => $settings['font_size'],
				'fontWeight'   => $settings['weight'],
				'padding'      => $settings['label_padding'],
				'marginBottom' => 0,
			),
			'.Error'              => array(
				'color' => $settings['border_color_error'],
			),
		);

		if ( '' === (string) $settings['font'] ) {
			// Leave the font out so Stripe uses its default stack instead of an empty value.
			unset( $rules['.Input']['fontFamily'], $rules['.Label']['fontFamily'] );
		}

		/*
		 * Filters the appearance rules for Stripe elements.
		 *
		 * @since 6.21
		 *
		 * @param array $rules
		 * @param array $settings
		 */
		return apply_filters( 'frm_stripe_appearance_rules', $rules, $settings );
	}

	/**
	 * Get the border width for Stripe elements.
	 *
	 * @since 6.21
	 * @since 7.2 This is public so the Stripe add on can reuse it.
	 *
	 * @param array $settings
	 *
	 * @return string
	 */
	public static function get_border_width( $settings ) {
		if ( ! empty( $settings['field_shape_type'] ) && 'underline' === $settings['field_shape_type'] ) {
			return '0 0 ' . $settings['field_border_width'] . ' 0';
		}
		return $settings['field_border_width'];
	}

	/**
	 * Get the border radius for Stripe elements.
	 *
	 * @since 6.21
	 * @since 7.2 This is public so the Stripe add on can reuse it.
	 *
	 * @param array $settings
	 *
	 * @return string
	 */
	public static function get_border_radius( $settings ) {
		if ( ! empty( $settings['field_shape_type'] ) ) {
			switch ( $settings['field_shape_type'] ) {
				case 'underline':
				case 'regular':
					return '0px';
				case 'circle':
					return '30px';
			}
		}
		return $settings['border_radius'];
	}

	/**
	 * Get the language to use for Stripe elements.
	 *
	 * @since 6.5, introduced in v2.0 of the Stripe add on.
	 * @since 7.2 This is public so the Stripe add on can reuse it.
	 *
	 * @return string
	 */
	public static function get_locale() {
		$allowed = array( 'ar', 'da', 'de', 'en', 'es', 'fi', 'fr', 'he', 'it', 'ja', 'nl', 'no', 'pl', 'ru', 'sv', 'zh' );
		$current = get_locale();
		$parts   = explode( '_', $current );
		$part    = strtolower( $parts[0] );
		return in_array( $part, $allowed, true ) ? $part : 'auto';
	}

	/**
	 * If the names are being used on the CC fields,
	 * make sure it doesn't prevent the submission if Stripe has approved.
	 *
	 * @since 6.7.1
	 *
	 * @param array    $errors
	 * @param stdClass $field
	 * @param array    $values
	 *
	 * @return array
	 */
	public static function remove_cc_validation( $errors, $field, $values ) {
		$has_processed = isset( $_POST[ 'frmintent' . $field->form_id ] ); // phpcs:ignore WordPress.Security.NonceVerification.Missing

		if ( ! $has_processed ) {
			return $errors;
		}

		return FrmTransLiteActionsController::remove_cc_errors( $errors, $field );
	}

	/**
	 * Resolve the payment action that created a payment row.
	 *
	 * Use the action recorded on the payment, even if the form settings changed after submission.
	 *
	 * @since 7.0
	 *
	 * @param object $payment A row from the payments table.
	 *
	 * @return false|WP_Post
	 */
	public static function get_action_for_payment( $payment ) {
		if ( empty( $payment->action_id ) ) {
			return false;
		}

		$action = FrmFormAction::get_single_action_type( (int) $payment->action_id, 'payment' );

		return is_object( $action ) ? $action : false;
	}
}
