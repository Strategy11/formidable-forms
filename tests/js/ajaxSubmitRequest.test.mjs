/* oxlint-disable import/no-nodejs-modules -- Tests run with the Node test runner. */
/* eslint-disable sonarjs/code-eval -- The test runs the checked-in frontend script in a fixture context. */
import assert from 'node:assert/strict';
import { readFileSync } from 'node:fs';
import { test } from 'node:test';
import { setImmediate } from 'node:timers/promises';
import { runInNewContext } from 'node:vm';

const source = readFileSync( new URL( '../../js/formidable.js', import.meta.url ), 'utf8' );

const AJAX_URL = 'https://example.test/wp-admin/admin-ajax.php';

/**
 * Build a fake form whose FormData holds the given entries.
 *
 * @param {Array[]} entries The [ name, value ] pairs FormData returns for the form.
 * @return {Object} The fake form.
 */
function fakeForm( entries ) {
	const button = { disabled: true };
	return {
		entries,
		button,
		submitted: false,
		classList: { contains: () => false },
		getAttribute: () => null,
		querySelector: () => null,
		querySelectorAll: selector => selector.includes( 'submit' ) ? [ button ] : [],
		submit() {
			this.submitted = true;
		}
	};
}

/**
 * Load the real frontend script, submit the form with AJAX and wait for it to settle.
 *
 * @param {Object}   form     The fake form.
 * @param {Response} response The response the stubbed fetch resolves with.
 * @return {Promise<Object>} The captured request and the script's window.
 */
async function submit( form, response ) {
	const requests = [];
	const jQuery = () => ( { ready() {}, on() {}, trigger() {} } );
	const context = {
		window: { location: { origin: 'https://example.test' } },
		document: {
			baseURI: 'https://example.test/contact/',
			body: { classList: { contains: () => false } },
			getElementById: () => null,
			querySelectorAll: () => []
		},
		jQuery,
		frm_js: { ajax_url: AJAX_URL, nonce: 'abc123', offset: 4 },
		FormData: class {
			constructor( formElement ) {
				this.entries = formElement.entries;
			}

			[ Symbol.iterator ]() {
				return this.entries[ Symbol.iterator ]();
			}
		},
		URL,
		URLSearchParams,
		fetch: ( url, init ) => {
			requests.push( { url, init } );
			return Promise.resolve( response );
		}
	};
	runInNewContext( source, context );
	context.window.frmFrontForm.checkFormErrors( form, 'create' );

	for ( let i = 0; i < 50 && ! form.submitted && typeof context.window.location === 'object'; i++ ) {
		await setImmediate();
	}

	return { request: requests[ 0 ], window: context.window };
}

test( 'the AJAX submit body keeps CRLF line endings and leaves out file inputs', async () => {
	const form = fakeForm( [
		[ 'item_meta[5]', 'first line\nsecond line' ],
		[ 'item_meta[6]', 'already\r\nCRLF' ],
		[ 'item_meta[7]', new File( [ 'upload' ], 'upload.txt' ) ],
		[ 'form_id', '3' ]
	] );

	const { request } = await submit( form, Response.json( {} ) );
	const body = new URLSearchParams( request.init.body.toString() );

	assert.equal( request.url, AJAX_URL );
	assert.equal( request.init.method, 'POST' );
	assert.equal( request.init.headers.Accept, 'application/json' );
	assert.equal( body.get( 'item_meta[5]' ), 'first line\r\nsecond line' );
	assert.equal( body.get( 'item_meta[6]' ), 'already\r\nCRLF' );
	assert.equal( body.has( 'item_meta[7]' ), false );
	assert.equal( body.get( 'form_id' ), '3' );
	assert.equal( body.get( 'action' ), 'frm_entries_create' );
	assert.equal( body.get( 'nonce' ), 'abc123' );
} );

test( 'a JSON body sent as text/html still reaches the success handler', async () => {
	const form = fakeForm( [ [ 'form_id', '3' ] ] );
	const response = new Response( '{"redirect":"https://example.test/thanks/"}', {
		headers: { 'Content-Type': 'text/html; charset=UTF-8' }
	} );

	const { window } = await submit( form, response );

	assert.equal( window.location, 'https://example.test/thanks/' );
	assert.equal( form.submitted, false );
} );

test( 'a non-JSON response falls back to the error handler', async () => {
	const form = fakeForm( [ [ 'form_id', '3' ] ] );

	await submit( form, new Response( '<p>Fatal error</p>', { status: 200 } ) );

	assert.equal( form.button.disabled, false );
	assert.equal( form.submitted, true );
} );

test( 'a non-2xx response falls back to the error handler even with a JSON body', async () => {
	const form = fakeForm( [ [ 'form_id', '3' ] ] );

	const { window } = await submit( form, Response.json( { redirect: 'https://example.test/thanks/' }, { status: 500 } ) );

	assert.equal( typeof window.location, 'object' );
	assert.equal( form.button.disabled, false );
	assert.equal( form.submitted, true );
} );
