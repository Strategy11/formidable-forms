/**
 * Returns an object that has a value and label for new conditional logic option, for a given option value.
 *
 * @param {number}   fieldId                   Field whose choices are being edited.
 * @param {string}   expectedOption            The expected option value.
 * @param {Function} getChoiceNewValueAndLabel Reads the edited value and label.
 * @return {Object} Object with value and label for the new option.
 */
function getNewConditionalLogicOption( fieldId, expectedOption, getChoiceNewValueAndLabel ) {
	const optionsContainer = document.getElementById( `frm_field_${ fieldId }_opts` );

	const expectedOptionInput = optionsContainer.querySelector( `input[value="${ expectedOption }"]` );

	if ( expectedOptionInput ) {
		return getChoiceNewValueAndLabel( expectedOptionInput );
	}

	return { newValue: expectedOption, newLabel: expectedOption };
}

/**
 * Reorder the conditional logic values that use a field once its logic settings have loaded.
 *
 * Lite's copy for sites whose Pro does not filter frm_reorder_conditional_logic_options yet. Pro keeps its own copy,
 * so a fix to one needs the other too. Deprecate this once the minimum supported Pro version provides the filter.
 *
 * @param {number} fieldId The field whose choices changed.
 * @param {string} type    The field type.
 * @param {Object} context Builder helpers for resolving choices and loading settings.
 * @return {void}
 */
function reorder( fieldId, type, context ) {
	const { builderScreen } = context;
	if ( builderScreen ) {
		// Logic that uses this field may be in settings that haven't loaded. Reorder it once they have.
		builderScreen.whenLogicSettingsLoaded( fieldId, () => reorderConditionalLogicOptions( fieldId, type, context ) );
		return;
	}
	reorderConditionalLogicOptions( fieldId, type, context );
}

/**
 * Match the order of the values offered in the conditional logic that uses a field to its choices.
 *
 * @param {number} fieldId The field whose choices changed.
 * @param {string} type    The field type, passed to the frm_conditional_logic_field_options filter.
 * @param {Object} context Builder helpers for resolving choices and loading settings.
 * @return {void}
 */
function reorderConditionalLogicOptions( fieldId, type, context ) {
	const { builderPage, builderScreen, ensureFieldSettings, getChoiceNewValueAndLabel, prepareLoadedFieldMarkup } = context;
	builderScreen?.materializeAllFieldSettings( prepareLoadedFieldMarkup );
	const rows = builderPage.querySelectorAll( '.frm_logic_row' );
	const rowLength = rows.length;

	const fieldOptions = wp.hooks.applyFilters( 'frm_conditional_logic_field_options', getFieldOptions( fieldId, ensureFieldSettings ), { type, fieldId } );
	const optionLength = fieldOptions.length;

	for ( let rowIndex = 0; rowIndex < rowLength; rowIndex++ ) {
		const row = rows[ rowIndex ];
		const opts = row.querySelector( '.frm_logic_field_opts' );

		if ( opts.value != fieldId ) {
			continue;
		}

		const logicId = row.id.split( '_' )[ 2 ];
		const valueSelect = row.querySelector( `select[name="field_options[hide_opt_${ logicId }][]"]` );

		for ( let optionIndex = optionLength - 1; optionIndex >= 0; optionIndex-- ) {
			const expectedOption = fieldOptions[ optionIndex ];
			let expectedOptionValue = document.getElementById( `frm_field_${ fieldId }_opts` ).querySelector( '.frm_option_key input[type="text"]' )?.value;
			if ( ! expectedOptionValue ) {
				expectedOptionValue = expectedOption;
			}

			const optionMatch = valueSelect.querySelector( `option[value="${ expectedOptionValue }"]` );

			const { newValue, newLabel } = getNewConditionalLogicOption( fieldId, expectedOption, getChoiceNewValueAndLabel );

			const fieldChoices = document.querySelectorAll( `#frm_field_${ fieldId }_opts input[data-value-on-focus]` );
			const expectedChoiceEl = Array.from( fieldChoices ).find( element => element.value === expectedOption );
			if ( expectedChoiceEl ) {
				const oldValue = expectedChoiceEl.dataset.valueOnFocus;
				const hasMatch = oldValue && valueSelect.querySelector( `option[value="${ oldValue }"]` );
				if ( hasMatch ) {
					continue;
				}
			}
			prependValueSelectWithOptionMatch( valueSelect, optionMatch, newValue, newLabel );
		}

		const optionMatch = valueSelect.querySelector( 'option[value=""]' );
		if ( optionMatch !== null ) {
			valueSelect.prepend( optionMatch );
		}
	}
}

function prependValueSelectWithOptionMatch( valueSelect, optionMatch, newValue, newLabel ) {
	if ( optionMatch === null && ! valueSelect.querySelector( `option[value="${ newValue }"]` ) ) {
		optionMatch = frmDom.tag( 'option', { text: newLabel } );
		optionMatch.value = newValue;
	}

	valueSelect.prepend( optionMatch );
}

function getFieldOptions( fieldId, ensureFieldSettings ) {
	ensureFieldSettings( fieldId );
	const options = [];
	const optsContainer = document.getElementById( `frm_field_${ fieldId }_opts` );

	if ( ! optsContainer ) {
		return options;
	}
	const listItems = optsContainer.querySelectorAll( '.frm_single_option' );
	const { length } = listItems;

	for ( let index = 0; index < length; index++ ) {
		const li = listItems[ index ];

		if ( li.classList.contains( 'frm_hidden' ) ) {
			continue;
		}

		const input = li.querySelector( `.field_${ fieldId }_option` );
		options.push( input.value );
	}
	return options;
}

module.exports = reorder;
