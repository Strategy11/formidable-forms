<?php

/**
 * @group paypal
 *
 * @covers FrmPayPalLiteAppHelper
 */
#[\PHPUnit\Framework\Attributes\Group( 'paypal' )]
#[\PHPUnit\Framework\Attributes\CoversClass( FrmPayPalLiteAppHelper::class )]
class test_FrmPayPalLiteAppHelper extends FrmUnitTest {

	public function tearDown(): void {
		remove_all_filters( 'frm_paypal_brand_name' );
		remove_all_filters( 'frm_paypal_active_mode' );
		parent::tearDown();
	}

	/**
	 * Apple Pay rejects the merchant session when the display name has non-ASCII characters,
	 * like the en dash SEO plugins use as the title separator.
	 *
	 * @covers FrmPayPalLiteAppHelper::get_wallet_display_name
	 *
	 * @dataProvider wallet_display_name_provider
	 *
	 * @param string $brand_name
	 * @param string $expected
	 */
	#[\PHPUnit\Framework\Attributes\DataProvider( 'wallet_display_name_provider' )]
	public function test_get_wallet_display_name( $brand_name, $expected ) {
		add_filter(
			'frm_paypal_brand_name',
			function () use ( $brand_name ) {
				return $brand_name;
			}
		);

		$this->assertSame( $expected, FrmPayPalLiteAppHelper::get_wallet_display_name() );
	}

	/**
	 * @return array[]
	 */
	public static function wallet_display_name_provider() {
		return array(
			'plain ASCII is unchanged'        => array( 'My Store', 'My Store' ),
			'en dash becomes a hyphen'        => array( 'Page – My Store', 'Page - My Store' ),
			'em dash becomes a hyphen'        => array( 'Page — My Store', 'Page - My Store' ),
			'accents are transliterated'      => array( 'Café Münster', 'Cafe Munster' ),
			'other symbols are dropped'       => array( 'Shop ™ 日本', 'Shop' ),
			'tags are stripped'               => array( '<b>Shop</b>', 'Shop' ),
			'entities are decoded'            => array( 'Joe&#039;s Pizza &amp; Pasta', "Joe's Pizza & Pasta" ),
			'cut to 64 characters'            => array( str_repeat( 'a', 80 ), str_repeat( 'a', 64 ) ),
			'trailing space after cut is cut' => array( str_repeat( 'a', 63 ) . ' b', str_repeat( 'a', 63 ) ),
			'empty falls back to a label'     => array( '', 'Payment' ),
			'all non-ASCII falls back'        => array( '日本', 'Payment' ),
		);
	}

	/**
	 * The active mode filter can switch the request to a valid mode. Anything else falls back to the configured mode.
	 *
	 * @covers FrmPayPalLiteAppHelper::active_mode
	 *
	 * @dataProvider active_mode_filter_provider
	 *
	 * @param int    $configured_test The configured test mode setting.
	 * @param mixed  $filtered        The value the filter returns.
	 * @param string $expected        The expected mode.
	 */
	#[\PHPUnit\Framework\Attributes\DataProvider( 'active_mode_filter_provider' )]
	public function test_active_mode_filter( $configured_test, $filtered, $expected ) {
		$settings            = FrmPayPalLiteAppHelper::get_settings()->settings;
		$original_mode       = $settings->test_mode;
		$settings->test_mode = $configured_test;
		add_filter(
			'frm_paypal_active_mode',
			function () use ( $filtered ) {
				return $filtered;
			}
		);

		$mode                = FrmPayPalLiteAppHelper::active_mode();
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
