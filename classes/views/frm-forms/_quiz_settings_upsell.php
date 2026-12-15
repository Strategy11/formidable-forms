<?php
/**
 * Show a disabled preview of the Quizzes add-on form settings.
 *
 * Each toggle opens the upgrade modal, or offers to install and activate
 * the Quizzes add-on when the license already includes it.
 *
 * @since 7.2
 *
 * @package Formidable
 */

if ( ! defined( 'ABSPATH' ) ) {
	die( 'You are not allowed to call this page directly.' );
}

$toggle_upsells = array(
	array(
		'id'           => 'frm_quiz_random_questions_upsell',
		'label'        => __( 'Randomize fields', 'formidable' ),
		'help'         => __( 'Show the fields in a random order each time the form is loaded', 'formidable' ),
		'data-upgrade' => __( 'Quizzes', 'formidable' ),
		'data-message' => __( 'Show the fields in a random order each time the form is loaded.', 'formidable' ),
		'data-medium'  => 'form-settings-quiz-random-fields',
		'data-content' => 'quiz-random-fields',
	),
	array(
		'id'           => 'frm_quiz_random_options_upsell',
		'label'        => __( 'Randomize field options', 'formidable' ),
		'help'         => __( 'Change the order of options in a field with multiple options (radio, checkbox, select)', 'formidable' ),
		'data-upgrade' => __( 'Quizzes', 'formidable' ),
		'data-message' => __( 'Change the order of options in a field with multiple options (radio, checkbox, select).', 'formidable' ),
		'data-medium'  => 'form-settings-quiz-random-options',
		'data-content' => 'quiz-random-options',
	),
);

$quiz_addon = FrmAddonsController::install_link( 'quizzes' );
$quiz_plan  = FrmFormsHelper::get_plan_required( $quiz_addon );
$shared     = array();

if ( isset( $quiz_addon['url'] ) ) {
	$shared['data-oneclick'] = json_encode( $quiz_addon );
}

if ( $quiz_plan && 'free' !== $quiz_plan ) {
	$shared['data-requires'] = $quiz_plan;
}
?>
<!-- Start: Quiz settings upsell -->
<h3 class="frm-h-stack-xs frm-mt-xs">
	<span><?php esc_html_e( 'Quiz Settings', 'formidable' ); ?></span>
	<?php FrmAppHelper::tooltip_icon( __( 'Choose randomization settings for your form fields.', 'formidable' ), array( 'class' => 'frm-flex' ) ); ?>
</h3>

<div class="frm_grid_container">
	<?php
	foreach ( $toggle_upsells as $upsell ) {
		$toggle_id     = $upsell['id'];
		$toggle_params = array_merge( $upsell, $shared );
		unset( $toggle_params['id'], $toggle_params['label'], $toggle_params['help'] );
		$toggle_params['class'] = 'frm_form_field frm-h-stack-xs frm_show_upgrade';
		?>
		<div <?php FrmAppHelper::array_to_html_params( $toggle_params, true ); ?>>
			<?php
			FrmHtmlHelper::toggle(
				$toggle_id,
				$toggle_id,
				array(
					'div_class' => 'with_frm_style frm_toggle',
					'checked'   => false,
					'echo'      => true,
					'disabled'  => true,
				)
			);
			?>
			<label id="<?php echo esc_attr( $toggle_id ); ?>_label" for="<?php echo esc_attr( $toggle_id ); ?>" class="frm_noallow">
				<?php echo esc_html( $upsell['label'] ); ?>
			</label>
			<?php FrmAppHelper::tooltip_icon( $upsell['help'], array( 'class' => 'frm-inline-flex' ) ); ?>
		</div>
		<?php
	}//end foreach
	?>
</div>
<!-- End: Quiz settings upsell -->
