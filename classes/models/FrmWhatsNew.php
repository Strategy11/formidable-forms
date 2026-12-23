<?php
/**
 * What's new: the highlights of the running release, read from the Lite and Pro changelogs.
 *
 * @package Formidable
 */

if ( ! defined( 'ABSPATH' ) ) {
	die( 'You are not allowed to call this page directly.' );
}

/**
 * Reads the changelog of each active plugin and keeps a few lines for the What's new modal.
 *
 * Lite's changelog comes from WordPress.org, Pro's from the public add-ons API on formidableforms.com
 * (the cached add-ons data leaves changelogs out because they are too big).
 * Only the picked lines are saved, in an option that isn't autoloaded.
 *
 * Nothing is fetched while a page loads: a missing or expired cache schedules a one-off cron event,
 * and the Help launcher shows the plain changelog link until the cache is filled.
 *
 * @since x.x
 */
class FrmWhatsNew {

	/**
	 * Option with the picked lines.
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
	 * The public add-ons API. Requested without a license, so every site gets the same cached response.
	 *
	 * @var string
	 */
	const ADDONS_URL = 'https://formidableforms.com/wp-json/s11edd/v1/updates/';

	/**
	 * Formidable Pro's download id in the add-ons API.
	 *
	 * @var string
	 */
	const PRO_ID = '93790';

	/**
	 * How many lines to show from each changelog when Pro is active.
	 *
	 * @var int
	 */
	const PER_SOURCE = 2;

	/**
	 * How many lines to show when only Lite is active.
	 *
	 * @var int
	 */
	const LITE_ONLY = 3;

	/**
	 * The most "Breaking:" lines to show from each changelog. They come first and don't count toward the limits above.
	 *
	 * @var int
	 */
	const MAX_BREAKING = 2;

	/**
	 * The cached What's new for the running versions. Schedules a fetch when there's nothing fresh.
	 *
	 * @return array|null Items, each with type (new, breaking, fix) and text, or null when there's nothing to show.
	 */
	public static function get() {
		$cache = get_option( self::CACHE_OPTION );
		$key   = self::cache_key();
		$same  = is_array( $cache ) && isset( $cache['key'], $cache['timeout'] ) && $cache['key'] === $key;

		if ( ! $same || time() >= $cache['timeout'] ) {
			self::schedule_fetch();
		}

		if ( ! $same || empty( $cache['items'] ) ) {
			return null;
		}

		return array(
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
	 * Cron callback: reads the changelogs and caches the picked lines.
	 * Cached for a day when every changelog was read, six hours when one wasn't.
	 *
	 * @return void
	 */
	public static function fetch() {
		$pro_version = self::pro_version();
		$found_all   = true;
		$lists       = array();

		if ( $pro_version ) {
			$changelog = self::request_pro_changelog();
			$found_all = '' !== $changelog;
			$lists[]   = self::pick( $changelog, $pro_version, self::PER_SOURCE );
		}

		$changelog = self::request_lite_changelog();
		$found_all = $found_all && '' !== $changelog;
		$lists[]   = self::pick( $changelog, FrmAppHelper::plugin_version(), $pro_version ? self::PER_SOURCE : self::LITE_ONLY );

		update_option(
			self::CACHE_OPTION,
			array(
				'key'     => self::cache_key(),
				'items'   => self::merge( $lists ),
				'timeout' => time() + ( $found_all ? DAY_IN_SECONDS : 6 * HOUR_IN_SECONDS ),
			),
			false
		);
	}

	/**
	 * Picks the lines to show from one changelog, for the feature release of the running version.
	 *
	 * The changelog lists releases newest first, each as a heading (v7.2, or v7.2 - December 10, 2026)
	 * followed by a list of "Type: text" lines. Every release from the feature release up to the running
	 * version counts, so 7.2.1 also shows what 7.2 added. "Security:" lines are left out: sites already
	 * got them. "New:" lines are what normally shows. A release with none, like a patch, shows its fixes instead.
	 *
	 * @param string $changelog Changelog HTML.
	 * @param string $version   The running version, e.g. 7.2.1.
	 * @param int    $limit     How many lines to keep, not counting "Breaking:" lines.
	 *
	 * @return array[] Each with type and text.
	 */
	public static function pick( $changelog, $version, $limit ) {
		$sections = preg_split( '/<h[1-6][^>]*>(.*?)<\/h[1-6]>/is', $changelog, -1, PREG_SPLIT_DELIM_CAPTURE );
		$count    = count( $sections );
		// A beta or RC (7.2b, 7.2-rc1) reads the changelog of the release it leads to.
		$version = preg_match( '/^\d+(?:\.\d+)*/', $version, $number ) ? $number[0] : $version;
		$feature = self::feature_release( $version );
		$lines   = array(
			'breaking' => array(),
			'new'      => array(),
			'fix'      => array(),
		);

		// The split gives [ before, heading, list, heading, list, ... ].
		for ( $i = 1; $i < $count - 1; $i += 2 ) {
			if ( ! preg_match( '/(\d+(?:\.\d+)+)/', wp_strip_all_tags( $sections[ $i ] ), $release ) ) {
				continue;
			}

			$release = $release[1];

			if ( self::feature_release( $release ) !== $feature || version_compare( $release, $version, '>' ) ) {
				continue;
			}

			foreach ( self::read_lines( $sections[ $i + 1 ] ) as $line ) {
				$lines[ $line['type'] ][] = $line['text'];
			}
		}

		$picked = array();

		foreach ( array_slice( array_unique( $lines['breaking'] ), 0, self::MAX_BREAKING ) as $text ) {
			$picked[] = array(
				'type' => 'breaking',
				'text' => $text,
			);
		}

		$type = $lines['new'] || $lines['breaking'] ? 'new' : 'fix';

		foreach ( array_slice( array_unique( $lines[ $type ] ), 0, $limit ) as $text ) {
			$picked[] = array(
				'type' => $type,
				'text' => $text,
			);
		}

		return $picked;
	}

	/**
	 * Reads the "Type: text" lines of one release.
	 *
	 * @param string $html The release's list.
	 *
	 * @return array[] Each with type (breaking, new or fix) and plain text. Other types are left out.
	 */
	private static function read_lines( $html ) {
		if ( ! preg_match_all( '/<li[^>]*>(.*?)<\/li>/is', $html, $items ) ) {
			return array();
		}

		$types = array(
			'breaking'        => 'breaking',
			'breaking change' => 'breaking',
			'new'             => 'new',
			'fix'             => 'fix',
			'fixed'           => 'fix',
		);
		$lines = array();

		foreach ( $items[1] as $item ) {
			$text = trim( html_entity_decode( wp_strip_all_tags( $item ), ENT_QUOTES, 'UTF-8' ) );

			if ( ! preg_match( '/^([a-z ]+?)\s*:\s*(.+)$/is', $text, $parts ) ) {
				continue;
			}

			$type = strtolower( $parts[1] );

			if ( isset( $types[ $type ] ) ) {
				$lines[] = array(
					'type' => $types[ $type ],
					'text' => $parts[2],
				);
			}
		}

		return $lines;
	}

	/**
	 * Puts the lists together: "Breaking:" lines first, then each list in order (Pro, then Lite).
	 * A line that is in both changelogs shows once.
	 *
	 * @param array[][] $lists Picked lines of each changelog.
	 *
	 * @return array[]
	 */
	private static function merge( $lists ) {
		$items = array_merge( ...array_values( $lists ) );

		usort(
			$items,
			static function ( $a, $b ) {
				return (int) ( 'breaking' !== $a['type'] ) - (int) ( 'breaking' !== $b['type'] );
			}
		);

		$seen   = array();
		$merged = array();

		foreach ( $items as $item ) {
			if ( isset( $seen[ $item['text'] ] ) ) {
				continue;
			}

			$seen[ $item['text'] ] = true;
			$merged[]              = $item;
		}

		return $merged;
	}

	/**
	 * Lite's changelog, from the WordPress.org plugins API.
	 *
	 * @return string Changelog HTML, or '' when it couldn't be read.
	 */
	private static function request_lite_changelog() {
		if ( ! function_exists( 'plugins_api' ) ) {
			require_once ABSPATH . 'wp-admin/includes/plugin-install.php';
		}

		// Only the sections are needed. Leaving out reviews, screenshots and the rest cuts the response by a third.
		$fields = array_fill_keys(
			array( 'description', 'reviews', 'screenshots', 'versions', 'banners', 'icons', 'contributors', 'ratings', 'active_installs', 'tags', 'donate_link', 'compatibility' ),
			false
		);

		$info = plugins_api(
			'plugin_information',
			array(
				'slug'   => 'formidable',
				'fields' => array( 'sections' => true ) + $fields,
			)
		);

		if ( is_wp_error( $info ) || ! is_object( $info ) || empty( $info->sections['changelog'] ) ) {
			return '';
		}

		return (string) $info->sections['changelog'];
	}

	/**
	 * Pro's changelog, from the public add-ons API.
	 *
	 * @return string Changelog HTML, or '' when it couldn't be read.
	 */
	private static function request_pro_changelog() {
		$response = wp_remote_get(
			self::ADDONS_URL,
			array(
				'timeout'    => 15,
				'user-agent' => 'formidable-pro/' . self::pro_version() . '; ' . get_bloginfo( 'url' ),
			)
		);

		if ( is_wp_error( $response ) || 200 !== wp_remote_retrieve_response_code( $response ) ) {
			return '';
		}

		$addons = json_decode( wp_remote_retrieve_body( $response ), true );

		return isset( $addons[ self::PRO_ID ]['changelog'] ) && is_string( $addons[ self::PRO_ID ]['changelog'] ) ? $addons[ self::PRO_ID ]['changelog'] : '';
	}

	/**
	 * The running Pro version, when Pro is active.
	 *
	 * @return string
	 */
	private static function pro_version() {
		return FrmAppHelper::pro_is_installed() && class_exists( 'FrmProDb' ) ? FrmProDb::$plug_version : '';
	}

	/**
	 * What the cache belongs to: a Lite or Pro update, or Pro being turned on or off, needs a new fetch.
	 *
	 * @return string
	 */
	private static function cache_key() {
		return FrmAppHelper::plugin_version() . '|' . self::pro_version();
	}

	/**
	 * The feature release of a version, e.g. 7.1 for 7.1.2.
	 *
	 * @param string $version
	 *
	 * @return string
	 */
	private static function feature_release( $version ) {
		return implode( '.', array_slice( explode( '.', $version ), 0, 2 ) );
	}
}
