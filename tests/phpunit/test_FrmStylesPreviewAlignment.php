<?php
/**
 * Layout overrides must survive unrelated Styler preview refreshes.
 *
 * @group styles
 */
class test_FrmStylesPreviewAlignment extends FrmUnitTest {
	public function test_preview_alignment_only_targets_inherited_fields() {
		ob_start();
		FrmStylesPreviewHelper::get_additional_preview_style(
			array(
				'radio_align' => 'block',
				'check_align' => 'inline',
			),
			true
		);
		$css = ob_get_clean();
		$this->assertStringNotContainsString( '#frm_style_preview .with_frm_style .frm_radio {', $css, 'An unrelated setting must not override a radio layout exception.' );
		$this->assertStringNotContainsString( '#frm_style_preview .with_frm_style .frm_checkbox {', $css, 'An unrelated setting must not override a checkbox layout exception.' );
		$this->assertStringContainsString( '.frm-default-option-align .frm_radio', $css, 'Inherited radio layouts should still follow the style.' );
		$this->assertStringContainsString( '.frm-default-option-align .frm_checkbox', $css, 'Inherited checkbox layouts should still follow the style.' );
		$this->assertStringContainsString( '#frm_sample_form .with_frm_style .frm_radio', $css, 'The sample form should still preview layout changes.' );
	}

	/**
	 * Formidable sets outline: none on text fields. Reverting the wp-admin focus outline on them would show the browser focus ring on top of the Formidable border.
	 */
	public function test_preview_reset_keeps_formidable_focus_outline() {
		$css = file_get_contents( FrmAppHelper::plugin_path() . '/css/admin/styler-preview.css' );

		preg_match_all( '/([^{}]+)\{([^{}]*)\}/', $css, $rules, PREG_SET_ORDER );

		foreach ( $rules as $rule ) {
			if ( ! str_contains( $rule[2], 'outline: revert' ) ) {
				continue;
			}

			foreach ( array( 'input[type="text"]:focus', 'input[type="email"]:focus', 'select:focus', 'textarea:focus' ) as $selector ) {
				$this->assertStringNotContainsString( $selector, $rule[1], 'The browser focus outline must not be restored on ' . $selector . '.' );
			}
		}
	}
}
