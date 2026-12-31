<?php
/**
 * @group fields
 */
class test_FrmFieldTotal extends FrmUnitTest {

	/**
	 * @var string
	 */
	private $original_currency;

	public function setUp(): void {
		parent::setUp();
		$this->original_currency = FrmAppHelper::get_settings()->currency;
	}

	public function tearDown(): void {
		global $frm_products;
		$frm_products = array();

		FrmAppHelper::get_settings()->currency = $this->original_currency;
		remove_all_filters( 'frm_entries_before_create' );
		remove_filter( 'frm_currencies', array( $this, 'filter_czk_decimals' ) );
		parent::tearDown();
	}

	/**
	 * The posted total is the browser's computed number, so it always uses a '.' decimal
	 * point, while product prices are whatever the form builder saved. Both must parse to
	 * the same sum or a valid submission is rejected.
	 *
	 * @covers FrmFieldTotal::validate_total
	 */
	public function test_validate_total_accepts_matching_totals() {
		// A US-style price on a EUR form (formidable-forms#3381) used to parse as 1.03.
		$this->assertTotalIsValid( 'EUR', array( '1,030.21' ), '1030.21' );
		$this->assertTotalIsValid( 'EUR', array( '1.030,21' ), '1030.21' );
		$this->assertTotalIsValid( 'EUR', array( '20.00', '1,5' ), '21.5' );
		$this->assertTotalIsValid( 'USD', array( '$1,234.56', '0.99' ), '1235.55' );
		$this->assertTotalIsValid( 'USD', array( '1.234.567' ), '1234567' );

		// JPY has no decimal separator, so validate_total() falls back to '.' and rounds up.
		$this->assertTotalIsValid( 'JPY', array( '1,500', '12.50' ), '1513' );
	}

	/**
	 * The posted total has a dot, so with 3 decimals "1.125" must not be read as 1125.
	 *
	 * @covers FrmFieldTotal::validate_total
	 */
	public function test_validate_total_accepts_a_three_decimal_total() {
		add_filter( 'frm_currencies', array( $this, 'filter_czk_decimals' ) );
		$this->assertTotalIsValid( 'CZK', array( '1,125' ), '1.125' );
	}

	/**
	 * @param array $currencies
	 *
	 * @return array
	 */
	public function filter_czk_decimals( $currencies ) {
		$currencies['CZK']['decimals'] = 3;
		return $currencies;
	}

	/**
	 * @covers FrmFieldTotal::validate_total
	 */
	public function test_validate_total_rejects_tampered_totals() {
		$this->assertTotalIsInvalid( 'EUR', array( '1,030.21' ), '1.03' );
		$this->assertTotalIsInvalid( 'USD', array( '10.00' ), '1' );
	}

	/**
	 * @covers FrmFieldTotal::validate_total
	 */
	public function test_validate_total_multiplies_by_quantity_and_sums_checkboxes() {
		$this->assertTotalIsValid( 'EUR', array( array( '1.000,50', '2,25' ) ), '2005.5', 2 );
	}

	/**
	 * @param string $currency
	 * @param array  $prices   One entry per product field: a price, or an array of checked prices.
	 * @param string $posted
	 * @param int    $quantity
	 *
	 * @return void
	 */
	private function assertTotalIsValid( $currency, $prices, $posted, $quantity = 1 ) {
		$errors = $this->validate_total( $currency, $prices, $posted, $quantity );
		$this->assertSame( array(), $errors, sprintf( '%s total %s should match %s', $currency, $posted, wp_json_encode( $prices ) ) );
	}

	/**
	 * @param string $currency
	 * @param array  $prices
	 * @param string $posted
	 *
	 * @return void
	 */
	private function assertTotalIsInvalid( $currency, $prices, $posted ) {
		$errors = $this->validate_total( $currency, $prices, $posted, 1 );
		$this->assertCount( 1, $errors, sprintf( '%s total %s should not match %s', $currency, $posted, wp_json_encode( $prices ) ) );
	}

	/**
	 * @param string $currency
	 * @param array  $prices
	 * @param string $posted
	 * @param int    $quantity
	 *
	 * @return array
	 */
	private function validate_total( $currency, $prices, $posted, $quantity ) {
		global $frm_products;

		FrmAppHelper::get_settings()->currency = $currency;

		$frm_products = array();

		foreach ( $prices as $index => $price ) {
			$frm_products[ 'product' . $index ] = array(
				'price'    => $price,
				'quantity' => $quantity,
			);
		}

		$form_id = $this->factory->form->create();
		$field   = $this->factory->field->create_and_get(
			array(
				'type'    => 'total',
				'form_id' => $form_id,
			)
		);

		$field_object = FrmFieldFactory::get_field_type( 'total', $field );
		$this->assertSame(
			array(),
			$field_object->validate(
				array(
					'value' => $posted,
					'id'    => $field->id,
				)
			)
		);

		return $field_object->validate_total( array(), FrmForm::getOne( $form_id ) );
	}
}
