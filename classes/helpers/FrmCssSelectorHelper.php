<?php
if ( ! defined( 'ABSPATH' ) ) {
	die( 'You are not allowed to call this page directly.' );
}

/**
 * Reads CSS selectors and declarations for FrmStyleCssMerger.
 *
 * A NUL byte (FrmStyleCssMerger::PLACEHOLDER) can stand in for a style class in the selectors
 * passed here. It is counted as a class.
 *
 * @since 7.2
 */
class FrmCssSelectorHelper {

	/**
	 * Characters to trim from selectors. trim()'s default list also has the NUL byte used as the placeholder.
	 *
	 * @var string
	 */
	const WHITESPACE = " \t\n\r\v\f";

	/**
	 * Splits a selector list on the commas between selectors, leaving commas inside
	 * parentheses or brackets, like :is(.a,.b) or [data-x="a,b"], alone.
	 *
	 * @since 7.2
	 *
	 * @param string $selector
	 *
	 * @return array<string>
	 */
	public static function split_selector_list( $selector ) {
		$parts   = array();
		$depth   = 0;
		$quote   = '';
		$current = '';
		$length  = strlen( $selector );

		for ( $i = 0; $i < $length; $i++ ) {
			$char = $selector[ $i ];

			if ( '\\' === $char && $i + 1 < $length ) {
				// An escaped character, like \" in a value or \( in a class name, is not a delimiter.
				$char .= $selector[ ++$i ];
			} elseif ( '' !== $quote ) {
				if ( $char === $quote ) {
					$quote = '';
				}
			} elseif ( '"' === $char || "'" === $char ) {
				$quote = $char;
			} elseif ( '(' === $char || '[' === $char ) {
				++$depth;
			} elseif ( ')' === $char || ']' === $char ) {
				--$depth;
			} elseif ( ',' === $char && 0 === $depth ) {
				// Only whitespace: the default characters include the NUL byte that stands in for the style class.
				$parts[] = trim( $current, self::WHITESPACE );
				$current = '';
				continue;
			}

			$current .= $char;
		}//end for

		$parts[] = trim( $current, self::WHITESPACE );

		return $parts;
	}

	/**
	 * Groups properties that affect each other, like border and border-top-color or margin-left and
	 * margin-inline-start, by their first word. Shorthands and aliases that do not share a first word
	 * with the properties they set, like font and line-height or inset and left, get the same family.
	 * Custom properties are compared by their full name.
	 *
	 * @since 7.2
	 *
	 * @param string $property A property name.
	 *
	 * @return string
	 */
	public static function get_property_family( $property ) {
		$property = strtolower( trim( $property ) );

		if ( str_starts_with( $property, '--' ) ) {
			return $property;
		}

		$property = (string) preg_replace( '/^-[a-z]+-/', '', $property );

		$aliases = array(
			'line-height'     => 'font',
			'row-gap'         => 'gap',
			'column-gap'      => 'gap',
			'grid-gap'        => 'gap',
			'grid-row-gap'    => 'gap',
			'grid-column-gap' => 'gap',
			'column-count'    => 'columns',
			'column-width'    => 'columns',
			'top'             => 'inset',
			'right'           => 'inset',
			'bottom'          => 'inset',
			'left'            => 'inset',
			'width'           => 'size',
			'height'          => 'size',
			'inline-size'     => 'size',
			'block-size'      => 'size',
			'word-wrap'       => 'overflow',
			'text-wrap'       => 'white',
			'text-wrap-mode'  => 'white',
			'text-wrap-style' => 'white',
		);

		if ( isset( $aliases[ $property ] ) ) {
			return $aliases[ $property ];
		}

		$family = explode( '-', $property )[0];

		// The place shorthands set align and justify properties. page-break is the old name for break.
		$first_word_aliases = array(
			'align'   => 'place',
			'justify' => 'place',
			'page'    => 'break',
		);

		return $first_word_aliases[ $family ] ?? $family;
	}

	/**
	 * @since 7.2
	 *
	 * @param string $body The declarations of a rule.
	 *
	 * @return array<string>
	 */
	public static function split_declarations( $body ) {
		$declarations = array();
		$depth        = 0;
		$quote        = '';
		$current      = '';
		$length       = strlen( $body );

		for ( $i = 0; $i < $length; $i++ ) {
			$char = $body[ $i ];

			if ( '' !== $quote ) {
				$quote = $char === $quote ? '' : $quote;
			} elseif ( '"' === $char || "'" === $char ) {
				$quote = $char;
			} elseif ( '(' === $char ) {
				++$depth;
			} elseif ( ')' === $char ) {
				--$depth;
			} elseif ( ';' === $char && 0 === $depth ) {
				$declarations[] = $current;
				$current        = '';
				continue;
			}

			$current .= $char;
		}//end for

		$declarations[] = $current;

		return $declarations;
	}

	/**
	 * Describes each declaration by its property and the form of its value, without colors and
	 * numbers. Units and functions are kept. A later declaration with the same form is supported by
	 * the same browsers, so it replaces the earlier one wherever the earlier one would apply.
	 *
	 * @since 7.3
	 *
	 * @param string $body The declarations of a rule.
	 *
	 * @return array<string, int> 1 for !important declarations and 0 for normal ones, keyed by shape.
	 */
	public static function get_declaration_shapes( $body ) {
		$shapes = array();

		foreach ( self::split_declarations( $body ) as $declaration ) {
			$colon = strpos( $declaration, ':' );

			if ( false === $colon ) {
				continue;
			}

			$value     = substr( $declaration, $colon + 1 );
			$important = (int) preg_match( '/!\s*important\s*$/i', $value );
			$value     = preg_replace( '/!\s*important\s*$/i', '', $value );
			$value     = preg_replace( '/#[0-9a-f]{3,8}(?![\w-])|-?\d*\.?\d+/i', '0', $value );
			$shape     = strtolower( trim( substr( $declaration, 0, $colon ) ) ) . ':' . preg_replace( '/\s+/', '', $value );

			$shapes[ $shape ] = max( $shapes[ $shape ] ?? 0, $important );
		}

		return $shapes;
	}

	/**
	 * Removes each rule, not scoped to a style, that a later rule with the same selector overrides
	 * completely. The style template prints global rules like `.frm_form_submit_style` for every
	 * style, and only the last copy takes effect. The earlier copies would keep later style rules
	 * from being combined with the styles printed before them.
	 *
	 * @since 7.3
	 *
	 * @param array<int, array<string, array>> $sequences Rules keyed by rule key, in order. Updated.
	 *
	 * @return void
	 */
	public static function remove_overridden_rules( &$sequences ) {
		// The declarations printed later for each selector, with the highest importance seen for each.
		$later = array();

		for ( $index = count( $sequences ) - 1; $index >= 0; --$index ) {
			foreach ( array_reverse( $sequences[ $index ], true ) as $key => $rule ) {
				// The placeholder stands in for a different class in each style's rules.
				if ( $rule['scoped'] || str_contains( $rule['selector'], FrmStyleCssMerger::PLACEHOLDER ) ) {
					continue;
				}

				$identity     = implode( "\x01", $rule['context'] ) . "\x02" . $rule['selector'];
				$declarations = self::get_declaration_shapes( $rule['body'] );
				$overridden   = isset( $later[ $identity ] );

				foreach ( $declarations as $shape => $important ) {
					if ( ! isset( $later[ $identity ][ $shape ] ) || $later[ $identity ][ $shape ] < $important ) {
						$overridden = false;
						break;
					}
				}

				if ( $overridden ) {
					unset( $sequences[ $index ][ $key ] );
					continue;
				}

				foreach ( $declarations as $shape => $important ) {
					$later[ $identity ][ $shape ] = max( $later[ $identity ][ $shape ] ?? 0, $important );
				}
			}//end foreach
		}//end for
	}

	/**
	 * Matches the style wrapper of any style but the ones left out, like
	 * `[class*=frm_style_]:not(:where(.frm_style_b))`, which is shorter than listing most of the styles.
	 * The attribute counts as one class and :not(:where()) counts nothing, so the specificity is the
	 * same as :is() with the style classes. The `with_frm_style` class has no underscore after
	 * `frm_style`, so a wrapper without a style class still doesn't match.
	 *
	 * @since 7.3
	 *
	 * @param string        $selector    The selector, with the placeholder standing in for the style class.
	 * @param array<string> $classes     Style classes with the leading dot.
	 * @param array<string> $all_classes Every style class in the stylesheet, without the leading dot.
	 *
	 * @return string|null Null when the selector can't use it.
	 */
	public static function any_style_selector( $selector, $classes, $all_classes ) {
		// Only the form wrapper has .with_frm_style, so no other element with a matching class name is selected.
		if ( substr_count( $selector, FrmStyleCssMerger::PLACEHOLDER ) !== preg_match_all( '/\x00\.with_frm_style(?![\w-])/', $selector ) ) {
			return null;
		}

		$left_out = array();

		foreach ( $all_classes as $class ) {
			if ( ! str_starts_with( $class, 'frm_style_' ) ) {
				return null;
			}

			if ( ! in_array( '.' . $class, $classes, true ) ) {
				$left_out[] = '.' . $class;
			}
		}

		return '[class*=frm_style_]' . ( $left_out ? ':not(:where(' . implode( ',', $left_out ) . '))' : '' );
	}

	/**
	 * Works out a selector's specificity as "ids,classes,types".
	 *
	 * :is(), :not() and :has() count their most specific argument, :where() counts nothing, and
	 * :nth-child(An+B of S) counts a class plus S. A selector this can't read returns '*', which is
	 * treated as competing with any rule.
	 *
	 * @since 7.2
	 *
	 * @param string $selector One selector, with the placeholder standing in for the style class.
	 *
	 * @return string
	 */
	public static function get_specificity( $selector ) {
		$counts = self::count_specificity( $selector );
		return null === $counts ? '*' : implode( ',', $counts );
	}

	/**
	 * @since 7.2
	 *
	 * @param string $selector One selector.
	 *
	 * @return array<int>|null Ids, classes and types, or null when the selector can't be read.
	 */
	public static function count_specificity( $selector ) {
		$counts = array( 0, 0, 0 );

		// Functional pseudo-classes first, innermost arguments by recursion.
		while ( preg_match( '/:(is|not|has|where|matches|-[a-z]+-any|nth-child|nth-last-child)\(/i', $selector, $match, PREG_OFFSET_CAPTURE ) ) {
			$start = $match[0][1];
			$open  = $start + strlen( $match[0][0] ) - 1;
			$close = self::find_closing_parenthesis( $selector, $open );

			if ( null === $close ) {
				return null;
			}

			$argument = substr( $selector, $open + 1, $close - $open - 1 );
			$name     = strtolower( $match[1][0] );
			$inner    = array( 0, 0, 0 );

			if ( str_starts_with( $name, 'nth-' ) ) {
				$inner = array( 0, 1, 0 );
				$of    = stripos( $argument, ' of ' );
				$extra = false === $of ? array( 0, 0, 0 ) : self::max_specificity( substr( $argument, $of + 4 ) );

				if ( null === $extra ) {
					return null;
				}

				$inner = array( $inner[0] + $extra[0], $inner[1] + $extra[1], $inner[2] + $extra[2] );
			} elseif ( 'where' !== $name ) {
				$inner = self::max_specificity( $argument );

				if ( null === $inner ) {
					return null;
				}
			}

			$counts   = array( $counts[0] + $inner[0], $counts[1] + $inner[1], $counts[2] + $inner[2] );
			$selector = substr( $selector, 0, $start ) . ' ' . substr( $selector, $close + 1 );
		}//end while

		if ( str_contains( $selector, '(' ) && preg_match( '/:(?!lang\(|dir\()[\w-]+\(/i', $selector ) ) {
			// Another functional pseudo-class, like :host() or ::slotted(), that isn't counted here.
			return null;
		}

		$counts[1] += substr_count( $selector, FrmStyleCssMerger::PLACEHOLDER );
		$selector   = str_replace( FrmStyleCssMerger::PLACEHOLDER, ' ', $selector );
		$counts[1] += (int) preg_match_all( '/\[[^\]]*\]/', $selector );
		$selector   = (string) preg_replace( '/\[[^\]]*\]/', ' ', $selector );
		$counts[2] += (int) preg_match_all( '/::[\w-]+|:(?:before|after|first-line|first-letter)\b/i', $selector );
		$selector   = (string) preg_replace( '/::[\w-]+|:(?:before|after|first-line|first-letter)\b/i', ' ', $selector );
		$counts[0] += (int) preg_match_all( '/#[\w-]+/', $selector );
		$counts[1] += (int) preg_match_all( '/\.[\w-]+|:[\w-]+(?:\([^)]*\))?/', $selector );
		$selector   = (string) preg_replace( '/#[\w-]+|\.[\w-]+|:[\w-]+(?:\([^)]*\))?/', ' ', $selector );
		$counts[2] += (int) preg_match_all( '/(?:^|[\s>+~])[a-z][\w-]*/i', $selector );

		return $counts;
	}

	/**
	 * @since 7.2
	 *
	 * @param string $selector_list A selector list, like the argument of :is().
	 *
	 * @return array<int>|null The highest specificity in the list, or null when one can't be read.
	 */
	public static function max_specificity( $selector_list ) {
		$max = array( 0, 0, 0 );

		foreach ( self::split_selector_list( $selector_list ) as $selector ) {
			$counts = self::count_specificity( $selector );

			if ( null === $counts ) {
				return null;
			}

			if ( $counts > $max ) {
				$max = $counts;
			}
		}

		return $max;
	}

	/**
	 * @since 7.2
	 *
	 * @param string $text
	 * @param int    $open The position of an opening parenthesis.
	 *
	 * @return int|null The position of the parenthesis that closes it.
	 */
	public static function find_closing_parenthesis( $text, $open ) {
		$depth  = 0;
		$length = strlen( $text );

		for ( $i = $open; $i < $length; $i++ ) {
			if ( '(' === $text[ $i ] ) {
				++$depth;
			} elseif ( ')' === $text[ $i ] && 0 === --$depth ) {
				return $i;
			}
		}

		return null;
	}
}
