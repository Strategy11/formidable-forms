/* oxlint-disable import/no-nodejs-modules -- Tests run with the Node test runner. */
import assert from 'node:assert/strict';
import { createRequire } from 'node:module';
import { beforeEach, mock, test } from 'node:test';

const require = createRequire( import.meta.url );

const spoken = [];
const listeners = [];
let execCommandResult = true;
let execCommandCalls = 0;
let lastTextarea = null;

globalThis.wp = {
	i18n: { __: text => text },
	a11y: { speak: message => spoken.push( message ) },
};
globalThis.document = {
	addEventListener: ( type, callback ) => listeners.push( { type, callback } ),
	execCommand: () => {
		execCommandCalls++;
		return execCommandResult;
	},
};
globalThis.frmDom = {
	tag: () => {
		lastTextarea = {
			attributes: {},
			style: {},
			setAttribute( name, value ) {
				this.attributes[ name ] = value;
			},
			select() {},
			remove() {},
		};
		return lastTextarea;
	},
};

/**
 * Replaces navigator.clipboard for one test.
 *
 * @param {Function|null} writeText The writeText stand-in, or null for a browser without the Clipboard API.
 * @return {string[]} The texts written to the clipboard.
 */
function setClipboard( writeText ) {
	const written = [];
	const clipboard = writeText ? {
		writeText: text => {
			written.push( text );
			return writeText( text );
		},
	} : undefined;
	Object.defineProperty( globalThis, 'navigator', { value: { clipboard }, configurable: true, writable: true } );
	return written;
}

/**
 * A minimal stand-in for a copy button.
 *
 * @param {string} className  The button class.
 * @param {Object} attributes The button attributes.
 * @param {Object} dataset    The button data attributes.
 * @return {Object} The fake button.
 */
function createButton( className, attributes = {}, dataset = {} ) {
	const classes = new Set( [ className ] );
	const attrs = { ...attributes };
	const button = {
		dataset: { ...dataset },
		focused: false,
		classList: {
			add: name => classes.add( name ),
			remove: name => classes.delete( name ),
			contains: name => classes.has( name ),
		},
		getAttribute: name => attrs[ name ] ?? null,
		setAttribute: ( name, value ) => {
			attrs[ name ] = value;
		},
		removeAttribute: name => {
			delete attrs[ name ];
		},
		after() {},
		focus() {
			button.focused = true;
		},
		closest: selector => selector.split( ', ' ).some( part => classes.has( part.slice( 1 ) ) ) ? button : null,
	};
	return button;
}

/**
 * Builds a click event whose target sits inside the given element, like the svg inside the button.
 *
 * @param {Object|null} button The button the click lands in, or null for a click elsewhere.
 * @return {Object} The fake event.
 */
function clickOn( button ) {
	return {
		target: { closest: selector => button?.closest( selector ) ?? null },
		defaultPrevented: false,
		preventDefault() {
			this.defaultPrevented = true;
		},
	};
}

const { COPY_BUTTON_SELECTOR, handleCopyClick, initCopyShortcodeButtons } = require( '../../js/src/admin/shared/copyShortcode.js' );

beforeEach( () => {
	spoken.length = 0;
	execCommandResult = true;
	execCommandCalls = 0;
	lastTextarea = null;
	mock.timers.reset();
} );

test( 'the selector covers the generic class and the original Gated Content class', () => {
	assert.ok( COPY_BUTTON_SELECTOR.includes( '.frm-copy-shortcode' ) );
	assert.ok( COPY_BUTTON_SELECTOR.includes( '.frm_gc_copy_shortcode' ) );
} );

test( 'listening starts once however many times it is called', () => {
	listeners.length = 0;
	initCopyShortcodeButtons();
	initCopyShortcodeButtons();

	assert.equal( listeners.length, 1 );
	assert.equal( listeners[ 0 ].type, 'click' );
	assert.equal( listeners[ 0 ].callback, handleCopyClick );
} );

test( 'a click copies the shortcode, shows the copied state, announces it, and then restores the button', async () => {
	mock.timers.enable( { apis: [ 'setTimeout' ] } );
	const written = setClipboard( () => Promise.resolve() );
	const button = createButton( 'frm-copy-shortcode', { 'aria-label': 'Copy shortcode' }, { frmCopy: '[formidable id=5]', copiedLabel: 'Copied!' } );
	const event = clickOn( button );

	await handleCopyClick( event );

	assert.deepEqual( written, [ '[formidable id=5]' ] );
	assert.ok( event.defaultPrevented );
	assert.ok( button.classList.contains( 'is-copied' ) );
	assert.equal( button.getAttribute( 'aria-label' ), 'Copied!' );
	assert.deepEqual( spoken, [ 'Copied!' ] );

	mock.timers.tick( 1600 );

	assert.ok( ! button.classList.contains( 'is-copied' ) );
	assert.equal( button.getAttribute( 'aria-label' ), 'Copy shortcode' );
	mock.timers.reset();
} );

test( 'the original Gated Content class still copies', async () => {
	const written = setClipboard( () => Promise.resolve() );
	const button = createButton( 'frm_gc_copy_shortcode', { 'aria-label': 'Copy shortcode' }, { frmCopy: '[frm_gated_content id="3"]' } );

	await handleCopyClick( clickOn( button ) );

	assert.deepEqual( written, [ '[frm_gated_content id="3"]' ] );
	// No copied label on the button, so the default one is used.
	assert.equal( button.getAttribute( 'aria-label' ), 'Copied!' );
} );

test( 'a click outside a copy button does nothing', async () => {
	const written = setClipboard( () => Promise.resolve() );
	const event = clickOn( null );

	await handleCopyClick( event );

	assert.deepEqual( written, [] );
	assert.ok( ! event.defaultPrevented );
	assert.deepEqual( spoken, [] );
} );

test( 'a button without data-frm-copy is left alone', async () => {
	const written = setClipboard( () => Promise.resolve() );
	const button = createButton( 'frm-copy-shortcode', { 'aria-label': 'Copy shortcode' } );

	await handleCopyClick( clickOn( button ) );

	assert.deepEqual( written, [] );
	assert.ok( ! button.classList.contains( 'is-copied' ) );
} );

test( 'a denied clipboard falls back to execCommand and returns focus to the button', async () => {
	setClipboard( () => Promise.reject( new Error( 'Denied' ) ) );
	const button = createButton( 'frm-copy-shortcode', { 'aria-label': 'Copy shortcode' }, { frmCopy: '[x]' } );

	await handleCopyClick( clickOn( button ) );

	assert.equal( execCommandCalls, 1 );
	// Readonly keeps a mobile keyboard from opening while the hidden textarea is selected.
	assert.deepEqual( lastTextarea.attributes, { readonly: '' } );
	assert.equal( lastTextarea.value, '[x]' );
	assert.ok( button.focused );
	assert.ok( button.classList.contains( 'is-copied' ) );
} );

test( 'a browser without the Clipboard API uses the fallback', async () => {
	setClipboard( null );
	const button = createButton( 'frm-copy-shortcode', { 'aria-label': 'Copy shortcode' }, { frmCopy: '[x]' } );

	await handleCopyClick( clickOn( button ) );

	assert.equal( execCommandCalls, 1 );
	assert.ok( button.classList.contains( 'is-copied' ) );
} );

test( 'a failed copy does not claim success', async () => {
	setClipboard( null );
	execCommandResult = false;
	const button = createButton( 'frm-copy-shortcode', { 'aria-label': 'Copy shortcode' }, { frmCopy: '[x]' } );

	await handleCopyClick( clickOn( button ) );

	assert.ok( ! button.classList.contains( 'is-copied' ) );
	assert.equal( button.getAttribute( 'aria-label' ), 'Copy shortcode' );
	assert.deepEqual( spoken, [] );
} );

test( 'a second click during the copied state keeps the original label for the restore', async () => {
	mock.timers.enable( { apis: [ 'setTimeout' ] } );
	setClipboard( () => Promise.resolve() );
	const button = createButton( 'frm-copy-shortcode', { 'aria-label': 'Copy shortcode' }, { frmCopy: '[x]', copiedLabel: 'Copied!' } );

	await handleCopyClick( clickOn( button ) );
	mock.timers.tick( 1000 );
	await handleCopyClick( clickOn( button ) );

	// The first timer was replaced, so the button is still in the copied state.
	mock.timers.tick( 1000 );
	assert.ok( button.classList.contains( 'is-copied' ) );

	mock.timers.tick( 600 );
	assert.ok( ! button.classList.contains( 'is-copied' ) );
	assert.equal( button.getAttribute( 'aria-label' ), 'Copy shortcode' );
	mock.timers.reset();
} );
