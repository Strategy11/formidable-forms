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
	 * Responses by URL, served by the pre_http_request filter. A missing URL is a 404.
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
		parent::tearDown();
	}

	/**
	 * @param false|array $preempt
	 * @param array       $args
	 * @param string      $url
	 *
	 * @return array
	 */
	public function mock_http_request( $preempt, $args, $url ) {
		$this->requested[] = $url;

		if ( isset( $this->responses[ $url ] ) ) {
			return array(
				'headers'  => array(),
				'body'     => $this->responses[ $url ],
				'response' => array(
					'code'    => 200,
					'message' => 'OK',
				),
				'cookies'  => array(),
			);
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
	 * @return string The running feature release, e.g. 7.1.
	 */
	private function release() {
		return implode( '.', array_slice( explode( '.', FrmAppHelper::plugin_version() ), 0, 2 ) );
	}

	/**
	 * @return string
	 */
	private function post_url() {
		return 'https://formidableforms.com/changelog/formidable-forms-' . str_replace( '.', '-', $this->release() ) . '/';
	}

	/**
	 * @return array
	 */
	private function cache() {
		return get_option( FrmWhatsNew::CACHE_OPTION );
	}

	public function test_fetch_reads_new_lines_from_the_release_post() {
		$this->responses[ $this->post_url() ] = '<ul>'
			. '<li>New: Help launcher</li>'
			. '<li>Fix: A bug</li>'
			. '<li class="x">New: <strong>Bold</strong> &amp; more</li>'
			. '</ul>';

		FrmWhatsNew::fetch();

		$cache = $this->cache();
		$this->assertSame( $this->release(), $cache['release'] );
		$this->assertSame( $this->post_url(), $cache['url'] );
		$this->assertSame( array( 'Help launcher', 'Bold & more' ), $cache['items'], 'Only the New: lines are kept, as plain text.' );
		$this->assertGreaterThan( time() + HOUR_IN_SECONDS * 23, $cache['timeout'], 'A good fetch is cached for a day.' );
	}

	public function test_fetch_removes_duplicate_lines() {
		$this->responses[ $this->post_url() ] = '<li>New: Same</li><li>New: Same</li><li>New: Other</li>';

		FrmWhatsNew::fetch();

		$this->assertSame( array( 'Same', 'Other' ), $this->cache()['items'] );
	}

	public function test_fetch_keeps_at_most_four_lines() {
		$this->responses[ $this->post_url() ] = '';

		for ( $i = 1; $i <= 6; $i++ ) {
			$this->responses[ $this->post_url() ] .= '<li>New: Item ' . $i . '</li>';
		}

		FrmWhatsNew::fetch();

		$this->assertSame( FrmWhatsNew::MAX_ITEMS, count( $this->cache()['items'] ) );
		$this->assertSame( array( 'Item 1', 'Item 2', 'Item 3', 'Item 4' ), $this->cache()['items'] );
	}

	public function test_fetch_falls_back_to_the_feed_when_the_post_is_missing() {
		$release  = $this->release();
		$feed_url = 'https://formidableforms.com/changelog/some-other-slug/';

		$this->responses[ FrmWhatsNew::FEED_URL ] = '<rss><channel>'
			. '<item><title>Formidable Forms v0.1</title><link>https://formidableforms.com/changelog/old/</link></item>'
			. '<item><title><![CDATA[Formidable Forms v' . $release . '.0]]></title><link>' . $feed_url . '</link></item>'
			. '</channel></rss>';
		$this->responses[ $feed_url ]             = '<li>New: From the feed</li>';

		FrmWhatsNew::fetch();

		$this->assertSame( $feed_url, $this->cache()['url'] );
		$this->assertSame( array( 'From the feed' ), $this->cache()['items'] );
	}

	public function test_fetch_ignores_a_feed_link_to_another_site() {
		$release = $this->release();

		$this->responses[ FrmWhatsNew::FEED_URL ] = '<rss><channel><item><title>Formidable Forms v' . $release . '</title>'
			. '<link>https://example.com/changelog/</link></item></channel></rss>';

		FrmWhatsNew::fetch();

		$this->assertSame( array(), $this->cache()['items'] );
		$this->assertNotContains( 'https://example.com/changelog/', $this->requested );
	}

	public function test_fetch_caches_a_failure_for_six_hours() {
		FrmWhatsNew::fetch();

		$cache = $this->cache();
		$this->assertSame( array(), $cache['items'] );
		$this->assertSame( '', $cache['url'] );
		$this->assertGreaterThan( time() + HOUR_IN_SECONDS * 5, $cache['timeout'] );
		$this->assertLessThanOrEqual( time() + HOUR_IN_SECONDS * 6, $cache['timeout'] );
	}

	public function test_get_returns_cached_items_without_fetching() {
		update_option(
			FrmWhatsNew::CACHE_OPTION,
			array(
				'release' => $this->release(),
				'url'     => $this->post_url(),
				'items'   => array( 'One' ),
				'timeout' => time() + DAY_IN_SECONDS,
			),
			false
		);

		$this->assertSame(
			array(
				'url'   => $this->post_url(),
				'items' => array( 'One' ),
			),
			FrmWhatsNew::get( $this->release() )
		);
		$this->assertFalse( wp_next_scheduled( FrmWhatsNew::CRON_HOOK ), 'A fresh cache does not schedule a fetch.' );
		$this->assertSame( array(), $this->requested, 'Nothing is fetched while a page loads.' );
	}

	public function test_get_schedules_a_fetch_when_the_cache_is_missing() {
		wp_clear_scheduled_hook( FrmWhatsNew::CRON_HOOK );

		$this->assertNull( FrmWhatsNew::get( $this->release() ) );
		$this->assertNotFalse( wp_next_scheduled( FrmWhatsNew::CRON_HOOK ) );
		$this->assertSame( array(), $this->requested );

		wp_clear_scheduled_hook( FrmWhatsNew::CRON_HOOK );
	}
}
