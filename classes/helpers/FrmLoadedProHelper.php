<?php
if ( ! defined( 'ABSPATH' ) ) {
	die( 'You are not allowed to call this page directly.' );
}

/**
 * Checks for Pro features that only work once Pro has loaded.
 *
 * Pro's classes are available whenever Pro is active, but Pro only adds its hooks when the
 * license is authorized. Without those hooks a Pro method can exist while Pro is not handling
 * the feature, so Lite should use its own fallback instead.
 *
 * License, update and version checks have to work while Pro is not authorized, so they keep
 * using is_callable() and class_exists() directly.
 *
 * @since 7.3
 */
class FrmLoadedProHelper {

	/**
	 * Whether each form has a field type that is shown differently without Pro, by form ID.
	 * A page can show the same form more than once, so each form is only checked once.
	 *
	 * @since 7.3
	 *
	 * @var array<int, bool>
	 */
	private static $forms_with_pro_field_types = array();

	/**
	 * Check if a Pro function can be used.
	 *
	 * @since 7.3
	 *
	 * @param array|string $pro_callable The Pro function, such as 'FrmProFormState::get_from_request'.
	 *
	 * @return bool
	 */
	public static function is_callable( $pro_callable ) {
		if ( ! FrmAppHelper::pro_is_installed() ) {
			return false;
		}

		return is_callable( $pro_callable );
	}

	/**
	 * Check if a Pro class can be used.
	 *
	 * @since 7.3
	 *
	 * @param string $pro_class The Pro class name, such as 'FrmProEntriesHelper'.
	 *
	 * @return bool
	 */
	public static function class_exists( $pro_class ) {
		if ( ! FrmAppHelper::pro_is_installed() ) {
			return false;
		}

		return class_exists( $pro_class );
	}

	/**
	 * Check if the Views add-on is installed and loaded through Pro.
	 *
	 * @since 7.3
	 *
	 * @return bool
	 */
	public static function views_is_installed() {
		if ( ! self::is_callable( 'FrmProAppHelper::views_is_installed' ) ) {
			return false;
		}

		return FrmProAppHelper::views_is_installed();
	}

	/**
	 * Check if Pro is active but did not load because its license is not authorized.
	 *
	 * @since 7.3
	 *
	 * @return bool
	 */
	public static function is_turned_off_by_license() {
		if ( ! FrmAppHelper::pro_is_included() || FrmAppHelper::pro_is_installed() ) {
			return false;
		}

		// Pro registers its autoloader before it checks the license. Without it, Pro did not load for
		// another reason, like needing a newer version of Lite, and shows its own notice for that.
		return class_exists( 'FrmProHooksController' );
	}

	/**
	 * Tell a user who can manage the license that this form's Pro fields are turned off.
	 * Without Pro, fields like Dynamic fields are shown as plain text inputs.
	 *
	 * @since 7.3
	 *
	 * @param stdClass $form The form being shown.
	 *
	 * @return void
	 */
	public static function maybe_show_turned_off_notice( $form ) {
		if ( ! self::is_turned_off_by_license() ) {
			return;
		}

		if ( ! current_user_can( 'frm_change_settings' ) ) {
			// Only users who can fix the license see the notice.
			return;
		}

		if ( ! self::form_has_pro_field_types( (int) $form->id ) ) {
			return;
		}

		$license_url = admin_url( 'admin.php?page=formidable-settings' );
		include FrmAppHelper::plugin_path() . '/classes/views/frm-forms/pro-disabled-notice.php';
	}

	/**
	 * Check if a form, or a repeater in it, has a field type that is shown differently without Pro.
	 *
	 * @since 7.3
	 *
	 * @param int $form_id The form ID.
	 *
	 * @return bool
	 */
	private static function form_has_pro_field_types( $form_id ) {
		if ( ! isset( self::$forms_with_pro_field_types[ $form_id ] ) ) {
			self::$forms_with_pro_field_types[ $form_id ] = self::check_for_pro_field_types( $form_id );
		}

		return self::$forms_with_pro_field_types[ $form_id ];
	}

	/**
	 * Check the fields of a form and of its repeaters for a field type that is shown differently without Pro.
	 *
	 * @since 7.3
	 *
	 * @param int $form_id The form ID.
	 *
	 * @return bool
	 */
	private static function check_for_pro_field_types( $form_id ) {
		// Repeater fields are saved in a child form, so include them.
		$fields      = FrmField::get_all_for_form( $form_id, '', 'exclude', 'include' );
		$field_types = array_unique( wp_list_pluck( $fields, 'type' ) );
		$pro_fields  = FrmField::pro_field_selection();

		// Lite shows these itself. Old Lite types, like website and image, are left out too, since they still work.
		FrmField::remove_moved_field_types_from_pro( $pro_fields );

		return (bool) array_intersect( $field_types, array_keys( $pro_fields ) );
	}
}
