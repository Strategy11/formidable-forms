import assert from 'node:assert/strict';
import { createRequire } from 'node:module';
import { test } from 'node:test';

const require = createRequire( import.meta.url );

// Field 9 is the summary. Fields 1 and 2 still wait for their settings, field 3 has loaded.
const pendingLogic = { 1: true, 2: false };
const loadedLogicValue = { 3: '' };
const ensured = [];
const refreshed = [];
const shown = [];

const list = {
	set innerHTML( value ) {
		shown.length = 0;
	},
	append: item => shown.push( item.code )
};
const codeList = { getAttribute: () => JSON.stringify( [ 'break', 'summary', '[hide_field][]' ] ) };
const box = { querySelector: () => codeList };
const fieldItems = [ '1', '2', '3' ].map( fid => ( { getAttribute: name => 'data-fid' === name ? fid : null } ) );

globalThis.document = {
	querySelectorAll: () => fieldItems,
	getElementsByClassName: () => [],
	getElementsByName: name => {
		const fieldId = /hide_field_(\d+)/.exec( name )?.[ 1 ];
		return fieldId in loadedLogicValue ? [ { value: loadedLogicValue[ fieldId ] } ] : [];
	},
	getElementById: id => {
		if ( 'frm-calc-list-9' === id ) {
			return list;
		}
		const type = /^field_options_type_(\d+)$/.exec( id );
		return type ? { value: 'text' } : null;
	}
};

globalThis.jQuery = target => ( {
	closest: () => jQuery( 'settings' ),
	find: selector => ( {
		length: 1,
		hasClass: className => box === target && 'frm_js_summary_list' === className,
		val: () => selector.includes( 'frm_fields_submitted' ) ? '9' : 'x',
		is: () => false
	} ),
	val: () => target.value
} );

globalThis.frmDom = {
	a: ( { data } ) => ( { code: data.code } ),
	span: () => ( {} ),
	tag: ( name, { child } ) => child
};
globalThis.wp = { hooks: { applyFilters: ( hook, value ) => value, doAction() {} } };

const builderScreen = {
	pendingFieldHasLogic: fieldId => pendingLogic[ fieldId ],
	// Like the builder, only fields still waiting for their settings are waited on.
	refreshWhenFieldSettingsLoad: fieldIds => refreshed.push( ...fieldIds.filter( fieldId => fieldId in pendingLogic ) )
};

let popCalcFields;
globalThis.frm_admin_js = {};
globalThis.frmAdminBuild = {
	...builderScreen,
	getFieldList: require( '../../js/src/admin/calculationFields.js' )().getFieldList,
	ensureFieldSettings: fieldId => ensured.push( fieldId ),
	registerBuilderFeature( name, feature ) {
		popCalcFields = feature.popCalcFields;
	}
};
const { registerCalcBox } = await import( '../../js/src/admin/pro-compat/calcBox.js' );
registerCalcBox();

test( 'a summary field list reads saved logic from page data instead of loading every field', () => {
	popCalcFields( box, true );

	assert.deepEqual( shown, [ '2', '3' ], 'Field 1 has saved logic, so it is left out.' );
	assert.deepEqual( ensured, [ '3' ], 'Only the field whose panel has loaded is read from its inputs.' );
	assert.deepEqual( refreshed, [], 'Nothing waits for settings, so saving is not held.' );
} );

test( 'a loaded field with logic is still left out', () => {
	loadedLogicValue[ 3 ] = '1';
	popCalcFields( box, true );
	assert.deepEqual( shown, [ '2' ] );
	loadedLogicValue[ 3 ] = '';
} );
