<?php

/**
 * Stands in for Pro's comparison helper. It records each call and answers the opposite of Lite's legacy helper.
 */
class FrmProConditionalLogicHelper {

	/**
	 * @var array
	 */
	public static $calls = array();

	/**
	 * @param array|string $observed_value
	 * @param string       $cond
	 * @param array|string $hide_opt
	 *
	 * @return bool
	 */
	public static function value_meets_condition( $observed_value, $cond, $hide_opt ) {
		self::$calls[] = array( __FUNCTION__, $observed_value, $cond, $hide_opt );
		return ! FrmLegacyConditionalLogicHelper::value_meets_condition( $observed_value, $cond, $hide_opt );
	}

	/**
	 * @param array        $observed_value
	 * @param string       $cond
	 * @param array|string $hide_opt
	 *
	 * @return bool
	 */
	public static function array_value_condition( $observed_value, $cond, $hide_opt ) {
		self::$calls[] = array( __FUNCTION__, $observed_value, $cond, $hide_opt );
		return ! FrmLegacyConditionalLogicHelper::array_value_condition( $observed_value, $cond, $hide_opt );
	}
}
