<?php
/**
 * Spam entries controller.
 *
 * @since 7.0
 *
 * @package Formidable
 */

if ( ! defined( 'ABSPATH' ) ) {
	die( 'You are not allowed to call this page directly.' );
}

class FrmSpamEntriesController {

	/**
	 * The GET param and value used for the Spam tab of the entries list.
	 *
	 * @since 7.0
	 *
	 * @var string
	 */
	const TAB_PARAM = 'entry_status';

	/**
	 * @since 7.0
	 *
	 * @var string
	 */
	const TAB_VALUE = 'spam';

	/**
	 * Form action types that need data from the original browser session, so they cannot run later.
	 *
	 * @since 7.0
	 *
	 * @var string[]
	 */
	const ACTIONS_THAT_CANNOT_RUN_LATER = array( 'payment', 'stripe', 'square', 'paypal', 'authnet_aim', 'on_submit' );

	/**
	 * The form actions selected in the "Not spam" modal while they are being triggered.
	 *
	 * @since 7.0
	 *
	 * @var int[]
	 */
	private static $selected_action_ids = array();

	/**
	 * Check if the entries list is showing the Spam tab.
	 *
	 * @since 7.0
	 *
	 * @return bool
	 */
	public static function is_spam_tab() {
		return self::TAB_VALUE === FrmAppHelper::simple_get( self::TAB_PARAM, 'sanitize_title' );
	}

	/**
	 * Get the URL of an entries list tab.
	 *
	 * @since 7.0
	 *
	 * @param bool       $spam    True for the Spam tab.
	 * @param int|string $form_id The form being filtered, if any.
	 *
	 * @return string
	 */
	public static function get_tab_url( $spam, $form_id = 0 ) {
		$args = array( 'page' => 'formidable-entries' );

		if ( $form_id ) {
			$args['form'] = (int) $form_id;
		}

		if ( $spam ) {
			$args[ self::TAB_PARAM ] = self::TAB_VALUE;
		}

		return add_query_arg( $args, admin_url( 'admin.php' ) );
	}

	/**
	 * Get the form to return to after moderating an entry.
	 * The list keeps its form filter, and the entry page returns to the entry's form.
	 *
	 * @since 7.0
	 *
	 * @param object $entry The entry being moderated.
	 *
	 * @return int The form ID, or 0 for all forms.
	 */
	public static function get_list_form_id( $entry ) {
		$form_id = FrmAppHelper::simple_get( 'form', 'absint' );

		if ( ! $form_id && 'show' === FrmAppHelper::simple_get( 'frm_action', 'sanitize_title' ) ) {
			return (int) ( $entry->form_id ?? 0 );
		}

		return (int) $form_id;
	}

	/**
	 * Show the Entries and Spam tabs above the entries list.
	 *
	 * @since 7.0
	 *
	 * @param false|object $form The form being filtered, if any.
	 *
	 * @return void
	 */
	public static function show_tabs( $form ) {
		$form_id    = $form ? $form->id : 0;
		$active_tab = self::is_spam_tab() ? 'spam' : 'entries';
		$spam_count = FrmSpamEntriesHelper::count( $form_id );

		include FrmAppHelper::plugin_path() . '/classes/views/frm-entries/tabs.php';
	}

	/**
	 * Spam entries can be viewed, marked as not spam or deleted. They cannot be edited or duplicated.
	 *
	 * @since 7.0
	 *
	 * @param array  $actions Row action links keyed by action.
	 * @param object $item    The entry in the row.
	 *
	 * @return array
	 */
	public static function row_actions( $actions, $item ) {
		if ( ! FrmSpamEntriesHelper::is_spam( $item ) ) {
			if ( self::can_mark_as_spam( $item ) ) {
				$link_attrs = array( 'href' => esc_url( self::get_mark_spam_url( $item ) ) );
				$link_class = self::get_mark_spam_link_class();

				if ( $link_class ) {
					$link_attrs['class'] = $link_class;
				}

				$actions['mark_spam'] = '<a' . FrmAppHelper::array_to_html_params( $link_attrs ) . '>' . esc_html__( 'Mark as spam', 'formidable' ) . '</a>';
			}

			return $actions;
		}

		unset( $actions['edit'], $actions['duplicate'] );

		if ( ! self::current_user_can_moderate() ) {
			return $actions;
		}

		$not_spam = array(
			'not_spam' => '<a href="' . esc_url( self::get_not_spam_url( $item ) ) . '">' . esc_html__( 'Not spam', 'formidable' ) . '</a>',
		);

		// Show "Not spam" right after "View".
		return array_slice( $actions, 0, 1, true ) + $not_spam + array_slice( $actions, 1, null, true );
	}

	/**
	 * Remove the edit, duplicate and resend links from the sidebar of a spam entry, and add "Not spam".
	 *
	 * @since 7.0
	 *
	 * @param array $actions Sidebar action links keyed by action.
	 * @param array $args    Includes `id` and `entry`.
	 *
	 * @return array
	 */
	public static function sidebar_actions( $actions, $args ) {
		$entry = $args['entry'] ?? null;

		if ( ! FrmSpamEntriesHelper::is_spam( $entry ) ) {
			if ( self::can_mark_as_spam( $entry ) ) {
				$actions['frm_mark_spam'] = array(
					'url'   => self::get_mark_spam_url( $entry ),
					'label' => __( 'Mark as spam', 'formidable' ),
					'icon'  => 'frmfont frm_alert_icon',
				);

				$link_class = self::get_mark_spam_link_class();

				if ( $link_class ) {
					$actions['frm_mark_spam']['class'] = $link_class;
				}
			}

			return $actions;
		}

		unset( $actions['frm_edit'], $actions['frm_duplicate'], $actions['frm_resend'] );

		if ( ! self::current_user_can_moderate() ) {
			return $actions;
		}

		$not_spam = array(
			'frm_not_spam' => array(
				'url'   => self::get_not_spam_url( $entry ),
				'label' => __( 'Mark as Not Spam', 'formidable' ),
				'class' => 'frm-open-not-spam-modal',
				'icon'  => 'frmfont frm_checkmark_icon',
			),
		);

		return $not_spam + $actions;
	}

	/**
	 * Show a notice and the "Not spam" modal at the top of a spam entry.
	 *
	 * @since 7.0
	 *
	 * @param array $args Includes `id` and `form`.
	 *
	 * @return void
	 */
	public static function show_spam_notice( $args ) {
		$entry = FrmEntry::getOne( $args['id'] );

		if ( ! FrmSpamEntriesHelper::is_spam( $entry ) ) {
			return;
		}

		$form            = $args['form'];
		$source_label    = FrmSpamEntriesHelper::get_source_label( $entry );
		$can_moderate    = self::current_user_can_moderate();
		$manual_spam     = FrmSpamEntriesHelper::is_manual_spam( $entry );
		$pending_actions = $can_moderate && ! $manual_spam ? self::get_pending_actions( $form ) : array();
		$open_modal      = $can_moderate && FrmAppHelper::simple_get( 'not_spam', 'absint' );
		$can_report_ham  = $can_moderate && FrmSpamEntriesHelper::is_akismet_available() && FrmSpamEntriesHelper::is_akismet_spam( $entry );

		include FrmAppHelper::plugin_path() . '/classes/views/frm-entries/spam-notice.php';
	}

	/**
	 * Mark a submitted entry as spam after checking moderation permission and the nonce.
	 *
	 * @since 7.0
	 *
	 * @return void
	 */
	public static function mark_spam() {
		$entry_id = FrmAppHelper::simple_get( 'id', 'absint' );
		$nonce    = FrmAppHelper::simple_get( '_wpnonce', 'sanitize_text_field' );

		if ( ! self::current_user_can_moderate() || ! wp_verify_nonce( $nonce, 'frm_mark_spam_' . $entry_id ) ) {
			FrmAppController::show_error_modal(
				array(
					'title'      => __( 'Verification failed', 'formidable' ),
					'body'       => __( 'Unable to verify your request. Please reload the page and try again.', 'formidable' ),
					'cancel_url' => self::get_tab_url( false ),
				)
			);
			return;
		}

		$marked_now = FrmSpamEntriesHelper::mark_as_spam( $entry_id );

		// Reloading the page after marking the entry should not report a failure, or report the entry to Akismet again.
		$marked  = $marked_now || FrmSpamEntriesHelper::is_spam( FrmEntry::getOne( $entry_id ) );
		$message = $marked ? __( 'The entry was marked as spam.', 'formidable' ) : __( 'The entry could not be marked as spam.', 'formidable' );
		$errors  = array();

		if ( $marked_now && FrmAppHelper::simple_get( 'frm_akismet', 'absint' ) && ! self::report_to_akismet( $entry_id, 'spam' ) ) {
			$errors[] = self::get_akismet_report_error( $entry_id );
		}

		FrmEntriesController::display_list( $message, $errors );
	}

	/**
	 * Report an entry to Akismet when the moderator chose to.
	 *
	 * @since x.x
	 *
	 * @param int    $entry_id The moderated entry.
	 * @param string $type     Either spam or ham.
	 *
	 * @return bool Whether Akismet accepted the report.
	 */
	private static function report_to_akismet( $entry_id, $type ) {
		return FrmSpamEntriesHelper::is_akismet_available() && FrmSpamEntriesHelper::report_to_akismet( $entry_id, $type );
	}

	/**
	 * Explain why an entry could not be reported to Akismet.
	 * Entries saved without an IP address can never be reported, so say so instead of showing a generic failure.
	 *
	 * @since x.x
	 *
	 * @param int $entry_id The moderated entry.
	 *
	 * @return string
	 */
	private static function get_akismet_report_error( $entry_id ) {
		$entry = FrmEntry::getOne( $entry_id );

		if ( $entry && '' === trim( (string) $entry->ip ) ) {
			return __( 'The entry could not be reported to Akismet because no IP address was saved with it.', 'formidable' );
		}

		return __( 'The entry could not be reported to Akismet.', 'formidable' );
	}

	/**
	 * Show the "Mark as spam" modal on the entries pages when the entry can also be reported to Akismet.
	 * Without Akismet, "Mark as spam" stays a single click.
	 *
	 * @since x.x
	 *
	 * @return void
	 */
	public static function show_mark_spam_modal() {
		if ( ! FrmAppHelper::is_admin_page( 'formidable-entries' ) || ! self::get_mark_spam_link_class() ) {
			return;
		}

		include FrmAppHelper::plugin_path() . '/classes/views/frm-entries/mark-spam-modal.php';
	}

	/**
	 * Get the class that makes "Mark as spam" links open the modal.
	 *
	 * @since x.x
	 *
	 * @return string The class, or an empty string when there is nothing to choose and the link marks the entry right away.
	 */
	private static function get_mark_spam_link_class() {
		if ( ! self::current_user_can_moderate() || ! FrmSpamEntriesHelper::can_store_spam() || ! FrmSpamEntriesHelper::is_akismet_available() ) {
			return '';
		}

		return 'frm-open-mark-spam-modal';
	}

	/**
	 * @since 7.0
	 *
	 * @param object|null $entry The entry being moderated.
	 *
	 * @return bool
	 */
	private static function can_mark_as_spam( $entry ) {
		if ( ! is_object( $entry ) || ! isset( $entry->is_draft ) || FrmEntriesHelper::SUBMITTED_ENTRY_STATUS !== (int) $entry->is_draft ) {
			return false;
		}

		return self::current_user_can_moderate() && FrmSpamEntriesHelper::can_store_spam();
	}

	/**
	 * @since 7.0
	 *
	 * @param object $entry The entry being moderated.
	 *
	 * @return string
	 */
	private static function get_mark_spam_url( $entry ) {
		$url = add_query_arg(
			array(
				'page'       => 'formidable-entries',
				'frm_action' => 'mark_spam',
				'id'         => $entry->id,
			),
			self::get_tab_url( self::is_spam_tab(), self::get_list_form_id( $entry ) )
		);

		return wp_nonce_url( $url, 'frm_mark_spam_' . $entry->id );
	}

	/**
	 * Get the form actions that would have run when the entry was created.
	 *
	 * @since 7.0
	 *
	 * @param object $form
	 *
	 * @return array The action posts, keyed by ID.
	 */
	public static function get_pending_actions( $form ) {
		$pending = array();

		foreach ( FrmFormAction::get_action_for_form( $form->id ) as $action ) {
			$events = $action->post_content['event'] ?? array();

			if ( ! in_array( 'create', (array) $events, true ) || in_array( $action->post_excerpt, self::ACTIONS_THAT_CANNOT_RUN_LATER, true ) ) {
				continue;
			}

			$pending[ $action->ID ] = $action;
		}

		/**
		 * Allows changing the form actions that can run when an entry is marked as not spam.
		 *
		 * @since 7.0
		 *
		 * @param WP_Post[] $pending Actions keyed by ID.
		 * @param object    $form
		 */
		$filtered = apply_filters( 'frm_not_spam_pending_actions', $pending, $form );

		return is_array( $filtered ) ? $filtered : $pending;
	}

	/**
	 * Move a spam entry back to the entries list, and run the form actions that were selected.
	 * Triggered by the form in the "Not spam" modal.
	 *
	 * @since 7.0
	 *
	 * @return void
	 */
	public static function not_spam() {
		$entry_id = FrmAppHelper::get_post_param( 'id', 0, 'absint' );
		$error    = self::get_not_spam_error();

		if ( $error ) {
			FrmAppController::show_error_modal(
				array(
					'title'      => __( 'Verification failed', 'formidable' ),
					'body'       => $error,
					'cancel_url' => admin_url( 'admin.php?page=formidable-entries' ),
				)
			);
			return;
		}

		$entry = FrmEntry::getOne( $entry_id );

		if ( ! FrmSpamEntriesHelper::is_spam( $entry ) ) {
			FrmEntriesController::display_list();
			return;
		}

		$restored = FrmSpamEntriesHelper::restore_from_spam( $entry_id );

		if ( false === $restored ) {
			FrmAppController::show_error_modal(
				array(
					'title'      => __( 'Unable to restore entry', 'formidable' ),
					'body'       => __( 'The entry could not be marked as not spam. Please try again.', 'formidable' ),
					'cancel_url' => admin_url( 'admin.php?page=formidable-entries' ),
				)
			);
			return;
		}

		if ( ! $restored ) {
			// Another request restored the entry first, and it already ran the selected actions.
			FrmEntriesController::display_list();
			return;
		}

		$action_ids = FrmSpamEntriesHelper::is_manual_spam( $entry ) ? array() : self::get_selected_action_ids( $entry->form_id );

		if ( $action_ids ) {
			self::trigger_selected_actions( $entry_id, $action_ids );
		}

		$errors = array();

		// The nonce is checked in get_not_spam_error() before this runs.
		// phpcs:ignore WordPress.Security.NonceVerification.Missing
		if ( ! empty( $_POST['frm_not_spam_akismet'] ) && FrmSpamEntriesHelper::is_akismet_spam( $entry ) && ! self::report_to_akismet( $entry_id, 'ham' ) ) {
			$errors[] = self::get_akismet_report_error( $entry_id );
		}

		/**
		 * Fires after a spam entry is marked as not spam.
		 *
		 * @since 7.0
		 *
		 * @param int   $entry_id
		 * @param int[] $action_ids The form actions that were triggered.
		 */
		do_action( 'frm_entry_marked_not_spam', $entry_id, $action_ids );

		FrmEntriesController::display_list( __( 'The entry was marked as not spam.', 'formidable' ), $errors );
	}

	/**
	 * @since 7.0
	 *
	 * @return string The error message, or an empty string when the request is allowed.
	 */
	private static function get_not_spam_error() {
		if ( ! self::current_user_can_moderate() ) {
			return FrmAppHelper::get_settings()->admin_permission;
		}

		$nonce = FrmAppHelper::get_post_param( 'frm_not_spam_nonce', '', 'sanitize_text_field' );

		if ( ! wp_verify_nonce( $nonce, 'frm_not_spam' ) ) {
			return __( 'Unable to verify your request. Please reload the page and try again.', 'formidable' );
		}

		return '';
	}

	/**
	 * Get the posted action IDs that can run for the entry's form.
	 *
	 * @since 7.0
	 *
	 * @param int|string $form_id
	 *
	 * @return int[]
	 */
	private static function get_selected_action_ids( $form_id ) {
		$posted = array();

		// The nonce is checked in get_not_spam_error() before this runs.
		// phpcs:ignore WordPress.Security.NonceVerification.Missing
		if ( isset( $_POST['frm_not_spam_actions'] ) && is_array( $_POST['frm_not_spam_actions'] ) ) {
			// phpcs:ignore WordPress.Security.NonceVerification.Missing
			$posted = array_map( 'absint', wp_unslash( $_POST['frm_not_spam_actions'] ) );
		}

		$form = FrmForm::getOne( $form_id );

		if ( ! $posted || ! $form ) {
			return array();
		}

		return array_values( array_intersect( $posted, array_keys( self::get_pending_actions( $form ) ) ) );
	}

	/**
	 * Trigger the create actions for an entry, limited to the selected actions.
	 * Conditional logic still applies.
	 *
	 * @since 7.0
	 *
	 * @param int   $entry_id
	 * @param int[] $action_ids
	 *
	 * @return void
	 */
	private static function trigger_selected_actions( $entry_id, $action_ids ) {
		$entry = FrmEntry::getOne( $entry_id, true );

		if ( ! $entry ) {
			return;
		}

		self::$selected_action_ids = $action_ids;

		add_filter( 'frm_skip_form_action', self::class . '::skip_unselected_action', 99, 2 );
		FrmFormActionsController::trigger_actions( 'create', $entry->form_id, $entry );
		remove_filter( 'frm_skip_form_action', self::class . '::skip_unselected_action', 99 );

		self::$selected_action_ids = array();
	}

	/**
	 * Skip every form action that was not selected in the "Not spam" modal.
	 *
	 * @since 7.0
	 *
	 * @param bool  $skip Whether the action is already being skipped.
	 * @param array $args Includes `action`, `entry`, `form` and `event`.
	 *
	 * @return bool
	 */
	public static function skip_unselected_action( $skip, $args ) {
		return $skip || ! in_array( (int) $args['action']->ID, self::$selected_action_ids, true );
	}

	/**
	 * @since 7.0
	 *
	 * @param object $entry
	 *
	 * @return string
	 */
	private static function get_not_spam_url( $entry ) {
		return add_query_arg(
			array(
				'page'       => 'formidable-entries',
				'frm_action' => 'show',
				'id'         => (int) $entry->id,
				'not_spam'   => 1,
			),
			self::get_tab_url( self::is_spam_tab(), self::get_list_form_id( $entry ) )
		);
	}

	/**
	 * Deciding whether an entry is spam is moderation, so it uses the same permission as deleting entries.
	 *
	 * @since 7.0
	 *
	 * @return bool
	 */
	public static function current_user_can_moderate() {
		return FrmAppHelper::current_user_can( 'frm_delete_entries' );
	}
}
