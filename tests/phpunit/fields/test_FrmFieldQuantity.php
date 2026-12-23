<?php
/**
 * @group fields
 */
#[\PHPUnit\Framework\Attributes\Group( 'fields' )]
class test_FrmFieldQuantity extends FrmUnitTest {

	public function tearDown(): void {
		global $frm_products;
		$frm_products = array();
		parent::tearDown();
	}

	public function test_validate_rejects_negative_quantity_without_minnum() {
		global $frm_products;
		$frm_products = array();

		$field = $this->factory->field->create_and_get(
			array(
				'type'    => 'quantity',
				'form_id' => $this->factory->form->create(),
			)
		);
		// Match an older or imported field that has no stored minimum.
		unset( $field->field_options['minnum'] );
		$object = FrmFieldFactory::get_field_type( 'quantity', $field );
		$this->assertInstanceOf( 'FrmFieldQuantity', $object );

		$errors = $object->validate( $this->get_args( $field, '-1' ) );
		$this->assertArrayHasKey( 'field' . $field->id, $errors, 'A negative quantity should be rejected even with no minnum' );
		$this->assertArrayNotHasKey( 'quantity_fields', $frm_products, 'A rejected quantity should not be used for the total' );

		$this->assertSame( array(), $object->validate( $this->get_args( $field, '0' ) ), 'A zero quantity should be valid' );
		$this->assertSame( array(), $object->validate( $this->get_args( $field, '3' ) ), 'A positive quantity should be valid' );
	}

	/**
	 * @param stdClass $field
	 * @param string   $value
	 *
	 * @return array
	 */
	private function get_args( $field, $value ) {
		return array(
			'id'              => $field->id,
			'value'           => $value,
			'parent_field_id' => '',
			'key_pointer'     => '',
		);
	}

	public function test_total_ignores_negative_quantity() {
		global $frm_products;
		$field        = $this->factory->field->create_and_get(
			array(
				'type'    => 'total',
				'form_id' => $this->factory->form->create(),
			)
		);
		$object       = FrmFieldFactory::get_field_type( 'total', $field );
		$frm_products = array();
		$quantity     = $this->run_private_method(
			array( $object, 'get_quantity_for_validation' ),
			array( array( 'quantity' => '-3' ) )
		);
		$this->assertSame( 0, $quantity, 'A negative linked quantity should count as zero' );

		$frm_products = array( 'repeat_quantity_fields' => array( '9_0' => '-2' ) );
		$quantity     = $this->run_private_method(
			array( $object, 'get_quantity_for_validation' ),
			array(
				array(
					'parent_field_id' => '9',
					'key_pointer'     => '0',
				),
			)
		);
		$this->assertSame( 0, $quantity, 'A negative repeater quantity should count as zero' );

		$frm_products = array( 'quantity_fields' => array( '2' ) );
		$quantity     = $this->run_private_method(
			array( $object, 'get_quantity_for_validation' ),
			array( array( 'parent_field_id' => '' ) )
		);
		$this->assertSame( 2, $quantity, 'A positive quantity should be kept' );
	}
}
