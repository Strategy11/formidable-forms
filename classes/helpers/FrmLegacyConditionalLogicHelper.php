<?php

if ( ! defined( 'ABSPATH' ) ) {
	die( 'You are not allowed to call this page directly.' );
}

/**
 * Compatibility for callers of the field comparison API when Pro does not provide it.
 *
 * This is Lite's copy of FrmProConditionalLogicHelper, kept for sites running a Pro version without that class.
 * A fix to either copy needs the other too. Deprecate this class once the minimum supported Pro version provides it.
 *
 * @since x.x
 */
class FrmLegacyConditionalLogicHelper {

	/**
	 * @param array|string $observed_value
	 * @param string       $cond
	 * @param array|string $hide_opt
	 *
	 * @return bool
	 */
	public static function value_meets_condition( $observed_value, $cond, $hide_opt ) {
		$hide_opt       = self::get_value_for_comparison( $hide_opt );
		$observed_value = self::get_value_for_comparison( $observed_value );

		if ( is_array( $observed_value ) ) {
			return self::array_value_condition( $observed_value, $cond, $hide_opt );
		}

		$m = false;

		if ( $cond === '==' ) {
			$m = $observed_value == $hide_opt; // phpcs:ignore Universal.Operators.StrictComparisons
		} elseif ( $cond === '!=' ) {
			$m = $observed_value != $hide_opt; // phpcs:ignore Universal.Operators.StrictComparisons
		} elseif ( $cond === '>' ) {
			$m = $observed_value > $hide_opt;
		} elseif ( $cond === '>=' ) {
			$m = $observed_value >= $hide_opt;
		} elseif ( $cond === '<' ) {
			$m = $observed_value < $hide_opt;
		} elseif ( $cond === '<=' ) {
			$m = $observed_value <= $hide_opt;
		} elseif ( $cond === 'LIKE' || $cond === 'not LIKE' ) {
			$m = stripos( $observed_value, $hide_opt );
			$m = $cond === 'not LIKE' ? $m === false : $m !== false;
		} elseif ( $cond === '%LIKE' ) {
			// Ends with
			$length = strlen( $hide_opt );
			$substr = substr( $observed_value, strlen( $observed_value ) - $length );
			$m      = 0 === strcasecmp( $substr, $hide_opt );
		} elseif ( 'LIKE%' === $cond ) {
			// Starts with
			$length = strlen( $hide_opt );
			$substr = substr( $observed_value, 0, $length );
			$m      = 0 === strcasecmp( $substr, $hide_opt );
		}//end if

		return $m;
	}

	/**
	 * Trim and sanitize the values
	 *
	 * @since 2.05
	 *
	 * @param array|string $value
	 *
	 * @return array|string
	 */
	private static function get_value_for_comparison( $value ) {
		// Remove white space from hide_opt
		if ( ! is_array( $value ) ) {
			$value = trim( $value );
		}

		FrmAppHelper::sanitize_value( 'FrmAppHelper::kses_post', $value );

		return $value;
	}

	/**
	 * @param array        $observed_value
	 * @param string       $cond
	 * @param array|string $hide_opt
	 *
	 * @return bool
	 */
	public static function array_value_condition( $observed_value, $cond, $hide_opt ) {
		$m = false;

		if ( $cond === '==' ) {
			if ( is_array( $hide_opt ) ) {
				$m = array_intersect( $hide_opt, $observed_value );
				$m = $m !== array();
			} else {
				// phpcs:ignore WordPress.PHP.StrictInArray.MissingTrueStrict
				$m = in_array( $hide_opt, $observed_value );
			}
		} elseif ( $cond === '!=' ) {
			// phpcs:ignore WordPress.PHP.StrictInArray.MissingTrueStrict
			$m = ! in_array( $hide_opt, $observed_value );
		} elseif ( $cond === '>' ) {
			$m = min( $observed_value ) > $hide_opt;
		} elseif ( $cond === '<' ) {
			$m = max( $observed_value ) < $hide_opt;
		} elseif ( $cond === 'LIKE' || $cond === 'not LIKE' ) {
			foreach ( $observed_value as $ob ) {
				$m = strpos( $ob, $hide_opt );

				if ( $m !== false ) {
					$m = true;
					break;
				}
			}

			if ( $cond === 'not LIKE' ) {
				$m = $m === false;
			}
		} elseif ( $cond === '%LIKE' ) {
			// Ends with
			foreach ( $observed_value as $ob ) {
				if ( $hide_opt === substr( $ob, strlen( $ob ) - strlen( $hide_opt ) ) ) {
					$m = true;
					break;
				}
			}
		} elseif ( $cond === 'LIKE%' ) {
			// Starts with
			foreach ( $observed_value as $ob ) {
				if ( str_starts_with( $ob, $hide_opt ) ) {
					$m = true;
					break;
				}
			}
		}//end if

		return $m;
	}
}
