<?php
/**
 * @group styles
 *
 * @covers FrmStyle
 * @covers FrmStylesController
 */
#[\PHPUnit\Framework\Attributes\Group( 'styles' )]
#[\PHPUnit\Framework\Attributes\CoversClass( FrmStyle::class )]
#[\PHPUnit\Framework\Attributes\CoversClass( FrmStylesController::class )]
class test_FrmStylesController extends FrmUnitTest {

	/**
	 * Make sure the stylesheet is loaded at the right times
	 */
	public function test_front_head() {
		$this->set_front_end();

		// Reset if the style was loaded in another test
		global $frm_vars, $wp_styles;
		$frm_vars['css_loaded'] = false;

		if ( in_array( 'formidable', $wp_styles->done, true ) ) {
			$k = array_search( 'formidable', $wp_styles->done, true );
			unset( $wp_styles->done[ $k ] );
		}

		ob_start();
		wp_head();
		$styles = ob_get_clean();
		$this->assertNotEmpty( $styles );

		$frm_settings    = FrmAppHelper::get_settings();
		$stylesheet_urls = $this->get_custom_stylesheet();
		$css_html        = "<link rel='stylesheet' id='formidable-css'";

		if ( $frm_settings->load_style === 'all' ) {
			$this->assertStringContainsString( $css_html, $styles, 'The formidablepro stylesheet is missing' );
			// $this->assertContains( $stylesheet_urls['formidable'], $styles, 'The formidablepro stylesheet is missing' );
		} else {
			$this->assertStringNotContainsString( $css_html, $styles, 'The formidablepro stylesheet is missing' );
			$this->assertStringNotContainsString( $stylesheet_urls['formidable'], $styles, 'The formidablepro stylesheet is included when it should not be' );
		}
	}

	private function get_custom_stylesheet() {
		global $frm_vars;
		$frm_vars['css_loaded'] = false;
		$stylesheet_urls        = FrmStylesController::custom_stylesheet();
		$this->assertArrayHasKey( 'formidable', $stylesheet_urls, 'The stylesheet array is empty' );
		return $stylesheet_urls;
	}

	/**
	 * The styler edit page's "Quick Settings" panel and its "Advanced Settings"
	 * accordion sections both render into the DOM unconditionally (only one is
	 * shown at a time via CSS), so an id reused between a quick-settings control
	 * and its advanced-settings equivalent collides and breaks any ARIA property
	 * that references it (aria_id_unique).
	 *
	 * @see FrmStylesController::render_style_page
	 */
	public function test_render_style_page_has_no_duplicate_ids() {
		$this->set_current_user_to_1();

		// render_style_page() reads $_GET to decide the view ('edit' vs 'list'); a leftover
		// 'form'/'style_id' from another test would silently switch this to the list view.
		$_GET = array();

		$form_id      = $this->factory->form->create();
		$form         = FrmForm::getOne( $form_id );
		$frm_style    = new FrmStyle( 'default' );
		$active_style = $frm_style->get_one();

		ob_start();
		$this->run_private_method(
			array( 'FrmStylesController', 'render_style_page' ),
			array( $active_style, $form, $active_style )
		);
		$html = ob_get_clean();

		$this->assert_no_duplicate_element_ids(
			$html,
			array(
				'frm_field_pad',
				'frm_field_margin',
				'frm_border_radius',
				'frm_fieldset_color',
				// The renamed quick-settings/form-title ids themselves, so a future edit that
				// deletes one of these elements (instead of just re-duplicating its id) still
				// fails loudly here.
				'frm_style_qsettings_field_pad',
				'frm_style_qsettings_field_margin',
				'frm_style_qsettings_border_radius',
				'frm_title_color',
			)
		);
	}

	/**
	 * The styler edit view renders two <form> elements on the same page: the style
	 * settings sidebar form, and the live form preview. Both need distinct
	 * accessible names or they violate the aria_landmark_name_unique a11y rule.
	 *
	 * @see FrmStylesController::render_style_page
	 */
	public function test_render_style_page_has_unique_landmark_names_for_both_forms() {
		$this->set_current_user_to_1();

		// render_style_page() reads $_GET to decide the view ('edit' vs 'list'); a leftover
		// 'form'/'style_id' from another test would silently switch this to the list view.
		$_GET = array();

		$form_id      = $this->factory->form->create();
		$form         = FrmForm::getOne( $form_id );
		$frm_style    = new FrmStyle( 'default' );
		$active_style = $frm_style->get_one();

		ob_start();
		$this->run_private_method(
			array( 'FrmStylesController', 'render_style_page' ),
			array( $active_style, $form, $active_style )
		);
		$html = ob_get_clean();

		$this->assert_form_landmarks_have_unique_names( $html, 2 );
	}

	/**
	 * The styler list view (reached whenever a 'form'/'style_id' param is present without
	 * 'frm_action') renders two <form> elements as well: the style-assign form, and the live
	 * form preview. Both need distinct accessible names or they violate the
	 * aria_landmark_name_unique a11y rule the same way the edit view does above.
	 *
	 * @see FrmStylesController::render_style_page
	 */
	public function test_render_style_page_has_unique_landmark_names_for_list_view() {
		$this->set_current_user_to_1();

		$form_id = $this->factory->form->create();

		// A 'form' param with no 'frm_action' is what forces the list view (see comment above).
		$_GET = array( 'form' => $form_id );

		$form         = FrmForm::getOne( $form_id );
		$frm_style    = new FrmStyle( 'default' );
		$active_style = $frm_style->get_one();

		ob_start();
		$this->run_private_method(
			array( 'FrmStylesController', 'render_style_page' ),
			array( $active_style, $form, $active_style )
		);
		$html = ob_get_clean();
		$_GET = array();

		$this->assert_form_landmarks_have_unique_names( $html, 2 );
	}

	public function test_save() {
		$this->set_current_user_to_1();

		$frm_style = new FrmStyle( 'default' );
		$style     = $frm_style->get_one();

		$_POST = array(
			'ID'                => $style->ID,
			'style_name'        => $style->post_name,
			'frm_style'         => wp_create_nonce( 'frm_style_nonce' ),
			'frm_action'        => 'save',
			'frm_style_setting' => array(
				'post_title'   => $style->post_title . ' Updated',
				'post_content' => $style->post_content,
			),
		);

		FrmStylesController::save_style();

		ob_start();
		FrmStylesController::save();
		$returned = ob_get_clean();

		$this->assertStringContainsString( 'Your styling settings have been saved.', $returned );
		$frm_style     = new FrmStyle( $style->ID );
		$updated_style = $frm_style->get_one();
		$this->assertSame( $style->post_title . ' Updated', $updated_style->post_title );
	}

	public function test_get_form_style_class_falls_back_to_default_style_when_style_is_deleted() {
		$default_style = ( new FrmStyle( 'default' ) )->get_one();
		$this->assertNotEmpty( $default_style );

		$deleted_style_id = $default_style->ID + 100000;
		$this->assertNull( ( new FrmStyle( $deleted_style_id ) )->get_one() );

		$class = FrmStylesController::get_form_style_class( ' with_frm_style', $deleted_style_id );

		$this->assertSame( ' with_frm_style frm_style_' . $default_style->post_name, $class );
	}

	/**
	 * The "Disable submit button styling" toggle must show the saved value. It used to read the
	 * field name (always a non-empty string), so it always rendered unchecked and the next save
	 * reset the setting.
	 *
	 * @dataProvider submit_style_toggle_provider
	 *
	 * @param int  $saved_value Saved submit_style value.
	 * @param bool $expected    Whether the toggle should render checked.
	 */
	#[\PHPUnit\Framework\Attributes\DataProvider( 'submit_style_toggle_provider' )]
	public function test_buttons_section_submit_style_toggle_reflects_saved_value( $saved_value, $expected ) {
		$frm_style = new FrmStyle( 'default' );
		$style     = $frm_style->get_one();

		$style->post_content['submit_style'] = $saved_value;

		ob_start();
		FrmStylesController::include_style_section(
			array(
				'style'     => $style,
				'frm_style' => $frm_style,
			),
			array( 'args' => 'buttons' )
		);
		$html = ob_get_clean();

		$this->assertSame( 1, preg_match( '/<input[^>]*id="frm_submit_style"[^>]*>/s', $html, $matches ), 'The toggle input is missing.' );
		$this->assertSame( $expected, str_contains( $matches[0], 'checked' ) );
	}

	/**
	 * The styler loads the CSS for every style from admin-ajax.php. Version it by the plugin version,
	 * the last style update and a hash of the global custom CSS, so a style save changes the URL.
	 *
	 * @covers FrmStylesController::admin_init
	 */
	public function test_admin_init_versions_saved_css_by_last_style_update() {
		global $pagenow;
		$original_pagenow = $pagenow;
		$pagenow          = 'admin.php'; // phpcs:ignore WordPress.WP.GlobalVariablesOverride.Prohibited
		$_GET['page']     = 'formidable-styles';
		update_option( 'frm_last_style_update', '20260102030405' );

		FrmStylesController::admin_init();
		$registered = wp_styles()->registered['frm-custom-theme'] ?? null;

		wp_dequeue_style( 'frm-custom-theme' );
		wp_deregister_style( 'frm-custom-theme' );
		unset( $_GET['page'] );
		$pagenow = $original_pagenow; // phpcs:ignore WordPress.WP.GlobalVariablesOverride.Prohibited

		$this->assertNotNull( $registered, 'The saved CSS was not enqueued in the styler.' );
		$this->assertMatchesRegularExpression( '/^' . preg_quote( FrmAppHelper::plugin_version(), '/' ) . '-20260102030405-[0-9a-f]{12}$/', $registered->ver );
	}

	/**
	 * The styler enqueues the saved CSS on admin_init before a style save changes the version.
	 * The page shown after the save must load the new version, not the copy the browser cached.
	 *
	 * @covers FrmStylesController::save_style
	 */
	public function test_save_style_enqueues_saved_css_with_new_version() {
		global $pagenow;
		$this->set_current_user_to_1();
		$original_pagenow = $pagenow;
		$pagenow          = 'admin.php'; // phpcs:ignore WordPress.WP.GlobalVariablesOverride.Prohibited
		$_GET['page']     = 'formidable-styles';
		update_option( 'frm_last_style_update', '20260102030405' );

		FrmStylesController::admin_init();

		$style = ( new FrmStyle( 'default' ) )->get_one();
		$_POST = array(
			'ID'                => $style->ID,
			'frm_style'         => wp_create_nonce( 'frm_style_nonce' ),
			'frm_action'        => 'save',
			'frm_style_setting' => array(
				'post_title'   => $style->post_title,
				'post_content' => $style->post_content,
			),
		);

		FrmStylesController::save_style();
		$registered = wp_styles()->registered['frm-custom-theme'] ?? null;
		$queued     = wp_style_is( 'frm-custom-theme' );

		wp_dequeue_style( 'frm-custom-theme' );
		wp_deregister_style( 'frm-custom-theme' );
		$_POST = array();
		unset( $_GET['page'] );
		$pagenow = $original_pagenow; // phpcs:ignore WordPress.WP.GlobalVariablesOverride.Prohibited

		$this->assertNotNull( $registered, 'The saved CSS should still be registered after the save.' );
		$this->assertTrue( $queued, 'The saved CSS should still be enqueued after the save.' );
		$this->assertStringNotContainsString( '-20260102030405-', $registered->ver, 'The saved CSS was left on the version from before the save.' );
		$this->assertStringContainsString( '-' . get_option( 'frm_last_style_update' ) . '-', $registered->ver );
	}

	/**
	 * The saved CSS is only cacheable when the request is versioned by the current last style update.
	 *
	 * @covers FrmStylesController::should_cache_saved_css
	 */
	public function test_should_cache_saved_css() {
		$method = array( 'FrmStylesController', 'should_cache_saved_css' );
		update_option( 'frm_last_style_update', '20260102030405' );

		unset( $_GET['ver'] );
		$this->assertFalse( $this->run_private_method( $method ), 'A request without a version should not be cached.' );

		$_GET['ver'] = '20250101000000';
		$this->assertFalse( $this->run_private_method( $method ), 'A request for an older version should not be cached.' );

		$_GET['ver'] = FrmAppHelper::plugin_version();
		$this->assertFalse( $this->run_private_method( $method ), 'A request versioned by the plugin version should not be cached.' );

		$_GET['ver'] = '20260102030405';
		$this->assertTrue( $this->run_private_method( $method ) );

		delete_option( 'frm_last_style_update' );
		$_GET['ver'] = '';
		$this->assertFalse( $this->run_private_method( $method ), 'Nothing should be cached before a style is saved.' );

		unset( $_GET['ver'] );
	}

	/**
	 * Cache headers are only sent for the current version, and only when the CSS comes from the transient.
	 *
	 * @covers FrmStylesController::get_saved_css_cache_headers
	 */
	public function test_get_saved_css_cache_headers() {
		$method = array( 'FrmStylesController', 'get_saved_css_cache_headers' );
		update_option( 'frm_last_style_update', '20260102030405' );

		$_GET['ver'] = '20260102030405';
		$headers     = $this->run_private_method( $method, array( true ) );

		$this->assertSame( 'private, max-age=' . DAY_IN_SECONDS, $headers['Cache-Control'] ?? '' );
		$expires = strtotime( $headers['Expires'] ?? '' );
		$this->assertNotFalse( $expires, 'The Expires header is not a valid date.' );
		$this->assertEqualsWithDelta( time() + DAY_IN_SECONDS, $expires, 5 );

		$_GET['ver'] = '20250101000000';
		$this->assertSame( array(), $this->run_private_method( $method, array( true ) ), 'An older version should not be cached.' );

		$_GET['ver'] = '20260102030405';
		$this->assertSame( array(), $this->run_private_method( $method, array( false ) ), 'CSS refilled or rebuilt after a transient miss should not be cached.' );

		unset( $_GET['ver'] );
	}

	/**
	 * A style's Custom CSS saved without the styler, like through the update-style ability, is not scoped yet.
	 * It must be scoped when it is printed, or it reaches every form on the site.
	 *
	 * @covers FrmStylesController::get_custom_css
	 * @covers FrmStylesController::scope_single_style_custom_css
	 */
	public function test_get_custom_css_scopes_unscoped_style_css() {
		$settings = $this->get_single_style_settings( '.frm_repeat_buttons:not(.frm_hidden) { display:flex; }' );
		$css      = FrmStylesController::get_custom_css( $settings );

		$this->assertStringContainsString( '.frm_style_test1 .frm_repeat_buttons:not(.frm_hidden)', $css );
		$this->assertStringContainsString( '.frm_repeat_buttons.frm_style_test1:not(.frm_hidden)', $css );

		foreach ( FrmCssSelectorHelper::split_selector_list( strstr( $css, '{', true ) ) as $selector ) {
			$this->assertStringContainsString( 'frm_style_test1', $selector, 'No selector should be left without the style class.' );
		}
	}

	/**
	 * Custom CSS saved from the styler is already scoped, and is printed as it was saved.
	 *
	 * @covers FrmStylesController::get_custom_css
	 * @covers FrmStylesController::scope_single_style_custom_css
	 */
	public function test_get_custom_css_keeps_scoped_style_css() {
		$css_scope_helper = new FrmCssScopeHelper();
		$scoped_css       = $css_scope_helper->nest( '.ps-cards :is(.frm_radio,.frm_checkbox) > label { margin:0; }', 'frm_style_test1' );

		$this->assertSame( $scoped_css, FrmStylesController::get_custom_css( $this->get_single_style_settings( $scoped_css ) ) );
	}

	/**
	 * Without a saved style class, like in a preview of an unnamed style, the Custom CSS is printed as it is.
	 * Disabled Custom CSS is not printed.
	 *
	 * @covers FrmStylesController::get_custom_css
	 * @covers FrmStylesController::scope_single_style_custom_css
	 */
	public function test_get_custom_css_without_style_class() {
		$css      = '.frm_repeat_buttons { display:flex; }';
		$settings = $this->get_single_style_settings( $css );

		$settings['style_class'] = 'with_frm_style';
		$this->assertSame( $css, FrmStylesController::get_custom_css( $settings ) );

		$settings['enable_style_custom_css'] = 0;
		$this->assertSame( '', FrmStylesController::get_custom_css( $settings ) );
	}

	/**
	 * @param string $css The style's Custom CSS.
	 *
	 * @return array
	 */
	private function get_single_style_settings( $css ) {
		return array(
			'single_style_custom_css' => $css,
			'enable_style_custom_css' => 1,
			'style_class'             => 'frm_style_test1.with_frm_style',
		);
	}

	/**
	 * @return array
	 */
	public static function submit_style_toggle_provider() {
		return array(
			'saved as on'  => array( 1, true ),
			'saved as off' => array( 0, false ),
		);
	}
}
