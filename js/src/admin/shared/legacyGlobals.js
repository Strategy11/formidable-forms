/* exported frm_show_div, frmCheckAll, frmCheckAllLevel, frmGetFieldValues */

/**
 * Global functions called from inline markup printed by PHP views, Pro and add-ons.
 * Keep their names and signatures: they are public.
 */

const { getFieldValues: getLogicFieldValues } = require( '../legacyLogicValues' );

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

window.frmGetFieldValues = getLogicFieldValues;
