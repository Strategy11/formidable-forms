<?php

/**
 * Covers the disabled Quiz Settings preview shown on the form settings page
 * when the Quizzes add-on is not active.
 *
 * @group forms
 */
#[\PHPUnit\Framework\Attributes\Group( 'forms' )]
class test_FrmQuizSettingsUpsell extends FrmUnitTest {

	public function test_upsell_shows_disabled_randomize_toggles() {
		$html = $this->render_upsell();

		$this->assertStringContainsString( 'Quiz Settings', $html );

		foreach ( array( 'frm_quiz_random_questions_upsell', 'frm_quiz_random_options_upsell' ) as $toggle_id ) {
			$this->assertMatchesRegularExpression(
				'/<input[^>]*id="' . $toggle_id . '"[^>]*disabled/',
				$html,
				'The ' . $toggle_id . ' toggle should be disabled.'
			);
		}
	}

	public function test_each_toggle_opens_the_upgrade_modal_with_its_own_medium() {
		$html = $this->render_upsell();

		foreach ( array( 'form-settings-quiz-random-fields', 'form-settings-quiz-random-options' ) as $medium ) {
			$this->assertMatchesRegularExpression(
				'/<div[^>]*class="[^"]*frm_show_upgrade[^"]*"[^>]*data-medium="' . $medium . '"|<div[^>]*data-medium="' . $medium . '"[^>]*class="[^"]*frm_show_upgrade/',
				$html,
				'The ' . $medium . ' row should open the upgrade modal.'
			);
		}

		$this->assertSame( 2, substr_count( $html, 'data-upgrade="Quizzes"' ) );
	}

	public function test_upsell_posts_no_quiz_settings() {
		$html = $this->render_upsell();
		$this->assertStringNotContainsString( 'options[quiz]', $html, 'The preview must not save quiz settings into the form options.' );
	}

	/**
	 * Renders the upsell view.
	 *
	 * @return string
	 */
	private function render_upsell() {
		ob_start();
		include FrmAppHelper::plugin_path() . '/classes/views/frm-forms/_quiz_settings_upsell.php';
		return (string) ob_get_clean();
	}
}
