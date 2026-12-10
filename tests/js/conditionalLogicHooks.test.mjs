import assert from 'node:assert/strict';
import { createRequire } from 'node:module';
import { afterEach, test } from 'node:test';

const require = createRequire( import.meta.url );

// Filters registered by a test, as hook name => callback. Actions fired, as [ hook, ...args ].
const filters = new Map();
const actions = [];
const requests = [];

// Elements by id, and the wrapped elements jQuery finds by selector.
let elements = {};
let jQueryTargets = {};

globalThis.window = globalThis;
globalThis.ajaxurl = '/wp-admin/admin-ajax.php';
globalThis.frmGlobal = { nonce: 'nonce' };
globalThis.frmDom = { tag: () => ( {} ), div: () => ( {} ) };
globalThis.wp = {
	i18n: { __: text => text, sprintf: text => text },
	hooks: {
		applyFilters: ( hook, value, ...args ) => filters.has( hook ) ? filters.get( hook )( value, ...args ) : value,
		doAction: ( hook, ...args ) => actions.push( [ hook, ...args ] ),
		addAction() {},
		addFilter() {}
	}
};
globalThis.document = {
	getElementById: id => elements[ id ] ?? null,
	querySelector: () => ( { value: '==' } ),
	createElement: tagName => ( { tagName } )
};

/**
 * A stand-in for the jQuery calls the logic code chains.
 *
 * @param {Object|string} target The wrapped element, or a selector.
 * @return {Object} The chainable wrapper.
 */
globalThis.jQuery = target => {
	const wrapped = 'string' === typeof target ? jQueryTargets[ target ] : target;
	const api = {
		closest: () => api,
		find: () => api,
		val: () => '',
		toggleClass: () => api,
		html: () => api,
		show: () => api,
		data: key => wrapped?.data?.[ key ],
		get: () => wrapped
	};
	return api;
};
globalThis.jQuery.ajax = options => requests.push( options );

const { getFieldValues, loadLogicValues } = require( '../../js/src/admin/legacyLogicValues.js' );
const delegateConditionalLogic = require( '../../js/src/admin/builder/conditionalLogicHandlers.js' );
const legacyFieldValues = require( '../../js/src/admin/builder/legacyLogicFieldValues.js' );
const createConditionalLogic = require( '../../js/src/admin/builder/conditionalLogic.js' );
const createFieldPreview = require( '../../js/src/admin/builder/fieldPreview.js' );
const createFieldChoices = require( '../../js/src/admin/fieldChoices.js' );

afterEach( () => {
	filters.clear();
	actions.length = 0;
	requests.length = 0;
	elements = {};
	jQueryTargets = {};
	delete window.frmGetFieldValues;
} );

test( 'frm_load_conditional_logic_values replaces the value loader', () => {
	const calls = [];
	filters.set( 'frm_load_conditional_logic_values', fallback => {
		assert.equal( fallback, loadLogicValues, 'The filter receives Lite\'s loader.' );
		return ( ...args ) => calls.push( args );
	} );

	const callback = () => {};
	getFieldValues( '5', '7', '2', 'select', 'hide_opt', callback );

	assert.deepEqual( calls, [ [ '5', '7', '2', 'select', 'hide_opt', callback ] ] );
	assert.equal( requests.length, 0, 'Lite\'s request is not sent.' );
} );

test( 'without a filter, Lite loads the value input over ajax', () => {
	const fill = { innerHTML: '' };
	elements.frm_show_selected_values_7_2 = fill;
	let called = false;

	getFieldValues( '', '7', '2', 'select', 'hide_opt' );
	assert.equal( requests.length, 0, 'No request without a field.' );

	getFieldValues( '5', '7', '2', 'select', 'hide_opt', () => {
		called = true;
	} );

	assert.equal( requests.length, 1 );
	assert.match( requests[ 0 ].data, /action=frm_get_field_values&current_field=7&field_id=5&/ );
	assert.match( requests[ 0 ].data, /comparison=%3D%3D/ );

	requests[ 0 ].success( '<select></select>' );
	assert.equal( fill.innerHTML, '<select></select>' );
	assert.ok( called, 'The callback runs once the input is in place.' );
} );

test( 'frm_builder_conditional_logic_factory overrides the builder handlers it returns', () => {
	const fallback = {
		addFieldLogicRow: () => 'lite add',
		onOptionTextBlur: () => 'lite blur'
	};
	const built = [];
	const handlers = delegateConditionalLogic( fallback, factory => {
		built.push( factory );
		return factory();
	} );

	assert.deepEqual( Object.keys( handlers ), [ 'addFieldLogicRow', 'onOptionTextBlur' ] );
	assert.equal( handlers.addFieldLogicRow(), 'lite add', 'Lite handles the event with no factory.' );

	// Registered after Lite bound its listeners, the way Pro can load later.
	const factory = () => ( {
		addFieldLogicRow( arg ) {
			return `pro add ${ this.id } ${ arg }`;
		}
	} );
	filters.set( 'frm_builder_conditional_logic_factory', () => factory );

	assert.equal( handlers.addFieldLogicRow.call( { id: 'trigger' }, 'arg' ), 'pro add trigger arg' );
	assert.equal( handlers.onOptionTextBlur(), 'lite blur', 'Handlers the factory leaves out stay with Lite.' );
	assert.equal( built.length, 1, 'The factory builds its handlers once.' );

	filters.delete( 'frm_builder_conditional_logic_factory' );
	assert.equal( handlers.addFieldLogicRow(), 'lite add', 'Lite takes over again when the factory is removed.' );
} );

test( 'frm_render_conditional_logic_field_values replaces the rule value renderer', () => {
	const fillDropdownOpts = () => {};
	const { getFieldValues: renderFieldValues } = createFieldPreview( { fillDropdownOpts }, {} );
	const rendered = [];
	filters.set( 'frm_render_conditional_logic_field_values', fallback => {
		assert.equal( fallback, legacyFieldValues, 'The filter receives Lite\'s renderer.' );
		return function( fill ) {
			rendered.push( [ this, fill ] );
		};
	} );

	const ruleField = { value: '5' };
	renderFieldValues.call( ruleField );

	assert.deepEqual( rendered, [ [ ruleField, fillDropdownOpts ] ] );
} );

test( 'Lite renders a text input for a text field rule', () => {
	const fill = {
		innerHTML: 'old',
		children: [],
		append( input ) {
			this.children.push( input );
		}
	};
	elements.frm_field_id_5 = { getAttribute: () => 'text' };
	elements.frm_show_selected_values_7_2 = fill;

	legacyFieldValues.call( { value: '5', parentNode: { id: 'frm_logic_7_2' } }, () => {} );

	assert.equal( fill.innerHTML, '' );
	assert.deepEqual( fill.children, [ { tagName: 'input', type: 'text', name: 'field_options[hide_opt_7][]', id: 'frm_field_logic_opt_7_2' } ] );
} );

test( 'Lite fills a value dropdown for a choice field rule', () => {
	const fill = {
		append( input ) {
			elements[ input.id ] = input;
		}
	};
	elements.frm_field_id_5 = { getAttribute: () => 'radio' };
	elements.frm_show_selected_values_7_2 = fill;
	const filled = [];

	legacyFieldValues.call( { value: '5', parentNode: { id: 'frm_logic_7_2' } }, ( field, atts ) => filled.push( [ field.tagName, atts ] ) );

	assert.deepEqual( filled, [ [ 'select', { sourceID: '5', placeholder: '', other: true } ] ] );
} );

test( 'Lite asks the server for the value input of a rule on something other than a field', () => {
	const loads = [];
	window.frmGetFieldValues = ( ...args ) => loads.push( args );

	legacyFieldValues.call( { value: 'addon_option', parentNode: { id: 'frm_logic_7_2' }, getAttribute: () => 'action' }, () => {} );

	assert.deepEqual( loads, [ [ 'addon_option', '7', '2', 'action' ] ] );
} );

test( 'frm_reorder_conditional_logic_options replaces the choice reordering', () => {
	const builderScreen = {
		whenLogicSettingsLoaded() {
			assert.fail( 'Lite\'s reorder does not run.' );
		}
	};
	const { adjustConditionalLogicOptionOrders } = createFieldChoices( { builderScreen } );
	const reorders = [];
	filters.set( 'frm_reorder_conditional_logic_options', () => ( fieldId, type, context ) => reorders.push( [ fieldId, type, context ] ) );

	adjustConditionalLogicOptionOrders( '5', 'radio' );

	assert.equal( reorders.length, 1 );
	assert.deepEqual( reorders[ 0 ].slice( 0, 2 ), [ '5', 'radio' ] );
	assert.equal( reorders[ 0 ][ 2 ].builderScreen, builderScreen, 'The reorder gets the builder helpers.' );
} );

test( 'frm_builder_source_fields_changed fires when a Lookup or Dynamic field\'s source form changes', () => {
	const { updateGetValueFieldSelection } = createConditionalLogic( {}, {} );
	const fieldSelect = { options: [ 'old', 'stale' ], innerHTML: '' };
	elements.get_values_field_9 = fieldSelect;
	const sourceForm = { id: 'get_values_form_9', value: '', getAttribute: () => 'lookup' };

	updateGetValueFieldSelection.call( sourceForm );
	assert.deepEqual( actions, [ [ 'frm_builder_source_fields_changed', '9', [] ] ], 'Clearing the form clears the source fields.' );

	actions.length = 0;
	sourceForm.value = '3';
	updateGetValueFieldSelection.call( sourceForm );
	assert.equal( actions.length, 0, 'The action waits for the new fields.' );

	fieldSelect.options = [ 'name', 'email' ];
	requests[ 0 ].success( '<option>name</option><option>email</option>' );
	assert.deepEqual( actions, [ [ 'frm_builder_source_fields_changed', '9', [ 'name', 'email' ] ] ] );
} );

test( 'frm_builder_source_fields_changed fires when a Dynamic field\'s form or taxonomy changes', () => {
	const { toggleFormTax, getFieldSelection } = createFieldPreview( {}, { dragDrop: { empty() {} } } );
	const sourceSelect = { options: [ 'name', 'email' ] };
	elements.frm_show_selected_fields_9 = {};
	elements.frm_show_selected_forms_9 = { style: {} };
	jQueryTargets[ '#frm_show_selected_fields_9' ] = { querySelector: () => sourceSelect };
	const settings = { data: { fid: '9' } };

	toggleFormTax.call( { ...settings, value: 'form' } );
	assert.deepEqual( actions, [ [ 'frm_builder_source_fields_changed', '9', [] ] ], 'Choosing a form clears the source fields.' );

	actions.length = 0;
	getFieldSelection.call( { ...settings, value: '3' } );
	requests[ 0 ].success( '<select></select>' );
	assert.deepEqual( actions, [ [ 'frm_builder_source_fields_changed', '9', [ 'name', 'email' ] ] ] );
} );
