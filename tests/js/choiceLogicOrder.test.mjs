import assert from 'node:assert/strict';
import { createRequire } from 'node:module';
import { test } from 'node:test';

const require = createRequire( import.meta.url );

// Field 5 has choices A and B. Field 7's logic uses field 5, and its settings haven't loaded yet.
const choices = [ 'A', 'B' ].map( value => ( {
	classList: { contains: () => false },
	querySelector: selector => selector.includes( 'frm_option_key' ) ? null : { value }
} ) );
const optsContainer = {
	querySelectorAll: selector => selector.includes( 'data-value-on-focus' ) ? [] : choices,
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
const logicRow = {
	id: 'frm_logic_7_0',
	querySelector: selector => '.frm_logic_field_opts' === selector ? { value: '5' } : valueSelect
};

let logicLoaded = false;
const waiting = [];

globalThis.document = {
	getElementById: id => 'frm_builder_page' === id ? { querySelectorAll: () => logicLoaded ? [ logicRow ] : [] } : optsContainer,
	querySelectorAll: () => []
};
globalThis.frmDom = {};
globalThis.wp = { hooks: { applyFilters: ( hook, value ) => value } };

let syncFeature;
globalThis.frmAdminBuild = {
	ensureFieldSettings() {},
	materializeLogicFieldSettings() {},
	registerBuilderFeature( name, feature ) {
		syncFeature = feature;
	}
};
const { registerLogicOptionSync } = await import( '../../js/src/admin/pro-compat/logicOptionSync.js' );
registerLogicOptionSync();

const { adjustConditionalLogicOptionOrders } = require( '../../js/src/admin/fieldChoices.js' )( {
	callBuilderFeature: ( name, method, ...args ) => syncFeature[ method ]( ...args ),
	ensureFieldSettings() {},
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
