/**
 * Lite's copy of the request that loads a conditional logic rule's value input, for sites whose Pro
 * does not filter frm_load_conditional_logic_values yet. Pro keeps its own copy, so a fix to one needs
 * the other too. Deprecate this once the minimum supported Pro version provides the filter.
 *
 * @param {string}   fieldId   The field or option the rule checks.
 * @param {string}   cur       The field or action that owns the rule.
 * @param {string}   rowNumber The rule's row number.
 * @param {string}   fieldType The type of the field the rule checks.
 * @param {string}   htmlName  The name for the value input.
 * @param {Function} callback  Runs after the value input is in place.
 * @return {void}
 */
function loadLogicValues( fieldId, cur, rowNumber, fieldType, htmlName, callback ) {
	if ( ! fieldId ) {
		return;
	}

	// Send the row's comparison, so the value input can match it.
	const comparison = document.querySelector( `#frm_logic_${ cur }_${ rowNumber } [name*="hide_field_cond"]` )?.value ?? '';

	jQuery.ajax( {
		type: 'POST', url: ajaxurl,
		data: `action=frm_get_field_values&current_field=${ cur }&field_id=${ encodeURIComponent( fieldId ) }&name=${ htmlName }&t=${ fieldType }&form_action=${ jQuery( 'input[name="frm_action"]' ).val() }&comparison=${ encodeURIComponent( comparison ) }&nonce=${ frmGlobal.nonce }`,
		success( msg ) {
			document.getElementById( `frm_show_selected_values_${ cur }_${ rowNumber }` ).innerHTML = msg;

			if ( 'function' === typeof callback ) {
				callback();
			}
		}
	} );
}

/**
 * Load the value input for a conditional logic rule, through Pro's loader when it provides one.
 *
 * @param {...*} args The arguments loadLogicValues takes.
 * @return {void}
 */
function getFieldValues( ...args ) {
	const load = wp.hooks.applyFilters( 'frm_load_conditional_logic_values', loadLogicValues );
	load( ...args );
}

module.exports = { getFieldValues, loadLogicValues };
