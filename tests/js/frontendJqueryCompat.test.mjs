/* oxlint-disable import/no-nodejs-modules -- Tests run with the Node test runner. */

import assert from 'node:assert/strict';
import { readFileSync } from 'node:fs';
import { createRequire } from 'node:module';
import { test } from 'node:test';
import { JSDOM, VirtualConsole } from 'jsdom';

/*
 * formidable.js does not use jQuery. These tests load it in a real DOM, once on its own and once with
 * real jQuery and js/frm-jquery-compat.js, and check that handlers written for jQuery keep working.
 */

const require = createRequire( import.meta.url );
const FORMIDABLE_SOURCE = readFileSync( new URL( '../../js/formidable.js', import.meta.url ), 'utf8' );
const COMPAT_SOURCE = readFileSync( new URL( '../../js/frm-jquery-compat.js', import.meta.url ), 'utf8' );
const JQUERY_SOURCE = readFileSync( require.resolve( 'jquery/dist/jquery.js' ), 'utf8' );

const FORM_HTML = `
	<div class="frm_forms" id="frm_form_3_container">
		<form class="frm-show-form" id="form_contact">
			<input type="hidden" name="form_id" value="3">
			<div id="frm_field_5_container" class="frm_form_field">
				<input type="text" name="item_meta[5]" id="field_name" value="Ann">
			</div>
			<textarea name="item_meta[6]" id="field_message">first line
second line</textarea>
			<input type="file" name="item_meta[7]" id="field_upload">
			<input type="checkbox" name="item_meta[8][]" value="Red" checked>
			<input type="checkbox" name="item_meta[8][]" value="Blue">
			<input type="text" name="item_meta[9]" value="disabled" disabled>
			<a href="#delete" data-frmconfirm="Sure?" id="confirm_link">Delete</a>
			<button type="submit">Submit</button>
		</form>
	</div>`;

/**
 * Load formidable.js in a jsdom window and wait until frmFrontForm.init() has run.
 *
 * @param {Object}  options               The options.
 * @param {boolean} options.withJQuery    True to load jQuery and the compatibility script first and after.
 * @param {string}  options.html          The body markup.
 * @param {boolean} options.inlineScripts True when the markup loads the scripts itself, in page order.
 * @return {Promise<Window>} The window.
 */
async function loadPage( { withJQuery = false, html = FORM_HTML, inlineScripts = false } = {} ) {
	const virtualConsole = new VirtualConsole();
	const errors = [];
	virtualConsole.on( 'jsdomError', error => {
		// jsdom does not submit forms. Anything else is a real error.
		if ( ! String( error.message ).includes( 'Not implemented' ) ) {
			errors.push( error );
		}
	} );

	const dom = new JSDOM( `<!DOCTYPE html><html><head></head><body>${ html }</body></html>`, {
		url: 'https://example.test/contact/',
		runScripts: 'dangerously',
		resources: 'usable',
		pretendToBeVisual: true,
		virtualConsole
	} );
	const { window } = dom;
	// jsdom has no layout, so there is nothing to observe.
	window.ResizeObserver = class {
		observe() {}
		disconnect() {}
	};
	window.frm_js = {
		ajax_url: 'https://example.test/wp-admin/admin-ajax.php',
		nonce: 'abc123',
		offset: '-1'
	};

	if ( ! inlineScripts ) {
		if ( withJQuery ) {
			window.eval( JQUERY_SOURCE );
		}
		window.eval( FORMIDABLE_SOURCE );
		if ( withJQuery ) {
			window.eval( COMPAT_SOURCE );
		}
	}

	await whenLoaded( window );
	window.testErrors = errors;
	return window;
}

/**
 * Wait until the page has loaded and the DOM ready callbacks have run.
 *
 * @param {Window} window The window.
 * @return {Promise<void>} Resolves once the page is ready.
 */
function whenLoaded( window ) {
	return new Promise( resolve => {
		const done = () => window.setTimeout( resolve, 50 );
		if ( 'complete' === window.document.readyState ) {
			done();
		} else {
			window.addEventListener( 'load', done );
		}
	} );
}

/**
 * Type into a field the way a visitor does, which fires a native change event.
 *
 * @param {Window}           window The window.
 * @param {HTMLInputElement} input  The field.
 * @param {string}           value  The new value.
 * @return {void}
 */
function changeField( window, input, value ) {
	input.value = value;
	input.dispatchEvent( new window.Event( 'change', { bubbles: true } ) );
}

test( 'formidable.js runs without jQuery', async () => {
	const window = await loadPage();

	assert.equal( window.jQuery, undefined );
	assert.equal( typeof window.frmFrontForm.init, 'function' );
	assert.deepEqual( window.testErrors, [] );
} );

test( 'without jQuery, frmFieldChanged reaches native listeners with the field, its ID and the event', async () => {
	const window = await loadPage();
	const input = window.document.getElementById( 'field_name' );
	const received = [];
	window.document.addEventListener( 'frmFieldChanged', event => received.push( event.detail ) );

	changeField( window, input, 'Bo' );

	assert.equal( received.length, 1 );
	assert.equal( received[ 0 ][ 0 ], input );
	assert.equal( received[ 0 ][ 1 ], '5' );
	assert.equal( received[ 0 ][ 2 ].type, 'change' );
} );

test( 'frmFrontForm.on delegates like jQuery, passes extra arguments and honors namespaces', async () => {
	const window = await loadPage();
	const { frmFrontForm, document } = window;
	const input = document.getElementById( 'field_name' );
	const calls = [];

	frmFrontForm.on( document, 'custom.test other', '.frm_form_field', function( event, first, second ) {
		calls.push( [ this, event.type, first, second ] );
	} );

	frmFrontForm.trigger( input, 'custom', [ 'a', 'b' ] );
	frmFrontForm.trigger( input, 'other' );
	// A trigger outside the delegate selector is ignored.
	frmFrontForm.trigger( document.getElementById( 'form_contact' ), 'custom' );

	const container = document.getElementById( 'frm_field_5_container' );
	assert.deepEqual( calls, [ [ container, 'custom', 'a', 'b' ], [ container, 'other', undefined, undefined ] ] );

	frmFrontForm.off( document, '.test' );
	frmFrontForm.trigger( input, 'custom' );
	frmFrontForm.trigger( input, 'other' );
	assert.equal( calls.length, 3, 'Removing the namespace removes only custom.test.' );
	assert.equal( calls[ 2 ][ 1 ], 'other' );
} );

test( 'frmFrontForm.trigger sets properties on the event, and returning false cancels it', async () => {
	const window = await loadPage();
	const { frmFrontForm, document } = window;
	const input = document.getElementById( 'field_name' );
	let received;

	frmFrontForm.on( document, 'change', 'input', event => {
		received = event;
		return false;
	} );
	frmFrontForm.trigger( input, 'change', [], { selfTriggered: true, frmTriggered: 'dependent' } );

	assert.equal( received.selfTriggered, true );
	assert.equal( received.frmTriggered, 'dependent' );
	assert.equal( received.defaultPrevented, true );
} );

test( 'a confirm link is cancelled when the visitor declines, as with jQuery', async () => {
	const window = await loadPage();
	window.confirm = () => false;
	const link = window.document.getElementById( 'confirm_link' );
	const event = new window.MouseEvent( 'click', { bubbles: true, cancelable: true } );

	link.dispatchEvent( event );

	assert.equal( event.defaultPrevented, true );
} );

test( 'replaceWithHtml inserts the markup and runs its scripts in order', async () => {
	const window = await loadPage();
	window.order = [];
	const container = window.document.getElementById( 'frm_form_3_container' );

	const nodes = await window.frmFrontForm.replaceWithHtml(
		container,
		'<div class="frm_message" id="done">Thanks</div><script>window.order.push( 1 );</script>' +
		'<script src="data:text/javascript,window.order.push( 2 );"></script>' +
		'<script>window.order.push( window.order.length === 2 ? 3 : "early" );</script>' +
		'<script type="text/template">window.order.push( "template" );</script>'
	);

	assert.deepEqual( Array.from( window.order ), [ 1, 2, 3 ] );
	assert.equal( window.document.getElementById( 'frm_form_3_container' ), null );
	assert.equal( nodes[ 0 ].id, 'done' );
	assert.equal( window.document.getElementById( 'done' ).isConnected, true );
} );

test( 'the AJAX submit posts the form like jQuery serialize() with fetch, and replaces the form', async () => {
	const window = await loadPage();
	const requests = [];
	const completed = [];
	window.fetch = ( url, init ) => {
		requests.push( { url, init } );
		return Promise.resolve( Response.json( { content: '<div class="frm_forms"><div class="frm_message">Thanks</div></div>' }, { headers: { 'Content-Type': 'text/html' } } ) );
	};
	window.document.addEventListener( 'frmFormComplete', event => completed.push( event.detail ) );
	const form = window.document.getElementById( 'form_contact' );

	window.frmFrontForm.checkFormErrors( form, 'create' );
	await new Promise( resolve => window.setTimeout( resolve, 20 ) );

	const body = new URLSearchParams( requests[ 0 ].init.body.toString() );
	assert.equal( requests[ 0 ].url, window.frm_js.ajax_url );
	assert.equal( requests[ 0 ].init.headers[ 'X-Requested-With' ], 'XMLHttpRequest' );
	assert.equal( body.get( 'item_meta[5]' ), 'Ann' );
	assert.equal( body.get( 'item_meta[6]' ), 'first line\r\nsecond line' );
	assert.deepEqual( body.getAll( 'item_meta[8][]' ), [ 'Red' ] );
	assert.equal( body.has( 'item_meta[7]' ), false, 'File inputs are left out.' );
	assert.equal( body.has( 'item_meta[9]' ), false, 'Disabled inputs are left out.' );
	assert.equal( body.get( 'action' ), 'frm_entries_create' );
	assert.equal( body.get( 'nonce' ), 'abc123' );

	assert.equal( window.document.querySelector( '.frm_message' ).textContent, 'Thanks' );
	assert.equal( completed.length, 1 );
	assert.equal( completed[ 0 ][ 0 ], form );
} );

test( 'with jQuery, jQuery handlers get the extra arguments and run once', async () => {
	const window = await loadPage( { withJQuery: true } );
	const { jQuery, document } = window;
	const input = document.getElementById( 'field_name' );
	const jQueryCalls = [];
	const nativeCalls = [];

	jQuery( document ).on( 'frmFieldChanged', ( event, field, fieldId, original ) => {
		jQueryCalls.push( [ field, fieldId, original.type ] );
	} );
	document.addEventListener( 'frmFieldChanged', event => nativeCalls.push( event.detail[ 1 ] ) );

	changeField( window, input, 'Bo' );

	assert.deepEqual( jQueryCalls, [ [ input, '5', 'change' ] ] );
	assert.deepEqual( nativeCalls, [ '5' ] );
	assert.deepEqual( window.testErrors, [] );
} );

test( 'with jQuery, a change triggered with jQuery still reaches Lite', async () => {
	const window = await loadPage( { withJQuery: true } );
	const { jQuery, document } = window;
	const fieldIds = [];
	jQuery( document ).on( 'frmFieldChanged', ( event, field, fieldId ) => fieldIds.push( fieldId ) );

	jQuery( '#field_name' ).val( 'Cy' ).trigger( 'change' );

	assert.deepEqual( fieldIds, [ '5' ] );
} );

test( 'with jQuery, events Pro triggers with jQuery and its arguments reach Lite handlers', async () => {
	const window = await loadPage( { withJQuery: true } );
	const received = [];
	window.frmFrontForm.on( window.document, 'frmAfterAddRow', ( event, row ) => received.push( row ) );

	window.jQuery( window.document ).trigger( 'frmAfterAddRow', [ 'row-2' ] );

	assert.deepEqual( received, [ 'row-2' ] );
} );

test( 'with jQuery, properties set by Lite reach jQuery change handlers', async () => {
	const window = await loadPage( { withJQuery: true } );
	const { jQuery, document, frmFrontForm } = window;
	let received;
	jQuery( document ).on( 'change', '#field_name', event => {
		received = event;
	} );

	frmFrontForm.trigger( document.getElementById( 'field_name' ), 'change', [], { selfTriggered: true, frmTriggered: 'dependent' } );

	assert.equal( received.selfTriggered, true );
	assert.equal( received.frmTriggered, 'dependent' );
} );

test( 'with jQuery, frmAddFieldError handlers still get the field container as a jQuery object', async () => {
	const window = await loadPage( { withJQuery: true } );
	const { jQuery, document, frmFrontForm } = window;
	let container;
	jQuery( document ).on( 'frmAddFieldError', ( event, $fieldCont ) => {
		container = $fieldCont;
	} );

	frmFrontForm.trigger( document, 'frmAddFieldError', [ document.getElementById( 'frm_field_5_container' ), '5', {} ] );

	assert.ok( container instanceof jQuery );
	assert.equal( container.attr( 'id' ), 'frm_field_5_container' );
} );

test( 'with jQuery, removing submit.formidable with jQuery removes Lite\'s submit handler', async () => {
	const window = await loadPage( { withJQuery: true } );
	const form = window.document.getElementById( 'form_contact' );
	const submitEvent = () => {
		const event = new window.Event( 'submit', { bubbles: true, cancelable: true } );
		form.dispatchEvent( event );
		return event;
	};

	// Stop the handler at the submission itself, which jsdom does not support.
	window.frmFrontForm.submitFormNow = () => {};
	assert.equal( submitEvent().defaultPrevented, true, 'Lite handles the submit before it is removed.' );

	// Stripe Lite and add-ons replace Lite's submit handler this way.
	window.jQuery( window.document ).off( 'submit.formidable', '.frm-show-form' );

	assert.equal( submitEvent().defaultPrevented, false );
} );

test( 'handlers added before the adapter is set move to the adapter', async () => {
	const window = await loadPage();
	const received = [];
	window.frmFrontForm.on( window.document, 'frmAfterRemoveRow.test', ( event, row ) => received.push( row ) );

	window.eval( JQUERY_SOURCE );
	window.eval( COMPAT_SOURCE );
	window.jQuery( window.document ).trigger( 'frmAfterRemoveRow', [ 'row-3' ] );
	window.jQuery( window.document ).off( '.test' );
	window.jQuery( window.document ).trigger( 'frmAfterRemoveRow', [ 'row-4' ] );

	assert.deepEqual( received, [ 'row-3' ] );
} );

test( 'scripts that replace Lite\'s submit handler in jQuery ready still run after Lite\'s init', async () => {
	// The footer order WordPress prints: jQuery, formidable.js, the compatibility script, then a script
	// that depends on formidable and swaps the submit handler in jQuery ready, as Stripe Lite does.
	const stripeLike = `jQuery( document ).ready( function() {
		jQuery( document ).off( 'submit.formidable', '.frm-show-form' );
		jQuery( document ).on( 'submit.frmstrp', '.frm-show-form', function( event ) {
			window.stripeSubmits = ( window.stripeSubmits || 0 ) + 1;
			event.preventDefault();
		} );
	} );`;
	const window = await loadPage( {
		html: `${ FORM_HTML }
			<script>window.frm_js = { ajax_url: '/wp-admin/admin-ajax.php', nonce: 'abc', offset: '-1' };
			window.ResizeObserver = class { observe() {} disconnect() {} };</script>
			<script>${ JQUERY_SOURCE }</script>
			<script>${ FORMIDABLE_SOURCE }</script>
			<script>${ COMPAT_SOURCE }</script>
			<script>${ stripeLike }</script>`,
		inlineScripts: true
	} );
	let liteSubmits = 0;
	window.frmFrontForm.submitFormManual = () => liteSubmits++;

	window.document.getElementById( 'form_contact' ).dispatchEvent( new window.Event( 'submit', { bubbles: true, cancelable: true } ) );

	assert.equal( window.stripeSubmits, 1 );
	assert.equal( liteSubmits, 0, 'Lite\'s submit handler was removed, so it does not run as well.' );
	assert.deepEqual( window.testErrors, [] );
} );
