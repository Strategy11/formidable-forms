<?php

/**
 * @covers FrmCurrencyHelper
 */
#[\PHPUnit\Framework\Attributes\CoversClass( FrmCurrencyHelper::class )]
class test_FrmCurrencyHelper extends FrmUnitTest {

	public function test_get_currency() {
		// Do a lower case check.
		$usd = FrmCurrencyHelper::get_currency( 'usd' );
		$this->assert_currency( $usd );
		$this->assert_usd( $usd );

		// Do an upper case check.
		$usd = FrmCurrencyHelper::get_currency( 'USD' );
		$this->assert_currency( $usd );
		$this->assert_usd( $usd );

		// Test another currency in lower case (euros).
		$euro = FrmCurrencyHelper::get_currency( 'eur' );
		$this->assert_currency( $euro );
		$this->assert_euro( $euro );

		// Test another currency in caps (canadian).
		$cad = FrmCurrencyHelper::get_currency( 'CAD' );
		$this->assert_currency( $cad );
		$this->assert_cad( $cad );
	}

	/**
	 * @param array $currency
	 */
	private function assert_currency( $currency ) {
		$this->assertIsArray( $currency );
		$this->assertIsString( $currency['name'] );
	}

	/**
	 * @param array $currency
	 *
	 * @return void
	 */
	private function assert_usd( $currency ) {
		$this->assertSame( 'U.S. Dollar', $currency['name'] );
		$this->assertSame( '$', $currency['symbol_left'] );
		$this->assertSame( '.', $currency['decimal_separator'] );
	}

	/**
	 * @param array $currency
	 *
	 * @return void
	 */
	private function assert_euro( $currency ) {
		$this->assertSame( 'Euro', $currency['name'] );
		$this->assertSame( '&#8364;', $currency['symbol_right'] );
		$this->assertSame( ',', $currency['decimal_separator'] );
	}

	/**
	 * @param array $currency
	 *
	 * @return void
	 */
	private function assert_cad( $currency ) {
		$this->assertSame( 'Canadian Dollar', $currency['name'] );
		$this->assertSame( '$', $currency['symbol_left'] );
		$this->assertSame( '.', $currency['decimal_separator'] );
	}

	/**
	 * Every row of the shared fixture must parse the same here as in the front end's
	 * preparePrice() (tests/js/preparePrice.test.mjs reads the same file). If the two
	 * drift apart, FrmFieldTotal::validate_total() rejects totals the browser computed.
	 *
	 * @covers FrmCurrencyHelper::prepare_price
	 */
	public function test_prepare_price_matches_shared_fixture() {
		foreach ( self::get_prepare_price_fixture() as $row ) {
			$is_custom = 'custom' === $row['currency'];
			$currency  = FrmCurrencyHelper::get_currency( $is_custom ? 'USD' : $row['currency'] );

			if ( $is_custom ) {
				// A format that only custom code (the frm_currencies filter) can set up in Lite.
				$currency['thousand_separator'] = $row['thousand_separator'];
				$currency['decimal_separator']  = $row['decimal_separator'];
				$currency['decimals']           = $row['decimals'];
			}

			// Keep the fixture honest: its separators must be the real currency configuration.
			$this->assertSame( $currency['thousand_separator'], $row['thousand_separator'], $row['currency'] . ' thousand separator' );
			$this->assertSame( $currency['decimal_separator'], $row['decimal_separator'], $row['currency'] . ' decimal separator' );

			$this->assertSame(
				$row['expected'],
				FrmCurrencyHelper::prepare_price( $row['price'], $currency ),
				sprintf( '%s price "%s"', $row['currency'], $row['price'] )
			);
		}
	}

	/**
	 * @covers FrmCurrencyHelper::prepare_price
	 */
	public function test_prepare_price() {
		$eur = FrmCurrencyHelper::get_currency( 'EUR' );
		$usd = FrmCurrencyHelper::get_currency( 'USD' );

		// A US-style amount on a EUR form used to collide both separators into "1.030.21",
		// which the float cast silently truncated to 1.03 (formidable-forms#3381).
		$this->assertSame( 1030.21, (float) FrmCurrencyHelper::prepare_price( '1,030.21', $eur ) );

		// Negative amounts keep their sign.
		$this->assertSame( '-1234.5', FrmCurrencyHelper::prepare_price( '-1.234,5', $eur ) );
		$this->assertSame( '-12.5', FrmCurrencyHelper::prepare_price( '-12.5', $usd ) );

		// Nothing numeric to parse.
		$this->assertSame( 0, FrmCurrencyHelper::prepare_price( '', $usd ) );
		$this->assertSame( 0, FrmCurrencyHelper::prepare_price( '   ', $usd ) );
		$this->assertSame( 0, FrmCurrencyHelper::prepare_price( 'abc', $usd ) );

		// A float from a calculation is read as a plain number.
		$this->assertSame( '12.5', FrmCurrencyHelper::prepare_price( 12.5, $eur ) );
	}

	/**
	 * A multibyte separator is matched as one character, which fails on invalid UTF-8. That text
	 * must still be parsed instead of reading as 0.
	 *
	 * @covers FrmCurrencyHelper::prepare_price
	 */
	public function test_prepare_price_reads_invalid_utf8() {
		$currency                       = FrmCurrencyHelper::get_currency( 'CZK' );
		$currency['thousand_separator'] = "\u{00A0}";

		$this->assertSame( '12.50', FrmCurrencyHelper::prepare_price( "\xE9 12,50", $currency ) );
	}

	/**
	 * @covers FrmCurrencyHelper::format_price
	 */
	public function test_format_price_parses_string_amounts() {
		$eur = FrmCurrencyHelper::get_currency( 'EUR' );
		$usd = FrmCurrencyHelper::get_currency( 'USD' );

		$this->assertSame( '$1,030.21', FrmCurrencyHelper::format_price( '1,030.21', $usd ) );
		$this->assertSame( '$1,030.21', FrmCurrencyHelper::format_price( '1.030,21', $usd ) );
		$this->assertSame( '1.030,21 &#8364;', FrmCurrencyHelper::format_price( '1,030.21', $eur ) );
		$this->assertSame( '1.234.567,00 &#8364;', FrmCurrencyHelper::format_price( '1,234,567', $eur ) );
	}

	/**
	 * @return array[]
	 */
	private static function get_prepare_price_fixture() {
		$json = file_get_contents( dirname( __DIR__ ) . '/fixtures/currency/prepare-price.json' );
		return json_decode( $json, true );
	}
}
