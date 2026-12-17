<?php

/**
 * @group styles
 *
 * @covers FrmCssSelectorHelper
 */
#[\PHPUnit\Framework\Attributes\Group( 'styles' )]
#[\PHPUnit\Framework\Attributes\CoversClass( FrmCssSelectorHelper::class )]
class test_FrmCssSelectorHelper extends FrmUnitTest {

	/**
	 * @dataProvider specificity_cases
	 *
	 * @param string $selector The selector.
	 * @param string $expected Ids, classes and types, or '*' when the selector can't be read.
	 */
	#[\PHPUnit\Framework\Attributes\DataProvider( 'specificity_cases' )]
	public function test_get_specificity( $selector, $expected ) {
		$this->assertSame( $expected, FrmCssSelectorHelper::get_specificity( $selector ), 'Wrong specificity for ' . $selector . '.' );
	}

	/**
	 * @return array<string, array{string, string}>
	 */
	public static function specificity_cases() {
		return array(
			'classes'                      => array( '.a .b', '0,2,0' ),
			'id and class'                 => array( '#x .a', '1,1,0' ),
			'types'                        => array( 'div p', '0,0,2' ),
			'universal selector'           => array( '*', '0,0,0' ),
			'attribute'                    => array( 'input[type="text"]', '0,1,1' ),
			'pseudo-class'                 => array( 'a:hover', '0,1,1' ),
			'lang pseudo-class'            => array( 'a:lang(en)', '0,1,1' ),
			'pseudo-element'               => array( 'p::before', '0,0,2' ),
			'legacy pseudo-element'        => array( 'p:before', '0,0,2' ),
			'where counts nothing'         => array( ':where(#x .a) .b', '0,1,0' ),
			'is counts its most specific'  => array( ':is(#x, .a) p', '1,0,1' ),
			'not counts its most specific' => array( 'p:not(.a, #b)', '1,0,1' ),
			'has counts its argument'      => array( 'div:has(> img)', '0,0,2' ),
			'nested functional classes'    => array( ':is(.a :not(#b)) p', '1,1,1' ),
			'nth-child'                    => array( 'li:nth-child(odd)', '0,1,1' ),
			'nth-child of S'               => array( 'li:nth-child(2n+1 of .item, #main)', '1,1,1' ),
			'nth-last-child of S'          => array( 'li:nth-last-child(1 of .x)', '0,2,1' ),
			'style class placeholder'      => array( FrmStyleCssMerger::PLACEHOLDER . ' .p', '0,2,0' ),
			'unknown functional pseudo'    => array( ':host(.a) .b', '*' ),
			'unclosed parenthesis'         => array( ':is(.a .b', '*' ),
		);
	}

	/**
	 * @dataProvider property_family_cases
	 *
	 * @param string $property The property name.
	 * @param string $expected The property family.
	 */
	#[\PHPUnit\Framework\Attributes\DataProvider( 'property_family_cases' )]
	public function test_get_property_family( $property, $expected ) {
		$this->assertSame( $expected, FrmCssSelectorHelper::get_property_family( $property ), 'Wrong family for ' . $property . '.' );
	}

	/**
	 * @return array<string, array{string, string}>
	 */
	public static function property_family_cases() {
		return array(
			'longhand'                => array( 'margin-top', 'margin' ),
			'shorthand'               => array( 'border', 'border' ),
			'vendor prefix'           => array( '-webkit-border-radius', 'border' ),
			'case and whitespace'     => array( ' Border-Color ', 'border' ),
			'font shorthand alias'    => array( 'line-height', 'font' ),
			'gap alias'               => array( 'column-gap', 'gap' ),
			'old gap alias'           => array( 'grid-row-gap', 'gap' ),
			'columns alias'           => array( 'column-count', 'columns' ),
			'inset alias'             => array( 'left', 'inset' ),
			'size alias'              => array( 'height', 'size' ),
			'overflow alias'          => array( 'word-wrap', 'overflow' ),
			'white-space alias'       => array( 'text-wrap-mode', 'white' ),
			'place alias for align'   => array( 'align-items', 'place' ),
			'place alias for justify' => array( 'justify-self', 'place' ),
			'break alias'             => array( 'page-break-before', 'break' ),
			'custom property'         => array( '--Frm-Color', '--frm-color' ),
		);
	}

	public function test_split_selector_list() {
		$this->assertSame( array( '.a', '.b' ), FrmCssSelectorHelper::split_selector_list( '.a, .b' ), 'A selector list should be split on its commas.' );
		$this->assertSame(
			array( ':is(.a,.b) .c', '[data-x="a,b"]', '.d' ),
			FrmCssSelectorHelper::split_selector_list( ':is(.a,.b) .c, [data-x="a,b"], .d' ),
			'Commas inside parentheses, brackets or quotes should not split the list.'
		);
		$this->assertSame(
			array( "[title='x,)'] .d", '.e' ),
			FrmCssSelectorHelper::split_selector_list( "[title='x,)'] .d, .e" ),
			'A parenthesis inside quotes should not change the nesting depth.'
		);
		$this->assertSame(
			array( '[title="x\\"y]"]', '.b', '[title="x\\"y,z"] .d', '.e' ),
			FrmCssSelectorHelper::split_selector_list( '[title="x\\"y]"], .b, [title="x\\"y,z"] .d, .e' ),
			'An escaped quote should not end the quoted value.'
		);
		$this->assertSame(
			array( '.foo\\( .bar', '.other', '.w-\\[10px\\]' ),
			FrmCssSelectorHelper::split_selector_list( '.foo\\( .bar, .other, .w-\\[10px\\]' ),
			'An escaped parenthesis or bracket outside quotes should not change the nesting depth.'
		);
		$this->assertSame(
			array( FrmStyleCssMerger::PLACEHOLDER . ' .a', FrmStyleCssMerger::PLACEHOLDER . ' .b' ),
			FrmCssSelectorHelper::split_selector_list( FrmStyleCssMerger::PLACEHOLDER . ' .a, ' . FrmStyleCssMerger::PLACEHOLDER . ' .b' ),
			'The style class placeholder should not be trimmed.'
		);
	}

	public function test_split_declarations() {
		$this->assertSame(
			array( 'color:red', 'background:url("a;b.png")', "content:';'", 'margin:calc(1px + 2px)' ),
			FrmCssSelectorHelper::split_declarations( "color:red;background:url(\"a;b.png\");content:';';margin:calc(1px + 2px)" ),
			'Semicolons inside quotes or parentheses should not split declarations.'
		);
		$this->assertSame(
			array( 'background:url(a;b.png)', '' ),
			FrmCssSelectorHelper::split_declarations( 'background:url(a;b.png);' ),
			'A semicolon in an unquoted url() should not split, and a trailing semicolon leaves an empty last part.'
		);
	}
}
