import assert from 'node:assert/strict';
import { createRequire } from 'node:module';
import { test } from 'node:test';

const require = createRequire( import.meta.url );

// Field 5 has choices A and B. Field 7's logic uses field 5, and its settings haven't loaded yet.
const choices = [ 'A', 'B' ].map( value => ( {
	classList: { contains: () => false },
	querySelector: () => ( { value } )
} ) );
const optsContainer = {
	querySelectorAll: () => choices,
	querySelector: () => null
};

const valueSelect = {
	options: [ 'B', 'A', '' ].map( value => ( { value } ) ),
	querySelector( selector ) {
		const [ , value ] = /value="([^"]*)"/.exec( selector );
		return this.options.find( option => option.value === value ) || null;
	},
	prepend( option ) {
		this.options = [ option, ...this.options.filter( item => item !== option ) ];
	}
};
// Field 7's settings panel was materialized beside its preview, outside the save form.
const settingsPanel = { id: 'frm-single-settings-7' };
const logicRow = {
	id: 'frm_logic_7_0',
	querySelector: selector => '.frm_logic_field_opts' === selector ? { value: '5' } : valueSelect,
	closest: selector => '.frm-single-settings' === selector ? settingsPanel : null
};
const saveForm = [];

let logicLoaded = false;
const waiting = [];

globalThis.document = {
	getElementById: id => 'frm_field_5_opts' === id ? optsContainer : null,
	querySelectorAll: () => []
};
globalThis.frmDom = {};
globalThis.wp = { hooks: { applyFilters: ( hook, value ) => value } };

const { adjustConditionalLogicOptionOrders } = require( '../../js/src/admin/fieldChoices.js' )( {
	builderPage: { querySelectorAll: () => logicLoaded ? [ logicRow ] : [] },
	ensureFieldSettings() {},
	moveFieldSettings: panel => panel && ! saveForm.includes( panel ) && saveForm.push( panel ),
	builderScreen: {
		materializeAllFieldSettings() {},
		whenLogicSettingsLoaded: ( fieldId, update ) => waiting.push( { fieldId, update } )
	}
} );

test( 'reordering choices waits for the logic settings that use the field', () => {
	adjustConditionalLogicOptionOrders( '5' );

	assert.equal( waiting.length, 1, 'The reorder waits for the logic panels.' );
	assert.equal( waiting[ 0 ].fieldId, '5' );

	logicLoaded = true;
	waiting[ 0 ].update();
	assert.deepEqual( valueSelect.options.map( option => option.value ), [ '', 'A', 'B' ] );
} );

test( 'a choice updater can replace options after the dependent settings load', t => {
	logicLoaded = false;
	const updated = [];
	t.mock.method( wp.hooks, 'applyFilters', ( hook, value, args ) => {
		if ( 'frm_logic_value_select_updater' !== hook ) {
			return value;
		}

		assert.equal( args.fieldId, '5' );
		assert.equal( args.replaceLogicOptions, true );
		assert.deepEqual( args.fieldOptions, [ 'A', 'B' ] );
		return select => updated.push( select );
	} );

	adjustConditionalLogicOptionOrders( '5', undefined, true );
	assert.deepEqual( updated, [] );
	logicLoaded = true;
	waiting.at( -1 ).update();
	assert.deepEqual( updated, [ valueSelect ] );
} );

test( 'a replaced choice moves the dependent settings into the save form', t => {
	saveForm.length = 0;
	t.mock.method( wp.hooks, 'applyFilters', ( hook, value ) => {
		if ( 'frm_logic_value_select_updater' !== hook ) {
			return value;
		}

		// Like Pro's updater, clear the saved value when its choice was removed.
		return select => {
			select.value = '';
		};
	} );

	logicLoaded = true;
	adjustConditionalLogicOptionOrders( '5', undefined, true );
	waiting.at( -1 ).update();
	assert.equal( valueSelect.value, '' );
	assert.deepEqual( saveForm, [ settingsPanel ], 'The cleared value is posted when the form is saved.' );
} );
