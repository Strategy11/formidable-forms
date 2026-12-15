<?php
if ( ! defined( 'ABSPATH' ) ) {
	die( 'You are not allowed to call this page directly.' );
}

class FrmStyle {

	/**
	 * The meta name of default template style.
	 *
	 * @since 6.14
	 *
	 * @var string
	 */
	private $default_template_style_meta_name = 'frm_style_default';

	/**
	 * Unique ID number of the current instance.
	 *
	 * @var int
	 */
	public $number = false;

	/**
	 * The id of the post.
	 *
	 * @var int|string
	 */
	public $id = 0;

	/**
	 * @param int|string $id The id of the stylesheet or 'default'.
	 */
	public function __construct( $id = 0 ) {
		$this->id = $id;
	}

	/**
	 * @return stdClass
	 */
	public function get_new() {
		$this->id = 0;

		$max_slug_value = 2147483647;
		// We want to have at least 2 characters in the slug.
		$min_slug_value = 37;
		$key            = base_convert( random_int( $min_slug_value, $max_slug_value ), 10, 36 );

		$style = array(
			'post_type'    => FrmStylesController::$post_type,
			'ID'           => '',
			'post_title'   => __( 'New Style', 'formidable' ),
			'post_name'    => $key,
			'post_content' => $this->get_defaults(),
			'menu_order'   => '',
			'post_status'  => 'publish',
		);

		return (object) $style;
	}

	/**
	 * @param array $settings
	 *
	 * @return int|WP_Error
	 */
	public function save( $settings ) {
		return FrmDb::save_settings( $settings, 'frm_styles' );
	}

	/**
	 * @param int|string $id The id of the stylesheet or 'default'.
	 *
	 * @return void
	 */
	public function duplicate( $id ) {
		// Duplicating is a pro feature. This is handled in FrmProStyle::duplicate instead.
	}

	/**
	 * Handle save actions in the visual styler edit page.
	 *
	 * @param mixed $id
	 *
	 * @return array<int|WP_Error>
	 */
	public function update( $id = 'default' ) {
		$action_ids = array();
		$style      = $this->get_style_for_update( $id );

		// The nonce is checked by FrmStylesController::save_style.
		// phpcs:ignore WordPress.Security.NonceVerification.Missing
		if ( $style && isset( $_POST['frm_style_setting'] ) ) {
			$new_instance     = (array) $style;
			$css_scope_helper = new FrmCssScopeHelper();

			// Custom CSS is no longer used from the default style, but it is still checked if the Global Setting is missing.
			// Preserve the previous value in case Custom CSS has not been saved as a Global Setting yet.
			$custom_css = $new_instance['post_content']['custom_css'] ?? '';

			// phpcs:ignore WordPress.Security.NonceVerification.Missing
			if ( ! empty( $_POST['frm_style_setting']['post_title'] ) ) {
				// The nonce check happens in FrmStylesController::save_style before this is called.
				// phpcs:ignore WordPress.Security.NonceVerification.Missing
				$new_instance['post_title'] = sanitize_text_field( wp_unslash( $_POST['frm_style_setting']['post_title'] ) );
			}

			$new_instance['post_content']               = isset( $_POST['frm_style_setting']['post_content'] ) ? $this->sanitize_post_content( wp_unslash( $_POST['frm_style_setting']['post_content'] ) ) : ''; // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized, WordPress.Security.NonceVerification.Missing, SlevomatCodingStandard.Files.LineLength.LineTooLong
			$new_instance['post_content']['custom_css'] = $custom_css;
			unset( $custom_css );

			$new_instance['post_type']   = FrmStylesController::$post_type;
			$new_instance['post_status'] = 'publish';

			$new_instance['post_name'] = $this->get_post_name_to_save( $new_instance, (bool) $id );

			if ( ! empty( $new_instance['post_content']['single_style_custom_css'] ) ) {
				$css_scope = 'frm_style_' . $new_instance['post_name'];
				$new_instance['post_content']['single_style_custom_css'] = $css_scope_helper->nest( $new_instance['post_content']['single_style_custom_css'], $css_scope );
			}

			$default_settings = $this->get_defaults();

			foreach ( $default_settings as $setting => $default ) {
				if ( ! isset( $new_instance['post_content'][ $setting ] ) ) {
					$new_instance['post_content'][ $setting ] = $default;
				}

				if ( $this->is_color( $setting ) ) {
					$color_val = $new_instance['post_content'][ $setting ];

					if ( $color_val !== '' && str_contains( $color_val, 'rgb' ) ) {
						// Maybe sanitize if invalid rgba value is entered.
						$this->maybe_sanitize_rgba_value( $color_val );
					}
					$new_instance['post_content'][ $setting ] = str_replace( '#', '', $color_val );
				} elseif ( in_array( $setting, array( 'submit_style', 'important_style', 'auto_width' ), true ) && ! isset( $new_instance['post_content'][ $setting ] ) ) {
					$new_instance['post_content'][ $setting ] = 0;
				} elseif ( $setting === 'font' ) {
					$new_instance['post_content'][ $setting ] = $this->force_balanced_quotation( $new_instance['post_content'][ $setting ] );
				}
			}

			$new_instance['post_content'] = FrmStylesHelper::update_base_font_size( $new_instance['post_content'], $this->get_defaults() );
			$action_ids[]                 = $this->save( $new_instance );
		}//end if

		$this->save_settings();

		return $action_ids;
	}

	/**
	 * @param int|string $id The submitted style ID, or an empty value for a new style.
	 *
	 * @return stdClass|WP_Post|null
	 */
	private function get_style_for_update( $id ) {
		if ( ! $id ) {
			return $this->get_new();
		}

		if ( ! preg_match( '/^[0-9]+$/D', (string) $id ) || (int) $id < 1 ) {
			return null;
		}

		$this->id = (int) $id;
		$post     = get_post( $this->id );

		if ( ! $post || FrmStylesController::$post_type !== $post->post_type || 'publish' !== $post->post_status ) {
			return null;
		}

		$post->post_content = FrmAppHelper::maybe_json_decode( $post->post_content );
		return $post;
	}

	/**
	 * Get the slug to save, which doubles as the CSS class for the style.
	 *
	 * A new style takes its slug from the title. An existing style keeps the slug it has unless
	 * the CSS class was renamed in the visual styler. Either way uniqueness is resolved up front,
	 * because WordPress appends -2, -3, and so on to a duplicate slug, and the CSS scope that gets
	 * nested into the custom CSS has to match the slug that actually gets stored.
	 *
	 * @since 7.0
	 *
	 * @param array $new_instance The style being saved.
	 * @param bool  $is_existing  False for a new style, including a duplicate.
	 *
	 * @return string
	 */
	private function get_post_name_to_save( $new_instance, $is_existing ) {
		if ( $is_existing ) {
			// The nonce check happens in FrmStylesController::save_style before this is called.
			// phpcs:ignore WordPress.Security.NonceVerification.Missing
			if ( ! isset( $_POST['frm_style_setting']['post_name'] ) ) {
				return $new_instance['post_name'];
			}

			// phpcs:ignore WordPress.Security.NonceVerification.Missing
			$renamed = sanitize_title( wp_unslash( $_POST['frm_style_setting']['post_name'] ) );

			if ( ! $renamed || $renamed === $new_instance['post_name'] ) {
				return $new_instance['post_name'];
			}

			return wp_unique_post_slug( $renamed, $this->id, $new_instance['post_status'], $new_instance['post_type'], 0 );
		}

		$slug = sanitize_title( $new_instance['post_title'] );

		return wp_unique_post_slug( $slug, 0, $new_instance['post_status'], $new_instance['post_type'], 0 );
	}

	/**
	 * Sanitize custom color values and convert it to valid one filling missing values.
	 *
	 * @since 5.3.2
	 *
	 * @param string $color_val The color value, by reference.
	 *
	 * @return void
	 */
	private function maybe_sanitize_rgba_value( &$color_val ) { // phpcs:ignore SlevomatCodingStandard.Complexity.Cognitive.ComplexityTooHigh
		if ( preg_match( '/(rgb|rgba)\(/', $color_val ) !== 1 ) {
			return;
		}

		// Preserve valid percentage, fractional and space-separated RGB syntax.
		// The parser accepts out-of-range channels, so legacy comma syntax still needs the repair below.
		$modern_syntax = str_contains( $color_val, '%' ) || str_contains( $color_val, '/' ) || ! str_contains( $color_val, ',' ) || preg_match( '/\.\d+\s*,/', $color_val );

		if ( $modern_syntax && FrmStylesHelper::is_valid_color( $color_val ) ) {
			return;
		}

		$color_val = trim( $color_val );
		// Remove leading braces so (rgba(1,1,1,1) doesn't cause inconsistent braces.
		$color_val = ltrim( $color_val, '(' );
		$patterns  = array( '/rgba\((\s*\d+\s*,){3}[[0-1]\.]+\)/', '/rgb\((\s*\d+\s*,){2}\s*[\d]+\)/' );

		foreach ( $patterns as $pattern ) {
			if ( preg_match( $pattern, $color_val ) === 1 ) {
				return;
			}
		}

		// Remove all leading ')' braces, then add one back. This way there's always a single brace.
		$color_val  = rtrim( $color_val, ')' );
		$color_val .= ')';

		$color_rgba = substr( $color_val, (int) strpos( $color_val, '(' ) + 1, strlen( $color_val ) - (int) strpos( $color_val, '(' ) - 2 );
		// Remove any excessive braces from the rgba like rgba((.
		$color_rgba            = trim( $color_rgba, '()' );
		$length_of_color_codes = (int) strpos( $color_val, '(' );
		$new_color_values      = array();

		// replace empty values by 0 or 1 (if alpha position).
		foreach ( explode( ',', $color_rgba ) as $index => $value ) {
			$new_value             = null;
			$value_is_empty_string = '' === trim( $value ) || '' === $value;

			if ( 3 === $length_of_color_codes || $index !== $length_of_color_codes - 1 ) {
				// Insert a value for r, g, or b.
				if ( $value < 0 ) {
					$new_value = 0;
				} elseif ( $value > 255 ) {
					$new_value = 255;
				} elseif ( $value_is_empty_string ) {
					$new_value = 0;
				} else {
					$new_value = absint( $value );
				}
			} else { // phpcs:ignore Universal.ControlStructures.DisallowLonelyIf.Found
				// Insert a value for alpha.
				if ( $value_is_empty_string ) {
					$new_value = 4 === $length_of_color_codes ? 1 : 0;
				} elseif ( $value > 1 || $value < 0 ) {
					$new_value = 1;
				} else {
					$new_value = (float) $value;
				}
			}//end if

			$new_color_values[] = $new_value;
		}//end foreach

		// add more 0s and 1 (if alpha position) if needed.
		$missing_values = $length_of_color_codes - count( $new_color_values );

		if ( $missing_values > 1 ) {
			$insert_values = array_fill( 0, $missing_values - 1, 0 );
			$last_value    = 4 === $length_of_color_codes ? 1 : 0;
			array_push( $insert_values, $last_value );
		} elseif ( $missing_values === 1 ) {
			$insert_values = 4 === $length_of_color_codes ? array( 1 ) : array( 0 );
		}

		if ( ! empty( $insert_values ) ) {
			$new_color_values = array_merge( $new_color_values, $insert_values );
		}

		$new_color = implode( ',', $new_color_values );
		$prefix    = substr( $color_val, 0, (int) strpos( $color_val, '(' ) + 1 );
		// Limit the number of opening braces after rgb/rgba. There should only be one.
		$prefix    = rtrim( $prefix, '(' ) . '(';
		$new_color = $prefix . $new_color . ')';
		$color_val = $new_color;
	}

	/**
	 * @since 5.0.13
	 *
	 * @param array $settings
	 *
	 * @return array
	 */
	public function sanitize_post_content( $settings ) {
		$defaults           = $this->get_defaults();
		$valid_keys         = array_keys( $defaults );
		$sanitized_settings = array();

		foreach ( $valid_keys as $key ) {
			$sanitized_settings[ $key ] = isset( $settings[ $key ] ) ? sanitize_textarea_field( $settings[ $key ] ) : $defaults[ $key ];

			if ( 'custom_css' !== $key && 'single_style_custom_css' !== $key ) {
				$sanitized_settings[ $key ] = $this->strip_invalid_characters( $sanitized_settings[ $key ] );
			}
		}

		return $sanitized_settings;
	}

	/**
	 * Remove any characters that should not be used in CSS.
	 *
	 * @since 6.2.3
	 *
	 * @param string $setting
	 *
	 * @return string
	 */
	private function strip_invalid_characters( $setting ) {
		$characters_to_remove = array( '{', '}', ';', '[', ']' );

		// RGB is handled instead in self::maybe_sanitize_rgba_value.
		if ( ! str_starts_with( $setting, 'rgb' ) ) {
			$setting = $this->maybe_fix_braces( $setting, $characters_to_remove );
		}

		return str_replace( $characters_to_remove, '', $setting );
	}

	/**
	 * @since 6.2.3
	 *
	 * @param string $setting
	 * @param array  $characters_to_remove
	 *
	 * @return string
	 */
	private function maybe_fix_braces( $setting, &$characters_to_remove ) {
		$number_of_opening_braces = substr_count( $setting, '(' );
		$number_of_closing_braces = substr_count( $setting, ')' );

		if ( $number_of_opening_braces === $number_of_closing_braces ) {
			return $this->trim_braces( $setting );
		}

		if ( $this->should_remove_every_brace( $setting ) ) {
			// Add to $characters_to_remove to remove when str_replace is called.
			array_push( $characters_to_remove, '(', ')' );
			return $setting;
		}

		return $this->trim_braces( $setting );
	}

	/**
	 * @since 6.2.3
	 *
	 * @param string $input
	 *
	 * @return string
	 */
	private function trim_braces( $input ) {
		$output = $input;

		// Remove any ( from the start of the string as no CSS values expect at the first character.
		if ( $output && in_array( $output[0], array( '(', ')' ), true ) ) {
			$output = ltrim( $output, '()' );
		}

		// Remove extra braces from the end.
		if ( in_array( substr( $output, -1 ), array( '(', ')' ), true ) ) {
			$output = rtrim( $output, '()' );

			if ( str_contains( $output, '(' ) ) {
				$output .= ')';
			}
		}

		return $output;
	}

	/**
	 * @since 6.2.3
	 *
	 * @param string $setting
	 *
	 * @return bool
	 */
	private function should_remove_every_brace( $setting ) {
		if ( str_starts_with( trim( $setting, '()' ), 'calc' ) ) {
			// Support calc() sizes. We do not want to remove all braces when calc is used.
			return false;
		}

		// Matches hex values but also checks for unexpected ( and ).
		$looks_like_a_hex_value = preg_match( '/^(?:\()?(?!#?[a-fA-F0-9]*[^\(#\)\da-fA-F])[a-fA-F0-9\(\)]*(?:\))?$/', $setting );

		if ( $looks_like_a_hex_value ) {
			return true;
		}

		// Matches size values but also checks for unexpected ( and ).
		// This is case insensitive so it will catch PX, PT, etc, as well.
		$looks_like_a_size = preg_match( '/\(?[+-]?\d*\.?\d+(?:px|%|em|rem|ex|pt|pc|mm|cm|in)\)?/i', $setting );
		return (bool) $looks_like_a_size;
	}

	/**
	 * @since 3.01.01
	 *
	 * @param string $setting
	 *
	 * @return bool
	 */
	private function is_color( $setting ) {
		if ( str_contains( $setting, 'color' ) ) {
			return true;
		}

		return in_array( $setting, array( 'error_bg', 'error_border', 'error_text' ), true );
	}

	/**
	 * @since 3.01.01
	 *
	 * @return array
	 */
	public function get_color_settings() {
		$settings = array_keys( $this->get_defaults() );
		return array_filter( $settings, array( $this, 'is_color' ) );
	}

	/**
	 * Create static CSS file and update the CSS transient alternative.
	 *
	 * @return void
	 */
	public function save_settings() {
		$filename = FrmAppHelper::plugin_path() . '/css/custom_theme.css.php';
		$version  = self::get_next_css_version();

		if ( ! is_file( $filename ) ) {
			update_option( 'frm_last_style_update', $version );
			return;
		}

		$this->clear_cache();

		$css         = FrmStyleCssCache::compile( $this );
		$create_file = new FrmCreateFile( self::get_create_style_file_args() );
		$create_file->create_file( $css );

		update_option( 'frm_saved_css_hash', hash( 'sha256', $css ), false );
		set_transient( 'frmpro_css', $css, MONTH_IN_SECONDS );

		// Update the version last, so a request for the new version can only get the new CSS.
		update_option( 'frm_last_style_update', $version );
	}

	/**
	 * Get a new version for the saved CSS. It is in the stylesheet URL, so it must change on every save
	 * or a browser can keep its cached copy. A save in the same second as the last one moves it one past.
	 *
	 * @since 7.2
	 *
	 * @return string
	 */
	private static function get_next_css_version() {
		$version      = gmdate( 'YmdHis' );
		$last_version = (int) get_option( 'frm_last_style_update' );

		return $last_version >= (int) $version ? (string) ( $last_version + 1 ) : $version;
	}

	/**
	 * @since 6.32
	 *
	 * @return array
	 */
	private static function get_create_style_file_args() {
		$add_css_to_uploads_dir = self::add_css_to_uploads_dir();
		$create_file_args       = array(
			'file_name'     => FrmStylesController::get_file_name(),
			'new_file_path' => self::get_generated_css_file_path( $add_css_to_uploads_dir ),
		);

		if ( $add_css_to_uploads_dir ) {
			$create_file_args['folder_name'] = 'formidable/css';
		}

		return $create_file_args;
	}

	/**
	 * @since 6.32
	 *
	 * @param bool $add_css_to_uploads_dir
	 *
	 * @return string
	 */
	public static function get_generated_css_file_path( $add_css_to_uploads_dir ) {
		if ( $add_css_to_uploads_dir ) {
			return self::target_css_uploads_dir();
		}
		return self::target_css_plugin_dir();
	}

	/**
	 * Returns true if generated css file should be saved in the uploads directory.
	 *
	 * @since 6.32
	 *
	 * @return bool
	 */
	public static function add_css_to_uploads_dir() {
		/**
		 * @since 6.32
		 *
		 * @param bool $add_css_to_uploads_dir
		 */
		return apply_filters( 'frm_add_css_to_uploads_dir', ! wp_is_file_mod_allowed( 'frm_save_css_to_plugin_folder' ) );
	}

	/**
	 * @since 6.32
	 *
	 * @return string
	 */
	private static function target_css_uploads_dir() {
		return wp_upload_dir()['basedir'] . '/formidable/css';
	}

	/**
	 * @since 6.32
	 *
	 * @return string
	 */
	private static function target_css_plugin_dir() {
		return FrmAppHelper::plugin_path() . '/css';
	}

	/**
	 * @return void
	 */
	private function clear_cache() {
		$default_post_atts = array(
			'post_type'   => FrmStylesController::$post_type,
			'post_status' => 'publish',
			'numberposts' => 99,
			'orderby'     => 'title',
			'order'       => 'ASC',
			'fields'      => 'ids',
		);

		FrmDb::delete_cache_and_transient( json_encode( $default_post_atts ), 'frm_styles' );
		FrmDb::cache_delete_group( 'frm_styles' );
		FrmDb::delete_cache_and_transient( 'frmpro_css' );
	}

	/**
	 * Delete a style by its post ID.
	 *
	 * @param int|string $id The id of the style to delete. REST and MCP callers pass it as a string.
	 *
	 * @return false|WP_Post|null
	 */
	public function destroy( $id ) {
		$default_style = $this->get_default_style();

		// The ID arrives as a string from REST and MCP callers, so it is compared
		// as an int. A site with no default style set has nothing to protect.
		if ( $default_style && (int) $id === $default_style->ID ) {
			return false;
		}

		return wp_delete_post( $id );
	}

	/**
	 * @return stdClass|WP_Post|null Null when the style does not exist, or when no default style is set.
	 */
	public function get_one() {
		if ( 'default' === $this->id ) {
			$style = $this->get_default_style();

			$this->id = $style ? $style->ID : 0;

			return $style;
		}

		$style = get_post( $this->id );

		if ( ! $style ) {
			return $style;
		}

		$style->post_content = FrmAppHelper::maybe_json_decode( $style->post_content );

		$default_values = $this->get_defaults();

		// Fill default values
		$style->post_content = $this->override_defaults( $style->post_content );
		$style->post_content = wp_parse_args( $style->post_content, $default_values );

		return $style;
	}

	/**
	 * @param string $orderby
	 * @param string $order
	 * @param int    $limit
	 *
	 * @return array
	 */
	public function get_all( $orderby = 'title', $order = 'ASC', $limit = 99 ) {
		// Only scalar IDs may go in frm_styles; Object Cache Pro's prefetch can't handle cached objects.
		$post_atts = array(
			'post_type'   => FrmStylesController::$post_type,
			'post_status' => 'publish',
			'numberposts' => $limit,
			'orderby'     => $orderby,
			'order'       => $order,
			'fields'      => 'ids',
		);

		$style_ids = FrmDb::check_cache( json_encode( $post_atts ), 'frm_styles', $post_atts, 'get_posts' );

		if ( ! $style_ids ) {
			global $wpdb;
			// Make sure there wasn't a conflict with the query
			$query     = $wpdb->prepare( 'SELECT ID FROM ' . $wpdb->posts . ' WHERE post_type=%s AND post_status=%s ORDER BY post_title ASC LIMIT 99', FrmStylesController::$post_type, 'publish' ); // phpcs:ignore SlevomatCodingStandard.Files.LineLength.LineTooLong
			$style_ids = FrmDb::check_cache( 'frm_backup_style_check', 'frm_styles', $query, 'get_col' );

			if ( ! $style_ids ) {
				// Create a new style if there are none
				$new             = $this->get_new();
				$new->post_title = __( 'Formidable Style', 'formidable' );
				$new->post_name  = $new->post_title;
				$new->menu_order = 1;
				$new             = $this->save( (array) $new );
				$this->update( 'default' );

				$style_ids = $new && ! is_wp_error( $new ) ? array( $new ) : array();
			}
		}

		// Hydrate by ID, not a second get_posts() call: a pre_get_posts filter that emptied the query above would empty this too.
		$temp_styles = array();

		_prime_post_caches( $style_ids, false, false );

		foreach ( $style_ids as $style_id ) {
			$style = get_post( $style_id );

			if ( $style ) {
				$temp_styles[ $style_id ] = $style;
			}
		}

		if ( ! $temp_styles ) {
			// Every cached ID is stale; drop the group so the next call re-queries.
			FrmDb::cache_delete_group( 'frm_styles' );
			return array();
		}

		$default_values = $this->get_defaults();
		$default_style  = false;
		$styles         = array();

		foreach ( $temp_styles as $style_id => $style ) {
			$this->id = $style->ID;

			if ( $style->menu_order ) {
				if ( $default_style ) {
					// Only return one default
					$style->menu_order = 0;
				} else {
					// Check for a default style
					$default_style = $style->ID;
				}
			}

			$style->post_content = FrmAppHelper::maybe_json_decode( $style->post_content );

			// Fill default values
			$style->post_content = $this->override_defaults( $style->post_content );
			$style->post_content = wp_parse_args( $style->post_content, $default_values );

			$styles[ $style_id ] = $style;
		}//end foreach

		if ( ! $default_style ) {
			$styles[ array_key_first( $styles ) ]->menu_order = 1;
		}

		return $styles;
	}

	/**
	 * @param array|null $styles
	 *
	 * @return object|null
	 */
	public function get_default_style( $styles = null ) {
		if ( ! isset( $styles ) ) {
			$styles = $this->get_all( 'menu_order', 'DESC', 1 );
		}

		foreach ( $styles as $style ) {
			if ( $style->menu_order ) {
				return $style;
			}
		}

		return null;
	}

	/**
	 * @param mixed $settings
	 *
	 * @return mixed
	 */
	public function override_defaults( $settings ) {
		if ( ! is_array( $settings ) ) {
			return $settings;
		}

		$settings['line_height'] = ! isset( $settings['field_height'] ) || $settings['field_height'] == '' || $settings['field_height'] === 'auto' ? 'normal' : $settings['field_height']; // phpcs:ignore Universal.Operators.StrictComparisons, SlevomatCodingStandard.Files.LineLength.LineTooLong

		if ( ! isset( $settings['form_desc_size'] ) && isset( $settings['description_font_size'] ) ) {
			$settings['form_desc_size']  = $settings['description_font_size'];
			$settings['form_desc_color'] = $settings['description_color'];
			$settings['title_color']     = $settings['label_color'];
		}

		if ( ! isset( $settings['section_color'] ) && isset( $settings['label_color'] ) ) {
			$settings['section_color']        = $settings['label_color'];
			$settings['section_border_color'] = $settings['border_color'];
		}

		if ( ! isset( $settings['submit_hover_bg_color'] ) && isset( $settings['submit_bg_color'] ) ) {
			$settings['submit_hover_bg_color'] = $settings['submit_bg_color'];
		}

		if ( ! isset( $settings['submit_hover_color'] ) && isset( $settings['submit_text_color'] ) ) {
			$settings['submit_hover_color'] = $settings['submit_text_color'];
		}

		if ( ! isset( $settings['submit_hover_border_color'] ) && isset( $settings['submit_border_color'] ) ) {
			$settings['submit_hover_border_color'] = $settings['submit_border_color'];
		}

		if ( ! isset( $settings['submit_active_bg_color'] ) && isset( $settings['submit_bg_color'] ) ) {
			$settings['submit_active_bg_color'] = $settings['submit_bg_color'];
		}

		if ( ! isset( $settings['submit_active_color'] ) && isset( $settings['submit_text_color'] ) ) {
			$settings['submit_active_color'] = $settings['submit_text_color'];
		}

		if ( ! isset( $settings['submit_active_border_color'] ) && isset( $settings['submit_border_color'] ) ) {
			$settings['submit_active_border_color'] = $settings['submit_border_color'];
		}

		return apply_filters( 'frm_override_default_styles', $settings );
	}

	/**
	 * @return array
	 */
	public function get_defaults() {
		$defaults = array(
			'theme_css'                  => 'ui-lightness',
			'theme_name'                 => 'UI Lightness',

			'center_form'                => '',
			'form_width'                 => '100%',
			'form_align'                 => 'left',
			'direction'                  => is_rtl() ? 'rtl' : 'ltr',
			'fieldset'                   => '0px',
			'fieldset_color'             => '000000',
			'fieldset_padding'           => '0px 0px 15px 0px',
			'fieldset_bg_color'          => '',

			'title_size'                 => '40px',
			'title_color'                => '444444',
			'title_margin_top'           => '10px',
			'title_margin_bottom'        => '60px',
			'form_desc_size'             => '14px',
			'form_desc_color'            => '98A2B3',
			'form_desc_margin_top'       => '10px',
			'form_desc_margin_bottom'    => '25px',
			'form_desc_padding'          => '0px',

			'font'                       => '',
			'font_size'                  => '15px',
			'label_color'                => '344054',
			'weight'                     => 'normal',
			'position'                   => 'none',
			'align'                      => 'left',
			'width'                      => '150px',
			'required_color'             => 'F04438',
			'required_weight'            => 'bold',
			'label_padding'              => '0px 0px 5px 0px',

			'description_font_size'      => '12px',
			'description_color'          => '667085',
			'description_weight'         => 'normal',
			'description_style'          => 'normal',
			'description_align'          => 'left',
			'description_margin'         => '0px',

			'field_font_size'            => '14px',
			'field_height'               => '36px',
			'line_height'                => 'normal',
			'field_width'                => '100%',
			'auto_width'                 => false,
			'field_pad'                  => '8px 12px',
			'field_margin'               => '20px',
			'field_weight'               => 'normal',
			'text_color'                 => '1D2939',
			// 'border_color_hv'   => 'cccccc',
			'border_color'               => '898D92',
			'field_border_width'         => '1px',
			'field_border_style'         => 'solid',

			'bg_color'                   => 'ffffff',
			// 'bg_color_hv'       => 'ffffff',
			'remove_box_shadow'          => '',
			'bg_color_active'            => 'ffffff',
			'border_color_active'        => '4199FD',
			'remove_box_shadow_active'   => '',
			'text_color_error'           => '444444',
			'bg_color_error'             => 'ffffff',
			'border_color_error'         => 'F04438',
			'border_width_error'         => '1px',
			'border_style_error'         => 'solid',
			'bg_color_disabled'          => 'F9FAFB',
			'border_color_disabled'      => 'D0D5DD',
			'text_color_disabled'        => '667085',

			'radio_align'                => 'block',
			'check_align'                => 'block',
			'check_font_size'            => '14px',
			'check_label_color'          => '1D2939',
			'check_weight'               => 'normal',

			'section_font_size'          => '18px',
			'section_color'              => '344054',
			'section_weight'             => 'bold',
			'section_pad'                => '32px 0px 3px 0px',
			'section_mar_top'            => '30px',
			'section_mar_bottom'         => '30px',
			'section_bg_color'           => '',
			'section_border_color'       => 'EAECF0',
			'section_border_width'       => '1px',
			'section_border_style'       => 'solid',
			'section_border_loc'         => '-top',
			'collapse_icon'              => '6',
			'collapse_pos'               => 'after',
			'repeat_icon'                => '1',
			'repeat_icon_color'          => 'ffffff',

			'submit_style'               => false,
			'submit_font_size'           => '14px',
			'submit_width'               => 'auto',
			'submit_height'              => 'auto',
			'submit_bg_color'            => '3173BE',
			'submit_border_color'        => '3173BE',
			'submit_border_width'        => '1px',
			'submit_text_color'          => 'ffffff',
			'submit_weight'              => 'normal',
			'submit_border_radius'       => '8px',
			'submit_bg_img'              => '',
			'submit_margin'              => '10px',
			'submit_padding'             => '8px 16px',
			'submit_shadow_color'        => 'eeeeee',
			'submit_hover_bg_color'      => '2A63A4',
			'submit_hover_color'         => 'ffffff',
			'submit_hover_border_color'  => '2A63A4',
			'submit_active_bg_color'     => '2A63A4',
			'submit_active_color'        => 'ffffff',
			'submit_active_border_color' => '2A63A4',

			'border_radius'              => '8px',
			'error_bg'                   => 'FEE4E2',
			'error_border'               => 'F5B8AA',
			'error_text'                 => 'B4332A',
			'error_font_size'            => '14px',

			'success_bg_color'           => 'DFF0D8',
			'success_border_color'       => 'D6E9C6',
			'success_text_color'         => '468847',
			'success_font_size'          => '14px',

			'important_style'            => false,

			'progress_bg_color'          => 'EAECF0',
			'progress_color'             => '1D2939',
			'progress_active_bg_color'   => '4199FD',
			'progress_active_color'      => 'ffffff',
			'progress_border_color'      => 'EAECF0',
			'progress_border_size'       => '1px',
			'progress_size'              => '30px',
			'custom_css'                 => '',
			'use_base_font_size'         => false,
			'base_font_size'             => '15px',
			'field_shape_type'           => 'rounded-corner',

			'enable_style_custom_css'    => false,
			'single_style_custom_css'    => '',
		);

		return apply_filters( 'frm_default_style_settings', $defaults );
	}

	/**
	 * Get a name attribute value for a style setting input.
	 *
	 * @param string $field_name
	 * @param string $post_field
	 *
	 * @return string
	 */
	public function get_field_name( $field_name, $post_field = 'post_content' ) {
		return 'frm_style_setting' . ( $post_field ? '[' . $post_field . ']' : '' ) . '[' . $field_name . ']';
	}

	/**
	 * @return array
	 */
	public static function get_bold_options() {
		return array(
			100      => __( 'Thin', 'formidable' ),
			200      => __( 'Extra Light', 'formidable' ),
			300      => __( 'Light', 'formidable' ),
			'normal' => __( 'Regular', 'formidable' ),
			500      => __( 'Medium', 'formidable' ),
			600      => __( 'Semi Bold', 'formidable' ),
			'bold'   => __( 'Bold', 'formidable' ),
			800      => __( 'Extra Bold', 'formidable' ),
			900      => __( 'Black', 'formidable' ),
		);
	}

	/**
	 * Don't let imbalanced font families ruin the whole stylesheet.
	 *
	 * @param string $value
	 *
	 * @return string
	 */
	public function force_balanced_quotation( $value ) {
		$balanced_characters = array( '"', "'" );

		foreach ( $balanced_characters as $char ) {
			$char_count  = substr_count( $value, $char );
			$is_balanced = $char_count % 2 === 0;

			if ( $is_balanced ) {
				continue;
			}

			if ( $value && $char === $value[ strlen( $value ) - 1 ] ) {
				$value = $char . $value;
			} else {
				$value .= $char;
			}
		}

		return $value;
	}

	/**
	 * Get the default template style
	 *
	 * @since 6.14
	 *
	 * @param int|string $style_id The post type "frm_styles" ID.
	 *
	 * @return string The json encoded template data
	 */
	public function get_default_template_style( $style_id ) {
		$default_template = get_post_meta( (int) $style_id, $this->default_template_style_meta_name, true );

		if ( ! $default_template ) {
			return FrmAppHelper::prepare_and_encode( $this->get_defaults() );
		}

		return $default_template;
	}
}
