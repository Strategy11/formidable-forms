<?php

/**
 * @group ajax
 * @group help-launcher
 *
 * @covers FrmHelpLauncherController
 */
#[\PHPUnit\Framework\Attributes\Group( 'ajax' )]
#[\PHPUnit\Framework\Attributes\Group( 'help-launcher' )]
#[\PHPUnit\Framework\Attributes\CoversClass( FrmHelpLauncherController::class )]
class test_FrmHelpLauncherController extends FrmAjaxUnitTest {

	/**
	 * Inbox messages shown by the frm_filter_inbox filter.
	 *
	 * @var array
	 */
	private $inbox_messages = array();

	public function setUp(): void {
		parent::setUp();

		delete_option( FrmHelpLauncherController::VERSION_OPTION );
		delete_option( 'frm_first_activation' );
		$this->inbox_messages = array();
	}

	public function tearDown(): void {
		remove_filter( 'frm_filter_inbox', array( $this, 'filter_inbox' ) );
		delete_option( FrmHelpLauncherController::VERSION_OPTION );
		delete_option( 'frm_first_activation' );
		$_POST    = array();
		$_REQUEST = array();
		parent::tearDown();
	}

	/**
	 * @param array $messages
	 *
	 * @return array
	 */
	public function filter_inbox( $messages ) {
		return $this->inbox_messages;
	}

	/**
	 * @param string $method
	 * @param array  $args
	 *
	 * @return mixed
	 */
	private function call( $method, $args = array() ) {
		$m = new ReflectionMethod( 'FrmHelpLauncherController', $method );
		$m->setAccessible( true );
		return $m->invokeArgs( null, $args );
	}

	/**
	 * @return string
	 */
	private function release() {
		return $this->call( 'get_feature_release' );
	}

	/**
	 * @param string $nonce
	 *
	 * @return string
	 */
	private function seen_response( $nonce ) {
		$_POST['nonce']    = $nonce;
		$_REQUEST['nonce'] = $nonce;
		return $this->trigger_action( 'frm_whats_new_seen' );
	}

	public function test_ajax_whats_new_seen_rejects_a_bad_nonce() {
		$this->set_as_user_role( 'administrator' );

		$this->seen_response( 'not-a-nonce' );

		$this->assertSame( '', get_user_meta( $this->user_id, FrmHelpLauncherController::WHATS_NEW_SEEN_META, true ) );
	}

	public function test_ajax_whats_new_seen_rejects_a_user_without_the_capability() {
		$this->set_as_user_role( 'subscriber' );

		$response = $this->seen_response( wp_create_nonce( 'frm_ajax' ) );

		$this->assertSame( '', get_user_meta( $this->user_id, FrmHelpLauncherController::WHATS_NEW_SEEN_META, true ) );
		$this->assertStringNotContainsString( '"success":true', $response );
	}

	public function test_ajax_whats_new_seen_saves_the_release_for_the_user() {
		$this->set_as_user_role( 'administrator' );

		$response = $this->seen_response( wp_create_nonce( 'frm_ajax' ) );

		$this->assertStringContainsString( '"success":true', $response );
		$this->assertSame( $this->release(), get_user_meta( $this->user_id, FrmHelpLauncherController::WHATS_NEW_SEEN_META, true ) );
	}

	public function test_track_version_gives_a_new_install_no_dot() {
		$this->call( 'track_version' );

		$saved = get_option( FrmHelpLauncherController::VERSION_OPTION );
		$this->assertSame( $this->release(), $saved['v'] );
		$this->assertSame( 0, $saved['at'] );
	}

	public function test_track_version_marks_an_existing_install_as_just_updated() {
		update_option( 'frm_first_activation', time() - 10 * DAY_IN_SECONDS );

		$this->call( 'track_version' );

		$saved = get_option( FrmHelpLauncherController::VERSION_OPTION );
		$this->assertSame( $this->release(), $saved['v'] );
		$this->assertEqualsWithDelta( time(), $saved['at'], 5 );
	}

	public function test_track_version_marks_a_feature_release_change() {
		update_option(
			FrmHelpLauncherController::VERSION_OPTION,
			array(
				'v'  => '0.1',
				'at' => 0,
			),
			false
		);

		$this->call( 'track_version' );

		$saved = get_option( FrmHelpLauncherController::VERSION_OPTION );
		$this->assertSame( $this->release(), $saved['v'] );
		$this->assertEqualsWithDelta( time(), $saved['at'], 5 );
	}

	public function test_track_version_ignores_a_patch_release() {
		// A patch release (x.y.z) has the same feature release (x.y) as the one saved.
		$at = time() - 5 * DAY_IN_SECONDS;
		update_option(
			FrmHelpLauncherController::VERSION_OPTION,
			array(
				'v'  => $this->release(),
				'at' => $at,
			),
			false
		);

		$this->call( 'track_version' );

		$saved = get_option( FrmHelpLauncherController::VERSION_OPTION );
		$this->assertSame( $at, $saved['at'] );
	}

	public function test_get_promo_is_null_without_a_slide_in() {
		$this->assertNull( $this->call( 'get_promo' ) );
	}

	/**
	 * @param string $cta
	 *
	 * @return array|null
	 */
	private function promo_with_cta( $cta ) {
		$this->inbox_messages = array(
			'sale-1' => array(
				'key'     => 'sale-1',
				'subject' => 'Big <b>sale</b>',
				'slidein' => 'Save &amp; <i>win</i>',
				'cta'     => $cta,
			),
		);
		add_filter( 'frm_filter_inbox', array( $this, 'filter_inbox' ) );

		return $this->call( 'get_promo' );
	}

	public function test_get_promo_shows_the_image_only_when_pro_adds_it() {
		$this->inbox_messages = array(
			'sale-1' => array(
				'key'     => 'sale-1',
				'subject' => 'Sale',
				'slidein' => 'Save',
				'image'   => 'https://formidableforms.com/sale.png',
			),
		);
		add_filter( 'frm_filter_inbox', array( $this, 'filter_inbox' ) );

		// Lite on WordPress.org can't load remote images: the inbox only passes one on when Pro asks for it.
		$this->assertSame( '', $this->call( 'get_promo' )['image'] );

		$add_image = static function ( $keys ) {
			$keys[] = 'image';
			return $keys;
		};
		add_filter( 'frm_inbox_slidein_js_vars', $add_image );
		$this->assertSame( 'https://formidableforms.com/sale.png', $this->call( 'get_promo' )['image'] );
		remove_filter( 'frm_inbox_slidein_js_vars', $add_image );
	}

	public function test_get_promo_uses_an_absolute_link_with_the_slide_in_medium() {
		$promo = $this->promo_with_cta( '<a href="https://formidableforms.com/sale/">Get it &raquo;</a>' );

		$this->assertSame( 'sale-1', $promo['key'] );
		$this->assertSame( 'Big sale', $promo['title'] );
		$this->assertSame( 'Save & win', $promo['body'] );
		$this->assertSame( 'https://formidableforms.com/sale/?utm_medium=slidein', $promo['cta']['url'] );
		$this->assertSame( 'Get it', $promo['cta']['text'] );
		$this->assertFalse( $promo['cta']['internal'] );
		$this->assertFalse( $promo['cta']['dismiss'] );
	}

	public function test_get_promo_resolves_a_relative_link_against_wp_admin() {
		$promo = $this->promo_with_cta( '<a href="admin.php?page=formidable-settings">Settings</a>' );

		$this->assertSame( admin_url( 'admin.php?page=formidable-settings' ), $promo['cta']['url'] );
		$this->assertTrue( $promo['cta']['internal'] );
	}

	public function test_get_promo_skips_hash_and_dismiss_links() {
		$promo = $this->promo_with_cta( '<a href="#" class="frm_inbox_dismiss">Dismiss</a> <a href="https://formidableforms.com/real/">Real</a>' );

		$this->assertSame( 'https://formidableforms.com/real/?utm_medium=slidein', $promo['cta']['url'] );
		$this->assertSame( 'Real', $promo['cta']['text'] );

		$promo = $this->promo_with_cta( '<a href="#">Dismiss</a> <a href="">Empty</a>' );
		$this->assertNull( $promo['cta'], 'A message with only dismiss or empty links has no call to action.' );
	}

	public function test_get_promo_dismisses_when_the_link_carries_the_dismiss_class() {
		$promo = $this->promo_with_cta( '<a href="https://formidableforms.com/real/" class="frm_inbox_dismiss">Go</a>' );
		$this->assertTrue( $promo['cta']['dismiss'] );
	}
}
