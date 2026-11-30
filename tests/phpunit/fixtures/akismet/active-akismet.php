<?php

/**
 * Stands in for an active Akismet plugin, recording each request instead of contacting Akismet.
 */
class Akismet {

	/**
	 * The requests sent, each with its query string and API path.
	 *
	 * @var array<int, array{request: string, path: string}>
	 */
	public static $requests = array();

	/**
	 * The headers and body returned for every request.
	 *
	 * @var array
	 */
	public static $response = array( array(), 'Thanks for making the web a better place.' );

	/**
	 * @param string $request The query string sent to Akismet.
	 * @param string $path    The API path, like submit-spam.
	 *
	 * @return array
	 */
	public static function http_post( $request, $path ) {
		self::$requests[] = array(
			'request' => $request,
			'path'    => $path,
		);

		return self::$response;
	}

	/**
	 * @param int $user_id The user being reported.
	 *
	 * @return string
	 */
	public static function get_user_roles( $user_id ) {
		return 'subscriber';
	}
}
