<?php
if ( ! defined( 'ABSPATH' ) ) {
	die( 'You are not allowed to call this page directly.' );
}

class FrmFormActionsController {

	/**
	 * @var string
	 */
	public static $action_post_type = 'frm_form_actions';

	/**
	 * @var Frm_Form_Action_Factory|null
	 */
	public static $registered_actions;

	/**
	 * Variables saved in the post:
	 * post_content: json settings
	 * menu_order: form id
	 * post_excerpt: action type
	 *
	 * @return void
	 */
	public static function register_post_types() {
		register_post_type(
			self::$action_post_type,
			array(
				'label'               => __( 'Form Actions', 'formidable' ),
				'description'         => '',
				'public'              => false,
				'show_ui'             => false,
				'exclude_from_search' => true,
				'show_in_nav_menus'   => false,
				'show_in_menu'        => true,
				'capability_type'     => 'page',
				'supports'            => array( 'title', 'editor', 'excerpt', 'custom-fields', 'page-attributes' ),
				'has_archive'         => false,
			)
		);

		self::maybe_setup_unlicensed_action_gate();
		self::actions_init();
	}

	/**
	 * @return void
	 */
	public static function actions_init() {
		self::$registered_actions = new Frm_Form_Action_Factory();
		self::register_actions();
		do_action( 'frm_form_actions_init' );
	}

	/**
	 * @return void
	 */
	public static function register_actions() {
		$action_classes = array(
			'on_submit'         => 'FrmOnSubmitAction',
			'email'             => 'FrmEmailAction',
			'gated_content'     => 'FrmGatedContentAction',
			'wppost'            => 'FrmDefPostAction',
			'register'          => 'FrmDefRegAction',
			'stripe'            => 'FrmStripeLiteAction',
			'square'            => 'FrmSquareAction',
			'paypal'            => 'FrmPayPalLiteAction',
			'paypal-legacy'     => 'FrmDefPayPalLegacyAction',
			'payment'           => 'FrmTransLiteAction',
			'quiz'              => 'FrmDefQuizAction',
			'quiz_outcome'      => 'FrmDefQuizOutcomeAction',
			'api'               => 'FrmDefApiAction',
			'mailchimp'         => 'FrmDefMlcmpAction',
			'activecampaign'    => 'FrmDefActiveCampaignAction',
			'constantcontact'   => 'FrmDefConstContactAction',
			'getresponse'       => 'FrmDefGetResponseAction',
			'mailpoet'          => 'FrmDefMailpoetAction',
			'convertkit'        => 'FrmDefConvertKitAction',
			'aweber'            => 'FrmDefAweberAction',
			'twilio'            => 'FrmDefTwilioAction',
			'salesforce'        => 'FrmDefSalesforceAction',
			'hubspot'           => 'FrmDefHubspotAction',
			'highrise'          => 'FrmDefHighriseAction',
			'zapier'            => 'FrmDefZapierAction',
			'googlespreadsheet' => 'FrmDefGoogleSpreadsheetAction',
			'n8n'               => 'FrmDefN8NAction',
		);

		$action_classes = apply_filters( 'frm_registered_form_actions', $action_classes );
		$action_classes = self::maybe_unset_highrise( $action_classes );

		include_once FrmAppHelper::plugin_path() . '/classes/views/frm-form-actions/email_action.php';
		include_once FrmAppHelper::plugin_path() . '/classes/views/frm-form-actions/default_actions.php';

		// This needs to be called after we include default_actions.php or FrmDefPayPalLegacyAction will never exist.
		if ( 'FrmPayPalLiteAction' === $action_classes['paypal'] || ! class_exists( 'FrmPaymentAction' ) || ! class_exists( 'FrmDefPayPalLegacyAction' ) ) {
			unset( $action_classes['paypal-legacy'] );
		}

		foreach ( $action_classes as $action_class ) {
			self::$registered_actions->register( $action_class );
		}

		self::apply_default_action_descriptions();
	}

	/**
	 * Sets default descriptions on registered actions from a central list.
	 *
	 * Keeps the description when an add-on replaces a base action class without its own.
	 *
	 * @since 6.31
	 *
	 * @return void
	 */
	private static function apply_default_action_descriptions() {
		$descriptions = array(
			'on_submit'         => __( 'Success messages', 'formidable' ),
			'email'             => __( 'Autoresponder alerts', 'formidable' ),
			'wppost'            => __( 'Content publishing', 'formidable' ),
			'register'          => __( 'Account creation', 'formidable' ),
			'payment'           => __( 'Transaction alerts', 'formidable' ),
			'stripe'            => __( 'Payment gateway', 'formidable' ),
			'square'            => __( 'Payment gateway', 'formidable' ),
			'paypal'            => __( 'Payment gateway', 'formidable' ),
			'quiz'              => __( 'Automated grading', 'formidable' ),
			'quiz_outcome'      => __( 'Result logic', 'formidable' ),
			'aweber'            => __( 'List triggers', 'formidable' ),
			'mailchimp'         => __( 'Subscription confirmation', 'formidable' ),
			'zapier'            => __( 'App automation', 'formidable' ),
			'n8n'               => __( 'Workflow automation', 'formidable' ),
			'twilio'            => __( 'Text notifications', 'formidable' ),
			'activecampaign'    => __( 'Contact automation', 'formidable' ),
			'salesforce'        => __( 'Lead automation', 'formidable' ),
			'constantcontact'   => __( 'Content distribution', 'formidable' ),
			'getresponse'       => __( 'Success notifications', 'formidable' ),
			'hubspot'           => __( 'CRM alerts', 'formidable' ),
			'mailpoet'          => __( 'Plugin automation', 'formidable' ),
			'api'               => __( 'System integration', 'formidable' ),
			'googlespreadsheet' => __( 'Spreadsheet sync', 'formidable' ),
			'convertkit'        => __( 'Broadcast publishing', 'formidable' ),
			'gated_content'     => __( 'Access control', 'formidable' ),
		);

		foreach ( self::$registered_actions->actions as $action ) {
			if ( $action->action_options['description'] === '' && isset( $descriptions[ $action->id_base ] ) ) {
				$action->action_options['description'] = $descriptions[ $action->id_base ];
			}
		}
	}

	/**
	 * Remove the Highrise action if it is not registered.
	 *
	 * @since 6.23
	 *
	 * @param array $action_classes
	 *
	 * @return array
	 */
	private static function maybe_unset_highrise( $action_classes ) {
		if ( 'FrmDefHighriseAction' === ( $action_classes['highrise'] ?? '' ) ) {
			unset( $action_classes['highrise'] );
		}
		return $action_classes;
	}

	/**
	 * @since 4.0
	 *
	 * @param array $values
	 *
	 * @return void
	 */
	public static function email_settings( $values ) {
		$form            = FrmForm::getOne( $values['id'] );
		$groups          = self::form_action_groups();
		$action_controls = self::get_form_actions();
		self::maybe_add_action_to_group( $action_controls, $groups );

		$allowed = self::active_actions( $action_controls );

		include FrmAppHelper::plugin_path() . '/classes/views/frm-form-actions/settings.php';
	}

	/**
	 * Add unknown actions to a group.
	 *
	 * @since 4.0
	 *
	 * @param array $action_controls
	 * @param array $groups
	 *
	 * @return void
	 */
	private static function maybe_add_action_to_group( $action_controls, &$groups ) {
		$grouped = array();

		foreach ( $groups as $group ) {
			if ( isset( $group['actions'] ) ) {
				$grouped = array_merge( $grouped, $group['actions'] );
			}

			// Also collect actions from sections
			if ( ! isset( $group['sections'] ) ) {
				continue;
			}

			foreach ( $group['sections'] as $section ) {
				if ( isset( $section['actions'] ) ) {
					$grouped = array_merge( $grouped, $section['actions'] );
				}
			}
		}

		foreach ( $action_controls as $action ) {
			if ( isset( $groups[ $action->id_base ] ) || in_array( $action->id_base, $grouped, true ) ) {
				continue;
			}

			$this_group = $action->action_options['group'];

			if ( ! isset( $groups[ $this_group ] ) ) {
				$this_group = 'misc';
			}

			if ( ! isset( $groups[ $this_group ]['actions'] ) ) {
				$groups[ $this_group ]['actions'] = array();
			}
			$groups[ $this_group ]['actions'][] = $action->id_base;

			unset( $action );
		}
	}

	/**
	 * @since 4.0
	 *
	 * @return array
	 */
	public static function form_action_groups() {
		// Get all action controls to check which are active
		$action_controls = self::get_form_actions();

		// Determine which actions are currently available
		$available_actions = self::get_available_my_actions( $action_controls );

		// Featured actions are add-ons that are NOT currently available
		$all_addon_actions = array(
			'api',
			'register',
			'n8n',
			'quiz',
			'quiz_outcome',
			'googlespreadsheet',
		);
		$featured_actions  = array_diff( $all_addon_actions, $available_actions );

		$groups = array(
			'my_actions' => array(
				'name'     => __( 'My Actions', 'formidable' ),
				'icon'     => 'frmfont frm_shuffle_icon',
				'sections' => array(
					'active'   => array(
						'name'    => '',
						'actions' => $available_actions,
					),
					'featured' => array(
						'name'    => __( 'Featured', 'formidable' ),
						'actions' => array_values( $featured_actions ),
					),
				),
			),
			'payment'    => array(
				'name'    => __( 'E-Commerce', 'formidable' ),
				'icon'    => 'frmfont frm_credit_card_alt_icon',
				'actions' => self::get_payment_actions( $action_controls ),
			),
			'marketing'  => array(
				'name'    => __( 'Marketing', 'formidable' ),
				'icon'    => 'frmfont frm_mail_bulk_icon',
				'actions' => array(
					'mailchimp',
					'activecampaign',
					'constantcontact',
					'getresponse',
					'aweber',
					'mailpoet',
					'convertkit',
					'twilio',
				),
			),
			'crm'        => array(
				'name'    => __( 'CRM', 'formidable' ),
				'icon'    => 'frmfont frm_address_card_icon',
				'actions' => self::get_crm_actions(),
			),
			'misc'       => array(
				'name'    => __( 'Misc', 'formidable' ),
				'icon'    => 'frmfont frm_shuffle_icon',
				'actions' => self::get_misc_actions( $action_controls ),
			),
		);

		return apply_filters( 'frm_action_groups', $groups );
	}

	/**
	 * Get the actions that are currently available (active) for My Actions section.
	 *
	 * @since 6.31
	 *
	 * @param array $action_controls The registered action controls.
	 *
	 * @return array
	 */
	private static function get_available_my_actions( $action_controls ) {
		$available = array(
			'on_submit',
			'email',
			'stripe',
			'square',
			'paypal',
		);

		// Include all actions that are marked as active, including custom actions.
		// This ensures custom actions appear in "My Actions" when enabled.
		foreach ( $action_controls as $action_id => $action_control ) {
			if ( ! in_array( $action_id, $available, true ) && ! empty( $action_control->action_options['active'] ) ) {
				$available[] = $action_id;
			}
		}

		return $available;
	}

	/**
	 * Get the actions to include in the Misc section.
	 *
	 * @since 6.31
	 *
	 * @param array $action_controls The registered action controls.
	 *
	 * @return array
	 */
	private static function get_misc_actions( $action_controls ) {
		$misc_actions = array(
			'on_submit',
			'email',
			'wppost',
			'register',
			'api',
			'n8n',
			'quiz',
			'quiz_outcome',
			'googlespreadsheet',
		);

		// Include all active actions that aren't in specific groups (payment, marketing, crm).
		// This ensures custom actions appear in "Misc" when enabled.
		$payment_actions   = self::get_payment_actions( $action_controls );
		$marketing_actions = array( 'mailchimp', 'activecampaign', 'constantcontact', 'getresponse', 'aweber', 'mailpoet', 'convertkit', 'twilio' );

		$excluded_actions = array_merge( $payment_actions, $marketing_actions, self::get_crm_actions() );

		foreach ( $action_controls as $action_id => $action_control ) {
			if ( ! in_array( $action_id, $misc_actions, true ) && ! in_array( $action_id, $excluded_actions, true ) && ! empty( $action_control->action_options['active'] ) ) {
				$misc_actions[] = $action_id;
			}
		}

		return $misc_actions;
	}

	/**
	 * Get the actions to include in the E-Commerce section.
	 *
	 * @since 6.33
	 *
	 * @param array $action_controls
	 *
	 * @return array
	 */
	private static function get_payment_actions( $action_controls ) {
		$payment_actions = array(
			'paypal',
			'stripe',
			'square',
		);

		if ( isset( $action_controls['paypal-legacy'] ) ) {
			$payment_actions[] = 'paypal-legacy';
		}

		if ( isset( $action_controls['payment'] ) ) {
			$payment_actions[] = 'payment';
		}

		return $payment_actions;
	}

	/**
	 * Get the actions to include in the CRM section.
	 *
	 * @since 6.23
	 *
	 * @return array
	 */
	private static function get_crm_actions() {
		$crm_actions = array(
			'salesforce',
			'hubspot',
			'zapier',
		);

		// Only include Highrise when the add-on is active.
		// This is because Highrise is deprecated. We don't want to show it in Lite.
		if ( class_exists( 'FrmHrsSettings' ) ) {
			$crm_actions[] = 'highrise';
		}

		return $crm_actions;
	}

	/**
	 * Get the number of currently active form actions.
	 *
	 * @since 4.0
	 *
	 * @param array $action_controls
	 *
	 * @return array
	 */
	private static function active_actions( $action_controls ) {
		$allowed = array();

		foreach ( $action_controls as $action_control ) {
			if ( ! empty( $action_control->action_options['active'] ) ) {
				$allowed[] = $action_control->id_base;
			}
		}

		return $allowed;
	}

	/**
	 * For each add-on, add an li, class, and javascript function. If active, add an additional class.
	 *
	 * @since 4.0
	 *
	 * @param object $action_control
	 * @param array  $allowed
	 *
	 * @return void
	 */
	public static function show_action_icon_link( $action_control, $allowed ) {
		$data        = array();
		$classes     = ' frm_' . $action_control->id_base . '_action frm_single_action';
		$group_class = ' frm-group-' . $action_control->action_options['group'];

		/* translators: %s: Name of form action */
		$upgrade_label = sprintf( esc_html__( '%s form actions', 'formidable' ), $action_control->action_options['tooltip'] );

		$default_shown    = array( 'wppost', 'register', 'payment', 'quiz', 'hubspot' );
		$default_shown    = array_values( array_diff( $default_shown, $allowed ) );
		$default_position = array_search( $action_control->id_base, $default_shown, true );
		$allowed_count    = count( $allowed );

		if ( ! empty( $action_control->action_options['active'] ) ) {
			$classes .= ' frm_active_action';
		} else {
			$classes .= ' frm_inactive_action';

			if ( str_contains( $action_control->action_options['classes'], 'frm_show_expired_modal' ) ) {
				$classes .= ' frm_show_expired_modal';
			}

			if ( $default_position !== false && ( $allowed_count + $default_position ) < 6 ) {
				$group_class .= ' frm-default-show';
			}

			$data['data-upgrade'] = $upgrade_label;
			$data['data-medium']  = 'settings-' . $action_control->id_base;

			$upgrading = FrmAddonsController::install_link( $action_control->action_options['plugin'] );

			if ( isset( $upgrading['url'] ) ) {
				$data['data-oneclick'] = json_encode( $upgrading );
			}

			if ( isset( $action_control->action_options['message'] ) ) {
				$data['data-message'] = $action_control->action_options['message'];
			}

			$requires = FrmFormsHelper::get_plan_required( $upgrading );

			if ( $requires && 'free' !== $requires ) {
				$data['data-requires'] = $requires;
			}

			$learn_more_slug = ! empty( $action_control->action_options['learn-more'] )
			? $action_control->action_options['learn-more']
			: self::get_learn_more_slug( $action_control->id_base );

			if ( $learn_more_slug ) {
				$data['data-learn-more'] = FrmAppHelper::get_doc_url(
					$learn_more_slug,
					'settings-' . $action_control->id_base,
					! str_contains( $learn_more_slug, '/' )
				);
			}
		}//end if

		include FrmAppHelper::plugin_path() . '/classes/views/frm-form-actions/_action_icon.php';
	}

	/**
	 * Get the HTML attributes for the action icon.
	 *
	 * @since 6.31
	 *
	 * @param object $action_control
	 *
	 * @return array
	 */
	public static function get_action_icon_atts( $action_control ) {
		if ( 'var(--primary-700)' !== $action_control->action_options['color'] ) {
			return array(
				'style' => '--primary-700:' . $action_control->action_options['color'],
			);
		}

		return array();
	}

	/**
	 * @param string $action
	 *
	 * @return array|FrmFormAction A single form action is returned when a specific $action value is requested.
	 */
	public static function get_form_actions( $action = 'all' ) {
		$temp_actions = self::$registered_actions;

		if ( $temp_actions ) {
			$temp_actions = $temp_actions->actions;
		} else {
			self::actions_init();
			$temp_actions = self::$registered_actions->actions;
		}

		$actions = array();

		foreach ( $temp_actions as $a ) {
			if ( 'all' !== $action && $a->id_base === $action ) {
				return $a;
			}

			$actions[ $a->id_base ] = $a;
		}

		return $actions;
	}

	/**
	 * @since 2.0
	 *
	 * @param object $form
	 * @param array  $values
	 *
	 * @return void
	 */
	public static function list_actions( $form, $values ) {
		if ( ! $form ) {
			return;
		}

		/**
		 * Use this hook to migrate old settings into a new action
		 *
		 * @since 2.0
		 */
		do_action( 'frm_before_list_actions', $form );

		$filters      = array(
			'post_status' => 'all',
		);
		$form_actions = FrmFormAction::get_action_for_form( $form->id, 'all', $filters );

		/**
		 * @var array
		 */
		$action_controls = self::get_form_actions();

		$action_map = array();

		foreach ( $action_controls as $key => $control ) {
			$action_map[ $control->id_base ] = $key;
		}

		self::maybe_show_limit_warning( $form->id, $form_actions );

		echo '<p class="frm-mb-lg frm-no-actions-message' . ( $form_actions ? ' frm_hidden' : '' ) . '"> '
		. esc_html__( 'No actions have been added yet. Select an action above to get started.', 'formidable' )
		. '</p>';

		foreach ( $form_actions as $action ) {
			if ( ! isset( $action_map[ $action->post_excerpt ] ) ) {
				// Don't try and show settings if action no longer exists
				continue;
			}

			self::action_control( $action, $form, $action->ID, $action_controls[ $action_map[ $action->post_excerpt ] ], $values );
		}
	}

	/**
	 * Show a warning before the form actions list if there are 99 actions, and the limit is set to 99.
	 * If it is filtered, the warning is still shown when applicable, just using the new limit.
	 *
	 * @since 6.17
	 *
	 * @param int|string $form_id
	 * @param array      $form_actions
	 *
	 * @return void
	 */
	private static function maybe_show_limit_warning( $form_id, $form_actions ) {
		$count = count( $form_actions );

		if ( $count < 99 ) {
			return;
		}

		$limit = FrmFormAction::get_action_limit( $form_id );

		if ( $limit < 99 || $count < $limit ) {
			return;
		}

		$documentation_url = FrmAppHelper::get_doc_url( 'frm_form_action_limit/#kb-increase-limit-of-form-actions', 'form-action-limit' );

		echo '<div class="frm_warning_style">';
		FrmAppHelper::icon_by_class( 'frmfont frm_alert_icon' );
		echo '&nbsp;';
		printf(
			// translators: %s: Link to documentation
			esc_html__( 'You have reached your form action limit. To increase this limit, you will require additional code. Visit our documentation at %s.', 'formidable' ),
			'<a href="' . esc_url( $documentation_url ) . '" target="_blank">' . esc_html__( 'Increase Limit of Form Actions', 'formidable' ) . '</a>'
		);
		echo '</div>';
	}

	/**
	 * @param WP_Post       $form_action
	 * @param object        $form
	 * @param int           $action_key Action ID.
	 * @param FrmFormAction $action_control
	 * @param array         $values
	 *
	 * @return void
	 */
	public static function action_control( $form_action, $form, $action_key, $action_control, $values ) {
		$action_control->_set( $action_key );

		$use_logging = self::should_show_log_message( $form_action->post_excerpt );

		include FrmAppHelper::plugin_path() . '/classes/views/frm-form-actions/form_action.php';
	}

	/**
	 * @return void
	 */
	public static function add_form_action() {
		FrmAppHelper::permission_check( 'frm_edit_forms' );
		check_ajax_referer( 'frm_ajax', 'nonce' );

		$action_key   = FrmAppHelper::get_param( 'list_id', '', 'post', 'absint' );
		$action_type  = FrmAppHelper::get_param( 'type', '', 'post', 'sanitize_text_field' );
		$lite_actions = array_fill_keys( self::get_lite_actions(), true );

		if ( ! FrmAppHelper::pro_is_connected() && ! isset( $lite_actions[ $action_type ] ) ) {
			wp_die();
		}

		global $frm_vars;

		/**
		 * @var FrmFormAction
		 */
		$action_control = self::get_form_actions( $action_type );
		$action_control->_set( $action_key );

		$form_id         = FrmAppHelper::get_param( 'form_id', '', 'post', 'absint' );
		$form_action     = $action_control->prepare_new( $form_id );
		$existing_titles = (array) FrmAppHelper::get_post_param( 'existing_titles', array(), 'sanitize_text_field' );

		if ( $existing_titles ) {
			$form_action->post_title = self::get_unique_action_title( $form_action->post_title, $existing_titles );
		}

		$use_logging = self::should_show_log_message( $action_type );
		$values      = array();
		$form        = self::fields_to_values( $form_id, $values );

		include FrmAppHelper::plugin_path() . '/classes/views/frm-form-actions/form_action.php';
		wp_die();
	}

	/**
	 * Returns the first available title not in $existing_titles, appending " (2)", " (3)", etc. if needed.
	 *
	 * @since 6.31
	 *
	 * @param string   $base_title      Default action title from the action type.
	 * @param string[] $existing_titles Titles currently visible in the form editor.
	 *
	 * @return string
	 */
	private static function get_unique_action_title( $base_title, array $existing_titles ) {
		$taken = array_flip( $existing_titles );
		$title = $base_title;

		for ( $n = 2; isset( $taken[ $title ] ); $n++ ) {
			$title = $base_title . ' (' . $n . ')';
		}

		return $title;
	}

	public static function fill_action() {
		FrmAppHelper::permission_check( 'frm_edit_forms' );
		check_ajax_referer( 'frm_ajax', 'nonce' );

		$action_key     = FrmAppHelper::get_param( 'action_id', '', 'post', 'absint' );
		$action_type    = FrmAppHelper::get_param( 'action_type', '', 'post', 'sanitize_text_field' );
		$action_control = self::get_form_actions( $action_type );

		if ( ! $action_control ) {
			wp_die();
		}

		$form_action = $action_control->get_single_action( $action_key );
		$values      = array();
		$form        = self::fields_to_values( $form_action->menu_order, $values );
		$use_logging = self::should_show_log_message( $action_type );

		include FrmAppHelper::plugin_path() . '/classes/views/frm-form-actions/_action_inside.php';
		wp_die();
	}

	/**
	 * @since 3.06.04
	 *
	 * @param string $action_type
	 *
	 * @return bool
	 */
	private static function should_show_log_message( $action_type ) {
		$logging = array(
			'activecampaign',
			'api',
			'aweber',
			'campaignmonitor',
			'constantcontact',
			'convertkit',
			'getresponse',
			'googlespreadsheet',
			'hubspot',
			'mailchimp',
			'mailpoet',
			'n8n',
			'salesforce',
			'twilio',
			'zapier',
		);

		return in_array( $action_type, $logging, true ) && ! function_exists( 'frm_log_autoloader' );
	}

	/**
	 * @since x.x
	 *
	 * @param object $form_action
	 *
	 * @return bool
	 */
	public static function should_show_notice_about_using_the_same_to_from_email( $form_action ) {
		$settings = new FrmSettings();

		if ( ! empty( $settings->default_email ) && $settings->default_email !== FrmEmailHelper::get_default_from_email() ) {
			return false;
		}

		return $form_action->post_excerpt === 'email' && ! get_user_meta( wp_get_current_user()->ID, 'frm_dismiss_default_email_message', true );
	}

	/**
	 * @param int|string $form_id
	 * @param array      $values
	 *
	 * @return object
	 */
	private static function fields_to_values( $form_id, array &$values ) {
		$form = FrmForm::getOne( $form_id );

		$values = array(
			'fields' => array(),
			'id'     => $form->id,
		);

		$fields = FrmField::get_all_for_form( $form->id );

		foreach ( $fields as $k => $f ) {
			$f    = (array) $f;
			$opts = (array) $f['field_options'];
			$f    = array_merge( $opts, $f );

			if ( ! isset( $f['post_field'] ) ) {
				$f['post_field'] = '';
			}
			$values['fields'][] = $f;
			unset( $k, $f );
		}

		return $form;
	}

	/**
	 * @param int $form_id
	 *
	 * @return void
	 */
	public static function update_settings( $form_id ) {
		FrmAppHelper::permission_check( 'frm_edit_forms' );
		$process_form = FrmAppHelper::get_post_param( 'process_form', '', 'sanitize_text_field' );

		if ( ! wp_verify_nonce( $process_form, 'process_form_nonce' ) ) {
			$frm_settings = FrmAppHelper::get_settings();
			$error_args   = array(
				'title'      => __( 'Verification failed', 'formidable' ),
				'body'       => $frm_settings->admin_permission,
				'cancel_url' => add_query_arg(
					array(
						'page'       => 'formidable',
						'frm_action' => 'settings',
						'id'         => $form_id,
					),
					admin_url( 'admin.php?' )
				),
			);
			FrmAppController::show_error_modal( $error_args );
			return;
		}

		global $wpdb;

		$registered_actions = self::$registered_actions->actions;

		$old_actions = FrmDb::get_col(
			$wpdb->posts,
			array(
				'post_type'  => self::$action_post_type,
				'menu_order' => $form_id,
			),
			'ID'
		);
		$new_actions = array();

		foreach ( $registered_actions as $registered_action ) {
			$action_ids = $registered_action->update_callback( $form_id );

			if ( $action_ids ) {
				$new_actions[] = $action_ids;
			}
		}

		// Only use array_merge if there are new actions.
		if ( $new_actions ) {
			$new_actions = call_user_func_array( 'array_merge', $new_actions );
		}

		$old_actions = array_diff( $old_actions, $new_actions );

		self::delete_missing_actions( $old_actions );

		FrmOnSubmitHelper::save_on_submit_settings( $form_id );
	}

	/**
	 * @param array $old_actions
	 *
	 * @return void
	 */
	public static function delete_missing_actions( $old_actions ) {
		if ( ! $old_actions ) {
			return;
		}

		foreach ( $old_actions as $old_id ) {
			wp_delete_post( $old_id );
		}

		FrmDb::cache_delete_group( 'frm_actions' );
	}

	/**
	 * @param int|string $entry_id
	 * @param int|string $form_id
	 * @param array      $args
	 *
	 * @return void
	 */
	public static function trigger_create_actions( $entry_id, $form_id, $args = array() ) {
		$filter_args             = $args;
		$filter_args['entry_id'] = $entry_id;
		$filter_args['form_id']  = $form_id;

		/**
		 * @since 2.0.23
		 * @since 6.11.2 $filter_args is now passed instead of $args. It includes additional ID data.
		 *
		 * @param string $event 'create' by default. Pro may filter this value to 'draft' instead.
		 * @param array  $filter_args
		 */
		$event = apply_filters( 'frm_trigger_create_action', 'create', $filter_args );

		self::trigger_actions( $event, $form_id, $entry_id, 'all', $args );
	}

	/**
	 * @param string            $event
	 * @param int|object|string $form
	 * @param int|object|string $entry
	 * @param string            $type
	 * @param array             $args
	 *
	 * @return void
	 */
	public static function trigger_actions( $event, $form, $entry, $type = 'all', $args = array() ) { // phpcs:ignore SlevomatCodingStandard.Complexity.Cognitive.ComplexityTooHigh
		$action_status = array(
			'post_status' => 'publish',
		);
		$form_actions  = FrmFormAction::get_action_for_form( is_object( $form ) ? $form->id : $form, $type, $action_status );

		if ( ! $form_actions ) {
			return;
		}

		FrmForm::maybe_get_form( $form );

		if ( ! is_object( $form ) ) {
			return;
		}

		$link_settings = self::get_form_actions( $type );

		if ( 'all' !== $type ) {
			$link_settings = array( $type => $link_settings );
		}

		$stored_actions  = array();
		$action_priority = array();

		if ( in_array( $event, array( 'create', 'update' ), true ) && defined( 'WP_IMPORTING' ) && WP_IMPORTING ) {
			$this_event = 'import';
		} else {
			$this_event = $event;
		}

		foreach ( $form_actions as $action ) {
			$skip_this_action = ! in_array( $this_event, $action->post_content['event'], true ) || FrmOnSubmitAction::$slug === $action->post_excerpt;
			$skip_this_action = apply_filters( 'frm_skip_form_action', $skip_this_action, compact( 'action', 'entry', 'form', 'event' ) );

			if ( $skip_this_action ) {
				continue;
			}

			if ( ! is_object( $entry ) ) {
				$entry = FrmEntry::getOne( $entry, true );
			}

			if ( ! $entry || ( FrmEntriesHelper::DRAFT_ENTRY_STATUS === (int) $entry->is_draft && 'draft' !== $event ) ) {
				continue;
			}

			if ( FrmSpamEntriesHelper::is_spam( $entry ) ) {
				// Actions never run for spam. They can be triggered when the entry is marked as not spam.
				continue;
			}

			$child_entry = ( is_numeric( $form->parent_form_id ) && $form->parent_form_id ) || ( $entry && ( (int) $entry->form_id !== (int) $form->id || $entry->parent_item_id ) ) || ! empty( $args['is_child'] ); // phpcs:ignore SlevomatCodingStandard.Files.LineLength.LineTooLong

			if ( $child_entry ) {
				// Maybe trigger actions for sub forms
				$trigger_children = apply_filters( 'frm_use_embedded_form_actions', false, compact( 'form', 'entry' ) );

				if ( ! $trigger_children ) {
					continue;
				}
			}

			// Check conditional logic.
			$stop = FrmFormAction::action_conditions_met( $action, $entry );

			if ( $stop ) {
				continue;
			}

			// Store actions so they can be triggered with the correct priority.
			$stored_actions[ $action->ID ]  = $action;
			$action_priority[ $action->ID ] = $link_settings[ $action->post_excerpt ]->action_options['priority'];

			unset( $action );
		}//end foreach

		if ( $stored_actions ) {
			asort( $action_priority );

			// Make sure hooks are loaded.
			new FrmNotification();

			foreach ( $action_priority as $action_id => $priority ) {
				$action = $stored_actions[ $action_id ];

				/**
				 * Allows custom form action trigger.
				 *
				 * @since 6.10
				 *
				 * @param bool   $skip   Skip default trigger.
				 * @param object $action Action object.
				 * @param object $entry  Entry object.
				 * @param object $form   Form object.
				 * @param string $event  Event ('create' or 'update').
				 */
				if ( false === apply_filters( 'frm_custom_trigger_action', false, $action, $entry, $form, $event ) ) {
					do_action( 'frm_trigger_' . $action->post_excerpt . '_action', $action, $entry, $form, $event );
					do_action( 'frm_trigger_' . $action->post_excerpt . '_' . $event . '_action', $action, $entry, $form );
				}

				// If post is created, get updated $entry object.
				if ( $action->post_excerpt === 'wppost' && $event === 'create' ) {
					$entry = FrmEntry::getOne( $entry->id, true );
				}
			}//end foreach
		}//end if
	}

	/**
	 * @param int|string $form_id
	 * @param array      $values
	 * @param array      $args
	 *
	 * @return void
	 */
	public static function duplicate_form_actions( $form_id, $values, $args = array() ) {
		if ( empty( $args['old_id'] ) ) {
			// Continue if we know which actions to copy.
			return;
		}

		/**
		 * @var array
		 */
		$action_controls = self::get_form_actions();

		foreach ( $action_controls as $action_control ) {
			$action_control->duplicate_form_actions( $form_id, $args['old_id'] );
			unset( $action_control );
		}
	}

	/**
	 * @param string $where
	 *
	 * @return string
	 */
	public static function limit_by_type( $where ) {
		global $frm_vars, $wpdb;

		if ( ! isset( $frm_vars['action_type'] ) ) {
			return $where;
		}

		return $where . $wpdb->prepare( ' AND post_excerpt = %s ', $frm_vars['action_type'] );
	}

	/**
	 * Prevent WPML from filtering form actions based on the active language.
	 *
	 * @since 6.20
	 *
	 * @param bool|null $null
	 * @param string    $post_type
	 *
	 * @return bool|null
	 */
	public static function prevent_wpml_translations( $null, $post_type ) {
		return self::$action_post_type === $post_type ? false : $null;
	}

	/**
	 * If Pro is not connected, hook a filter that will force all non-Lite
	 * actions to inactive so the upgrade popup is shown instead.
	 *
	 * @since 6.31
	 *
	 * @return void
	 */
	private static function maybe_setup_unlicensed_action_gate() {
		if ( FrmAppHelper::pro_is_connected() ) {
			return;
		}

		add_filter( 'frm_registered_form_actions', array( self::class, 'disable_unlicensed_actions' ), 100 );
	}

	/**
	 * For every registered action that is not a Lite action, add a per-action
	 * options filter that forces it to inactive with the upgrade class.
	 *
	 * Runs inside apply_filters('frm_registered_form_actions') at priority 100,
	 * so the per-key option filters are in place before the class constructors
	 * run in the foreach loop that follows.
	 *
	 * @since 6.31
	 *
	 * @param array $actions Map of action_key => class_name.
	 *
	 * @return array
	 */
	public static function disable_unlicensed_actions( $actions ) {
		$lite_actions = array_fill_keys( self::get_lite_actions(), true );

		foreach ( array_keys( $actions ) as $key ) {
			if ( isset( $lite_actions[ $key ] ) ) {
				continue;
			}

			add_filter(
				'frm_' . $key . '_action_options',
				function ( $options ) {
					$options['active'] = false;

					if ( ! str_contains( $options['classes'], 'frm_show_upgrade' ) ) {
						$options['classes'] .= ' frm_show_upgrade';
					}

					return $options;
				}
			);
		}//end foreach

		return $actions;
	}

	/**
	 * Get action keys that are available in Lite without a Pro license.
	 *
	 * @since 6.31
	 *
	 * @return string[]
	 */
	public static function get_lite_actions() {
		return apply_filters( 'frm_lite_form_actions', array( 'on_submit', 'email', 'payment', 'stripe', 'square', 'paypal', 'gated_content' ) );
	}

	/**
	 * Single source of truth for learn-more URL slugs used in
	 * upgrade modals for non-Lite form actions.
	 *
	 * Slugs without '/' are KB doc slugs (knowledgebase/ prefix is added).
	 * Slugs with '/' are direct paths (e.g. features/) used as-is.
	 *
	 * @since 6.31
	 *
	 * @return array<string,string> Map of action_key => URL slug.
	 */
	public static function get_action_learn_more_links() {
		return array(
			'wppost'            => 'features/user-submitted-posts-wordpress-forms',
			'register'          => 'user-registration',
			'paypal'            => 'features/paypal-wordpress-payments',
			'quiz'              => 'quiz-maker-forms',
			'quiz_outcome'      => 'quiz-maker-forms',
			'aweber'            => 'features/aweber-addon',
			'mailchimp'         => 'features/mailchimp-addon',
			'zapier'            => 'features/form-entry-routing-with-zapier',
			'twilio'            => 'features/twilio-sms-form-notifications',
			'activecampaign'    => 'features/entries-to-activecampaign',
			'salesforce'        => 'features/form-entries-to-salesforce',
			'constantcontact'   => 'features/entries-to-constant-contact',
			'getresponse'       => 'features/form-entries-to-getresponse',
			'hubspot'           => 'features/form-entries-to-hubspot',
			'mailpoet'          => 'features/mailpoet-newsletters-addon',
			'api'               => 'features/wordpress-form-api',
			'googlespreadsheet' => 'features/google-sheets',
			'n8n'               => 'features/connect-your-forms-to-any-app-with-n8n',
			'convertkit'        => 'features/convertkit',
		);
	}

	/**
	 * Look up the learn-more doc slug for a given action key.
	 *
	 * @since 6.31
	 *
	 * @param string $action_key Action identifier (e.g. 'register').
	 *
	 * @return string Doc slug or empty string.
	 */
	private static function get_learn_more_slug( $action_key ) {
		$links = self::get_action_learn_more_links();
		return $links[ $action_key ] ?? '';
	}
}

class Frm_Form_Action_Factory {

	/**
	 * @var array
	 */
	public $actions = array();

	public function __construct() {
		add_action( 'frm_form_actions_init', array( $this, '_register_actions' ), 100 );
	}

	/**
	 * @param string $action_class
	 *
	 * @return void
	 */
	public function register( $action_class ) {
		$this->actions[ $action_class ] = new $action_class();
	}

	/**
	 * @param string $action_class
	 *
	 * @return void
	 */
	public function unregister( $action_class ) {
		if ( isset( $this->actions[ $action_class ] ) ) {
			unset( $this->actions[ $action_class ] );
		}
	}

	/**
	 * @return void
	 */
	public function _register_actions() {
		$keys = array_keys( $this->actions );

		foreach ( $keys as $key ) {
			// Don't register new action if old action with the same id is already registered
			if ( ! isset( $this->actions[ $key ] ) ) {
				$this->actions[ $key ]->_register();
			}
		}
	}
}
