<?php
if ( ! defined( 'ABSPATH' ) ) {
	die( 'You are not allowed to call this page directly.' );
}

class FrmEntriesListHelper extends FrmListHelper {

	/**
	 * @var string|null
	 */
	protected $column_name;

	/**
	 * @since 4.07
	 *
	 * @var bool|int
	 */
	public $total_items = 0;

	/**
	 * @param array $args
	 */
	public function __construct( $args ) {
		parent::__construct( $args );
		$this->screen->set_screen_reader_content(
			array(
				'heading_list' => esc_html__( 'Entries list', 'formidable' ),
			)
		);
	}

	/**
	 * @return void
	 */
	public function prepare_items() {
		$this->set_per_page();
		$s_query            = array();
		$join_form_in_query = false;

		$this->items = $this->get_entry_items( $s_query, $join_form_in_query );
		$this->set_total_items( $s_query );
		$this->prepare_pagination();
	}

	/**
	 * @param array $s_query
	 *
	 * @return void
	 */
	protected function set_total_items( $s_query ) {
		$this->total_items = FrmEntry::getRecordCount( $s_query );
	}

	/**
	 * Prepares pagination.
	 *
	 * @since 6.5.4
	 *
	 * @return void
	 */
	protected function prepare_pagination() {
		global $per_page;

		$this->set_pagination_args(
			array(
				'total_items' => $this->total_items,
				'per_page'    => $per_page,
			)
		);
	}

	/**
	 * Sets the global $per_page variable
	 *
	 * @since 6.5.4
	 *
	 * @return void
	 */
	protected function set_per_page() {
		global $per_page;
		$per_page = $this->get_items_per_page( 'formidable_page_formidable_entries_per_page' );
	}

	/**
	 * @since 6.5.4
	 *
	 * @param array $s_query
	 * @param bool  $join_form_in_query
	 *
	 * @return array
	 */
	protected function get_entry_items( &$s_query, &$join_form_in_query ) {
		global $per_page;
		$s_query = $this->get_search_query( $join_form_in_query );
		$limit   = $this->get_limit( $per_page );

		return FrmEntry::getAll( $s_query, $this->get_order_by(), $limit, true, $join_form_in_query );
	}

	/**
	 * The ids of every entry the list matches, on every page. Selecting all entries sends only
	 * the search that was used, and this resolves it to the entries on the server.
	 *
	 * @since x.x
	 *
	 * @return int[]
	 */
	public function get_matching_entry_ids() {
		global $wpdb;

		$join_form_in_query = false;
		$where              = $this->get_search_query( $join_form_in_query );
		$query              = 'SELECT it.id FROM ' . $wpdb->prefix . 'frm_items it' . FrmDb::prepend_and_or_where( ' WHERE ', $where );

		return array_map( 'absint', $wpdb->get_col( $query ) ); // phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared
	}

	/**
	 * @since 6.5.4
	 *
	 * @return string
	 */
	protected function get_order_by() {
		$sort = self::get_sort_parameters();
		return self::get_sort_query( $sort['orderby'], $sort['order'] );
	}

	/**
	 * Get the effective entries list sort before leaving the current admin screen.
	 *
	 * @since x.x
	 *
	 * @return array
	 */
	public static function get_sort_parameters() {
		$orderby = FrmAppHelper::get_param( 'orderby', 'id', 'request', 'sanitize_title' );
		$order   = FrmAppHelper::get_param( 'order', 'DESC', 'request', 'sanitize_title' );
		FrmAppController::apply_saved_sort_preference( $orderby, $order );

		// A saved preference is stored as it was requested, so clean it before it is used in a URL or a query.
		$orderby = sanitize_title( $orderby );
		$order   = sanitize_title( $order );

		return compact( 'orderby', 'order' );
	}

	/**
	 * Build the same sort clause for the entries list and its CSV export.
	 *
	 * @since x.x
	 *
	 * @param string $orderby Entry column or field meta alias.
	 * @param string $order   Sort direction.
	 *
	 * @return string
	 */
	public static function get_sort_query( $orderby, $order ) {
		$orderby = strtolower( $orderby );

		if ( preg_match( '/^meta_(\d+)$/', $orderby, $matches ) ) {
			$order_field_type = FrmField::get_type( $matches[1] );

			if ( in_array( $order_field_type, array( 'number', 'scale', 'star' ), true ) ) {
				$orderby .= '+0';
			}
		} elseif ( ! in_array( $orderby, array( 'id', 'item_key', 'name', 'ip', 'form_id', 'user_id', 'is_draft', 'created_at', 'updated_at' ), true ) ) {
			// An unknown column would break the query, so fall back to the default sort.
			$orderby = 'id';
		}

		return FrmDb::esc_order( $orderby . ' ' . $order );
	}

	/**
	 * @since 6.5.4
	 *
	 * @param int $per_page
	 *
	 * @return string
	 */
	protected function get_limit( $per_page ) {
		$page  = $this->get_pagenum();
		$start = (int) self::get_param(
			array(
				'param'   => 'start',
				'default' => ( $page - 1 ) * $per_page,
			)
		);

		return FrmDb::esc_limit( $start . ',' . $per_page );
	}

	/**
	 * @since 6.5.4
	 *
	 * @param bool $join_form_in_query
	 *
	 * @return array
	 */
	protected function get_search_query( &$join_form_in_query ) {
		$form_id = $this->params['form'];
		$s_query = array();

		if ( $form_id ) {
			$form_ids              = $this->get_form_ids( $form_id );
			$s_query['it.form_id'] = count( $form_ids ) > 1 ? $form_ids : $form_ids[0];
		} else {
			$s_query[]          = array(
				'or'               => 1,
				'parent_form_id'   => null,
				'parent_form_id <' => 1,
			);
			$join_form_in_query = true;
		}

		$s = self::get_param(
			array(
				'param'    => 's',
				'sanitize' => 'sanitize_text_field',
			)
		);

		if ( $s !== '' && FrmAppHelper::pro_is_installed() ) {
			$fid     = self::get_param( array( 'param' => 'fid' ) );
			$s_query = FrmProEntriesHelper::get_search_str( $s_query, $s, $form_id, $fid );
		}

		$this->add_status_to_query( $s_query );

		return apply_filters( 'frm_entries_list_query', $s_query, compact( 'form_id' ) );
	}

	/**
	 * Spam entries are only listed in the Spam tab.
	 *
	 * @since 7.0
	 *
	 * @param array $s_query
	 *
	 * @return void
	 */
	protected function add_status_to_query( &$s_query ) {
		if ( FrmSpamEntriesController::is_spam_tab() ) {
			$s_query['it.is_draft'] = FrmSpamEntriesHelper::SPAM_ENTRY_STATUS;
		} else {
			$s_query[] = FrmSpamEntriesHelper::get_exclude_spam_where();
		}
	}

	/**
	 * @since 6.5.4
	 *
	 * @param int|string $form_id
	 *
	 * @return array<int>
	 */
	protected function get_form_ids( $form_id ) {
		return array( (int) $form_id );
	}

	/**
	 * @return void
	 */
	public function no_items() {
		if ( FrmSpamEntriesController::is_spam_tab() ) {
			echo '<p>' . esc_html__( 'No spam entries found.', 'formidable' ) . '</p>';
			return;
		}

		$s = self::get_param(
			array(
				'param'    => 's',
				'sanitize' => 'sanitize_text_field',
			)
		);

		if ( $s !== '' ) {
			$current_url = set_url_scheme(
				'http://' . FrmAppHelper::get_server_value( 'HTTP_HOST' ) . FrmAppHelper::get_server_value( 'REQUEST_URI' )
			);
			$clear_url   = remove_query_arg( 's', $current_url );

			echo '<p>';
			printf(
				/* translators: %1$s: Start link HTML, %2$s: End link HTML */
				esc_html__( 'No entries match your search. %1$sClear search%2$s', 'formidable' ),
				'<a href="' . esc_url( $clear_url ) . '">',
				'</a>'
			);
			echo '</p>';
			return;
		}

		$form_id = $this->params['form'];
		$form    = $this->params['form'];

		if ( $form_id ) {
			$form = FrmForm::getOne( $form_id );
		}

		$has_form = ! empty( $form );

		if ( ! $has_form ) {
			$has_form = FrmForm::getAll( array(), '', 1 );
			$has_form = ! empty( $has_form );
		}

		include FrmAppHelper::plugin_path() . '/classes/views/frm-entries/no_entries.php';
	}

	/**
	 * @param string $text    Text.
	 * @param string $input_id Input ID.
	 *
	 * @return void
	 */
	public function search_box( $text, $input_id ) {
		// Searching is a pro feature
	}

	/**
	 * @param string $which
	 *
	 * @return void
	 */
	protected function display_tablenav( $which ) {
		$is_footer = $which !== 'top';

		if ( ! $is_footer ) {
			FrmEntriesBulkDeleteController::nonce_field();
		}

		if ( $is_footer && ! empty( $this->items ) ) {
			$utm = array(
				'campaign' => 'spam-protection',
				'content'  => 'entries-list-spam-protection',
			);
			// phpcs:disable Generic.WhiteSpace.ScopeIndent
			?>
			<p>
				<?php esc_html_e( 'Getting spam form submissions?', 'formidable' ); ?>
				<a href="<?php echo esc_url( FrmAppHelper::admin_upgrade_link( $utm, 'knowledgebase/add-spam-protection/' ) ); ?>" target="_blank">
					<?php esc_html_e( 'Learn how to prevent them.', 'formidable' ); ?>
				</a>
			</p>
			<?php
			// phpcs:enable Generic.WhiteSpace.ScopeIndent
		}
		parent::display_tablenav( $which );
	}

	/**
	 * @param string $which
	 *
	 * @return void
	 */
	protected function extra_tablenav( $which ) {
		$form_id = FrmAppHelper::simple_get( 'form', 'absint' );

		if ( $which === 'top' ) {
			$this->render_total_entries();
		}

		if ( $which !== 'top' || $form_id ) {
			return;
		}

		echo '<div class="alignleft actions">';

		// Override the referrer to prevent it from being used for the screen options.
		echo '<input type="hidden" name="_wp_http_referer" value="" />';

		echo '<label for="form" class="screen-reader-text">' . esc_html__( 'Filter by form', 'formidable' ) . '</label>';

		FrmFormsHelper::forms_dropdown( 'form', $form_id, array( 'blank' => __( 'View all forms', 'formidable' ) ) );
		submit_button( __( 'Filter', 'formidable' ), 'filter_action action', '', false, array( 'id' => 'post-query-submit' ) );
		echo '</div>';
	}

	/**
	 * Hands the number of entries the list matches to the script that offers to select all of them.
	 *
	 * @since x.x
	 *
	 * @return void
	 */
	private function render_total_entries() {
		if ( ! FrmEntriesBulkDeleteController::can_bulk_delete() ) {
			return;
		}

		$attrs = array(
			'id'                 => 'frm-entries-total',
			'hidden'             => 'hidden',
			'data-total-entries' => (int) $this->total_items,
		);
		echo '<span ' . FrmAppHelper::array_to_html_params( $attrs ) . '></span>'; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped
	}

	/**
	 * The Delete bulk action. Pro adds more actions to the list.
	 *
	 * @since x.x
	 *
	 * @return array
	 */
	protected function get_bulk_actions() {
		if ( ! FrmEntriesBulkDeleteController::can_bulk_delete() ) {
			return array();
		}

		return array(
			FrmEntriesBulkDeleteController::ACTION => __( 'Delete', 'formidable' ),
		);
	}

	/**
	 * Gets the name of the primary column in the Entries screen
	 *
	 * @since 2.0.14
	 *
	 * @return string Primary column.
	 */
	protected function get_primary_column_name() {
		$columns        = get_column_headers( $this->screen );
		$hidden         = get_hidden_columns( $this->screen );
		$primary_column = '';

		foreach ( $columns as $column_key => $column_display_name ) {
			if ( 'cb' !== $column_key && ! in_array( $column_key, $hidden, true ) ) {
				$primary_column = $column_key;
				break;
			}
		}

		return $primary_column;
	}

	/**
	 * @since 6.12
	 *
	 * @param object $item
	 *
	 * @return string
	 */
	private static function get_entry_label( $item ) {
		if ( $item->name ) {
			return $item->name;
		}
		/* translators: %d: Entry id */
		return sprintf( __( 'Entry %d', 'formidable' ), $item->id );
	}

	/**
	 * @param stdClass $item
	 * @param string   $style
	 *
	 * @return string
	 */
	public function single_row( $item, $style = '' ) {
		// Set up the hover actions for this user
		$actions   = array();
		$view_link = '?page=formidable-entries&frm_action=show&id=' . $item->id;

		$this->get_actions( $actions, $item, $view_link );

		$action_links = $this->row_actions( $actions );

		// Set up the checkbox ( because the user is editable, otherwise its empty )
		$checkbox = "<input type='checkbox' name='item-action[]' id='cb-item-action-{$item->id}' value='{$item->id}' />";
		/* translators: %s: Form name */
		$checkbox .= "<label for='cb-item-action-{$item->id}'><span class='screen-reader-text'>" . esc_html( sprintf( __( 'Select %s', 'formidable' ), self::get_entry_label( $item ) ) ) . '</span></label>'; // phpcs:ignore SlevomatCodingStandard.Files.LineLength.LineTooLong

		$r = "<tr id='item-action-{$item->id}'$style>";

		list( $columns, $hidden, , $primary ) = $this->get_column_info();
		$action_col                           = false;
		$action_columns                       = $this->get_action_columns();
		$form_id                              = $this->params['form'] ? $this->params['form'] : 0;

		foreach ( $columns as $column_name => $column_display_name ) {
			$class = $column_name . ' column-' . $column_name;

			if ( $column_name === $primary ) {
				$class .= ' column-primary';
			}

			if ( in_array( $column_name, $hidden, true ) ) {
				$class .= ' hidden';
			} elseif ( ! $action_col && ! in_array( preg_replace( '/^(' . $form_id . '_)/', '', $column_name ), $action_columns, true ) ) {
				$action_col = $column_name;
			}

			$attributes = 'class="' . esc_attr( $class ) . '"';
			unset( $class );
			$attributes       .= ' data-colname="' . $column_display_name . '"';
			$this->column_name = preg_replace( '/^(' . $form_id . '_)/', '', $column_name );

			if ( $this->column_name === 'cb' ) {
				$r .= "<th scope='row' class='check-column'>$checkbox</th>";
			} else {
				$val = in_array( $column_name, $hidden, true ) ? '' : $this->column_value( $item );
				$r  .= "<td $attributes>";

				// phpcs:ignore Universal.Operators.StrictComparisons
				if ( $column_name == $action_col ) {
					$edit_link = admin_url( 'admin.php?page=formidable-entries&frm_action=edit&id=' . $item->id );
					$link_text = self::get_row_title_text( $val, $item );
					$r        .= '<a href="' . esc_url( isset( $actions['edit'] ) ? $edit_link : $view_link ) . '" class="row-title" >' . $link_text . '</a> ';
					$r        .= $action_links;
				} else {
					$r .= $val;
				}

				$r .= '</td>';
			}//end if
			unset( $val );
		}//end foreach
		return $r . '</tr>';
	}

	/**
	 * Get the content of the row title link, so the link is never empty for screen readers.
	 *
	 * A link nested inside the row title link (like a field or custom column value with its own link) is invalid markup,
	 * and browsers close the row title link before it, leaving the row title link with no text.
	 *
	 * @since x.x
	 *
	 * @param mixed    $val  The column value.
	 * @param stdClass $item The entry.
	 *
	 * @return string
	 */
	private static function get_row_title_text( $val, $item ) {
		// Attribute values can contain a literal greater-than sign.
		$val  = preg_replace( '/<\/?a(?=[\s\/>])(?:[^\'"<>]++|"[^"]*"|\'[^\']*\')*>/i', '', (string) $val );
		$text = html_entity_decode( wp_strip_all_tags( $val ), ENT_QUOTES | ENT_HTML5, 'UTF-8' );

		if ( 1 === preg_match( '/^\s*$/u', $text ) ) {
			$val .= '<span class="screen-reader-text">' . esc_html( self::get_entry_label( $item ) ) . '</span>';
		}

		return $val;
	}

	/**
	 * Get the columns that can't hold the entry link and row actions. The form and post columns print
	 * their own link, and a link inside a link leaves the outer one empty.
	 *
	 * Column names carry a form ID prefix, so compare them without it.
	 *
	 * @return string[]
	 */
	private function get_action_columns() {
		return array( 'cb', 'form_id', 'post_id' );
	}

	/**
	 * @param object $item
	 *
	 * @return mixed
	 */
	private function column_value( $item ) {
		$col_name = $this->maybe_fix_column_name( $this->column_name );

		switch ( $col_name ) {
			case 'ip':
			case 'id':
			case 'item_key':
				$val = $item->{$col_name};
				break;
			case 'name':
				$val = FrmAppHelper::truncate( strip_tags( $item->{$col_name} ), 100 );

				if ( FrmSpamEntriesHelper::is_spam( $item ) ) {
					$val = esc_html( $val );
				}
				break;
			case 'created_at':
			case 'updated_at':
				$date = FrmAppHelper::get_formatted_time( $item->{$col_name} );
				$val  = '<abbr title="' . esc_attr( FrmAppHelper::get_formatted_time( $item->{$col_name}, '', 'g:i:s A' ) ) . '">' . $date . '</abbr>';
				break;
			case 'spam_reason':
				$source_label = FrmSpamEntriesHelper::get_source_label( $item );
				$val          = esc_html( '' !== $source_label ? $source_label : __( 'Not recorded', 'formidable' ) );
				break;
			case 'is_draft':
				$entry_status = FrmEntriesHelper::get_entry_status_label( $item->is_draft );
				$val          = sprintf(
					'<span class="frm-meta-tag frm-entry-status frm-entry-status-%s">%s</span>',
					sanitize_html_class( $item->is_draft ),
					esc_html( $entry_status )
				);
				break;
			case 'form_id':
				$form_id             = $item->form_id;
				$user_can_edit_forms = false === FrmAppHelper::permission_nonce_error( 'frm_edit_forms' );

				if ( $user_can_edit_forms ) {
					$val = FrmFormsHelper::edit_form_link( $form_id );
				} else {
					$val = FrmFormsHelper::edit_form_link_label( $form_id );
				}
				break;
			case 'post_id':
				$val = FrmAppHelper::post_edit_link( $item->post_id );
				break;
			case 'user_id':
				$user = get_userdata( $item->user_id );
				$val  = $user ? $user->user_login : '';
				break;
			case 'parent_item_id':
				$val = $item->parent_item_id;
				break;
			default:
				// If a custom column value with its own <a> becomes the row's action column,
				// single_row() strips the nested link in get_row_title_text().
				$val = apply_filters( 'frm_entries_' . $col_name . '_column', false, compact( 'item' ) );

				if ( $val === false ) {
					$this->get_column_value( $item, $val );
				}

				/**
				 * Allows changing entries list column value.
				 *
				 * @since 5.1
				 *
				 * @param mixed $val Column value.
				 * @param array $args Contains `item` and `col_name`.
				 */
				$val = apply_filters( 'frm_entries_column_value', $val, compact( 'item', 'col_name' ) );
		}//end switch

		return $val;
	}

	/**
	 * When a form has entries with the 0 item meta value, the values do not appear properly in the entries list.
	 *
	 * @since 6.11.2
	 *
	 * @param string $column_name
	 *
	 * @return string
	 */
	private function maybe_fix_column_name( $column_name ) {
		if ( str_starts_with( $column_name, '0_' ) ) {
			return substr( $column_name, 2 );
		}
		return $column_name;
	}

	/**
	 * @param array  $actions
	 * @param object $item
	 * @param string $view_link
	 *
	 * @return void
	 */
	private function get_actions( &$actions, $item, $view_link ) {
		$actions['view'] = '<a href="' . esc_url( $view_link ) . '">' . esc_html__( 'View', 'formidable' ) . '</a>';

		if ( current_user_can( 'frm_delete_entries' ) ) {
			$delete_link       = '?page=formidable-entries&frm_action=destroy&id=' . $item->id . '&form=' . $this->params['form'];
			$actions['delete'] = '<a href="' . esc_url( wp_nonce_url( $delete_link ) ) . '" class="submitdelete" data-frmverify="' . esc_attr__( 'Permanently delete this entry?', 'formidable' ) . '" data-frmverify-btn="frm-button-red">' . esc_html__( 'Delete', 'formidable' ) . '</a>'; // phpcs:ignore SlevomatCodingStandard.Files.LineLength.LineTooLong
		}

		$actions = apply_filters( 'frm_row_actions', $actions, $item );
	}

	/**
	 * @param object $item
	 * @param mixed  $val
	 *
	 * @return void
	 */
	private function get_column_value( $item, &$val ) {
		$col_name = $this->column_name;

		if ( str_starts_with( $col_name, 'frmsep_' ) ) {
			$sep_val  = true;
			$col_name = str_replace( 'frmsep_', '', $col_name );
		} else {
			$sep_val = false;
		}

		if ( str_contains( $col_name, '-_-' ) ) {
			list( $col_name, $embedded_field_id ) = explode( '-_-', $col_name );
		}

		$field = FrmField::getOne( $col_name );

		if ( ! $field ) {
			return;
		}

		$atts = array(
			'type'              => $field->type,
			'truncate'          => true,
			'post_id'           => $item->post_id,
			'entry_id'          => $item->id,
			'embedded_field_id' => 0,
		);

		if ( $sep_val ) {
			$atts['saved_value'] = true;
		}

		if ( isset( $embedded_field_id ) ) {
			$atts['embedded_field_id'] = $embedded_field_id;
			unset( $embedded_field_id );
		}

		$val = FrmEntriesHelper::prepare_display_value( FrmSpamEntriesHelper::get_escaped_entry( $item ), $field, $atts );
	}

	/**
	 * @return string
	 */
	protected function confirm_bulk_delete() {
		return sprintf(
			/* translators: %1$s: HTML break line, %2$s: HTML bold text */
			esc_html__( 'The selected entries will be permanently deleted.%1$sWant to proceed? Type %2$s below.', 'formidable' ),
			'<br/>',
			'<b>DELETE ALL</b>'
		);
	}

	/**
	 * @return string
	 */
	protected function loaded_from() {
		return 'entries-list';
	}
}
