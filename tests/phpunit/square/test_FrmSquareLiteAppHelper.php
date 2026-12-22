<?php

/**
 * @group square
 *
 * @covers FrmSquareLiteAppHelper
 */
#[\PHPUnit\Framework\Attributes\Group( 'square' )]
#[\PHPUnit\Framework\Attributes\CoversClass( FrmSquareLiteAppHelper::class )]
class test_FrmSquareLiteAppHelper extends FrmUnitTest {

	public function tearDown(): void {
		remove_all_filters( 'frm_square_active_mode' );
		parent::tearDown();
	}

	/**
	 * The active mode filter can switch the request to a valid mode. Anything else falls back to the configured mode.
	 *
	 * @covers FrmSquareLiteAppHelper::active_mode
	 *
	 * @dataProvider active_mode_filter_provider
	 *
	 * @param int    $configured_test The configured test mode setting.
	 * @param mixed  $filtered        The value the filter returns.
	 * @param string $expected        The expected mode.
	 */
	#[\PHPUnit\Framework\Attributes\DataProvider( 'active_mode_filter_provider' )]
	public function test_active_mode_filter( $configured_test, $filtered, $expected ) {
		$settings            = FrmSquareLiteAppHelper::get_settings()->settings;
		$original_mode       = $settings->test_mode;
		$settings->test_mode = $configured_test;
		add_filter(
			'frm_square_active_mode',
			function () use ( $filtered ) {
				return $filtered;
			}
		);

		$mode                = FrmSquareLiteAppHelper::active_mode();
		$settings->test_mode = $original_mode;

		$this->assertSame( $expected, $mode );
	}

	/**
	 * @return array[]
	 */
	public static function active_mode_filter_provider() {
		return array(
			'live switched to test'        => array( 0, 'test', 'test' ),
			'test switched to live'        => array( 1, 'live', 'live' ),
			'unknown value keeps live'     => array( 0, 'sandbox', 'live' ),
			'unknown value keeps test'     => array( 1, 'sandbox', 'test' ),
			'empty value keeps configured' => array( 1, '', 'test' ),
			'non-string keeps configured'  => array( 0, true, 'live' ),
		);
	}
}
