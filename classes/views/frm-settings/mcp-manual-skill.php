<?php
/**
 * The manual skill download in the MCP section of the global settings page.
 *
 * Rendered with the section, and again over AJAX once the latest release has
 * been read, so it is a partial of its own.
 *
 * @package Formidable
 *
 * @var string $skill_url       Link the Download Skill button points at, nonced through admin-post.php.
 * @var bool   $skill_is_stale  Whether a release has come out since this user last downloaded the skill.
 * @var string $skill_status    Escaped release summary HTML.
 * @var bool   $release_pending Whether the latest release still has to be read, once the MCP tab is shown.
 */

if ( ! defined( 'ABSPATH' ) ) {
	die( 'You are not allowed to call this page directly.' );
}

$manual_skill_attrs = array(
	'id'    => 'frm_mcp_manual_skill',
	'class' => 'frm-mcp-disclosure frm-mcp-manual-skill',
);

if ( $skill_is_stale ) {
	$manual_skill_attrs['open'] = 'open';
}

if ( $release_pending ) {
	// The release is read over AJAX by settings.js, which swaps this block for the result.
	$manual_skill_attrs['data-release-pending'] = '1';
}
?>
<details<?php FrmAppHelper::array_to_html_params( $manual_skill_attrs, true ); ?>>
	<summary>
		<svg class="frmsvg frm-mcp-disclosure-chevron" aria-hidden="true" focusable="false"><use href="#frm_arrowdown6_icon"></use></svg>
		<?php esc_html_e( 'Install the skill manually', 'formidable' ); ?>
		<?php if ( $skill_is_stale ) { ?>
			<span class="frm-meta-tag frm-orange-tag"><?php esc_html_e( 'Update available', 'formidable' ); ?></span>
		<?php } ?>
	</summary>
	<p class="frm-mcp-manual-skill-row">
		<a href="<?php echo esc_url( $skill_url ); ?>" class="button frm-button-secondary frm-button-sm frm-with-icon">
			<?php FrmAppHelper::icon_by_class( 'frmfont frm_file_download_icon', array( 'aria-hidden' => 'true' ) ); ?>
			<?php echo $skill_is_stale ? esc_html__( 'Download the skill update', 'formidable' ) : esc_html__( 'Download the skill', 'formidable' ); ?>
		</a>
		<?php if ( $skill_status ) { ?>
			<span class="frm-mcp-note"><?php echo wp_kses_post( $skill_status ); ?></span>
		<?php } ?>
	</p>
</details>
