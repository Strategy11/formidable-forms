<?php

/**
 * @group styles
 *
 * @covers FrmStyleCssMerger
 */
#[\PHPUnit\Framework\Attributes\Group( 'styles' )]
#[\PHPUnit\Framework\Attributes\CoversClass( FrmStyleCssMerger::class )]
class test_FrmStyleCssMerger extends FrmUnitTest {

	public function test_identical_rules_are_merged() {
		$merger = new FrmStyleCssMerger();
		$merger->add_style( 'frm_style_a', ".frm_style_a.with_frm_style{--color:red;}\n.frm_style_a.with_frm_style .frm_label{color:var(--color);}" );
		$merger->add_style( 'frm_style_b', ".frm_style_b.with_frm_style{--color:blue;}\n.frm_style_b.with_frm_style .frm_label{color:var(--color);}" );

		$css = $merger->get_css();

		$this->assertStringContainsString( '[class*=frm_style_].with_frm_style .frm_label{color:var(--color);}', $css );
		$this->assertStringContainsString( '.frm_style_a.with_frm_style{--color:red;}', $css );
		$this->assertStringContainsString( '.frm_style_b.with_frm_style{--color:blue;}', $css );
		$this->assertSame( 1, substr_count( $css, '.frm_label' ) );
	}

	public function test_field_alternatives_share_the_style_wrapper() {
		$merger = new FrmStyleCssMerger();

		foreach ( array( 'a', 'b' ) as $name ) {
			$prefix = '.frm_style_' . $name . '.with_frm_style .field ';
			$parts  = array( 'input:not(:focus)', 'select:not(:focus)', '.editor iframe', '.captcha iframe', '.other input:focus' );
			$css    = $prefix . implode( ',' . $prefix, $parts ) . '{color:red;}';
			$merger->add_style( 'frm_style_' . $name, $css );

			if ( 'a' === $name ) {
				$this->assertStringNotContainsString( ':is(', $merger->get_css() );
			}
		}

		$prefix   = '[class*=frm_style_].with_frm_style .field ';
		$expected = $prefix . ':is(input,select):not(:focus),' . $prefix . ':is(.editor,.captcha) iframe,' . $prefix . ".other input:focus{color:red;}\n";
		$this->assertSame( $expected, $merger->get_css() );
	}

	public function test_input_type_alternatives_keep_focus_and_error_scopes() {
		$merger = new FrmStyleCssMerger();

		foreach ( array( 'a', 'b' ) as $name ) {
			$class = 'frm_style_' . $name;
			$scope = '.' . $class . '.with_frm_style .frm_blank_field ';
			$merger->add_style( $class, $scope . 'input[type=text],' . $scope . 'input[type=url],' . $scope . 'input[type=email]:focus{color:red;}' );
		}

		$scope = '[class*=frm_style_].with_frm_style .frm_blank_field ';
		$this->assertSame( $scope . 'input:is([type=text],[type=url]),' . $scope . "input[type=email]:focus{color:red;}\n", $merger->get_css() );
	}

	public function test_loading_button_keeps_its_plain_branch_and_groups_only_states() {
		$merger = new FrmStyleCssMerger();

		foreach ( array( 'a', 'b' ) as $name ) {
			$class = 'frm_style_' . $name;
			$scope = '.' . $class . '.with_frm_style .frm_loading_form .frm_button_submit';
			$merger->add_style( $class, $scope . ',' . $scope . ':hover,' . $scope . ':active,' . $scope . ':focus{color:transparent !important;}' );
		}

		$scope = '[class*=frm_style_].with_frm_style .frm_loading_form .frm_button_submit';
		$this->assertSame( $scope . ',' . $scope . ":is(:hover,:active,:focus){color:transparent !important;}\n", $merger->get_css() );
	}

	public function test_repeated_class_only_matches_siblings_with_the_same_style() {
		$merger = new FrmStyleCssMerger();
		$merger->add_style( 'frm_style_a', '.frm_style_a + .frm_style_a{color:red;}' );
		$merger->add_style( 'frm_style_b', '.frm_style_b + .frm_style_b{color:red;}' );

		$this->assertSame( ".frm_style_a + .frm_style_a,.frm_style_b + .frm_style_b{color:red;}\n", $merger->get_css() );
	}

	public function test_rules_that_differ_by_important_are_not_merged() {
		$merger = new FrmStyleCssMerger();
		$merger->add_style( 'frm_style_a', '.frm_style_a.with_frm_style .frm_label{color:var(--color);}' );
		$merger->add_style( 'frm_style_b', '.frm_style_b.with_frm_style .frm_label{color:var(--color) !important;}' );
		$merger->add_style( 'frm_style_c', '.frm_style_c.with_frm_style .frm_label{color:var(--color) !important;}' );

		$css = $merger->get_css();

		$this->assertStringContainsString( '.frm_style_a.with_frm_style .frm_label{color:var(--color);}', $css );
		$this->assertStringContainsString( ':is(.frm_style_b,.frm_style_c).with_frm_style .frm_label{color:var(--color) !important;}', $css );
	}

	public function test_each_style_keeps_its_rule_order() {
		$merger = new FrmStyleCssMerger();
		$merger->add_style( 'frm_style_a', '.frm_style_a .one{color:red;} .frm_style_a .two{color:blue;}' );
		$merger->add_style( 'frm_style_b', '.frm_style_b .two{color:blue;} .frm_style_b .one{color:red;}' );

		// Style b prints the rules in the other order, so only one of them can be shared
		// without reordering a style. Style b's .two stays separate, before the shared .one.
		$expected = ".frm_style_b .two{color:blue;}\n:is(.frm_style_a,.frm_style_b) .one{color:red;}\n.frm_style_a .two{color:blue;}\n";

		$this->assertSame( $expected, $merger->get_css() );
	}

	public function test_only_the_last_copy_of_an_unscoped_rule_is_kept() {
		$merger = new FrmStyleCssMerger();
		$merger->add_style( 'frm_style_a', '.frm_total input{font-size:32px;} .frm_style_a .x{color:red;}' );
		$merger->add_style( 'frm_style_b', '.frm_total input{font-size:32px;} .frm_style_b .x{color:red;}' );

		$this->assertSame( 1, substr_count( $merger->get_css(), '.frm_total input{font-size:32px;}' ) );
	}

	public function test_common_variable_declarations_keep_their_exact_style_scope() {
		$merger = new FrmStyleCssMerger();
		$common = '--hover-background:var(--button-background, #4488bb);--font:Arial, sans-serif;--content:"x;y";';

		foreach ( array( 'a', 'b', 'c' ) as $name ) {
			$class = 'frm_style_' . $name;
			$merger->add_style( $class, '.' . $class . '.with_frm_style{' . $common . '--variant:' . $name . ';}' );
		}

		$css = $merger->get_css();
		$this->assertStringContainsString( '.frm_style_a.with_frm_style,.frm_style_b.with_frm_style,.frm_style_c.with_frm_style{' . $common . '}', $css );
		$this->assertSame( 1, substr_count( $css, '--hover-background:' ) );

		foreach ( array( 'a', 'b', 'c' ) as $name ) {
			$this->assertStringContainsString( '.frm_style_' . $name . '.with_frm_style{--variant:' . $name . ';}', $css );
		}
	}

	public function test_variable_group_preserves_missing_values_and_different_priorities() {
		$merger = new FrmStyleCssMerger();
		$common = '--shared-font-family:system-ui,Helvetica,Arial,sans-serif;--shared-color:var(--field-color, #123456);';
		$merger->add_style( 'frm_style_a', '.frm_style_a.with_frm_style{' . $common . '--label:red !important;--accent:blue;}' );
		$merger->add_style( 'frm_style_b', '.frm_style_b.with_frm_style{' . $common . '--label:red;}' );

		$this->assertSame(
			'.frm_style_a.with_frm_style,.frm_style_b.with_frm_style{' . $common . "}\n"
			. ".frm_style_a.with_frm_style{--label:red !important;--accent:blue;}\n"
			. ".frm_style_b.with_frm_style{--label:red;}\n",
			$merger->get_css()
		);
	}

	public function test_variable_fallback_declarations_stay_in_order() {
		$merger  = new FrmStyleCssMerger();
		$common  = '--shared-font-family:system-ui,Helvetica,Arial,sans-serif;--shared-border:1px solid var(--border-color, #cccccc);';
		$common .= '--shared-shadow:0 1px 2px rgba(0, 0, 0, 0.15);';

		foreach ( array( 'a', 'b' ) as $name ) {
			$class = 'frm_style_' . $name;
			$merger->add_style( $class, '.' . $class . '.with_frm_style{' . $common . '--color:red !important;--color:blue;--name:' . $name . ';}' );
		}

		$css = $merger->get_css();

		foreach ( array( 'a', 'b' ) as $name ) {
			$this->assertStringContainsString( '.frm_style_' . $name . '.with_frm_style{' . $common . '--color:red !important;--color:blue;--name:' . $name . ';}', $css );
		}
		$this->assertStringNotContainsString( ',.frm_style_b.with_frm_style{', $css );
	}

	public function test_variable_blocks_with_escapes_keep_their_original_form() {
		$merger = new FrmStyleCssMerger();
		$common = '--shared-font-family:system-ui,Helvetica,Arial,sans-serif;--shared-border:1px solid var(--border-color, #cccccc);';
		$bodies = array();

		foreach ( array( 'a', 'b' ) as $name ) {
			$class = 'frm_style_' . $name;
			// The escaped quote keeps the rest of the block inside one string value.
			$bodies[ $name ] = '.' . $class . '.with_frm_style{' . $common . '--content:"x\\";--name:' . $name . ';--end:\\"";}';
			$merger->add_style( $class, $bodies[ $name ] );
		}

		$css = $merger->get_css();

		foreach ( $bodies as $body ) {
			$this->assertStringContainsString( $body, $css );
		}
	}

	public function test_variable_group_is_skipped_when_it_is_not_shorter() {
		$merger = new FrmStyleCssMerger();
		$merger->add_style( 'frm_style_a', '.frm_style_a.with_frm_style{--a:1;--b:x;}' );
		$merger->add_style( 'frm_style_b', '.frm_style_b.with_frm_style{--a:1;--b:y;}' );

		$this->assertSame(
			".frm_style_a.with_frm_style{--a:1;--b:x;}\n.frm_style_b.with_frm_style{--a:1;--b:y;}\n",
			$merger->get_css()
		);
	}

	public function test_rules_in_media_queries_are_merged_inside_the_query() {
		$merger = new FrmStyleCssMerger();
		$merger->add_style( 'frm_style_a', '@media (max-width:600px){.frm_style_a .x{width:100%;}}' );
		$merger->add_style( 'frm_style_b', '@media (max-width:600px){.frm_style_b .x{width:100%;}}' );

		$this->assertSame( "@media (max-width:600px){:is(.frm_style_a,.frm_style_b) .x{width:100%;}\n}\n", $merger->get_css() );
	}

	public function test_keyframes_with_the_same_name_stay_separate_blocks() {
		$merger = new FrmStyleCssMerger();
		$merger->add_style( 'frm_style_a', '@keyframes foo{0%{opacity:0;}50%{opacity:1;}100%{opacity:0;}} .frm_style_a .x{animation:foo 1s;}' );
		$merger->add_style( 'frm_style_b', '@keyframes foo{0%{opacity:0;}100%{opacity:1;}} .frm_style_b .x{animation:foo 1s;}' );

		// The last @keyframes foo block replaces the earlier one, so style b's block must not include style a's 50% frame.
		$expected  = "@keyframes foo{0%{opacity:0;}\n50%{opacity:1;}\n100%{opacity:0;}\n}\n@keyframes foo{0%{opacity:0;}\n100%{opacity:1;}\n}\n";
		$expected .= ":is(.frm_style_a,.frm_style_b) .x{animation:foo 1s;}\n";

		$this->assertSame( $expected, $merger->get_css() );
	}

	public function test_style_with_rules_in_another_style_css_is_not_merged() {
		$merger = new FrmStyleCssMerger();
		$merger->add_style( 'frm_style_a', '.frm_style_a .x{color:red;} .frm_style_b .x{color:green;}' );
		$merger->add_style( 'frm_style_b', '.frm_style_b .x{color:red;}' );
		$merger->add_style( 'frm_style_c', '.frm_style_c .x{color:red;}' );

		// Style b's own rule must stay after the rule style a prints for it, so style b keeps the red color.
		// Style c's rule has the same specificity as that rule, so it stays after it too.
		$expected = ".frm_style_a .x{color:red;}\n.frm_style_b .x{color:green;}\n.frm_style_b .x{color:red;}\n.frm_style_c .x{color:red;}\n";

		$this->assertSame( $expected, $merger->get_css() );
	}

	public function test_rule_naming_another_style_is_not_merged() {
		$merger = new FrmStyleCssMerger();
		$merger->add_style( 'frm_style_a', '.frm_style_a .frm_style_b .x{color:red;}' );
		$merger->add_style( 'frm_style_b', '.frm_style_b .x{color:green;}' );
		$merger->add_style( 'frm_style_c', '.frm_style_c .frm_style_b .x{color:red;}' );

		// The rules that name style b are more specific than style b's own rule, so they win in any order.
		// Style c's copy stays after style a's, which it competes with.
		$expected = ".frm_style_b .x{color:green;}\n.frm_style_a .frm_style_b .x{color:red;}\n.frm_style_c .frm_style_b .x{color:red;}\n";

		$this->assertSame( $expected, $merger->get_css() );
	}

	public function test_style_class_in_quoted_attribute_value_is_not_rewritten() {
		$merger = new FrmStyleCssMerger();
		$merger->add_style( 'frm_style_a', '.frm_style_a [data-k=".frm_style_a"]{color:red;}' );
		$merger->add_style( 'frm_style_b', '.frm_style_b [data-k=".frm_style_b"]{color:red;}' );

		$expected = ".frm_style_a [data-k=\".frm_style_a\"]{color:red;}\n.frm_style_b [data-k=\".frm_style_b\"]{color:red;}\n";

		$this->assertSame( $expected, $merger->get_css() );
	}

	public function test_css_with_layer_blocks_is_printed_unchanged() {
		$merger = new FrmStyleCssMerger();
		$merger->add_style( 'frm_style_a', '@layer base{.frm_style_a .x{color:red;}} @layer over{.frm_style_a .x{color:blue;}}' );
		$merger->add_style( 'frm_style_b', '@layer over{.frm_style_b .x{color:blue;}} @layer base{.frm_style_b .x{color:red;}}' );

		// The first block for each layer sets the layer order, so style b's over block must not move ahead of style a's base block.
		$expected  = '@layer base{.frm_style_a .x{color:red;}} @layer over{.frm_style_a .x{color:blue;}}' . "\n";
		$expected .= '@layer over{.frm_style_b .x{color:blue;}} @layer base{.frm_style_b .x{color:red;}}';

		$this->assertSame( $expected, $merger->get_css() );
	}

	public function test_unsupported_css_is_printed_unchanged() {
		$merger = new FrmStyleCssMerger();
		$merger->add_style( 'frm_style_a', '.frm_style_a .x::before{content:"{";}' );
		$merger->add_style( 'frm_style_b', '.frm_style_b .x::before{content:"{";}' );

		$this->assertSame( ".frm_style_a .x::before{content:\"{\";}\n.frm_style_b .x::before{content:\"{\";}", $merger->get_css() );
	}

	public function test_generated_stylesheet_merges_style_rules() {
		$default_style = ( new FrmStyle() )->get_default_style();
		$this->factory->post->create(
			array(
				'post_type'    => FrmStylesController::$post_type,
				'post_status'  => 'publish',
				'post_name'    => 'merge-test',
				'post_content' => FrmAppHelper::prepare_and_encode( $default_style->post_content ),
			)
		);
		wp_cache_flush();

		// Per form styles are only printed with Pro.
		add_filter( 'frm_pro_installed', '__return_true' );

		try {
			$css = FrmStyleCssCache::compile( new FrmStyle() );
		} finally {
			remove_filter( 'frm_pro_installed', '__return_true' );
		}

		// The rule is shared by both styles, so it uses the short selector that matches any style.
		$both_styles = '[class*=frm_style_].with_frm_style';

		$this->assertStringContainsString( $both_styles . ' .frm_form_field.frm_left_container{', $css );
		$this->assertStringNotContainsString( '.frm_style_merge-test.with_frm_style .frm_form_field.frm_left_container', $css );
	}

	public function test_combo_validation_shares_normal_css_and_scopes_important_css() {
		$frm_style = new FrmStyle();
		$settings  = $frm_style->get_default_style()->post_content;

		foreach ( array(
			'combo-normal'    => 0,
			'combo-important' => 1,
		) as $name => $important ) {
			$settings['important_style'] = $important;
			$this->factory->post->create(
				array(
					'post_type'    => FrmStylesController::$post_type,
					'post_status'  => 'publish',
					'post_name'    => $name,
					'post_content' => FrmAppHelper::prepare_and_encode( $settings ),
				)
			);
		}

		wp_cache_flush();
		add_filter( 'frm_pro_installed', '__return_true' );

		try {
			$css = FrmStyleCssCache::compile( $frm_style );
		} finally {
			remove_filter( 'frm_pro_installed', '__return_true' );
		}

		$subfield = ' .frm_blank_field .frm_combo_inputs_container > .frm_form_field:not(.frm_blank_field) ';
		$input    = $subfield . 'input:not(:focus)';
		$this->assertSame( 1, preg_match_all( '/(?:^|})\s*\.with_frm_style\.with_frm_style' . preg_quote( $input, '/' ) . '/', $css ) );
		$this->assertStringNotContainsString( '.frm_style_combo-normal.with_frm_style' . $input, $css );
		$important = preg_quote( '.frm_style_combo-important.with_frm_style' . $input, '/' );
		$this->assertMatchesRegularExpression( '/' . $important . '[^{]*\{\s*color:var\(--text-color\) !important;/', $css );
	}

	public function test_combo_validation_use_one_important_rule_when_all_styles_are_important() {
		$frm_style                   = $this->getMockBuilder( FrmStyle::class )->onlyMethods( array( 'get_all' ) )->getMock();
		$default                     = ( new FrmStyle() )->get_default_style();
		$settings                    = $default->post_content;
		$settings['important_style'] = 1;
		$default->post_content       = $settings;
		$other                       = clone $default;
		$other->menu_order           = 0;
		$other->post_name            = 'also-important';
		$frm_style->expects( $this->atLeastOnce() )->method( 'get_all' )->willReturn( array( $default, $other ) );

		add_filter( 'frm_pro_installed', '__return_true' );

		try {
			$css = FrmStyleCssCache::compile( $frm_style );
		} finally {
			remove_filter( 'frm_pro_installed', '__return_true' );
		}

		$selector = '.frm_blank_field .frm_combo_inputs_container > .frm_form_field:not(.frm_blank_field) select:not(:focus)';
		$pattern  = '/' . preg_quote( $selector, '/' ) . '[^{]*\{\s*color:var\([^)]+\)\s*(!important)?;/';
		$this->assertSame( 1, preg_match_all( $pattern, $css, $matches ) );
		$this->assertSame( '!important', $matches[1][0] );
		$this->assertStringContainsString( '.with_frm_style.with_frm_style ' . $selector, $css );
	}

	public function test_control_styles_share_normal_declarations_and_keep_important_overrides() {
		$frm_style = new FrmStyle();
		$settings  = $frm_style->get_default_style()->post_content;

		foreach ( array( 'ordinary', 'important' ) as $priority ) {
			$settings['important_style'] = 'important' === $priority;
			$this->factory->post->create(
				array(
					'post_type'    => FrmStylesController::$post_type,
					'post_status'  => 'publish',
					'post_name'    => 'control-' . $priority,
					'post_content' => FrmAppHelper::prepare_and_encode( $settings ),
				)
			);
		}

		wp_cache_flush();
		add_filter( 'frm_pro_installed', '__return_true' );

		try {
			$css = FrmStyleCssCache::compile( $frm_style );
		} finally {
			remove_filter( 'frm_pro_installed', '__return_true' );
		}

		$shared_rules = array(
			array(
				'.with_frm_style.with_frm_style .frm_inline_container.frm_dynamic_select_container .frm_data_container,',
				'.with_frm_style.with_frm_style .frm_inline_container.frm_dynamic_select_container .frm_opt_container{',
				'display:inline;',
			),
			array( '.with_frm_style.with_frm_style .frm_pos_right{', 'display:inline;', 'width:var(--width);' ),
			array( '.with_frm_style.with_frm_style .frm_none_container .frm_primary_label,', '.with_frm_style.with_frm_style .frm_pos_none{', 'display:none;' ),
			array( '.with_frm_style.with_frm_style input::placeholder,', '.with_frm_style.with_frm_style textarea::placeholder{', 'color:var(--text-color-disabled);' ),
			array(
				'.with_frm_style.with_frm_style .frm_default,',
				'.with_frm_style.with_frm_style input.frm_default,',
				'.with_frm_style.with_frm_style textarea.frm_default,',
				'.with_frm_style.with_frm_style select.frm_default,',
			),
		);

		foreach ( $shared_rules as $parts ) {
			$quoted  = array_map(
				static function ( $part ) {
					return str_replace( '\\{', '\\s*\\{', preg_quote( $part, '/' ) );
				},
				$parts
			);
			$pattern = '/(?:^|\})\s*' . implode( '\s*', $quoted ) . '/';
			$this->assertSame( 1, preg_match_all( $pattern, $css ), 'Expected one shared rule starting with ' . $parts[0] );
		}
		$this->assertSame( 1, preg_match_all( '/,\s*\.with_frm_style\.with_frm_style \.placeholder\s*\{\s*color:var\(--text-color-disabled\);/', $css ) );

		$selectors = array(
			'input::placeholder',
			'input.frm_default',
			'.frm_pos_right',
			'.frm_pos_none',
			'.frm_inline_container.frm_dynamic_select_container .frm_data_container',
		);

		foreach ( $selectors as $selector ) {
			$this->assertStringNotContainsString( '.frm_style_control-ordinary.with_frm_style ' . $selector, $css );
		}

		$pattern = '/\.frm_style_control-important\.with_frm_style textarea::placeholder\s*\{\s*color:var\(--text-color-disabled\) !important;/';
		$this->assertMatchesRegularExpression( $pattern, $css );
	}

	public function test_control_styles_use_one_important_rule_when_all_styles_are_important() {
		$frm_style                   = $this->getMockBuilder( FrmStyle::class )->onlyMethods( array( 'get_all' ) )->getMock();
		$default                     = ( new FrmStyle() )->get_default_style();
		$settings                    = $default->post_content;
		$settings['important_style'] = 1;
		$default->post_content       = $settings;
		$other                       = clone $default;
		$other->menu_order           = 0;
		$other->post_name            = 'also-important';
		$frm_style->expects( $this->atLeastOnce() )->method( 'get_all' )->willReturn( array( $default, $other ) );

		add_filter( 'frm_pro_installed', '__return_true' );

		try {
			$css = FrmStyleCssCache::compile( $frm_style );
		} finally {
			remove_filter( 'frm_pro_installed', '__return_true' );
		}

		$selector = 'textarea::placeholder';
		$pattern  = '/' . preg_quote( $selector, '/' ) . '[^{]*\{\s*color:var\([^)]+\)\s*(!important)?;/';
		$this->assertSame( 1, preg_match_all( $pattern, $css, $matches ) );
		$this->assertSame( '!important', $matches[1][0] );
		$this->assertStringContainsString( '.with_frm_style.with_frm_style ' . $selector, $css );
	}

	public function test_theme_css_included_directly_is_not_merged() {
		$default_style = ( new FrmStyle() )->get_default_style();
		$this->factory->post->create(
			array(
				'post_type'    => FrmStylesController::$post_type,
				'post_status'  => 'publish',
				'post_name'    => 'merge-test',
				'post_content' => FrmAppHelper::prepare_and_encode( $default_style->post_content ),
			)
		);
		wp_cache_flush();
		add_filter( 'frm_pro_installed', '__return_true' );

		// The PDF add-on includes the template this way, and its renderer drops :is() rules.
		$frm_style = new FrmStyle();
		$defaults  = $frm_style->get_defaults();
		// Skips the Content-type header. It does not turn merging on.
		$saving = true;
		ob_start();

		try {
			include FrmAppHelper::plugin_path() . '/css/custom_theme.css.php';
		} finally {
			$css = (string) ob_get_clean();
			remove_filter( 'frm_pro_installed', '__return_true' );
		}

		$this->assertStringNotContainsString( ',.frm_style_merge-test).with_frm_style', $css );
		$this->assertMatchesRegularExpression( '/\.frm_style_merge-test\.with_frm_style \.frm_form_field\.frm_left_container\s*\{/', $css );
	}

	public function test_later_styles_do_not_merge_ahead_of_custom_css() {
		$merger = new FrmStyleCssMerger();
		$merger->add_style( 'frm_style_a', '.frm_style_a .frm_primary_label{color:blue;} .frm_forms .frm_primary_label{color:red;}' );
		$merger->add_style( 'frm_style_b', '.frm_style_b .frm_primary_label{color:blue;}' );
		$merger->add_style( 'frm_style_c', '.frm_style_c .frm_primary_label{color:blue;}' );

		// Style a's custom rule has the same specificity, so style b and c's blue rules must stay after it.
		// They can still be combined with each other.
		$expected  = ".frm_style_a .frm_primary_label{color:blue;}\n.frm_forms .frm_primary_label{color:red;}\n";
		$expected .= ":is(.frm_style_b,.frm_style_c) .frm_primary_label{color:blue;}\n";

		$this->assertSame( $expected, $merger->get_css() );
	}

	public function test_later_styles_merge_ahead_of_custom_css_that_cannot_compete() {
		$merger = new FrmStyleCssMerger();
		$merger->add_style( 'frm_style_a', '.frm_style_a .frm_primary_label{color:blue;} .frm_forms .frm_primary_label{margin:0;} #x .frm_primary_label{color:red;}' );
		$merger->add_style( 'frm_style_b', '.frm_style_b .frm_primary_label{color:blue;}' );

		// The custom rules set another property or are more specific, so the cascade is the same either way.
		$this->assertStringContainsString( ':is(.frm_style_a,.frm_style_b) .frm_primary_label{color:blue;}', $merger->get_css() );
	}

	public function test_later_styles_do_not_merge_ahead_of_a_shorthand_custom_rule() {
		$merger = new FrmStyleCssMerger();
		$merger->add_style( 'frm_style_a', '.frm_style_a .frm_primary_label{line-height:1.3;} .frm_forms .frm_primary_label{font:12px Arial;}' );
		$merger->add_style( 'frm_style_b', '.frm_style_b .frm_primary_label{line-height:1.3;}' );

		// The font shorthand resets line-height, so style b's line-height must stay after it to win.
		$expected  = ".frm_style_a .frm_primary_label{line-height:1.3;}\n.frm_forms .frm_primary_label{font:12px Arial;}\n";
		$expected .= ".frm_style_b .frm_primary_label{line-height:1.3;}\n";

		$this->assertSame( $expected, $merger->get_css() );
	}

	/**
	 * @dataProvider competing_properties_provider
	 *
	 * @param string $custom_property The property set by the custom rule that is not scoped to a style.
	 * @param string $style_property  The property each style sets.
	 */
	#[\PHPUnit\Framework\Attributes\DataProvider( 'competing_properties_provider' )]
	public function test_later_styles_do_not_merge_ahead_of_a_competing_alias( $custom_property, $style_property ) {
		$merger = new FrmStyleCssMerger();
		$merger->add_style( 'frm_style_a', '.frm_style_a .x{' . $style_property . ':1px;} .frm_forms .x{' . $custom_property . ':2px;}' );
		$merger->add_style( 'frm_style_b', '.frm_style_b .x{' . $style_property . ':1px;}' );

		$css = $merger->get_css();

		$this->assertStringNotContainsString( ':is(', $css );
		$this->assertStringEndsWith( '.frm_style_b .x{' . $style_property . ':1px;}' . "\n", $css );
	}

	/**
	 * @return array<string, array<string>>
	 */
	public static function competing_properties_provider() {
		return array(
			'inline-size and width'    => array( 'inline-size', 'width' ),
			'inset and left'           => array( 'inset-inline-start', 'left' ),
			'gap and row-gap'          => array( 'gap', 'row-gap' ),
			'columns and column-count' => array( 'columns', 'column-count' ),
			'place and align'          => array( 'place-items', 'align-items' ),
			'white-space and wrap'     => array( 'white-space', 'text-wrap-mode' ),
			'overflow-wrap and alias'  => array( 'overflow-wrap', 'word-wrap' ),
			'break and page-break'     => array( 'break-before', 'page-break-before' ),
		);
	}

	public function test_custom_css_scoped_to_its_style_is_merged() {
		$merger = new FrmStyleCssMerger();
		$merger->add_style( 'frm_style_a', '.frm_style_a .x{color:blue;} .frm_repeat_buttons .frm_style_a .frm_button{color:red;}' );
		$merger->add_style( 'frm_style_b', '.frm_style_b .x{color:blue;} .frm_repeat_buttons .frm_style_b .frm_button{color:red;}' );

		$expected = ":is(.frm_style_a,.frm_style_b) .x{color:blue;}\n.frm_repeat_buttons :is(.frm_style_a,.frm_style_b) .frm_button{color:red;}\n";

		$this->assertSame( $expected, $merger->get_css() );
	}

	public function test_specificity_of_functional_pseudo_classes() {
		$specificity = array( 'FrmCssSelectorHelper', 'get_specificity' );

		$this->assertSame( '1,0,1', $specificity( ':is(.a,#b) span' ) );
		$this->assertSame( '0,1,0', $specificity( ':where(.a) .b' ) );
		$this->assertSame( '0,3,2', $specificity( '.ps-cards :is(.frm_radio,.frm_checkbox) > label:has(input:checked)' ) );
		$this->assertSame( '0,2,1', $specificity( 'li:nth-child(2n of .x)' ) );
		$this->assertSame( '0,1,1', $specificity( 'input[type="submit"]' ) );
		$this->assertSame( '0,0,2', $specificity( 'a::before' ) );
		$this->assertSame( '*', $specificity( ':host(.x)' ) );
	}

	public function test_selector_with_quotes_is_still_merged() {
		$merger = new FrmStyleCssMerger();
		$merger->add_style( 'frm_style_a', '.frm_style_a input[type="button"]{color:red;}' );
		$merger->add_style( 'frm_style_b', '.frm_style_b input[type="button"]{color:red;}' );

		$this->assertSame( ":is(.frm_style_a,.frm_style_b) input[type=\"button\"]{color:red;}\n", $merger->get_css() );
	}

	public function test_global_part_of_a_mixed_selector_list_keeps_the_last_style_values() {
		$merger = new FrmStyleCssMerger();
		$merger->add_style( 'frm_style_a', '.frm_style_a input[type=submit], .frm_form_submit_style{color:red;}' );
		$merger->add_style( 'frm_style_b', '.frm_style_b input[type=submit], .frm_form_submit_style{color:blue;}' );
		$merger->add_style( 'frm_style_c', '.frm_style_c input[type=submit], .frm_form_submit_style{color:red;}' );

		$css = $merger->get_css();

		$this->assertStringContainsString( ':is(.frm_style_a,.frm_style_c) input[type=submit]{color:red;}', $css );

		// Before merging, style c printed .frm_form_submit_style last, so its red must still come after style b's blue.
		$blue = strpos( $css, '.frm_form_submit_style{color:blue;}' );
		$red  = strrpos( $css, '.frm_form_submit_style{color:red;}' );
		$this->assertNotFalse( $blue );
		$this->assertGreaterThan( $blue, $red );
	}

	public function test_negated_style_class_keeps_its_meaning() {
		$merger = new FrmStyleCssMerger();
		$merger->add_style( 'frm_style_a', '.x:not(.frm_style_a) .y{color:red;}' );
		$merger->add_style( 'frm_style_b', '.x:not(.frm_style_b) .y{color:red;}' );

		// .x:not(:is(.frm_style_a,.frm_style_b)) .y would match far less than the two original rules.
		$this->assertSame( ".x:not(.frm_style_a) .y{color:red;}\n.x:not(.frm_style_b) .y{color:red;}\n", $merger->get_css() );
	}

	public function test_selector_list_with_commas_inside_parentheses_is_not_split() {
		$merger = new FrmStyleCssMerger();
		$merger->add_style( 'frm_style_a', '.frm_style_a :is(.p,.q), .frm_style_a .r{color:red;}' );
		$merger->add_style( 'frm_style_b', '.frm_style_b :is(.p,.q), .frm_style_b .r{color:red;}' );

		$this->assertSame( ":is(.frm_style_a,.frm_style_b) :is(.p,.q), :is(.frm_style_a,.frm_style_b) .r{color:red;}\n", $merger->get_css() );
	}

	/**
	 * An unscoped rule from a later style applies to the earlier style's forms too, so it must stay after
	 * any earlier style rule it competes with, or it changes how the earlier style's forms look.
	 */
	public function test_unscoped_rule_from_later_style_stays_after_earlier_style_rules() {
		$merger = new FrmStyleCssMerger();
		$merger->add_style( 'frm_style_a', ".frm_style_a .p{margin:0}\n.frm_style_a .frm_section_heading{margin-top:10px}" );
		$merger->add_style( 'frm_style_b', ".frm_style_b .p{margin:0}\n.frm_forms .frm_section_heading{margin-top:0}\n.frm_style_b .frm_section_heading{margin-top:10px}" );

		$expected  = ":is(.frm_style_a,.frm_style_b) .p{margin:0}\n";
		$expected .= ".frm_style_a .frm_section_heading{margin-top:10px}\n";
		$expected .= ".frm_forms .frm_section_heading{margin-top:0}\n";
		$expected .= ".frm_style_b .frm_section_heading{margin-top:10px}\n";

		$this->assertSame( $expected, $merger->get_css(), 'The unscoped rule from style b should be printed after the style a rule it competes with.' );
	}

	public function test_inline_margin_keeps_the_two_wrapper_patterns_separate() {
		$merger = new FrmStyleCssMerger();

		foreach ( array( 'a', 'b' ) as $style ) {
			$class = 'frm_style_' . $style;
			$first = '.' . $class . '.with_frm_style.frm_inline_form .frm_submit ';
			$other = '.' . $class . '.with_frm_style .frm_submit.frm_inline_submit ';
			// The inline-submit class is on the submit container in the second pair.
			$merger->add_style( $class, $first . 'input,' . $first . 'button,' . $other . 'input,' . $other . 'button{margin:0 !important;}' );
		}

		$scope = '[class*=frm_style_].with_frm_style';
		$this->assertSame(
			$scope . '.frm_inline_form .frm_submit :is(input,button),' . $scope . " .frm_submit.frm_inline_submit :is(input,button){margin:0 !important;}\n",
			$merger->get_css()
		);
	}

	public function test_rule_shared_by_most_styles_leaves_out_the_others() {
		$merger = new FrmStyleCssMerger();

		foreach ( array( 'alpha-style', 'beta-style', 'gamma-style', 'delta-style' ) as $name ) {
			$color = 'delta-style' === $name ? 'blue' : 'red';
			$merger->add_style( 'frm_style_' . $name, '.frm_style_' . $name . '.with_frm_style .x{color:' . $color . ';}' );
		}

		// Naming the one style left out is shorter than listing the three that share the rule.
		// :not(:where()) adds no specificity, so the rule keeps the specificity of one class.
		$expected  = "[class*=frm_style_]:not(:where(.frm_style_delta-style)).with_frm_style .x{color:red;}\n";
		$expected .= ".frm_style_delta-style.with_frm_style .x{color:blue;}\n";

		$this->assertSame( $expected, $merger->get_css() );
	}

	public function test_short_style_selector_is_only_used_with_the_style_wrapper_class() {
		$merger = new FrmStyleCssMerger();
		$merger->add_style( 'frm_style_a', '.frm_style_a .x, .frm_style_a.with_frm_style .y{color:red;}' );
		$merger->add_style( 'frm_style_b', '.frm_style_b .x, .frm_style_b.with_frm_style .y{color:red;}' );

		// Other elements could have a class that starts with frm_style_, so .x keeps the style list.
		$this->assertSame( ":is(.frm_style_a,.frm_style_b) .x, :is(.frm_style_a,.frm_style_b).with_frm_style .y{color:red;}\n", $merger->get_css() );
	}

	public function test_global_rule_overridden_by_a_later_copy_does_not_block_merging() {
		$merger = new FrmStyleCssMerger();

		$fallbacks = array(
			'a' => '#111',
			'b' => '#222',
			'c' => '#333',
		);

		foreach ( $fallbacks as $name => $fallback ) {
			$class  = '.frm_style_' . $name . '.with_frm_style';
			$global = '.frm_form_submit_style{color:var(--c,' . $fallback . ');}';
			$merger->add_style( 'frm_style_' . $name, $class . ' .p{color:var(--c);} ' . $global . ' ' . $class . ' .q{color:var(--c);}' );
		}

		// Only style c's copy of the global rule takes effect, so the earlier copies are dropped
		// and the style rules after them are shared by every style.
		$expected  = "[class*=frm_style_].with_frm_style .p{color:var(--c);}\n";
		$expected .= ".frm_form_submit_style{color:var(--c,#333);}\n";
		$expected .= "[class*=frm_style_].with_frm_style .q{color:var(--c);}\n";

		$this->assertSame( $expected, $merger->get_css() );
	}

	public function test_global_rule_is_kept_when_a_later_copy_does_not_override_it() {
		$merger = new FrmStyleCssMerger();
		$merger->add_style( 'frm_style_a', '.frm_form_submit_style{color:var(--c,#111) !important;width:var(--w,100%);}' );
		$merger->add_style( 'frm_style_b', '.frm_form_submit_style{color:var(--c,#222);width:var(--w,50%);}' );
		$merger->add_style( 'frm_style_c', '.frm_form_submit_style{color:var(--c,#333);}' );

		$css = $merger->get_css();

		// Style a's important color still wins over the later normal colors.
		$this->assertStringContainsString( '.frm_form_submit_style{color:var(--c,#111) !important;width:var(--w,100%);}', $css );
		// Style b's width is not set again by style c.
		$this->assertStringContainsString( '.frm_form_submit_style{color:var(--c,#222);width:var(--w,50%);}', $css );
		$this->assertStringContainsString( '.frm_form_submit_style{color:var(--c,#333);}', $css );
	}

	public function test_global_rule_is_kept_when_a_later_copy_has_another_value_form() {
		$merger = new FrmStyleCssMerger();
		$merger->add_style( 'frm_style_a', '.frm_form_fields_active_style{box-shadow:0 0 5px rgba(1,2,3,0.6);}' );
		$merger->add_style( 'frm_style_b', '.frm_form_fields_active_style{box-shadow:0 0 5px color-mix(in sRGB, var(--c) 60%, transparent);}' );

		// A browser that can't read color-mix() drops the later copy and still uses the earlier one.
		$this->assertSame( 2, substr_count( $merger->get_css(), '.frm_form_fields_active_style{' ) );
	}

	public function test_merging_can_be_turned_off() {
		$merger = new FrmStyleCssMerger();
		$merger->add_style( 'frm_style_a', '.frm_style_a .x{color:red;}' );
		$merger->add_style( 'frm_style_b', '.frm_style_b .x{color:red;}' );

		add_filter( 'frm_merge_style_css', '__return_false' );

		try {
			$this->assertSame( ".frm_style_a .x{color:red;}\n.frm_style_b .x{color:red;}", $merger->get_css() );
		} finally {
			remove_filter( 'frm_merge_style_css', '__return_false' );
		}
	}
}
