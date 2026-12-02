<?php
/**
 * Formidable_Sniffs_CodeAnalysis_PreferNotEmptyTernarySniff
 *
 * Detects ternary expressions using `empty( A ) ? B : C` and converts them
 * to the preferred form `! empty( A ) ? C : B`.
 *
 * @package Formidable\Sniffs
 */

namespace Formidable\Sniffs\CodeAnalysis;

use PHP_CodeSniffer\Sniffs\Sniff;
use PHP_CodeSniffer\Files\File;
use PHP_CodeSniffer\Util\Tokens;

/**
 * Prefers `! empty( A ) ? C : B` over `empty( A ) ? B : C`.
 *
 * Bad:
 * empty( $var ) ? $default : $value
 *
 * Good:
 * ! empty( $var ) ? $value : $default
 */
class PreferNotEmptyTernarySniff implements Sniff {

	/**
	 * Returns an array of tokens this test wants to listen for.
	 *
	 * @return array
	 */
	public function register() {
		return array( T_EMPTY );
	}

	/**
	 * Processes this test, when one of its tokens is encountered.
	 *
	 * @param File $phpcsFile The file being scanned.
	 * @param int  $stackPtr  The position of the current token in the stack passed in $tokens.
	 *
	 * @return void
	 */
	public function process( File $phpcsFile, $stackPtr ) {
		$tokens = $phpcsFile->getTokens();

		// The empty() call must be the whole ternary condition. After `! `, `&&`, `.`, `??`, a cast or a
		// comparison, the condition is a larger expression, and negating only empty() would change it.
		$prevToken = $phpcsFile->findPrevious( Tokens::$emptyTokens, $stackPtr - 1, null, true );

		if ( false !== $prevToken && ! $this->startsExpression( $tokens[ $prevToken ]['code'] ) ) {
			return;
		}

		// Find the opening parenthesis after empty.
		$openParen = $phpcsFile->findNext( T_WHITESPACE, $stackPtr + 1, null, true );

		if ( false === $openParen || $tokens[ $openParen ]['code'] !== T_OPEN_PARENTHESIS ) {
			return;
		}

		if ( ! isset( $tokens[ $openParen ]['parenthesis_closer'] ) ) {
			return;
		}

		$closeParen = $tokens[ $openParen ]['parenthesis_closer'];

		// Get the content inside empty() - this is "A".
		$emptyContent = $this->getTokensContentNormalized( $phpcsFile, $openParen + 1, $closeParen - 1 );

		if ( empty( $emptyContent['content'] ) ) {
			return;
		}

		// Find the ternary operator (?) after the empty().
		$ternaryOperator = $phpcsFile->findNext( T_WHITESPACE, $closeParen + 1, null, true );

		if ( false === $ternaryOperator || $tokens[ $ternaryOperator ]['code'] !== T_INLINE_THEN ) {
			return;
		}

		// Find the colon (:) for the else part.
		$colonOperator = $this->findTernaryColon( $phpcsFile, $ternaryOperator + 1 );

		if ( false === $colonOperator ) {
			return;
		}

		// Get the "then" part (B in: empty(A) ? B : A).
		$thenContent = $this->getTokensContentNormalized( $phpcsFile, $ternaryOperator + 1, $colonOperator - 1 );

		if ( empty( $thenContent['content'] ) ) {
			return;
		}

		// Find the end of the ternary expression.
		$ternaryEnd = $this->findTernaryEnd( $phpcsFile, $colonOperator + 1 );

		if ( false === $ternaryEnd ) {
			return;
		}

		// Get the "else" part (A in: empty(A) ? B : A).
		$elseContent = $this->getTokensContentNormalized( $phpcsFile, $colonOperator + 1, $ternaryEnd );

		if ( empty( $elseContent['content'] ) ) {
			return;
		}

		// We have a match: empty( A ) ? B : C
		// Should become: ! empty( A ) ? C : B
		$fix = $phpcsFile->addFixableError(
			'Prefer "! empty( %s ) ? %s : %s" over "empty( %s ) ? %s : %s".',
			$stackPtr,
			'Found',
			array(
				$emptyContent['content'],
				$elseContent['content'],
				$thenContent['content'],
				$emptyContent['content'],
				$thenContent['content'],
				$elseContent['content'],
			)
		);

		if ( true === $fix ) {
			$this->applyFix(
				$phpcsFile,
				$stackPtr,
				$closeParen,
				$ternaryOperator,
				$colonOperator,
				$ternaryEnd,
				$thenContent,
				$elseContent
			);
		}
	}

	/**
	 * Checks if an expression starts right after a token, so nothing before it binds to the ternary condition.
	 *
	 * The ternary has lower precedence than every operator except assignment, `and`, `or`, `xor`,
	 * `yield`, `print` and `throw`. `T_COLON` covers `case X:` and `else:`. The `:` of another
	 * ternary is a separate token, `T_INLINE_ELSE`, and is left out: there PHP 7 groups the left
	 * side as the condition.
	 *
	 * @param int|string $code The code of the token before the expression.
	 *
	 * @return bool
	 */
	private function startsExpression( $code ) {
		if ( isset( Tokens::$assignmentTokens[ $code ] ) ) {
			return true;
		}

		$starts = array(
			T_OPEN_TAG,
			T_OPEN_TAG_WITH_ECHO,
			T_SEMICOLON,
			T_OPEN_CURLY_BRACKET,
			T_CLOSE_CURLY_BRACKET,
			T_COLON,
			T_OPEN_PARENTHESIS,
			T_OPEN_SHORT_ARRAY,
			T_OPEN_SQUARE_BRACKET,
			T_COMMA,
			T_DOUBLE_ARROW,
			T_RETURN,
			T_ECHO,
			T_PRINT,
			T_INLINE_THEN,
		);

		foreach ( array( 'T_FN_ARROW', 'T_YIELD', 'T_THROW' ) as $constant ) {
			if ( defined( $constant ) ) {
				$starts[] = constant( $constant );
			}
		}

		return in_array( $code, $starts, true );
	}

	/**
	 * Find the colon operator for a ternary, handling nested ternaries.
	 *
	 * @param File $phpcsFile The file being scanned.
	 * @param int  $start     Start position to search from.
	 *
	 * @return false|int
	 */
	private function findTernaryColon( File $phpcsFile, $start ) {
		$tokens     = $phpcsFile->getTokens();
		$depth      = 0;
		$parenDepth = 0;

		for ( $i = $start; $i < count( $tokens ); $i++ ) {
			$code = $tokens[ $i ]['code'];

			// Track parentheses.
			if ( $code === T_OPEN_PARENTHESIS ) {
				++$parenDepth;
				continue;
			}

			if ( $code === T_CLOSE_PARENTHESIS ) {
				--$parenDepth;
				continue;
			}

			// Only process at the same parenthesis level.
			if ( $parenDepth > 0 ) {
				continue;
			}

			// Track nested ternaries.
			if ( $code === T_INLINE_THEN ) {
				++$depth;
				continue;
			}

			if ( $code === T_INLINE_ELSE ) {
				if ( $depth > 0 ) {
					--$depth;
					continue;
				}

				return $i;
			}

			// Stop at statement terminators.
			if ( in_array( $code, array( T_SEMICOLON, T_CLOSE_TAG, T_COMMA ), true ) ) {
				return false;
			}
		}

		return false;
	}

	/**
	 * Find the end of a ternary expression.
	 *
	 * @param File $phpcsFile The file being scanned.
	 * @param int  $start     Start position to search from.
	 *
	 * @return false|int
	 */
	private function findTernaryEnd( File $phpcsFile, $start ) {
		$tokens  = $phpcsFile->getTokens();
		$depth   = 0;
		$end     = false;
		$openers = array( T_OPEN_PARENTHESIS, T_OPEN_SQUARE_BRACKET, T_OPEN_SHORT_ARRAY );
		$closers = array( T_CLOSE_PARENTHESIS, T_CLOSE_SQUARE_BRACKET, T_CLOSE_SHORT_ARRAY );

		for ( $i = $start; $i < count( $tokens ); $i++ ) {
			$code = $tokens[ $i ]['code'];

			// Track parentheses and brackets.
			if ( in_array( $code, $openers, true ) ) {
				$end = $i;
				++$depth;
				continue;
			}

			if ( in_array( $code, $closers, true ) ) {
				if ( $depth > 0 ) {
					--$depth;
					$end = $i;
					continue;
				}

				// This closes the containing expression.
				return $end;
			}

			// Only process at the same nesting level.
			if ( $depth > 0 ) {
				if ( $code !== T_WHITESPACE ) {
					$end = $i;
				}
				continue;
			}

			// `a ? b : c ? d : e` groups as `( a ? b : c ) ? d : e` in PHP 7, so swapping b and c is unsafe.
			if ( T_INLINE_THEN === $code ) {
				return false;
			}

			// Stop at statement terminators or operators that end the ternary. `and`, `or` and `xor`
			// bind looser than the ternary, so they end the else part too.
			if ( in_array( $code, array( T_SEMICOLON, T_CLOSE_TAG, T_COMMA, T_INLINE_ELSE, T_LOGICAL_AND, T_LOGICAL_OR, T_LOGICAL_XOR ), true ) ) {
				return $end;
			}

			if ( $code !== T_WHITESPACE ) {
				$end = $i;
			}
		}

		return $end;
	}

	/**
	 * Get the content of tokens between two positions, normalized (no extra whitespace).
	 *
	 * @param File $phpcsFile The file being scanned.
	 * @param int  $start     Start position.
	 * @param int  $end       End position.
	 *
	 * @return array Array with 'content', 'start', 'end', 'raw' keys.
	 */
	private function getTokensContentNormalized( File $phpcsFile, $start, $end ) {
		$tokens  = $phpcsFile->getTokens();
		$content = '';
		$raw     = '';
		$first   = null;
		$last    = null;

		for ( $i = $start; $i <= $end; $i++ ) {
			$raw .= $tokens[ $i ]['content'];

			if ( $tokens[ $i ]['code'] === T_WHITESPACE ) {
				continue;
			}

			if ( null === $first ) {
				$first = $i;
			}

			$last     = $i;
			$content .= $tokens[ $i ]['content'];
		}

		return array(
			'content' => $content,
			'start'   => $first,
			'end'     => $last,
			'raw'     => trim( $raw ),
		);
	}

	/**
	 * Apply the fix to convert empty(A) ? B : C to ! empty(A) ? C : B.
	 *
	 * @param File  $phpcsFile       The file being scanned.
	 * @param int   $emptyToken      Position of empty keyword.
	 * @param int   $closeParen      Position of closing paren after empty.
	 * @param int   $ternaryOperator Position of ?.
	 * @param int   $colonOperator   Position of :.
	 * @param int   $ternaryEnd      Position of end of ternary.
	 * @param array $thenContent     The B content (original then).
	 * @param array $elseContent     The C content (original else).
	 *
	 * @return void
	 */
	private function applyFix( File $phpcsFile, $emptyToken, $closeParen, $ternaryOperator, $colonOperator, $ternaryEnd, $thenContent, $elseContent ) {
		$tokens = $phpcsFile->getTokens();
		$fixer  = $phpcsFile->fixer;

		$fixer->beginChangeset();

		// Add "! " before empty.
		$fixer->addContentBefore( $emptyToken, '! ' );

		// Replace the "then" part (B) with C.
		$thenStart = $phpcsFile->findNext( T_WHITESPACE, $ternaryOperator + 1, $colonOperator, true );
		$thenEnd   = $phpcsFile->findPrevious( T_WHITESPACE, $colonOperator - 1, $ternaryOperator, true );

		if ( false !== $thenStart && false !== $thenEnd ) {
			$fixer->replaceToken( $thenStart, $elseContent['raw'] );

			for ( $i = $thenStart + 1; $i <= $thenEnd; $i++ ) {
				$fixer->replaceToken( $i, '' );
			}
		}

		// Replace the "else" part (C) with B.
		$elseStart = $phpcsFile->findNext( T_WHITESPACE, $colonOperator + 1, $ternaryEnd + 1, true );

		if ( false !== $elseStart ) {
			$fixer->replaceToken( $elseStart, $thenContent['raw'] );

			for ( $i = $elseStart + 1; $i <= $ternaryEnd; $i++ ) {
				$fixer->replaceToken( $i, '' );
			}
		}

		$fixer->endChangeset();
	}
}
