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
	 * Only fields that use the style's label position get the marker class the styler JS updates.
	 *
	 * @covers FrmStylesPreviewHelper::adjust_form_for_preview
	 */
	public function test_default_label_position_class_only_on_default_position_fields() {
		$form_id          = $this->factory->form->create();
		$default_field_id = $this->factory->field->create(
			array(
				'form_id' => $form_id,
				'type'    => 'text',
			)
		);
		$custom_field_id  = $this->factory->field->create(
			array(
				'form_id'       => $form_id,
				'type'          => 'text',
				'field_options' => array(
					'label' => 'left',
				),
			)
		);

		$helper = new FrmStylesPreviewHelper( $form_id );
		$helper->adjust_form_for_preview();
		$html            = $helper->get_html_for_form_preview();
		$default_classes = $this->get_container_classes( $html, $default_field_id );
		$custom_classes  = $this->get_container_classes( $html, $custom_field_id );

		$this->assertContains( 'frm-default-label-position', $default_classes, 'A field using the style position should be marked.' );
		$this->assertContains( 'frm_left_container', $custom_classes, 'The custom field should keep its own position.' );
		$this->assertNotContains( 'frm-default-label-position', $custom_classes, 'A field with its own position should not be marked.' );
	}

	/**
	 * @param string $html     The rendered form HTML.
	 * @param int    $field_id The field ID.
	 *
	 * @return array<string>
	 */
	private function get_container_classes( $html, $field_id ) {
		$pattern = '/<div id="frm_field_' . $field_id . '_container" class="([^"]*)"/';
		$this->assertSame( 1, preg_match( $pattern, $html, $matches ), 'The field container should render in the preview.' );
		return explode( ' ', trim( $matches[1] ) );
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
