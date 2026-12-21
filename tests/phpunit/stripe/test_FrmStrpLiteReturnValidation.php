<?php

class test_FrmStrpLiteReturnValidation extends FrmUnitTest {

	/**
	 * @covers FrmStrpLiteUrlParamHelper::get_payment_for_return
	 */
	public function test_payment_lookup_ignores_a_foreign_charge() {
		( new FrmTransLiteDb() )->upgrade();
		$payments = new FrmTransLitePayment();
		$method   = array( 'FrmStrpLiteUrlParamHelper', 'get_payment_for_return' );
		$intent   = (object) array(
			'id'            => 'pi_return',
			'latest_charge' => 'ch_return',
		);

		foreach ( array( 'pi_return', 'ch_return', 'ch_foreign' ) as $receipt ) {
			$id = $payments->create(
				array(
					'item_id'    => 0,
					'action_id'  => 0,
					'amount'     => '10.00',
					'paysys'     => 'stripe',
					'receipt_id' => $receipt,
					'status'     => 'pending',
				)
			);
			$this->assertGreaterThan( 0, $id );
		}

		$this->assertSame( 'pi_return', $this->run_private_method( $method, array( $intent, 'ch_foreign' ) )->receipt_id );
		$this->assertSame( 'ch_return', $this->run_private_method( $method, array( $intent, 'ch_return' ) )->receipt_id );
		$this->assertSame( 'pi_return', $this->run_private_method( $method, array( $intent, '' ) )->receipt_id );
	}

	public function test_charge_must_belong_to_intent() {
		$method = array( 'FrmStrpLiteUrlParamHelper', 'charge_belongs_to_intent' );
		$intent = (object) array(
			'id'            => 'pi_1',
			'latest_charge' => 'ch_1',
			'charges'       => (object) array( 'data' => array( (object) array( 'id' => 'ch_2' ) ) ),
		);

		$this->assertTrue( $this->run_private_method( $method, array( 'ch_1', $intent ) ) );
		$this->assertTrue( $this->run_private_method( $method, array( 'ch_2', $intent ) ) );
		$this->assertFalse( $this->run_private_method( $method, array( 'ch_3', $intent ) ) );
	}

	public function test_signature_binds_setup_intent_and_charge() {
		$method = array( 'FrmStrpLiteUrlParamHelper', 'charge_belongs_to_intent' );
		$intent = (object) array( 'id' => 'seti_1' );
		$get    = $_GET;

		try {
			unset( $_GET['charge_sig'] );
			$this->assertFalse( $this->run_private_method( $method, array( 'ch_1', $intent ) ) );
			$_GET['charge_sig'] = FrmStrpLiteUrlParamHelper::get_charge_signature( 'seti_1', 'ch_1' );
			$this->assertTrue( $this->run_private_method( $method, array( 'ch_1', $intent ) ) );
			$this->assertFalse( $this->run_private_method( $method, array( 'ch_2', $intent ) ) );
			$this->assertFalse( $this->run_private_method( $method, array( 'ch_1', (object) array( 'id' => 'seti_2' ) ) ) );
			$_GET['charge_sig'] = array( $_GET['charge_sig'] );
			$this->assertFalse( $this->run_private_method( $method, array( 'ch_1', $intent ) ) );
		} finally {
			$_GET = $get;
		}
	}

	public function test_message_url_validates_saved_and_header_referrers() {
		global $wpdb;
		$form   = $this->factory->form->create_and_get();
		$entry  = $this->factory->entry->create( $this->factory->field->generate_entry_array( $form ) );
		$method = array( 'FrmStrpLiteAuth', 'get_message_url' );
		$args   = array( array( 'entry_id' => $entry ) );
		$server = $_SERVER;

		try {
			$_SERVER['HTTP_REFERER'] = 'https://outside.example/pay/';
			$this->assertSame( add_query_arg( 'frmstrp', $entry, home_url() ), $this->run_private_method( $method, $args ) );
			$_SERVER['HTTP_REFERER'] = home_url( '/pay/' );
			$this->assertSame( add_query_arg( 'frmstrp', $entry, home_url( '/pay/' ) ), $this->run_private_method( $method, $args ) );

			$wpdb->insert(
				$wpdb->prefix . 'frm_item_metas',
				array(
					'field_id'   => 0,
					'item_id'    => $entry,
					'meta_value' => '{"referer":"https://outside.example/saved/"}',
					'created_at' => current_time( 'mysql', 1 ),
				)
			);
			wp_cache_flush();
			$this->assertSame( add_query_arg( 'frmstrp', $entry, home_url() ), $this->run_private_method( $method, $args ) );
		} finally {
			$_SERVER = $server;
		}
	}

	public function test_failed_intent_preserves_successful_payments() {
		global $frm_vars;
		$form    = $this->factory->form->create_and_get();
		$field   = $this->factory->field->create(
			array(
				'form_id' => $form->id,
				'type'    => 'credit_card',
			)
		);
		$entry   = $this->factory->entry->create_and_get( $this->factory->field->generate_entry_array( $form ) );
		$details = $this->get_accessible_property( 'FrmStrpLiteUrlParamHelper', 'details_by_form_id' );
		$delete  = $this->get_accessible_property( 'FrmStrpLiteAppController', 'delete_pay_entry' );
		$cache   = $details->getValue();
		$flag    = $delete->getValue();
		$vars    = $frm_vars;
		$post    = $_POST;
		$intent  = (object) array(
			'id'                 => 'pi_1',
			'status'             => 'requires_payment_method',
			'last_payment_error' => (object) array( 'message' => 'Declined' ),
		);

		try {
			foreach ( array( 'complete', 'authorized', 'refunded', 'pending', 'failed' ) as $status ) {
				$payment = (object) array( 'status' => $status );
				$details->setValue( null, array( $form->id => compact( 'entry', 'intent', 'payment' ) ) );
				$delete->setValue( null, false );

				$errors = $this->run_private_method( array( 'FrmStrpLiteAppController', 'maybe_add_payment_error_on_redirect' ), array( array(), $form->id ) );

				if ( in_array( $status, array( 'pending', 'failed' ), true ) ) {
					$this->assertSame( array( 'field' . $field => 'Declined' ), $errors, $status );
					$this->assertTrue( $delete->getValue(), $status );
				} else {
					$this->assertSame( array(), $errors, $status );
					$this->assertFalse( $delete->getValue(), $status );
					$this->assertNotEmpty( FrmEntry::getOne( $entry->id ), $status );
				}
			}
		} finally {
			$details->setValue( null, $cache );
			$delete->setValue( null, $flag );
			$frm_vars = $vars;
			$_POST    = $post;
		}
	}
}
