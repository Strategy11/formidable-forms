<?php

/**
 * @group fields
 */
#[\PHPUnit\Framework\Attributes\Group( 'fields' )]
class test_FrmFormatDropdownTemplate extends FrmUnitTest {

	/**
	 * The Format label must point at the select's id, so the select has an accessible name.
	 */
	public function test_label_for_matches_select_id() {
		$field = array(
			'id'   => 123,
			'type' => 'text',
		);

		ob_start();
		include FrmAppHelper::plugin_path() . '/classes/views/frm-fields/back-end/format-dropdown.php';
		$html = (string) ob_get_clean();

		$this->assertSame( 1, preg_match( '/<label for="([^"]+)"/', $html, $label ) );
		$this->assertSame( 1, preg_match( '/<select[^>]*\sid="([^"]+)"/', $html, $select ) );
		$this->assertSame( 'frm_format_dropdown_123', $select[1] );
		$this->assertSame( $select[1], $label[1] );
	}
}
