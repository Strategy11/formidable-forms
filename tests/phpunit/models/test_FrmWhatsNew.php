<?php

/**
 * @group whats-new
 *
 * @covers FrmWhatsNew
 */
#[\PHPUnit\Framework\Attributes\Group( 'whats-new' )]
#[\PHPUnit\Framework\Attributes\CoversClass( FrmWhatsNew::class )]
class test_FrmWhatsNew extends FrmUnitTest {

	/**
	 * Response bodies by URL prefix, served by the pre_http_request filter. A missing URL is a 404.
	 *
	 * @var array
	 */
	private $responses = array();

	/**
	 * URLs requested while a test runs.
	 *
	 * @var array
	 */
	private $requested = array();

	public function setUp(): void {
		parent::setUp();

		$this->responses = array();
		$this->requested = array();
		delete_option( FrmWhatsNew::CACHE_OPTION );
		add_filter( 'pre_http_request', array( $this, 'mock_http_request' ), 10, 3 );
	}

	public function tearDown(): void {
		remove_filter( 'pre_http_request', array( $this, 'mock_http_request' ), 10 );
		delete_option( FrmWhatsNew::CACHE_OPTION );
		wp_clear_scheduled_hook( FrmWhatsNew::CRON_HOOK );
		parent::tearDown();
	}

	/**
	 * @param array|false $preempt
	 * @param array       $args
	 * @param string      $url
	 *
	 * @return array
	 */
	public function mock_http_request( $preempt, $args, $url ) {
		$this->requested[] = $url;

		foreach ( $this->responses as $prefix => $body ) {
			if ( str_starts_with( $url, $prefix ) ) {
				return array(
					'headers'  => array(),
					'body'     => $body,
					'response' => array(
						'code'    => 200,
						'message' => 'OK',
					),
					'cookies'  => array(),
				);
			}
		}

		return array(
			'headers'  => array(),
			'body'     => '',
			'response' => array(
				'code'    => 404,
				'message' => 'Not Found',
			),
			'cookies'  => array(),
		);
	}

	/**
	 * Serves a Lite changelog the way the WordPress.org plugins API returns it.
	 *
	 * @param string $changelog
	 *
	 * @return void
	 */
	private function serve_lite_changelog( $changelog ) {
		$this->responses['https://api.wordpress.org/plugins/info/1.2/'] = wp_json_encode(
			array(
				'name'     => 'Formidable Forms',
				'slug'     => 'formidable',
				'version'  => FrmAppHelper::plugin_version(),
				'sections' => array( 'changelog' => $changelog ),
			)
		);
	}

	/**
	 * @param string $version
	 * @param array  $lines
	 *
	 * @return string One release in the changelog's format.
	 */
	private function release( $version, $lines ) {
		return '<h4>v' . $version . ' - December 10, 2026</h4><ul><li>' . implode( '</li><li>', $lines ) . '</li></ul>';
	}

	/**
	 * @param array $items
	 *
	 * @return string[] The text of each item, prefixed with its type.
	 */
	private function texts( $items ) {
		return array_map(
			static function ( $item ) {
				return $item['type'] . ': ' . $item['text'];
			},
			$items
		);
	}

	/**
	 * @return array
	 */
	private function cache() {
		return get_option( FrmWhatsNew::CACHE_OPTION );
	}

	public function test_pick_keeps_the_first_new_lines_as_plain_text() {
		$changelog = $this->release(
			'7.2',
			array(
				'Security: Escaped more output.',
				'New: <strong>Bold</strong> &amp; more.',
				'Performance: Faster.',
				'New: Second.',
				'Fix: A bug.',
				'New: Third.',
			)
		);

		$this->assertSame(
			array( 'new: Bold & more.', 'new: Second.' ),
			$this->texts( FrmWhatsNew::pick( $changelog, '7.2', 2 ) ),
			'Security, Performance and Fix lines are left out when there are New lines.'
		);
	}

	public function test_pick_covers_the_feature_release_up_to_the_running_version() {
		$changelog = $this->release( '7.3', array( 'New: Too new.' ) )
		. $this->release( '7.2.2', array( 'New: Not installed yet.' ) )
		. $this->release( '7.2.1', array( 'New: From the patch.' ) )
		. $this->release( '7.2', array( 'New: From the feature release.' ) )
		. $this->release( '7.1', array( 'New: Older release.' ) );

		$this->assertSame(
			array( 'new: From the patch.', 'new: From the feature release.' ),
			$this->texts( FrmWhatsNew::pick( $changelog, '7.2.1', 3 ) )
		);
	}

	public function test_pick_shows_fixes_when_the_release_has_nothing_new() {
		$changelog = $this->release( '7.2.1', array( 'Security: Hidden.', 'Fix: First fix.', 'Fix: Second fix.', 'Fix: Third fix.' ) )
		. $this->release( '7.1', array( 'New: Older release.' ) );

		$this->assertSame(
			array( 'fix: First fix.', 'fix: Second fix.' ),
			$this->texts( FrmWhatsNew::pick( $changelog, '7.2.1', 2 ) )
		);
	}

	public function test_pick_puts_breaking_lines_first_without_counting_them() {
		$changelog = $this->release(
			'7.2',
			array(
				'New: One.',
				'Breaking: First break.',
				'New: Two.',
				'Breaking change: Second break.',
				'Breaking: Third break.',
				'Fix: Hidden.',
			)
		);

		$this->assertSame(
			array( 'breaking: First break.', 'breaking: Second break.', 'new: One.', 'new: Two.' ),
			$this->texts( FrmWhatsNew::pick( $changelog, '7.2', 2 ) ),
			'At most two breaking changes, ahead of the two New lines, and no fixes.'
		);
	}

	public function test_pick_reads_a_beta_as_the_release_it_leads_to() {
		$changelog = $this->release( '7.2', array( 'New: In the beta.' ) );
		$this->assertSame( array( 'new: In the beta.' ), $this->texts( FrmWhatsNew::pick( $changelog, '7.2b', 3 ) ) );
	}

	public function test_pick_reads_headings_without_a_v_or_a_date() {
		$changelog = '<h4>7.2</h4><ul><li>New: WordPress.org style.</li></ul>';
		$this->assertSame( array( 'new: WordPress.org style.' ), $this->texts( FrmWhatsNew::pick( $changelog, '7.2', 3 ) ) );
	}

	public function test_pick_returns_nothing_for_an_unknown_release() {
		$this->assertSame( array(), FrmWhatsNew::pick( $this->release( '7.1', array( 'New: Old.' ) ), '7.2', 3 ) );
		$this->assertSame( array(), FrmWhatsNew::pick( '', '7.2', 3 ) );
	}

	public function test_fetch_keeps_three_lite_lines_without_pro() {
		if ( FrmAppHelper::pro_is_installed() ) {
			$this->markTestSkipped( 'Covers Lite on its own.' );
		}

		$version = FrmAppHelper::plugin_version();
		$this->serve_lite_changelog( $this->release( $version, array( 'New: One.', 'New: Two.', 'New: Three.', 'New: Four.' ) ) );

		FrmWhatsNew::fetch();

		$cache = $this->cache();
		$this->assertSame( array( 'new: One.', 'new: Two.', 'new: Three.' ), $this->texts( $cache['items'] ) );
		$this->assertSame( $version . '|', $cache['key'] );
		$this->assertGreaterThan( time() + HOUR_IN_SECONDS * 23, $cache['timeout'], 'A good fetch is cached for a day.' );
		$this->assertNotContains( FrmWhatsNew::ADDONS_URL, $this->requested, 'Without Pro, its changelog is not requested.' );
	}

	public function test_fetch_caches_a_failure_for_six_hours() {
		FrmWhatsNew::fetch();

		$cache = $this->cache();
		$this->assertSame( array(), $cache['items'] );
		$this->assertGreaterThan( time() + HOUR_IN_SECONDS * 5, $cache['timeout'] );
		$this->assertLessThanOrEqual( time() + HOUR_IN_SECONDS * 6, $cache['timeout'] );
	}

	public function test_fetch_does_not_autoload_the_cache() {
		global $wpdb;

		FrmWhatsNew::fetch();

		$autoload = $wpdb->get_var( $wpdb->prepare( 'SELECT autoload FROM %i WHERE option_name = %s', $wpdb->options, FrmWhatsNew::CACHE_OPTION ) );
		$this->assertContains( $autoload, array( 'no', 'off' ) );
	}

	public function test_merge_puts_breaking_lines_first_and_drops_repeats() {
		$merged = $this->run_private_method(
			array( 'FrmWhatsNew', 'merge' ),
			array(
				array(
					array(
						array(
							'type' => 'new',
							'text' => 'Pro feature.',
						),
						array(
							'type' => 'new',
							'text' => 'Shared.',
						),
					),
					array(
						array(
							'type' => 'breaking',
							'text' => 'Lite break.',
						),
						array(
							'type' => 'new',
							'text' => 'Shared.',
						),
						array(
							'type' => 'new',
							'text' => 'Lite feature.',
						),
					),
				),
			)
		);

		$this->assertSame( array( 'breaking: Lite break.', 'new: Pro feature.', 'new: Shared.', 'new: Lite feature.' ), $this->texts( $merged ) );
	}

	public function test_get_returns_cached_items_without_fetching() {
		$items = array(
			array(
				'type' => 'new',
				'text' => 'One',
			),
		);
		update_option(
			FrmWhatsNew::CACHE_OPTION,
			array(
				'key'     => $this->run_private_method( array( 'FrmWhatsNew', 'cache_key' ) ),
				'items'   => $items,
				'timeout' => time() + DAY_IN_SECONDS,
			),
			false
		);

		$this->assertSame( array( 'items' => $items ), FrmWhatsNew::get() );
		$this->assertFalse( wp_next_scheduled( FrmWhatsNew::CRON_HOOK ), 'A fresh cache does not schedule a fetch.' );
		$this->assertSame( array(), $this->requested, 'Nothing is fetched while a page loads.' );
	}

	public function test_get_ignores_a_cache_from_other_versions() {
		update_option(
			FrmWhatsNew::CACHE_OPTION,
			array(
				'key'     => '0.1|',
				'items'   => array(
					array(
						'type' => 'new',
						'text' => 'Old',
					),
				),
				'timeout' => time() + DAY_IN_SECONDS,
			),
			false
		);

		$this->assertNull( FrmWhatsNew::get() );
		$this->assertNotFalse( wp_next_scheduled( FrmWhatsNew::CRON_HOOK ), 'An update schedules a new fetch.' );
	}

	public function test_get_schedules_a_fetch_when_the_cache_is_missing() {
		$this->assertNull( FrmWhatsNew::get() );
		$this->assertNotFalse( wp_next_scheduled( FrmWhatsNew::CRON_HOOK ) );
		$this->assertSame( array(), $this->requested );
	}
}
