<?php
if ( ! defined( 'ABSPATH' ) ) {
	die( 'You are not allowed to call this page directly.' );
}

class FrmStyleCssCache {

	/**
	 * Refill only the ordinary stylesheet and only with bytes from the last style save.
	 *
	 * When the compiled CSS does not match the saved hash, it is still returned so the
	 * request can output it without compiling the stylesheet a second time.
	 *
	 * @return false|string False when nothing was compiled.
	 */
	public static function maybe_refill() {
		if ( 'GET' !== FrmAppHelper::get_server_value( 'REQUEST_METHOD' ) || FrmStylesHelper::previewing_style() || array_diff( array_keys( $_GET ), array( 'action', 'ver' ) ) ) {
			return false;
		}

		$hash = get_option( 'frm_saved_css_hash' );

		if ( ! $hash ) {
			return false;
		}

		$css = self::compile( new FrmStyle() );

		if ( hash( 'sha256', $css ) === $hash ) {
			set_transient( 'frmpro_css', $css, MONTH_IN_SECONDS );
		}

		return $css;
	}

	/**
	 * Compile in the site locale. The saved hash covers the translated header, so CSS compiled
	 * for an admin with another locale would never match the CSS compiled for a site visitor.
	 *
	 * @param FrmStyle $frm_style
	 *
	 * @return string
	 */
	public static function compile( $frm_style ) {
		$switched_locale = switch_to_locale( get_locale() );
		$css             = '/* ' . __( 'WARNING: Any changes made to this file will be lost when your Formidable settings are updated', 'formidable' ) . ' */' . "\n";
		$saving          = true;
		// Read by custom_theme.css.php.
		$saved_styles_only = true;
		$merge_style_rules = true;

		ob_start();
		include FrmAppHelper::plugin_path() . '/css/custom_theme.css.php';
		$css .= preg_replace( '/\/\*(.|\s)*?\*\//', '', str_replace( array( "\r\n", "\r", "\n", "\t", '    ' ), '', ob_get_clean() ) );

		if ( $switched_locale ) {
			restore_previous_locale();
		}

		return FrmStylesController::replace_relative_url( $css );
	}
}
