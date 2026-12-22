<?php
/**
 * Gated Content Controller
 *
 * @package Formidable
 *
 * @since 6.33
 */

if ( ! defined( 'ABSPATH' ) ) {
	die( 'You are not allowed to call this page directly.' );
}

class FrmGatedContentController {

	/**
	 * Post ID unlocked for the current request by maybe_unlock_post().
	 *
	 * Stored here so filter_password_required() can reference it without a
	 * closure (closures are forbidden as action/filter callbacks).
	 *
	 * @var int
	 */
	private static $unlocked_post_id = 0;

	/**
	 * Allow private posts into the main query when a valid gated-content token is present.
	 *
	 * Hooked on 'pre_get_posts', which fires before WP_Query runs its DB query.
	 * Private posts are excluded at the query level by WordPress, so the 'wp'
	 * hook is too late — get_queried_object_id() returns 0 for a 404'd private post.
	 *
	 * Token validation is intentionally deferred to maybe_unlock_post() (the 'wp'
	 * hook): by that time get_queried_object_id() is reliable and we can validate
	 * the token against the exact post that was resolved. If no valid token exists
	 * for the private post, maybe_unlock_post() forces a 404.
	 *
	 * @param WP_Query $query Current query object.
	 *
	 * @return void
	 */
	public static function maybe_include_private_posts( $query ) {
		if ( ! $query->is_main_query() || is_admin() ) {
			return;
		}

		// Only widen singular requests — archives/lists must never expose private posts.
		if ( ! $query->is_singular ) {
			return;
		}

		$statuses = $query->get( 'post_status' );

		if ( ! is_array( $statuses ) ) {
			$statuses = $statuses ? array( $statuses ) : array( 'publish' );
		}

		// Already includes private — nothing to widen.
		if ( in_array( 'private', $statuses, true ) ) {
			return;
		}

		$queried_post = self::get_queried_post( $query );

		if ( ! $queried_post ) {
			return;
		}

		$post_item = FrmGatedItem::make(
			array(
				'type' => $queried_post->post_type,
				'id'   => $queried_post->ID,
			)
		);

		if ( ! FrmGatedTokenHelper::get_valid_token( $post_item ) ) {
			return;
		}

		$statuses[] = 'private';
		$query->set( 'post_status', $statuses );

		self::prevent_page_caching();
	}

	/**
	 * Resolve the requested WP_Post from the query vars at pre_get_posts time.
	 *
	 * Get_queried_object_id() is not available at pre_get_posts because the query
	 * has not run yet. For numeric-ID URLs the post comes from get_post(); for
	 * pretty-permalink slugs, get_page_by_path() resolves the slug including
	 * private posts (it queries all statuses except trash/auto-draft).
	 *
	 * Post types searched are derived from the enabled item type configs that have
	 * a 'post_type' key, so add-ons only need to register their item type once.
	 *
	 * @param WP_Query $query Main query object.
	 *
	 * @return WP_Post|null Resolved post, or null if it cannot be determined.
	 */
	private static function get_queried_post( $query ) {
		$post_id = (int) $query->get( 'p' );

		if ( ! $post_id ) {
			$post_id = (int) $query->get( 'page_id' );
		}

		if ( $post_id ) {
			$post = get_post( $post_id );
			return $post ? $post : null;
		}

		$slug = $query->get( 'pagename' );

		if ( ! $slug ) {
			$slug = $query->get( 'name' );
		}

		if ( ! $slug ) {
			return null;
		}

		$post_types = array();

		foreach ( FrmGatedContentAction::get_types() as $type_key => $type_config ) {
			if ( empty( $type_config['disabled'] ) && post_type_exists( $type_key ) ) {
				$post_types[] = $type_key;
			}
		}

		$post = get_page_by_path( $slug, OBJECT, $post_types );
		return $post instanceof WP_Post ? $post : null;
	}

	/**
	 * Attempt to unlock a gated post (password-protected or private) using a token.
	 *
	 * Hooked on 'wp' so get_queried_object_id() is available. Private posts are
	 * already in the query by this point (via maybe_include_private_posts), so
	 * only password-protected posts need the post_password_required filter.
	 *
	 * Resolution order:
	 *  1. URL query parameter access_code (raw token → hashed via get_valid_token).
	 *  2. Any frm_gc_* cookie whose hash validates against the current post.
	 *
	 * @return void
	 */
	public static function maybe_unlock_post() {
		if ( ! is_singular() ) {
			return;
		}

		$post_id = get_queried_object_id();

		if ( ! $post_id ) {
			return;
		}

		$post = get_post( $post_id );

		if ( ! $post ) {
			return;
		}

		$post_item = FrmGatedItem::make(
			array(
				'type' => $post->post_type,
				'id'   => $post_id,
			)
		);

		// Only act on posts that are registered in an active gated content action.
		// Posts unrelated to gated content must not have their access interfered with.
		if ( ! self::has_gated_action_for_item( $post_item ) ) {
			return;
		}

		$is_password_protected = '' !== $post->post_password;
		$post_type_obj         = get_post_type_object( $post->post_type );
		$read_private_cap      = $post_type_obj ? $post_type_obj->cap->read_private_posts : 'read_private_posts';
		// read_post covers authors, who can read their own private posts without the read private capability.
		$is_restricted_private = 'private' === $post->post_status && ! current_user_can( $read_private_cap, $post_id ) && ! current_user_can( 'read_post', $post_id );
		$access_code_from_url  = FrmAppHelper::simple_get( 'access_code' );

		// Nothing to unlock — post is publicly accessible.
		if ( ! $is_password_protected && ! $is_restricted_private ) {
			if ( $access_code_from_url && wp_safe_redirect( remove_query_arg( 'access_code' ) ) ) {
				exit;
			}

			return;
		}

		$valid_token = FrmGatedTokenHelper::get_valid_token( $post_item );

		if ( $valid_token ) {
			self::prevent_page_caching();

			// Password-protected posts need an explicit filter; private posts are
			// already accessible because maybe_include_private_posts widened the query.
			if ( $is_password_protected ) {
				self::$unlocked_post_id = $post_id;
				add_filter( 'post_password_required', 'FrmGatedContentController::filter_password_required', 10, 2 );
			}

			// Strip the raw token from the URL to prevent leakage via browser history,
			// server logs, and Referer headers. The cookie set above grants access on
			// the redirected request without the query parameter.
			if ( $access_code_from_url && wp_safe_redirect( remove_query_arg( 'access_code' ) ) ) {
				exit;
			}

			return;
		}

		// No valid token — force a 404 to prevent private posts from being exposed.
		if ( $is_restricted_private ) {
			self::force_404();
		}
	}

	/**
	 * Check whether a content item is registered in at least one active gated content action.
	 *
	 * Used by maybe_unlock_post() to avoid interfering with private posts that are unrelated
	 * to gated content — only items explicitly listed in a published gated content action
	 * should have their access controlled by this plugin.
	 *
	 * @param FrmGatedItem $item Content item to look up.
	 *
	 * @return bool True if any published gated content action lists this item.
	 */
	private static function has_gated_action_for_item( FrmGatedItem $item ): bool {
		global $wpdb;

		// Direct query — FrmDb caches results per-request which would hide newly
		// created actions until the cache expires.
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching
		$action_ids = $wpdb->get_col(
			$wpdb->prepare(
				"SELECT ID FROM %i WHERE post_type = %s AND post_excerpt = %s AND post_status = 'publish'",
				$wpdb->posts,
				FrmFormActionsController::$action_post_type,
				FrmGatedContentAction::$slug
			)
		);

		// Load every action in one query, since action_contains_item() gets them one at a time.
		_prime_post_caches( array_map( 'intval', $action_ids ), false, false );

		foreach ( $action_ids as $action_id ) {
			if ( FrmGatedTokenHelper::action_contains_item( (int) $action_id, $item ) ) {
				return true;
			}
		}

		return false;
	}

	/**
	 * Keep browsers and page caches from storing unlocked content.
	 *
	 * The token is stripped from the URL, so a stored copy would be served to visitors without access.
	 *
	 * @since x.x
	 *
	 * @return void
	 */
	private static function prevent_page_caching() {
		if ( ! defined( 'DONOTCACHEPAGE' ) ) {
			// Page cache plugins look for this constant.
			define( 'DONOTCACHEPAGE', true );
		}

		nocache_headers();
	}

	/**
	 * Force the current request to a 404 response.
	 *
	 * Used when a private post was widened into the main query by
	 * maybe_include_private_posts() but no valid token was found.
	 *
	 * @return void
	 */
	private static function force_404() {
		global $wp_query;
		$wp_query->set_404();
		status_header( 404 );
		nocache_headers();
	}

	/**
	 * Filter callback: return false for the single post unlocked by maybe_unlock_post().
	 *
	 * Fires on the 'post_password_required' filter. Only overrides the result for
	 * the specific post ID stored in self::$unlocked_post_id — all other posts are
	 * passed through unchanged.
	 *
	 * @param bool    $required Whether the password is required.
	 * @param WP_Post $post     Post being checked.
	 *
	 * @return bool
	 */
	public static function filter_password_required( $required, $post ) {
		return $post->ID === self::$unlocked_post_id ? false : $required;
	}

	/**
	 * Clean up when a gated content action post is permanently deleted.
	 *
	 * Hooked to `before_delete_post`. Removes all associated tokens.
	 *
	 * @param int     $post_id Post ID of the action being deleted.
	 * @param WP_Post $post    The action post object.
	 *
	 * @return void
	 */
	public static function on_action_deleted( int $post_id, WP_Post $post ) {
		if ( 'frm_form_actions' !== $post->post_type || FrmGatedContentAction::$slug !== $post->post_excerpt ) {
			return;
		}

		FrmGatedTokenHelper::delete_by_action( $post_id );
	}

	/**
	 * Revoke the tokens of a deleted entry.
	 *
	 * Hooked to `frm_after_destroy_entry`.
	 *
	 * @since x.x
	 *
	 * @param int         $entry_id ID of the deleted entry.
	 * @param object|null $entry    The entry as it was before it was deleted.
	 *
	 * @return void
	 */
	public static function on_entry_deleted( $entry_id, $entry = null ) {
		$form = ! empty( $entry->form_id ) ? FrmForm::getOne( $entry->form_id ) : null;

		if ( $form && ! empty( $form->options['no_save'] ) ) {
			// Forms that do not store entries delete them right after submit. The visitor still needs access.
			return;
		}

		FrmGatedTokenHelper::delete_by_entry( (int) $entry_id );
	}

	/**
	 * Generate a gated content token when a form action fires.
	 *
	 * @param WP_Post $action Form action post object (post_excerpt = 'gated_content').
	 * @param object  $entry  Submitted form entry object.
	 * @param object  $form   Form object.
	 * @param string  $event  Trigger event ('create', 'payment-success', 'user_registration', …).
	 *
	 * @return void
	 */
	public static function trigger( $action, $entry, $form, $event ) {
		FrmGatedTokenHelper::generate( $action, $entry, $event );
	}

	/**
	 * Add [frm_gated_content id="…"] entries to the Advanced tab shortcode helpers box.
	 *
	 * One entry per gated content action attached to the current form. The left
	 * column shows the action name (post_title) and the right column shows the
	 * ready-to-paste shortcode.
	 *
	 * Hooked to `frm_helper_shortcodes` with 3 accepted args.
	 *
	 * @since 6.33
	 *
	 * @param array  $shortcodes   Existing shortcode helpers array (shortcode => label).
	 * @param string $settings_tab Active settings tab slug.
	 * @param int    $form_id      Current form ID.
	 *
	 * @return array
	 */
	public static function add_shortcode_helper( $shortcodes, $settings_tab, $form_id ) {
		if ( ! $form_id ) {
			return $shortcodes;
		}

		$actions = FrmFormAction::get_action_for_form( $form_id, FrmGatedContentAction::$slug, array( 'post_status' => 'publish' ) );

		if ( ! $actions ) {
			return $shortcodes;
		}

		foreach ( $actions as $action ) {
			$shortcodes[ 'frm_gated_content id="' . $action->ID . '"' ] = $action->post_title;
		}

		return $shortcodes;
	}
}
