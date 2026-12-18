<?php

/**
 * @group base
 */
#[\PHPUnit\Framework\Attributes\Group( 'base' )]
class test_FrmMisc extends FrmUnitTest {

	public function test_load_formidable_forms() {
		global $frm_vars;
		$this->assertNotEmpty( $frm_vars );
		$this->assertArrayHasKey( 'load_css', $frm_vars );
		$this->assertArrayHasKey( 'pro_is_authorized', $frm_vars );

		$this->assertSame( 0, has_action( 'init', 'FrmAppController::load_lang' ) );
	}

	public function test_frm_class_autoloader() {
		$test_classes = array( 'FrmTipsHelper', 'FrmFormActionsController', 'FrmEntryFactory', 'FrmFieldDefault' );

		foreach ( $test_classes as $class_name ) {
			if ( ! class_exists( $class_name ) ) {
				frm_forms_autoloader( $class_name );
			}
			$this->assertTrue( class_exists( $class_name ) );
		}
	}
}
