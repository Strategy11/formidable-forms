<?php
/**
 * @group app
 *
 * @covers FrmAppHelper
 */
#[\PHPUnit\Framework\Attributes\Group( 'app' )]
#[\PHPUnit\Framework\Attributes\CoversClass( FrmAppHelper::class )]
class test_FrmAppHelper extends FrmUnitTest {

	public function setUp(): void {
		parent::setUp();
		$this->create_users();
	}

	public function test_plugin_version() {
		$version = FrmAppHelper::plugin_version();
		$this->assertNotEmpty( $version );

		$plugin_data      = get_plugin_data( dirname( __DIR__ ) . '/../../formidable.php' );
		$expected_version = $plugin_data['Version'];
		$this->assertSame( $version, $expected_version );
	}

	public function test_plugin_folder() {
		$folder   = FrmAppHelper::plugin_folder();
		$expected = array( 'formidable', 'formidable-forms' );
		$this->assertContains( $folder, $expected );
	}

	public function test_plugin_path() {
		$path          = FrmAppHelper::plugin_path();
		$expected_file = $path . '/formidable.php';
		$this->assertFileExists( $expected_file );
	}

	/**
	 * The path is relative if it starts with /
	 *
	 * @see FrmAppHelper::relative_plugin_url
	 */
	public function test_relative_plugin_url() {
		$path = FrmAppHelper::relative_plugin_url();
		$this->assertSame( 0, strpos( $path, '/' ) );
	}

	public function test_site_url() {
		$url = FrmAppHelper::site_url();
		$this->assertSame( 'http://example.org', $url );
	}

	public function test_plugin_url() {
		$url = FrmAppHelper::plugin_url();
		$this->assertNotEmpty( $url );
	}

	public function test_make_affiliate_url() {
		add_filter( 'frm_affiliate_id', '__return_false' );
		$urls = array( 'http://site.com', 'https://site.com/page/' );

		foreach ( $urls as $url ) {
			$new_url = FrmAppHelper::make_affiliate_url( $url );
			$this->assertSame( $url, $new_url );
		}

		add_filter( 'frm_affiliate_id', '__return_true' );
		$urls = array(
			'http://site.com'        => 'site.com',
			'https://site.com/page/' => 'site.com/page/',
		);

		foreach ( $urls as $url => $expected ) {
			$new_url  = FrmAppHelper::make_affiliate_url( $url );
			$expected = 'http://www.shareasale.com/r.cfm?u=1&b=841990&m=64739&afftrack=plugin&urllink=' . urlencode( $expected );
			$this->assertSame( $expected, $new_url );
		}
	}

	public function test_get_settings() {
		$settings = FrmAppHelper::get_settings();
		$this->assertNotEmpty( $settings );
		$this->assertIsObject( $settings );
		$this->assertNotEmpty( $settings->success_msg );
	}

	public function test_pro_is_installed() {
		$active = FrmAppHelper::pro_is_installed();

		if ( is_callable( 'FrmProEddController::pro_is_authorized' ) ) {
			$this->assertTrue( $active );
		} else {
			$this->assertFalse( $active );
		}
	}

	public function test_is_formidable_admin() {
		$page_names = array(
			'nope'               => false,
			'formidable'         => true,
			'formidable-entries' => true,
			'entry-formidable'   => true,
		);

		foreach ( $page_names as $page => $expected ) {
			$_GET['page'] = $page;
			$is_admin     = FrmAppHelper::is_formidable_admin();
			$this->assertSame( $expected, $is_admin );
		}

		$_GET['page'] = '';
		$page         = $this->factory->post->create( array( 'post_type' => 'post' ) );
		$view         = $this->factory->post->create( array( 'post_type' => 'frm_display' ) );

		$admin_pages = array(
			'index.php'                               => false,
			'edit.php?post_type=frm_display'          => true,
			'edit.php?post_type=post'                 => false,
			'post.php?post=' . $view . '&action=edit&view=1' => true,
			'post.php?post=' . $page . '&action=edit' => false,
		);

		foreach ( $admin_pages as $admin_page => $expected ) {
			$this->set_admin_screen( $admin_page );
			$is_admin = FrmAppHelper::is_formidable_admin();
			$this->assertSame( $expected, $is_admin, $admin_page . ' returned unexpected result' );
		}
	}

	public function test_is_empty_value() {
		$empty_value = FrmAppHelper::is_empty_value( '' );
		$this->assertTrue( $empty_value );

		$empty_value = FrmAppHelper::is_empty_value( array() );
		$this->assertTrue( $empty_value );

		$not_empty_value = FrmAppHelper::is_empty_value( 'test' );
		$this->assertFalse( $not_empty_value );

		$not_empty_value = FrmAppHelper::is_empty_value( array( 'test' ) );
		$this->assertFalse( $not_empty_value );
	}

	public function test_get_server_value() {
		$url = FrmAppHelper::get_server_value( 'HTTP_HOST' );
		$this->assertSame( 'example.org', $url );

		$_SERVER['HTTP_HOST'] = '<script>alert()</script>example.org';
		$url                  = FrmAppHelper::get_server_value( 'HTTP_HOST' );
		$this->assertSame( 'example.org', $url );
	}

	public function test_get_param() {
		$set_value              = '<script></script>test';
		$expected_value         = 'test';
		$_GET['test']           = $set_value;
		$_POST['test2']         = $set_value;
		$_POST['item_meta'][25] = $set_value;

		$result = FrmAppHelper::get_param( 'test', '', 'get', 'sanitize_text_field' );
		$this->assertSame( $result, $expected_value );

		$result = FrmAppHelper::get_param( 'test2', '', 'post', 'sanitize_text_field' );
		$this->assertSame( $result, $expected_value );

		$result = FrmAppHelper::get_param( 'item_meta[25]', '', 'post', 'sanitize_text_field' );
		$this->assertSame( $result, $expected_value );
	}

	public function test_get_post_param() {
		$set_value      = '<script></script>test';
		$expected_value = 'test';
		$_POST['test3'] = $set_value;
		$result         = FrmAppHelper::get_post_param( 'test3', '', 'sanitize_text_field' );
		$this->assertSame( $result, $expected_value );
	}

	public function test_sanitize_value() {
		$values = array(
			array(
				'value'    => '<script></script>test',
				'expected' => 'test',
			),
			array(
				'value'    => array(
					'<script></script>test',
					'another test',
				),
				'expected' => array(
					'test',
					'another test',
				),
			),
		);

		foreach ( $values as $value ) {
			FrmAppHelper::sanitize_value( 'sanitize_text_field', $value['value'] );
			$this->assertSame( $value['expected'], $value['value'] );
		}
	}

	public function test_simple_get() {
		$set_value      = '<script></script>test';
		$expected_value = 'test';
		$_GET['test4']  = $set_value;
		$result         = FrmAppHelper::simple_get( 'test4' );
		$this->assertSame( $result, $expected_value );
	}

	public function test_get_simple_request() {
		$result = FrmAppHelper::get_simple_request(
			array(
				'type'  => 'request',
				'param' => 'test5',
			)
		);
		$this->assertSame( '', $result );

		$set_value         = '<script></script>test';
		$expected          = 'test';
		$_REQUEST['test5'] = $set_value;

		$result = FrmAppHelper::get_simple_request(
			array(
				'type'  => 'request',
				'param' => 'test5',
			)
		);
		$this->assertSame( $expected, $result );
	}

	public function test_sanitize_request() {
		$values = array(
			'form_id'    => '<script></script>12',
			'frm_action' => '<script></script>create me',
			'form_key'   => '<script></script>This is a <b>text</b> field',
			'content'    => '<script></script>This is a <b>text</b> field',
		);

		$sanitize_method = array(
			'form_id'    => 'absint',
			'frm_action' => 'sanitize_title',
			'form_key'   => 'sanitize_text_field',
			'content'    => 'wp_kses_post',
		);

		FrmAppHelper::sanitize_request( $sanitize_method, $values );

		$this->assertSame( $values['form_id'], absint( $values['form_id'] ) );
		$this->assertSame( $values['frm_action'], sanitize_title( $values['frm_action'] ) );
		$this->assertSame( $values['form_key'], sanitize_text_field( $values['form_key'] ) );
		$this->assertSame( $values['content'], wp_kses_post( $values['content'] ) );
	}

	public function test_kses() {
		$start_value    = '<script></script><script></script>';
		$safe_value     = 'Hello, <a href="/test">click here</a>';
		$start_value   .= $safe_value;
		$stripped_value = FrmAppHelper::kses( $start_value );
		$this->assertSame( 'Hello, click here', $stripped_value );

		$stripped_value = FrmAppHelper::kses( $start_value, array( 'a' ) );
		$this->assertSame( $stripped_value, $safe_value );
	}

	/**
	 * Since WordPress 7.2, kses drops all text after a "<" that is followed by a letter and never closed.
	 * A pre_kses filter that runs before core's own reproduces that on every WordPress version.
	 *
	 * @see https://github.com/Strategy11/formidable-pro/issues/7025
	 *
	 * @covers FrmAppHelper::kses
	 * @covers FrmAppHelper::kses_post
	 * @covers FrmAppHelper::strip_most_html
	 * @covers FrmAppHelper::sanitize_with_html
	 */
	public function test_kses_keeps_text_after_less_than() {
		add_filter( 'pre_kses', array( $this, 'drop_text_after_unclosed_tag' ), 1 );

		$this->assertSame( 'no tags here', FrmAppHelper::kses_post( 'no tags here' ) );

		$this->assertSame( 'if x&lt;y then z', FrmAppHelper::kses( 'if x<y then z' ) );
		$this->assertSame( 'if x&lt;y then z', FrmAppHelper::kses_post( 'if x<y then z' ) );
		$this->assertSame( 'a &lt;b c', FrmAppHelper::strip_most_html( 'a <b c' ) );

		$multiline = "Line one\nunclosed <i italic text here\nLine three";
		$expected  = "Line one\nunclosed &lt;i italic text here\nLine three";

		$this->set_current_user_to_username( 'subscriber' );
		$value = array(
			'text'      => 'if x<y then z',
			'paragraph' => $multiline,
		);
		FrmAppHelper::sanitize_with_html( $value );
		$this->assertSame(
			array(
				'text'      => 'if x&lt;y then z',
				'paragraph' => $expected,
			),
			$value,
			'Text should be kept for a user who cannot edit entries.'
		);

		$this->set_current_user_to_username( 'admin' );
		$value = $multiline;
		FrmAppHelper::sanitize_with_html( $value );
		$this->assertSame( $expected, $value, 'Text should be kept for a user who can edit entries.' );

		// Real tags still go through kses. WordPress 7.2 also drops the text inside a script tag, so only check what every version shares.
		$sanitized = FrmAppHelper::kses_post( 'a <b>bold</b> x<y<script>alert(1)</script>' );
		$this->assertStringStartsWith( 'a <b>bold</b> x&lt;y', $sanitized );
		$this->assertStringNotContainsString( '<script', $sanitized );
		$this->assertStringNotContainsString( 'onerror', FrmAppHelper::kses_post( '<img src="x" onerror="alert(1)">' ) );

		remove_filter( 'pre_kses', array( $this, 'drop_text_after_unclosed_tag' ), 1 );
	}

	/**
	 * Mimic the WordPress 7.2 kses result for a "<" followed by a letter with no closing ">".
	 *
	 * @param string $content Content about to be filtered by kses.
	 *
	 * @return string
	 */
	public function drop_text_after_unclosed_tag( $content ) {
		return preg_replace( '/<[a-zA-Z][^>]*$/s', '', $content );
	}

	public function test_kses_submit_button() {
		$default_submit_button_html = '<div class="frm_submit">
[if back_button]<button class="frm_prev_page" [back_hook] formnovalidate="formnovalidate" name="frm_prev_page" type="submit">[back_label]</button>[/if back_button]
<button class="frm_button_submit" type="submit" [button_action]>[button_label]</button>
[if save_draft]<a class="frm_save_draft" [draft_hook] href="#" tabindex="0">[draft_label]</a>[/if save_draft]
</div>';
		$this->assertSame(
			$default_submit_button_html,
			FrmAppHelper::kses_submit_button( $default_submit_button_html )
		);

		$with_custom_class = '<div class="frm_submit">
[if back_button]<button class="frm_prev_page" [back_hook] formnovalidate="formnovalidate" name="frm_prev_page" type="submit">[back_label]</button>[/if back_button]
<button class="frm_button_submit frm_inline_submit" type="submit" [button_action]>[button_label]</button>
[if save_draft]<a class="frm_save_draft" [draft_hook] href="#" tabindex="0">[draft_label]</a>[/if save_draft]
</div>';
		$this->assertSame(
			$with_custom_class,
			FrmAppHelper::kses_submit_button( $with_custom_class )
		);

		$previous_default_html = '<div class="frm_submit">
[if back_button]<input class="frm_prev_page" [back_hook] formnovalidate="formnovalidate" name="frm_prev_page" type="button" value="[back_label]" />[/if back_button]
<input type="submit" value="[button_label]" [button_action] />
<img alt="Sending" class="frm_ajax_loading" src="[frmurl]/images/ajax_loader.gif" style="visibility:hidden" />
[if save_draft]<a class="frm_save_draft" [draft_hook]>[draft_label]</a>[/if save_draft]
</div>';
		// Since WordPress 7.2, wp_kses drops the self-closing slash from void tags.
		$this->assertSame(
			str_replace( ' />', '>', $previous_default_html ),
			str_replace( ' />', '>', FrmAppHelper::kses_submit_button( $previous_default_html ) ),
			'The legacy submit button HTML should keep its shortcodes.'
		);
	}

	public function test_kses_icon() {
		$icon = '<svg class="frmsvg frm_zapier_icon frm_show_upgrade" style="--primary-700:var(--purple)"><use href="#frm_zapier_icon" /></svg>';
		$this->assertSame( $icon, FrmAppHelper::kses_icon( $icon ) );

		$icon = '<svg class="frmsvg frm_zapier_icon frm_show_upgrade" style="--primary-700:rgb(0,160,210)"><use href="#frm_zapier_icon" /></svg>';
		$this->assertSame( $icon, FrmAppHelper::kses_icon( $icon ) );

		$icon = '<svg class="frmsvg frm_zapier_icon frm_show_upgrade" style="--primary-700:#efefef"><use href="#frm_zapier_icon" /></svg>';
		$this->assertSame( $icon, FrmAppHelper::kses_icon( $icon ) );

		$icon = '<svg class="frmsvg frm_more_horiz_solid_icon frm-show-inline-modal" data-open="frm-layout-classes-box" tabindex="0" title="Toggle Options"><use href="#frm_more_horiz_solid_icon" /></svg>'; // phpcs:ignore SlevomatCodingStandard.Files.LineLength.LineTooLong
		$this->assertSame( $icon, FrmAppHelper::kses_icon( $icon ) );

		$icon = '<svg aria-label="WordPress" class="frmsvg" style="width:90px;height:90px"><use href="#frm_wordpress_icon" /></svg>';
		$this->assertSame( $icon, FrmAppHelper::kses_icon( $icon ) );
	}

	/**
	 * A sprite icon has no text alternative, so it is hidden from assistive technology unless
	 * the caller gave it a name, a role, a tab stop or its own aria-hidden value.
	 */
	public function test_icon_by_class_hides_decorative_svg() {
		$this->assertSame(
			'<svg class="frmsvg" aria-hidden="true"><use href="#frm_plus_icon" /></svg>',
			FrmAppHelper::icon_by_class( 'frmfont frm_plus_icon', array( 'echo' => false ) ),
			'An icon without attributes should be hidden.'
		);

		$this->assertSame(
			'<svg class="frmsvg" data-open="frm-box" aria-hidden="true"><use href="#frm_plus_icon" /></svg>',
			FrmAppHelper::icon_by_class(
				'frmfont frm_plus_icon',
				array(
					'data-open' => 'frm-box',
					'echo'      => false,
				)
			),
			'An icon with attributes that do not name it should be hidden.'
		);

		$named_atts = array(
			'aria-label'      => 'Import',
			'aria-labelledby' => 'frm-label',
			'title'           => 'Toggle Options',
			'role'            => 'img',
			'tabindex'        => '0',
			'aria-hidden'     => 'false',
		);

		foreach ( $named_atts as $att => $value ) {
			$icon = FrmAppHelper::icon_by_class(
				'frmfont frm_plus_icon',
				array(
					$att   => $value,
					'echo' => false,
				)
			);
			$this->assertStringNotContainsString( 'aria-hidden="true"', $icon, 'An icon with ' . $att . ' should stay exposed.' );
			$this->assertStringContainsString( $att . '="' . $value . '"', $icon );
		}
	}

	public function test_is_a_valid_color() {
		$this->assertTrue( $this->is_a_valid_color( 'rgb(49, 119, 199)' ) );
		$this->assertTrue( $this->is_a_valid_color( 'rgba(49, 119, 199, .5)' ) );
		$this->assertTrue( $this->is_a_valid_color( '#fff' ) );
		$this->assertTrue( $this->is_a_valid_color( '#efefef' ) );

		$this->assertFalse( $this->is_a_valid_color( 'Not a color' ) );
	}

	/**
	 * @param string $value
	 */
	private function is_a_valid_color( $value ) {
		return FrmAppHelper::allow_style( false, '--primary-700:' . $value );
	}

	public function test_remove_get_action() {
		$_GET['action']         = 'bulk_trash';
		$start_url              = admin_url( 'admin.php?page=formidable&action=bulk_trash' );
		$_SERVER['REQUEST_URI'] = $start_url;
		FrmAppHelper::remove_get_action();
		$new_url = FrmAppHelper::get_server_value( 'REQUEST_URI' );
		$this->assertNotSame( $new_url, $start_url );
	}

	public function test_get_query_var() {
		$new_post_id = $this->go_to_new_post(); // phpcs:ignore Formidable.CodeAnalysis.InlineSingleUseVariable
		$get_post_id = FrmAppHelper::get_query_var( '', 'p' );
		$this->assertSame( $new_post_id, $get_post_id );
	}

	public function test_allowed_html() {
		$safe_html = $this->run_private_method( array( 'FrmAppHelper', 'safe_html' ), array() );
		$tests     = array(
			array(
				'start'    => 'all',
				'expected' => $safe_html,
			),
			array(
				'start'    => array( 'a' ),
				'expected' => array(
					'a' => $safe_html['a'],
				),
			),
			array(
				'start'    => array( 'a', 'br' ),
				'expected' => array(
					'a'  => $safe_html['a'],
					'br' => $safe_html['br'],
				),
			),
		);

		foreach ( $tests as $test ) {
			$allowed = $this->run_private_method( array( 'FrmAppHelper', 'allowed_html' ), array( $test['start'] ) );
			$this->assertSame( $test['expected'], $allowed );
		}
	}

	public function test_maybe_add_permissions() {
		$this->set_user_by_role( 'subscriber' );
		$this->assertFalse( current_user_can( 'frm_view_forms' ), 'Subscriber can frm_view_forms' );
		$this->assertFalse( current_user_can( 'frm_edit_forms' ), 'Subscriber can frm_edit_forms' );

		$admin_id = $this->set_user_by_role( 'administrator' );

		/**
		 * Reload the current user so the new capabilities are visible.
		 *
		 * Capabilities are granted by set_user_by_role(), which calls
		 * FrmAppHelper::maybe_add_permissions(), and that writes them through its own WP_User
		 * instance. The current user object consulted by current_user_can() is not updated, and
		 * wp_set_current_user() returns early when the ID has not changed, so switch away and
		 * back to force it to be rebuilt from the database. In production this does not arise:
		 * the capabilities are written on one request and read on the next. Without this, the
		 * assertions below only pass when an earlier test class already committed the
		 * capabilities to this user's meta.
		 */
		wp_set_current_user( 0 );
		wp_set_current_user( $admin_id );

		$frm_roles = FrmAppHelper::frm_capabilities();

		foreach ( $frm_roles as $frm_role => $frm_role_description ) {
			$this->assertTrue( current_user_can( $frm_role ), 'Admin cannot ' . $frm_role );
		}
	}

	/**
	 * @group visibility
	 *
	 * @see FrmAppHelper::wp_roles_dropdown (single)
	 */
	#[\PHPUnit\Framework\Attributes\Group( 'visibility' )]
	public function test_wp_roles_dropdown() {
		ob_start();
		FrmAppHelper::wp_roles_dropdown( 'field_options', 'administrator' );
		$output = ob_get_clean();

		$this->assert_output_contains( $output, 'name="field_options"' );
		$this->assert_output_contains( $output, 'id="field_options"' );
		$this->assert_output_not_contains( $output . 'multiple="multiple"', 'default is single' );
		$this->assert_output_contains( $output, '>Administrator' );
	}

	/**
	 * @group visibility
	 *
	 * @see FrmAppHelper::roles_options ($public = 'private')
	 */
	#[\PHPUnit\Framework\Attributes\Group( 'visibility' )]
	public function test_roles_options() {
		ob_start();
		FrmAppHelper::roles_options( 'editor' );
		$output = ob_get_clean();

		$this->assert_output_contains( $output, '>Administrator' );
		$this->assert_output_contains( $output, "selected='selected'>Editor" );
		$this->assert_output_contains( $output, '>Author' );
		$this->assert_output_contains( $output, '>Contributor' );
		$this->assert_output_contains( $output, '>Subscriber' );
	}

	/**
	 * @group visibility
	 *
	 * @see FrmAppHelper::roles_options
	 */
	#[\PHPUnit\Framework\Attributes\Group( 'visibility' )]
	public function test_roles_options_empty_string_option() {
		ob_start();
		FrmAppHelper::roles_options( '' );
		$output = ob_get_clean();

		$this->assert_output_contains( $output, '>Editor' );
		$this->assert_output_not_contains( $output, "selected='selected'>Editor" );
	}

	/**
	 * @param string $output
	 * @param string $substring
	 * @param string $message
	 */
	private function assert_output_contains( $output, $substring, $message = '' ) {
		$this->assertStringContainsString( $substring, $output, $message );
	}

	/**
	 * @param string $output
	 * @param string $substring
	 * @param string $message
	 */
	private function assert_output_not_contains( $output, $substring, $message = '' ) {
		$this->assertStringNotContainsString( $substring, $output, $message );
	}

	public function test_get_unique_key() {
		// Test field keys
		$table_name = 'frm_fields';
		$column     = 'field_key';
		$name       = 'lrk2p3994ed7b17086290a2b7c3ca5e65c944451f9c2d457602cae34661ec7f32998cc21b037a67695662e4b9fb7e177a5b28a6c0f';
		$key        = FrmAppHelper::get_unique_key( $name, $table_name, $column );
		$this->assertLessThan( 100, strlen( $key ), 'field key length should never be over 100' );

		$name = 'key';
		$key  = FrmAppHelper::get_unique_key( $name, $table_name, $column );
		$this->assertNotSame( 'key', $key, 'key is a reserved key so get_unique_key should never return it.' );

		$name = 123;
		$key  = FrmAppHelper::get_unique_key( $name, $table_name, $column );
		$this->assertIsNotNumeric( $key, 'key should never be numeric.' );

		$super_long_form_key = 'formkeywithlikeseventycharacterscanyouevenimaginehavingthismanyletters';
		// Reserve the form key so one has to be generated with this as the base.
		$this->factory->form->create(
			array( 'form_key' => $super_long_form_key )
		);

		$name    = 'examplefieldkey';
		$form_id = $this->factory->form->create();
		$this->add_field_to_form( $form_id, $name );
		$key = FrmAppHelper::get_unique_key( $name, $table_name, $column );
		$this->assertNotSame( $name, $key, 'Field key should be unique' );
		$this->assertSame( strlen( $name ) + 1, strlen( $key ), 'Field key should be the previous key + "2" incremented counter value' );
		$this->assertSame( $name . 2, $key, 'Key value should increment' );

		$this->add_field_to_form( $form_id, $key );
		$key = FrmAppHelper::get_unique_key( $name, $table_name, $column );
		$this->assertSame( $name . 3, $key, 'Key value should increment' );

		add_filter( 'frm_unique_field_key_separator', array( self::class, 'underscore_key_separator' ) );

		$key = FrmAppHelper::get_unique_key( $name, $table_name, $column );
		$this->assertNotSame( $name, $key, 'Field key should be unique' );
		$this->assertStringContainsString( '___', $key, 'Field key should contain custom separator' );
		$this->assertSame( strlen( $name ) + 4, strlen( $key ), 'Field key should be the previous key + 3 character separator + "2" incremented counter value' );
		$this->assertSame( $name . '___2', $key );

		remove_filter( 'frm_unique_field_key_separator', array( self::class, 'underscore_key_separator' ) );

		// Test form keys
		$table_name = 'frm_forms';
		$column     = 'form_key';
		$unique_key = FrmAppHelper::get_unique_key( $super_long_form_key, $table_name, $column );
		$this->assertLessThanOrEqual( 70, strlen( $unique_key ) );
		$this->assertNotSame( $super_long_form_key, $unique_key );
	}

	public function test_get_unique_key_increments_for_truncated_long_key() {
		$table_name = 'frm_forms';
		$column     = 'form_key';
		$long_key   = str_repeat( 'a', 75 );
		$truncated  = substr( $long_key, 0, 60 );

		$this->factory->form->create( array( 'form_key' => $long_key ) );

		$first = FrmAppHelper::get_unique_key( $long_key, $table_name, $column );
		$this->assertSame( $truncated . '2', $first );
		$this->factory->form->create( array( 'form_key' => $first ) );

		$second = FrmAppHelper::get_unique_key( $long_key, $table_name, $column );
		$this->assertSame( $truncated . '3', $second, 'The suffix should skip keys already created from the truncated key.' );
	}

	private function add_field_to_form( $form_id, $field_key ) {
		$type = 'text';
		$this->factory->field->create( compact( 'type', 'form_id', 'field_key' ) );
	}

	/**
	 * @return string
	 */
	public static function underscore_key_separator() {
		return '___';
	}

	public function test_ctype_xdigit() {
		$this->assertTrue( FrmAppHelper::ctype_xdigit( 'fff' ) );
		$this->assertTrue( FrmAppHelper::ctype_xdigit( 'a1a1a1' ) );
		$this->assertTrue( FrmAppHelper::ctype_xdigit( 'FFF' ) );
		$this->assertFalse( FrmAppHelper::ctype_xdigit( 'fgf' ) );
		$this->assertFalse( FrmAppHelper::ctype_xdigit( 'z1z1z1' ) );
		$this->assertFalse( FrmAppHelper::ctype_xdigit( 'FGF' ) );
	}

	public function test_count_decimals() {
		$this->assertFalse( FrmAppHelper::count_decimals( 'str' ) );
		$this->assertFalse( FrmAppHelper::count_decimals( '1.0.0' ) );
		$this->assertSame( 0, FrmAppHelper::count_decimals( 13 ) );
		$this->assertSame( 0, FrmAppHelper::count_decimals( '13' ) );
		$this->assertSame( 1, FrmAppHelper::count_decimals( 13.1 ) );
		$this->assertSame( 1, FrmAppHelper::count_decimals( '13.1' ) );
		$this->assertSame( 3, FrmAppHelper::count_decimals( 13.123 ) );
		$this->assertSame( 3, FrmAppHelper::count_decimals( '13.123' ) );
	}

	public function test_get_ip_address() {
		$this->assertSame( $_SERVER['REMOTE_ADDR'], FrmAppHelper::get_ip_address() );

		$_SERVER['HTTP_X_FORWARDED_FOR'] = '1.2.3.4';

		$this->assertSame( $_SERVER['REMOTE_ADDR'], FrmAppHelper::get_ip_address(), 'When custom header IPs are disabled, ignore headers like HTTP_X_FORWARDED_FOR.' );
		add_filter( 'frm_use_custom_header_ip', '__return_true' );
		$this->assertSame( '1.2.3.4', FrmAppHelper::get_ip_address(), 'When custom header IPs are enabled, we should check for headers like HTTP_X_FORWARDED_FOR' );
	}

	public function test_human_time_diff() {
		$difference = FrmAppHelper::human_time_diff( 0, 0 );
		$this->assertSame( '0 seconds', $difference );

		$difference = FrmAppHelper::human_time_diff( 0, 1 );
		$this->assertSame( '1 second', $difference );

		$difference = FrmAppHelper::human_time_diff( 0, HOUR_IN_SECONDS );
		$this->assertSame( '1 hour', $difference );

		$difference = FrmAppHelper::human_time_diff( 0, DAY_IN_SECONDS );
		$this->assertSame( '1 day', $difference );

		$difference = FrmAppHelper::human_time_diff( 0, DAY_IN_SECONDS * 2 );
		$this->assertSame( '2 days', $difference );
	}

	public function test_unserialize_or_decode() {
		$json_encoded_string = '{"key":"value"}';
		FrmAppHelper::unserialize_or_decode( $json_encoded_string );
		$this->assertIsArray( $json_encoded_string );
		$this->assertArrayHasKey( 'key', $json_encoded_string );
		$this->assertSame( 'value', $json_encoded_string['key'] );

		$serialized_string = 'a:1:{s:3:"key";s:5:"value";}';
		FrmAppHelper::unserialize_or_decode( $serialized_string );
		$this->assertIsArray( $serialized_string );
		$this->assertArrayHasKey( 'key', $serialized_string );
		$this->assertSame( 'value', $serialized_string['key'] );
	}

	public function test_maybe_unserialize_array() {
		$serialized_string  = 'a:1:{s:3:"key";s:5:"value";}';
		$unserialized_array = FrmAppHelper::maybe_unserialize_array( $serialized_string );
		$this->assertIsArray( $unserialized_array );
		$this->assertArrayHasKey( 'key', $unserialized_array );
		$this->assertSame( 'value', $unserialized_array['key'] );

		$serialized_string = 'O:8:"DateTime":0:{}';
		$unserialized      = FrmAppHelper::maybe_unserialize_array( $serialized_string );
		$this->assertIsString( $unserialized );
		$this->assertSame( 'O:8:"DateTime":0:{}', $unserialized, 'Serialized object data should remain serialized strings.' );
	}

	public function test_clip() {
		// Test a function.
		$echo_function = function () {
			echo '<div>My html</div>';
		};
		$html          = FrmAppHelper::clip( $echo_function );
		$this->assertSame( '<div>My html</div>', $html );

		// Test a callable string.
		$echo_function = self::class . '::echo_function';
		$html          = FrmAppHelper::clip( $echo_function );
		$this->assertSame( '<div>My echo function content</div>', $html );

		// Test something uncallable.
		// Make sure it isn't fatal just in case.
		$echo_function = self::class . '::something_uncallable';
		$html          = FrmAppHelper::clip( $echo_function );
		$this->assertSame( '', $html );
	}

	/**
	 * Echo HTML for the test_clip unit test.
	 *
	 * @return void
	 */
	public static function echo_function() {
		echo '<div>My echo function content</div>';
	}

	public function test_add_dismissable_warning_message() {
		// Test with missing message and option parameters.
		FrmAppHelper::add_dismissable_warning_message();
		$messages = apply_filters( 'frm_message_list', array() );
		$this->assertEmpty( $messages );

		// Test with valid message and option parameters.
		$message = 'Test warning message';
		$option  = 'test_option';
		FrmAppHelper::add_dismissable_warning_message( $message, $option );
		$messages = apply_filters( 'frm_message_list', array() );
		$this->assertNotEmpty( $messages );
		$this->assertArrayHasKey( 0, $messages );
		$this->assertArrayHasKey( 1, $messages );
		$this->assertSame( $message, $messages[0] );

		// Test with dismissed message.
		update_option( $option, true );
		FrmAppHelper::add_dismissable_warning_message( $message, $option );
		$messages = apply_filters( 'frm_message_list', array() );
		$this->assertEmpty( $messages );
	}

	public function test_truncate() {
		$assertions = array(
			array(
				'string'   => 'This is my first example string',
				'length'   => 10,
				'expected' => 'This is my...',
			),
			array(
				'string'   => htmlentities( '<img src="data:image/jpeg;base64,iVBORw0KGgoAAAANSUhEUgAAABkAAAAZCAYAAADE6YVjAAAAGXRFWHRTb2Z0d2FyZQBBZG9iZSBJbWFnZVJlYWR5ccllPAAAAyJpVFh0WE1MOmNvbS5hZG9iZS54bXAAAAAAADw/eHBhY2tldCBiZWdpbj0i77u/IiBpZD0iVzVNME1wQ2VoaUh6cmVTek5UY3prYzlkIj8+IDx4OnhtcG1ldGEgeG1sbnM6eD0iYWRvYmU6bnM6bWV0YS8iIHg6eG1wdGs9IkFkb2JlIFhNUCBDb3JlIDUuMy1jMDExIDY2LjE0NTY2MSwgMjAxMi8wMi8wNi0xNDo1NjoyNyAgICAgICAgIj4gPHJkZjpSREYgeG1sbnM6cmRmPSJodHRwOi8vd3d3LnczLm9yZy8xOTk5LzAyLzIyLXJkZi1zeW50YXgtbnMjIj4gPHJkZjpEZXNjcmlwdGlvbiByZGY6YWJvdXQ9IiIgeG1sbnM6eG1wPSJodHRwOi8vbnMuYWRvYmUuY29tL3hhcC8xLjAvIiB4bWxuczp4bXBNTT0iaHR0cDovL25zLmFkb2JlLmNvbS94YXAvMS4wL21tLyIgeG1sbnM6c3RSZWY9Imh0dHA6Ly9ucy5hZG9iZS5jb20veGFwLzEuMC9zVHlwZS9SZXNvdXJjZVJlZiMiIHhtcDpDcmVhdG9yVG9vbD0iQWRvYmUgUGhvdG9zaG9wIENTNiAoV2luZG93cykiIHhtcE1NOkluc3RhbmNlSUQ9InhtcC5paWQ6MEVBMTczNDg3QzA5MTFFNjk3ODM5NjQyRjE2RjA3QTkiIHhtcE1NOkRvY3VtZW50SUQ9InhtcC5kaWQ6MEVBMTczNDk3QzA5MTFFNjk3ODM5NjQyRjE2RjA3QTkiPiA8eG1wTU06RGVyaXZlZEZyb20gc3RSZWY6aW5zdGFuY2VJRD0ieG1wLmlpZDowRUExNzM0NjdDMDkxMUU2OTc4Mzk2NDJGMTZGMDdBOSIgc3RSZWY6ZG9jdW1lbnRJRD0ieG1wLmRpZDowRUExNzM0NzdDMDkxMUU2OTc4Mzk2NDJGMTZGMDdBOSIvPiA8L3JkZjpEZXNjcmlwdGlvbj4gPC9yZGY6UkRGPiA8L3g6eG1wbWV0YT4gPD94cGFja2V0IGVuZD0iciI/PjjUmssAAAGASURBVHjatJaxTsMwEIbpIzDA6FaMMPYJkDKzVYU+QFeEGPIKfYU8AETkCYI6wANkZQwIKRNDB1hA0Jrf0rk6WXZ8BvWkb4kv99vn89kDrfVexBSYgVNwDA7AN+jAK3gEd+AlGMGIBFDgFvzouK3JV/lihQTOwLtOtw9wIRG5pJn91Tbgqk9kSk7GViADrTD4HCyZ0NQnomi51sb0fUyCMQEbp2WpU67IjfNjwcYyoUDhjJVcZBjYBy40j4wXgaobWoe8Z6Y80CJBwFpunepIzt2AUgFjtXXshNXjVmMh+K+zzp/CMs0CqeuzrxSRpbOKfdCkiMTS1VBQ41uxMyQR2qbrXiiwYN3ACh1FDmsdK2Eu4J6Tlo31dYVtCY88h5ELZIJJ+IRMzBHfyJINrigNkt5VsRiub9nXICdsYyVd2NcVvA3ScE5t2rb5JuEeyZnAhmLt9NK63vX1O5Pe8XaPSuGq1uTrfUgMEp9EJ+CQvr+BJ/AAKvAcCiAR+bf9CjAAluzmdX4AEIIAAAAASUVORK5CYII=">' ), // phpcs:ignore SlevomatCodingStandard.Files.LineLength.LineTooLong
				'length'   => 60,
				'expected' => '&lt;img src=&quot;data:image/jpeg;base64,iVBORw0KGgoAAAANSUhEUgAAABkAA',
			),
		);

		foreach ( $assertions as $assertion ) {
			$result = FrmAppHelper::truncate( $assertion['string'], $assertion['length'] );
			$this->assertSame( $assertion['expected'], $result );
		}
	}

	public function test_truncate_with_force_length_limit() {
		// Test force_length_limit=false (default - can exceed limit slightly)
		$result = FrmAppHelper::truncate( 'This is a test string that is quite long', 10, 3, '...', false );
		$this->assertLessThanOrEqual( 20, strlen( $result ), 'Default behavior allows some overage' );

		// Test force_length_limit=true (strict limit)
		$result = FrmAppHelper::truncate( 'This is a test string that is quite long', 10, 3, '', true );
		$this->assertSame( 'This is a ', $result );
		$this->assertLessThanOrEqual( 10, strlen( $result ), 'Force limit should not exceed length' );

		// Test with multibyte characters (Ø)
		$result = FrmAppHelper::truncate( 'Test with Ø character and more text here', 20, 1, '', true );
		$this->assertLessThanOrEqual( 20, mb_strlen( $result ), 'Force limit should handle multibyte characters' );
		$this->assertStringContainsString( 'Ø', $result, 'Multibyte character should be preserved' );

		// Test strict limit for 255 characters (database column limit)
		$long_string = str_repeat( 'a', 300 );
		$result      = FrmAppHelper::truncate( $long_string, 255, 1, '', true );
		$this->assertSame( 255, strlen( $result ), 'Should be exactly 255 characters' );

		// Test with multibyte string at 255 limit
		$mb_string = str_repeat( 'Ø', 300 );
		$result    = FrmAppHelper::truncate( $mb_string, 255, 1, '', true );
		$this->assertLessThanOrEqual( 255, mb_strlen( $result ), 'Multibyte string should not exceed 255 characters' );

		// Test short string with force_length_limit
		$result = FrmAppHelper::truncate( 'Short', 10, 3, '', true );
		$this->assertSame( 'Short', $result, 'Short string should not be modified' );
	}

	public function test_recursive_function_map() {
		$test_cases = array(
			array(
				'input'    => array( 'Apple', 'Banana', '', null ),
				'function' => 'strlen',
				'expected' => array( 5, 6, 0, 0 ),
			),
			array(
				'input'    => array( '  Apple', '  Banana  ', '   ', null ),
				'function' => 'trim',
				'expected' => array( 'Apple', 'Banana', '', '' ),
			),
			array(
				'input'    => array( '&gt;', '&amp;' ),
				'function' => 'htmlspecialchars_decode',
				'expected' => array( '>', '&' ),
			),
		);

		foreach ( $test_cases as $test_case ) {
			$result = FrmAppHelper::recursive_function_map( $test_case['input'], $test_case['function'] );
			$this->assertSame( $test_case['expected'], $result );
		}
	}

	/**
	 * The Surveys/Quizzes admin scripts are only ever enqueued on the form
	 * builder page, so dequeuing them there breaks Likert row controls
	 * whenever something else (the welcome checklist) also runs this method.
	 *
	 * @see FrmAppHelper::dequeue_extra_global_scripts
	 */
	public function test_dequeue_extra_global_scripts_keeps_scripts_on_form_builder_page() {
		global $pagenow;
		$original_pagenow = $pagenow;
		$pagenow          = 'admin.php'; // phpcs:ignore WordPress.WP.GlobalVariablesOverride.Prohibited

		$_GET['page']       = 'formidable';
		$_GET['frm_action'] = 'edit';

		wp_register_script( 'frm-surveys-admin', 'frm-surveys-admin.js', array(), '1.0', true );
		wp_enqueue_script( 'frm-surveys-admin' );
		wp_register_script( 'frm-quizzes-form-action', 'frm-quizzes-form-action.js', array(), '1.0', true );
		wp_enqueue_script( 'frm-quizzes-form-action' );

		FrmAppHelper::dequeue_extra_global_scripts();

		$this->assertTrue( wp_script_is( 'frm-surveys-admin', 'enqueued' ), 'Surveys admin script should stay enqueued on the form builder page.' );
		$this->assertTrue( wp_script_is( 'frm-quizzes-form-action', 'enqueued' ), 'Quizzes form action script should stay enqueued on the form builder page.' );

		$pagenow = $original_pagenow; // phpcs:ignore WordPress.WP.GlobalVariablesOverride.Prohibited
		unset( $_GET['page'], $_GET['frm_action'] );
		wp_dequeue_script( 'frm-surveys-admin' );
		wp_dequeue_script( 'frm-quizzes-form-action' );
	}

	public function test_dequeue_extra_global_scripts_elsewhere() {
		global $pagenow;
		$original_pagenow = $pagenow;
		$pagenow          = 'admin.php'; // phpcs:ignore WordPress.WP.GlobalVariablesOverride.Prohibited

		$_GET['page'] = 'formidable-addons';

		wp_register_script( 'frm-surveys-admin', 'frm-surveys-admin.js', array(), '1.0', true );
		wp_enqueue_script( 'frm-surveys-admin' );
		wp_register_script( 'frm-quizzes-form-action', 'frm-quizzes-form-action.js', array(), '1.0', true );
		wp_enqueue_script( 'frm-quizzes-form-action' );

		FrmAppHelper::dequeue_extra_global_scripts();

		$this->assertFalse( wp_script_is( 'frm-surveys-admin', 'enqueued' ) );
		$this->assertFalse( wp_script_is( 'frm-quizzes-form-action', 'enqueued' ) );

		$pagenow = $original_pagenow; // phpcs:ignore WordPress.WP.GlobalVariablesOverride.Prohibited
		unset( $_GET['page'] );
	}

	public function test_should_focus_first_error_defaults_true_without_a_form() {
		$this->assertTrue( FrmAppHelper::should_focus_first_error() );
	}

	public function test_error_focus_and_alert_role_defaults_when_summary_is_active() {
		$form = $this->factory->form->create_and_get();

		// The clickable summary is on by default, so it should own both focus and the
		// alert announcement, and the old per-field mechanisms should stand down.
		$this->assertTrue( FrmAppHelper::should_focus_error_summary( $form ) );
		$this->assertFalse( FrmAppHelper::should_focus_first_error( $form ) );
		$this->assertFalse( FrmAppHelper::should_include_alert_role_on_field_errors( $form ) );
	}

	public function test_error_focus_and_alert_role_defaults_when_summary_is_off() {
		$form = $this->factory->form->create_and_get();

		add_filter( 'frm_show_clickable_field_errors', '__return_false' );

		$this->assertFalse( FrmAppHelper::should_focus_error_summary( $form ) );
		$this->assertTrue( FrmAppHelper::should_focus_first_error( $form ) );
		$this->assertTrue( FrmAppHelper::should_include_alert_role_on_field_errors( $form ) );
		remove_filter( 'frm_show_clickable_field_errors', '__return_false' );
	}

	public function test_should_focus_error_summary_can_be_filtered_off() {
		$form = $this->factory->form->create_and_get();

		add_filter( 'frm_focus_error_summary', '__return_false' );
		$this->assertFalse( FrmAppHelper::should_focus_error_summary( $form ) );
		remove_filter( 'frm_focus_error_summary', '__return_false' );
	}

	/**
	 * Filtering the summary's own focus off must fall back to focusing the first field —
	 * not leave both resolving false, which would leave focus going nowhere.
	 *
	 * @see FrmAppHelper::should_focus_first_error
	 * @see FrmAppHelper::resolve_error_focus_target
	 */
	public function test_focus_falls_back_to_first_error_when_summary_focus_is_filtered_off() {
		$form = $this->factory->form->create_and_get();

		add_filter( 'frm_focus_error_summary', '__return_false' );

		$this->assertTrue( FrmAppHelper::should_focus_first_error( $form ) );
		$this->assertSame(
			array(
				'focus_first_error'   => true,
				'focus_error_summary' => false,
			),
			FrmAppHelper::resolve_error_focus_target( $form )
		);
		remove_filter( 'frm_focus_error_summary', '__return_false' );
	}

	public function test_resolve_error_focus_target_prioritizes_summary_when_both_resolve_true() {
		$form = $this->factory->form->create_and_get();

		// Force the old mechanism back on even though the summary auto-resolved it off.
		add_filter( 'frm_focus_first_error', '__return_true' );

		$this->setExpectedIncorrectUsage( 'FrmAppHelper::resolve_error_focus_target' );

		$target = FrmAppHelper::resolve_error_focus_target( $form );

		$this->assertTrue( $target['focus_error_summary'] );
		$this->assertFalse( $target['focus_first_error'] );

		remove_filter( 'frm_focus_first_error', '__return_true' );
	}

	public function test_resolve_error_focus_target_without_conflict() {
		$form   = $this->factory->form->create_and_get();
		$target = FrmAppHelper::resolve_error_focus_target( $form );

		$this->assertSame(
			array(
				'focus_first_error'   => false,
				'focus_error_summary' => true,
			),
			$target
		);
	}

	/**
	 * Filter callbacks added by the localized site link tests, so tearDown can remove them.
	 *
	 * @var array
	 */
	private $localized_site_filters = array();

	public function tearDown(): void {
		foreach ( $this->localized_site_filters as $filter ) {
			remove_filter( $filter[0], $filter[1], $filter[2] );
		}
		$this->localized_site_filters = array();

		parent::tearDown();
	}

	/**
	 * @param string   $hook
	 * @param callable $callback
	 * @param int      $accepted_args
	 *
	 * @return void
	 */
	private function add_localized_site_filter( $hook, $callback, $accepted_args = 1 ) {
		add_filter( $hook, $callback, 10, $accepted_args );
		$this->localized_site_filters[] = array( $hook, $callback, 10 );
	}

	/**
	 * @param string $locale
	 *
	 * @return void
	 */
	private function set_localized_site_locale( $locale ) {
		$this->add_localized_site_filter(
			'pre_determine_locale',
			function () use ( $locale ) {
				return $locale;
			}
		);
	}

	/**
	 * @param array|string $sites
	 *
	 * @return void
	 */
	private function set_localized_site_pages( $sites ) {
		$this->add_localized_site_filter(
			'frm_localized_site_pages',
			function () use ( $sites ) {
				return $sites;
			},
			2
		);
	}

	/**
	 * @return array
	 */
	private function get_german_site_map() {
		return array(
			'de' => array(
				'url'   => 'https://formidableforms.com/de/',
				'pages' => array( 'lite-upgrade', 'pricing/' ),
			),
		);
	}

	/**
	 * @return array
	 */
	private function get_portuguese_site_map() {
		return array(
			'pt'    => array(
				'url'   => 'https://formidableforms.com/pt/',
				'pages' => array( 'pricing' ),
			),
			'pt_BR' => array(
				'url'   => 'https://formidableforms.com/pt-br/',
				'pages' => array( 'pricing' ),
			),
		);
	}

	public function test_localized_site_links_unchanged_with_default_empty_map() {
		$english_upgrade = FrmAppHelper::admin_upgrade_link( 'test', 'pricing/' );
		$english_utm     = FrmAppHelper::maybe_add_missing_utm( 'https://formidableforms.com/lite-upgrade/', array() );

		$this->set_localized_site_locale( 'de_DE' );

		$upgrade = FrmAppHelper::admin_upgrade_link( 'test', 'pricing/' );
		$utm     = FrmAppHelper::maybe_add_missing_utm( 'https://formidableforms.com/lite-upgrade/', array() );

		$this->assertSame( $english_upgrade, $upgrade );
		$this->assertSame( $english_utm, $utm );
		$this->assertStringContainsString( 'https://formidableforms.com/pricing/', $upgrade );
		$this->assertStringNotContainsString( '/de/', $upgrade );
		$this->assertStringContainsString( 'https://formidableforms.com/lite-upgrade/', $utm );
		$this->assertStringNotContainsString( '/de/', $utm );
	}

	public function test_localized_site_filter_receives_empty_default_and_locale() {
		$received = array();
		$this->add_localized_site_filter(
			'frm_localized_site_pages',
			function ( $sites, $locale ) use ( &$received ) {
				$received = array( $sites, $locale );
				return $sites;
			},
			2
		);
		$this->set_localized_site_locale( 'de_DE' );

		FrmAppHelper::admin_upgrade_link( 'test' );

		$this->assertSame( array( array(), 'de_DE' ), $received );
	}

	public function test_admin_upgrade_link_is_localized_when_page_is_listed() {
		$this->set_localized_site_locale( 'de_DE' );
		$this->set_localized_site_pages( $this->get_german_site_map() );

		$link = FrmAppHelper::admin_upgrade_link( 'test' );

		$this->assertSame( 0, strpos( $link, 'https://formidableforms.com/de/lite-upgrade/?' ) );
		$this->assertStringContainsString( 'utm_source=plugin', $link );
		$this->assertStringContainsString( 'utm_campaign=test', $link );

		$link = FrmAppHelper::admin_upgrade_link( 'test', 'pricing/' );
		$this->assertSame( 0, strpos( $link, 'https://formidableforms.com/de/pricing/?' ) );
	}

	public function test_admin_upgrade_link_keeps_anchor_when_localized() {
		$this->set_localized_site_locale( 'de_DE' );
		$this->set_localized_site_pages( $this->get_german_site_map() );

		$link = FrmAppHelper::admin_upgrade_link(
			array(
				'campaign' => 'x',
				'anchor'   => 'faq',
			)
		);

		$this->assertSame( 0, strpos( $link, 'https://formidableforms.com/de/lite-upgrade/?' ) );
		$this->assertStringContainsString( 'utm_source=plugin', $link );
		$this->assertStringContainsString( 'utm_campaign=x', $link );
		$this->assertSame( '#faq', substr( $link, -4 ) );
	}

	public function test_localized_site_links_leave_unlisted_pages_in_english() {
		$this->set_localized_site_locale( 'de_DE' );
		$this->set_localized_site_pages( $this->get_german_site_map() );

		$link = FrmAppHelper::admin_upgrade_link( 'test', 'knowledgebase/foo/' );
		$this->assertSame( 0, strpos( $link, 'https://formidableforms.com/knowledgebase/foo/?' ) );
		$this->assertStringNotContainsString( '/de/', $link );

		$link = FrmAppHelper::maybe_add_missing_utm( 'https://formidableforms.com/knowledgebase/foo/', array() );
		$this->assertSame( 0, strpos( $link, 'https://formidableforms.com/knowledgebase/foo/?' ) );
	}

	public function test_localized_site_links_ignore_the_site_root() {
		$this->set_localized_site_locale( 'de_DE' );
		$this->set_localized_site_pages( $this->get_german_site_map() );

		$link = FrmAppHelper::maybe_add_missing_utm( 'https://formidableforms.com/', array() );

		$this->assertSame( 0, strpos( $link, 'https://formidableforms.com/?' ) );
	}

	public function test_localized_site_links_use_language_for_regional_locales() {
		$this->set_localized_site_locale( 'de_DE_formal' );
		$this->set_localized_site_pages( $this->get_german_site_map() );

		$link = FrmAppHelper::admin_upgrade_link( 'test' );

		$this->assertSame( 0, strpos( $link, 'https://formidableforms.com/de/lite-upgrade/?' ) );
	}

	public function test_localized_site_links_prefer_exact_locale_over_language() {
		$this->set_localized_site_locale( 'pt_BR' );
		$this->set_localized_site_pages( $this->get_portuguese_site_map() );

		$link = FrmAppHelper::admin_upgrade_link( 'test', 'pricing/' );

		$this->assertSame( 0, strpos( $link, 'https://formidableforms.com/pt-br/pricing/?' ) );
	}

	public function test_localized_site_links_fall_back_to_language_key() {
		$this->set_localized_site_locale( 'pt_PT' );
		$this->set_localized_site_pages( $this->get_portuguese_site_map() );

		$link = FrmAppHelper::admin_upgrade_link( 'test', 'pricing/' );

		$this->assertSame( 0, strpos( $link, 'https://formidableforms.com/pt/pricing/?' ) );
	}

	public function test_localized_site_links_stay_english_for_locale_without_a_site() {
		$this->set_localized_site_locale( 'fr_FR' );
		$this->set_localized_site_pages( $this->get_german_site_map() );

		$link = FrmAppHelper::admin_upgrade_link( 'test' );

		$this->assertSame( 0, strpos( $link, 'https://formidableforms.com/lite-upgrade/?' ) );
	}

	public function test_maybe_add_missing_utm_only_localizes_formidableforms_com() {
		$this->set_localized_site_locale( 'de_DE' );
		$this->set_localized_site_pages( $this->get_german_site_map() );

		$link = FrmAppHelper::maybe_add_missing_utm( 'https://sandbox.formidableforms.com/lite-upgrade/', array() );
		$this->assertSame( 0, strpos( $link, 'https://sandbox.formidableforms.com/lite-upgrade/?' ) );

		$link = FrmAppHelper::maybe_add_missing_utm( 'https://wordpress.org/lite-upgrade/', array() );
		$this->assertSame( 0, strpos( $link, 'https://wordpress.org/lite-upgrade/?' ) );

		$link = FrmAppHelper::maybe_add_missing_utm( 'https://www.formidableforms.com/pricing/', array() );
		$this->assertSame( 0, strpos( $link, 'https://formidableforms.com/de/pricing/?' ) );
		$this->assertStringContainsString( 'utm_source=plugin', $link );
	}

	public function test_localized_site_links_are_not_double_prefixed() {
		$this->set_localized_site_locale( 'de_DE' );
		$this->set_localized_site_pages( $this->get_german_site_map() );

		$link = FrmAppHelper::maybe_add_missing_utm( 'https://formidableforms.com/de/pricing/', array() );
		$this->assertSame( 0, strpos( $link, 'https://formidableforms.com/de/pricing/?' ) );
		$this->assertStringNotContainsString( '/de/de/', $link );

		$link = FrmAppHelper::admin_upgrade_link( 'test', 'de/pricing/' );
		$this->assertSame( 0, strpos( $link, 'https://formidableforms.com/de/pricing/?' ) );
		$this->assertStringNotContainsString( '/de/de/', $link );
	}

	public function test_localized_site_links_ignore_malformed_filter_values() {
		$malformed = array(
			'string'                => 'string',
			'site is not an array'  => array( 'de' => 'x' ),
			'empty url'             => array( 'de' => array( 'url' => '' ) ),
			'missing pages'         => array( 'de' => array( 'url' => 'https://formidableforms.com/de/' ) ),
			'pages is not an array' => array(
				'de' => array(
					'url'   => 'https://formidableforms.com/de/',
					'pages' => 'lite-upgrade',
				),
			),
			'url is not a string'   => array(
				'de' => array(
					'url'   => array( 'https://formidableforms.com/de/' ),
					'pages' => array( 'lite-upgrade' ),
				),
			),
			'page is not a string'  => array(
				'de' => array(
					'url'   => 'https://formidableforms.com/de/',
					'pages' => array( 123, null, array( 'lite-upgrade' ) ),
				),
			),
		);

		$this->set_localized_site_locale( 'de_DE' );

		foreach ( $malformed as $label => $value ) {
			$this->set_localized_site_pages( $value );

			$link = FrmAppHelper::admin_upgrade_link( 'test' );
			$this->assertSame( 0, strpos( $link, 'https://formidableforms.com/lite-upgrade/?' ), $label );

			$link = FrmAppHelper::maybe_add_missing_utm( 'https://formidableforms.com/lite-upgrade/', array() );
			$this->assertSame( 0, strpos( $link, 'https://formidableforms.com/lite-upgrade/?' ), $label );

			// Remove this value's filter so the next one is the only one applied.
			$filter = array_pop( $this->localized_site_filters );
			remove_filter( $filter[0], $filter[1], $filter[2] );
		}
	}

	public function test_localized_site_links_match_page_without_trailing_slash() {
		$this->set_localized_site_locale( 'de_DE' );
		$this->set_localized_site_pages( $this->get_german_site_map() );

		$link = FrmAppHelper::maybe_add_missing_utm( 'https://formidableforms.com/pricing', array() );

		$this->assertSame( 0, strpos( $link, 'https://formidableforms.com/de/pricing?' ) );
	}

	public function test_localized_site_links_keep_query_string_and_anchor_in_maybe_add_missing_utm() {
		$this->set_localized_site_locale( 'de_DE' );
		$this->set_localized_site_pages( $this->get_german_site_map() );

		$link = FrmAppHelper::maybe_add_missing_utm( 'https://formidableforms.com/pricing/?utm_source=abc#faq', array() );

		$this->assertSame( 0, strpos( $link, 'https://formidableforms.com/de/pricing/?' ) );
		$this->assertStringContainsString( 'utm_source=abc', $link );
		$this->assertStringContainsString( '#faq', $link );
	}

	public function test_localized_site_links_are_used_in_affiliate_url() {
		$this->set_localized_site_locale( 'de_DE' );
		$this->set_localized_site_pages( $this->get_german_site_map() );
		$this->add_localized_site_filter(
			'frm_affiliate_id',
			function () {
				return 123;
			}
		);

		$link = FrmAppHelper::admin_upgrade_link( 'test' );

		$this->assertStringContainsString( 'u=123', $link );
		$this->assertStringContainsString( urlencode( 'formidableforms.com/de/lite-upgrade/' ), $link );
	}

	public function test_localized_site_links_ignore_urls_outside_formidableforms_com() {
		$this->set_localized_site_locale( 'de_DE' );

		$bad_urls = array(
			'javascript:alert(1)//',
			'https://evil.com/de/',
			'http://formidableforms.com/de/',
			'https://formidableforms.com.evil.com/de/',
		);

		foreach ( $bad_urls as $bad_url ) {
			$this->set_localized_site_pages(
				array(
					'de' => array(
						'url'   => $bad_url,
						'pages' => array( 'lite-upgrade' ),
					),
				)
			);

			$link = FrmAppHelper::admin_upgrade_link( 'test' );
			$this->assertSame( 0, strpos( $link, 'https://formidableforms.com/lite-upgrade/?' ), $bad_url );

			$link = FrmAppHelper::maybe_add_missing_utm( 'https://formidableforms.com/lite-upgrade/', array() );
			$this->assertSame( 0, strpos( $link, 'https://formidableforms.com/lite-upgrade/?' ), $bad_url );

			// Remove this value's filter so the next one is the only one applied.
			$filter = array_pop( $this->localized_site_filters );
			remove_filter( $filter[0], $filter[1], $filter[2] );
		}
	}

	public function test_localized_site_links_trim_whitespace_around_site_url() {
		$this->set_localized_site_locale( 'de_DE' );
		$this->set_localized_site_pages(
			array(
				'de' => array(
					'url'   => ' https://formidableforms.com/de/ ',
					'pages' => array( 'lite-upgrade' ),
				),
			)
		);

		$link = FrmAppHelper::admin_upgrade_link( 'test' );

		$this->assertSame( 0, strpos( $link, 'https://formidableforms.com/de/lite-upgrade/?' ) );
	}

	public function test_localized_site_links_fall_back_to_language_when_locale_entry_is_malformed() {
		$sites = $this->get_german_site_map();
		$sites['de_DE'] = 'junk';

		$this->set_localized_site_locale( 'de_DE' );
		$this->set_localized_site_pages( $sites );

		$link = FrmAppHelper::admin_upgrade_link( 'test' );

		$this->assertSame( 0, strpos( $link, 'https://formidableforms.com/de/lite-upgrade/?' ) );
	}

	public function test_localized_site_links_do_not_double_a_leading_slash_in_the_path() {
		$this->set_localized_site_locale( 'de_DE' );
		$this->set_localized_site_pages( $this->get_german_site_map() );

		$link = FrmAppHelper::maybe_add_missing_utm( 'https://formidableforms.com//pricing/', array() );

		$this->assertSame( 0, strpos( $link, 'https://formidableforms.com/de/pricing/?' ) );
		$this->assertStringNotContainsString( '//pricing', $link );
	}
}
