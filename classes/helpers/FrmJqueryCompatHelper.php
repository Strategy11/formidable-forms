<?php

if ( ! defined( 'ABSPATH' ) ) {
	die( 'You are not allowed to call this page directly.' );
}

/**
 * Keeps jQuery loading for the scripts that still need it now that formidable.js does not.
 *
 * Pro, add-ons and some Lite scripts depend on the formidable script and use jQuery without
 * listing it, since formidable.js used to load it. Before scripts print, each of them gets the
 * jQuery compatibility script as a dependency, which loads jQuery and routes the formidable.js
 * events through it so jQuery handlers get the same arguments as before.
 *
 * @since x.x
 */
class FrmJqueryCompatHelper {

	/**
	 * The handle of the script that connects formidable.js events to jQuery.
	 *
	 * @var string
	 */
	const HANDLE = 'formidable-jquery-compat';

	/**
	 * Register the compatibility script and the hooks that load it.
	 *
	 * @param string $version The plugin version.
	 * @param string $suffix  The script suffix, '.min' or ''.
	 *
	 * @return void
	 */
	public static function register( $version, $suffix ) {
		wp_register_script( self::HANDLE, FrmAppHelper::plugin_url() . '/js/frm-jquery-compat' . $suffix . '.js', array( 'jquery', 'formidable' ), $version, true );

		foreach ( array( 'wp_print_scripts', 'wp_print_footer_scripts', 'admin_print_scripts', 'admin_print_footer_scripts' ) as $hook ) {
			if ( ! has_action( $hook, array( self::class, 'maybe_load' ) ) ) {
				add_action( $hook, array( self::class, 'maybe_load' ), 9 );
			}
		}
	}

	/**
	 * Get the dependencies for the formidable script.
	 *
	 * The combined frm.min.js file may include scripts from Pro and add-ons that use jQuery.
	 *
	 * @param bool $is_combined_file True when the formidable handle loads the combined frm.min.js file.
	 *
	 * @return string[]
	 */
	public static function get_formidable_script_deps( $is_combined_file ) {
		if ( ! $is_combined_file ) {
			return array();
		}

		$lite_file = FrmAppHelper::plugin_path() . '/js/formidable.min.js';

		/**
		 * Same filter as FrmAppHelper::save_combined_js(), which builds frm.min.js from these files.
		 *
		 * @param array $files
		 */
		$files = apply_filters( 'frm_combined_js_files', array( $lite_file ) );

		return array_diff( (array) $files, array( $lite_file ) ) ? array( 'jquery' ) : array();
	}

	/**
	 * Before scripts print, add the compatibility script to every script that depends on
	 * formidable, and load it when jQuery is on the page for any other reason.
	 *
	 * @return void
	 */
	public static function maybe_load() {
		$scripts = wp_scripts();

		if ( ! isset( $scripts->registered['formidable'], $scripts->registered[ self::HANDLE ] ) ) {
			return;
		}

		$formidable_loaded = wp_script_is( 'formidable', 'enqueued' ) || wp_script_is( 'formidable', 'done' );
		if ( ! $formidable_loaded ) {
			return;
		}

		// Check before changing any dependencies, since WordPress caches what the queue depends on.
		$load = wp_script_is( 'jquery', 'enqueued' ) || wp_script_is( 'jquery', 'done' );

		foreach ( self::get_dependent_handles( $scripts ) as $handle ) {
			$scripts->registered[ $handle ]->deps[] = self::HANDLE;

			if ( wp_script_is( $handle, 'enqueued' ) ) {
				$load = true;
			}
		}

		if ( $load && ! wp_script_is( self::HANDLE, 'done' ) ) {
			// Enqueueing also clears the cache of queued dependencies that the loop above made stale.
			wp_enqueue_script( self::HANDLE );
		}
	}

	/**
	 * Get the registered scripts that depend on formidable and may use jQuery.
	 *
	 * @param WP_Scripts $scripts The registered scripts.
	 *
	 * @return string[]
	 */
	private static function get_dependent_handles( $scripts ) {
		/**
		 * Scripts that depend on formidable without using jQuery, so loading them does not load jQuery.
		 *
		 * @since x.x
		 *
		 * @param string[] $handles Script handles.
		 */
		$jquery_free = (array) apply_filters( 'frm_jquery_free_script_handles', array( 'captcha-api' ) );
		$skip        = array_merge( $jquery_free, array( 'formidable', self::HANDLE ) );
		$handles     = array();

		foreach ( $scripts->registered as $handle => $script ) {
			$deps = $script->deps;

			if ( in_array( 'formidable', $deps, true ) && ! in_array( self::HANDLE, $deps, true ) && ! in_array( $handle, $skip, true ) ) {
				$handles[] = $handle;
			}
		}

		return $handles;
	}
}
