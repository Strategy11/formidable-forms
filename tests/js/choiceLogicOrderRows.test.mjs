import assert from 'node:assert/strict';
import { createRequire } from 'node:module';
import { test } from 'node:test';

const require = createRequire( import.meta.url );

/**
 * Builds a fake builder for field 5. The choice list starts with the hidden template row the builder keeps
 * for new choices (its key is "New Option"), followed by the real choices in `choices` order.
 *
 * @param {Array<{label: string, key: string, valueOnFocus?: string}>} choices      The visible choices, top to bottom.
 * @param {Array<string>}                                              selectValues The values of the logic dropdown, top to bottom.
 * @return {{ reorder: Function, values: Function }} Helpers to run the reorder and read the dropdown.
 */
function setup( choices, selectValues ) {
	const rowFor = ( { label, key, valueOnFocus }, hidden = false ) => {
		const labelInput = { value: label, dataset: valueOnFocus ? { valueOnFocus } : {} };
		const keyInput = { value: key };
		return {
			hidden,
			labelInput,
			classList: { contains: name => 'frm_hidden' === name && hidden },
			querySelector: selector => {
				if ( '.field_5_option' === selector ) {
					return labelInput;
				}
				return '.frm_option_key input[type="text"]' === selector ? keyInput : null;
			}
		};
	};

	const template = rowFor( { label: 'New Option', key: 'New Option' }, true );
	const rows = [ template, ...choices.map( choice => rowFor( choice ) ) ];

	const valueSelect = {
		options: selectValues.map( value => ( { value } ) ),
		querySelector( selector ) {
			const [ , value ] = /value="([^"]*)"/.exec( selector );
			return this.options.find( option => option.value === value ) || null;
		},
		prepend( option ) {
			if ( option ) {
				this.options = [ option, ...this.options.filter( item => item !== option ) ];
			}
		}
	};
	const logicRow = {
		id: 'frm_logic_7_0',
		querySelector: selector => '.frm_logic_field_opts' === selector ? { value: '5' } : valueSelect
	};

	// The first key input in the list is the template row's, like in the real builder.
	const optsContainer = {
		querySelectorAll: selector => '.frm_single_option' === selector ? rows : [],
		querySelector: selector => '.frm_option_key input[type="text"]' === selector ? template.querySelector( selector ) : null
	};

	globalThis.document = {
		getElementById: id => 'frm_field_5_opts' === id ? optsContainer : null,
		querySelectorAll: selector => {
			if ( selector.includes( 'input[data-value-on-focus]' ) ) {
				return rows.map( row => row.labelInput ).filter( input => input.dataset.valueOnFocus );
			}
			if ( selector.includes( '.frm_single_option:not(.frm_hidden)' ) ) {
				return rows.filter( row => ! row.hidden );
			}
			return [];
		}
	};
	globalThis.frmDom = {};
	globalThis.wp = { hooks: { applyFilters: ( hook, value ) => value } };

	const { adjustConditionalLogicOptionOrders } = require( '../../js/src/admin/fieldChoices.js' )( {
		builderPage: { querySelectorAll: () => [ logicRow ] },
		ensureFieldSettings() {}
	} );

	return {
		reorder: () => adjustConditionalLogicOptionOrders( '5' ),
		values: () => valueSelect.options.map( option => option.value )
	};
}

test( 'dragging choices into a new order reorders the logic value list', () => {
	const { reorder, values } = setup(
		[ { label: 'No', key: 'No' }, { label: 'Yes', key: 'Yes' } ],
		[ '', 'Yes', 'No' ]
	);

	reorder();

	assert.deepEqual( values(), [ '', 'No', 'Yes' ] );
} );

test( 'dragging choices reorders by saved value when separate values are used', () => {
	const { reorder, values } = setup(
		[ { label: 'No', key: 'n' }, { label: 'Yes', key: 'y' } ],
		[ '', 'y', 'n' ]
	);

	reorder();

	assert.deepEqual( values(), [ '', 'n', 'y' ] );
} );

test( 'a renamed new choice keeps its place between its neighbours', () => {
	// Maybe was added below Yes and renamed from "New Option"; its dropdown option still has the old value.
	const { reorder, values } = setup(
		[ { label: 'Yes', key: 'Yes' }, { label: 'Maybe', key: 'Maybe', valueOnFocus: 'New Option' }, { label: 'No', key: 'No' } ],
		[ '', 'Yes', 'No', 'New Option' ]
	);

	reorder();

	assert.deepEqual( values(), [ '', 'Yes', 'New Option', 'No' ] );
} );

test( 'a renamed new choice whose old value matches the next new choice keeps its own option', () => {
	// Kinda was renamed from "New Option" and still remembers that value; a second new choice was then added.
	const { reorder, values } = setup(
		[ { label: 'Yes', key: 'Yes' }, { label: 'Kinda', key: 'Kinda', valueOnFocus: 'New Option' }, { label: 'New Option', key: 'New Option' } ],
		[ '', 'New Option', 'Yes', 'Kinda' ]
	);

	reorder();

	assert.deepEqual( values(), [ '', 'Yes', 'Kinda', 'New Option' ] );
} );
