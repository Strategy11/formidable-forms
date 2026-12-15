/**
 * Bootstrap multiselect dropdowns (.frm_multiselect), including the "Everyone" option in role selects.
 */

const { hydrateBuilderSelect } = require( '../sharedSelectOptions' );

/**
 * @param {Array|Element|jQuery} [container] Limit the set up to the multiselects inside this,
 *                                           instead of every multiselect in the page.
 */
function initiateMultiselect( container ) {
	// A field's own settings panel (.frm-single-settings) stays hidden until it's clicked, so a
	// still-hidden panel's multiselect is skipped here and initiated later, when its panel is
	// shown (showFieldOptions) - regardless of whether this run is scoped to a container (e.g.
	// newly ajax-loaded fields) or the whole page.
	const $multiselect = ( container ? jQuery( container ).find( '.frm_multiselect' ) : jQuery( '.frm_multiselect' ) )
		.not( '.frm-single-settings.frm_hidden .frm_multiselect' );

	$multiselect.toArray().forEach( hydrateBuilderSelect );
	$multiselect.hide().each( frmDom.bootstrap.multiselect.init );
}

/**
 * Open a multiselect when its label is clicked.
 *
 * @return {void}
 */
function addMultiselectLabelListener() {
	const clickListener = e => {
		if ( 'LABEL' !== e.target.nodeName ) {
			return;
		}

		const labelFor = e.target.getAttribute( 'for' );
		if ( ! labelFor ) {
			return;
		}

		const input = document.getElementById( labelFor );
		if ( ! input || ! input.nextElementSibling ) {
			return;
		}

		const buttonToggle = input.nextElementSibling.querySelector( 'button.dropdown-toggle.multiselect' );
		if ( ! buttonToggle ) {
			return;
		}

		const triggerMultiselectClick = () => buttonToggle.click();
		setTimeout( triggerMultiselectClick, 0 );
	};
	document.addEventListener( 'click', clickListener );
}

function onEveryoneOptionSelected( $select ) {
	$select.val( '' );
	$select.next( '.btn-group' ).find( '.multiselect-container input[value!=""]' ).prop( 'checked', false );
}

function unselectEveryoneOptionIfSelected( $select ) {
	const selectedValues = $select.val();

	if ( selectedValues === null ) {
		$select.next( '.btn-group' ).find( '.multiselect-container input[value=""]' ).prop( 'checked', true );
		onEveryoneOptionSelected( $select );
		return;
	}

	const index = selectedValues.indexOf( '' );
	if ( index >= 0 ) {
		selectedValues.splice( index, 1 );
		$select.val( selectedValues );
		$select.next( '.btn-group' ).find( '.multiselect-container input[value=""]' ).prop( 'checked', false );
	}
}

/**
 * Keep "Everyone" (the empty value) and specific roles from being selected together.
 * Runs as a multiselect onChange callback, with the select as `this`.
 *
 * @param {jQuery}      element The changed option, from the multiselect plugin.
 * @param {HTMLElement} option  The changed option element.
 * @return {void}
 */
function adjustVisibilityValuesForEveryoneValues( element, option ) {
	if ( '' === option.getAttribute( 'value' ) ) {
		onEveryoneOptionSelected( jQuery( this ) );
	} else {
		unselectEveryoneOptionIfSelected( jQuery( this ) );
	}
}

module.exports = {
	addMultiselectLabelListener,
	adjustVisibilityValuesForEveryoneValues,
	initiateMultiselect,
};
