<?php

/**
 * @group app
 *
 * @covers FrmAppHelper::copy_shortcode_button
 * @covers FrmAppHelper::get_copy_shortcode_button
 */
#[\PHPUnit\Framework\Attributes\Group( 'app' )]
#[\PHPUnit\Framework\Attributes\CoversClass( FrmAppHelper::class )]
class test_FrmAppHelperCopyShortcode extends FrmUnitTest {

	/**
	 * Parses the button markup and returns the button element.
	 *
	 * @param string $html The markup to parse.
	 *
	 * @return DOMElement
	 */
	private function get_button( $html ) {
		$dom = new DOMDocument();
		$dom->loadHTML( '<html><body>' . $html . '</body></html>', LIBXML_NOERROR );

		$buttons = $dom->getElementsByTagName( 'button' );
		$this->assertSame( 1, $buttons->length, 'Exactly one button should be printed.' );

		$button = $buttons->item( 0 );
		$this->assertInstanceOf( DOMElement::class, $button );

		return $button;
	}

	public function test_prints_an_accessible_copy_button() {
		ob_start();
		FrmAppHelper::copy_shortcode_button( '[formidable id=5]' );
		$html   = (string) ob_get_clean();
		$button = $this->get_button( $html );

		$this->assertSame( 'button', $button->getAttribute( 'type' ), 'A button without a type would submit the form around it.' );
		$this->assertSame( 'frm-copy-shortcode button-link', $button->getAttribute( 'class' ) );
		$this->assertSame( '[formidable id=5]', $button->getAttribute( 'data-frm-copy' ) );
		$this->assertSame( 'Copy shortcode', $button->getAttribute( 'aria-label' ) );
		$this->assertSame( 'Copied!', $button->getAttribute( 'data-copied-label' ) );

		$icons = $button->getElementsByTagName( 'svg' );
		$this->assertSame( 2, $icons->length );

		foreach ( $icons as $icon ) {
			$this->assertSame( 'true', $icon->getAttribute( 'aria-hidden' ), 'The icons are decorative, the button carries the name.' );
			$this->assertSame( 'false', $icon->getAttribute( 'focusable' ) );
		}

		$this->assertStringContainsString( 'frm-copy-shortcode-icon--copy', $icons->item( 0 )->getAttribute( 'class' ) );
		$this->assertStringContainsString( 'frm-copy-shortcode-icon--check', $icons->item( 1 )->getAttribute( 'class' ) );
		$this->assertStringContainsString( 'href="#frm_clone_icon"', $html );
		$this->assertStringContainsString( 'href="#frm_checkmark_icon"', $html );
	}

	public function test_custom_labels_and_classes() {
		$html = FrmAppHelper::get_copy_shortcode_button(
			'[frm-pdf id=3]',
			array(
				'label'        => 'Copy PDF shortcode',
				'copied_label' => 'PDF shortcode copied',
				'class'        => 'frm_gc_copy_shortcode my-extra',
			)
		);

		$button = $this->get_button( $html );

		$this->assertSame( 'frm-copy-shortcode button-link frm_gc_copy_shortcode my-extra', $button->getAttribute( 'class' ) );
		$this->assertSame( 'Copy PDF shortcode', $button->getAttribute( 'aria-label' ) );
		$this->assertSame( 'PDF shortcode copied', $button->getAttribute( 'data-copied-label' ) );
		$this->assertSame( '[frm-pdf id=3]', $button->getAttribute( 'data-frm-copy' ) );
	}

	public function test_escapes_every_value() {
		$html = FrmAppHelper::get_copy_shortcode_button(
			'[x a="1"]<script>alert(1)</script>',
			array(
				'label'        => '"><img src=x onerror=alert(1)>',
				'copied_label' => '<b>Done</b>',
				'class'        => '" onclick="alert(1)',
			)
		);

		$this->assertStringNotContainsString( '<script>', $html );
		$this->assertStringNotContainsString( '<img', $html );
		$this->assertStringNotContainsString( '<b>', $html );
		$this->assertStringNotContainsString( 'onclick="', $html );

		// The escaped values still decode back to the exact text.
		$button = $this->get_button( $html );
		$this->assertSame( '[x a="1"]<script>alert(1)</script>', $button->getAttribute( 'data-frm-copy' ) );
		$this->assertSame( '"><img src=x onerror=alert(1)>', $button->getAttribute( 'aria-label' ) );
	}

	public function test_get_returns_what_print_outputs() {
		ob_start();
		FrmAppHelper::copy_shortcode_button( '[formidable id=7]' );
		$printed  = (string) ob_get_clean();
		$returned = FrmAppHelper::get_copy_shortcode_button( '[formidable id=7]' );

		$this->assertSame( $printed, $returned );
	}

	public function test_gated_content_shortcodes_use_the_shared_button() {
		$frm_gc_action_id = 0;

		ob_start();
		include FrmAppHelper::plugin_path() . '/classes/views/frm-form-actions/_gated_content_shortcodes.php';
		$html    = (string) ob_get_clean();
		$message = 'The Gated Content buttons should keep the original class next to the shared one.';
		$this->assertStringContainsString( 'frm-copy-shortcode button-link frm_gc_copy_shortcode', $html, $message );
	}
}
