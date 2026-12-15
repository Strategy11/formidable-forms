<?php

/**
 * @group shortcodes
 *
 * @covers FrmShortcodeHelper
 */
#[\PHPUnit\Framework\Attributes\Group( 'shortcodes' )]
#[\PHPUnit\Framework\Attributes\CoversClass( FrmShortcodeHelper::class )]
class test_FrmShortcodeHelper extends FrmUnitTest {

	public function test_get_shortcode_attribute_array() {
		$shortcodes = array(
			' id="x" minimize=1' => array(
				'id'       => 'x',
				'minimize' => '1',
			),
			' '                  => array(),
			''                   => array(),
		);

		foreach ( $shortcodes as $shortcode => $expected ) {
			$atts = FrmShortcodeHelper::get_shortcode_attribute_array( $shortcode );
			$this->assertSame( $expected, $atts );
		}
	}

	public function test_get_shortcode_tag() {
		$shortcodes = array(
			'[25]',
			'[25 show=label sep=", "]',
			'[if 25 show=label]content[/if 25]',
			'[foreach 25]content[/foreach 25]',
		);

		foreach ( $shortcodes as $shortcode ) {
			preg_match_all( "/\[(if |foreach )?(\d+)\b(.*?)(?:(\/))?\](?:(.+?)\[\/\2\])?/s", $shortcode, $matches, PREG_PATTERN_ORDER );

			$args = array();

			if ( str_contains( $shortcode, '[foreach' ) ) {
				$args['foreach'] = true;
			} elseif ( str_contains( $shortcode, '[if' ) ) {
				$args['conditional'] = true;
			}

			$this->assertNotEmpty( $matches[0][0] );
			$tag = FrmShortcodeHelper::get_shortcode_tag( $matches, 0, $args );
			$this->assertSame( '25', $tag );
		}
	}

	public function test_remove_inline_conditions() {
		$title = 'Testing';
		$codes = array(
			array(
				'html'       => 'Before [form_name] After',
				'with_title' => 'Before ' . $title . ' After',
				'no_title'   => 'Before  After',
			),
			array(
				'html'       => 'Before [if form_name]Name: [form_name][/if form_name] After',
				'with_title' => 'Before Name: ' . $title . ' After',
				'no_title'   => 'Before  After',
			),
		);

		foreach ( $codes as $code ) {
			$with_title = $code['html'];
			FrmShortcodeHelper::remove_inline_conditions( true, 'form_name', $title, $with_title );
			$this->assertSame( $code['with_title'], $with_title );

			$no_title = $code['html'];
			FrmShortcodeHelper::remove_inline_conditions( false, 'form_name', '', $no_title );
			$this->assertSame( $code['no_title'], $no_title );
		}

		// A null replacement removes the tag without a str_replace() deprecation notice.
		$null_html = 'Before [form_name] After';
		$errors    = array();
		set_error_handler(
			static function ( $errno, $errstr ) use ( &$errors ) {
				$errors[] = $errstr;
				return true;
			}
		);
		FrmShortcodeHelper::remove_inline_conditions( true, 'form_name', null, $null_html );
		restore_error_handler();

		$this->assertSame( array(), $errors );
		$this->assertSame( 'Before  After', $null_html );
	}
}
