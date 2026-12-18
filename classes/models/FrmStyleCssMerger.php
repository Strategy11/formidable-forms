<?php
if ( ! defined( 'ABSPATH' ) ) {
	die( 'You are not allowed to call this page directly.' );
}

/**
 * Combines the per style CSS blocks in the generated stylesheet.
 *
 * Every style is printed from the same template, so most of its rules only differ from
 * another style's rules by the style class. Rules with identical declarations are printed
 * once with :is() listing the style classes, which keeps the specificity of a single class.
 * Only the stylesheet sent to browsers is merged. Other output, like the CSS the PDF add-on
 * renders, which does not support :is(), is printed unchanged.
 *
 * Each style keeps the original order of its own rules, so the cascade inside a style does not
 * change. A rule that is not scoped to its style, like `.frm_form_submit_style` or a style's
 * custom CSS such as `.frm_forms .frm_primary_label`, can apply to forms with any style, so no
 * later rule that could compete with it in the cascade (same specificity and importance, and a
 * related property) is moved ahead of it. Only the last copy of a rule that is printed more than
 * once is kept. When a style's CSS has a rule for another style's class, none of that other
 * style's rules are combined, so they keep their order with that rule.
 *
 * @since 7.2
 */
class FrmStyleCssMerger {

	/**
	 * Stands in for the style class while rules from different styles are compared.
	 *
	 * @var string
	 */
	const PLACEHOLDER = "\x00";

	/**
	 * Separates an at-rule prelude from the marker that keeps the block apart from other blocks.
	 *
	 * @var string
	 */
	const BLOCK_MARKER = "\x06";

	/**
	 * The CSS printed for each style, in output order.
	 *
	 * @var array<array{class: string, css: string}>
	 */
	private $blocks = array();

	/**
	 * @var bool
	 */
	private $enabled;

	/**
	 * @since 7.2
	 *
	 * @param bool $enabled False to print every style's CSS unchanged, like for output that is not sent to a browser.
	 */
	public function __construct( $enabled = true ) {
		$this->enabled = $enabled;
	}

	/**
	 * @since 7.2
	 *
	 * @param string $style_class The style class without the leading dot, like frm_style_formidable-style.
	 * @param string $css         The CSS printed for this style.
	 *
	 * @return void
	 */
	public function add_style( $style_class, $css ) {
		$this->blocks[] = array(
			'class' => $style_class,
			'css'   => $css,
		);
	}

	/**
	 * @since 7.2
	 *
	 * @return string
	 */
	public function get_css() {
		$original = implode( "\n", wp_list_pluck( $this->blocks, 'css' ) );

		/**
		 * Allows the per style rules in the generated stylesheet to be printed unmerged.
		 *
		 * @since 7.2
		 *
		 * @param bool $merge True to combine rules with identical declarations.
		 */
		if ( ! $this->enabled || count( $this->blocks ) < 2 || ! apply_filters( 'frm_merge_style_css', true ) ) {
			return $original;
		}

		$parsed   = array();
		$isolated = array();
		$classes  = wp_list_pluck( $this->blocks, 'class' );
		$pattern  = '/\.(' . implode( '|', array_map( array( self::class, 'quote_class' ), $classes ) ) . ')(?![\w-])/';

		foreach ( $this->blocks as $index => $block ) {
			$rules = self::parse_rules( $block['css'], $index );

			if ( false === $rules ) {
				return $original;
			}

			foreach ( $rules as $rule_index => $rule ) {
				preg_match_all( $pattern, $rule['selector'], $matches );
				$foreign = array_diff( $matches[1], array( $block['class'] ) );

				if ( ! $foreign ) {
					continue;
				}

				// A rule for another style has to keep its order with that style's rules.
				$rules[ $rule_index ]['mergeable'] = false;
				$isolated                         += array_fill_keys( $foreign, true );
			}

			$parsed[ $index ] = $rules;
		}//end foreach

		$sequences = array();

		foreach ( $this->blocks as $index => $block ) {
			$sequences[] = self::key_rules( $parsed[ $index ], $block['class'], $index, ! isset( $isolated[ $block['class'] ] ) );
		}

		FrmCssSelectorHelper::remove_overridden_rules( $sequences );

		$order = self::merge_order( $sequences );

		return self::build_css( $order, $sequences, $classes );
	}

	/**
	 * @since 7.2
	 *
	 * @param string $style_class
	 *
	 * @return string
	 */
	private static function quote_class( $style_class ) {
		return preg_quote( $style_class, '/' );
	}

	/**
	 * Splits CSS into rules, each with the at-rule blocks it is nested in.
	 *
	 * @since 7.2
	 *
	 * @param string $css
	 * @param int    $block_index The position of the style in the output.
	 *
	 * @return array|false False when the CSS uses syntax this parser does not handle.
	 */
	private static function parse_rules( $css, $block_index ) {
		$css = preg_replace( '/\/\*.*?\*\//s', '', $css );

		// A brace inside a quoted string would be read as a block boundary.
		preg_match_all( '/"[^"]*"|\'[^\']*\'/', $css, $strings );

		foreach ( $strings[0] as $string ) {
			if ( strpbrk( $string, '{}' ) ) {
				return false;
			}
		}

		$rules     = array();
		$context   = array();
		$offset    = 0;
		$at_blocks = 0;

		while ( true ) {
			$close = strpos( $css, '}', $offset );

			if ( false === $close ) {
				break;
			}

			$open = strpos( $css, '{', $offset );

			if ( false === $open || $open > $close ) {
				// The end of an at-rule block.
				if ( ! $context || '' !== trim( substr( $css, $offset, $close - $offset ) ) ) {
					return false;
				}

				array_pop( $context );
				$offset = $close + 1;
				continue;
			}

			$prelude = self::clean_whitespace( substr( $css, $offset, $open - $offset ) );

			if ( '' === $prelude || str_contains( $prelude, ';' ) ) {
				return false;
			}

			$next_open = strpos( $css, '{', $open + 1 );

			if ( '@' === $prelude[0] && false !== $next_open && $next_open < $close ) {
				// An at-rule like @media that holds rules.
				if ( preg_match( '/^@layer\b/i', $prelude ) ) {
					// The first @layer block with a name sets the order of that layer, and merging can
					// move one style's block ahead of another style's block for a different layer.
					return false;
				}

				if ( preg_match( '/^@(-[a-z]+-)?keyframes\b/i', $prelude ) ) {
					// A later @keyframes block with the same name replaces an earlier one instead of
					// adding to it, so each block is kept apart from other blocks with the same prelude.
					$prelude .= self::BLOCK_MARKER . $block_index . '-' . $at_blocks;
				}

				$context[] = $prelude;
				$offset    = $open + 1;
				++$at_blocks;
				continue;
			}

			$rules[] = array(
				'context'   => $context,
				'selector'  => $prelude,
				'body'      => self::clean_whitespace( substr( $css, $open + 1, $close - $open - 1 ) ),
				'mergeable' => true,
			);
			$offset  = $close + 1;
		}//end while

		if ( $context || '' !== trim( substr( $css, $offset ) ) ) {
			return false;
		}

		return $rules;
	}

	/**
	 * Removes the same whitespace FrmStyleCssCache::compile() removes from the saved file.
	 *
	 * @since 7.2
	 *
	 * @param string $text
	 *
	 * @return string
	 */
	private static function clean_whitespace( $text ) {
		return trim( str_replace( array( "\r\n", "\r", "\n", "\t", '    ' ), '', $text ) );
	}

	/**
	 * Gives each rule a key that matches the same template rule in other styles.
	 *
	 * @since 7.2
	 *
	 * @param array  $rules
	 * @param string $style_class
	 * @param int    $block_index The position of the style in the output.
	 * @param bool   $mergeable   False when another style's CSS has rules for this style, so its rules keep their order with those.
	 *
	 * @return array<string, mixed> Rules keyed in their original order.
	 */
	private static function key_rules( $rules, $style_class, $block_index, $mergeable ) {
		$pattern     = '/\.' . preg_quote( $style_class, '/' ) . '(?![\w-])/';
		$keyed       = array();
		$occurrences = array();

		foreach ( self::split_mixed_selector_lists( $rules, $pattern ) as $rule ) {
			$selector = preg_replace( $pattern, self::PLACEHOLDER, $rule['selector'] );
			// A style class inside a quoted attribute value is text to match, not the style class.
			// One inside :not() would change meaning, since :not(:is(.a,.b)) excludes both classes.
			$scoped = $mergeable && $rule['mergeable'] && str_contains( $selector, self::PLACEHOLDER )
			&& ! self::has_quoted_match( $rule['selector'], $pattern ) && ! self::negates_placeholder( $selector );
			$key    = implode( "\x01", $rule['context'] ) . "\x02" . $selector;

			if ( ! $scoped ) {
				// Only rules scoped to the style are combined with other styles.
				$key .= "\x04" . $block_index;
			}

			$occurrences[ $key ] = isset( $occurrences[ $key ] ) ? $occurrences[ $key ] + 1 : 0;
			$key                .= "\x03" . $occurrences[ $key ];

			$rule['selector'] = $selector;
			$rule['class']    = $style_class;
			$rule['scoped']   = $scoped;
			$keyed[ $key ]    = $rule;
		}//end foreach

		return $keyed;
	}

	/**
	 * @since 7.2
	 *
	 * @param string $selector The original selector.
	 * @param string $pattern  Matches the style class.
	 *
	 * @return bool True when the style class appears inside a quoted attribute value, like [data-k=".frm_style_x"].
	 */
	private static function has_quoted_match( $selector, $pattern ) {
		if ( ! strpbrk( $selector, '"\'' ) ) {
			return false;
		}

		preg_match_all( '/"[^"]*"|\'[^\']*\'/', $selector, $strings );

		foreach ( $strings[0] as $string ) {
			if ( preg_match( $pattern, $string ) ) {
				return true;
			}
		}

		return false;
	}

	/**
	 * @since 7.2
	 *
	 * @param string $selector A selector with the placeholder standing in for the style class.
	 *
	 * @return bool True when the placeholder is inside a :not() argument.
	 */
	private static function negates_placeholder( $selector ) {
		$offset = 0;

		while ( false !== ( $start = stripos( $selector, ':not(', $offset ) ) ) {
			$depth  = 0;
			$length = strlen( $selector );

			for ( $i = $start + 4; $i < $length; $i++ ) {
				if ( '(' === $selector[ $i ] ) {
					++$depth;
				} elseif ( ')' === $selector[ $i ] && 0 === --$depth ) {
					break;
				}
			}

			if ( str_contains( substr( $selector, $start, $i - $start ), self::PLACEHOLDER ) ) {
				return true;
			}

			$offset = $start + 5;
		}

		return false;
	}

	/**
	 * Splits a selector list that mixes selectors for the style with selectors for every form,
	 * like `.frm_style_x input[type=submit], .frm_form_submit_style`, into two rules with the same
	 * declarations. Only the first half can be combined with other styles. The second half stays
	 * with its own style, so the style printed last still sets its values, as it did before.
	 *
	 * @since 7.2
	 *
	 * @param array  $rules   Parsed rules.
	 * @param string $pattern Matches the style class.
	 *
	 * @return array
	 */
	private static function split_mixed_selector_lists( $rules, $pattern ) {
		$split = array();

		foreach ( $rules as $rule ) {
			$parts = FrmCssSelectorHelper::split_selector_list( $rule['selector'] );

			if ( count( $parts ) < 2 ) {
				$split[] = $rule;
				continue;
			}

			$scoped   = array();
			$unscoped = array();

			foreach ( $parts as $part ) {
				if ( preg_match( $pattern, $part ) ) {
					$scoped[] = $part;
				} else {
					$unscoped[] = $part;
				}
			}

			if ( ! $scoped || ! $unscoped ) {
				$split[] = $rule;
				continue;
			}

			$split[] = array_merge( $rule, array( 'selector' => implode( ',', $scoped ) ) );
			$split[] = array_merge( $rule, array( 'selector' => implode( ',', $unscoped ) ) );
		}//end foreach

		return $split;
	}

	/**
	 * Builds one rule order that keeps the original order of every style's rules.
	 *
	 * Each style is lined up with the order built from the styles before it. A rule that
	 * would have to move to share a position is renamed so it stays with its own style.
	 * No rule is placed ahead of an earlier rule that is not scoped to its own style, like
	 * custom CSS or `.frm_form_submit_style`, when the two could compete in the cascade.
	 * A rule that is not scoped to its own style is also never placed ahead of a rule from
	 * an earlier style that it could compete with, since it applies to that style's forms too.
	 *
	 * @since 7.2
	 *
	 * @param array<int, array<string, array>> $sequences Rules keyed by rule key, in order. Renamed keys are updated.
	 *
	 * @return array<string>
	 */
	private static function merge_order( &$sequences ) {
		/**
		 * @var array<int, string> $order
		 */
		$order = array();
		// Rules not scoped to their style printed so far, grouped by the properties they set.
		$unscoped_rules = array();
		// Every rule from the styles before the current one, grouped like the unscoped rules.
		$earlier_rules = array();

		foreach ( $sequences as $index => $rules ) {
			$positions = array_flip( $order );
			$rules     = self::rekey_behind_barriers( $rules, $positions, $unscoped_rules );
			$keep      = self::longest_increasing( self::get_shared_positions( $rules, $positions, $unscoped_rules ) );
			$cursor    = -1;
			$renamed   = array();

			foreach ( $rules as $key => $rule ) {
				$barrier = self::get_barrier( $rule, $positions, $unscoped_rules );

				if ( isset( $keep[ $key ] ) && $positions[ $key ] > max( $cursor, $barrier ) ) {
					$cursor          = $positions[ $key ];
					$renamed[ $key ] = $rule;
					continue;
				}

				if ( isset( $positions[ $key ] ) ) {
					$key .= "\x05" . $index;
				}

				if ( ! $rule['scoped'] ) {
					$barrier = max( $barrier, self::get_barrier( $rule, $positions, $earlier_rules ) );
				}

				$cursor = max( $cursor, $barrier );

				array_splice( $order, $cursor + 1, 0, array( $key ) );
				$positions = array_flip( $order );
				++$cursor;
				$renamed[ $key ] = $rule;

				if ( ! $rule['scoped'] ) {
					self::add_unscoped_rule( $unscoped_rules, $key, $rule );
				}
			}//end foreach

			$sequences[ $index ] = $renamed;

			foreach ( $renamed as $key => $rule ) {
				self::add_unscoped_rule( $earlier_rules, $key, $rule );
			}
		}//end foreach

		return $order;
	}

	/**
	 * Gives a rule that is already printed before its barrier a key of its own after it. The styles
	 * printed after the same barrier get the same key, so they can still be combined with each other.
	 *
	 * @since 7.2
	 *
	 * @param array<string, array>                                                        $rules          Rules keyed by rule key, in order.
	 * @param array<string, int>                                                          $positions      Positions in the order built so far, keyed by rule key.
	 * @param array<string, array<int, array{key: string, specificities: array<string>}>> $unscoped_rules Unscoped rules printed so far.
	 *
	 * @return array<string, array>
	 */
	private static function rekey_behind_barriers( $rules, $positions, $unscoped_rules ) {
		if ( ! $unscoped_rules ) {
			return $rules;
		}

		$rekeyed = array();

		foreach ( $rules as $key => $rule ) {
			$barrier = self::get_barrier( $rule, $positions, $unscoped_rules );

			if ( isset( $positions[ $key ] ) && $positions[ $key ] <= $barrier ) {
				$key .= "\x09" . $barrier;
			}

			$rekeyed[ $key ] = $rule;
		}

		return $rekeyed;
	}

	/**
	 * @since 7.2
	 *
	 * @param array<string, array>                                                        $rules          Rules keyed by rule key, in order.
	 * @param array<string, int>                                                          $positions      Positions in the order built so far, keyed by rule key.
	 * @param array<string, array<int, array{key: string, specificities: array<string>}>> $unscoped_rules Unscoped rules printed so far.
	 *
	 * @return array<string, int> Positions of the scoped rules that can share a place after their barrier.
	 */
	private static function get_shared_positions( $rules, $positions, $unscoped_rules ) {
		$shared = array();

		foreach ( $rules as $key => $rule ) {
			if ( $rule['scoped'] && isset( $positions[ $key ] ) && $positions[ $key ] > self::get_barrier( $rule, $positions, $unscoped_rules ) ) {
				$shared[ $key ] = $positions[ $key ];
			}
		}

		return $shared;
	}

	/**
	 * Finds the last earlier rule, not scoped to its style, that a rule could compete with.
	 *
	 * Two rules only depend on their order when they can match the same element, set the same
	 * property, and have the same specificity and importance. Otherwise the cascade picks the same
	 * winner in any order, so the rule can still be combined with rules printed before it.
	 *
	 * @since 7.2
	 *
	 * @param array                                                                       $rule           The rule being placed.
	 * @param array<string, int>                                                          $positions      Positions in the order built so far, keyed by rule key.
	 * @param array<string, array<int, array{key: string, specificities: array<string>}>> $unscoped_rules Unscoped rules printed so far, grouped by property and importance.
	 *
	 * @return int The position of that rule, or -1.
	 */
	private static function get_barrier( $rule, $positions, $unscoped_rules ) {
		if ( ! $unscoped_rules ) {
			return -1;
		}

		$signature = self::get_signature( $rule );
		$barrier   = -1;

		foreach ( array_keys( $signature['properties'] ) as $group ) {
			list( $property, $important ) = explode( '|', $group );

			$candidates = 'all' === $property ? self::flatten_unscoped_rules( $unscoped_rules, $important ) : array_merge(
				$unscoped_rules[ $group ] ?? array(),
				$unscoped_rules[ 'all|' . $important ] ?? array()
			);

			foreach ( $candidates as $earlier ) {
				if ( $positions[ $earlier['key'] ] > $barrier && self::specificities_overlap( $signature['specificities'], $earlier['specificities'] ) ) {
					$barrier = $positions[ $earlier['key'] ];
				}
			}
		}

		return $barrier;
	}

	/**
	 * @since 7.2
	 *
	 * @param array<string, array<int, array{key: string, specificities: array<string>}>> $unscoped_rules Unscoped rules grouped by property and importance.
	 * @param string                                                                      $important      '1' for !important declarations, '0' for normal ones.
	 *
	 * @return array
	 */
	private static function flatten_unscoped_rules( $unscoped_rules, $important ) {
		$flat = array();

		foreach ( $unscoped_rules as $group => $rules ) {
			if ( str_ends_with( $group, '|' . $important ) ) {
				$flat = array_merge( $flat, $rules );
			}
		}

		return $flat;
	}

	/**
	 * @since 7.2
	 *
	 * @param array<string, array<int, array{key: string, specificities: array<string>}>> $unscoped_rules Rules grouped by property and importance. Updated.
	 * @param string                                                                      $key            The rule's key in the order.
	 * @param array                                                                       $rule           The rule to add.
	 *
	 * @return void
	 */
	private static function add_unscoped_rule( &$unscoped_rules, $key, $rule ) {
		$signature = self::get_signature( $rule );

		foreach ( array_keys( $signature['properties'] ) as $group ) {
			$unscoped_rules[ $group ][] = array(
				'key'           => $key,
				'specificities' => $signature['specificities'],
			);
		}
	}

	/**
	 * @since 7.2
	 *
	 * @param array<string> $first
	 * @param array<string> $second
	 *
	 * @return bool True when the two selector lists could have the same specificity.
	 */
	private static function specificities_overlap( $first, $second ) {
		if ( in_array( '*', $first, true ) || in_array( '*', $second, true ) ) {
			return true;
		}

		return (bool) array_intersect( $first, $second );
	}

	/**
	 * The specificities of a rule's selectors, and the property families it sets.
	 *
	 * @since 7.2
	 *
	 * @param array $rule A parsed rule with selector and body.
	 *
	 * @return array{specificities: array<string>, properties: array<string, true>} Properties are keyed by family and importance, like "margin|0".
	 */
	private static function get_signature( $rule ) {
		/**
		 * @var array<string, array{specificities: array<string>, properties: array<string, true>}> $cache
		 */
		static $cache = array();

		$cache_key = $rule['selector'] . '{' . $rule['body'];

		if ( isset( $cache[ $cache_key ] ) ) {
			return $cache[ $cache_key ];
		}

		$specificities = array();

		foreach ( FrmCssSelectorHelper::split_selector_list( $rule['selector'] ) as $selector ) {
			$specificities[] = FrmCssSelectorHelper::get_specificity( $selector );
		}

		$properties = array();

		foreach ( FrmCssSelectorHelper::split_declarations( $rule['body'] ) as $declaration ) {
			$colon = strpos( $declaration, ':' );

			if ( false === $colon ) {
				continue;
			}

			$important = false !== stripos( $declaration, '!important' ) ? '1' : '0';
			$properties[ FrmCssSelectorHelper::get_property_family( substr( $declaration, 0, $colon ) ) . '|' . $important ] = true;
		}

		$cache[ $cache_key ] = array(
			'specificities' => array_values( array_unique( $specificities ) ),
			'properties'    => $properties,
		);

		return $cache[ $cache_key ];
	}

	/**
	 * Finds the longest run of keys whose positions go up, in their given order.
	 *
	 * @since 7.2
	 *
	 * @param array<string, int> $positions Positions keyed by rule key.
	 *
	 * @return array<string, true>
	 */
	private static function longest_increasing( $positions ) {
		$keys     = array_keys( $positions );
		$values   = array_values( $positions );
		$tails    = array();
		$previous = array();

		foreach ( $values as $i => $value ) {
			$low  = 0;
			$high = count( $tails );

			while ( $low < $high ) {
				$middle = intdiv( $low + $high, 2 );

				if ( $values[ $tails[ $middle ] ] < $value ) {
					$low = $middle + 1;
				} else {
					$high = $middle;
				}
			}

			$previous[ $i ] = $low > 0 ? $tails[ $low - 1 ] : -1;
			$tails[ $low ]  = $i;
		}

		$keep = array();
		$i    = $tails ? end( $tails ) : -1;

		while ( $i >= 0 ) {
			$keep[ $keys[ $i ] ] = true;
			$i                   = $previous[ $i ];
		}

		return $keep;
	}

	/**
	 * @since 7.2
	 *
	 * @param array<string>                    $order
	 * @param array<int, array<string, array>> $sequences
	 * @param array<string>                    $all_classes Every style class in the stylesheet, without the leading dot.
	 *
	 * @return string
	 */
	private static function build_css( $order, $sequences, $all_classes ) {
		$entries = array();

		foreach ( $order as $key ) {
			$groups = array();

			foreach ( $sequences as $rules ) {
				if ( ! isset( $rules[ $key ] ) ) {
					continue;
				}

				$rule = $rules[ $key ];

				if ( ! isset( $groups[ $rule['body'] ] ) ) {
					$groups[ $rule['body'] ]            = $rule;
					$groups[ $rule['body'] ]['classes'] = array();
				}

				$groups[ $rule['body'] ]['classes'][] = '.' . $rule['class'];
			}

			if ( count( $groups ) > 1 && self::PLACEHOLDER . '.with_frm_style' === reset( $groups )['selector'] ) {
				$groups = self::share_variable_declarations( $groups );
			}

			foreach ( $groups as $group ) {
				$selector  = self::class_selector( $group['selector'], $group['classes'], $all_classes );
				$entries[] = array(
					'context' => $group['context'],
					'rule'    => $selector . '{' . $group['body'] . '}',
				);
			}
		}//end foreach

		return self::entries_to_css( $entries );
	}

	/**
	 * Factor declarations common to consecutive named-style blocks at the same cascade position.
	 * Small batches bound the selector list and keep local similarities between styles.
	 *
	 * @param array $groups Groups with the same selector template and at-rule context.
	 * @return array
	 */
	private static function share_variable_declarations( $groups ) {
		$result = array();
		foreach ( array_chunk( $groups, 4 ) as $batch ) {
			array_push( $result, ...self::compact_variable_batch( $batch ) );
		}

		return $result;
	}

	/**
	 * @param array $batch Consecutive style groups.
	 * @return array
	 */
	private static function compact_variable_batch( $batch ) {
		if ( count( $batch ) < 2 ) {
			return $batch;
		}

		$variables = array();
		$selectors = array();
		foreach ( $batch as $group ) {
			if ( 1 !== count( $group['classes'] ) || ! preg_match( '/^\.[a-zA-Z_][\w-]*$/D', $group['classes'][0] ) ) {
				return $batch;
			}

			$values = self::get_variable_declarations( $group['body'] );
			if ( ! $values ) {
				return $batch;
			}

			$variables[] = $values;
			$selectors[] = $group['classes'][0] . '.with_frm_style';
		}

		$common = array_intersect_assoc( ...$variables );
		if ( ! $common ) {
			return $batch;
		}

		$shared             = $batch[0];
		$shared['selector'] = implode( ',', $selectors );
		$shared['body']     = implode( '', $common );
		$result             = array( $shared );
		$saved              = ( count( $batch ) - 1 ) * strlen( $shared['body'] ) - strlen( $shared['selector'] ) - 3;

		foreach ( $batch as $index => $group ) {
			$group['body'] = implode( '', array_diff_key( $variables[ $index ], $common ) );
			if ( '' === $group['body'] ) {
				$saved += strlen( $selectors[ $index ] ) + 3;
			} else {
				$result[] = $group;
			}
		}

		return $saved > 0 ? $result : $batch;
	}

	/**
	 * Preserve the serialized value, including priority and significant whitespace.
	 * Repeated names, escapes and mixed declaration blocks retain their original CSS.
	 *
	 * @param string $body CSS declarations.
	 * @return array<string,string>
	 */
	private static function get_variable_declarations( $body ) {
		if ( ! str_starts_with( $body, '--' ) || ! str_ends_with( $body, ';' ) || str_contains( $body, '\\' ) ) {
			return array();
		}

		$variables    = array();
		$declarations = FrmCssSelectorHelper::split_declarations( $body );
		if ( '' !== array_pop( $declarations ) ) {
			return array();
		}

		foreach ( $declarations as $declaration ) {
			if ( ! preg_match( '/^(--[a-zA-Z0-9_-]+):/', $declaration, $match ) || isset( $variables[ $match[1] ] ) ) {
				return array();
			}

			$variables[ $match[1] ] = $declaration . ';';
		}

		return $variables;
	}

	/**
	 * Prints the rules, keeping only the last copy of a rule that is printed more than once.
	 * The last copy sets the same values after anything in between, so the earlier ones have no effect.
	 *
	 * @since 7.2
	 *
	 * @param array<array{context: array<string>, rule: string}> $entries
	 *
	 * @return string
	 */
	private static function entries_to_css( $entries ) {
		$last = array();

		foreach ( $entries as $index => $entry ) {
			$last[ implode( "\x01", $entry['context'] ) . "\x02" . $entry['rule'] ] = $index;
		}

		$css     = '';
		$context = array();

		foreach ( $entries as $index => $entry ) {
			if ( $last[ implode( "\x01", $entry['context'] ) . "\x02" . $entry['rule'] ] !== $index ) {
				continue;
			}

			$css    .= self::switch_context( $context, $entry['context'] );
			$context = $entry['context'];
			$css    .= $entry['rule'] . "\n";
		}

		return $css . self::switch_context( $context, array() );
	}

	/**
	 * Puts the style classes in place of the placeholder. :is() takes the specificity of a
	 * single class, so the merged rule keeps the specificity of each original rule.
	 *
	 * @since 7.2
	 *
	 * @param string        $selector    The selector, with the placeholder standing in for the style class.
	 * @param array<string> $classes     Style classes with the leading dot.
	 * @param array<string> $all_classes Every style class in the stylesheet, without the leading dot.
	 *
	 * @return string
	 */
	private static function class_selector( $selector, $classes, $all_classes ) {
		// Repeated classes in one selector must all refer to the same style.
		if ( count( $classes ) > 1 && substr_count( $selector, self::PLACEHOLDER ) > 1 ) {
			$parts = FrmCssSelectorHelper::split_selector_list( $selector );
			foreach ( $parts as $part ) {
				if ( substr_count( $part, self::PLACEHOLDER ) > 1 ) {
					$selectors = array();

					foreach ( $classes as $class ) {
						$selectors[] = str_replace( self::PLACEHOLDER, $class, $selector );
					}

					return implode( ',', $selectors );
				}
			}

			$selector = self::group_field_selectors( $parts, $selector );
		}

		if ( 1 === count( $classes ) ) {
			return str_replace( self::PLACEHOLDER, reset( $classes ), $selector );
		}

		$replacement = ':is(' . implode( ',', $classes ) . ')';
		$any_style   = FrmCssSelectorHelper::any_style_selector( $selector, $classes, $all_classes );
		$replacement = null !== $any_style && strlen( $any_style ) < strlen( $replacement ) ? $any_style : $replacement;

		return str_replace( self::PLACEHOLDER, $replacement, $selector );
	}

	/**
	 * Share a styled ancestor across field selectors that differ by one type or class.
	 * Each alternative contributes the same specificity. Keep the descendant combinator
	 * outside :is() so a field cannot match through an ancestor outside the form.
	 *
	 * @param array<string> $parts Top-level selectors containing the style placeholder.
	 * @param string        $selector Original selector list.
	 * @return string
	 */
	private static function group_field_selectors( $parts, $selector ) {
		$original_count = count( $parts );
		$groups         = array();
		// Limit the ancestor to a style wrapper and ordinary class selectors used by the field templates.
		$ancestor = '^(\x00\.with_frm_style(?:\.frm_inline_form)?(?: (?:> )?(?:\.[\w-]+)+(?::not\(\.[\w-]+\))?)* )';
		$pattern  = '~' . $ancestor . '(?|(button|input|select|textarea)((?::not\(:focus\))?)|(\.[a-zA-Z_][\w-]*)( iframe))$~D';

		// The type selector and any interaction state stay outside the equal-specificity attribute alternatives.
		$input_type = '~' . $ancestor . 'input(\[type=[a-z]+\])((?::(?:focus|hover|active))?)$~D';

		// Group interaction states only on the same button target and within the original declaration block.
		$button_state = '~^(\x00\.with_frm_style (?:\.frm-edit-page-btn|input\[type=submit\]|\.frm_submit (?:input\[type=button\]|button)'
		. '|\.frm_loading_prev \.frm_prev_page|\.frm_loading_form \.frm_button_submit))(:hover|:active|:focus)$~D';

		foreach ( $parts as $index => $part ) {
			if ( preg_match( $input_type, $part, $matches ) ) {
				$matches[1] .= 'input';
			} elseif ( ! preg_match( $pattern, $part, $matches ) && ! preg_match( $button_state, $part, $matches ) ) {
				continue;
			}

			$template                      = $matches[1] . '%s' . ( $matches[3] ?? '' );
			$groups[ $template ][ $index ] = $matches[2];
		}

		foreach ( $groups as $template => $choices ) {
			if ( count( $choices ) < 2 ) {
				continue;
			}

			$first           = key( $choices );
			$parts[ $first ] = sprintf( $template, ':is(' . implode( ',', $choices ) . ')' );
			unset( $choices[ $first ] );
			$parts = array_diff_key( $parts, $choices );
		}

		return count( $parts ) === $original_count ? $selector : implode( ',', $parts );
	}

	/**
	 * Closes and opens at-rule blocks to move from one rule's nesting to the next one's.
	 *
	 * @since 7.2
	 *
	 * @param array<string> $from
	 * @param array<string> $to
	 *
	 * @return string
	 */
	private static function switch_context( $from, $to ) {
		$shared = 0;

		while ( isset( $from[ $shared ], $to[ $shared ] ) && $from[ $shared ] === $to[ $shared ] ) {
			++$shared;
		}

		$css = str_repeat( "}\n", count( $from ) - $shared );

		foreach ( array_slice( $to, $shared ) as $prelude ) {
			$css .= explode( self::BLOCK_MARKER, $prelude )[0] . '{';
		}

		return $css;
	}
}
