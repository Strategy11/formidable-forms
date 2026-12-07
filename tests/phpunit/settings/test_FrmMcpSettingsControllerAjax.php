<?php

/**
 * Tests for the AJAX request that loads the MCP skill release.
 *
 * @group ajax
 *
 * @covers FrmMcpSettingsController
 */
#[\PHPUnit\Framework\Attributes\Group( 'ajax' )]
#[\PHPUnit\Framework\Attributes\CoversClass( FrmMcpSettingsController::class )]
class test_FrmMcpSettingsControllerAjax extends FrmAjaxUnitTest {

	/**
	 * Number of requests sent to the GitHub API during the test.
	 *
	 * @var int
	 */
	private $github_requests = 0;

	/**
	 * Whether the mocked GitHub request fails.
	 *
	 * @var bool
	 */
	private $github_fails = false;

	public function setUp(): void {
		parent::setUp();

		FrmMcpSettingsController::load_admin_hooks();
		delete_transient( FrmMcpSettingsController::SKILL_RELEASE_TRANSIENT );
		$this->github_requests = 0;
		$this->github_fails    = false;
		// The test case restores hooks and rolls back the transient after each test.
		add_filter( 'pre_http_request', array( $this, 'mock_github_request' ), 10, 3 );
	}

	/**
	 * Count requests to the GitHub API and answer them with a release or an error.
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

		if ( $this->github_fails ) {
			return new WP_Error( 'http_request_failed', 'Connection failed' );
		}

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
	 * The request reads the release once, caches it, and returns the updated download.
	 *
	 * @return void
	 */
	public function test_ajax_skill_release_returns_latest_release() {
		$this->set_as_user_role( 'administrator' );

		$response = $this->request_release( wp_create_nonce( 'frm_ajax' ) );

		$this->assertTrue( $response['success'], 'The request should succeed.' );
		$this->assertStringContainsString( 'v9.9.9', $response['data']['html'], 'The latest release should be shown.' );
		$this->assertStringContainsString( 'id="frm_mcp_manual_skill"', $response['data']['html'], 'The manual skill download should be returned.' );
		$this->assertStringNotContainsString( 'data-release-pending', $response['data']['html'], 'The returned download should not ask for the release again.' );
		$this->assertSame( 1, $this->github_requests, 'The release should be read from GitHub once.' );

		$cached = get_transient( FrmMcpSettingsController::SKILL_RELEASE_TRANSIENT );
		$this->assertSame( 'v9.9.9', $cached['version'], 'The release should be cached.' );

		$this->request_release( wp_create_nonce( 'frm_ajax' ) );
		$this->assertSame( 1, $this->github_requests, 'A second request should use the cached release.' );
	}

	/**
	 * A failed GitHub request still returns the download, without a release.
	 *
	 * @return void
	 */
	public function test_ajax_skill_release_failure_returns_download_without_release() {
		$this->set_as_user_role( 'administrator' );
		$this->github_fails = true;

		$response = $this->request_release( wp_create_nonce( 'frm_ajax' ) );

		$this->assertTrue( $response['success'], 'The request should succeed when GitHub fails.' );
		$this->assertStringContainsString( 'id="frm_mcp_manual_skill"', $response['data']['html'], 'The manual skill download should still be returned.' );
		$this->assertStringNotContainsString( 'data-release-pending', $response['data']['html'], 'A failure should not ask for the release again.' );
		$this->assertSame( 1, $this->github_requests, 'The release should be requested once.' );
		$this->assertSame( array(), get_transient( FrmMcpSettingsController::SKILL_RELEASE_TRANSIENT ), 'The failure should be cached.' );
	}

	/**
	 * A user who cannot change settings gets nothing, and GitHub is not called.
	 *
	 * @return void
	 */
	public function test_ajax_skill_release_requires_permission() {
		$this->set_as_user_role( 'subscriber' );

		$response = $this->request_release( wp_create_nonce( 'frm_ajax' ) );

		$this->assertNull( $response, 'A user without permission should not get a release.' );
		$this->assertSame( 0, $this->github_requests, 'GitHub should not be called without permission.' );
	}

	/**
	 * A request without a valid nonce gets nothing, and GitHub is not called.
	 *
	 * @return void
	 */
	public function test_ajax_skill_release_requires_nonce() {
		$this->set_as_user_role( 'administrator' );

		$response = $this->request_release( 'invalid' );

		$this->assertNull( $response, 'A request with an invalid nonce should not get a release.' );
		$this->assertSame( 0, $this->github_requests, 'GitHub should not be called with an invalid nonce.' );
	}

	/**
	 * Send the AJAX request and decode its JSON response.
	 *
	 * @param string $nonce Nonce sent with the request.
	 *
	 * @return array|null The decoded response, or null when it was not JSON.
	 */
	private function request_release( $nonce ) {
		$this->_last_response = '';

		$_POST = array(
			'action' => 'frm_mcp_skill_release',
			'nonce'  => $nonce,
		);

		$response = json_decode( $this->trigger_action( 'frm_mcp_skill_release' ), true );

		return is_array( $response ) ? $response : null;
	}
}
