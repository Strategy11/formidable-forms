<?php

/**
 * @group styles
 *
 * @covers FrmStyle
 */
#[\PHPUnit\Framework\Attributes\Group( 'styles' )]
#[\PHPUnit\Framework\Attributes\CoversClass( FrmStyle::class )]
class test_FrmStyle extends FrmUnitTest {

	public function test_maybe_sanitize_rgba_value() {
		$frm_style            = new FrmStyle();
		$invalid_color_values = array(
			'rgba(45, 45, 45,'       => 'rgba(45,45,45,1)',
			'rgba(, , ,1)'           => 'rgba(0,0,0,1)',
			'rgba(45,45'             => 'rgba(45,45,0,1)',
			'rgba(355,,,0.5)'        => 'rgba(255,0,0,0.5)',
			'rgba(255,0,0,11)'       => 'rgba(255,0,0,1)',
			'rgba(99,99,99,1)'       => 'rgba(99,99,99,1)',
			'rgb(45, ,45)'           => 'rgb(45,0,45)',
			'rgb( , , )'             => 'rgb(0,0,0)',
			'rgb(300,0,-1)'          => 'rgb(255,0,0)',
			'rgb('                   => 'rgb(0,0,0)',
			'rgb(255,255,255)'       => 'rgb(255,255,255)',
			'(rgba(0,0,0,1)'         => 'rgba(0,0,0,1)',
			'((rgba(0,0,0,1)'        => 'rgba(0,0,0,1)',
			'(rgb(0,0,0)'            => 'rgb(0,0,0)',
			'rgba(0,0,0,1))'         => 'rgba(0,0,0,1)',
			' rgba(0,0,0,1)'         => 'rgba(0,0,0,1)',
			' (rgb(0,0,0)'           => 'rgb(0,0,0)',
			'rgba((0,0,0,1)'         => 'rgba(0,0,0,1)',
			'rgb(100% 50% 0% / 50%)' => 'rgb(100% 50% 0% / 50%)',
			'rgb(1.5, 2.5, 3.5)'     => 'rgb(1.5, 2.5, 3.5)',
		);

		foreach ( $invalid_color_values as $color_val => $expected_color_val ) {
			$this->run_private_method( array( $frm_style, 'maybe_sanitize_rgba_value' ), array( &$color_val ) );
			$this->assertSame( $expected_color_val, $color_val );
		}
	}

	public function test_save_color_formats() {
		$frm_style                  = new FrmStyle();
		$values                     = array(
			'fieldset_bg_color'   => 'hsla(30, 100%, 50%, 0.25)',
			'border_color_active' => 'hsl(210.5, 75.25%, 40.5%)',
			'submit_bg_color'     => 'rgb(65, 153, 253)',
			'label_color'         => 'rgba(65,153,253,0.502)',
			'text_color'          => 'rgb(100% 50% 0% / 50%)',
		);
		$style_id                   = $frm_style->save( (array) $frm_style->get_new() );
		$_POST['frm_style_setting'] = array(
			'post_title'   => 'Color formats regression',
			'post_content' => $values,
		);
		$ids                        = $frm_style->update( $style_id );
		unset( $_POST['frm_style_setting'] );
		$this->assertCount( 1, $ids );
		$this->assertIsInt( $ids[0] );
		$saved  = ( new FrmStyle( $ids[0] ) )->get_one();
		$output = FrmStylesHelper::get_settings_for_output( $saved );

		foreach ( $values as $key => $color ) {
			$this->assertSame( $color, $saved->post_content[ $key ], $key );
			$this->assertSame( $color, $output[ $key ], $key );
		}
	}

	public function test_sanitize_post_content() {
		$post_content           = array(
			'bg_color'             => '000',
			'font_size'            => '14px',
			'title_margin_bottom'  => '60px}',
			'field_height'         => ';12px',
			'field_width'          => '{10px',
			'width'                => 'calc(100% / 3)',
			'section_color'        => 'rgba(255,255,255,1)',
			'submit_border_color'  => 'ffffff',
			'submit_active_color'  => 'rgb(255,255,255)',
			'progress_bg_color'    => '000(',
			'success_bg_color'     => ')fff',
			'section_border_width' => '[12px',
			'section_font_size'    => '16px]',
			'unsupported_key'      => 'fff',
			'custom_css'           => '.my-class { color: red; }',
		);
		$frm_style              = new FrmStyle();
		$sanitized_post_content = $frm_style->sanitize_post_content( $post_content );

		$this->assertIsArray( $sanitized_post_content );
		$this->assertSame( '000', $sanitized_post_content['bg_color'] );
		$this->assertSame( '14px', $sanitized_post_content['font_size'] );
		$this->assertSame( '60px', $sanitized_post_content['title_margin_bottom'] );
		$this->assertSame( '12px', $sanitized_post_content['field_height'] );
		$this->assertSame( '10px', $sanitized_post_content['field_width'] );
		$this->assertSame( 'calc(100% / 3)', $sanitized_post_content['width'] );
		$this->assertSame( 'rgba(255,255,255,1)', $sanitized_post_content['section_color'] );
		$this->assertSame( 'ffffff', $sanitized_post_content['submit_border_color'] );
		$this->assertSame( 'rgb(255,255,255)', $sanitized_post_content['submit_active_color'] );
		$this->assertSame( '000', $sanitized_post_content['progress_bg_color'] );
		$this->assertSame( 'fff', $sanitized_post_content['success_bg_color'] );
		$this->assertSame( '12px', $sanitized_post_content['section_border_width'] );
		$this->assertSame( '16px', $sanitized_post_content['section_font_size'] );
		$this->assertSame( '.my-class { color: red; }', $sanitized_post_content['custom_css'] );
		$this->assertArrayNotHasKey( 'unsupported_key', $sanitized_post_content );
	}

	public function test_strip_invalid_characters() {
		// Make sure that braces don't get added to sizes but removed instead.
		$this->assertSame( '12px', $this->strip_invalid_characters( '12px(' ) );
		$this->assertSame( '2rem', $this->strip_invalid_characters( ')2rem' ) );
		$this->assertSame( '10pt', $this->strip_invalid_characters( '(10pt' ) );
		$this->assertSame( '100%', $this->strip_invalid_characters( '100%)' ) );
		$this->assertSame( '14px', $this->strip_invalid_characters( '(14px)' ) );
		$this->assertSame( '20PX', $this->strip_invalid_characters( ')20PX' ), 'strip_invalid_characters should be case insensitive' );

		// Test CSS vars.
		$this->assertSame( 'var(--grey)', $this->strip_invalid_characters( '(var(--grey)' ) );
		$this->assertSame( 'var(--white)', $this->strip_invalid_characters( '(var(--white)))' ) );

		// Test some calc() rules with extra braces.
		$this->assertSame( 'calc(50%/3)', $this->strip_invalid_characters( '(calc(50%/3)' ) );
		$this->assertSame( 'calc(10%*5)', $this->strip_invalid_characters( ')calc(10%*5)' ) );

		// Test some things that should not change.
		$this->assertSame( 'fff', $this->strip_invalid_characters( 'fff' ) );
		$this->assertSame( '12px', $this->strip_invalid_characters( '12px' ) );
		$this->assertSame( 'rgb(0,0,0)', $this->strip_invalid_characters( 'rgb(0,0,0)' ) );
		$this->assertSame( 'calc(100%/6)', $this->strip_invalid_characters( 'calc(100%/6)' ) );
	}

	/**
	 * @param string $input
	 */
	private function strip_invalid_characters( $input ) {
		$frm_style = new FrmStyle();
		return $this->run_private_method( array( $frm_style, 'strip_invalid_characters' ), array( $input ) );
	}

	public function test_force_balanced_quotation() {
		$frm_style = new FrmStyle();

		// Test a case where nothing changes.
		$this->assertSame( '"Arial"', $frm_style->force_balanced_quotation( '"Arial"' ) );

		// Balance a missing " at the end.
		$this->assertSame( '"Verdana"', $frm_style->force_balanced_quotation( '"Verdana' ) );

		// Balance a missing ' at the end.
		$this->assertSame( "'Times New Roman'", $frm_style->force_balanced_quotation( "'Times New Roman" ) );

		// Balance a missing " at the front.
		$this->assertSame( '"Helvetica"', $frm_style->force_balanced_quotation( 'Helvetica"' ) );

		// Balance a missing ' at the front.
		$this->assertSame( "'Comic Sans'", $frm_style->force_balanced_quotation( "Comic Sans'" ) );
	}

	/**
	 * @gcovers FrmStyle::trim_braces
	 */
	public function test_trim_braces() {
		$this->assertSame( 'calc(100%)', $this->trim_braces( '(calc(100%)))' ) );
		$this->assertSame( 'skewX(5px)', $this->trim_braces( '((skewX(5px)' ) );
		$this->assertSame( 'var(--grey)', $this->trim_braces( '(var(--grey))' ) );
		$this->assertSame( 'scale(2)', $this->trim_braces( '(scale(2)))' ) );
	}

	/**
	 * @param string $value
	 *
	 * @return string
	 */
	private function trim_braces( $value ) {
		$frm_style = new FrmStyle();
		return $this->run_private_method( array( $frm_style, 'trim_braces' ), array( $value ) );
	}

	public function test_get_post_name_to_save_no_rename() {
		$frm_style    = new FrmStyle( 123 );
		$new_instance = array(
			'post_name'   => 'existing-slug',
			'post_status' => 'publish',
			'post_type'   => FrmStylesController::$post_type,
		);

		unset( $_POST['frm_style_setting'] );
		$post_name = $this->get_post_name_to_save( $frm_style, $new_instance, true );

		$this->assertSame( 'existing-slug', $post_name );
	}

	public function test_get_post_name_to_save_rename() {
		$frm_style    = new FrmStyle( 123 );
		$new_instance = array(
			'post_name'   => 'existing-slug',
			'post_status' => 'publish',
			'post_type'   => FrmStylesController::$post_type,
		);

		$_POST['frm_style_setting']['post_name'] = 'My Renamed Class';
		$post_name                               = $this->get_post_name_to_save( $frm_style, $new_instance, true );
		unset( $_POST['frm_style_setting'] );

		$this->assertSame( 'my-renamed-class', $post_name );
	}

	public function test_get_post_name_to_save_rename_resolves_slug_collision() {
		$other_style_id = wp_insert_post(
			array(
				'post_type'   => FrmStylesController::$post_type,
				'post_status' => 'publish',
				'post_title'  => 'Another style',
				'post_name'   => 'taken-slug',
			)
		);

		$frm_style    = new FrmStyle( 123 );
		$new_instance = array(
			'post_name'   => 'existing-slug',
			'post_status' => 'publish',
			'post_type'   => FrmStylesController::$post_type,
		);

		$_POST['frm_style_setting']['post_name'] = 'taken-slug';
		$post_name                               = $this->get_post_name_to_save( $frm_style, $new_instance, true );
		unset( $_POST['frm_style_setting'] );

		$this->assertNotSame( 'taken-slug', $post_name, 'A renamed slug that collides with another style must be resolved to a unique one.' );

		wp_delete_post( $other_style_id, true );
	}

	public function test_get_post_name_to_save_new_style_uses_title() {
		$frm_style    = new FrmStyle( 0 );
		$new_instance = array(
			'post_title'  => 'Brand New Style!',
			'post_status' => 'publish',
			'post_type'   => FrmStylesController::$post_type,
		);

		$post_name = $this->get_post_name_to_save( $frm_style, $new_instance, false );

		$this->assertSame( 'brand-new-style', $post_name );
	}

	/**
	 * A duplicated style shares its source style's title, so its title-derived slug collides too.
	 *
	 * @see FrmStyle::get_post_name_to_save
	 */
	public function test_get_post_name_to_save_new_style_resolves_slug_collision() {
		$other_style_id = wp_insert_post(
			array(
				'post_type'   => FrmStylesController::$post_type,
				'post_status' => 'publish',
				'post_title'  => 'Brand New Style!',
				'post_name'   => 'brand-new-style',
			)
		);

		$frm_style    = new FrmStyle( 0 );
		$new_instance = array(
			'post_title'  => 'Brand New Style!',
			'post_status' => 'publish',
			'post_type'   => FrmStylesController::$post_type,
		);

		$post_name = $this->get_post_name_to_save( $frm_style, $new_instance, false );

		$this->assertNotSame( 'brand-new-style', $post_name, 'A title-derived slug that collides with another style must be resolved to a unique one.' );

		wp_delete_post( $other_style_id, true );
	}

	/**
	 * @param FrmStyle $frm_style
	 * @param array    $new_instance
	 * @param bool     $is_existing
	 *
	 * @return string
	 */
	private function get_post_name_to_save( $frm_style, $new_instance, $is_existing ) {
		return $this->run_private_method( array( $frm_style, 'get_post_name_to_save' ), array( $new_instance, $is_existing ) );
	}

	public function test_get_all() {
		$frm_style = new FrmStyle();
		$styles    = $frm_style->get_all();

		$this->assertNotEmpty( $styles );

		foreach ( $styles as $style ) {
			$this->assertSame( FrmStylesController::$post_type, $style->post_type );
		}

		// With every style removed, a new default style is created on the fly.
		$style_posts = get_posts(
			array(
				'post_type'   => FrmStylesController::$post_type,
				'post_status' => 'any',
				'numberposts' => 999,
			)
		);

		foreach ( $style_posts as $style_post ) {
			wp_delete_post( $style_post->ID, true );
		}

		wp_cache_flush();

		$styles = $frm_style->get_all();

		$this->assertNotEmpty( $styles );
		$this->assertSame( FrmStylesController::$post_type, reset( $styles )->post_type );
	}

	/**
	 * Object Cache Pro's prefetch feature can't handle non-scalar values in a
	 * custom cache group. The frm_styles group must only ever hold scalars.
	 *
	 * @covers FrmStyle::get_all
	 */
	public function test_get_all_caches_scalars_only() {
		wp_cache_flush();

		$frm_style = new FrmStyle();
		$frm_style->get_all();

		$cached_keys   = (array) wp_cache_get( 'cached_keys', 'frm_styles' );
		$cached_values = array();

		foreach ( $cached_keys as $cache_key ) {
			$cached_value = wp_cache_get( $cache_key, 'frm_styles' );

			if ( is_array( $cached_value ) ) {
				$cached_values = array_merge( $cached_values, $cached_value );
			}
		}

		$this->assertNotEmpty( $cached_values, 'No cached frm_styles values were actually inspected.' );

		foreach ( $cached_values as $item ) {
			$this->assertIsScalar( $item, 'frm_styles cache entries must be scalars, not objects.' );
		}
	}

	/**
	 * Same scalars-only requirement, but for the raw-SQL fallback path that
	 * runs when the primary get_posts() query comes back empty.
	 *
	 * @covers FrmStyle::get_all
	 */
	public function test_get_all_fallback_path_caches_scalars_and_hydrates() {
		$style_id = wp_insert_post(
			array(
				'post_type'   => FrmStylesController::$post_type,
				'post_status' => 'publish',
				'post_title'  => 'Fallback Path Style',
			)
		);

		$force_empty_query = function ( $query ) {
			if ( FrmStylesController::$post_type === $query->get( 'post_type' ) ) {
				$query->set( 'post__in', array( 0 ) );
			}
		};

		add_action( 'pre_get_posts', $force_empty_query );
		wp_cache_flush();
		// An upgrade can leave v7.2's cached database rows in a persistent object cache.
		wp_cache_set( 'frm_backup_style_check', array( (object) array( 'ID' => $style_id ) ), 'frm_styles' );

		$frm_style = new FrmStyle();
		$styles    = $frm_style->get_all();

		remove_action( 'pre_get_posts', $force_empty_query );

		$this->assertArrayHasKey( $style_id, $styles, 'The fallback query should still find the style once the primary get_posts() query is blocked.' );

		$cached_keys = (array) wp_cache_get( 'cached_keys', 'frm_styles' );
		$this->assertContains( 'frm_backup_style_ids', $cached_keys, 'The fallback path should have actually run, not silently fallen through to the primary path.' );

		foreach ( (array) wp_cache_get( 'frm_backup_style_ids', 'frm_styles' ) as $item ) {
			$this->assertIsScalar( $item, 'The fallback frm_styles cache entry must be scalars too.' );
		}

		wp_delete_post( $style_id, true );
	}

	/**
	 * @covers FrmStyle::get_all
	 */
	public function test_get_all_recovers_after_styles_deleted_outside_frmstyle() {
		wp_cache_flush();

		$frm_style = new FrmStyle();

		foreach ( $frm_style->get_all() as $style ) {
			// Bypasses FrmStyle, so the cached ID list goes stale.
			wp_delete_post( $style->ID, true );
		}

		$form = (object) array(
			'id'   => 42,
			'name' => 'Unassigned form',
		);
		$html = FrmAppHelper::clip(
			static function () use ( $form ) {
				FrmStylesController::manage( '', array( $form ) );
			}
		);

		$this->assertStringContainsString( 'id="frm_style_dropdown_42"', $html );
		$this->assertNotEmpty( $frm_style->get_all(), 'A stale cached ID list must not survive the next call.' );
	}

	/**
	 * @covers FrmStyle::get_all
	 */
	public function test_get_all_queries_again_when_every_cached_id_is_stale() {
		wp_cache_flush();

		$frm_style = new FrmStyle();
		$style_ids = array_keys( $frm_style->get_all() );
		$new_id    = $this->factory->post->create(
			array(
				'post_type'   => FrmStylesController::$post_type,
				'post_status' => 'publish',
				'post_title'  => 'Remaining style',
			)
		);

		foreach ( $style_ids as $style_id ) {
			// Bypasses FrmStyle, so every cached ID goes stale.
			wp_delete_post( $style_id, true );
		}

		$styles = $frm_style->get_all();

		$this->assertSame( array( $new_id ), array_keys( $styles ), 'The first call after the cached IDs went stale should already return the remaining style.' );
		$this->assertSame( 1, (int) $styles[ $new_id ]->menu_order, 'The only style should be the default one.' );
	}

	/**
	 * @covers FrmStyle::get_all
	 */
	public function test_get_all_excludes_unpublished_styles_from_a_warm_cache() {
		$frm_style = new FrmStyle();
		$styles    = $frm_style->get_all();
		$style     = reset( $styles );

		wp_update_post(
			array(
				'ID'          => $style->ID,
				'post_status' => 'draft',
			)
		);

		$this->assertArrayNotHasKey( $style->ID, $frm_style->get_all() );
	}

	/**
	 * @covers FrmStyle::get_all
	 *
	 * @dataProvider provide_failed_style_saves
	 *
	 * @param mixed $save_result
	 */
	#[\PHPUnit\Framework\Attributes\DataProvider( 'provide_failed_style_saves' )]
	public function test_get_all_returns_empty_array_when_default_style_cannot_be_saved( $save_result ) {
		foreach ( get_posts(
			array(
				'post_type'   => FrmStylesController::$post_type,
				'post_status' => 'any',
				'numberposts' => 999,
			)
		) as $style_post ) {
			wp_delete_post( $style_post->ID, true );
		}

		wp_cache_flush();

		// get_post( 0 ) resolves to the global post, so a failed save must not reach it.
		global $post;
		$post = get_post( wp_insert_post( array( 'post_title' => 'Global post' ) ) ); // phpcs:ignore WordPress.WP.GlobalVariablesOverride.Prohibited

		$frm_style = new class( $save_result ) extends FrmStyle {

			private $save_result;

			public function __construct( $save_result ) {
				$this->save_result = $save_result;
			}

			public function save( $settings ) {
				return $this->save_result;
			}

			/**
			 * @param mixed $id
			 */
			public function update( $id = 'default' ) {
				return array();
			}
		};

		$styles = $frm_style->get_all();
		$post   = null; // phpcs:ignore WordPress.WP.GlobalVariablesOverride.Prohibited

		$this->assertSame( array(), $styles );
	}

	/**
	 * @return array<string, array<mixed>>
	 */
	public static function provide_failed_style_saves() {
		return array(
			'WP_Error' => array( new WP_Error( 'frm_test', 'Save failed.' ) ),
			'zero'     => array( 0 ),
		);
	}

	/**
	 * Inline buttons reserve a label row without aligning to descriptions or errors below inputs.
	 *
	 * @see https://github.com/Strategy11/formidable-pro/issues/6894
	 */
	public function test_generated_css_aligns_inline_submit_with_inputs() {
		$css             = FrmStyleCssCache::compile( new FrmStyle() );
		$submit_selector = '.with_frm_style.frm_inline_top .frm_submit.frm_flex,.with_frm_style .frm_submit.frm_flex.frm_inline_submit';

		\PHPUnit\Framework\Assert::assertStringContainsString( $submit_selector . ' {align-items: flex-start;align-content: flex-start;row-gap: 0;}', $css );
		\PHPUnit\Framework\Assert::assertStringContainsString( 'flex-basis: 100%;order: -2;', $css );
		\PHPUnit\Framework\Assert::assertStringContainsString( 'margin-bottom: var(--frm-inline-submit-offset, 0);', $css );
	}

	/**
	 * The CSS version must be a zero-padded timestamp so distinct save times
	 * never collide (e.g. 1 Jan 10:59 and 11 Jan 00:59 both produced "111059").
	 */
	public function test_save_settings_stores_padded_timestamp_version() {
		$previous = (int) get_option( 'frm_last_style_update' );
		$before   = gmdate( 'YmdHis' );
		( new FrmStyle() )->save_settings();
		$version = get_option( 'frm_last_style_update' );

		$this->assertMatchesRegularExpression( '/^\d{14}$/', $version );
		$this->assertGreaterThanOrEqual( (int) $before, (int) $version );
		// The version is the current time, or past the previous version after a save in the same second.
		$this->assertGreaterThan( $previous, (int) $version );
	}

	/**
	 * The saved CSS is cached by the browser under its version, so two saves in the same
	 * second must not share a version.
	 */
	public function test_save_settings_changes_version_on_every_save() {
		$style = new FrmStyle();

		update_option( 'frm_last_style_update', gmdate( 'YmdHis' ) );
		$first = get_option( 'frm_last_style_update' );
		$style->save_settings();
		$second = get_option( 'frm_last_style_update' );
		$style->save_settings();
		$third = get_option( 'frm_last_style_update' );

		$this->assertGreaterThan( (int) $first, (int) $second, 'A save in the same second should still change the version.' );
		$this->assertGreaterThan( (int) $second, (int) $third, 'Every save should change the version.' );
	}

	/**
	 * The browser caches the saved CSS under its version, so the version must only change
	 * once the new CSS is saved. Otherwise a request for the new version can get the old CSS.
	 */
	public function test_save_settings_updates_version_after_css() {
		set_transient( 'frmpro_css', '.stale{}', MONTH_IN_SECONDS );
		update_option( 'frm_saved_css_hash', hash( 'sha256', '.stale{}' ), false );

		$saved_css = array();
		$record    = function ( $value ) use ( &$saved_css ) {
			if ( $saved_css ) {
				// Only the first write matters. A later one cannot undo a request that already got the old CSS.
				return $value;
			}

			$saved_css = array(
				'transient' => get_transient( 'frmpro_css' ),
				'hash'      => get_option( 'frm_saved_css_hash' ),
			);
			return $value;
		};
		add_filter( 'pre_update_option_frm_last_style_update', $record );

		( new FrmStyle() )->save_settings();
		remove_filter( 'pre_update_option_frm_last_style_update', $record );

		$this->assertNotEmpty( $saved_css, 'The version was not updated.' );
		$this->assertNotSame( '.stale{}', $saved_css['transient'], 'The version was updated before the CSS transient.' );
		$this->assertSame( get_transient( 'frmpro_css' ), $saved_css['transient'] );
		$this->assertSame( hash( 'sha256', $saved_css['transient'] ), $saved_css['hash'], 'The version was updated before the refill hash.' );
	}

	/**
	 * Without the CSS template there is no CSS to save, but the version still changes
	 * so a stylesheet URL never keeps a version the browser may have cached.
	 */
	public function test_save_settings_updates_version_without_css_template() {
		$template = FrmAppHelper::plugin_path() . '/css/custom_theme.css.php';
		$moved    = $template . '.bak';
		$previous = gmdate( 'YmdHis' );

		update_option( 'frm_last_style_update', $previous );
		$this->assertTrue( rename( $template, $moved ) ); // phpcs:ignore WordPressVIPMinimum.Functions.RestrictedFunctions.file_ops_rename

		try {
			( new FrmStyle() )->save_settings();
		} finally {
			rename( $moved, $template ); // phpcs:ignore WordPressVIPMinimum.Functions.RestrictedFunctions.file_ops_rename
		}

		$this->assertFileExists( $template );
		$this->assertGreaterThan( (int) $previous, (int) get_option( 'frm_last_style_update' ) );
	}

	/**
	 * Saving an existing style changes only that style, and does not load the style list before saving.
	 *
	 * @covers FrmStyle::update
	 */
	public function test_update_saves_only_the_submitted_style() {
		$frm_style      = new FrmStyle();
		$style_id       = $frm_style->save( (array) $frm_style->get_new() );
		$other_style_id = $frm_style->save( (array) $frm_style->get_new() );
		$other_before   = $this->get_style_snapshot( $other_style_id );

		$style_list_queries  = 0;
		$queries_before_save = null;
		$count_style_lists   = function ( $query ) use ( &$style_list_queries ) {
			if ( FrmStylesController::$post_type === $query->get( 'post_type' ) ) {
				++$style_list_queries;
			}
		};
		$snapshot_on_save    = function () use ( &$style_list_queries, &$queries_before_save ) {
			if ( null === $queries_before_save ) {
				$queries_before_save = $style_list_queries;
			}
		};
		add_action( 'pre_get_posts', $count_style_lists );
		add_action( 'save_post_' . FrmStylesController::$post_type, $snapshot_on_save );
		wp_cache_flush();

		$_POST['frm_style_setting'] = array(
			'post_title'   => 'Edited style',
			'post_content' => array( 'text_color' => '123456' ),
		);
		$ids                        = $frm_style->update( $style_id );
		unset( $_POST['frm_style_setting'] );
		remove_action( 'pre_get_posts', $count_style_lists );
		remove_action( 'save_post_' . FrmStylesController::$post_type, $snapshot_on_save );

		$this->assertSame( array( $style_id ), $ids );
		$this->assertSame( 0, $queries_before_save, 'The style list should not be queried before the edited style is saved.' );

		$saved = ( new FrmStyle( $style_id ) )->get_one();
		$this->assertSame( 'Edited style', $saved->post_title );
		$this->assertSame( '123456', $saved->post_content['text_color'] );
		$this->assertSame( $other_before, $this->get_style_snapshot( $other_style_id ) );
	}

	/**
	 * @covers FrmStyle::update
	 */
	public function test_update_with_empty_id_creates_a_new_style() {
		$frm_style = new FrmStyle();
		$before    = $this->count_published_styles();

		$_POST['frm_style_setting'] = array(
			'post_title'   => 'Created on save',
			'post_content' => array(),
		);
		$ids                        = $frm_style->update( '' );
		unset( $_POST['frm_style_setting'] );

		$this->assertCount( 1, $ids );
		$this->assertIsInt( $ids[0] );
		$this->assertSame( $before + 1, $this->count_published_styles() );
		$this->assertSame( 'Created on save', get_post( $ids[0] )->post_title );
		$this->assertSame( FrmStylesController::$post_type, get_post( $ids[0] )->post_type );
	}

	/**
	 * @covers FrmStyle::update
	 */
	public function test_update_ignores_ids_that_are_not_published_styles() {
		$frm_style   = new FrmStyle();
		$style_id    = $frm_style->save( (array) $frm_style->get_new() );
		$draft_id    = wp_insert_post(
			array(
				'post_type'    => FrmStylesController::$post_type,
				'post_status'  => 'draft',
				'post_title'   => 'Draft style',
				'post_content' => FrmAppHelper::prepare_and_encode( $frm_style->get_defaults() ),
			)
		);
		$post_id     = $this->factory->post->create( array( 'post_title' => 'Regular post' ) );
		$watched     = array( $style_id, $draft_id, $post_id );
		$before      = array_map( array( $this, 'get_style_snapshot' ), $watched );
		$styles      = $this->count_published_styles();
		$invalid_ids = array( $draft_id, $post_id, 999999, 'default', $style_id . 'abc', '-5', '00' );

		// get_post( 0 ) falls back to the global post, so '00' would load this style without the ID check.
		$GLOBALS['post'] = get_post( $style_id ); // phpcs:ignore WordPress.WP.GlobalVariablesOverride.Prohibited

		foreach ( $invalid_ids as $invalid_id ) {
			$_POST['frm_style_setting'] = array(
				'post_title'   => 'Should not be saved',
				'post_content' => array(),
			);
			$ids                        = $frm_style->update( $invalid_id );
			unset( $_POST['frm_style_setting'] );

			$this->assertSame( array(), $ids, 'ID ' . $invalid_id . ' should not be saved.' );
		}

		unset( $GLOBALS['post'] );

		$this->assertSame( $before, array_map( array( $this, 'get_style_snapshot' ), $watched ) );
		$this->assertSame( $styles, $this->count_published_styles() );
	}

	/**
	 * @covers FrmStyle::update
	 */
	public function test_update_without_style_settings_saves_nothing() {
		$frm_style = new FrmStyle();
		$style_id  = $frm_style->save( (array) $frm_style->get_new() );
		$before    = $this->get_style_snapshot( $style_id );

		unset( $_POST['frm_style_setting'] );

		$this->assertSame( array(), $frm_style->update( $style_id ) );
		$this->assertSame( $before, $this->get_style_snapshot( $style_id ) );
	}

	/**
	 * @param int $post_id
	 *
	 * @return array
	 */
	private function get_style_snapshot( $post_id ) {
		clean_post_cache( $post_id );
		$post = get_post( $post_id );

		return array(
			'post_title'   => $post->post_title,
			'post_content' => $post->post_content,
			'post_status'  => $post->post_status,
			'post_type'    => $post->post_type,
		);
	}

	/**
	 * @return int
	 */
	private function count_published_styles() {
		return count(
			get_posts(
				array(
					'post_type'   => FrmStylesController::$post_type,
					'post_status' => 'publish',
					'numberposts' => 999,
					'fields'      => 'ids',
				)
			)
		);
	}

	/**
	 * Placeholders in a field with an error must use the Error > Field Text color, not the Read Only text color.
	 *
	 * @see https://github.com/Strategy11/formidable-pro/issues/6929
	 */
	public function test_generated_css_uses_error_color_for_placeholders_in_fields_with_errors() {
		$css = $this->run_private_method(
			array( new FrmStyle(), 'get_css_content' ),
			array( FrmAppHelper::plugin_path() . '/css/custom_theme.css.php' )
		);

		$this->assertMatchesRegularExpression( '/\.frm_blank_field input::placeholder,[^{]*\{color:var\(--text-color-error\)/', $css );
		$this->assertMatchesRegularExpression( '/\.frm_form_field input:invalid::placeholder,[^{]*\{color:var\(--text-color-error\)/', $css );
		// Sub fields of a combo field without an error keep the normal placeholder color.
		$this->assertMatchesRegularExpression( '/\.frm_form_field:not\(\.frm_blank_field\) input::placeholder,[^{]*\{color:var\(--text-color-disabled\)/', $css );
	}
}
