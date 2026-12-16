<?php

/**
 * @group square
 *
 * @covers FrmSquareLiteActionsController
 * @covers FrmSquareLiteAppController
 * @covers FrmTransLiteActionsController
 */
#[\PHPUnit\Framework\Attributes\Group( 'square' )]
#[\PHPUnit\Framework\Attributes\CoversClass( FrmSquareLiteActionsController::class )]
#[\PHPUnit\Framework\Attributes\CoversClass( FrmSquareLiteAppController::class )]
#[\PHPUnit\Framework\Attributes\CoversClass( FrmTransLiteActionsController::class )]
class test_FrmSquareLiteAppController extends FrmUnitTest {

	/**
	 * The $_POST data in place before a test replaced it.
	 *
	 * @var array
	 */
	private $original_post = array();

	public function setUp(): void {
		parent::setUp();
		$this->original_post = $_POST;
	}

	public function tearDown(): void {
		$_POST = $this->original_post;
		parent::tearDown();
	}

	/**
	 * Square's verifyBuyer expects the amount as a decimal string in the currency's
	 * major units ("20.00" for twenty pounds). The Payments API charge wants the
	 * smallest denomination ("2000"). Sending the charge value to verifyBuyer made
	 * Square's 3DS challenge sheet show a shopper GBP 2,000.00 for a GBP 20.00 payment,
	 * which only surfaced in live, where SCA regions actually render that sheet.
	 *
	 * @see FrmSquareLiteAppController::get_amount_value_for_verification
	 */
	public function test_get_amount_value_for_verification_returns_major_units() {
		$form_id  = $this->factory->form->create();
		$field_id = $this->factory->field->create(
			array(
				'form_id' => $form_id,
				'type'    => 'hidden',
			)
		);

		$action             = $this->create_square_action( $form_id, '[' . $field_id . ']', 'gbp' );
		$_POST['item_meta'] = array( $field_id => '£20.00' );
		$filter             = $this->add_field_shortcode_filter( $field_id );
		$amount             = $this->get_amount_value_for_verification( $action );
		remove_filter( 'frm_content', $filter, 10 );

		$this->assertSame( '20.00', $amount );
		$this->assertNotSame( '2000', $amount, 'The verification amount must not use the smallest denomination.' );
	}

	/**
	 * An amount typed straight into the action setting is already in major units, but it
	 * may still carry a currency symbol and a thousands separator that Square will reject.
	 *
	 * @see FrmSquareLiteAppController::get_amount_value_for_verification
	 */
	public function test_get_amount_value_for_verification_normalizes_a_literal_amount() {
		$form_id = $this->factory->form->create();
		$action  = $this->create_square_action( $form_id, '£1,234.50', 'gbp' );

		$this->assertSame( '1234.50', $this->get_amount_value_for_verification( $action ) );
	}

	/**
	 * The charge and the verification amounts are deliberately in different units.
	 * Pin the charge side too, so the two never get collapsed onto one value.
	 *
	 * @see FrmSquareLiteActionsController::prepare_amount
	 */
	public function test_charge_amount_uses_the_smallest_denomination() {
		$atts = array( 'currency' => 'gbp' );

		$this->assertSame( '2000', FrmSquareLiteActionsController::prepare_amount( '£20.00', $atts ) );
		$this->assertSame( '20.00', FrmTransLiteActionsController::prepare_amount( '£20.00', $atts ) );
	}

	/**
	 * A currency with no fractional unit uses the same value on both paths, which is why
	 * this was only ever reachable in currencies like GBP.
	 *
	 * @see FrmSquareLiteActionsController::prepare_amount
	 */
	public function test_zero_decimal_currency_amount_matches_on_both_paths() {
		$atts = array( 'currency' => 'jpy' );

		$this->assertSame( '10', FrmSquareLiteActionsController::prepare_amount( '10', $atts ) );
		$this->assertSame( '10', FrmTransLiteActionsController::prepare_amount( '10', $atts ) );
	}

	/**
	 * An amount arrives as whatever the field or the action setting produced, so both
	 * separator conventions have to survive the trip. The charge and the verification
	 * values are asserted together to keep the pair of units visible in one place.
	 *
	 * @dataProvider amount_format_provider
	 *
	 * @see FrmSquareLiteActionsController::prepare_amount
	 * @see FrmTransLiteActionsController::prepare_amount
	 *
	 * @param string $currency        The three letter currency code.
	 * @param string $amount          The amount as it reaches the payment action.
	 * @param string $expected_major  The major unit string that Square verifyBuyer needs.
	 * @param string $expected_charge The smallest denomination that the Payments API needs.
	 *
	 * @return void
	 */
	#[\PHPUnit\Framework\Attributes\DataProvider( 'amount_format_provider' )]
	public function test_amount_formats( $currency, $amount, $expected_major, $expected_charge ) {
		$atts    = array( 'currency' => $currency );
		$message = $currency . ' amount ' . $amount;

		$this->assertSame( $expected_major, FrmTransLiteActionsController::prepare_amount( $amount, $atts ), $message );
		$this->assertSame( $expected_charge, FrmSquareLiteActionsController::prepare_amount( $amount, $atts ), $message );
	}

	/**
	 * @return \Iterator<string, array<string>>
	 */
	public static function amount_format_provider(): \Iterator {
		// Comma thousands with a dot decimal, the GBP and USD convention.
		yield 'GBP with no separators' => array( 'gbp', '20', '20.00', '2000' );
		yield 'GBP with a symbol' => array( 'gbp', '£20.00', '20.00', '2000' );
		yield 'GBP under a pound' => array( 'gbp', '0.99', '0.99', '099' );
		yield 'GBP with a thousands comma' => array( 'gbp', '£1,234.50', '1234.50', '123450' );
		yield 'GBP thousands and no decimal' => array( 'gbp', '£1,234', '1234.00', '123400' );
		yield 'GBP with several thousands groups' => array( 'gbp', '£12,345,678.90', '12345678.90', '1234567890' );
		yield 'USD with a thousands comma' => array( 'usd', '$1,234.50', '1234.50', '123450' );

		// Dot thousands with a comma decimal, the EUR and BRL convention.
		yield 'EUR with a comma decimal' => array( 'eur', '€20,00', '20.00', '2000' );
		yield 'EUR with a thousands dot' => array( 'eur', '€1.234,50', '1234.50', '123450' );
		yield 'EUR with several thousands groups' => array( 'eur', '€12.345.678,90', '12345678.90', '1234567890' );
		yield 'EUR with a single decimal digit' => array( 'eur', '1234,5', '1234.50', '123450' );
		yield 'BRL with a thousands dot' => array( 'brl', 'R$1.234,50', '1234.50', '123450' );

		// A dot in a comma decimal currency is ambiguous. One or two trailing digits are
		// read as a decimal, three are read as thousands. See find_decimal_position.
		yield 'EUR dot with two digits is a decimal' => array( 'eur', '€20.00', '20.00', '2000' );
		yield 'EUR dot with one digit is a decimal' => array( 'eur', '€1.5', '1.50', '150' );
		yield 'EUR dot with three digits is thousands' => array( 'eur', '€1.234', '1234.00', '123400' );
		yield 'EUR repeated dots are thousands' => array( 'eur', '€1.234.567', '1234567.00', '123456700' );

		// The mirror image. A comma in a dot decimal currency is always thousands, so
		// a shopper typing a European style amount into a GBP form is read as 123 pounds.
		yield 'GBP comma is never a decimal' => array( 'gbp', '1,23', '123.00', '12300' );

		// A shopper can type in a different locale's format than the form's configured
		// currency expects. Both separators appearing together is unambiguous regardless of
		// currency -- whichever one appears last is the real decimal point. Trusting the
		// currency's configured separators here used to collide the two into one, silently
		// truncating "1,030.21" to 1.03 (formidable-forms#3379).
		yield 'EUR form with a US-style amount' => array( 'eur', '€1,030.21', '1030.21', '103021' );
		yield 'GBP form with a EU-style amount' => array( 'gbp', '£1.030,21', '1030.21', '103021' );

		// A repeated occurrence of whichever character turns out to be the decimal separator
		// used to get blanket-replaced entirely, colliding into a second decimal point and
		// truncating the value again just like the original bug -- only the rightmost
		// occurrence is ever the real decimal point; earlier ones are grouping noise.
		yield 'repeated decimal-separator character is still just noise' => array( 'eur', '1,234.567,89', '1234567.89', '123456789' );

		// A currency with no fractional unit keeps the two paths identical, and rounds.
		yield 'JPY with a thousands comma' => array( 'jpy', '1,234', '1234', '1234' );
		yield 'JPY rounds away a decimal' => array( 'jpy', '1234.56', '1235', '1235' );

		// A shortcode that nothing resolved must not reach the gateway as a field id.
		yield 'an unresolved shortcode' => array( 'gbp', '[334]', '0.00', '000' );
		yield 'an empty amount' => array( 'gbp', '', '0.00', '000' );
	}

	/**
	 * CZK and SEK separate thousands with a space, and get_amount_from_string matches on
	 * [0-9,.] only. A space splits "1 234,50" into two matches and the last one wins, so
	 * the amount silently loses its leading group and the shopper is undercharged.
	 * This is shared code, so Stripe and PayPal drop the same digits.
	 *
	 * @see FrmTransLiteActionsController::prepare_amount
	 *
	 * @return void
	 */
	public function test_space_thousand_separator_keeps_the_leading_group() {
		$this->markTestIncomplete( 'Known bug: a space thousands separator drops every group but the last.' );

		$atts = array( 'currency' => 'czk' );

		$this->assertSame( '1234.50', FrmTransLiteActionsController::prepare_amount( '1 234,50', $atts ) );
		$this->assertSame( '123450', FrmSquareLiteActionsController::prepare_amount( '1 234,50', $atts ) );
	}

	/**
	 * The same currency parses correctly once the space is gone, which isolates the
	 * separator as the cause rather than anything to do with the comma decimal.
	 *
	 * @see FrmTransLiteActionsController::prepare_amount
	 *
	 * @return void
	 */
	public function test_comma_decimal_without_a_thousands_space_is_correct() {
		$atts = array( 'currency' => 'czk' );

		$this->assertSame( '1234.50', FrmTransLiteActionsController::prepare_amount( '1234,50', $atts ) );
		$this->assertSame( '123450', FrmSquareLiteActionsController::prepare_amount( '1234,50', $atts ) );
	}

	/**
	 * Square verifies a single amount, so a form with two Square actions has to verify the
	 * amount of the action the submission will actually trigger. Taking the first action
	 * off the list ignored conditional logic, so a buyer picking the second action's option
	 * got a 3DS challenge for the first action's amount.
	 *
	 * @see FrmSquareLiteAppController::get_action_for_verification
	 */
	public function test_get_action_for_verification_skips_an_action_with_unmet_conditions() {
		if ( ! $this->is_pro_active ) {
			$this->markTestSkipped( 'Conditional logic on form actions requires Pro.' );
		}

		$form_id  = $this->factory->form->create();
		$field_id = $this->factory->field->create(
			array(
				'form_id' => $form_id,
				'type'    => 'hidden',
			)
		);

		$this->create_square_action( $form_id, '10.00', 'usd', $this->equals_condition( $field_id, 'basic' ), 'A basic' );
		$this->create_square_action( $form_id, '25.00', 'usd', $this->equals_condition( $field_id, 'premium' ), 'B premium' );

		$actions = FrmSquareLiteActionsController::get_actions_before_submit( $form_id );
		$this->assertCount( 2, $actions );
		$this->assertSame( '10.00', reset( $actions )->post_content['amount'], 'The unconditional first action is the one this used to pick.' );

		$_POST['item_meta'] = array( $field_id => 'premium' );

		$this->assertSame( '25.00', $this->get_action_for_verification( $actions )->post_content['amount'] );

		$_POST['item_meta'] = array( $field_id => 'basic' );

		$this->assertSame( '10.00', $this->get_action_for_verification( $actions )->post_content['amount'] );
	}

	/**
	 * Square's verifyBuyer throws "An unexpected error occurred while verifying buyer" for an
	 * empty or unknown countryCode, and the buyer cannot pay. An unmapped country used to be
	 * sent as an empty string, so the code has to be left out instead.
	 *
	 * @see FrmSquareLiteAppController::maybe_add_address_data
	 */
	public function test_maybe_add_address_data_leaves_out_an_unknown_country() {
		$field_id = $this->create_address_field( 'international' );
		$details  = $this->add_address_data( $this->address( 'Narnia' ), $field_id );

		$this->assertArrayNotHasKey( 'countryCode', $details );
		$this->assertSame( array( '1 Main St', '' ), $details['addressLines'] );
		$this->assertSame( 'London', $details['city'] );

		$details = $this->add_address_data( $this->address( '' ), $field_id );

		$this->assertArrayNotHasKey( 'countryCode', $details, 'A country left blank must not be sent as an empty code.' );

		$details = $this->add_address_data( $this->address( 'United Kingdom' ), $field_id );

		$this->assertSame( 'GB', $details['countryCode'] );
	}

	/**
	 * A posted address without some of its keys sent null values and logged a warning for each.
	 *
	 * @see FrmSquareLiteAppController::maybe_add_address_data
	 */
	public function test_maybe_add_address_data_fills_missing_address_keys() {
		$field_id = $this->create_address_field( 'international' );
		$details  = $this->add_address_data(
			array(
				'line1' => '1 Main St',
				'line2' => '',
			),
			$field_id
		);

		$this->assertSame( '', $details['city'] );
		$this->assertSame( '', $details['state'] );
		$this->assertSame( '', $details['postalCode'] );
		$this->assertArrayNotHasKey( 'countryCode', $details );
	}

	/**
	 * A US address field has no country dropdown, so its country is always US.
	 *
	 * @see FrmSquareLiteAppController::maybe_add_address_data
	 */
	public function test_maybe_add_address_data_uses_us_for_a_us_address() {
		$field_id = $this->create_address_field( 'us' );
		$details  = $this->add_address_data( $this->address( '' ), $field_id );

		$this->assertSame( 'US', $details['countryCode'] );
	}

	/**
	 * The subscription request reads the same billing contact, which leaves out countryCode
	 * for a blank or unknown country. Reading it anyway logged an "Undefined array key"
	 * warning and sent a null country to the connect server.
	 *
	 * @see FrmSquareLiteActionsController::trigger_recurring_payment
	 */
	public function test_trigger_recurring_payment_leaves_out_an_unknown_country() {
		$field_id = $this->create_address_field( 'international' );
		$warnings = array();
		$address  = $this->get_subscription_address( $field_id, '', $warnings );

		$this->assertArrayNotHasKey( 'country', $address );
		$this->assertSame( '1 Main St', $address['addressLine1'] );
		$this->assertSame( array(), $warnings );

		$address = $this->get_subscription_address( $field_id, 'United Kingdom', $warnings );

		$this->assertSame( 'GB', $address['country'] );
		$this->assertSame( array(), $warnings );
	}

	/**
	 * @dataProvider country_code_provider
	 *
	 * @param mixed  $country
	 * @param string $expected
	 */
	#[\PHPUnit\Framework\Attributes\DataProvider( 'country_code_provider' )]
	public function test_get_country_code_for_verification( $country, $expected ) {
		$this->assertSame( $expected, $this->run_private_method( array( 'FrmSquareLiteAppController', 'get_country_code_for_verification' ), array( $country ) ) );
	}

	/**
	 * @return array
	 */
	public static function country_code_provider() {
		return array(
			'English name'           => array( 'United Kingdom', 'GB' ),
			'name with a diacritic'  => array( "Côte d'Ivoire", 'CI' ),
			'different letter case'  => array( 'germany', 'DE' ),
			'surrounding whitespace' => array( ' Germany ', 'DE' ),
			'uppercase ISO code'     => array( 'GB', 'GB' ),
			'lowercase ISO code'     => array( 'gb', 'GB' ),
			'unknown two letters'    => array( 'ZZ', '' ),
			'unknown name'           => array( 'Narnia', '' ),
			'empty'                  => array( '', '' ),
			'not a string'           => array( array( 'GB' ), '' ),
		);
	}

	/**
	 * The address field posts the country name from its dropdown, and the dropdown is
	 * translated on a non-English site. Only English names used to be matched.
	 */
	public function test_get_country_code_for_verification_matches_a_translated_name() {
		$filter = function ( $translation, $text, $domain ) {
			return 'formidable' === $domain && 'Germany' === $text ? 'Deutschland' : $translation;
		};
		add_filter( 'gettext', $filter, 10, 3 );

		$code = $this->run_private_method( array( 'FrmSquareLiteAppController', 'get_country_code_for_verification' ), array( 'Deutschland' ) );

		remove_filter( 'gettext', $filter, 10 );

		$this->assertSame( 'DE', $code );
	}

	/**
	 * @param string $address_type
	 *
	 * @return int
	 */
	private function create_address_field( $address_type ) {
		return $this->factory->field->create(
			array(
				'form_id'       => $this->factory->form->create(),
				'type'          => 'address',
				'field_options' => array( 'address_type' => $address_type ),
			)
		);
	}

	/**
	 * @param string $country
	 *
	 * @return array
	 */
	private function address( $country ) {
		return array(
			'line1'   => '1 Main St',
			'line2'   => '',
			'city'    => 'London',
			'state'   => '',
			'zip'     => 'SW1A 1AA',
			'country' => $country,
		);
	}

	/**
	 * @param array $address
	 * @param int   $field_id
	 *
	 * @return array The billing contact details with the address added.
	 */
	private function add_address_data( $address, $field_id ) {
		$details = array( 'givenName' => 'Jane' );

		$this->run_private_method( array( 'FrmSquareLiteAppController', 'maybe_add_address_data' ), array( &$details, $address, $field_id ) );

		return $details;
	}

	/**
	 * Run a subscription payment with a posted address, and catch the request
	 * before it reaches the connect server.
	 *
	 * @param int    $field_id The address field.
	 * @param string $country  The posted country.
	 * @param array  $warnings Filled with any PHP warning or notice raised on the way.
	 *
	 * @return array The customer address sent to create_subscription.
	 */
	private function get_subscription_address( $field_id, $country, &$warnings ) {
		$merchant_option = $this->run_private_method( array( 'FrmSquareLiteConnectHelper', 'get_merchant_id_option_name' ) );
		update_option( $merchant_option, 'test-merchant' );

		$_POST              = array(
			'item_meta' => array( $field_id => $this->address( $country ) ),
		);
		$card_nonce         = 'cnon:card-nonce-ok';
		$verification_value = 'verf:test';
		// Assigned separately so Mago does not read the token values as literal passwords.
		$_POST['square-token']              = $card_nonce;
		$_POST['square-verification-token'] = $verification_value;

		$action = (object) array(
			'ID'           => 0,
			'menu_order'   => 0,
			'post_content' => array(
				'currency'             => 'usd',
				'email'                => 'jane@example.com',
				'billing_first_name'   => '',
				'billing_last_name'    => '',
				'billing_address'      => $field_id,
				'description'          => 'Monthly plan',
				'trial_interval_count' => 0,
				'payment_limit'        => '',
				'repeat_cadence'       => 'MONTHLY',
			),
		);
		$atts   = array(
			'action' => $action,
			'entry'  => (object) array(
				'id'      => 0,
				'form_id' => 0,
			),
			'amount' => '10.00',
		);

		$info   = array();
		$filter = function ( $preempt, $args ) use ( &$info ) {
			$info = $args['body']['info'];
			return new WP_Error( 'frm_test', 'Request stopped by the test.' );
		};
		add_filter( 'pre_http_request', $filter, 10, 2 );

		$warnings = array();
		set_error_handler(
			function ( $errno, $errstr ) use ( &$warnings ) {
				$warnings[] = $errstr;
				return true;
			},
			E_WARNING | E_NOTICE
		);

		try {
			$this->run_private_method( array( 'FrmSquareLiteActionsController', 'trigger_recurring_payment' ), array( $atts ) );
		} finally {
			restore_error_handler();
			remove_filter( 'pre_http_request', $filter, 10 );
			delete_option( $merchant_option );
		}

		$this->assertArrayHasKey( 'address', $info['customer'], 'The address was not sent to create_subscription.' );

		return $info['customer']['address'];
	}

	/**
	 * @param int    $form_id
	 * @param string $amount     The amount setting, either a literal or a field shortcode.
	 * @param string $currency   The three letter currency code.
	 * @param array  $conditions Conditional logic for the action, in the post_content format.
	 * @param string $title      The action title. Actions are ordered by title, so pass one
	 *                           when a test creates more than one action and cares about the order.
	 *
	 * @return object
	 */
	private function create_square_action( $form_id, $amount, $currency, $conditions = array(), $title = '' ) {
		$post_content = array(
			'gateway'  => array( 'square' ),
			'type'     => 'single',
			'amount'   => $amount,
			'currency' => $currency,
		);

		if ( $conditions ) {
			$post_content['conditions'] = $conditions;
		}

		$this->factory->post->create(
			array(
				// wp_insert_post expects slashed data. Without this the backslash in a
				// \u00a3 escape is stripped and the amount decodes as u00a31,234.50.
				'post_content' => wp_slash( wp_json_encode( $post_content ) ),
				'post_title'   => $title,
				'menu_order'   => $form_id,
				'post_type'    => 'frm_form_actions',
				'post_status'  => 'publish',
				'post_excerpt' => 'payment',
			)
		);

		$actions = FrmTransLiteActionsController::get_actions_for_form( $form_id );

		return reset( $actions );
	}

	/**
	 * @param int    $field_id
	 * @param string $value The value the field has to equal for the action to run.
	 *
	 * @return array
	 */
	private function equals_condition( $field_id, $value ) {
		return array(
			'send_stop' => 'send',
			'any_all'   => 'all',
			array(
				'hide_field'      => $field_id,
				'hide_field_cond' => '==',
				'hide_opt'        => $value,
			),
		);
	}

	/**
	 * @param array $actions
	 *
	 * @return object
	 */
	private function get_action_for_verification( $actions ) {
		return $this->run_private_method( array( 'FrmSquareLiteAppController', 'get_action_for_verification' ), array( $actions ) );
	}

	/**
	 * Pro replaces field shortcodes on the frm_content filter and Lite has no equivalent,
	 * so stand in for it here to get a resolved amount through to prepare_amount.
	 *
	 * @param int $field_id The field the amount shortcode points at.
	 *
	 * @return callable The filter that was added, to pass back to remove_filter.
	 */
	private function add_field_shortcode_filter( $field_id ) {
		$filter = function ( $value, $form, $entry ) use ( $field_id ) {
			return str_replace( '[' . $field_id . ']', $entry->metas[ $field_id ], $value );
		};

		add_filter( 'frm_content', $filter, 10, 3 );

		return $filter;
	}

	/**
	 * @param object $action
	 *
	 * @return string
	 */
	private function get_amount_value_for_verification( $action ) {
		return $this->run_private_method( array( 'FrmSquareLiteAppController', 'get_amount_value_for_verification' ), array( $action ) );
	}
}
