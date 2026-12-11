/* oxlint-disable import/no-nodejs-modules -- Tests run with the Node test runner. */
/* eslint-disable sonarjs/code-eval -- The test runs the checked-in frontend script in a fixture context. */
import assert from 'node:assert/strict';
import { readFileSync } from 'node:fs';
import { test } from 'node:test';
import { runInNewContext } from 'node:vm';

const source = readFileSync( new URL( '../../js/formidable.js', import.meta.url ), 'utf8' );

const ERROR_SELECTOR = '.frm_form_field .frm_error, .frm_form_field [data-frm-error]';

/**
 * A visible element that records when it receives focus.
 *
 * @param {string}   name    The name used in assertions.
 * @param {string}   tag     The node name.
 * @param {string[]} focused The list every focus call is pushed to.
 * @return {Object} The fake element.
 */
function fakeElement( name, tag, focused ) {
	const attributes = {};
	return {
		name,
		nodeName: tag,
		type: 'text',
		value: '',
		disabled: false,
		offsetParent: {},
		previousSibling: null,
		closest: () => null,
		querySelector: () => null,
		querySelectorAll: () => [],
		getAttribute: attr => attr in attributes ? attributes[ attr ] : null,
		setAttribute( attr, value ) {
			attributes[ attr ] = String( value );
		},
		getBoundingClientRect: () => ( { width: 100, height: 20 } ),
		scrollIntoView() {},
		focus() {
			focused.push( name );
		}
	};
}

/**
 * A chainable jQuery stand-in, since init() only registers handlers through it.
 *
 * @return {Object} The fake jQuery result.
 */
function jQuery() {
	const result = {
		length: 0,
		get: () => {},
		toArray: () => []
	};
	[ 'on', 'off', 'ready', 'trigger', 'each', 'find', 'closest', 'filter', 'addClass', 'removeClass' ].forEach( method => {
		result[ method ] = () => result;
	} );
	return result;
}
jQuery.fn = {};

/**
 * Load the real frontend script on a page with one field that has an error, then run init().
 *
 * The field has a default input (the one Formidable focuses on its own) and another input a
 * listener can point at.
 *
 * @param {Object}   options
 * @param {boolean}  options.errorsOnLoad True to run the first error path during init().
 * @param {Function} options.listener     The frmFocusFieldError listener, if any.
 * @return {Object} The focused names, the frmData each event carried, and a summary link click.
 */
function loadPage( { errorsOnLoad, listener } ) {
	const focused = [];
	const events = [];
	const listeners = {};

	const container = fakeElement( 'container', 'DIV', focused );
	const defaultInput = fakeElement( 'defaultInput', 'INPUT', focused );
	const otherInput = fakeElement( 'otherInput', 'INPUT', focused );
	const error = fakeElement( 'error', 'DIV', focused );

	error.previousSibling = defaultInput;
	error.closest = selector => '.frm_form_field' === selector ? container : null;
	container.querySelector = () => error;
	container.querySelectorAll = () => [ defaultInput ];

	const link = fakeElement( 'link', 'A', focused );
	link.setAttribute( 'href', '#frm_field_1_container' );
	link.matches = selector => '.frm_error_link' === selector;

	const document = {
		body: { classList: { contains: () => false } },
		addEventListener( type, callback ) {
			( listeners[ type ] = listeners[ type ] || [] ).push( callback );
		},
		dispatchEvent( event ) {
			( listeners[ event.type ] || [] ).forEach( callback => callback.call( document, event ) );
		},
		getElementById: id => 'frm_field_1_container' === id ? container : null,
		getElementsByClassName: () => [],
		querySelector: () => null,
		querySelectorAll: selector => errorsOnLoad && ERROR_SELECTOR === selector ? [ error ] : []
	};
	link.parentNode = document;

	document.addEventListener( 'frmFocusFieldError', event => {
		events.push( { ...event.frmData } );
		if ( listener ) {
			listener( event.frmData, { otherInput, focused } );
		}
	} );

	const context = {
		document,
		jQuery,
		frm_js: { focus_first_error: true, include_alert_role: false },
		CustomEvent: class {
			constructor( type ) {
				this.type = type;
			}
		},
		// The fake elements are plain objects, so any object passes the frmData.input check.
		HTMLElement: Object,
		getComputedStyle: () => ( { visibility: 'visible' } ),
		setTimeout: () => 0,
		setInterval: () => 0,
		clearInterval() {},
		addEventListener() {},
		requestAnimationFrame: () => 0,
		ResizeObserver: class {
			observe() {}
		},
		MutationObserver: class {
			observe() {}
		}
	};
	context.window = context;
	runInNewContext( source, context );
	context.window.frmFrontForm.init();

	return {
		focused,
		events,
		container,
		error,
		clickSummaryLink() {
			const event = {
				type: 'click',
				target: link,
				preventDefault() {}
			};
			document.dispatchEvent( event );
		}
	};
}

/**
 * Run the same case on both paths that fire the event.
 *
 * @param {Function} listener The frmFocusFieldError listener, if any.
 * @return {Object} The result for each source, keyed by source.
 */
function runBothSources( listener ) {
	const firstError = loadPage( { errorsOnLoad: true, listener } );

	const summaryLink = loadPage( { errorsOnLoad: false, listener } );
	summaryLink.clickSummaryLink();

	return { firstError, summaryLink };
}

test( 'frmFocusFieldError carries the field, its error and the source', () => {
	const results = runBothSources();

	Object.entries( results ).forEach( ( [ source, page ] ) => {
		assert.equal( page.events.length, 1, source );
		assert.equal( page.events[ 0 ].source, source );
		assert.equal( page.events[ 0 ].container, page.container, source );
		assert.equal( page.events[ 0 ].error, page.error, source );
		assert.equal( page.events[ 0 ].input, null, source );
		assert.equal( page.events[ 0 ].handled, false, source );
	} );
} );

test( 'without a listener response, Formidable focuses the field as before', () => {
	const results = runBothSources();

	Object.entries( results ).forEach( ( [ source, page ] ) => {
		assert.deepEqual( page.focused, [ 'defaultInput' ], source );
	} );
} );

test( 'a listener that sets frmData.input moves focus to that input', () => {
	const results = runBothSources( ( frmData, { otherInput } ) => {
		frmData.input = otherInput;
	} );

	Object.entries( results ).forEach( ( [ source, page ] ) => {
		assert.deepEqual( page.focused, [ 'otherInput' ], source );
	} );
} );

test( 'a listener that sets frmData.handled keeps focus where it put it', () => {
	const results = runBothSources( ( frmData, { focused } ) => {
		focused.push( 'listener' );
		frmData.handled = true;
	} );

	Object.entries( results ).forEach( ( [ source, page ] ) => {
		assert.deepEqual( page.focused, [ 'listener' ], source );
	} );
} );
