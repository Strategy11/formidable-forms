<?php

/**
 * @group emails
 */
class test_FrmEmailAction extends FrmUnitTest {

	/**
	 * @var string
	 */
	private $original_style;

	public function set_up() {
		parent::set_up();

		$settings              = FrmAppHelper::get_settings();
		$this->original_style  = $settings->email_style;
		$settings->email_style = 'modern';
		add_filter( 'frm_email_styles', array( $this, 'allow_modern_style' ) );
	}

	public function tear_down() {
		remove_filter( 'frm_email_styles', array( $this, 'allow_modern_style' ) );
		FrmAppHelper::get_settings()->email_style = $this->original_style;

		parent::tear_down();
	}

	public function allow_modern_style( $styles ) {
		$styles['modern']['selectable'] = true;
		return $styles;
	}

	public function test_default_email_action_uses_default_style() {
		$form_id = $this->factory->form->create();
		FrmFormsController::create_default_email_action( $form_id );

		$actions = FrmFormAction::get_action_for_form( $form_id, 'email' );
		$action  = reset( $actions );

		$this->assertSame( 'modern', $action->post_content['email_style'] );
	}

	public function test_selected_style_in_action_settings() {
		$control = FrmFormActionsController::get_form_actions( 'email' );
		$action  = $control->prepare_new( $this->factory->form->create() );
		$this->assertSame( 'modern', $this->get_selected_style( $action ), 'A new action starts on the default style.' );

		$action->ID = 123;
		$this->assertSame( 'classic', $this->get_selected_style( $action ), 'A saved action with no style stays Classic.' );

		$action->post_content['plain_text'] = 1;
		$this->assertSame( 'plain', $this->get_selected_style( $action ), 'A saved plain text action stays Plain Text.' );
	}

	/**
	 * @param object $form_action
	 *
	 * @return string
	 */
	private function get_selected_style( $form_action ) {
		$control = FrmFormActionsController::get_form_actions( 'email' );
		$form    = FrmForm::getOne( $form_action->menu_order );

		ob_start();
		$control->form(
			$form_action,
			array(
				'form'       => $form,
				'action_key' => 1,
				'values'     => array( 'fields' => array() ),
			)
		);
		$html = ob_get_clean();

		preg_match( '/id="frm-email-style-value">(.*?)<\/select>/s', $html, $select );
		preg_match( '/value="(\w+)"[^>]*selected=/', $select[1], $option );

		return $option[1];
	}
}
