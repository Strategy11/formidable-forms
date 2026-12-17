<?php
if ( ! defined( 'ABSPATH' ) ) {
	die( 'You are not allowed to call this page directly.' );
}

/**
 * Identify Stripe Lite intents and delay them until the payment field is visible.
 *
 * A form creates at most one payment intent and at most one setup intent, shared by every Stripe
 * action on the form. This class also decides which actions share an intent, which one of them is
 * currently selected by conditional logic, and whether an intent that comes back from the browser
 * may be used by the action that is running.
 *
 * @since 7.0
 */
class FrmStrpLiteFormIntentHelper {
	/**
	 * @var string
	 */
	const PAYMENT_TYPE = 'payment';
	/**
	 * @var string
	 */
	const SETUP_TYPE = 'setup';
	/**
	 * @var string
	 */
	const SETUP_PREFIX = 'seti_';

	/**
	 * @var array Payment fields cached by form id for the current request.
	 */
	private static $payment_fields_cache = array();

	/**
	 * Wait until the page containing the payment field has been reached.
	 *
	 * @since 7.0
	 *
	 * @param WP_Post $action The Stripe payment action.
	 *
	 * @return bool
	 */
	public static function requires_intent_on_load( $action ) {
		return self::payment_field_on_current_page( $action->menu_order );
	}

	/**
	 * Get the Stripe actions on a form that need an intent when the form loads.
	 *
	 * Amounts are left as they are stored. Each caller prepares the amount for the one action it
	 * ends up using, so an already prepared amount is never prepared a second time.
	 *
	 * @since 7.2
	 *
	 * @param int|string $form_id
	 *
	 * @return WP_Post[] Payment actions, sorted so the lowest action id comes first.
	 */
	public static function get_intent_actions( $form_id ) {
		$actions = FrmStrpLiteActionsController::get_actions_before_submit( $form_id );
		$needed  = array();

		foreach ( $actions as $action ) {
			if ( self::requires_intent_on_load( $action ) ) {
				$needed[] = $action;
			}
		}

		return self::sort_actions( $needed );
	}

	/**
	 * Get the Stripe actions on a form that share the form's intents, regardless of which page is current.
	 *
	 * A submit-time caller needs this instead of get_intent_actions(). By submission time every page
	 * has been reached, and the answer must not depend on which page is current in this request.
	 *
	 * @since 7.2
	 *
	 * @param int|string $form_id
	 *
	 * @return WP_Post[] Payment actions, sorted so the lowest action id comes first.
	 */
	public static function get_actions_sharing_intent( $form_id ) {
		return self::sort_actions( FrmStrpLiteActionsController::get_actions_before_submit( $form_id ) );
	}

	/**
	 * Sort actions so the lowest action id comes first.
	 *
	 * "The first passing action wins" has to mean something stable. Actions arrive ordered by post
	 * title, and two actions are very often both named "Collect a Payment". Sorting by id instead
	 * makes the winner the action that was created first.
	 *
	 * @since 7.2
	 *
	 * @param WP_Post[] $actions
	 *
	 * @return WP_Post[]
	 */
	private static function sort_actions( $actions ) {
		usort(
			$actions,
			function ( $first, $second ) {
				return $first->ID - $second->ID;
			}
		);

		return $actions;
	}

	/**
	 * Get an action's settings.
	 *
	 * A form action stores its settings as an unserialized array in post_content.
	 *
	 * @since 7.2
	 *
	 * @param WP_Post $action
	 *
	 * @return array
	 */
	public static function get_action_settings( $action ) {
		return is_array( $action->post_content ) ? $action->post_content : array();
	}

	/**
	 * Get the type of intent an action needs.
	 *
	 * A recurring action needs a setup intent, because the subscription is created after the
	 * payment method has been saved. A one time action needs a payment intent.
	 *
	 * @since 7.2
	 *
	 * @param WP_Post $action
	 *
	 * @return string Either self::PAYMENT_TYPE or self::SETUP_TYPE.
	 */
	public static function get_intent_type( $action ) {
		$settings = self::get_action_settings( $action );
		return isset( $settings['type'] ) && 'recurring' === $settings['type'] ? self::SETUP_TYPE : self::PAYMENT_TYPE;
	}

	/**
	 * Group actions by the type of intent they need.
	 *
	 * @since 7.2
	 *
	 * @param WP_Post[] $actions
	 *
	 * @return array<string, WP_Post[]> Intent type => array of actions. A type with no actions is left out.
	 */
	public static function group_actions_by_intent_type( $actions ) {
		$groups = array();

		foreach ( $actions as $action ) {
			$groups[ self::get_intent_type( $action ) ][] = $action;
		}

		return $groups;
	}

	/**
	 * Get the action that should be paying, out of the ones given.
	 *
	 * This is the first action whose conditional logic passes. When none pass, the first action is
	 * used anyway so the intent keeps a usable amount.
	 *
	 * Called with the actions sharing one intent, this says which of them that intent is priced for.
	 * Called with every action on the form, it says which single action is paying, which decides the
	 * intent the browser mounts on a form that has both a payment and a setup intent.
	 *
	 * @since 7.2
	 *
	 * @param WP_Post[] $actions Candidate actions, lowest action id first.
	 * @param stdClass  $entry   A false entry built from the posted values.
	 *
	 * @return false|WP_Post False only when there are no actions to choose from.
	 */
	public static function get_active_action( $actions, $entry ) {
		if ( ! $actions ) {
			return false;
		}

		foreach ( $actions as $action ) {
			if ( self::action_conditions_pass( $action, $entry ) ) {
				return $action;
			}
		}

		return reset( $actions );
	}

	/**
	 * Check if an action's conditional logic passes for a given entry.
	 *
	 * @since 7.2
	 *
	 * @param WP_Post  $action
	 * @param stdClass $entry
	 *
	 * @return bool
	 */
	private static function action_conditions_pass( $action, $entry ) {
		$settings = self::get_action_settings( $action );

		if ( empty( $settings['conditions'] ) ) {
			// No conditions means the action always runs.
			return true;
		}

		// action_conditions_met() reports whether the action should stop, and returns false when Pro
		// is not available, so with no Pro every action passes and the first one wins.
		return ! FrmFormAction::action_conditions_met( $action, $entry );
	}

	/**
	 * Check if an intent may be used by an action that is running.
	 *
	 * @since 7.2
	 *
	 * @param object  $intent
	 * @param WP_Post $action
	 *
	 * @return bool
	 */
	public static function intent_matches_action( $intent, $action ) {
		if ( ! isset( $intent->metadata ) || ! is_object( $intent->metadata ) ) {
			// Setup intents carry no metadata, so there is nothing to check against.
			return true;
		}

		$action_id = absint( $action->ID );

		if ( ! empty( $intent->metadata->action ) && (int) $intent->metadata->action === $action_id ) {
			// An intent created before intents were shared carries only this one action id.
			return true;
		}

		if ( empty( $intent->metadata->actions ) ) {
			return empty( $intent->metadata->action );
		}

		return in_array( $action_id, array_map( 'intval', explode( ',', $intent->metadata->actions ) ), true );
	}

	/**
	 * Build the metadata to store on a new intent.
	 *
	 * The single 'action' key is the action selected when the form loaded. 'actions' lists every
	 * action that may end up using this intent, so an action selected later by conditional logic
	 * still matches.
	 *
	 * @since 7.2
	 *
	 * @param int|string $form_id
	 * @param WP_Post    $active_action
	 * @param array      $candidates    Every action sharing the intent.
	 *
	 * @return array
	 */
	public static function prepare_intent_metadata( $form_id, $active_action, $candidates ) {
		$candidate_ids = array();

		foreach ( $candidates as $candidate ) {
			$candidate_ids[] = (int) $candidate->ID;
		}

		return array(
			'action'  => absint( $active_action->ID ),
			'form'    => (int) $form_id,
			'actions' => self::prepare_candidate_list( $candidate_ids ),
		);
	}

	/**
	 * Format the candidate action ids for storage in Stripe metadata.
	 *
	 * Stripe rejects a metadata value longer than 500 characters. A form with enough actions to
	 * overflow this falls back to the single 'action' key.
	 *
	 * @since 7.2
	 *
	 * @param array $candidate_ids
	 *
	 * @return string
	 */
	private static function prepare_candidate_list( $candidate_ids ) {
		$list = implode( ',', $candidate_ids );

		if ( strlen( $list ) <= 500 ) {
			return $list;
		}

		$last_comma = strrpos( substr( $list, 0, 501 ), ',' );

		return $last_comma ? substr( $list, 0, $last_comma ) : '';
	}

	/**
	 * Re-price a single intent from the action its conditional logic currently selects.
	 *
	 * @since 7.2
	 *
	 * @param string $client_secret
	 * @param array  $atts {
	 *     The form and the actions that could be paying it.
	 *
	 *     @type stdClass      $form
	 *     @type int|string    $form_id
	 *     @type stdClass      $entry         A false entry built from the posted values.
	 *     @type array         $groups        Actions grouped by intent type.
	 *     @type false|WP_Post $paying_action The one action on the form that is paying.
	 * }
	 *
	 * @return array The intent details to render back into the form.
	 */
	public static function update_pricing_for_intent( $client_secret, $atts ) {
		$details = array(
			'id'      => $client_secret,
			'changed' => false,
		);

		if ( ! is_string( $client_secret ) ) {
			return $details;
		}

		$intent_id  = self::get_intent_id( $client_secret );
		$type       = self::get_intent_type_for_id( $intent_id );
		$candidates = $atts['groups'][ $type ] ?? array();

		if ( ! $candidates ) {
			// The intent belongs to no action on this form, so it is not the one being paid.
			return $details;
		}

		$action            = self::get_active_action( $candidates, $atts['entry'] );
		$details['action'] = $action->ID;
		$details['active'] = ! empty( $atts['paying_action'] ) && absint( $atts['paying_action']->ID ) === absint( $action->ID );

		if ( self::SETUP_TYPE === $type ) {
			// A setup intent has no amount to price.
			return $details;
		}

		if ( 1 === count( $candidates ) && ! str_contains( $action->post_content['amount'], '[' ) ) {
			// A single action with a hard coded amount can never need an update, so this avoids
			// asking Stripe about an intent that cannot have moved.
			return $details;
		}

		if ( self::intent_was_submitted( $intent_id ) ) {
			// The entry was submitted and the intent was priced from the action that ran. Keep that
			// price and action until the payment completes or fails.
			return $details;
		}

		$amount = FrmStrpLiteActionsController::prepare_amount(
			$action->post_content['amount'],
			array(
				'form'   => $atts['form'],
				'entry'  => $atts['entry'],
				'action' => $action,
			)
		);
		$saved  = FrmStrpLiteAppHelper::call_stripe_helper_class( 'get_intent', $intent_id );

		if ( ! is_object( $saved ) || ! FrmStrpLiteAppHelper::client_secret_matches( $saved, $client_secret ) ) {
			return $details;
		}

		if ( ! self::intent_names_a_candidate( $saved, $candidates ) ) {
			// Formidable did not create this intent for an action on this form, so leave it alone.
			return $details;
		}

		if ( ! empty( $saved->metadata->form ) && (int) $saved->metadata->form !== (int) $atts['form_id'] ) {
			// The intent belongs to another form, so leave it alone.
			return $details;
		}

		$new_values = array();

		// $saved->amount comes back from Stripe as an int and $amount is a formatted string, so
		// both are cast before comparing. The zero check stays loose so '000', '0' and 0 all count
		// as no amount.
		// phpcs:ignore Universal.Operators.StrictComparisons.LooseNotEqual
		if ( (int) $saved->amount !== (int) $amount && $amount != '000' ) {
			$new_values['amount'] = $amount;
		}

		if ( empty( $saved->metadata->action ) || (int) $saved->metadata->action !== absint( $action->ID ) ) {
			// Record which action is paying so the submit and return URL steps agree with this one.
			$new_values['metadata'] = array( 'action' => absint( $action->ID ) );
		}

		if ( ! $new_values ) {
			return $details;
		}

		$updated            = FrmStrpLiteAppHelper::call_stripe_helper_class( 'update_intent', $intent_id, $new_values );
		$details['changed'] = isset( $new_values['amount'] ) && (bool) $updated;

		return $details;
	}

	/**
	 * Check if a payment intent's metadata names one of the actions that may use it.
	 *
	 * Formidable stores the action id, and the shared action list, on every payment intent it
	 * creates. An intent without them was not created by Formidable for this form, for example
	 * one from another integration on the same Stripe account.
	 *
	 * @since 7.2
	 *
	 * @param object    $intent     The intent retrieved from Stripe.
	 * @param WP_Post[] $candidates The actions on this form that share the intent type.
	 *
	 * @return bool
	 */
	private static function intent_names_a_candidate( $intent, $candidates ) {
		if ( ! isset( $intent->metadata ) || ! is_object( $intent->metadata ) ) {
			return false;
		}

		if ( empty( $intent->metadata->action ) && empty( $intent->metadata->actions ) ) {
			return false;
		}

		foreach ( $candidates as $candidate ) {
			if ( self::intent_matches_action( $intent, $candidate ) ) {
				return true;
			}
		}

		return false;
	}

	/**
	 * Check if an entry was already submitted with this intent.
	 *
	 * Submitting creates a payment for the intent and sets its amount from the action that ran. Any
	 * payment row that has not failed counts, whatever its status, and whichever row is newest. Re-pricing
	 * such an intent would let the payer confirm a lower amount than the one submitted. A failed
	 * payment lets the intent be priced again for the next attempt.
	 *
	 * @since 7.2
	 *
	 * @param string $intent_id
	 *
	 * @return bool
	 */
	private static function intent_was_submitted( $intent_id ) {
		global $wpdb;

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
		$payment_id = $wpdb->get_var(
			$wpdb->prepare(
				'SELECT id FROM %i WHERE receipt_id = %s AND NOT ( status <=> %s ) LIMIT 1',
				$wpdb->prefix . 'frm_payments',
				$intent_id,
				'failed'
			)
		);

		return ! empty( $payment_id );
	}

	/**
	 * Get the ids of the fields used in an action's conditional logic.
	 *
	 * These are passed to JavaScript so a change to any of them can select a different action and
	 * intent, even when no amount uses a field shortcode.
	 *
	 * @since 7.2
	 *
	 * @param WP_Post $action
	 *
	 * @return array Field ids, which may be numeric ids or field keys.
	 */
	public static function get_logic_field_ids( $action ) {
		$settings = self::get_action_settings( $action );

		if ( empty( $settings['conditions'] ) || ! is_array( $settings['conditions'] ) ) {
			return array();
		}

		$field_ids = array();

		foreach ( $settings['conditions'] as $key => $condition ) {
			if ( ! is_numeric( $key ) || ! is_array( $condition ) || empty( $condition['hide_field'] ) ) {
				// 'any_all' and 'send_stop' describe the group rather than a single condition.
				continue;
			}

			$field_ids[] = $condition['hide_field'];
		}

		return array_values( array_unique( $field_ids ) );
	}

	/**
	 * Check if the payment field for a form is on the page currently being shown.
	 *
	 * A multi-page form renders every page's fields on every page load or page turn, and only the
	 * page currently being shown is not hidden. Waiting for the payment field's own page keeps a one
	 * time payment from creating (and possibly abandoning) an intent before that page is ever seen.
	 *
	 * Payment fields are cached per form id for the current request.
	 *
	 * @since 7.0
	 *
	 * @param int|string $form_id
	 *
	 * @return bool
	 */
	private static function payment_field_on_current_page( $form_id ) {
		if ( ! FrmLoadedProHelper::is_callable( 'FrmProFieldsHelper::field_on_current_page' ) ) {
			// Multi-page forms are a Pro feature, so every field is on the only page.
			return true;
		}

		if ( ! isset( self::$payment_fields_cache[ $form_id ] ) ) {
			self::$payment_fields_cache[ $form_id ] = FrmField::get_all_types_in_form( $form_id, 'credit_card' );
		}

		$payment_fields = self::$payment_fields_cache[ $form_id ];

		if ( ! $payment_fields ) {
			// There is no payment field to wait for, e.g. an action with a hard coded amount.
			return true;
		}

		foreach ( $payment_fields as $payment_field ) {
			if ( FrmProFieldsHelper::field_on_current_page( $payment_field ) ) {
				return true;
			}
		}

		return false;
	}

	/**
	 * Pull the intent id out of a client secret.
	 *
	 * Passing an id that is already an intent id returns it unchanged.
	 *
	 * @since 7.0
	 *
	 * @param string $client_secret
	 *
	 * @return string
	 */
	public static function get_intent_id( $client_secret ) {
		return explode( '_secret_', $client_secret )[0];
	}

	/**
	 * Get the type of intent an id refers to.
	 *
	 * @since 7.0
	 *
	 * @param string $intent_id An intent id or a client secret.
	 *
	 * @return string Either self::PAYMENT_TYPE or self::SETUP_TYPE.
	 */
	public static function get_intent_type_for_id( $intent_id ) {
		return str_starts_with( $intent_id, self::SETUP_PREFIX ) ? self::SETUP_TYPE : self::PAYMENT_TYPE;
	}

	/**
	 * Flatten the posted client secrets into a plain list.
	 *
	 * Repeated inputs sharing one name arrive nested one level deeper once the AJAX request has been
	 * expanded back out, so both shapes have to be read.
	 *
	 * @since 7.0
	 *
	 * @param array|string $client_secrets
	 *
	 * @return string[]
	 */
	public static function flatten_client_secrets( $client_secrets ) {
		$flat = array();

		foreach ( (array) $client_secrets as $client_secret ) {
			if ( is_array( $client_secret ) ) {
				$flat = array_merge( $flat, self::flatten_client_secrets( $client_secret ) );
				continue;
			}

			if ( is_string( $client_secret ) && '' !== $client_secret ) {
				$flat[] = $client_secret;
			}
		}

		return $flat;
	}

	/**
	 * Find the client secret in the posted data that belongs to an action.
	 *
	 * Match the intent type required by the action, including nested posted values.
	 *
	 * @since 7.0
	 *
	 * @param array   $client_secrets Posted client secrets, possibly nested one level deeper.
	 * @param WP_Post $action
	 *
	 * @return false|string
	 */
	public static function find_posted_client_secret( $client_secrets, $action ) {
		$needed = self::get_intent_type( $action );

		foreach ( self::flatten_client_secrets( $client_secrets ) as $client_secret ) {
			if ( self::get_intent_type_for_id( $client_secret ) === $needed ) {
				return $client_secret;
			}
		}

		return false;
	}
}
