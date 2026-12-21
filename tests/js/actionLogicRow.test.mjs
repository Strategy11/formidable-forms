import assert from 'node:assert/strict';
import { createRequire } from 'node:module';
import { afterEach, test } from 'node:test';

const require = createRequire( import.meta.url );

/**
 * Accepts any property read or call, for the parts of form settings these tests do not reach.
 *
 * @return {Function} The stand-in.
 */
function anything() {
	return new Proxy( function() {}, {
		get: ( target, key ) => {
			if ( Symbol.toPrimitive === key ) {
				return () => '';
			}
			return 'then' === key ? undefined : anything();
		},
		apply: () => anything()
	} );
}

const filters = new Map();
const initCallbacks = [];
const delegatedHandlers = [];
const requests = [];

globalThis.window = globalThis;
globalThis.ajaxurl = '/wp-admin/admin-ajax.php';
globalThis.frmGlobal = { nonce: 'nonce' };
globalThis.frmDom = anything();
globalThis.document = anything();
globalThis.wp = {
	hooks: {
		applyFilters: ( hook, value, ...args ) => filters.has( hook ) ? filters.get( hook )( value, ...args ) : value,
		addAction: ( hook, namespace, callback ) => {
			if ( 'frmAdminFormSettingsInit' === hook ) {
				initCallbacks.push( callback );
			}
		},
		doAction() {},
		addFilter() {}
	}
};
globalThis.jQuery = target => new Proxy( function() {}, {
	get: ( proxyTarget, key ) => {
		if ( 'on' === key ) {
			return ( event, selector, handler ) => {
				delegatedHandlers.push( { event, selector, handler } );
				return anything();
			};
		}
		if ( 'data' === key ) {
			return name => target?.dataset?.[ name ];
		}
		return anything()[ key ];
	},
	apply: () => anything()
} );
globalThis.jQuery.ajax = options => requests.push( options );

require( '../../js/src/admin/form-settings.js' );

const getNewRowId = () => 4;
const triggerLogicRowEvent = () => {};
initCallbacks[ 0 ]( new Proxy( { getNewRowId, triggerLogicRowEvent }, {
	get: ( deps, key ) => deps[ key ] ?? anything()
} ) );

const addLogicRow = delegatedHandlers.find( ( { event, selector } ) => 'click' === event && '.frm_add_form_logic' === selector ).handler;
const button = { dataset: { emailkey: '12' } };

afterEach( () => {
	filters.clear();
	requests.length = 0;
} );

test( 'frm_insert_action_logic_row replaces how an action adds a logic row', () => {
	const inserts = [];
	filters.set( 'frm_insert_action_logic_row', () => ( ...args ) => inserts.push( args ) );

	assert.equal( addLogicRow.call( button ), false );

	assert.deepEqual( inserts, [ [ '12', button, { getNewRowId, triggerLogicRowEvent } ] ] );
	assert.equal( requests.length, 0, 'Lite\'s request is not sent.' );
} );

test( 'without a filter, Lite requests the new action logic row', () => {
	addLogicRow.call( button );

	assert.equal( requests.length, 1 );
	assert.equal( requests[ 0 ].data.action, 'frm_add_form_logic_row' );
	assert.equal( requests[ 0 ].data.email_id, '12' );
	assert.equal( requests[ 0 ].data.meta_name, 4 );
} );
