/**
 * Tests for the copy announcement in js/admin/embed.js.
 *
 * The embed modal is marked aria-modal, so screen readers ignore a live region outside it.
 * The copy confirmation has to go to a status region inside the modal, which exists before
 * its text changes, or it is never read.
 */
import test from 'node:test';
import assert from 'node:assert/strict';
import { readFileSync } from 'node:fs';
import { createDialogWindow } from './dialogHarness.mjs';

const embedSource = readFileSync( new URL( '../../js/admin/embed.js', import.meta.url ), 'utf8' );
const COPIED = 'Successfully copied embed example';

/**
 * Loads embed.js in a window with the real jQuery UI dialog and dom.js, and opens the
 * "Insert manually" step of the embed modal for a form.
 *
 * @return {Promise<Object>} The window, the modal and a function that clicks a copy button.
 */
async function openManualExamples() {
	const helpers = createDialogWindow( {
		realDialog: true,
		dom: true,
		body: '<a href="#" class="frm-embed-form">Embed</a>'
	} );
	const { window, document, tick } = helpers;

	window.wp.i18n.sprintf = ( format, ...args ) => args.reduce( ( text, arg ) => text.replace( '%s', arg ), format );
	window.wp.hooks = {
		applyFilters: ( hookName, value ) => 'frm_before_embed_modal' === hookName ? [ 3, 'contact' ] : value
	};
	window.frmGlobal.utmMedium = 'lite';
	const copied = [];
	Object.defineProperty( window.navigator, 'clipboard', {
		value: { writeText: text => {
			copied.push( text );
			return Promise.resolve();
		} }
	} );

	window.eval( embedSource );

	document.querySelector( '.frm-embed-form' ).click();
	await tick();

	const modal = document.getElementById( 'frm_embed_modal' );
	const manual = Array.from( modal.querySelectorAll( '.frm_modal_content *' ) )
		.find( element => element.textContent.trim().startsWith( 'Insert manually' ) && element.closest( 'button, a, [role="button"], [tabindex]' ) );
	manual.closest( 'button, a, [role="button"], [tabindex]' ).click();
	await tick();

	const copy = async () => {
		const button = modal.querySelector( '.frm_modal_content svg[role="button"]' );
		button.dispatchEvent( new window.MouseEvent( 'click', { bubbles: true } ) );
		await tick();
	};

	return { ...helpers, modal, copy, copied };
}

test( 'the copy is announced by a status region inside the aria-modal dialog', async () => {
	const { document, modal, copy, copied } = await openManualExamples();
	const status = modal.querySelector( '.frm-embed-copy-status' );

	assert.ok( status, 'The modal has a copy status region.' );
	assert.equal( status.getAttribute( 'role' ), 'status' );
	assert.ok( status.closest( '[aria-modal="true"]' ), 'The region is inside the aria-modal dialog.' );
	assert.equal( status.textContent, '', 'The region is empty until something is copied.' );

	await copy();

	assert.equal( copied.length, 1 );
	assert.equal( status.textContent, COPIED );
	const outside = Array.from( document.body.querySelectorAll( '*' ) )
		.filter( element => ! element.closest( '[aria-modal="true"]' ) && element.textContent.includes( COPIED ) );
	assert.deepEqual( outside, [], 'Nothing outside the modal carries the message.' );
} );

test( 'a second copy changes the text so it is announced again', async () => {
	const { modal, copy } = await openManualExamples();
	const status = modal.querySelector( '.frm-embed-copy-status' );

	await copy();
	await copy();

	assert.equal( status.textContent, `${ COPIED }\u00A0` );

	await copy();

	assert.equal( status.textContent, COPIED );
} );

test( 'reopening the modal keeps a single status region', async () => {
	const { document, tick } = await openManualExamples();

	document.querySelector( '.frm-embed-form' ).click();
	await tick();

	assert.equal( document.querySelectorAll( '.frm-embed-copy-status' ).length, 1 );
} );
