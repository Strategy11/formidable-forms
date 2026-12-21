<?php
if ( ! defined( 'ABSPATH' ) ) {
	die( 'You are not allowed to call this page directly.' );
}

class FrmCssScopeHelper {

	/**
	 * Nest the CSS.
	 * This function nests the CSS by adding the class name prefix to the selectors.
	 *
	 * @param string $css
	 * @param string $class_name
	 *
	 * @return string
	 */
	public function nest( $css, $class_name ) {
		$css = $this->remove_comments( $css );

		$output = array();
		$css    = trim( $css );
		$length = strlen( $css );
		$i      = 0;
		$buffer = '';

		while ( $i < $length ) {
			$char = $css[ $i ];

			if ( '@' === $char ) {
				$brace_pos = $this->find_at_rule_end( $css, $i );

				if ( false === $brace_pos ) {
					$buffer .= $char;
					++$i;

					continue;
				}

				// A statement at-rule like "@import url(x.css);" has no block. Keep it and go on to the next rule.
				if ( ';' === $css[ $brace_pos ] ) {
					$output[] = "\n" . substr( $css, $i, $brace_pos - $i + 1 ) . "\n";
					$i        = $brace_pos + 1;
					$buffer   = '';

					continue;
				}

				$rule          = substr( $css, $i, $brace_pos - $i );
				$closing_brace = $this->find_matching_brace( $css, $brace_pos );
				$inner_content = substr( $css, $brace_pos + 1, $closing_brace - $brace_pos - 1 );

				// Don't nest keyframes content
				if ( str_contains( $rule, '@keyframes' ) ) {
					$output[] = "\n" . $rule . ' {' . $inner_content . '}' . "\n";
				} elseif ( $this->has_no_selectors( $rule ) ) {
					$output[] = "\n" . rtrim( $rule ) . ' {' . $inner_content . '}' . "\n";
				} else {
					$output[] = "\n" . $rule . ' {';
					$output[] = $this->nest( $inner_content, $class_name );
					$output[] = '}' . "\n";
				}

				$i      = $closing_brace + 1;
				$buffer = '';

				continue;
			}//end if

			if ( '{' === $char ) {
				$selector      = trim( $buffer );
				$closing_brace = $this->find_matching_brace( $css, $i );
				$declarations  = substr( $css, $i + 1, $closing_brace - $i - 1 );

				// Preserve indentation and formatting of declarations
				$declarations = $this->preserve_declaration_formatting( $declarations );

				if ( '' !== $selector && '' !== trim( $declarations ) ) {
					$prefixed_selectors = $this->prefix_selectors( $selector, $class_name );

					if ( $prefixed_selectors ) {
						$output[] = "\n" . implode( ',' . "\n", $prefixed_selectors ) . ' {' . $declarations . '}' . "\n";
					}
				}

				$i      = $closing_brace + 1;
				$buffer = '';

				continue;
			}//end if

			$buffer .= $char;
			++$i;
		}//end while

		return implode( '', $output );
	}

	/**
	 * Unnest the CSS.
	 * This function unnests the CSS by removing the class name prefix from the selectors.
	 *
	 * @param string $css
	 * @param string $class_name
	 *
	 * @return string
	 */
	public function unnest( $css, $class_name ) {
		$css = $this->remove_comments( $css );

		$output        = array();
		$css           = trim( $css );
		$length        = strlen( $css );
		$i             = 0;
		$buffer        = '';
		$prefix        = '.' . $class_name . ' ';
		$prefix_length = strlen( $prefix );

		while ( $i < $length ) {
			$char = $css[ $i ];

			if ( '@' === $char ) {
				$brace_pos = $this->find_at_rule_end( $css, $i );

				if ( false === $brace_pos ) {
					$buffer .= $char;
					++$i;

					continue;
				}

				// A statement at-rule like "@import url(x.css);" has no block. Keep it and go on to the next rule.
				if ( ';' === $css[ $brace_pos ] ) {
					$output[] = "\n" . substr( $css, $i, $brace_pos - $i + 1 ) . "\n";
					$i        = $brace_pos + 1;
					$buffer   = '';

					continue;
				}

				$rule          = substr( $css, $i, $brace_pos - $i );
				$closing_brace = $this->find_matching_brace( $css, $brace_pos );
				$inner_content = substr( $css, $brace_pos + 1, $closing_brace - $brace_pos - 1 );

				if ( $this->has_no_selectors( $rule ) ) {
					$output[] = "\n" . rtrim( $rule ) . ' {' . $inner_content . '}' . "\n";
				} else {
					$output[] = "\n" . $rule . ' {';
					$output[] = $this->unnest( $inner_content, $class_name );
					$output[] = '}' . "\n";
				}

				$i      = $closing_brace + 1;
				$buffer = '';

				continue;
			}//end if

			if ( '{' === $char ) {
				$selector      = trim( $buffer );
				$closing_brace = $this->find_matching_brace( $css, $i );
				$declarations  = substr( $css, $i + 1, $closing_brace - $i - 1 );

				// Preserve indentation and formatting of declarations
				$declarations = $this->preserve_declaration_formatting( $declarations );

				if ( '' !== $selector && '' !== trim( $declarations ) ) {
					$unprefixed_selectors = $this->unprefix_selectors( $selector, $class_name, $prefix, $prefix_length );

					if ( $unprefixed_selectors ) {
						$output[] = "\n" . implode( ',' . "\n", $unprefixed_selectors ) . ' {' . $declarations . '}' . "\n";
					}
				}

				$i      = $closing_brace + 1;
				$buffer = '';

				continue;
			}//end if

			$buffer .= $char;
			++$i;
		}//end while

		return implode( '', $output );
	}

	/**
	 * Remove CSS comments. A comment marker inside a quoted string, as in a "content" value, is part of the string and is kept.
	 *
	 * @since 7.3
	 *
	 * @param string $css The CSS.
	 *
	 * @return string
	 */
	private function remove_comments( $css ) {
		return (string) preg_replace( '/("(?:\\\\.|[^"\\\\])*+"|\'(?:\\\\.|[^\'\\\\])*+\')|\/\*.*?\*\//s', '$1', $css );
	}

	/**
	 * Find where an at-rule prelude ends: the "{" that opens its block, or the ";" that ends a statement
	 * at-rule like "@import url(x.css);". Characters inside quotes or parentheses are skipped.
	 *
	 * @since 7.3
	 *
	 * @param string $css   The CSS.
	 * @param int    $start The position of the "@".
	 *
	 * @return false|int The position of the "{" or ";", or false when there is neither.
	 */
	private function find_at_rule_end( $css, $start ) {
		$depth  = 0;
		$quote  = '';
		$length = strlen( $css );

		for ( $i = $start; $i < $length; $i++ ) {
			$char = $css[ $i ];

			if ( '\\' === $char ) {
				++$i;
				continue;
			}

			if ( '' !== $quote ) {
				if ( $char === $quote ) {
					$quote = '';
				}

				continue;
			}

			if ( '"' === $char || "'" === $char ) {
				$quote = $char;
				continue;
			}

			if ( '(' === $char ) {
				++$depth;
			} elseif ( ')' === $char ) {
				--$depth;
			} elseif ( 0 >= $depth && ( '{' === $char || ';' === $char ) ) {
				return $i;
			}
		}//end for

		return false;
	}

	/**
	 * Check if an at-rule holds declarations or descriptors instead of style rules, like
	 * "@font-face" or "@page". Its block has no selectors to scope, so it is kept as it is.
	 *
	 * @since 7.3
	 *
	 * @param string $rule The at-rule prelude, like "@font-face" or "@media (max-width: 600px)".
	 *
	 * @return bool
	 */
	private function has_no_selectors( $rule ) {
		if ( ! preg_match( '/^@([a-z-]+)/i', $rule, $matches ) ) {
			return false;
		}

		$at_rules = array( 'font-face', 'page', 'counter-style', 'property', 'font-palette-values', 'font-feature-values', 'viewport' );

		return in_array( strtolower( $matches[1] ), $at_rules, true );
	}

	/**
	 * Preserve declaration formatting with proper indentation.
	 *
	 * @param string $declarations
	 *
	 * @return string
	 */
	private function preserve_declaration_formatting( $declarations ) {
		// Trim the entire block but keep internal structure
		$declarations = trim( $declarations );

		if ( '' === $declarations ) {
			return '';
		}

		// Check if declarations are already on multiple lines
		if ( str_contains( $declarations, "\n" ) ) {
			// Already formatted - preserve it
			$lines           = explode( "\n", $declarations );
			$formatted_lines = array();

			foreach ( $lines as $line ) {
				$trimmed = trim( $line );

				if ( '' !== $trimmed ) {
					$formatted_lines[] = "\n\t" . $trimmed;
				}
			}

			return implode( '', $formatted_lines ) . "\n";
		}

		// Single line - add minimal formatting
		return ' ' . $declarations . ' ';
	}

	/**
	 * Build the list of prefixed selectors for a given selector string.
	 * Generates both descendant (.scope selector) and direct (selector.scope) forms.
	 *
	 * @param string $selector   The comma-separated selector string.
	 * @param string $class_name The scope class name.
	 *
	 * @return array The list of prefixed selectors.
	 */
	private function prefix_selectors( $selector, $class_name ) {
		$selectors          = FrmCssSelectorHelper::split_selector_list( $selector );
		$prefixed_selectors = array();

		foreach ( $selectors as $single_selector ) {
			if ( '' === $single_selector ) {
				continue;
			}

			$prefixed_selectors[] = '.' . $class_name . ' ' . $single_selector;
			$direct               = $this->add_direct_scope( $single_selector, $class_name );

			if ( null !== $direct ) {
				$prefixed_selectors[] = $direct;
			}
		}

		return $prefixed_selectors;
	}

	/**
	 * Build the list of unprefixed selectors for a given selector string.
	 * Handles both descendant (.scope selector) and direct (selector.scope) forms.
	 *
	 * @param string $selector      The comma-separated selector string.
	 * @param string $class_name    The scope class name.
	 * @param string $prefix        The descendant prefix string (.class_name followed by space).
	 * @param int    $prefix_length The length of the descendant prefix.
	 *
	 * @return array The list of unprefixed selectors (deduplicated).
	 */
	private function unprefix_selectors( $selector, $class_name, $prefix, $prefix_length ) {
		$selectors            = array_filter(
			FrmCssSelectorHelper::split_selector_list( $selector ),
			function ( $s ) {
				return '' !== $s;
			}
		);
		$unprefixed_selectors = array();

		foreach ( $selectors as $single_selector ) {
			if ( str_starts_with( $single_selector, $prefix ) ) {
				$unprefixed_selectors[] = trim( substr( $single_selector, $prefix_length ) );
			} else {
				$unprefixed_selectors[] = $this->remove_direct_scope( $single_selector, $class_name ) ?? $single_selector;
			}
		}

		return array_values( array_unique( $unprefixed_selectors ) );
	}

	/**
	 * Add the scope class directly to the first segment of a selector.
	 * For example, "h2" becomes "h2.scope" and ".foo .bar" becomes ".foo.scope .bar".
	 *
	 * @param string $selector   The CSS selector.
	 * @param string $class_name The scope class name.
	 *
	 * @return string|null The direct-scoped selector, or null if not applicable.
	 */
	private function add_direct_scope( $selector, $class_name ) {
		$parts = $this->split_first_compound( $selector );
		$first = $parts[0];

		// Don't add direct scope to selectors starting with combinators or universal selector.
		if ( preg_match( '/^[>+~*]/', $first ) ) {
			return null;
		}

		$rest = '';

		if ( count( $parts ) > 1 ) {
			$rest = $parts[1] . $parts[2];
		}

		// Capture all trailing pseudo-classes/pseudo-elements ( :before, :hover, etc. )
		// Capture the chained pseudos wraps (.form_field:nth-child(2):focus )
		$pseudo = '';

		if ( preg_match( '/^(.*?)((?::{1,2}[a-zA-Z-]+(?:\([^)]*\))?)+)$/', $first, $pseudo_parts ) ) {
			$first  = $pseudo_parts[1];
			$pseudo = $pseudo_parts[2];
		}

		return $first . '.' . $class_name . $pseudo . $rest;
	}

	/**
	 * Remove the scope class from the first segment of a direct-scoped selector.
	 * For example, "h2.scope" becomes "h2" and ".foo.scope .bar" becomes ".foo .bar".
	 *
	 * @param string $selector   The CSS selector.
	 * @param string $class_name The scope class name.
	 *
	 * @return string|null The unscoped selector, or null if the scope was not found.
	 */
	private function remove_direct_scope( $selector, $class_name ) {
		$scope_pattern = '/\.' . preg_quote( $class_name, '/' ) . '(?![a-zA-Z0-9_-])/';
		$parts         = $this->split_first_compound( $selector );

		if ( ! preg_match( $scope_pattern, $parts[0] ) ) {
			return null;
		}

		$parts[0] = preg_replace( $scope_pattern, '', $parts[0], 1 );
		$result   = trim( implode( '', $parts ) );

		return '' !== $result ? $result : null;
	}

	/**
	 * Split a selector at its first whitespace outside parentheses, brackets and quotes, so a
	 * selector like ":is(.a, .b) .c" keeps ":is(.a, .b)" together.
	 *
	 * @since 7.3
	 *
	 * @param string $selector The CSS selector.
	 *
	 * @return array<string> The first compound selector, followed by the whitespace and the rest of the selector when there is more.
	 */
	private function split_first_compound( $selector ) {
		$depth  = 0;
		$quote  = '';
		$length = strlen( $selector );

		for ( $i = 0; $i < $length; $i++ ) {
			$char = $selector[ $i ];

			// An escaped character, like \" in a value or \( in a class name, is not a delimiter.
			if ( '\\' === $char ) {
				++$i;
				continue;
			}

			// Brackets and whitespace inside a quoted attribute value are part of the value.
			if ( '' !== $quote ) {
				if ( $char === $quote ) {
					$quote = '';
				}

				continue;
			}

			if ( '"' === $char || "'" === $char ) {
				$quote = $char;
				continue;
			}

			if ( '(' === $char || '[' === $char ) {
				++$depth;
				continue;
			}

			if ( ')' === $char || ']' === $char ) {
				--$depth;
				continue;
			}

			if ( 0 === $depth && str_contains( FrmCssSelectorHelper::WHITESPACE, $char ) ) {
				$whitespace = strspn( $selector, FrmCssSelectorHelper::WHITESPACE, $i );
				return array( substr( $selector, 0, $i ), substr( $selector, $i, $whitespace ), substr( $selector, $i + $whitespace ) );
			}
		}//end for

		return array( $selector );
	}

	/**
	 * Find the matching brace in the CSS.
	 *
	 * @param string $css
	 * @param int    $open_pos
	 *
	 * @return int
	 */
	private function find_matching_brace( $css, $open_pos ) {
		$level       = 1;
		$length      = strlen( $css );
		$in_string   = false;
		$string_char = '';

		for ( $i = $open_pos + 1; $i < $length; $i++ ) {
			$char = $css[ $i ];

			// Handle string literals to avoid matching braces inside strings
			if ( ( '"' === $char || "'" === $char ) && ( 0 === $i || '\\' !== $css[ $i - 1 ] ) ) {
				if ( ! $in_string ) {
					$in_string   = true;
					$string_char = $char;
				} elseif ( $char === $string_char ) {
					$in_string = false;
				}

				continue;
			}

			// Skip braces inside strings
			if ( $in_string ) {
				continue;
			}

			if ( '{' === $char ) {
				++$level;
			} elseif ( '}' === $char ) {
				--$level;

				if ( 0 === $level ) {
					return $i;
				}
			}
		}//end for

		return $length - 1;
	}
}//end class
