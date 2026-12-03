<?php
if ( ! defined( 'ABSPATH' ) ) {
	die( 'You are not allowed to call this page directly.' );
}

class FrmEntryMeta {

	/**
	 * Whether every entry meta write exposes the synchronization hooks.
	 *
	 * @since 7.0
	 *
	 * @return bool
	 */
	public static function supports_entry_meta_change_hooks() {
		return true;
	}

	/**
	 * Notify integrations before changing entry metadata.
	 *
	 * @since 7.0
	 *
	 * @param int $entry_id Entry ID.
	 * @param int $field_id Field ID.
	 *
	 * @return void
	 */
	private static function before_meta_change( $entry_id, $field_id ) {
		do_action( 'frm_before_entry_meta_change', $entry_id, $field_id );
	}

	/**
	 * @since 6.35 Added the $field parameter.
	 *
	 * @param int           $entry_id
	 * @param int           $field_id
	 * @param string        $meta_key   usually set to '' as this parameter is no longer used.
	 * @param mixed         $meta_value
	 * @param stdClass|null $field      The field $field_id belongs to, when the caller already has
	 *                                  it loaded. Looked up here when it is not passed.
	 *
	 * @return int
	 */
	public static function add_entry_meta( $entry_id, $field_id, $meta_key, $meta_value, $field = null ) {
		global $wpdb;

		if ( FrmAppHelper::is_empty_value( $meta_value ) ) {
			// Don't save blank fields
			return 0;
		}

		$new_values = array(
			'meta_value' => is_array( $meta_value ) ? serialize( array_filter( $meta_value, 'FrmAppHelper::is_not_empty_value' ) ) : trim( $meta_value ),
			'item_id'    => $entry_id,
			'field_id'   => $field_id,
			'created_at' => current_time( 'mysql', 1 ),
		);

		self::set_value_before_save( $new_values, $field );
		/**
		 * Filter entry metadata before insertion.
		 *
		 * @since 7.1 Added the original value parameter for fields that preserve whitespace.
		 *
		 * @param array $new_values Prepared metadata columns.
		 * @param mixed $meta_value Original value before trimming or serialization.
		 */
		$new_values = apply_filters( 'frm_add_entry_meta', $new_values, $meta_value );
		$entry_id   = $new_values['item_id'];
		$field_id   = $new_values['field_id'];
		self::before_meta_change( $entry_id, $field_id );
		$query_results = $wpdb->insert( $wpdb->prefix . 'frm_item_metas', $new_values );

		if ( $query_results ) {
			$meta_id = $wpdb->insert_id;
			self::clear_cache();
			wp_cache_delete( $entry_id, 'frm_entry' );
			/**
			 * Fires after an entry meta value is inserted, updated, or deleted.
			 *
			 * @since 7.0
			 *
			 * @param int $entry_id Entry ID.
			 * @param int $field_id Field ID.
			 */
			do_action( 'frm_after_entry_meta_change', $entry_id, $field_id );
			return $meta_id;
		}

		do_action( 'frm_entry_meta_write_failed', $entry_id, $field_id );
		return 0;
	}

	/**
	 * @since 6.35 Added the $field parameter.
	 *
	 * @param int           $entry_id
	 * @param int           $field_id
	 * @param string        $meta_key   Deprecated.
	 * @param array|string  $meta_value
	 * @param stdClass|null $field      The field $field_id belongs to, when the caller already has
	 *                                  it loaded. Looked up here when it is not passed.
	 *
	 * @return bool|int
	 */
	public static function update_entry_meta( $entry_id, $field_id, $meta_key, $meta_value, $field = null ) {
		if ( ! $field_id ) {
			return false;
		}

		$meta_value = self::prepare_meta_value_for_update( $entry_id, $field_id, $meta_value, $field );

		return self::write_entry_meta_update( $entry_id, $field_id, $meta_value );
	}

	/**
	 * Update an entry meta value only when the value to store differs from the stored one.
	 *
	 * @since x.x
	 *
	 * @param int           $entry_id       Entry ID.
	 * @param int           $field_id       Field ID.
	 * @param array|string  $meta_value     The value to save, before it is prepared for the database.
	 * @param stdClass|null $field          The field $field_id belongs to, when the caller already has it loaded.
	 * @param string|null   $previous_hash  The MD5 hash of the value currently stored in the database, or null when it is unknown.
	 *
	 * @return bool|int The number of updated rows, 0 when the stored value already matches, or false on failure.
	 */
	private static function update_entry_meta_if_changed( $entry_id, $field_id, $meta_value, $field, $previous_hash ) {
		$meta_value = self::prepare_meta_value_for_update( $entry_id, $field_id, $meta_value, $field );

		if ( is_string( $meta_value ) && null !== $previous_hash && md5( $meta_value ) === $previous_hash ) {
			// Writing the same value again would only cost a query and trigger the meta change hooks.
			/**
			 * Fires when an entry meta update is skipped because the stored value already matches.
			 *
			 * The frm_update_entry_meta filter has already run for this value, so a listener that
			 * keeps state from that filter can finish here, as it would after a write.
			 *
			 * @since x.x
			 *
			 * @param int $entry_id Entry ID.
			 * @param int $field_id Field ID.
			 */
			do_action( 'frm_entry_meta_unchanged', $entry_id, $field_id );
			return 0;
		}

		return self::write_entry_meta_update( $entry_id, $field_id, $meta_value );
	}

	/**
	 * Prepare an entry meta value exactly as it is written to the database on update.
	 *
	 * @since x.x
	 *
	 * @param int           $entry_id   Entry ID.
	 * @param int           $field_id   Field ID.
	 * @param array|string  $meta_value The value to save.
	 * @param stdClass|null $field      The field $field_id belongs to, when the caller already has it loaded.
	 *
	 * @return mixed The serialized value to store.
	 */
	private static function prepare_meta_value_for_update( $entry_id, $field_id, $meta_value, $field ) {
		$values = array(
			'item_id'    => $entry_id,
			'field_id'   => $field_id,
			'meta_value' => $meta_value,
		);
		self::set_value_before_save( $values, $field );
		$values = apply_filters( 'frm_update_entry_meta', $values );

		if ( is_array( $values['meta_value'] ) ) {
			$values['meta_value'] = array_filter( $values['meta_value'], 'FrmAppHelper::is_not_empty_value' );
		}

		return maybe_serialize( $values['meta_value'] );
	}

	/**
	 * Write a prepared entry meta value to the database.
	 *
	 * @since x.x
	 *
	 * @param int   $entry_id   Entry ID.
	 * @param int   $field_id   Field ID.
	 * @param mixed $meta_value The prepared, serialized value to store.
	 *
	 * @return bool|int
	 */
	private static function write_entry_meta_update( $entry_id, $field_id, $meta_value ) {
		global $wpdb;

		$where_values = array(
			'item_id'  => $entry_id,
			'field_id' => $field_id,
		);

		wp_cache_delete( $entry_id, 'frm_entry' );
		self::clear_cache();

		self::before_meta_change( $entry_id, $field_id );
		$result = $wpdb->update( $wpdb->prefix . 'frm_item_metas', array( 'meta_value' => $meta_value ), $where_values );

		if ( false === $result ) {
			do_action( 'frm_entry_meta_write_failed', $entry_id, $field_id );
		} else {
			do_action( 'frm_after_entry_meta_change', $entry_id, $field_id );
		}

		return $result;
	}

	/**
	 * @since 3.0
	 * @since 6.35 Added the $field parameter.
	 *
	 * @param array         $values
	 * @param stdClass|null $field  The field for $values['field_id'], when the caller already has
	 *                              it loaded. Looked up here when it is not passed.
	 *
	 * @return void
	 */
	private static function set_value_before_save( &$values, $field = null ) {
		if ( ! is_object( $field ) ) {
			$field = FrmField::getOne( $values['field_id'] );
		}

		if ( ! $field ) {
			return;
		}

		$field_obj            = FrmFieldFactory::get_field_object( $field );
		$values['meta_value'] = $field_obj->set_value_before_save( $values['meta_value'] );
	}

	/**
	 * @since 3.0
	 *
	 * @param array $atts
	 * @param mixed $value
	 *
	 * @return void
	 */
	private static function get_value_to_save( $atts, &$value ) {
		if ( is_object( $atts['field'] ) ) {
			$field_obj = FrmFieldFactory::get_field_object( $atts['field'] );
			$value     = $field_obj->get_value_to_save(
				$value,
				array(
					'entry_id' => $atts['entry_id'],
					'field_id' => $atts['field_id'],
				)
			);
		}

		$value = apply_filters( 'frm_prepare_data_before_db', $value, $atts['field_id'], $atts['entry_id'], array( 'field' => $atts['field'] ) );
	}

	/**
	 * @param int|string $entry_id
	 * @param array      $values Either indexed by field ID or field key.
	 *
	 * @return void
	 */
	public static function update_entry_metas( $entry_id, $values ) {
		global $wpdb;

		$previous_hashes            = self::get_stored_meta_hashes( $entry_id );
		$previous_field_ids         = array_map( 'strval', array_keys( $previous_hashes ) );
		$values_indexed_by_field_id = array();

		foreach ( $values as $field_id_or_key => $meta_value ) {
			$field_id = $field_id_or_key;
			$field    = null;

			if ( $field_id_or_key ) {
				$field = FrmField::getOne( $field_id_or_key );

				if ( is_object( $field ) ) {
					$field_id = $field->id;
				}
			}

			$values_indexed_by_field_id[ $field_id ] = $meta_value;

			self::get_value_to_save( compact( 'field', 'field_id', 'entry_id' ), $meta_value );

			if ( ! $previous_field_ids || ! in_array( $field_id, $previous_field_ids, true ) ) {
				// If value does not exist, then create it
				self::add_entry_meta( $entry_id, $field_id, '', $meta_value, $field );
				continue;
			}

			if ( $meta_value === array() || ( ! is_array( $meta_value ) && trim( $meta_value ) === '' ) ) {
				// Remove blank fields.
				unset( $values_indexed_by_field_id[ $field_id ] );
			} else {
				// If value exists, then update it
				self::update_entry_meta_if_changed( $entry_id, $field_id, $meta_value, $field, $previous_hashes[ $field_id ] );
			}
		}//end foreach

		if ( ! $previous_field_ids ) {
			return;
		}

		$field_ids_to_remove = array_diff( $previous_field_ids, array_keys( $values_indexed_by_field_id ) );

		if ( ! $field_ids_to_remove ) {
			return;
		}

		// Prepare the query
		$where = array(
			'item_id'  => $entry_id,
			'field_id' => $field_ids_to_remove,
		);
		FrmDb::get_where_clause_and_values( $where );

		foreach ( $field_ids_to_remove as $field_id ) {
			self::before_meta_change( $entry_id, $field_id );
		}

		// Delete any leftovers
		$wpdb->query( $wpdb->prepare( 'DELETE FROM ' . $wpdb->prefix . 'frm_item_metas ' . $where['where'], $where['values'] ) ); // phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared, SlevomatCodingStandard.Files.LineLength.LineTooLong
		self::clear_cache();

		foreach ( $field_ids_to_remove as $field_id ) {
			do_action( 'frm_after_entry_meta_change', $entry_id, $field_id );
		}
	}

	/**
	 * Get an MD5 hash of each stored meta value for an entry, indexed by field ID.
	 *
	 * Reads the database directly instead of the object cache, because a stale cached value
	 * could cause a changed value to be skipped. The hash is computed in SQL so large stored
	 * values, like long text or serialized repeater data, are not loaded into memory.
	 *
	 * @since x.x
	 *
	 * @param int|string $entry_id Entry ID.
	 *
	 * @return array<int, string|null> A field with more than one stored row maps to null so it is always updated.
	 */
	private static function get_stored_meta_hashes( $entry_id ) {
		global $wpdb;

		$rows = $wpdb->get_results(
			$wpdb->prepare(
				'SELECT field_id, MD5(meta_value) AS meta_hash FROM %i WHERE item_id = %d AND field_id != 0',
				$wpdb->prefix . 'frm_item_metas',
				$entry_id
			)
		);

		$hashes = array();

		foreach ( $rows as $row ) {
			$hashes[ $row->field_id ] = array_key_exists( $row->field_id, $hashes ) ? null : $row->meta_hash;
		}

		return $hashes;
	}

	/**
	 * @param int $old_id
	 * @param int $new_id
	 *
	 * @return void
	 */
	public static function duplicate_entry_metas( $old_id, $new_id ) {
		$metas = self::get_entry_meta_info( $old_id );

		/**
		 * Allows changing entry duplicate values before save.
		 *
		 * @since 5.4.4
		 *
		 * @param array $metas The list of entry meta values.
		 */
		$metas = apply_filters( 'frm_before_duplicate_entry_values', $metas );

		foreach ( $metas as $meta ) {
			self::add_entry_meta( $new_id, $meta->field_id, '', $meta->meta_value );
			unset( $meta );
		}
		self::clear_cache();
	}

	/**
	 * @param int $entry_id
	 * @param int $field_id
	 *
	 * @return false|int
	 */
	public static function delete_entry_meta( $entry_id, $field_id ) {
		global $wpdb;
		self::clear_cache();

		self::before_meta_change( $entry_id, $field_id );
		$result = $wpdb->query( $wpdb->prepare( 'DELETE FROM %i WHERE field_id = %d AND item_id = %d', $wpdb->prefix . 'frm_item_metas', $field_id, $entry_id ) );

		if ( false === $result ) {
			do_action( 'frm_entry_meta_write_failed', $entry_id, $field_id );
		} else {
			do_action( 'frm_after_entry_meta_change', $entry_id, $field_id );
		}

		return $result;
	}

	/**
	 * Clear entry meta caching
	 * Called when a meta is added or changed
	 *
	 * @since 2.0.5
	 *
	 * @return void
	 */
	public static function clear_cache() {
		FrmDb::cache_delete_group( 'frm_entry_meta' );
		FrmDb::cache_delete_group( 'frm_item_meta' );
	}

	/**
	 * @since 2.0.9
	 *
	 * @param stdClass   $entry
	 * @param int|string $field_id
	 *
	 * @return mixed
	 */
	public static function get_meta_value( $entry, $field_id ) {
		if ( isset( $entry->metas ) ) {
			return $entry->metas[ $field_id ] ?? false;
		}
		return self::get_entry_meta_by_field( $entry->id, $field_id );
	}

	/**
	 * @param int|object|string $entry_id
	 * @param int|string        $field_id This function supports field keys as field id.
	 *
	 * @return mixed
	 */
	public static function get_entry_meta_by_field( $entry_id, $field_id ) {
		global $wpdb;

		if ( is_object( $entry_id ) ) {
			$entry    = $entry_id;
			$entry_id = $entry->id;
			$cached   = $entry;
		} else {
			$entry_id = (int) $entry_id;
			$cached   = FrmDb::check_cache( $entry_id, 'frm_entry' );
		}

		if ( $cached && isset( $cached->metas, $cached->metas[ $field_id ] ) ) {
			$result = $cached->metas[ $field_id ];
			return self::maybe_unslash_field_value( $result, $field_id );
		}

		$get_table = $wpdb->prefix . 'frm_item_metas';
		$query     = array( 'item_id' => $entry_id );

		if ( is_numeric( $field_id ) ) {
			// Query by field ID.
			$query['field_id'] = $field_id;
		} else {
			// Query by field key.
			$get_table            .= ' it JOIN ' . $wpdb->prefix . 'frm_fields fi ON it.field_id=fi.id';
			$query['fi.field_key'] = $field_id;
		}

		$result     = FrmDb::get_var( $get_table, $query, 'meta_value' );
		$field_type = FrmField::get_type( $field_id );
		FrmFieldsHelper::prepare_field_value( $result, $field_type );

		return self::maybe_unslash_field_value( $result, $field_id, (string) $field_type );
	}

	/**
	 * Keep literal source backslashes when a field opts out of legacy unslashing.
	 *
	 * Applied by FrmEntry, get_entry_meta_by_field(), get_entry_metas_for_field() and getAll()
	 * so every read path returns the same value for a field. The field type is only
	 * looked up when something is hooked to the filter.
	 *
	 * @since x.x
	 *
	 * @internal
	 *
	 * @param mixed       $value    Stored or cached field value.
	 * @param int|string  $field_id Field ID or key.
	 * @param string|null $type     Field type, when the caller already knows it.
	 *
	 * @return mixed
	 */
	public static function maybe_unslash_field_value( $value, $field_id, $type = null ) {
		if ( ! has_filter( 'frm_should_unslash_entry_meta_value' ) ) {
			return wp_unslash( $value );
		}

		if ( null === $type ) {
			$type = FrmField::get_type( $field_id );
		}

		/**
		 * @since x.x
		 *
		 * @param bool       $unslash  Whether the field value should be unslashed.
		 * @param string     $type     Field type.
		 * @param int|string $field_id Field ID or key.
		 */
		return apply_filters( 'frm_should_unslash_entry_meta_value', true, $type, $field_id ) ? wp_unslash( $value ) : $value;
	}

	/**
	 * @param int|string $field_id
	 * @param string     $order
	 * @param string     $limit
	 * @param array      $args
	 *
	 * @return array
	 */
	public static function get_entry_metas_for_field( $field_id, $order = '', $limit = '', $args = array() ) {
		$defaults = array(
			'value'        => false,
			'unique'       => false,
			'stripslashes' => true,
			'is_draft'     => false,
		);
		$args     = wp_parse_args( $args, $defaults );
		$query    = array();
		self::meta_field_query( $field_id, $order, $limit, $args, $query );
		$query     = implode( ' ', $query );
		$cache_key = 'entry_metas_for_field_' . $field_id . $order . $limit . FrmAppHelper::maybe_json_encode( $args );
		$values    = FrmDb::check_cache( $cache_key, 'frm_entry', $query, 'get_col' );

		if ( ! $args['stripslashes'] ) {
			return $values;
		}

		foreach ( $values as $k => $v ) {
			FrmAppHelper::unserialize_or_decode( $v );
			$values[ $k ] = $v;
			unset( $k, $v );
		}

		return self::maybe_unslash_field_value( $values, $field_id );
	}

	/**
	 * @param int|string $field_id
	 * @param string     $order
	 * @param string     $limit
	 * @param array      $args
	 * @param array      $query
	 *
	 * @return void
	 */
	private static function meta_field_query( $field_id, $order, $limit, $args, array &$query ) {
		global $wpdb;
		$query[] = 'SELECT';
		$query[] = $args['unique'] ? 'DISTINCT(em.meta_value)' : 'em.meta_value';
		$query[] = 'FROM ' . $wpdb->prefix . 'frm_item_metas em ';

		if ( ! $args['is_draft'] ) {
			$query[] = 'INNER JOIN ' . $wpdb->prefix . 'frm_items e ON (e.id=em.item_id)';
		}

		if ( is_numeric( $field_id ) ) {
			$query[] = $wpdb->prepare( 'WHERE em.field_id=%d', $field_id );
		} else {
			$query[] = $wpdb->prepare( 'LEFT JOIN ' . $wpdb->prefix . 'frm_fields fi ON (em.field_id = fi.id) WHERE fi.field_key=%s', $field_id );
		}

		if ( ! $args['is_draft'] ) {
			$query[] = 'AND e.is_draft=0';
		}

		if ( $args['value'] ) {
			$query[] = $wpdb->prepare( ' AND meta_value=%s', $args['value'] );
		}

		$query[] = $order . $limit;
	}

	/**
	 * @param int|string $entry_id
	 *
	 * @return array
	 */
	public static function get_entry_meta_info( $entry_id ) {
		return FrmDb::get_results( 'frm_item_metas', array( 'item_id' => $entry_id ) );
	}

	/**
	 * @param array  $where
	 * @param string $order_by
	 * @param string $limit
	 * @param bool   $stripslashes
	 *
	 * @return mixed
	 */
	public static function getAll( $where = array(), $order_by = '', $limit = '', $stripslashes = false ) {
		global $wpdb;
		// phpcs:disable Generic.WhiteSpace.ScopeIndent
		$query = 'SELECT it.*, fi.type as field_type, fi.field_key as field_key,
            fi.required as required, fi.form_id as field_form_id, fi.name as field_name, fi.options as fi_options
			FROM ' . $wpdb->prefix . 'frm_item_metas it LEFT OUTER JOIN ' . $wpdb->prefix . 'frm_fields fi ON it.field_id=fi.id' .
			FrmDb::prepend_and_or_where( ' WHERE ', $where ) . $order_by . $limit;
		// phpcs:enable Generic.WhiteSpace.ScopeIndent

		$cache_key = 'all_' . FrmAppHelper::maybe_json_encode( $where ) . $order_by . $limit;
		$results   = FrmDb::check_cache( $cache_key, 'frm_entry', $query, $limit === ' LIMIT 1' ? 'get_row' : 'get_results' );

		if ( ! $results || ! $stripslashes ) {
			return $results;
		}

		foreach ( $results as $k => $result ) {
			FrmAppHelper::unserialize_or_decode( $result->meta_value );
			$results[ $k ]->meta_value = self::maybe_unslash_field_value( $result->meta_value, $result->field_id, (string) $result->field_type );
			unset( $k, $result );
		}

		return $results;
	}

	/**
	 * @param array|string $where
	 * @param string       $order_by
	 * @param string       $limit
	 * @param bool         $unique
	 * @param array        $args
	 *
	 * @return array|string|null
	 */
	public static function getEntryIds( $where = array(), $order_by = '', $limit = '', $unique = true, $args = array() ) {
		$defaults = array(
			'is_draft' => false,
			'user_id'  => '',
			'group_by' => '',
		);
		$args     = wp_parse_args( $args, $defaults );
		$query    = array();
		self::get_ids_query( $where, $order_by, $limit, $unique, $args, $query );
		$query     = implode( ' ', $query );
		$cache_key = 'ids_' . FrmAppHelper::maybe_json_encode( $where ) . $order_by . 'l' . $limit . 'u' . $unique . FrmAppHelper::maybe_json_encode( $args );
		$type      = 'get_' . ( ' LIMIT 1' === $limit ? 'var' : 'col' );
		return FrmDb::check_cache( $cache_key, 'frm_entry', $query, $type );
	}

	/**
	 * Given a query including a form id and its child form ids, output an array of matching entry ids
	 * If a child entry id is matched, its parent will be returned in its place
	 *
	 * @param array $query
	 * @param array $args
	 *
	 * @return array
	 */
	public static function get_top_level_entry_ids( $query, $args ) {
		$args['return_parent_id_if_0_return_id'] = true;
		return self::getEntryIds( $query, '', '', true, $args );
	}

	/**
	 * Returns true if the where clause refers to a field table column that is not form_id. It also updates
	 * the where clause to refer to the entry table for form_id if fields table should not be joined.
	 *
	 * @since 6.16.1
	 *
	 * @param array|string $where
	 *
	 * @return bool
	 */
	private static function should_join_fields_table( &$where ) {
		if ( is_string( $where ) ) {
			if ( preg_match( '/\bfi\.(?!form_id)\w+/i', $where ) ) {
				return true;
			}

			$where = str_ireplace( 'fi.form_id', 'e.form_id', $where );
			return false;
		}

		$where_fields = array_keys( $where );

		foreach ( $where_fields as $where_field ) {
			if ( str_starts_with( $where_field, 'fi.' ) && 'fi.form_id' !== $where_field ) {
				return true;
			}
		}

		if ( isset( $where['fi.form_id'] ) ) {
			$where['e.form_id'] = $where['fi.form_id'];
			unset( $where['fi.form_id'] );
		}

		return false;
	}

	/**
	 * Get the entry status to query when a numeric is_draft value is requested.
	 *
	 * @since 7.0
	 *
	 * @param int|string $is_draft
	 *
	 * @return int
	 */
	private static function get_numeric_draft_status( $is_draft ) {
		$is_draft = absint( $is_draft );

		if ( FrmSpamEntriesHelper::SPAM_ENTRY_STATUS === $is_draft || class_exists( 'FrmAbandonmentHooksController', false ) ) {
			return $is_draft;
		}

		return FrmEntriesHelper::DRAFT_ENTRY_STATUS;
	}

	/**
	 * @param array|string $where
	 * @param string       $order_by
	 * @param string       $limit
	 * @param bool         $unique
	 * @param array        $args
	 * @param array        $query
	 *
	 * @return void
	 */
	private static function get_ids_query( $where, $order_by, $limit, $unique, $args, array &$query ) { // phpcs:ignore SlevomatCodingStandard.Complexity.Cognitive.ComplexityTooHigh, SlevomatCodingStandard.Files.LineLength.LineTooLong
		global $wpdb;
		$query[]  = 'SELECT';
		$defaults = array(
			'return_parent_id'                => false,
			'return_parent_id_if_0_return_id' => false,
		);
		$args     = array_merge( $defaults, $args );

		if ( $unique ) {
			$query[] = 'DISTINCT';
		}

		if ( $args['return_parent_id_if_0_return_id'] ) {
			$query[] = 'IF ( e.parent_item_id = 0, it.item_id, e.parent_item_id )';
		} elseif ( $args['return_parent_id'] ) {
			$query[] = 'e.parent_item_id';
		} else {
			$query[] = 'it.item_id';
		}

		$from = 'FROM ' . $wpdb->prefix . 'frm_item_metas it';

		if ( self::should_join_fields_table( $where ) || self::should_join_fields_table( $order_by ) ) {
			$from .= ' LEFT OUTER JOIN ' . $wpdb->prefix . 'frm_fields fi ON it.field_id=fi.id';
		}

		$query[] = $from;
		$query[] = 'INNER JOIN ' . $wpdb->prefix . 'frm_items e ON (e.id=it.item_id)';

		if ( is_array( $where ) ) {
			if ( ! $args['is_draft'] ) {
				$where['e.is_draft'] = 0;
			} elseif ( is_numeric( $args['is_draft'] ) ) {
				$where['e.is_draft'] = self::get_numeric_draft_status( $args['is_draft'] );
			} elseif ( 'both' === $args['is_draft'] ) {
				// Submitted and draft entries. Spam is left out.
				$where['e.is_draft'] = array( (string) FrmEntriesHelper::SUBMITTED_ENTRY_STATUS, (string) FrmEntriesHelper::DRAFT_ENTRY_STATUS );
			} elseif ( str_contains( $args['is_draft'], ',' ) ) {
				$is_draft = array_reduce(
					explode( ',', $args['is_draft'] ),
					/**
					 * @param array<int> $total   The draft statuses collected so far.
					 * @param string     $current The current comma separated value.
					 *
					 * @return array<int>
					 */
					function ( array $total, $current ) {
						if ( is_numeric( $current ) ) {
							$total[] = absint( $current );
						}
						return $total;
					},
					array()
				);

				if ( $is_draft ) {
					$where['e.is_draft'] = $is_draft;
				}
			}//end if

			if ( ! empty( $args['user_id'] ) ) {
				$where['e.user_id'] = $args['user_id'];
			}

			$query[] = FrmDb::prepend_and_or_where( ' WHERE ', $where ) . $order_by . $limit;

			if ( $args['group_by'] ) {
				$query[] = ' GROUP BY ' . sanitize_text_field( $args['group_by'] );
			}

			return;
		}//end if

		$draft_where = '';
		$user_where  = '';

		if ( ! $args['is_draft'] ) {
			$draft_where = $wpdb->prepare( ' AND e.is_draft=%d', 0 );
		} elseif ( is_numeric( $args['is_draft'] ) ) {
			$draft_where = $wpdb->prepare( ' AND e.is_draft=%d', self::get_numeric_draft_status( $args['is_draft'] ) );
		} elseif ( 'both' === $args['is_draft'] ) {
			$draft_where = $wpdb->prepare( ' AND e.is_draft IN (%d, %d)', FrmEntriesHelper::SUBMITTED_ENTRY_STATUS, FrmEntriesHelper::DRAFT_ENTRY_STATUS );
		} elseif ( 'all' !== $args['is_draft'] ) {
			$draft_where = $wpdb->prepare( ' AND ( e.is_draft!=%d OR e.is_draft IS NULL )', FrmSpamEntriesHelper::SPAM_ENTRY_STATUS );
		}

		if ( ! empty( $args['user_id'] ) ) {
			$user_where = $wpdb->prepare( ' AND e.user_id=%d', $args['user_id'] );
		}

		if ( str_contains( $where, ' GROUP BY ' ) ) {
			// Don't inject WHERE filtering after GROUP BY
			$parts  = explode( ' GROUP BY ', $where );
			$where  = $parts[0];
			$where .= $draft_where . $user_where;
			$where .= ' GROUP BY ' . $parts[1];
		} else {
			$where .= $draft_where . $user_where;
		}

		// The query has already been prepared
		$query[] = FrmDb::prepend_and_or_where( ' WHERE ', $where ) . $order_by . $limit;
	}

	/**
	 * @param array|string $search
	 * @param int|string   $field_id
	 * @param string       $operator
	 *
	 * @return array
	 */
	public static function search_entry_metas( $search, $field_id, $operator ) {
		$cache_key = 'search_' . FrmAppHelper::maybe_json_encode( $search ) . $field_id . $operator;
		$results   = wp_cache_get( $cache_key, 'frm_entry' );

		if ( false !== $results ) {
			return $results;
		}

		global $wpdb;

		if ( is_array( $search ) ) {
			$where = '';

			foreach ( $search as $field => $value ) {
				if ( $value <= 0 || ! in_array( $field, array( 'year', 'month', 'day' ), true ) ) {
					continue;
				}

				switch ( $field ) {
					case 'year':
						$value = '%' . $value;
						break;
					case 'month':
						$value .= '%';
						break;
					case 'day':
						$value = '%' . $value . '%';
				}

				$where .= $wpdb->prepare( ' meta_value ' . $operator . ' %s and', $value ); // phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared
			}

			$where .= $wpdb->prepare( ' field_id=%d', $field_id );
			$query  = 'SELECT DISTINCT item_id FROM ' . $wpdb->prefix . 'frm_item_metas' . FrmDb::prepend_and_or_where( ' WHERE ', $where );
		} else {
			if ( $operator === 'LIKE' ) {
				$search = '%' . $search . '%';
			}

			$query = $wpdb->prepare( "SELECT DISTINCT item_id FROM {$wpdb->prefix}frm_item_metas WHERE meta_value {$operator} %s and field_id = %d", $search, $field_id ); // phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared, WordPress.DB.PreparedSQL.InterpolatedNotPrepared, SlevomatCodingStandard.Files.LineLength.LineTooLong
		}//end if

		$results = $wpdb->get_col( $query, 0 ); // phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared
		FrmDb::set_cache( $cache_key, $results, 'frm_entry' );

		return $results;
	}
}
