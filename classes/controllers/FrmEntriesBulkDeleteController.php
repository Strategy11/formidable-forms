<?php
if ( ! defined( 'ABSPATH' ) ) {
	die( 'You are not allowed to call this page directly.' );
}

/**
 * Bulk delete on the entries list: the checkbox column, the Delete bulk action, and the
 * option to select every entry the list matches instead of only the rows on one page.
 *
 * Pro can take over a select all delete with the frm_pre_bulk_delete_entries filter, so it
 * can delete a whole form with a few queries and decide which "entry is deleted" actions run.
 *
 * @since x.x
 */
class FrmEntriesBulkDeleteController {

	/**
	 * The bulk action name in the bulk actions dropdown.
	 *
	 * @var string
	 */
	const ACTION = 'bulk_delete';

	/**
	 * The nonce action that guards bulk deletes. The nonce is printed above the entries table.
	 *
	 * @var string
	 */
	const NONCE = 'frm_bulk_delete_entries';

	/**
	 * The request field that carries the bulk delete nonce.
	 *
	 * @var string
	 */
	const NONCE_FIELD = 'frm_bulk_delete_nonce';

	/**
	 * The nonce action sent along with a select all request. Pro uses the same action to check
	 * select all requests for the bulk actions it adds, such as Export to CSV.
	 *
	 * @var string
	 */
	const SELECT_ALL_NONCE = 'frm_select_all_entries';

	/**
	 * Whether Lite handles bulk delete. Pro versions released before Lite had bulk delete show
	 * their own checkbox column, bulk action and select all script, so Lite stays out of the way
	 * until Pro is updated. An updated Pro defines the method it hooks in with.
	 *
	 * @since x.x
	 *
	 * @return bool
	 */
	public static function is_enabled() {
		if ( ! has_action( 'frm_entry_action_route', 'FrmProEntriesController::route' ) ) {
			return true;
		}

		return is_callable( 'FrmProEntriesController::delete_all_matching_entries' );
	}

	/**
	 * Whether the current user can delete entries from the list.
	 *
	 * @since x.x
	 *
	 * @return bool
	 */
	public static function can_bulk_delete() {
		return self::is_enabled() && current_user_can( 'frm_delete_entries' );
	}

	/**
	 * Delete the selected entries before the page renders, then redirect, so reloading the
	 * page afterwards cannot delete anything again. The script posts the list's form for a
	 * delete, while searching and paging still use GET.
	 *
	 * @since x.x
	 *
	 * @return void
	 */
	public static function maybe_bulk_delete() {
		if ( ! self::is_bulk_delete_request() ) {
			return;
		}

		$params = FrmForm::get_admin_params();

		// The list's form posts its fields, so the form id may not be in the URL.
		$params['form'] = FrmAppHelper::get_param( 'form', $params['form'], 'request', 'absint' );
		$result         = self::bulk_delete( $params );

		wp_safe_redirect( self::get_list_url( $params, $result ) );
		exit;
	}

	/**
	 * @since x.x
	 *
	 * @return bool
	 */
	private static function is_bulk_delete_request() {
		if ( 'POST' !== FrmAppHelper::get_server_value( 'REQUEST_METHOD' ) || ! FrmAppHelper::is_admin_page( 'formidable-entries' ) ) {
			return false;
		}

		return self::is_enabled() && self::ACTION === self::get_requested_action();
	}

	/**
	 * The bulk action picked in either dropdown, as WP_List_Table reads it. The Filter button
	 * shares the form with the bulk actions, and filtering never applies one.
	 *
	 * @since x.x
	 *
	 * @return string
	 */
	private static function get_requested_action() {
		if ( '' !== FrmAppHelper::get_param( 'filter_action', '', 'request', 'sanitize_text_field' ) ) {
			return '';
		}

		$action = FrmAppHelper::get_param( 'action', '', 'request', 'sanitize_text_field' );

		if ( '-1' === $action || '' === $action ) {
			$action = FrmAppHelper::get_param( 'action2', '', 'request', 'sanitize_text_field' );
		}

		return (string) $action;
	}

	/**
	 * @since x.x
	 *
	 * @param array $params The admin params, including the form id.
	 *
	 * @return array{error: string, deleted: int}
	 */
	private static function bulk_delete( $params ) {
		$result  = array(
			'error'   => '',
			'deleted' => 0,
		);
		$form_id = (int) $params['form'];

		if ( ! current_user_can( 'frm_delete_entries' ) || ! wp_verify_nonce( FrmAppHelper::get_param( self::NONCE_FIELD, '', 'request', 'sanitize_text_field' ), self::NONCE ) ) {
			$result['error'] = 'bulk_permission_error';
			return $result;
		}

		$select_all = self::is_selecting_all_entries();

		if ( $select_all ) {
			/**
			 * Allows hiding the option to delete every entry in a form.
			 *
			 * @param bool $show    Whether every entry in the form can be deleted at once.
			 * @param int  $form_id The form the entries belong to.
			 */
			if ( ! $form_id || ! apply_filters( 'frm_show_delete_all', true, $form_id ) ) {
				$result['error'] = $form_id ? 'bulk_permission_error' : 'no_entries_selected';
				return $result;
			}

			$entry_ids = array();
		} else {
			$entry_ids = self::get_selected_entry_ids();

			if ( ! $entry_ids ) {
				$result['error'] = 'no_entries_selected';
				return $result;
			}
		}//end if

		$args = array(
			'form_id'    => $form_id,
			'select_all' => $select_all,
			'entry_ids'  => $entry_ids,
			'params'     => $params,
		);

		/**
		 * Allows deleting the entries some other way. Return the number of entries deleted to
		 * skip deleting them one at a time.
		 *
		 * @since x.x
		 *
		 * @param int|null $deleted Null to let Lite delete the entries.
		 * @param array    $args {
		 *
		 *     @type int   $form_id    The listed form, or 0 when every form is listed.
		 *     @type bool  $select_all True to delete every entry the list matches, on every page.
		 *     @type int[] $entry_ids  The ticked entries. Empty when select_all is true.
		 *     @type array $params     The admin params, including the form id.
		 * }
		 */
		$deleted = apply_filters( 'frm_pre_bulk_delete_entries', null, $args );

		if ( is_numeric( $deleted ) ) {
			$result['deleted'] = (int) $deleted;
			return $result;
		}

		if ( $select_all ) {
			self::raise_limits();
			$entry_ids = self::get_matching_entry_ids( $params );
		}

		$result['deleted'] = self::destroy_entries( $entry_ids );

		return $result;
	}

	/**
	 * Whether the request is for every entry the list matches, rather than the ticked rows.
	 * Select all is not offered in the Spam tab, where entries are reviewed one at a time.
	 *
	 * @since x.x
	 *
	 * @return bool
	 */
	public static function is_selecting_all_entries() {
		return '1' === FrmAppHelper::get_param( 'select_all', '', 'request', 'sanitize_text_field' ) && ! FrmSpamEntriesController::is_spam_tab();
	}

	/**
	 * @since x.x
	 *
	 * @return int[]
	 */
	private static function get_selected_entry_ids() {
		$items = FrmAppHelper::get_param( 'item-action', array(), 'request', 'sanitize_text_field' );

		if ( ! is_array( $items ) ) {
			$items = explode( ',', $items );
		}

		return array_values( array_filter( array_map( 'absint', $items ) ) );
	}

	/**
	 * Resolve a select all request through the same list class and search as the entries table.
	 *
	 * @since x.x
	 *
	 * @param array $params The admin params, including the form id.
	 *
	 * @return int[]
	 */
	private static function get_matching_entry_ids( $params ) {
		$list_class = apply_filters( 'frm_entries_list_class', 'FrmEntriesListHelper' );

		if ( ! is_string( $list_class ) || ! class_exists( $list_class ) || ! method_exists( $list_class, 'get_matching_entry_ids' ) ) {
			$list_class = 'FrmEntriesListHelper';
		}

		/**
		 * @var FrmEntriesListHelper $list
		 */
		$list = new $list_class( array( 'params' => $params ) );

		return $list->get_matching_entry_ids();
	}

	/**
	 * Delete each entry so its files, child entries and other data are cleaned up with it.
	 *
	 * @since x.x
	 *
	 * @param int[] $entry_ids
	 *
	 * @return int The number of entries deleted.
	 */
	private static function destroy_entries( $entry_ids ) {
		$deleted = 0;

		foreach ( $entry_ids as $entry_id ) {
			if ( FrmEntry::destroy( $entry_id ) ) {
				++$deleted;
			}
		}

		return $deleted;
	}

	/**
	 * Every match is deleted in one request, so allow more memory and time where the server
	 * permits it.
	 *
	 * @since x.x
	 *
	 * @return void
	 */
	private static function raise_limits() {
		wp_raise_memory_limit( 'admin' );

		if ( function_exists( 'set_time_limit' ) ) {
			set_time_limit( 0 );
		}
	}

	/**
	 * The entries list URL to return to after deleting. It keeps the form, tab and search for
	 * context, and drops the action, the selection and the nonces.
	 *
	 * @since x.x
	 *
	 * @param array $params The admin params, including the form id.
	 * @param array $result The result of the bulk delete.
	 *
	 * @return string
	 */
	private static function get_list_url( $params, $result ) {
		$args = array(
			'page'       => 'formidable-entries',
			'frm_action' => 'list',
		);

		if ( $params['form'] ) {
			$args['form'] = (int) $params['form'];
		}

		foreach ( array( 's', 'fid', 'orderby', 'order', FrmSpamEntriesController::TAB_PARAM ) as $key ) {
			$value = FrmAppHelper::get_param( $key, '', 'request', 'sanitize_text_field' );

			if ( '' !== $value ) {
				$args[ $key ] = rawurlencode( $value );
			}
		}

		if ( $result['error'] ) {
			$args['message'] = $result['error'];
		} else {
			$args['message'] = 'bulk_deleted';
			$args['deleted'] = $result['deleted'];
		}

		return add_query_arg( $args, admin_url( 'admin.php' ) );
	}

	/**
	 * The notice to show on the entries list after a bulk delete redirected back to it.
	 *
	 * @since x.x
	 *
	 * @return array{0: string, 1: string[]} The success message and the errors.
	 */
	public static function get_list_notices() {
		$message = '';
		$errors  = array();

		if ( ! self::is_enabled() ) {
			return array( $message, $errors );
		}

		switch ( FrmAppHelper::get_param( 'message', '', 'get', 'sanitize_text_field' ) ) {
			case 'bulk_deleted':
				$message = self::get_deleted_message( FrmAppHelper::get_param( 'deleted', 0, 'get', 'absint' ) );
				break;

			case 'no_entries_selected':
				$errors[] = __( 'No entries were selected.', 'formidable' );
				break;

			case 'bulk_permission_error':
				$errors[] = FrmAppHelper::get_settings()->admin_permission;
				break;
		}

		return array( $message, $errors );
	}

	/**
	 * @since x.x
	 *
	 * @param int $deleted The number of entries deleted.
	 *
	 * @return string
	 */
	private static function get_deleted_message( $deleted ) {
		/* translators: %d: number of entries deleted. */
		return sprintf( _n( '%d entry was deleted.', '%d entries were deleted.', $deleted, 'formidable' ), $deleted );
	}

	/**
	 * Print the nonce the bulk delete request is checked with.
	 *
	 * @since x.x
	 *
	 * @return void
	 */
	public static function nonce_field() {
		if ( self::can_bulk_delete() ) {
			wp_nonce_field( self::NONCE, self::NONCE_FIELD, false );
		}
	}

	/**
	 * Add the checkbox column the bulk actions use.
	 *
	 * @since x.x
	 *
	 * @param array $columns
	 *
	 * @return array
	 */
	public static function add_checkbox_column( $columns ) {
		if ( ! self::can_bulk_delete() ) {
			return $columns;
		}

		return array( 'cb' => '<input type="checkbox" />' ) + $columns;
	}

	/**
	 * What the entries list script needs for the delete confirmation and to select every
	 * entry the list matches.
	 *
	 * @since x.x
	 *
	 * @return array|null Null when there is nothing to delete with.
	 */
	public static function get_script_data() {
		if ( ! self::can_bulk_delete() ) {
			return null;
		}

		$form_id = FrmAppHelper::get_param( 'form', 0, 'get', 'absint' );

		/** This filter is documented in FrmEntriesBulkDeleteController::bulk_delete() */
		$offers_select_all = $form_id && ! FrmSpamEntriesController::is_spam_tab() && apply_filters( 'frm_show_delete_all', true, $form_id );

		return array(
			'selectAll'      => $offers_select_all,
			'selectAllNonce' => $offers_select_all ? wp_create_nonce( self::SELECT_ALL_NONCE ) : '',
			// A search narrows the list, so selecting all is not selecting the whole form.
			'isFilteredList' => '' !== FrmAppHelper::get_param( 's', '', 'get', 'sanitize_text_field' ),
		);
	}
}
