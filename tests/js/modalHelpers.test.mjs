/* eslint-disable sonarjs/code-eval -- The test runs the checked-in admin DOM script in a fixture context. */
import test from 'node:test';
import assert from 'node:assert/strict';
import { readFileSync } from 'node:fs';
import { runInNewContext } from 'node:vm';

const source = readFileSync( new URL( '../../js/admin/dom.js', import.meta.url ), 'utf8' );

/**
 * Loads js/admin/dom.js with a jQuery stand-in that records dialog calls and event handlers.
 *
 * @return {Object} The frmDom.modal helpers and what they did.
 */
function loadModalHelpers() {
	const state = { dialogCalls: [], handlers: {} };
	function jQuery( target ) {
		const key = 'string' === typeof target ? target : target.id;
		return {
			dialog: ( ...args ) => state.dialogCalls.push( { key, args } ),
			off( name ) {
				delete state.handlers[ `${ key } ${ name }` ];
				return this;
			},
			one( name, handler ) {
				( state.handlers[ `${ key } ${ name }` ] ??= [] ).push( handler );
				return this;
			}
		};
	}
	const context = { jQuery, document: {} };
	context.window = context;
	runInNewContext( source, context );
	return { modal: context.frmDom.modal, state, window: context };
}

test( 'open, close and setWidth pass the call on to the modal', () => {
	const { modal, state } = loadModalHelpers();

	modal.open( '#frm_info_modal' );
	modal.close( { id: 'frm_embed_modal' } );
	modal.setWidth( '#frm-form-templates-modal', '550px' );

	assert.deepEqual( state.dialogCalls, [
		{ key: '#frm_info_modal', args: [ 'open' ] },
		{ key: 'frm_embed_modal', args: [ 'close' ] },
		{ key: '#frm-form-templates-modal', args: [ 'option', 'width', '550px' ] }
	] );
} );

test( 'setPosition centres the modal in the window unless a position is given', () => {
	const { modal, state, window } = loadModalHelpers();
	const position = { my: 'top', at: 'top+72px', of: window };

	modal.setPosition( '#frm_confirm_modal' );
	modal.setPosition( '#frm_confirm_modal', position );

	// The default position object comes from the script's own context, so compare its parts.
	const [ name, option, centred ] = state.dialogCalls[ 0 ].args;
	assert.deepEqual( [ name, option, centred.my, centred.at ], [ 'option', 'position', 'center', 'center' ] );
	// The script sees the context through its own global proxy, so check it is the same window.
	assert.equal( centred.of.frmDom, window.frmDom );
	assert.equal( state.dialogCalls[ 1 ].args[ 2 ], position );
} );

test( 'onClose adds a one time close handler, and a namespace replaces the earlier handler', () => {
	const { modal, state } = loadModalHelpers();
	const first = () => {};
	const second = () => {};
	const third = () => {};

	modal.onClose( '#frm_confirm_modal', first );
	modal.onClose( '#frm_confirm_modal', second, 'frmtrans' );
	modal.onClose( '#frm_confirm_modal', third, 'frmtrans' );

	assert.deepEqual( state.handlers[ '#frm_confirm_modal dialogclose' ], [ first ] );
	assert.deepEqual( state.handlers[ '#frm_confirm_modal dialogclose.frmtrans' ], [ third ] );
} );
