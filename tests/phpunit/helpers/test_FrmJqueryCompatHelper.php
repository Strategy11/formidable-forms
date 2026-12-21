<?php
/**
 * Loading jQuery for the scripts that still need it now that formidable.js does not.
 *
 * @package Formidable
 */

/**
 * @group scripts
 */
class test_FrmJqueryCompatHelper extends FrmUnitTest {

	/**
	 * The scripts before the test, restored after it.
	 *
	 * @var WP_Scripts|null
	 */
	private $previous_scripts;

	public function setUp(): void {
		parent::setUp();

		global $wp_scripts;
		$this->previous_scripts = $wp_scripts;
		$wp_scripts             = null; // phpcs:ignore WordPress.WP.GlobalVariablesOverride.Prohibited

		// Registers jquery the way WordPress does.
		wp_scripts();
		wp_register_script( 'formidable', FrmAppHelper::plugin_url() . '/js/formidable.js', FrmJqueryCompatHelper::get_formidable_script_deps( false ), '1', true );
		FrmJqueryCompatHelper::register( '1', '' );
	}

	public function tearDown(): void {
		global $wp_scripts;
		$wp_scripts = $this->previous_scripts; // phpcs:ignore WordPress.WP.GlobalVariablesOverride.Prohibited

		remove_all_filters( 'frm_combined_js_files' );
		remove_all_filters( 'frm_jquery_free_script_handles' );

		parent::tearDown();
	}

	/**
	 * @covers FrmJqueryCompatHelper::get_formidable_script_deps
	 */
	public function test_formidable_script_does_not_need_jquery() {
		$this->assertSame( array(), FrmJqueryCompatHelper::get_formidable_script_deps( false ) );
		$this->assertSame( array(), wp_scripts()->registered['formidable']->deps );

		// The combined file holds only formidable.js until Pro or an add-on adds to it.
		$this->assertSame( array(), FrmJqueryCompatHelper::get_formidable_script_deps( true ) );

		add_filter(
			'frm_combined_js_files',
			function ( $files ) {
				$files[] = '/path/to/formidablepro.min.js';
				return $files;
			}
		);
		$this->assertSame( array( 'jquery' ), FrmJqueryCompatHelper::get_formidable_script_deps( true ) );
	}

	/**
	 * @covers FrmJqueryCompatHelper::register
	 */
	public function test_register() {
		$compat = wp_scripts()->registered[ FrmJqueryCompatHelper::HANDLE ];

		$this->assertSame( array( 'jquery', 'formidable' ), $compat->deps );
		$this->assertStringEndsWith( '/js/frm-jquery-compat.js', $compat->src );
		$this->assertSame( 9, has_action( 'wp_print_footer_scripts', array( 'FrmJqueryCompatHelper', 'maybe_load' ) ) );
		$this->assertSame( 9, has_action( 'admin_print_footer_scripts', array( 'FrmJqueryCompatHelper', 'maybe_load' ) ) );
	}

	/**
	 * A form on its own does not load jQuery.
	 *
	 * @covers FrmJqueryCompatHelper::maybe_load
	 */
	public function test_form_alone_does_not_load_jquery() {
		wp_enqueue_script( 'formidable' );
		// The captcha script depends on formidable, but not on jQuery.
		wp_register_script( 'captcha-api', 'https://example.test/api.js', array( 'formidable' ), '3', true );
		wp_enqueue_script( 'captcha-api' );

		FrmJqueryCompatHelper::maybe_load();

		$this->assertFalse( wp_script_is( FrmJqueryCompatHelper::HANDLE, 'enqueued' ) );
		$this->assertSame( array( 'formidable' ), wp_scripts()->registered['captcha-api']->deps );
		$this->assertNotContains( 'jquery', $this->get_print_order() );
	}

	/**
	 * A script that depends on formidable, like Pro or an add-on, gets jQuery and the compatibility
	 * script before it, since it may use jQuery without listing it.
	 *
	 * @covers FrmJqueryCompatHelper::maybe_load
	 */
	public function test_dependent_script_loads_jquery_and_compat() {
		wp_register_script( 'frm-addon', 'https://example.test/addon.js', array( 'formidable' ), '1', true );
		wp_register_script( 'frm-addon-unused', 'https://example.test/unused.js', array( 'formidable' ), '1', true );
		wp_enqueue_script( 'frm-addon' );

		FrmJqueryCompatHelper::maybe_load();

		$this->assertSame( array( 'formidable', FrmJqueryCompatHelper::HANDLE ), wp_scripts()->registered['frm-addon']->deps );
		$this->assertTrue( wp_script_is( FrmJqueryCompatHelper::HANDLE, 'enqueued' ) );

		// Formidable.js may print before jQuery, since it does not need it. The add-on prints after both.
		$order = $this->get_print_order();
		$this->assertLessThan( array_search( FrmJqueryCompatHelper::HANDLE, $order, true ), array_search( 'jquery-core', $order, true ) );
		$this->assertLessThan( array_search( FrmJqueryCompatHelper::HANDLE, $order, true ), array_search( 'formidable', $order, true ) );
		$this->assertLessThan( array_search( 'frm-addon', $order, true ), array_search( FrmJqueryCompatHelper::HANDLE, $order, true ) );
		$this->assertNotContains( 'frm-addon-unused', $order );

		// Running again, as the footer does after the header, adds nothing twice.
		FrmJqueryCompatHelper::maybe_load();
		$this->assertSame( array( 'formidable', FrmJqueryCompatHelper::HANDLE ), wp_scripts()->registered['frm-addon']->deps );
	}

	/**
	 * When the theme or another plugin loads jQuery, jQuery handlers for Formidable events, like a
	 * snippet listening for frmFormComplete, still get the event arguments.
	 *
	 * @covers FrmJqueryCompatHelper::maybe_load
	 */
	public function test_compat_loads_when_jquery_is_on_the_page() {
		wp_enqueue_script( 'formidable' );
		wp_enqueue_script( 'jquery' );

		FrmJqueryCompatHelper::maybe_load();

		$this->assertTrue( wp_script_is( FrmJqueryCompatHelper::HANDLE, 'enqueued' ) );
	}

	/**
	 * Without a form on the page, nothing changes.
	 *
	 * @covers FrmJqueryCompatHelper::maybe_load
	 */
	public function test_nothing_changes_without_a_form() {
		wp_register_script( 'frm-addon', 'https://example.test/addon.js', array( 'formidable' ), '1', true );
		wp_enqueue_script( 'jquery' );

		FrmJqueryCompatHelper::maybe_load();

		$this->assertFalse( wp_script_is( FrmJqueryCompatHelper::HANDLE, 'enqueued' ) );
		$this->assertSame( array( 'formidable' ), wp_scripts()->registered['frm-addon']->deps );
	}

	/**
	 * An add-on that does not use jQuery can say so.
	 *
	 * @covers FrmJqueryCompatHelper::maybe_load
	 */
	public function test_jquery_free_scripts_filter() {
		add_filter(
			'frm_jquery_free_script_handles',
			function ( $handles ) {
				$handles[] = 'frm-vanilla-addon';
				return $handles;
			}
		);
		wp_register_script( 'frm-vanilla-addon', 'https://example.test/vanilla.js', array( 'formidable' ), '1', true );
		wp_enqueue_script( 'frm-vanilla-addon' );

		FrmJqueryCompatHelper::maybe_load();

		$this->assertSame( array( 'formidable' ), wp_scripts()->registered['frm-vanilla-addon']->deps );
		$this->assertFalse( wp_script_is( FrmJqueryCompatHelper::HANDLE, 'enqueued' ) );
	}

	/**
	 * The scripts WordPress would print for the queue, in order.
	 *
	 * @return string[]
	 */
	private function get_print_order() {
		$scripts = wp_scripts();
		$scripts->all_deps( $scripts->queue );

		return $scripts->to_do;
	}
}
