<?php
/**
 * What's new: the "New:" lines of a release, read from the changelog on formidableforms.com.
 *
 * @package Formidable
 */

if ( ! defined( 'ABSPATH' ) ) {
	die( 'You are not allowed to call this page directly.' );
}

/**
 * Reads the changelog feed, finds the post for a feature release and keeps its "New:" lines.
 *
 * Nothing is fetched while a page loads: a missing or expired cache schedules a one-off cron event,
 * and the Help launcher shows the plain changelog link until the cache is filled.
 *
 * @since x.x
 */
class FrmWhatsNew {

	/**
	 * The changelog feed, filtered to Formidable Forms.
	 *
	 * @var string
	 */
	const FEED_URL = 'https://formidableforms.com/plugins/formidable/feed/';

	/**
	 * Option with the parsed release.
	 *
	 * @var string
	 */
	const CACHE_OPTION = 'frm_whats_new_cache';

	/**
	 * Cron hook that fills the cache.
	 *
	 * @var string
	 */
	const CRON_HOOK = 'frm_whats_new_fetch';

	/**
	 * How many "New:" lines to show.
	 *
	 * @var int
	 */
	const MAX_ITEMS = 4;

	/**
	 * The cached What's new for a feature release. Schedules a fetch when there's nothing fresh.
	 *
	 * @param string $release Feature release, e.g. 7.1.
	 *
	 * @return array|null With url and items (plain text lines), or null when there's nothing to show.
	 */
	public static function get( $release ) {
		$cache = get_option( self::CACHE_OPTION );
		$fresh = is_array( $cache ) && isset( $cache['release'], $cache['timeout'] ) && $cache['release'] === $release && time() < $cache['timeout'];

		if ( ! $fresh ) {
			self::schedule_fetch();
		}

		if ( ! is_array( $cache ) || ( $cache['release'] ?? '' ) !== $release || empty( $cache['items'] ) ) {
			return null;
		}

		return array(
			'url'   => $cache['url'],
			'items' => $cache['items'],
		);
	}

	/**
	 * Asks WP-Cron to fetch in the background, once.
	 *
	 * @return void
	 */
	private static function schedule_fetch() {
		if ( ! wp_next_scheduled( self::CRON_HOOK ) ) {
			wp_schedule_single_event( time(), self::CRON_HOOK );
		}
	}

	/**
	 * Cron callback: fetches and caches the running feature release.
	 * Cached for a day when it worked, six hours when it didn't.
	 *
	 * @return void
	 */
	public static function fetch() {
		$parts   = explode( '.', FrmAppHelper::plugin_version() );
		$release = implode( '.', array_slice( $parts, 0, 2 ) );
		$found   = self::request( $release );

		update_option(
			self::CACHE_OPTION,
			array(
				'release' => $release,
				'url'     => $found ? $found['url'] : '',
				'items'   => $found ? $found['items'] : array(),
				'timeout' => time() + ( $found ? DAY_IN_SECONDS : 6 * HOUR_IN_SECONDS ),
			),
			false
		);
	}

	/**
	 * Finds the release post in the feed and reads its "New:" lines.
	 *
	 * @param string $release
	 *
	 * @return array|null
	 */
	private static function request( $release ) {
		// Release posts live at a predictable address (formidable-forms-7-1), so go there first:
		// the feed only holds the latest posts, and patch and add-on posts push older releases out of it.
		$url  = 'https://formidableforms.com/changelog/formidable-forms-' . str_replace( '.', '-', $release ) . '/';
		$post = self::get_body( $url );

		if ( ! $post ) {
			$url = self::find_in_feed( $release );

			if ( ! $url ) {
				return null;
			}
		}

		if ( ! $post ) {
			$post = self::get_body( $url );
		}

		if ( ! $post || ! preg_match_all( '/<li[^>]*>\s*New:\s*(.*?)<\/li>/is', $post, $lines ) ) {
			return null;
		}

		$news = array();

		foreach ( $lines[1] as $line ) {
			$line = trim( html_entity_decode( wp_strip_all_tags( $line ), ENT_QUOTES, 'UTF-8' ) );

			if ( $line && ! in_array( $line, $news, true ) ) {
				$news[] = $line;
			}

			if ( count( $news ) >= self::MAX_ITEMS ) {
				break;
			}
		}

		return $news ? array(
			'url'   => $url,
			'items' => $news,
		) : null;
	}

	/**
	 * Fallback: the release post's address from the changelog feed, matched loosely by version.
	 *
	 * @param string $release
	 *
	 * @return string
	 */
	private static function find_in_feed( $release ) {
		$feed = self::get_body( self::FEED_URL );

		if ( ! $feed || ! preg_match_all( '/<item>.*?<\/item>/s', $feed, $items ) ) {
			return '';
		}

		// "Formidable Forms v7.1" or "v7.1.0", with or without CDATA.
		$title = '/<title>(?:<!\[CDATA\[)?\s*Formidable Forms v' . preg_quote( $release, '/' ) . '(?:\.0)?\s*(?:\]\]>)?<\/title>/';

		foreach ( $items[0] as $item ) {
			if ( preg_match( $title, $item ) && preg_match( '/<link>\s*([^<\s]+)\s*<\/link>/', $item, $link ) ) {
				$url = esc_url_raw( $link[1] );
				return 0 === strpos( $url, 'https://formidableforms.com/' ) ? $url : '';
			}
		}

		return '';
	}

	/**
	 * @param string $url
	 *
	 * @return string
	 */
	private static function get_body( $url ) {
		$agent = 'formidable/' . FrmAppHelper::plugin_version();

		if ( class_exists( 'FrmProDb' ) ) {
			$agent = 'formidable-pro/' . FrmProDb::$plug_version;
		}

		$response = wp_remote_get(
			$url,
			array(
				'timeout'    => 10,
				'user-agent' => $agent . '; ' . get_bloginfo( 'url' ),
			)
		);

		if ( is_wp_error( $response ) || 200 !== wp_remote_retrieve_response_code( $response ) ) {
			return '';
		}

		return (string) wp_remote_retrieve_body( $response );
	}
}
