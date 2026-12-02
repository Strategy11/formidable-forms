/**
 * Render the value input for a conditional logic rule after its field is chosen.
 *
 * Lite's copy for sites whose Pro does not filter frm_render_conditional_logic_field_values yet. Pro keeps its own copy,
 * so a fix to one needs the other too. Deprecate this once the minimum supported Pro version provides the filter.
 *
 * @param {Function} fillDropdownOpts Fills a select with a field's choices.
 * @return {void}
 */
function getFieldValues( fillDropdownOpts ) {
	/*jshint validthis:true */
	let isTaxonomy;
	const val = this.value;

	if ( val ) {
		const parentIDs = this.parentNode.id.replace( 'frm_logic_', '' ).split( '_' );
		const fieldID = parentIDs[ 0 ];
		const metaKey = parentIDs[ 1 ];
		const valueField = document.getElementById( `frm_field_id_${ val }` );
		if ( ! valueField ) {
			// The condition checks something other than a field, like an add-on's option. Let the server render its value input.
			window.frmGetFieldValues( val, fieldID, metaKey, this.getAttribute( 'data-type' ) );
			return;
		}

		const valueFieldType = valueField.getAttribute( 'data-ftype' );
		const fill = document.getElementById( `frm_show_selected_values_${ fieldID }_${ metaKey }` );
		const optionName = `field_options[hide_opt_${ fieldID }][]`;
		const optionID = `frm_field_logic_opt_${ fieldID }`;
		let input = false;
		let showSelect = valueFieldType === 'select' || valueFieldType === 'checkbox' || valueFieldType === 'radio';
		const showText = valueFieldType === 'text' || valueFieldType === 'email' || valueFieldType === 'phone' || valueFieldType === 'url' || valueFieldType === 'number';

		if ( showSelect ) {
			isTaxonomy = document.getElementById( `frm_has_hidden_options_${ val }` );
			if ( isTaxonomy ) {
				// get the category options with ajax
				showSelect = false;
			}
		}

		if ( showSelect || showText ) {
			const comparison = document.querySelector( `#frm_logic_${ fieldID }_${ metaKey } [name="field_options[hide_field_cond_${ fieldID }][]"]` ).value;
			fill.innerHTML = '';
			const creatingValuesDropdown = showSelect && ! [ 'LIKE', 'not LIKE', 'LIKE%', '%LIKE' ].includes( comparison );
			if ( creatingValuesDropdown ) {
				input = document.createElement( 'select' );
			} else {
				input = document.createElement( 'input' );
				input.type = 'text';
			}
			input.name = optionName;
			input.id = `${ optionID }_${ metaKey }`;
			fill.append( input );

			if ( creatingValuesDropdown ) {
				const fillField = document.getElementById( input.id );
				fillDropdownOpts( fillField, {
					sourceID: val,
					placeholder: '',
					other: true
				} );
			}
		} else {
			const thisType = this.getAttribute( 'data-type' );
			const callback = () => {
				const event = new CustomEvent( 'frm_logic_options_loaded' );
				event.frmData = { valueFieldType, fieldID, metaKey };
				document.dispatchEvent( event );
			};

			window.frmGetFieldValues( val, fieldID, metaKey, thisType, undefined, callback );
		}
	}
}

module.exports = getFieldValues;
