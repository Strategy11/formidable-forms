<?php
if ( ! defined( 'ABSPATH' ) ) {
	die( 'You are not allowed to call this page directly.' );
}

class FrmEmailAction extends FrmFormAction {

	public function __construct() {
		$action_ops = array(
			'classes'  => 'frmfont frm_email_solid_icon',
			'active'   => true,
			'event'    => array( 'create' ),
			'limit'    => 99,
			'priority' => 10,
			'color'    => '#3177C7',
		);
		$action_ops = apply_filters( 'frm_email_control_settings', $action_ops );

		parent::__construct( 'email', __( 'Send Email', 'formidable' ), $action_ops );
	}

	/**
	 * @param object $form_action
	 * @param array  $args
	 */
	public function form( $form_action, $args = array() ) {
		extract( $args ); // phpcs:ignore WordPress.PHP.DontExtract

		include FrmAppHelper::plugin_path() . '/classes/views/frm-form-actions/_email_settings.php';
	}

	/**
	 * Creates the email action that a new form gets, in the default Email Style.
	 *
	 * @since x.x
	 *
	 * @param int|string $form_id
	 *
	 * @return int|WP_Error
	 */
	public function create( $form_id ) {
		$this->form_id = $form_id;

		$action = $this->prepare_new();

		$action->post_content['email_style'] = FrmEmailStylesController::get_default_email_style();

		return $this->save_settings( $action );
	}

	/**
	 * @return array
	 */
	public function get_defaults() {
		return array(
			'email_to'      => '[default-email]',
			'cc'            => '',
			'bcc'           => '',
			'from'          => '[sitename] <[default-from-email]>',
			'reply_to'      => '',
			'email_subject' => '',
			'email_message' => '[default-message]',
			'inc_user_info' => 0,
			'plain_text'    => 0,
			'email_style'   => '',
			'event'         => array( 'create' ),
		);
	}

	/**
	 * @return string
	 */
	protected function get_upgrade_text() {
		return __( 'Conditional emails', 'formidable' );
	}
}
