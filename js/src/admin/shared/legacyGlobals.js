/* exported frm_show_div, frmCheckAll, frmCheckAllLevel, frmGetFieldValues */

/**
 * Global functions called from inline markup printed by PHP views, Pro and add-ons.
 * Keep their names and signatures: they are public.
 */

window.frm_show_div = ( div, value, showIf, classId ) => {
	if ( value == showIf ) {
		jQuery( classId + div ).fadeIn( 'slow' ).css( 'visibility', 'visible' );
	} else {
		jQuery( classId + div ).fadeOut( 'slow' );
	}
};

window.frmCheckAll = ( checked, n ) => {
	jQuery( `input[name^="${ n }"]` ).prop( 'checked', Boolean( checked ) );
};

window.frmCheckAllLevel = ( checked, n, level ) => {
	const $kids = jQuery( `.frm_catlevel_${ level }` ).children( '.frm_checkbox' ).children( 'label' );
	$kids.children( `input[name^="${ n }"]` ).prop( 'checked', Boolean( checked ) );
};

window.frmGetFieldValues = ( fieldId, cur, rowNumber, fieldType, htmlName, callback ) => {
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
};
