<?php

/**
 * @group styles
 *
 * @covers FrmStylesHelper
 */
#[\PHPUnit\Framework\Attributes\Group( 'styles' )]
#[\PHPUnit\Framework\Attributes\CoversClass( FrmStylesHelper::class )]
class test_FrmStylesHelper extends FrmUnitTest {

	public function test_style_variables_compare_prepared_shape_values() {
		$defaults = array(
			'field_shape_type' => 'circle',
			'border_radius'    => '5px',
		);
		$style    = $defaults;

		ob_start();
		FrmStylesHelper::output_vars( $style, $defaults );
		$this->assertSame( '', ob_get_clean() );

		$style['field_shape_type'] = 'regular';
		ob_start();
		FrmStylesHelper::output_vars( $style, $defaults );
		$this->assertSame( '--border-radius:0px;', ob_get_clean() );
	}

	public function test_css_variable_values_filter_is_diffed_against_defaults() {
		$filter_calls = 0;
		$callback     = static function ( $values, $settings ) use ( &$filter_calls ) {
			++$filter_calls;

			if ( isset( $settings['test_accent'] ) ) {
				$values['addon-accent'] = $settings['test_accent'];
			}

			return $values;
		};
		add_filter( 'frm_css_variable_values', $callback, 10, 2 );

		$defaults = array(
			'border_radius' => '5px',
			'test_accent'   => 'red',
		);
		$style    = $defaults;

		ob_start();
		FrmStylesHelper::output_vars( $style );
		$standalone = ob_get_clean();
		$this->assertStringContainsString( '--border-radius:5px;', $standalone );
		$this->assertStringContainsString( '--addon-accent:red;', $standalone );

		ob_start();
		FrmStylesHelper::output_vars( $style, $defaults );
		$this->assertSame( '', ob_get_clean() );

		$style['test_accent'] = 'blue';
		ob_start();
		FrmStylesHelper::output_vars( $style, $defaults );
		$this->assertSame( '--test-accent:blue;--addon-accent:blue;', ob_get_clean() );

		$filter_calls = 0;
		ob_start();
		FrmStylesHelper::output_vars( $style, $defaults, array( 'border_radius' ) );
		$subset = ob_get_clean();
		$this->assertSame( 0, $filter_calls );
		$this->assertStringNotContainsString( 'addon-accent', $subset );

		remove_filter( 'frm_css_variable_values', $callback, 10 );
	}

	public function test_invalid_css_variable_values_from_filter_are_dropped() {
		$callback = static function ( $values ) {
			$values['test-script']  = 'x;{const a=1}';
			$values['test-array']   = array( 'red' );
			$values['test-blank']   = '';
			$values['test-allowed'] = 'green';
			return $values;
		};
		add_filter( 'frm_css_variable_values', $callback );

		ob_start();
		FrmStylesHelper::output_vars( array( 'border_radius' => '5px' ) );
		$output = ob_get_clean();

		remove_filter( 'frm_css_variable_values', $callback );

		$this->assertStringContainsString( '--test-allowed:green;', $output );
		$this->assertStringNotContainsString( 'test-script', $output );
		$this->assertStringNotContainsString( 'test-array', $output );
		$this->assertStringNotContainsString( 'test-blank', $output );
	}

	public function test_get_upload_base() {
		$base = FrmStylesHelper::get_upload_base();
		$this->assertArrayHasKey( 'baseurl', $base );
		$this->assertStringContainsString( 'http://', $base['baseurl'] );

		$_SERVER['HTTPS'] = 'on';
		$base             = FrmStylesHelper::get_upload_base();
		$this->assertStringContainsString( 'https://', $base['baseurl'] );
	}

	public function test_get_settings_for_output() {
		$frm_style = new FrmStyle( 'default' );
		$style     = $frm_style->get_one();
		$settings  = FrmStylesHelper::get_settings_for_output( $style );
		$expected  = 'frm_style_' . $style->post_name . '.with_frm_style';
		$this->assertSame( $expected, $settings['style_class'] );

		$_POST = array(
			'action'            => 'frm_change_styling',
			'style_name'        => 'frm_style_test',
			'frm_style_setting' => array(
				'post_content' => $frm_style->get_defaults(),
			),
		);

		$settings = FrmStylesHelper::get_settings_for_output( $style );
		$expected = 'frm_style_test.with_frm_style';
		$this->assertSame( $expected, $settings['style_class'] );
		$this->assertSame( '#000000', $settings['fieldset_color'] );
		$saved = FrmStylesHelper::get_settings_for_output( $style, true );
		$this->assertSame( 'frm_style_' . $style->post_name . '.with_frm_style', $saved['style_class'] );
	}

	/**
	 * @covers FrmStylesHelper::get_settings_for_output
	 */
	public function test_get_settings_for_output_fills_missing_saved_settings() {
		$frm_style    = new FrmStyle( 'default' );
		$defaults     = $frm_style->get_defaults();
		$style        = $frm_style->get_one();
		$post_content = $style->post_content;
		unset( $post_content['field_border_width'], $post_content['submit_padding'] );
		$post_content['field_pad'] = '4px 9px';
		$style->post_content       = $post_content;

		$settings = FrmStylesHelper::get_settings_for_output( $style, true );
		$this->assertSame( $defaults['field_border_width'], $settings['field_border_width'] );
		$this->assertSame( $defaults['submit_padding'], $settings['submit_padding'] );
		$this->assertSame( '4px 9px', $settings['field_pad'], 'A saved setting should not be replaced by its default' );

		$style->post_content = wp_json_encode( $post_content );
		$settings            = FrmStylesHelper::get_settings_for_output( $style, true );
		$this->assertSame( '4px 9px', $settings['field_pad'], 'Saved settings stored as JSON should be decoded' );
		$this->assertSame( $defaults['submit_padding'], $settings['submit_padding'] );

		$style->post_content = 'not valid settings';
		$settings            = FrmStylesHelper::get_settings_for_output( $style, true );
		$this->assertSame( $defaults['field_border_width'], $settings['field_border_width'] );
		$this->assertSame( 'frm_style_' . $style->post_name . '.with_frm_style', $settings['style_class'] );
	}

	/**
	 * Test that the css includes the stylesheet once and only once
	 */
	public function test_single_instance_in_css() {
		$compiled_css = get_transient( 'frmpro_css' );
		$this->assertNotEmpty( $compiled_css, 'Generated CSS file is empty' );

		$frm_style    = new FrmStyle( 'default' );
		$style        = $frm_style->get_one();
		$settings     = FrmStylesHelper::get_settings_for_output( $style );
		$css_contains = substr_count( $compiled_css, '}.frm_forms.' . $settings['style_class'] . '{' );
		$this->assertSame( 1, $css_contains, 'Multiple or no occurrences of style found' );
	}

	public function test_refill_only_caches_the_saved_stylesheet_on_an_ordinary_get() {
		$style   = new FrmStyle();
		$request = array( $_GET, $_POST, $_SERVER );

		try {
			$_GET                      = array( 'action' => 'frmpro_css' );
			$_POST                     = array();
			$_SERVER['REQUEST_METHOD'] = 'GET';
			$style->save_settings();
			$saved = get_transient( 'frmpro_css' );
			$this->assertNotEmpty( $saved );
			delete_transient( 'frmpro_css' );

			$_POST = array(
				'action'            => 'frm_change_styling',
				'frm_style_setting' => array(),
			);
			$this->assertFalse( FrmStyleCssCache::maybe_refill() );
			$_POST = array();

			foreach ( array( 'api', 'flat', 'frm_scope_custom_css' ) as $variant ) {
				$_GET[ $variant ] = '1';
				$this->assertFalse( FrmStyleCssCache::maybe_refill() );
				unset( $_GET[ $variant ] );
			}

			$_SERVER['REQUEST_METHOD'] = 'POST';
			$this->assertFalse( FrmStyleCssCache::maybe_refill() );
			$_SERVER['REQUEST_METHOD'] = 'GET';
			$this->assertFalse( get_transient( 'frmpro_css' ) );
			$this->assertSame( $saved, FrmStyleCssCache::maybe_refill() );
			$this->assertSame( $saved, get_transient( 'frmpro_css' ) );

			// A hash mismatch returns the compiled CSS so the request can reuse it, without caching it.
			delete_transient( 'frmpro_css' );
			update_option( 'frm_saved_css_hash', 'different' );
			$this->assertSame( $saved, FrmStyleCssCache::maybe_refill() );
			$this->assertFalse( get_transient( 'frmpro_css' ) );
		} finally {
			list( $_GET, $_POST, $_SERVER ) = $request;
		}
	}

	/**
	 * The saved hash covers the translated header, so a save by an admin with another locale
	 * must still let a site visitor's request refill the cache.
	 *
	 * @covers FrmStyleCssCache::compile
	 */
	public function test_refill_caches_stylesheet_saved_by_admin_with_another_locale() {
		$request = array( $_GET, $_POST, $_SERVER );
		$admin   = $this->factory->user->create(
			array(
				'role'   => 'administrator',
				'locale' => 'de_DE',
			)
		);
		$header  = 'WARNING: Any changes made to this file will be lost when your Formidable settings are updated';
		$filter  = function ( $translation, $text, $domain ) use ( $header ) {
			if ( 'formidable' === $domain && $header === $text && 'de_DE' === determine_locale() ) {
				return '[de_DE] ' . $text;
			}
			return $translation;
		};

		add_filter( 'gettext', $filter, 10, 3 );

		try {
			$_GET                      = array( 'action' => 'frmpro_css' );
			$_POST                     = array();
			$_SERVER['REQUEST_METHOD'] = 'GET';

			$this->set_admin_screen();
			wp_set_current_user( $admin );
			$this->assertSame( 'de_DE', determine_locale(), 'The admin should use the German locale.' );
			( new FrmStyle() )->save_settings();
			delete_transient( 'frmpro_css' );

			wp_set_current_user( 0 );
			$this->assertNotSame( 'de_DE', determine_locale(), 'A site visitor should use the site locale.' );
			$css = FrmStyleCssCache::maybe_refill();

			$this->assertIsString( $css, 'The stylesheet should be compiled.' );
			$this->assertSame( $css, get_transient( 'frmpro_css' ), 'The stylesheet should be cached when it matches the saved hash.' );
		} finally {
			remove_filter( 'gettext', $filter, 10 );
			list( $_GET, $_POST, $_SERVER ) = $request;
		}
	}

	public function test_compile_ignores_posted_preview_settings() {
		$post = $_POST;

		try {
			$_POST = array(
				'action'            => 'frm_change_styling',
				'frm_style_setting' => array(
					'post_content' => array( 'font' => 'FrmPreviewOnlyFont' ),
				),
			);
			$this->assertTrue( FrmStylesHelper::previewing_style() );

			$css = FrmStyleCssCache::compile( new FrmStyle() );
			$this->assertStringNotContainsString( 'FrmPreviewOnlyFont', $css );
		} finally {
			$_POST = $post;
		}
	}

	public function test_hex2rgb() {
		$colors = array(
			'ffffff'            => '255,255,255',
			'#ffffff'           => '255,255,255',
			'262626'            => '38,38,38',
			'rgb(255,255,255)'  => '255,255,255',
			'rgba(211,77,40,1)' => '211,77,40',
		);

		foreach ( $colors as $hex => $rgb ) {
			$this->assertSame( $rgb, FrmStylesHelper::hex2rgb( $hex ), 'Hex ' . $hex . ' did not convert to ' . $rgb );
		}
	}

	public function test_adjust_brightness() {
		$colors = array(
			array(
				'start' => '#999999',
				'steps' => 2,
				'end'   => '#9b9b9b',
			),
			array(
				'start' => '#999999',
				'steps' => -20,
				'end'   => '#858585',
			),
			array(
				'start' => 'rgba(32,14,237,1)',
				'steps' => 45,
				'end'   => 'rgba(77,59,255,1)',
			),
		);

		foreach ( $colors as $color ) {
			$result = FrmStylesHelper::adjust_brightness( $color['start'], $color['steps'] );
			$this->assertSame( $color['end'], $result, $color['start'] . ' was not adjusted as expected by ' . $color['steps'] . ' steps' );
		}
	}

	public function test_color_formats_in_generated_colors() {
		$colors = array(
			'#f80'                       => '255,136,0',
			'#ff880080'                  => '255,136,0',
			'RGB(255, 136, 0)'           => '255,136,0',
			'rgb(100% 50% 0% / 50%)'     => '255,128,0',
			'hsl(30, 100%, 50%)'         => '255,128,0',
			'hsla(30, 100%, 50%, 0.25)'  => '255,128,0',
			'hsl(390deg 100% 50% / .25)' => '255,128,0',
			'hsl(-330, 100%, 50%)'       => '255,128,0',
			'hsl(.5turn 100% 50%)'       => '0,255,255',
			'hsl(33.5, 100%, 50%)'       => '255,142,0',
		);

		foreach ( $colors as $color => $expected ) {
			$this->assertSame( $expected, FrmStylesHelper::hex2rgb( $color ), $color );
			$this->assertSame( 'rgba(' . $expected . ',0.4)', FrmStylesHelper::hex2rgba( $color, 0.4 ), $color );
			$this->assertTrue( FrmStylesHelper::is_valid_color( $color ), $color );
		}

		$this->assertSame( '#ff8a0a', FrmStylesHelper::adjust_brightness( 'rgb(255, 128, 0)', 10 ) );
		$this->assertSame( '#ff8a0a', FrmStylesHelper::adjust_brightness( 'hsl(30, 100%, 50%)', 10 ) );
		$this->assertSame( 'rgba(255,138,10,0.25)', FrmStylesHelper::adjust_brightness( 'hsla(30, 100%, 50%, .25)', 10 ) );
		$this->assertSame( 'rgba(255,10,10,0.533)', FrmStylesHelper::adjust_brightness( '#f008', 10 ) );
		$this->assertSame( 'rgba(255,10,10,0)', FrmStylesHelper::adjust_brightness( '#ff000000', 10 ) );
		$this->assertSame( 151.381, FrmStylesHelper::get_color_brightness( 'hsl(30, 100%, 50%)' ) );
	}

	public function test_invalid_functional_colors() {
		$colors = array(
			'rgb(1/2/3)',
			'rgb(1, 2 3)',
			'rgb(1 2 3 .5)',
			'rgb()',
			'rgb(nope)',
			'rgb(1,2)',
			'hsl(30,50,50)',
			'hsl()',
			'hsl(20, 30%, 40%);color:red',
			'rgb(1,2,3) url(test)',
		);

		foreach ( $colors as $color ) {
			$this->assertFalse( FrmStylesHelper::is_valid_color( $color ), $color );
			$this->assertSame( '0,0,0', FrmStylesHelper::hex2rgb( $color ), $color );
			$this->assertSame( 0, FrmStylesHelper::get_color_brightness( $color ), $color );
			$this->assertSame( $color, FrmStylesHelper::adjust_brightness( $color, 10 ), $color );
		}
	}

	public function test_get_form_count_for_style() {
		$new_style_id = $this->factory->post->create(
			array( 'post_type' => FrmStylesController::$post_type )
		);
		$this->assertSame( 0, FrmStylesHelper::get_form_count_for_style( $new_style_id, false ) );

		$this->factory->form->create(
			array(
				'status'  => 'published',
				'options' => array(
					'custom_style' => (string) $new_style_id,
				),
			)
		);
		$this->assertSame( 1, FrmStylesHelper::get_form_count_for_style( $new_style_id, false ) );

		$data_for_all_published_forms = FrmDb::get_results( 'frm_forms', array( 'status' => 'published' ), 'id, options' );
		$default_count                = 0;

		foreach ( $data_for_all_published_forms as $row ) {
			$options = $row->options;
			FrmAppHelper::unserialize_or_decode( $options );

			if ( ! isset( $options['custom_style'] ) || in_array( $options['custom_style'], array( '1', 1 ), true ) ) {
				++$default_count;
			}

			unset( $options );
		}

		unset( $data_for_all_published_forms );

		$this->assertSame( 1 + $default_count, FrmStylesHelper::get_form_count_for_style( $new_style_id, true ) );

		$conversational_style_id = $this->factory->post->create(
			array(
				'post_type' => FrmStylesController::$post_type,
				'post_name' => 'lines-no-boxes',
			)
		);

		// Clear the cache after adding the conversational style.
		$where     = array( 'post_name' => 'lines-no-boxes' );
		$args      = array( 'limit' => 1 );
		$cache_key = FrmDb::generate_cache_key( $where, $args, 'ID', 'var' );
		wp_cache_delete( $cache_key, 'post' );

		$this->assertSame( 0, FrmStylesHelper::get_form_count_for_style( $conversational_style_id, true ) );

		// Add a form with the conversational default.
		$this->factory->form->create(
			array(
				'options' => array(
					'custom_style' => 1,
					'chat'         => 1,
				),
			)
		);

		$this->assertSame( 1, FrmStylesHelper::get_form_count_for_style( $conversational_style_id, true ) );
		$this->assertSame( 0, FrmStylesHelper::get_form_count_for_style( $conversational_style_id, false ) );

		// Create a second conversational form.
		$this->factory->form->create(
			array(
				'options' => array(
					'custom_style' => (string) $conversational_style_id,
					'chat'         => 1,
				),
			)
		);

		$this->assertSame( 1, FrmStylesHelper::get_form_count_for_style( $conversational_style_id, false ) );
		$this->assertSame( 2, FrmStylesHelper::get_form_count_for_style( $conversational_style_id, true ) );
	}

	public function test_get_color_brightness() {
		$white_brightness = 255;
		$black_brightness = 0;
		$red_brightness   = 76.245;
		$green_brightness = 149.685;
		$blue_brightness  = 29.07;

		// Test hex colors.
		$this->assert_color_brightness( $white_brightness, 'ffffff' );
		$this->assert_color_brightness( $black_brightness, '000000' );
		$this->assert_color_brightness( $red_brightness, 'ff0000' );
		$this->assert_color_brightness( $green_brightness, '00ff00' );
		$this->assert_color_brightness( $blue_brightness, '0000ff' );
		$this->assert_color_brightness( $white_brightness, '#ffffff' );
		$this->assert_color_brightness( $black_brightness, '#000000' );
		$this->assert_color_brightness( $red_brightness, '#FF0000' );
		$this->assert_color_brightness( $green_brightness, '#00ff00' );
		$this->assert_color_brightness( $blue_brightness, '#0000ff' );
		$this->assert_color_brightness( $white_brightness, '#fff' );
		$this->assert_color_brightness( $black_brightness, '#000' );
		$this->assert_color_brightness( $red_brightness, '#F00' );
		$this->assert_color_brightness( $green_brightness, '0f0' );
		$this->assert_color_brightness( $blue_brightness, '00f' );

		// Test hex colors with alpha.
		$this->assert_color_brightness( $red_brightness, '#ff000080' );
		$this->assert_color_brightness( $red_brightness, 'ff000080' );
		$this->assert_color_brightness( $green_brightness, '#00FF0000' );
		$this->assert_color_brightness( $blue_brightness, '0000ffff' );

		// Test rgb colors.
		$this->assert_color_brightness( $white_brightness, 'rgb(255, 255, 255)' );
		$this->assert_color_brightness( $black_brightness, 'rgb(0, 0, 0)' );
		$this->assert_color_brightness( $red_brightness, 'rgb(255, 0, 0)' );
		$this->assert_color_brightness( $green_brightness, 'rgb(0, 255, 0)' );
		$this->assert_color_brightness( $blue_brightness, 'rgb(0, 0, 255)' );

		// Test rgba.
		$this->assert_color_brightness( $white_brightness, 'rgba(255, 255, 255, 1)' );
		$this->assert_color_brightness( $black_brightness, 'rgba(0, 0, 0, 1)' );
		$this->assert_color_brightness( $red_brightness, 'rgba(255, 0, 0, 1)' );
		$this->assert_color_brightness( $green_brightness, 'rgba(0, 255, 0,1 )' );
		$this->assert_color_brightness( $blue_brightness, 'rgba(0, 0, 255, 1)' );

		// Test hsl colors.
		$this->assert_color_brightness( $white_brightness, 'hsl(0, 0%, 100%)' );
		$this->assert_color_brightness( $black_brightness, 'hsl(0, 0%, 0%)' );
		$this->assert_color_brightness( $red_brightness, 'hsl(0, 100%, 50%)' );
		$this->assert_color_brightness( $green_brightness, 'hsl(120, 100%, 50%)' );
		$this->assert_color_brightness( $blue_brightness, 'hsl(240, 100%, 50%)' );

		// Test hsla colors.
		$this->assert_color_brightness( $white_brightness, 'hsla(0, 0%, 100%, 1)' );
		$this->assert_color_brightness( $black_brightness, 'hsla(0, 0%, 0%, 1)' );
		$this->assert_color_brightness( $red_brightness, 'hsla(0, 100%, 50%, 1)' );
		$this->assert_color_brightness( $green_brightness, 'hsla(120, 100%, 50%, 1)' );
		$this->assert_color_brightness( $blue_brightness, 'hsla(240, 100%, 50%, 1)' );
	}

	/**
	 * @param float  $expected
	 * @param string $color
	 *
	 * @return void
	 */
	private function assert_color_brightness( $expected, $color ) {
		$this->assertSame( $expected, FrmStylesHelper::get_color_brightness( $color ) );
	}

	public function test_get_color_brightness_with_invalid_hex() {
		foreach ( array( '', '#', 'transparent', 'var(--color)', '#gggggg', '12', '12345', '#1234567', '#ff0000gg', 'ff0000gg', '#ff0000800' ) as $color ) {
			$this->assertSame( 0, FrmStylesHelper::get_color_brightness( $color ), $color );
		}
	}

	public function test_get_bottom_value() {
		$expected = array(
			''                   => '',
			'10px'               => '10px',
			'5em 10px'           => '5em',
			'5em 10px 5px'       => '5px',
			'5em 10px 15px 20px' => '15px',
		);

		foreach ( $expected as $input => $output ) {
			$this->assertSame( $output, FrmStylesHelper::get_bottom_value( $input ) );
		}
	}

	/**
	 * @covers FrmStylesHelper::get_live_preview_settings
	 */
	public function test_get_live_preview_settings() {
		$settings = FrmStylesHelper::get_live_preview_settings();

		$this->assertContains( 'title_color', $settings );
		$this->assertContains( 'fieldset_bg_color', $settings );
		$this->assertContains( 'submit_bg_color', $settings );
		$this->assertContains( 'submit_text_color', $settings );
		$this->assertSame( array_values( array_unique( $settings ) ), $settings );

		// The Lite templates output these only as CSS variables, or skip them when they are empty.
		$lite_settings = array(
			'description_color',
			'description_margin',
			'check_label_color',
			'width',
			'font',
			'border_color',
			'submit_width',
		);

		foreach ( $lite_settings as $key ) {
			$this->assertContains( $key, $settings );
		}

		// Without Pro, the settings only the Pro templates use directly can update with JavaScript too.
		$used_directly_by_pro = array(
			'font_size',
			'label_color',
			'text_color',
			'field_pad',
			'field_height',
			'field_border_width',
			'error_text',
		);

		foreach ( $used_directly_by_pro as $key ) {
			$this->assertContains( $key, $settings );
		}

		// Lite still uses these directly, or only in a calculation.
		$used_directly_by_lite = array(
			'direction',
			'submit_margin',
			'submit_bg_img',
			'collapse_pos',
			'progress_border_color',
		);

		foreach ( $used_directly_by_lite as $key ) {
			$this->assertNotContains( $key, $settings );
		}

		// Pro versions before 7.0.1 output style CSS without filtering this list, so the settings they use directly need the server.
		$this->assert_live_preview_settings_without_pro_filter( array_merge( $used_directly_by_pro, array( 'border_color_active' ) ), $lite_settings );

		$filter = function ( $settings ) {
			$settings   = array_diff( $settings, array( 'title_color' ) );
			$settings[] = 'toggle_on_color';
			$settings[] = 'toggle_on_color';
			$settings[] = 123;
			$settings[] = array( 'not_a_key' );
			return $settings;
		};
		add_filter( 'frm_style_live_preview_settings', $filter );
		$filtered = FrmStylesHelper::get_live_preview_settings();
		remove_filter( 'frm_style_live_preview_settings', $filter );

		$this->assertNotContains( 'title_color', $filtered );
		$this->assertContains( 'toggle_on_color', $filtered );
		$this->assertSame( array_values( array_unique( $filtered ) ), $filtered );
		$this->assertCount( count( $settings ), $filtered );

		foreach ( $filtered as $key ) {
			$this->assertIsString( $key );
		}

		add_filter( 'frm_style_live_preview_settings', '__return_null' );
		$this->assertSame( array(), FrmStylesHelper::get_live_preview_settings() );
		remove_filter( 'frm_style_live_preview_settings', '__return_null' );
	}

	/**
	 * Check the live preview settings when an older Pro version outputs style CSS without the frm_style_live_preview_settings filter.
	 *
	 * @param array<string> $excluded Settings that need new CSS from the server.
	 * @param array<string> $included Settings that still update with JavaScript.
	 *
	 * @return void
	 */
	private function assert_live_preview_settings_without_pro_filter( $excluded, $included ) {
		$callback = 'FrmProStylesController::output_single_style';

		if ( has_action( 'frm_output_single_style', $callback ) ) {
			// Pro is active in this test run, and it adds the filter.
			return;
		}

		add_action( 'frm_output_single_style', $callback );
		$settings = FrmStylesHelper::get_live_preview_settings();
		remove_action( 'frm_output_single_style', $callback );

		foreach ( $excluded as $key ) {
			$this->assertNotContains( $key, $settings );
		}

		foreach ( $included as $key ) {
			$this->assertContains( $key, $settings );
		}
	}

	/**
	 * The styler preview updates the live submit button settings with CSS variables only,
	 * so the submit button rule must read them from CSS variables.
	 */
	public function test_submit_button_rule_uses_css_vars() {
		$frm_style    = new FrmStyle();
		$post_content = $frm_style->get_defaults();

		$post_content['submit_bg_color']   = '123456';
		$post_content['submit_text_color'] = '654321';

		$_POST = array(
			'action'            => 'frm_change_styling',
			'style_name'        => 'frm_style_test',
			'frm_style_setting' => array(
				'post_content' => $post_content,
			),
		);

		$style    = '';
		$defaults = array();
		ob_start();
		include FrmAppHelper::plugin_path() . '/css/_single_theme.css.php';
		$css = ob_get_clean();

		$this->assertSame( 1, preg_match( '/\.frm_form_submit_style\s*\{([^}]*)\}/', $css, $matches ), 'The submit button rule is missing' );
		$rule = preg_replace( '/\s+/', '', $matches[1] );

		$this->assertStringContainsString( 'background:var(--submit-bg-color,#123456)', $rule );
		$this->assertStringContainsString( 'color:var(--submit-text-color,#654321)', $rule );

		$live_settings = FrmStylesHelper::get_live_preview_settings();

		foreach ( array( 'font-size', 'border-color', 'font-weight', 'border-radius', 'padding' ) as $property ) {
			$this->assertSame( 1, preg_match( '/(?:^|;)' . $property . ':var\(--(submit-[a-z-]+),/', $rule, $var_match ), $property . ' does not use a CSS variable' );
			$this->assertContains( str_replace( '-', '_', $var_match[1] ), $live_settings );
		}
	}

	/**
	 * A theme's global --font must not override the saved font on a standalone submit button,
	 * so the submit rule reads a variable that only the style wrapper declares.
	 */
	public function test_submit_font_uses_scoped_var() {
		$frm_style    = new FrmStyle();
		$post_content = $frm_style->get_defaults();

		$post_content['font']         = 'Georgia, serif';
		$post_content['submit_style'] = 0;

		$_POST = array(
			'action'            => 'frm_change_styling',
			'style_name'        => 'frm_style_test',
			'frm_style_setting' => array(
				'post_content' => $post_content,
			),
		);

		$style    = '';
		$defaults = array();
		ob_start();
		include FrmAppHelper::plugin_path() . '/css/_single_theme.css.php';
		$css = ob_get_clean();

		$this->assertSame( 1, preg_match( '/\.frm_form_submit_style\s*\{([^}]*)\}/', $css, $matches ), 'The submit button rule is missing' );
		$rule = preg_replace( '/\s+/', '', $matches[1] );
		$this->assertStringContainsString( 'font-family:var(--frm-submit-font-family,Georgia,serif)', $rule );

		// The template sets $style_class, and the wrapper rule is the only rule with that bare selector.
		$this->assertSame( 1, preg_match( '/(?:^|\})\s*\.' . preg_quote( $style_class, '/' ) . '\s*\{([^}]*)\}/', $css, $wrapper ), 'The style wrapper rule is missing' );
		$this->assertStringContainsString( '--frm-submit-font-family:var(--font);', preg_replace( '/\s+/', '', $wrapper[1] ) );
	}

	/**
	 * A style never prints a variable for an empty setting, and the default style variables are on the same element,
	 * so an empty setting must not be read through var(). The declaration keeps the empty value, as before 7.1.2.
	 *
	 * @covers FrmStylesHelper::get_css_var_or_value
	 */
	public function test_empty_settings_do_not_inherit_default_style_vars() {
		$frm_style    = new FrmStyle();
		$post_content = $frm_style->get_defaults();
		$rule_css     = array();
		$empty_keys   = array(
			'submit_bg_color',
			'submit_width',
			'submit_font_size',
			'submit_height',
			'submit_text_color',
			'submit_weight',
			'submit_border_radius',
			'submit_padding',
			'width',
			'border_color',
			'text_color',
		);

		foreach ( $empty_keys as $key ) {
			$post_content[ $key ] = '';
		}

		$post_content['submit_style'] = 0;

		$_POST = array(
			'action'            => 'frm_change_styling',
			'style_name'        => 'frm_style_test',
			'frm_style_setting' => array(
				'post_content' => $post_content,
			),
		);

		$style            = '';
		$defaults         = array();
		$pro_is_installed = true;
		ob_start();
		include FrmAppHelper::plugin_path() . '/css/_single_theme.css.php';
		$css = ob_get_clean();

		$css   = preg_replace( '/\s+/', '', $css );
		$rules = array(
			'.frm_form_submit_style{',
			'.frm_form_field.frm_left_container{',
			'.frm_form_field.frm_right_container{',
			'#frm_loading.progress-striped.progress-bar{',
			'.frm_form_field.frm_totaltextarea{',
		);

		foreach ( $rules as $selector ) {
			$this->assertSame( 1, preg_match( '/' . preg_quote( $selector, '/' ) . '([^}]*)\}/', $css, $matches ), 'The ' . $selector . ' rule is missing.' );

			foreach ( $empty_keys as $key ) {
				$message = 'An empty ' . $key . ' setting should not be read from a CSS variable in ' . $selector . '.';
				$this->assertStringNotContainsString( 'var(--' . str_replace( '_', '-', $key ), $matches[1], $message );
			}

			$rule_css[ $selector ] = $matches[1];
		}

		$this->assertStringContainsString( 'width:auto;', $rule_css['.frm_form_submit_style{'], 'An empty submit width should fall back to auto.' );
		$this->assertStringContainsString( 'font-size:;', $rule_css['.frm_form_submit_style{'], 'An empty submit font size should leave the declaration empty.' );
		$this->assertSame( 'grid-template-columns:auto;', $rule_css['.frm_form_field.frm_left_container{'], 'An empty label width should leave the label column out.' );

		$_POST = array();
	}

	/**
	 * @covers FrmStylesHelper::get_base_font_size_settings
	 */
	public function test_get_base_font_size_settings() {
		$settings = FrmStylesHelper::get_base_font_size_settings();
		$this->assertContains( 'font_size', $settings );
		$this->assertContains( 'field_font_size', $settings );

		foreach ( $settings as $key ) {
			$this->assertIsString( $key );
		}
	}
}
