<?php
if ( ! defined( 'ABSPATH' ) ) {
	die( 'You are not allowed to call this page directly.' );
}

/**
 * @since 3.0
 */
class FrmFieldPhone extends FrmFieldType {

	/**
	 * @var string
	 *
	 * @since 3.0
	 */
	protected $type = 'phone';

	/**
	 * @var bool
	 *
	 * @since 3.0
	 */
	protected $holds_email_values = true;

	/**
	 * @var bool
	 */
	protected $array_allowed = false;

	/**
	 * @return bool[]
	 */
	protected function field_settings_for_type() {
		return array(
			'size'           => true,
			'clear_on_focus' => true,
			'invalid'        => true,
			'autocomplete'   => true,
		);
	}

	/**
	 * @since 7.1
	 *
	 * @return array<string>
	 */
	protected function get_autocomplete_filter_keys() {
		return array( 'on', 'off', 'tel' );
	}

	/**
	 * Default new phone fields to tel autocomplete. Saved fields without the
	 * setting keep the empty parent default so their output does not change.
	 *
	 * @since 7.1
	 *
	 * @return array
	 */
	protected function extra_field_opts() {
		if ( $this->field ) {
			return array();
		}

		return array(
			'autocomplete' => 'tel',
		);
	}

	/**
	 * @since 6.9
	 *
	 * @param array $args Includes 'field', 'display', and 'values'.
	 *
	 * @return void
	 */
	public function show_primary_options( $args ) {
		$field         = $args['field'];
		$format        = FrmField::get_option( $field, 'format' );
		$custom_format = FrmFieldsHelper::has_custom_input_mask( $field );

		include FrmAppHelper::plugin_path() . '/classes/views/frm-fields/back-end/phone/phone-type.php';
		FrmFieldsController::show_format_option( $field, ! $custom_format );

		parent::show_primary_options( $args );
	}

	/**
	 * Retrieves the HTML for an 'International' option in a dropdown.
	 *
	 * @since 6.9
	 *
	 * @return void Outputs the HTML option tag directly.
	 */
	protected function print_international_option() {
		// phpcs:disable Generic.WhiteSpace.ScopeIndent
		?>
		<option
			value=""
			class="frm_show_upgrade frm_noallow"
			data-upgrade="<?php esc_attr_e( 'International phone field', 'formidable' ); ?>"
			data-medium="international-phone-field"
		>
			<?php esc_html_e( 'International', 'formidable' ); ?>
		</option>
		<?php
		// phpcs:enable Generic.WhiteSpace.ScopeIndent
	}

	/**
	 * @return string
	 */
	protected function html5_input_type() {
		return 'tel';
	}

	/**
	 * @since 4.0.04
	 *
	 * @param array|string $value
	 *
	 * @return void
	 */
	public function sanitize_value( &$value ) {
		FrmAppHelper::sanitize_value( 'sanitize_text_field', $value );
	}
}
