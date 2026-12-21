<?php
if ( ! defined( 'ABSPATH' ) ) {
	die( 'You are not allowed to call this page directly.' );
}

class FrmStrpLiteAuth {

	/**
	 * All of the form IDs with payment details in the URL params will be included in this array.
	 *
	 * @var array
	 */
	private static $form_ids = array();

	/**
	 * If returning from Stripe to authorize a payment, show the message.
	 * This is used for 3D secure and for Stripe link.
	 *
	 * @since 6.5, introduced in v2.0 of the Stripe add on.
	 *
	 * @param string $html Form HTML that gets filtered through frm_filter_final_form.
	 *
	 * @return string
	 */
	public static function maybe_show_message( $html ) {
		$link_error = FrmAppHelper::simple_get( 'frm_link_error' );

		if ( $link_error ) {
			$message = '<div class="frm_error_style">' . self::get_message_for_stripe_link_code( $link_error ) . '</div>';
			self::insert_error_message( $message, $html );
			return $html;
		}

		$form_id = self::check_html_for_form_id_match( $html );

		if ( false === $form_id ) {
			return $html;
		}

		$details = FrmStrpLiteUrlParamHelper::get_details_for_form( $form_id );

		if ( ! is_array( $details ) ) {
			return $html;
		}

		$atts = array(
			'fields' => FrmFieldsHelper::get_form_fields( $form_id ),
			'entry'  => $details['entry'],
		);
		self::prepare_success_atts( $atts );

		$intent = $details['intent'];

		if ( self::intent_has_failed_status( $intent ) ) {
			$error   = ! empty( $intent->last_payment_error->message ) ? $intent->last_payment_error->message : self::get_message_for_stripe_link_code( 'payment_failed' );
			$message = '<div class="frm_error_style">' . esc_html( $error ) . '</div>';
			self::insert_error_message( $message, $html );
			return $html;
		}

		if ( ! self::intent_went_through( $intent ) ) {
			// 3D Secure or confirmation was not finished, so the success message would be wrong.
			$message = '<div class="frm_error_style">' . esc_html( self::get_message_for_stripe_link_code( 'did_not_complete' ) ) . '</div>';
			self::insert_error_message( $message, $html );
			return $html;
		}

		$intent_is_processing = 'processing' === $intent->status;

		if ( $intent_is_processing ) {
			// Append an additional processing message to the end of the success message.
			$filter = function ( $message ) {
				$stripe_settings = FrmStrpLiteAppHelper::get_settings();
				return $message . ( '<p>' . esc_html( $stripe_settings->settings->processing_message ) . '</p>' );
			};
			add_filter( 'frm_content', $filter );
		}

		ob_start();
		FrmFormsController::run_on_submit_actions( $atts );
		$message = ob_get_clean();

		// Clean up the filter we added above so no other success messages get altered if there are multiple forms.
		if ( $intent_is_processing ) {
			remove_filter( 'frm_content', $filter );
		}

		return $message;
	}

	/**
	 * @param int|string $form_id
	 *
	 * @return array|false
	 */
	private static function check_request_params( $form_id ) {
		if ( ! FrmStrpLiteAppHelper::stripe_is_configured() ) {
			return false;
		}

		$details = FrmStrpLiteUrlParamHelper::get_details_for_form( $form_id );

		if ( ! is_array( $details ) ) {
			return false;
		}

		self::$form_ids[] = $form_id;

		return $details;
	}

	/**
	 * The frm_filter_final_form filter only passes form HTML as a string.
	 * To determine which form is being filtered, this function checks for the
	 * hidden form_id input. If there is a match, it returns the matching form id.
	 *
	 * @since 6.5
	 *
	 * @param string $html
	 *
	 * @return false|int Matching form id or false if there is no match.
	 */
	private static function check_html_for_form_id_match( $html ) {
		foreach ( self::$form_ids as $form_id ) {
			$substring = '<input type="hidden" name="form_id" value="' . $form_id . '"';

			if ( str_contains( $html, $substring ) ) {
				return $form_id;
			}
		}

		return false;
	}

	/**
	 * Translate an error code into a readable message for the front end.
	 * FrmStrpLiteLinkRedirectHelper uses these codes to redirect errors that are then handled in self::maybe_show_message.
	 *
	 * @since 6.5, introduced in v3.0 of the Stripe add on.
	 *
	 * @param string $code
	 *
	 * @return string
	 */
	private static function get_message_for_stripe_link_code( $code ) {
		switch ( $code ) {
			case 'intent_does_not_exist':
				return __( 'Payment intent does not exist.', 'formidable' );
			case 'unable_to_verify':
				return __( 'Unable to verify payment intent.', 'formidable' );
			case 'did_not_complete':
				return __( 'Payment did not complete.', 'formidable' );
			case 'no_payment_record':
				return __( 'Unable to find record of payment.', 'formidable' );
			case 'no_entry_found':
				return __( 'This form submission does not exist.', 'formidable' );
			case 'no_stripe_link_action':
				return __( 'This form is not configured for Stripe link payments.', 'formidable' );
			case 'create_subscription_failed':
				return __( 'Something went wrong when trying to create a subscription.', 'formidable' );
			case 'payment_failed':
				return __( 'Payment was not successfully processed.', 'formidable' );
			case 'amount_mismatch':
				return __( 'The payment amount does not match the expected amount.', 'formidable' );
		}
		return '';
	}

	/**
	 * Add the parameters the receiving functions are expecting.
	 *
	 * @since 6.5, introduced in v2.0 of the Stripe add on.
	 *
	 * @param array $atts
	 *
	 * @return void
	 */
	private static function prepare_success_atts( &$atts ) {
		$atts['form']        = FrmForm::getOne( $atts['entry']->form_id );
		$atts['entry_id']    = $atts['entry']->id;
		$opt                 = 'success_action';
		$atts['conf_method'] = ! empty( $atts['form']->options[ $opt ] ) ? $atts['form']->options[ $opt ] : 'message';

		$actions = FrmFormsController::get_met_on_submit_actions( $atts, 'create' );

		if ( ! $actions ) {
			return;
		}

		$action = reset( $actions );

		if ( ! empty( $action->post_content['success_action'] ) && 'message' === $action->post_content['success_action'] ) {
			$atts['conf_method'] = $action->post_content['success_action'];
		}
	}

	/**
	 * Insert a message/error where the form styling will be applied.
	 *
	 * @since 6.5, introduced in v2.0 of the Stripe add on.
	 *
	 * @param string $message Message.
	 * @param string $form    Form.
	 *
	 * @return void
	 */
	private static function insert_error_message( $message, &$form ) {
		$add_after = '<fieldset>';
		$pos       = strpos( $form, $add_after );

		if ( $pos !== false ) {
			$form = substr_replace( $form, $add_after . $message, $pos, strlen( $add_after ) );
		}
	}

	/**
	 * Include the token if going between pages.
	 *
	 * @param object $form The form being submitted.
	 *
	 * @return void
	 */
	public static function add_hidden_token_field( $form ) {
		$posted_form = FrmAppHelper::get_param( 'form_id', 0, 'post', 'absint' );

		if ( $posted_form !== (int) $form->id || FrmFormsController::just_created_entry( $form->id ) ) {
			// Check to make sure the correct form was submitted.
			// Was an entry already created and the form should be loaded fresh?

			$intents = self::maybe_create_intents( $form->id );
			self::include_intents_in_form( $intents, $form );

			return;
		}

		$intents = self::get_payment_intents( 'frmintent' . $form->id );

		if ( $intents ) {
			self::update_intent_pricing( $form->id, $intents, $_POST ); // phpcs:ignore WordPress.Security.NonceVerification.Missing
		} else {
			$intents = self::maybe_create_intents( $form->id );
		}

		self::include_intents_in_form( $intents, $form );
	}

	/**
	 * Include hidden fields with payment intent IDs in the form.
	 *
	 * @since 6.5, introduced in v2.02 of the Stripe add on.
	 * @since 7.2 Marks the intent that may be confirmed with data-active.
	 *
	 * @param array    $intents
	 * @param stdClass $form
	 *
	 * @return void
	 */
	private static function include_intents_in_form( $intents, $form ) {
		foreach ( $intents as $intent ) {
			if ( is_array( $intent ) ) {
				$id     = $intent['id'];
				$action = $intent['action'] ?? '';
				$active = ! empty( $intent['active'] );
			} else {
				$id     = $intent;
				$action = '';
				$active = false;
			}

			// data-active marks the one intent that may be confirmed. A form with both a one time
			// and a recurring Stripe action has two intents, and mounting the wrong one would
			// charge the wrong thing.
			$params = array(
				'type'        => 'hidden',
				'name'        => 'frmintent' . $form->id . '[]',
				'value'       => $id,
				'data-action' => $action,
				'data-active' => $active ? '1' : '0',
			);

			echo '<input';
			FrmAppHelper::array_to_html_params( $params, true );
			echo ' />';
		}//end foreach
	}

	/**
	 * Check POST data for payment intents.
	 *
	 * @since 6.5, introduced in v2.0 of the Stripe add on.
	 *
	 * @param string $name
	 *
	 * @return mixed
	 */
	public static function get_payment_intents( $name ) {
		// phpcs:ignore WordPress.Security.NonceVerification.Missing
		if ( ! isset( $_POST[ $name ] ) ) {
			return array();
		}

		// phpcs:ignore WordPress.Security.ValidatedSanitizedInput.MissingUnslash, WordPress.Security.ValidatedSanitizedInput.InputNotSanitized, WordPress.Security.NonceVerification.Missing
		$intents = $_POST[ $name ];
		FrmAppHelper::sanitize_value( 'sanitize_text_field', $intents );
		return $intents;
	}

	/**
	 * Update pricing before authorizing.
	 *
	 * @since 6.5, introduced in v2.0 of the Stripe add on.
	 *
	 * @return void
	 */
	public static function update_intent_ajax() {
		check_ajax_referer( 'frm_strp_ajax', 'nonce' );

		$form    = self::get_formatted_form_data();
		$form_id = absint( $form['form_id'] ?? 0 );
		$intents = self::get_posted_intents( $form );

		if ( ! $intents ) {
			wp_die();
		}

		if ( is_array( $intents ) ) {
			foreach ( $intents as $k => $intent ) {
				if ( is_array( $intent ) && isset( $intent[ $k ] ) ) {
					$intents[ $k ] = $intent[ $k ];
				}
			}
		} else {
			$intents = array( $intents );
		}

		self::update_intent_pricing( $form_id, $intents, $form );

		wp_send_json_success( array( 'intents' => $intents ) );
	}

	/**
	 * Update pricing on page turn and non-ajax validation.
	 *
	 * Each intent is priced from the action its conditional logic currently selects, and the
	 * intent of the one action that is paying is marked active, so the browser mounts and confirms
	 * the right one.
	 *
	 * @since 6.5, introduced in v2.0 of the Stripe add on.
	 * @since 7.2 Prices from the action selected by conditional logic, and reports which intent is active.
	 *
	 * @param int|string $form_id
	 * @param array      $intents   Passed by reference. Each entry becomes an array describing the intent.
	 * @param array      $form_data
	 *
	 * @return void
	 */
	private static function update_intent_pricing( $form_id, &$intents, $form_data ) {
		if ( ! isset( $form_data['form_id'] ) || absint( $form_data['form_id'] ) !== (int) $form_id ) {
			return;
		}

		$actions = FrmStrpLiteFormIntentHelper::get_intent_actions( $form_id );

		if ( ! $actions || ! $intents ) {
			return;
		}

		try {
			if ( ! FrmStrpLiteAppHelper::call_stripe_helper_class( 'initialize_api' ) ) {
				return;
			}
		} catch ( Exception $e ) {
			// Intent was not created.
			return;
		}

		$form   = FrmForm::getOne( $form_id );
		$entry  = self::generate_false_entry( $form_data, $form_id );
		$groups = FrmStrpLiteFormIntentHelper::group_actions_by_intent_type( $actions );

		// Which single action is paying, so the browser can mount the matching intent. A change to
		// a logic field can move this between a payment and a setup intent.
		$paying_action = FrmStrpLiteFormIntentHelper::get_active_action( $actions, $entry );

		foreach ( $intents as $k => $intent ) {
			$intents[ $k ] = FrmStrpLiteFormIntentHelper::update_pricing_for_intent( $intent, compact( 'form', 'form_id', 'entry', 'groups', 'paying_action' ) );
		}
	}

	/**
	 * Create an entry object with posted values.
	 *
	 * @since 6.5, introduced in v2.0 of the Stripe add on.
	 * @since 7.2 Takes a form id, so conditional logic can be read against the entry.
	 *
	 * @param array      $form_data
	 * @param int|string $form_id   Used when the form data has no form id of its own.
	 *
	 * @return stdClass
	 */
	private static function generate_false_entry( $form_data, $form_id = 0 ) {
		$entry           = new stdClass();
		$entry->post_id  = 0;
		$entry->id       = 0;
		$entry->item_key = '';
		$entry->ip       = '';
		$entry->form_id  = $form_id;
		$entry->metas    = array();

		foreach ( $form_data as $k => $v ) {
			$k = sanitize_text_field( stripslashes( $k ) );
			$v = wp_unslash( $v );

			if ( $k !== 'item_meta' ) {
				FrmAppHelper::sanitize_value( 'wp_kses_post', $v );
				$entry->{$k} = $v;
				continue;
			}

			foreach ( $v as $f => $value ) {
				FrmAppHelper::sanitize_value( 'wp_kses_post', $value );
				$entry->metas[ absint( $f ) ] = $value;
			}
		}

		return $entry;
	}

	/**
	 * Reformat the form data in name => value array.
	 *
	 * @since 6.5, introduced in v2.0 of the Stripe add on.
	 *
	 * @param array $form
	 *
	 * @return void
	 */
	private static function format_form_data( &$form ) {
		$formatted = array();

		foreach ( $form as $input ) {
			$key = $input['name'];

			if ( ! isset( $formatted[ $key ] ) ) {
				$formatted[ $key ] = $input['value'];
				continue;
			}

			if ( is_array( $formatted[ $key ] ) ) {
				$formatted[ $key ][] = $input['value'];
			} else {
				$formatted[ $key ] = array( $formatted[ $key ], $input['value'] );
			}
		}

		parse_str( http_build_query( $formatted ), $form );
	}

	/**
	 * Create intents on form load when required.
	 * This only happens in two cases: For stripe link, and when processing a one-time payment before the entry is created.
	 *
	 * @since 6.5, introduced in v2.0 of the Stripe add on.
	 *
	 * @param int|string $form_id
	 *
	 * @return array
	 */
	private static function maybe_create_intents( $form_id ) {
		$intents = array();
		$details = self::check_request_params( $form_id );

		if ( is_array( $details ) ) {
			$payment        = $details['payment'];
			$intent         = $details['intent'];
			$payment_failed = self::payment_failed( $payment, $intent );

			// Exit early if the request params are set.
			// This way an extra payment intent isn't created for Stripe Link.
			if ( ! $payment_failed ) {
				return $intents;
			}
		}

		if ( ! FrmStrpLiteAppHelper::call_stripe_helper_class( 'initialize_api' ) ) {
			// Stripe is not configured, so don't create intents.
			return $intents;
		}

		$actions = FrmStrpLiteFormIntentHelper::get_intent_actions( $form_id );

		if ( ! $actions ) {
			return $intents;
		}

		$form = FrmForm::getOne( $form_id );
		// phpcs:ignore WordPress.Security.NonceVerification.Missing
		$entry  = self::generate_false_entry( $_POST, $form_id );
		$groups = FrmStrpLiteFormIntentHelper::group_actions_by_intent_type( $actions );

		// Each group gets one intent shared by its actions, but only one action on the form is
		// paying, so only one of those intents may be confirmed. The browser has to be told which.
		$paying_action = FrmStrpLiteFormIntentHelper::get_active_action( $actions, $entry );

		foreach ( $groups as $type => $candidates ) {
			$action = FrmStrpLiteFormIntentHelper::get_active_action( $candidates, $entry );

			if ( ! $action ) {
				continue;
			}

			$active = $paying_action && absint( $paying_action->ID ) === absint( $action->ID );

			if ( is_array( $details ) && self::can_reuse_failed_intent( $details['intent'], $type ) ) {
				// Reuse the intent from the failed attempt so retrying does not leave another one behind.
				$intents[] = array(
					'id'     => $details['intent']->client_secret,
					'action' => $action->ID,
					'active' => $active,
				);
				continue;
			}

			$intent = self::create_intent(
				self::action_with_prepared_amount( $action, $form ),
				compact( 'form_id', 'candidates' )
			);

			if ( ! is_object( $intent ) ) {
				// A non-object is a string error message.
				// The error gets logged to results.log so we can just skip it.
				// Reasons it could fail is because a payment method type was specified that will not work.
				// A payment method type may not work because of a currency conflict, or because it isn't enabled.
				// Or the payment method type could be an incorrect value.
				// When using Stripe Connect, the error will just say "Unable to create intent".
				// In this case, you can find the full error message in the Stripe dashboard.
				continue;
			}

			$intents[] = array(
				'id'     => $intent->client_secret,
				'action' => $action->ID,
				'active' => $active,
			);
		}//end foreach

		return $intents;
	}

	/**
	 * Create a payment intent for Stripe link or when processing a payment before the entry is created.
	 *
	 * @since 3.0 This code was moved out of self::maybe_create_intents into a new function.
	 * @since 7.2 Takes the actions sharing the intent so they can all be recorded on it.
	 *
	 * @param WP_Post $action The action the intent is priced from, with a prepared amount.
	 * @param array   $atts {
	 *     Optional. Details of the intent being shared.
	 *
	 *     @type int|string $form_id
	 *     @type array      $candidates Every action that may end up using this intent.
	 * }
	 *
	 * @return mixed
	 */
	private static function create_intent( $action, $atts = array() ) {
		$amount   = $action->post_content['amount'];
		$currency = $action->post_content['currency'];

		// phpcs:ignore Universal.Operators.StrictComparisons
		if ( $amount == '000' ) {
			// Create the intent when the form loads.
			$amount = in_array( strtolower( $currency ), array( 'aud', 'cad', 'eur', 'gbp', 'usd' ), true ) ? 100 : 1000;
		}

		if ( 'recurring' === $action->post_content['type'] ) {
			$payment_method_types = FrmStrpLitePaymentTypeHandler::get_payment_method_types( $action );
			return self::create_setup_intent( $payment_method_types );
		}

		$new_charge = array(
			'amount'   => $amount,
			'currency' => $currency,
			'metadata' => self::prepare_intent_metadata( $action, $atts ),
		);

		$new_charge = self::maybe_add_statement_descriptor( $new_charge );

		if ( FrmStrpLitePaymentTypeHandler::should_use_automatic_payment_methods( $action ) ) {
			$new_charge['automatic_payment_methods'] = array( 'enabled' => true );
		} else {
			$payment_method_types               = FrmStrpLitePaymentTypeHandler::get_payment_method_types( $action );
			$new_charge['payment_method_types'] = $payment_method_types;
		}

		return FrmStrpLiteAppHelper::call_stripe_helper_class( 'create_intent', $new_charge );
	}

	/**
	 * Check if the intent from a failed attempt can be reused instead of creating another one.
	 *
	 * @since 7.2
	 *
	 * @param object $intent
	 * @param string $type   The intent type the form needs.
	 *
	 * @return bool
	 */
	private static function can_reuse_failed_intent( $intent, $type ) {
		if ( ! self::intent_has_failed_status( $intent ) ) {
			return false;
		}

		return FrmStrpLiteFormIntentHelper::get_intent_type_for_id( $intent->id ) === $type;
	}

	/**
	 * Copy an action with its amount prepared for Stripe.
	 *
	 * The action objects come out of a cache shared with the rest of the request, so the amount is
	 * set on a copy rather than on the cached post.
	 *
	 * @since 7.2
	 *
	 * @param WP_Post  $action
	 * @param stdClass $form
	 *
	 * @return WP_Post
	 */
	private static function action_with_prepared_amount( $action, $form ) {
		$action = clone $action;

		$action->post_content['amount'] = self::get_amount_before_submit( compact( 'action', 'form' ) );

		return $action;
	}

	/**
	 * Build the metadata for a new intent.
	 *
	 * @since 7.2
	 *
	 * @param WP_Post $action
	 * @param array   $atts   Includes 'form_id' and 'candidates' when the intent is shared.
	 *
	 * @return array
	 */
	private static function prepare_intent_metadata( $action, $atts ) {
		if ( empty( $atts['candidates'] ) ) {
			// Keep the shape used before an intent could be shared between actions.
			return array( 'action' => $action->ID );
		}

		return FrmStrpLiteFormIntentHelper::prepare_intent_metadata( $atts['form_id'], $action, $atts['candidates'] );
	}

	/**
	 * Add the statement descriptor to the intent data, if it is valid.
	 *
	 * @param array $intent_data
	 *
	 * @return array
	 */
	private static function maybe_add_statement_descriptor( $intent_data ) {
		$statement_descriptor = self::get_statement_descriptor();

		if ( false !== $statement_descriptor ) {
			$intent_data['statement_descriptor'] = $statement_descriptor;
		}

		return $intent_data;
	}

	/**
	 * Get the statement descriptor for a payment intent.
	 *
	 * @since 6.23
	 *
	 * @return false|string False if the statement descriptor is not valid.
	 */
	private static function get_statement_descriptor() {
		$name = get_bloginfo( 'name' );

		/**
		 * Filters the statement descriptor for a payment intent.
		 * This way a site can use the name they want on their statements.
		 *
		 * @since 6.23
		 *
		 * @param string $name The name of the site.
		 */
		$name = apply_filters( 'frm_stripe_statement_descriptor', $name );

		if ( ! is_string( $name ) ) {
			return false;
		}

		$name = self::strip_special_characters_from_statement_descriptor( $name );

		return self::statement_descriptor_is_valid( $name ) ? $name : false;
	}

	/**
	 * Remove the special characters that Stripe doesn't allow in statement descriptors, in case any exist.
	 *
	 * @since 6.23
	 *
	 * @param string $name The name of the site.
	 *
	 * @return string The name with special characters removed.
	 */
	private static function strip_special_characters_from_statement_descriptor( $name ) {
		$special_characters = array(
			'<',
			'>',
			'\\',
			"'",
			'"',
			'*',
		);
		return str_replace( $special_characters, '', $name );
	}

	/**
	 * Stripe includes requirements at https://docs.stripe.com/get-started/account/statement-descriptors
	 * We need to make sure that the descriptor contains only Latin characters, and that it is between 5 and 22 characters long.
	 *
	 * @since 6.23
	 *
	 * @param string $name Passed by reference, as this is updated if it is too long.
	 *
	 * @return bool
	 */
	private static function statement_descriptor_is_valid( &$name ) {
		if ( strlen( $name ) < 5 ) {
			return false;
		}

		if ( strlen( $name ) > 22 ) {
			$name = substr( $name, 0, 22 );
		}

		return (bool) preg_match( '/^[a-zA-Z0-9\s\p{P}]+$/', $name );
	}

	/**
	 * Create a customer and an associated setup intent for a recurring Stripe link payment.
	 *
	 * @since 6.5, introduced in v3.0 of the Stripe add on.
	 *
	 * @param array $payment_method_types
	 *
	 * @return false|object
	 */
	private static function create_setup_intent( $payment_method_types ) {
		$payment_info = array(
			'user_id' => FrmTransLiteAppHelper::get_user_id_for_current_payment(),
		);

		// We need to add a customer to support subscriptions with link.
		$customer = FrmStrpLiteAppHelper::call_stripe_helper_class( 'get_customer', $payment_info );

		if ( ! is_object( $customer ) ) {
			return false;
		}

		return FrmStrpLiteAppHelper::call_stripe_helper_class( 'create_setup_intent', $customer->id, $payment_method_types );
	}

	/**
	 * @since 6.5, introduced in v2.0 of the Stripe add on.
	 *
	 * @param array $atts
	 *
	 * @return string
	 */
	private static function get_amount_before_submit( $atts ) {
		return FrmStrpLiteActionsController::prepare_amount( $atts['action']->post_content['amount'], $atts );
	}

	/**
	 * Get the URL to return to after a payment is complete.
	 * This may either use the success URL on redirect, or the message on success.
	 * It shouldn't be confused for the Stripe link return URL. It isn't used for that. That uses the frmstrplinkreturn AJAX action instead.
	 *
	 * @since 6.5, introduced in v2.0 of the Stripe add on.
	 *
	 * @param array $atts
	 *
	 * @return string
	 */
	public static function return_url( $atts ) {
		$atts = array(
			'entry' => $atts['entry'],
		);
		self::prepare_success_atts( $atts );

		return $atts['conf_method'] === 'redirect' ? self::get_redirect_url( $atts ) : self::get_message_url( $atts );
	}

	/**
	 * If the form should redirect, get the url to redirect to.
	 *
	 * @since 6.5, introduced in v2.0 of the Stripe add on.
	 *
	 * @param array $atts {
	 *     The form and entry details.
	 *
	 *     @type stdClass $form
	 *     @type stdClass $entry
	 * }
	 *
	 * @return string
	 */
	private static function get_redirect_url( $atts ) {
		$actions = FrmFormsController::get_met_on_submit_actions( $atts );

		if ( $actions ) {
			$success_url = reset( $actions )->post_content['success_url'];
		}

		if ( empty( $success_url ) ) {
			$success_url = $atts['form']->options['success_url'];
		}

		$success_url = trim( $success_url );
		$success_url = apply_filters( 'frm_content', $success_url, $atts['form'], $atts['entry'] );
		$success_url = do_shortcode( $success_url );
		$atts['id']  = $atts['entry']->id;

		add_filter( 'frm_redirect_url', 'FrmEntriesController::prepare_redirect_url' );
		return apply_filters( 'frm_redirect_url', $success_url, $atts['form'], $atts );
	}

	/**
	 * If the form should should a message, append it to the success url.
	 *
	 * @since 6.5, introduced in v2.0 of the Stripe add on.
	 *
	 * @param array $atts
	 *
	 * @return string
	 */
	private static function get_message_url( $atts ) {
		$url = self::get_referer_url( $atts['entry_id'], false );

		if ( false === $url ) {
			$url = FrmAppHelper::get_server_value( 'HTTP_REFERER' );
		}

		// Only follow the referer to this site, including the one saved with the entry, as it comes from a
		// request header. Other hosts of the same site, like a per-language domain, are allowed through the
		// allowed_redirect_hosts filter.
		$url = wp_validate_redirect( $url, home_url() );

		return add_query_arg( array( 'frmstrp' => $atts['entry_id'] ), $url );
	}

	/**
	 * @since 6.5
	 *
	 * @param int|string $entry_id
	 * @param bool       $delete_meta
	 *
	 * @return false|string
	 */
	public static function get_referer_url( $entry_id, $delete_meta = true ) {
		$row = FrmDb::get_row(
			'frm_item_metas',
			array(
				'field_id'        => 0,
				'item_id'         => $entry_id,
				'meta_value LIKE' => '{"referer":',
			),
			'id, meta_value'
		);

		if ( ! $row ) {
			return false;
		}

		$meta = $row->meta_value;
		$meta = json_decode( $meta, true );

		if ( ! is_array( $meta ) || empty( $meta['referer'] ) ) {
			return false;
		}

		if ( $delete_meta ) {
			self::delete_temporary_referer_meta( (int) $row->id );
		}

		return $meta['referer'];
	}

	/**
	 * Set the referer URL as field ID 0 in entry meta.
	 * This is required for iDEAL, sofort, and other payment methods that include an additional redirect step.
	 * It is used for the redirect in FrmStrpLiteLinkRedirectHelper.
	 * It is deleted after the redirect happens.
	 *
	 * @since 7.2 Moved from FrmStrpLiteLinkController and made public, so the Stripe add-on can reuse it.
	 *
	 * @param int $entry_id
	 *
	 * @return void
	 */
	public static function add_temporary_referer_meta( $entry_id ) {
		$referer                          = FrmAppHelper::get_server_value( 'HTTP_REFERER' );
		$query_args_to_strip_from_referer = array(
			'frm_link_error',
			'payment_intent',
			'payment_intent_client_secret',
			'setup_intent',
			'setup_intent_client_secret',
		);

		foreach ( $query_args_to_strip_from_referer as $arg ) {
			$referer = remove_query_arg( $arg, $referer );
		}

		$meta_value = json_encode( compact( 'referer' ) );
		FrmEntryMeta::add_entry_meta( $entry_id, 0, '', $meta_value );
	}

	/**
	 * Delete the referer meta as we'll no longer need it.
	 *
	 * @param int $row_id
	 *
	 * @return void
	 */
	private static function delete_temporary_referer_meta( $row_id ) {
		global $wpdb;
		$wpdb->delete( $wpdb->prefix . 'frm_item_metas', array( 'id' => $row_id ) );
	}

	/**
	 * Check if a payment or setup intent has failed.
	 *
	 * @since 6.5.1
	 *
	 * @param object $intent
	 *
	 * @return bool
	 */
	private static function intent_has_failed_status( $intent ) {
		return in_array( $intent->status, array( 'requires_source', 'requires_payment_method', 'canceled' ), true );
	}

	/**
	 * Check if a payment or setup intent was paid, authorized, or is processing.
	 * An intent that still needs 3D Secure or confirmation has not been paid.
	 *
	 * @since 7.2
	 *
	 * @param object $intent
	 *
	 * @return bool
	 */
	private static function intent_went_through( $intent ) {
		return in_array( $intent->status, array( 'succeeded', 'requires_capture', 'processing' ), true );
	}

	/**
	 * Check if a payment failed.
	 *
	 * @since 6.8
	 *
	 * @param object $payment
	 * @param object $intent
	 *
	 * @return bool
	 */
	public static function payment_failed( $payment, $intent ) {
		if ( self::intent_has_failed_status( $intent ) ) {
			return true;
		}
		// The $intent will be "succeeded" with a failed payment when testing with the 4000000000000341 credit card.
		return 'payment_failed' === FrmAppHelper::simple_get( 'frm_link_error' ) && 'failed' === $payment->status;
	}

	/**
	 * Returns posted intents.
	 *
	 * @since 7.0
	 *
	 * @param array|false $form
	 *
	 * @return array
	 */
	private static function get_posted_intents( $form = false ) {
		if ( false === $form ) {
			$form = self::get_formatted_form_data();
		}

		if ( ! $form ) {
			return array();
		}

		$form_id = absint( $form['form_id'] ?? 0 );
		return $form[ 'frmintent' . $form_id ] ?? array();
	}

	/**
	 * Returns formatted form data.
	 *
	 * @since 7.0
	 *
	 * @return array
	 */
	private static function get_formatted_form_data() {
		$posted_form = FrmAppHelper::get_post_param( 'form', '', 'strval' );

		if ( ! is_string( $posted_form ) || '' === $posted_form ) {
			return array();
		}

		$form = json_decode( $posted_form, true );

		if ( ! is_array( $form ) ) {
			return array();
		}

		foreach ( $form as $input ) {
			if ( ! is_array( $input ) || ! isset( $input['name'], $input['value'] ) || ! is_string( $input['name'] ) ) {
				return array();
			}
		}

		self::format_form_data( $form );

		return $form;
	}

	/**
	 * Check for failed payments and delete entries related to them and mark the payment rows as failed.
	 *
	 * @since 7.0
	 *
	 * @return void
	 */
	public static function check_payment_status() {
		check_ajax_referer( 'frm_strp_ajax', 'nonce' );
		$intents = self::get_posted_intents();

		if ( ! $intents ) {
			wp_die();
		}

		foreach ( FrmStrpLiteFormIntentHelper::flatten_client_secrets( $intents ) as $intent ) {
			FrmStrpLitePaymentFailureHelper::cleanup_failed_intent( $intent );
		}

		wp_send_json_success( array( 'intents' => $intents ) );
	}
}
