<?php
/**
 * @group stripe
 */
class test_FrmStrpLiteLinkRedirectHelper extends FrmUnitTest {

	/**
	 * A form page whose URL already has a query string keeps it, and the message
	 * parameters are added with & instead of a second ?.
	 */
	public function test_handle_success_keeps_referer_query_string() {
		$location = $this->get_success_redirect( home_url( '/?page_id=5' ) );

		$this->assertSame( 1, substr_count( $location, '?' ), 'The redirect should contain a single query string: ' . $location );
		$this->assertStringStartsWith( home_url( '/?page_id=5&' ), $location );

		$query = $this->get_query_args( $location );
		$this->assertSame( '5', $query['page_id'] );
		$this->assertSame( 'pi_123', $query['payment_intent'] );
		$this->assertSame( 'pi_123_secret', $query['payment_intent_client_secret'] );
		$this->assertArrayHasKey( 'frmstrp', $query );
	}

	/**
	 * A form page without a query string still starts one with ?.
	 */
	public function test_handle_success_starts_query_string_for_plain_referer() {
		$location = $this->get_success_redirect( home_url( '/contact/' ) );

		$this->assertStringStartsWith( home_url( '/contact/?frmstrp=' ), $location );
		$this->assertSame( 1, substr_count( $location, '?' ), 'The redirect should contain a single query string: ' . $location );
	}

	/**
	 * Run handle_success for a new entry with a saved referer and capture the redirect.
	 *
	 * @param string $referer The URL of the page the form was submitted from.
	 *
	 * @return string The redirect location.
	 */
	private function get_success_redirect( $referer ) {
		$form_id  = $this->factory->form->create();
		$entry_id = $this->factory->entry->create( array( 'form_id' => $form_id ) );
		FrmEntryMeta::add_entry_meta( $entry_id, 0, '', json_encode( compact( 'referer' ) ) );

		$helper = new FrmStrpLiteLinkRedirectHelper( 'pi_123', 'pi_123_secret' );
		$helper->set_entry_id( $entry_id );

		$location = '';
		$capture  = static function ( $redirect_to ) use ( &$location ) {
			$location = $redirect_to;
			throw new FrmStrpLiteTestRedirect();
		};
		add_filter( 'wp_redirect', $capture );

		try {
			$helper->handle_success( FrmEntry::getOne( $entry_id ), '' );
			$this->fail( 'handle_success should redirect.' );
		} catch ( FrmStrpLiteTestRedirect $redirect ) {
			return $location;
		} finally {
			remove_filter( 'wp_redirect', $capture );
		}
	}

	/**
	 * @param string $url
	 *
	 * @return array
	 */
	private function get_query_args( $url ) {
		$query = array();
		parse_str( (string) wp_parse_url( $url, PHP_URL_QUERY ), $query );
		return $query;
	}
}

/**
 * Thrown from the wp_redirect filter so the redirect location can be read before die() runs.
 */
class FrmStrpLiteTestRedirect extends Exception {
}
