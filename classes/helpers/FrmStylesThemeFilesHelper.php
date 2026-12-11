<?php

if ( ! defined( 'ABSPATH' ) ) {
	die( 'You are not allowed to call this page directly.' );
}

/**
 * Restricts stylesheet reads to the active theme and its parent, and remembers which stylesheets were found.
 *
 * @since x.x
 */
class FrmStylesThemeFilesHelper {

	/**
	 * Validate stylesheet entries before they are cached or read.
	 *
	 * @since x.x
	 *
	 * @param mixed $stylesheets Filtered stylesheet entries.
	 *
	 * @return array Valid entries with an additional resolved_path key.
	 */
	public static function validate( $stylesheets ) {
		if ( ! is_array( $stylesheets ) ) {
			return array();
		}

		$directories = self::get_directories();
		$validated   = array();

		foreach ( $stylesheets as $stylesheet ) {
			if ( ! is_array( $stylesheet ) || ! is_string( $stylesheet['base_url'] ?? null ) ) {
				continue;
			}

			$path = self::resolve_path( $stylesheet['path'] ?? null, $directories );

			if ( '' === $path ) {
				continue;
			}

			$stylesheet['resolved_path'] = $path;
			$validated[]                 = $stylesheet;
		}

		return $validated;
	}

	/**
	 * Resolve the active theme directories before comparing filesystem paths.
	 *
	 * @since x.x
	 *
	 * @return string[]
	 */
	public static function get_directories() {
		$directories = array();

		foreach ( array_unique( array( get_stylesheet_directory(), get_template_directory() ) ) as $directory ) {
			$resolved = realpath( $directory );

			if ( false !== $resolved ) {
				$directories[] = rtrim( $resolved, DIRECTORY_SEPARATOR ) . DIRECTORY_SEPARATOR;
			}
		}

		return $directories;
	}

	/**
	 * Resolve a readable CSS file inside the active theme or its parent.
	 *
	 * @since x.x
	 *
	 * @param mixed    $path        Candidate stylesheet path.
	 * @param string[] $directories Allowed directories with trailing slashes.
	 *
	 * @return string Empty when the path is outside the theme or unreadable.
	 */
	public static function resolve_path( $path, $directories ) {
		if ( ! is_string( $path ) || ! str_ends_with( strtolower( $path ), '.css' ) || str_contains( $path, "\0" ) ) {
			return '';
		}

		$resolved = realpath( $path );

		if ( false === $resolved || ! str_ends_with( strtolower( $resolved ), '.css' ) ) {
			return '';
		}

		foreach ( $directories as $directory ) {
			if ( str_starts_with( $resolved, $directory ) && is_file( $resolved ) && is_readable( $resolved ) ) {
				return $resolved;
			}
		}

		return '';
	}

	/**
	 * Read a stylesheet from the filesystem.
	 *
	 * @since x.x
	 *
	 * @param string $path Absolute path to a CSS file.
	 *
	 * @return string Empty when the file is missing or unreadable.
	 */
	public static function read_file( $path ) {
		if ( ! $path || ! is_file( $path ) || ! is_readable( $path ) ) {
			return '';
		}

		// Not WP_Filesystem. On a site that uses FTP or SSH for file access it cannot read a local path.
		$contents = file_get_contents( $path );

		if ( ! is_string( $contents ) ) {
			return '';
		}

		// A byte order mark would hide a leading `body` selector from the root selector check.
		return str_starts_with( $contents, "\xEF\xBB\xBF" ) ? substr( $contents, 3 ) : $contents;
	}

	/**
	 * The CSS a theme added with wp_add_inline_style() after one of its stylesheets.
	 *
	 * @since x.x
	 *
	 * @param array $stylesheet A stylesheet entry.
	 *
	 * @return string
	 */
	public static function get_inline_css( $stylesheet ) {
		$inline = $stylesheet['inline'] ?? null;
		return is_string( $inline ) ? $inline : '';
	}

	/**
	 * Remember the discovered stylesheet paths and a hash of their inline CSS for version checks.
	 *
	 * @since x.x
	 *
	 * @param array $stylesheets Validated stylesheet entries.
	 *
	 * @return array{paths: array, inline: string}
	 */
	public static function cache_discovery( $stylesheets ) {
		$inline = '';

		foreach ( $stylesheets as $stylesheet ) {
			$inline .= self::get_inline_css( $stylesheet );
		}

		$discovery = array(
			'paths'  => wp_list_pluck( $stylesheets, 'path' ),
			'inline' => '' === $inline ? '' : substr( hash( 'sha256', $inline ), 0, 12 ),
		);
		set_transient( self::get_discovery_cache_key(), $discovery, DAY_IN_SECONDS );

		return $discovery;
	}

	/**
	 * The stylesheet paths and inline CSS hash remembered by cache_discovery().
	 *
	 * @since x.x
	 *
	 * @return array{paths: array, inline: string}|false False when nothing valid is cached.
	 */
	public static function get_cached_discovery() {
		$discovery = get_transient( self::get_discovery_cache_key() );

		if ( ! is_array( $discovery ) || ! is_array( $discovery['paths'] ?? null ) || ! is_string( $discovery['inline'] ?? null ) ) {
			return false;
		}

		return array(
			'paths'  => $discovery['paths'],
			'inline' => $discovery['inline'],
		);
	}

	/**
	 * Forget the discovered theme CSS, so the next preview picks up changed inline theme CSS.
	 *
	 * Runs after a Customizer save, since themes like Astra and Kadence build their inline CSS from Customizer settings.
	 *
	 * @since x.x
	 *
	 * @return void
	 */
	public static function clear_discovery_cache() {
		delete_transient( self::get_discovery_cache_key() );
	}

	/**
	 * @return string Transient key for the discovered stylesheets of the active theme.
	 */
	private static function get_discovery_cache_key() {
		return 'frm_styler_theme_paths_v3_' . hash( 'sha256', get_template_directory() . '|' . get_stylesheet_directory() . '|' . wp_get_theme()->get( 'Version' ) );
	}
}
