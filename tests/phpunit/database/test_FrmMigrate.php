<?php

/**
 * @group database
 *
 * @covers FrmMigrate
 */
#[\PHPUnit\Framework\Attributes\Group( 'database' )]
#[\PHPUnit\Framework\Attributes\CoversClass( FrmMigrate::class )]
class test_FrmMigrate extends FrmUnitTest {

	/**
	 * @see FrmMigrate::upgrade
	 *
	 * @todo Check if style was created
	 */
	public function test_upgrade() {
		$frmdb = new FrmMigrate();
		$frmdb->upgrade();

		self::do_tables_exist();

		$new_version = get_option( 'frm_db_version' );
		$this->assertSame( $new_version, FrmAppHelper::plugin_version() . '-' . FrmAppHelper::$db_version );
	}

	public function test_maybe_create_contact_form() {
		delete_option( 'frm_db_version' );
		$frmdb = new FrmMigrate();
		$frmdb->upgrade();

		// Check for auto contact form.
		$form = FrmForm::getOne( 'contact-form' );
		$this->assertInstanceOf( \stdClass::class, $form );
		$this->assertSame( 'contact-form', $form->form_key );

		// Make sure the form isn't recreated after delete
		FrmForm::destroy( 'contact-form' );
		$frmdb->upgrade();
		$form = FrmForm::getOne( 'contact-form' );
		$this->assertNotInstanceOf( \stdClass::class, $form );
	}

	/**
	 * Test to make sure a migration isn't run again
	 *
	 * @see FrmMigrate::migrate_data
	 * @see FrmMigrate::migrate_to_17
	 */
	public function test_migrate_to_17() {
		$form_id = $this->factory->form->create();
		$field   = $this->factory->field->create_and_get(
			array(
				'type'          => 'text',
				'form_id'       => $form_id,
				'field_options' => array(
					'size' => '10', // The old size in characters
				),
			)
		);
		$this->assertNotEmpty( $field );
		$field_id = $field->id;
		$frmdb    = new FrmMigrate();
		update_option( 'frm_db_version', 16 ); // Trigger migration 17
		$frmdb->upgrade();

		$field         = $this->factory->field->get_object_by_id( $field_id );
		$expected_size = '90px';
		$this->assertSame( $expected_size, $field->field_options['size'] );

		// Set it to a numeric value
		$expected_size                = '10';
		$field->field_options['size'] = $expected_size;
		FrmField::update( $field_id, array( 'field_options' => $field->field_options ) );
		$field = $this->factory->field->get_object_by_id( $field_id );
		$this->assertSame( $expected_size, $field->field_options['size'] );

		// Make sure 17 does not fire and change the size again
		update_option( 'frm_db_version', 20 );
		$frmdb->upgrade();

		$field = $this->factory->field->get_object_by_id( $field_id );
		$this->assertSame( $expected_size, $field->field_options['size'] );

		update_option( 'frm_db_version', FrmAppHelper::plugin_version() . '-' . FrmAppHelper::$db_version );
		$frmdb->upgrade();

		$field = $this->factory->field->get_object_by_id( $field_id );
		$this->assertSame( $expected_size, $field->field_options['size'] );

		$frmdb->upgrade();

		$field = $this->factory->field->get_object_by_id( $field_id );
		$this->assertSame( $expected_size, $field->field_options['size'] );
	}

	public function test_migrate_to_86() {
		$form_id   = $this->factory->form->create();
		$sizes     = array(
			'10px'   => '10px',
			'10'     => 10,
			'1024'   => 1024,
			'1024px' => round( 1024 / 9 ),
		);
		$field_ids = array();

		foreach ( $sizes as $start_size => $new_size ) {
			$field_ids[ $start_size ] = $this->factory->field->create(
				array(
					'type'          => 'text',
					'form_id'       => $form_id,
					'field_options' => array(
						'size' => $start_size,
					),
				)
			);
		}

		$frmdb = new FrmMigrate();
		$this->run_private_method( array( $frmdb, 'migrate_to_86' ), array() );

		foreach ( $sizes as $size => $expected ) {
			$field = $this->factory->field->get_object_by_id( $field_ids[ $size ] );
			$this->assertNotEmpty( $field );

			$new_size = $field->field_options['size'];
			$this->assertSame( $expected, $new_size );
		}
	}

	public function test_migrate_to_97() {
		$form_id  = $this->factory->form->create();
		$settings = array(
			array(
				'start'    => array(
					'field_options' => array(
						'clear_on_focus' => '1',
					),
					'default_value' => 'Default 1',
				),
				'expected' => array(
					'placeholder'   => 'Default 1',
					'default_value' => '',
				),
			),
			array(
				'start'    => array(
					'field_options' => array(
						'clear_on_focus' => '0',
					),
					'default_value' => 'Default 2',
				),
				'expected' => array(
					'placeholder'   => '',
					'default_value' => 'Default 2',
				),
			),
			array(
				'start'    => array(
					'field_options' => array(
						'clear_on_focus' => '1',
					),
					'default_value' => '',
				),
				'expected' => array(
					'placeholder'   => '',
					'default_value' => '',
				),
			),
			array(
				'start'    => array(
					'field_options' => array(
						'default_blank' => '1',
					),
					'default_value' => '',
				),
				'expected' => array(
					'placeholder'   => '',
					'default_value' => '',
				),
			),
			array(
				'start'    => array(
					'field_options' => array(
						'default_blank' => '1',
					),
					'default_value' => 'Default 3',
				),
				'expected' => array(
					'placeholder'   => 'Default 3',
					'default_value' => '',
				),
			),
			array(
				'start'    => array(
					'field_options' => array(
						'default_blank' => '1',
					),
					'default_value' => 'Default 3.1',
					'type'          => 'select',
					'options'       => array(
						'Default 3.1',
						'Option 1',
						'Option 2',
					),
				),
				'expected' => array(
					'placeholder'   => 'Default 3.1',
					'default_value' => '',
				),
			),
			array(
				'start'    => array(
					'field_options' => array(
						'default_blank' => '1',
					),
					'default_value' => 'Default 3.1',
					'type'          => 'select',
					'options'       => array(
						array( 'value' => 'Default 3.1' ),
						array( 'value' => 'Option 1' ),
						array( 'value' => 'Option 2' ),
					),
				),
				'expected' => array(
					'placeholder'   => 'Default 3.1',
					'default_value' => '',
				),
			),
			array(
				'start'    => array(
					'field_options' => array(
						'default_blank'  => '1',
						'clear_on_click' => '1',
					),
					'default_value' => 'Default 4',
				),
				'expected' => array(
					'placeholder'   => 'Default 4',
					'default_value' => '',
				),
			),
			array(
				'start'    => array(
					'field_options' => array(
						'default_blank'  => '1',
						'clear_on_click' => '1',
					),
					'default_value' => '',
				),
				'expected' => array(
					'placeholder'   => '',
					'default_value' => '',
				),
			),
		);

		$field_ids = array();

		foreach ( $settings as $key => $setting ) {
			$new_field            = $setting['start'];
			$new_field['form_id'] = $form_id;

			if ( ! isset( $new_field['type'] ) ) {
				$new_field['type'] = 'text';
			}

			$field_id = $this->factory->field->create( $new_field );
			$field    = $this->factory->field->get_object_by_id( $field_id );
			$this->assertNotEmpty( $field );

			if ( isset( $new_field['default_value'] ) ) {
				$this->assertSame( $new_field['default_value'], $field->default_value );
			}

			$field_ids[ $key ] = $field_id;
		}

		$frmdb = new FrmMigrate();
		$this->run_private_method( array( $frmdb, 'migrate_to_97' ), array() );

		foreach ( $settings as $key => $setting ) {
			$field = $this->factory->field->get_object_by_id( $field_ids[ $key ] );
			$this->assertNotEmpty( $field );

			$this->assertSame( $setting['expected']['default_value'], $field->default_value, print_r( $setting['start'], 1 ) . ' did not result in "' . $setting['expected']['default_value'] . '" in test ' . $key ); // phpcs:ignore SlevomatCodingStandard.Files.LineLength.LineTooLong
			$this->assertSame( $setting['expected']['placeholder'], $field->field_options['placeholder'], print_r( $setting['start'], 1 ) . ' did not result in "' . $setting['expected']['placeholder'] . '" in test ' . $key ); // phpcs:ignore SlevomatCodingStandard.Files.LineLength.LineTooLong

			if ( isset( $setting['start']['options'] ) ) {
				$this->assertNotContains( $setting['start']['default_value'], $field->options );
			}
		}
	}

	public function test_migrate_to_108() {
		global $wpdb;

		$css = '.with_frm_style{color:#000;}';
		update_option( 'frmpro_css', $css, false );
		delete_option( 'frm_saved_css_hash' );

		$frmdb = new FrmMigrate();
		$this->run_private_method( array( $frmdb, 'migrate_to_108' ), array() );

		$this->assertFalse( get_option( 'frmpro_css' ) );
		$this->assertSame( hash( 'sha256', $css ), get_option( 'frm_saved_css_hash' ) );

		$autoload = $wpdb->get_var( $wpdb->prepare( 'SELECT autoload FROM %i WHERE option_name = %s', $wpdb->options, 'frm_saved_css_hash' ) );
		$this->assertContains( $autoload, array( 'no', 'off' ) );

		// Nothing to fingerprint when the old option is empty.
		delete_option( 'frm_saved_css_hash' );
		update_option( 'frmpro_css', '', false );
		$this->run_private_method( array( $frmdb, 'migrate_to_108' ), array() );

		$this->assertFalse( get_option( 'frmpro_css' ) );
		$this->assertFalse( get_option( 'frm_saved_css_hash' ) );
	}

	public function test_migrate_to_109() {
		update_option( 'frm_connect_token', 'old-token', false );
		update_option( 'frm_connect_user', 1, false );
		update_option( 'frm_connect_time', time(), false );

		$frmdb = new FrmMigrate();
		$this->run_private_method( array( $frmdb, 'migrate_to_109' ), array() );

		$this->assertFalse( get_option( 'frm_connect_token' ) );
		$this->assertFalse( get_option( 'frm_connect_user' ) );
		$this->assertFalse( get_option( 'frm_connect_time' ) );
	}

	public function test_collation() {
		global $wpdb;

		if ( $wpdb->has_cap( 'collation' ) ) {
			$this->assert_collation();
		}
	}

	private function assert_collation() {
		global $wpdb;
		$frmdb     = new FrmMigrate();
		$collation = $frmdb->collation();

		if ( ! empty( $wpdb->charset ) ) {
			$this->assertStringContainsString( 'DEFAULT CHARACTER SET', $collation );
		}

		if ( ! empty( $wpdb->collate ) ) {
			$this->assertStringContainsString( 'COLLATE', $collation );
		}
	}

	public function test_migrate_from_12_to_current() {
		self::frm_install();

		update_option( 'frm_db_version', 12 );

		// Create new contact-db12 form on site
		$form_values = array(
			'form_key'    => 'contact-db12-copy',
			'name'        => 'Contact DB12 Copy',
			'description' => '',
			'status'      => 'published',
			'options'     => array(
				'custom_style' => '1',
				'notification' => array(
					'email_to'           => 'emailto@test.com,tester@mail.com',
					'reply_to'           => 'replyto@test.com',
					'reply_to_name'      => 'Reply to me',
					'cust_reply_to'      => '',
					'cust_reply_to_name' => '',
					'plain_text'         => 1,
					'inc_user_info'      => 1,
					'email_message'      => 'This is my email message. [default-message]',
					'email_subject'      => 'The subject',
					'update_email'       => 2,
				),
			),
		);

		FrmForm::create( $form_values );

		// Migrate data
		FrmAppController::install();

		$form         = FrmForm::getOne( 'contact-db12-copy' );
		$form_actions = FrmFormAction::get_action_for_form( $form->id, 'email' );

		$this->assertArrayNotHasKey( 'notification', $form->options, 'The migrated notification settings are not cleared from form.' );

		$this->assertCount( 1, $form_actions, 'Old form settings are not converted to email action.' );

		foreach ( $form_actions as $action ) {
			$this->assertStringContainsString( 'emailto@test.com', $action->post_content['email_to'] );
		}
	}

	public function test_uninstall() {
		$this->set_user_by_role( 'administrator' );

		update_option( FrmAltchaChallengeHelper::SECRET_OPTION, 'test-secret', false );
		update_option( FrmAltchaHelper::SETTINGS_OPTION, array( 'complexity' => 'medium' ), false );
		update_option( FrmWhatsNew::CACHE_OPTION, array( 'lite' => array() ), false );
		update_option( FrmHelpLauncherController::VERSION_OPTION, '7.2', false );

		$frmdb       = new FrmMigrate();
		$uninstalled = $frmdb->uninstall();
		$this->assertTrue( $uninstalled );
		$this->assertFalse( get_option( FrmAltchaChallengeHelper::SECRET_OPTION ), 'Uninstall should delete the ALTCHA signing key.' );
		$this->assertFalse( get_option( FrmAltchaHelper::SETTINGS_OPTION ), 'Uninstall should delete the ALTCHA settings.' );
		$this->assertFalse( get_option( FrmWhatsNew::CACHE_OPTION ), 'Uninstall should delete the cached changelog lines.' );
		$this->assertFalse( get_option( FrmHelpLauncherController::VERSION_OPTION ), 'Uninstall should delete the help launcher version.' );

		$this->markTestIncomplete( 'Make sure uninstall is complete' );
		self::do_tables_exist( false );

		$this->assertEmpty( get_option( 'frm_db_version', true ) );
		$this->assertEmpty( get_option( 'frm_options', true ) );

		// TODO: Check if roles exist FrmAppHelper::frm_capabilities()
		// TODO: Check if any posts exist for extra types
		// TODO: Check if transients exist: frmpro_css, frm_options, frmpro_options, %frm_form_fields%
	}
}
