/**
 * Small lookups on builder fields and their choices.
 */

/**
 * @param {number | string} fieldId
 * @return {boolean} True if the field is a product field.
 */
function isProductField( fieldId ) {
	const field = document.getElementById( `frm_field_id_${ fieldId }` );
	if ( ! field ) {
		return false;
	}
	return 'product' === field.getAttribute( 'data-type' );
}

/**
 * Returns an object that has the new value and label, when a field choice is changed.
 *
 * @param {HTMLElement} choiceElement The changed choice element.
 * @return {Object} Object with newValue and newLabel properties.
 */
function getChoiceNewValueAndLabel( choiceElement ) {
	const singleOptionContainer = choiceElement.closest( '.frm_single_option' );

	if ( choiceElement.parentElement.classList.contains( 'frm_single_option' ) ) { // label changed
		return {
			newValue: singleOptionContainer.querySelector( '.frm_option_key input[type="text"]' ).value,
			newLabel: choiceElement.value,
		};
	}

	// saved value changed
	return {
		newValue: choiceElement.value,
		newLabel: singleOptionContainer.querySelector( 'input[type="text"]' ).value,
	};
}

module.exports = {
	getChoiceNewValueAndLabel,
	isProductField,
};
