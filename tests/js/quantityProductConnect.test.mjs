/* oxlint-disable import/no-nodejs-modules -- Tests run with the Node test runner. */
import assert from 'node:assert/strict';
import { createRequire } from 'node:module';
import { test } from 'node:test';

const require = createRequire( import.meta.url );

const addedField = type => ( {
	getAttribute: () => type,
	querySelector: () => null,
	querySelectorAll: () => [],
	dataset: {},
	classList: { add() {}, remove() {} },
} );
const quantity = { dataset: { fid: '7' } };
let newField;

globalThis.jQuery = () => ( { length: 0, closest: () => ( { length: 0 } ) } );
globalThis.frmDom = { tag: () => ( {} ), div: () => ( { querySelectorAll: () => [] } ) };
globalThis.wp = {
	i18n: { __: text => text, sprintf: text => text },
	hooks: { applyFilters: ( name, value ) => value, doAction() {} },
};
globalThis.document = {
	getElementById: () => newField,
	querySelector: () => null,
	dataset: {},
	querySelectorAll: () => [],
	querySelectorAll: () => [],
};
globalThis.setTimeout = () => {};
globalThis.document.dispatchEvent = () => {};

const createFieldActions = require( '../../js/src/admin/builder/fieldActions.js' );

/**
 * Adds a field to a form that already has a Quantity field.
 *
 * @param {string} type The type of the added field.
 * @return {Array} The settings loads and connect attempts, in order.
 */
function addField( type ) {
	const calls = [];
	newField = addedField( type );
	const actions = createFieldActions( {
		$newFields: { 0: { querySelectorAll: () => [ quantity ] } },
		ensureFieldSettings: fieldId => calls.push( `load ${ fieldId }` ),
		fieldUpdated() {},
		initiateMultiselect() {},
		deselectFields() {},
		fieldsContainer: { classList: { remove() {} } },
		unselectFieldGroups() {},
		updateFieldGroupControls() {},
		maybeHideQuantityProductFieldOption() {},
	}, {
		dragDrop: { setupSortable() {}, addClass() {} },
		fieldOptions: { maybeSetProductField: field => calls.push( field === quantity ? 'connect 7' : 'connect new' ) },
		fieldEditor: { updateFieldOrder() {} },
		fieldLoading: {},
		fieldPreview: {},
	} );
	actions.afterAddField( 'id="frm_field_id_9"', false );
	return calls;
}

test( 'adding a Product field connects the Quantity field that was added before it', () => {
	assert.deepEqual( addField( 'product' ), [ 'load 7', 'connect 7' ] );
} );

test( 'adding another type of field leaves the Quantity field alone', () => {
	assert.deepEqual( addField( 'text' ), [] );
} );
