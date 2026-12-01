<?php
/** Verify consistent page and View choices without changing stored IDs. */
class test_FrmPostDropdownLabels extends FrmUnitTest {
	/** @return void */
	public function test_titles_and_ids() {
		foreach ( array( '', '   ', 'Saved Listings', '0', 'A & B <script>alert(1)</script>' ) as $title ) {
			$post     = (object) array(
				'ID'         => 123,
				'post_title' => $title,
			);
			$expected = '' === trim( $title ) ? FrmFormsHelper::get_no_title_text() : $title;
			$this->assertSame( $expected . ' (ID: 123)', FrmAppHelper::get_post_dropdown_label( $post ) );
			$this->assertSame( $title, $post->post_title );
		}
	}

	/** @return void */
	public function test_truncated_title_keeps_id() {
		$post  = (object) array(
			'ID'         => 456,
			'post_title' => str_repeat( 'Long title ', 20 ),
		);
		$label = FrmAppHelper::get_post_dropdown_label( $post, 30 );
		$this->assertStringContainsString( '(ID: 456)', $label );
		$this->assertLessThan( strlen( $post->post_title ), strlen( $label ) );
	}

	/** @return void */
	public function test_page_search_matches_prefilled_label_and_id() {
		$id = self::factory()->post->create(
			array(
				'post_type'   => 'page',
				'post_status' => 'publish',
				'post_title'  => 'Saved Listings',
			)
		);

		$terms = array(
			'Saved Listings',
			'Saved Listings (ID: ' . $id . ')',
			'Saved Listings (ID: 6',
			'Saved Listings (ID: ',
			'Saved Listings (ID',
			'Saved Listings (I',
			'Saved Listings (',
			'Saved',
			(string) $id,
		);

		foreach ( $terms as $term ) {
			$values = wp_list_pluck( FrmSettingsController::get_page_search_results( $term, 'page' ), 'value' );
			$this->assertContains( (string) $id, array_map( 'strval', $values ), 'Term: ' . $term );
		}

		$results = FrmSettingsController::get_page_search_results( 'Saved Listings', 'page' );
		$this->assertSame( 'Saved Listings (ID: ' . $id . ')', $results[0]['label'] );
		$this->assertSame( array(), FrmSettingsController::get_page_search_results( 'No such page', 'page' ) );
	}

	/** @return void */
	public function test_page_search_matches_translated_label() {
		$id = self::factory()->post->create(
			array(
				'post_type'   => 'page',
				'post_status' => 'publish',
				'post_title'  => 'Contact',
			)
		);

		$terms = array(
			'Contact (ID : ' . $id . ')',
			'Contact (Nr. ' . $id,
			'Contact (identifiant',
		);

		foreach ( $terms as $term ) {
			$values = wp_list_pluck( FrmSettingsController::get_page_search_results( $term, 'page' ), 'value' );
			$this->assertContains( (string) $id, array_map( 'strval', $values ), 'Term: ' . $term );
		}
	}

	/** @return void */
	public function test_page_search_keeps_exact_id_when_titles_fill_the_limit() {
		$target = self::factory()->post->create(
			array(
				'post_type'   => 'page',
				'post_status' => 'publish',
				'post_title'  => 'Zulu',
			)
		);
		$digits = (string) $target;

		self::factory()->post->create_many(
			FrmSettingsController::PAGE_SEARCH_LIMIT + 2,
			array(
				'post_type'   => 'page',
				'post_status' => 'publish',
				'post_title'  => 'Alpha ' . $digits,
			)
		);

		$results = FrmSettingsController::get_page_search_results( $digits, 'page' );
		$this->assertCount( FrmSettingsController::PAGE_SEARCH_LIMIT, $results );
		$this->assertSame( $target, (int) $results[0]['value'] );

		$this->assertSame( array(), FrmSettingsController::get_page_search_results( '999999999', 'page' ) );
	}

	/** @return void */
	public function test_autocomplete_selected_value_keeps_private_prefix() {
		$id = self::factory()->post->create(
			array(
				'post_type'   => 'page',
				'post_status' => 'private',
				'post_title'  => 'Secret',
			)
		);
		self::factory()->post->create_many(
			51,
			array(
				'post_type'   => 'page',
				'post_status' => 'publish',
			)
		);
		ob_start();
		FrmAppHelper::maybe_autocomplete_pages_options(
			array(
				'field_name' => 'destination',
				'page_id'    => $id,
			)
		);
		$html = ob_get_clean();
		$this->assertStringContainsString( 'value="Private: Secret (ID: ' . $id . ')"', $html );
	}

	/** @return void */
	public function test_shared_page_dropdown_uses_no_title() {
		$id = self::factory()->post->create(
			array(
				'post_type'   => 'page',
				'post_status' => 'publish',
				'post_title'  => '',
			)
		);
		ob_start();
		FrmAppHelper::wp_pages_dropdown(
			array(
				'field_name' => 'destination',
				'page_id'    => $id,
			)
		);
		$html = ob_get_clean();
		$this->assertStringContainsString( '(no title) (ID: ' . $id . ')', $html );
		$this->assertStringContainsString( 'value="' . $id . '"', $html );
	}

	/** @return void */
	public function test_gated_content_autocomplete_keeps_values() {
		$source = json_decode(
			FrmGatedContentAction::get_posts_autocomplete_source(
				array(
					(object) array(
						'ID'         => 123,
						'post_title' => '',
					),
				)
			),
			true
		);
		$this->assertSame(
			array(
				array(
					'value' => '123',
					'label' => '(no title) (ID: 123)',
				),
			),
			$source
		);
	}

	/** @return void */
	public function test_gated_content_select_shows_ids() {
		$id   = $this->create_private_page( 'Members Only' );
		$html = $this->render_gated_content_settings( $id );
		$this->assertStringContainsString( 'Members Only (ID: ' . $id . ')', $html );
		$this->assertStringContainsString( 'value="' . $id . '"', $html );
	}

	/** @return void */
	public function test_gated_content_autocomplete_selected_value_shows_id() {
		$id = $this->create_private_page( 'Members Only' );
		self::factory()->post->create_many(
			51,
			array(
				'post_type'   => 'page',
				'post_status' => 'private',
			)
		);
		$html = $this->render_gated_content_settings( $id );
		$this->assertStringContainsString( 'frm-custom-search', $html );
		$this->assertStringContainsString( 'value="Members Only (ID: ' . $id . ')"', $html );
	}

	/**
	 * @param string $title Page title.
	 *
	 * @return int
	 */
	private function create_private_page( $title ) {
		return self::factory()->post->create(
			array(
				'post_type'   => 'page',
				'post_status' => 'private',
				'post_title'  => $title,
			)
		);
	}

	/**
	 * @param int $page_id ID of the page saved as the gated item.
	 *
	 * @return string
	 */
	private function render_gated_content_settings( $page_id ) {
		$action = new FrmGatedContentAction();
		$action->_set( 1 );
		$instance = (object) array(
			'ID'           => 0,
			'post_content' => array(
				'items' => array(
					array(
						'type' => 'page',
						'id'   => $page_id,
					),
				),
			),
		);
		ob_start();
		$action->form( $instance );
		return (string) ob_get_clean();
	}
}
