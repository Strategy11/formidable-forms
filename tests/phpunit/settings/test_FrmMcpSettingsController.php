<?php

/**
 * Tests for the MCP section of the global settings page.
 *
 * @group settings
 *
 * @covers FrmMcpSettingsController
 */
#[\PHPUnit\Framework\Attributes\Group( 'settings' )]
#[\PHPUnit\Framework\Attributes\CoversClass( FrmMcpSettingsController::class )]
class test_FrmMcpSettingsController extends FrmUnitTest {

	/**
	 * Number of requests sent to the GitHub API during the test.
	 *
	 * @var int
	 */
	private $github_requests = 0;

	public function setUp(): void {
		parent::setUp();

		$this->set_current_user_to_1();
		delete_transient( FrmMcpSettingsController::SKILL_RELEASE_TRANSIENT );
		$this->github_requests = 0;
		// The test case restores hooks and rolls back the transient after each test.
		add_filter( 'pre_http_request', array( $this, 'mock_github_request' ), 10, 3 );
	}

	/**
	 * Count requests to the GitHub API and answer them with a release.
	 *
	 * @param array|false|WP_Error $preempt Response to return instead of sending the request.
	 * @param array                $args    Request arguments.
	 * @param string               $url     Request URL.
	 *
	 * @return array|false|WP_Error
	 */
	public function mock_github_request( $preempt, $args, $url ) {
		if ( ! str_contains( $url, 'api.github.com' ) ) {
			return $preempt;
		}

		++$this->github_requests;

		return array(
			'headers'  => array(),
			'body'     => wp_json_encode(
				array(
					'tag_name'     => 'v9.9.9',
					'published_at' => '2026-01-01T00:00:00Z',
					'html_url'     => 'https://github.com/Strategy11/formidable-mcp-skill/releases/tag/v9.9.9',
				)
			),
			'response' => array(
				'code'    => 200,
				'message' => 'OK',
			),
			'cookies'  => array(),
			'filename' => null,
		);
	}

	/**
	 * With nothing cached, rendering the section leaves the release to the MCP tab.
	 *
	 * @return void
	 */
	public function test_route_without_cached_release_skips_github_request() {
		$html = $this->render_section();

		$this->assertSame( 0, $this->github_requests, 'Rendering the settings page should not request the release from GitHub.' );
		$this->assertStringContainsString( 'data-release-pending="1"', $html, 'The manual skill download should wait for the release.' );
		$this->assertStringNotContainsString( 'v9.9.9', $html, 'No release should be shown before it is read.' );
		$this->assertFalse( get_transient( FrmMcpSettingsController::SKILL_RELEASE_TRANSIENT ), 'Rendering should not cache a release.' );
	}

	/**
	 * A cached release is shown on render, so the tab does not need to ask for it.
	 *
	 * @return void
	 */
	public function test_route_with_cached_release_renders_it() {
		set_transient(
			FrmMcpSettingsController::SKILL_RELEASE_TRANSIENT,
			array(
				'published' => '2026-01-01T00:00:00Z',
				'url'       => 'https://github.com/Strategy11/formidable-mcp-skill/releases/tag/v8.8.8',
				'version'   => 'v8.8.8',
			),
			HOUR_IN_SECONDS
		);

		$html = $this->render_section();

		$this->assertSame( 0, $this->github_requests, 'A cached release should not be requested again.' );
		$this->assertStringContainsString( 'v8.8.8', $html, 'The cached release should be shown.' );
		$this->assertStringNotContainsString( 'data-release-pending', $html, 'A cached release should not be loaded again over AJAX.' );
	}

	/**
	 * A cached failure is not retried on render, and the download shows without a release.
	 *
	 * @return void
	 */
	public function test_route_with_cached_failure_renders_without_release() {
		set_transient( FrmMcpSettingsController::SKILL_RELEASE_TRANSIENT, array(), 15 * MINUTE_IN_SECONDS );

		$html = $this->render_section();

		$this->assertSame( 0, $this->github_requests, 'A cached failure should not be retried on render.' );
		$this->assertStringContainsString( 'id="frm_mcp_manual_skill"', $html, 'The manual skill download should still be shown.' );
		$this->assertStringNotContainsString( 'data-release-pending', $html, 'A cached failure should not be loaded again over AJAX.' );
	}

	/**
	 * Render the MCP settings section.
	 *
	 * @return string
	 */
	private function render_section() {
		ob_start();
		FrmMcpSettingsController::route();

		return (string) ob_get_clean();
	}
}
