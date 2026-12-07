<?php

/**
 * @group styles
 *
 * @covers FrmStylesPreviewHelper
 */
#[\PHPUnit\Framework\Attributes\Group( 'styles' )]
#[\PHPUnit\Framework\Attributes\CoversClass( FrmStylesPreviewHelper::class )]
class test_FrmStylesPreviewHelper extends FrmUnitTest {

	/**
	 * Queries run against the forms table while a test is listening.
	 *
	 * @var array<string>
	 */
	private $form_table_queries = array();

	/**
	 * @covers FrmStylesPreviewHelper::get_warnings_for_styler_preview
	 */
	public function test_multiple_forms_warning_shows_once_per_user() {
		$this->set_user_by_role( 'administrator' );

		$style_id = $this->create_style_used_by_two_forms();
		$style    = $this->get_style_object( $style_id );
		$default  = $this->get_style_object( $style_id + 1 );
		$helper   = new FrmStylesPreviewHelper( 0 );

		$this->assertSame( array(), $helper->get_warnings_for_styler_preview( $style, $default, 'list' ), 'The warning only applies to the edit view.' );
		$this->assertCount( 1, $helper->get_warnings_for_styler_preview( $style, $default, 'edit' ), 'The warning should show the first time.' );
		$this->assertSame( array(), $helper->get_warnings_for_styler_preview( $style, $default, 'edit' ), 'The warning should only show once.' );
	}

	/**
	 * Once the warning has been dismissed, the form count queries should not run.
	 *
	 * @covers FrmStylesPreviewHelper::get_warnings_for_styler_preview
	 */
	public function test_dismissed_multiple_forms_warning_skips_form_count_queries() {
		$user_id  = $this->set_user_by_role( 'administrator' );
		$style_id = $this->create_style_used_by_two_forms();
		$style    = $this->get_style_object( $style_id );
		$default  = $this->get_style_object( $style_id + 1 );

		add_user_meta( $user_id, 'frm_dismiss_multiple_forms_warning_' . $style_id, 1 );
		wp_cache_flush();

		$this->form_table_queries = array();
		add_filter( 'query', array( $this, 'track_form_table_query' ) );
		$warnings = ( new FrmStylesPreviewHelper( 0 ) )->get_warnings_for_styler_preview( $style, $default, 'edit' );
		remove_filter( 'query', array( $this, 'track_form_table_query' ) );

		$this->assertSame( array(), $warnings );
		$this->assertSame( array(), $this->form_table_queries, 'A dismissed warning should not count the forms using the style.' );
	}

	/**
	 * @param string $query The SQL query about to run.
	 *
	 * @return string
	 */
	public function track_form_table_query( $query ) {
		global $wpdb;

		if ( str_contains( $query, $wpdb->prefix . 'frm_forms' ) ) {
			$this->form_table_queries[] = $query;
		}

		return $query;
	}

	/**
	 * @return int
	 */
	private function create_style_used_by_two_forms() {
		$style_id = $this->factory->post->create(
			array( 'post_type' => FrmStylesController::$post_type )
		);

		for ( $i = 0; $i < 2; $i++ ) {
			$this->factory->form->create(
				array(
					'status'  => 'published',
					'options' => array(
						'custom_style' => (string) $style_id,
					),
				)
			);
		}

		return $style_id;
	}

	/**
	 * @param int $style_id The style post ID.
	 *
	 * @return stdClass
	 */
	private function get_style_object( $style_id ) {
		$style     = new stdClass();
		$style->ID = $style_id;
		return $style;
	}
}
