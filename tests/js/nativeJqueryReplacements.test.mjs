/* oxlint-disable import/no-nodejs-modules -- Tests run with the Node test runner. */
/* eslint-disable sonarjs/code-eval -- The test runs functions from the checked-in frontend scripts in a fixture context. */
import assert from 'node:assert/strict';
import { readFileSync } from 'node:fs';
import { test } from 'node:test';
import { runInNewContext } from 'node:vm';
import { parseSync } from '@babel/core';

/*
 * These helpers replace jQuery calls in the frontend scripts. The tests run them against small fake
 * DOM objects, not real jQuery. Each expected value follows jQuery 3.7's rules (the version WordPress
 * loads) for the same markup, so a test failing here likely means the native code no longer matches
 * the jQuery behavior it replaced.
 */

const FORMIDABLE_SOURCE = readFileSync( new URL( '../../js/formidable.js', import.meta.url ), 'utf8' );
const STRIPE_SOURCE = readFileSync( new URL( '../../stripe/js/frmstrp.js', import.meta.url ), 'utf8' );

/**
 * Read named function declarations from the body of a script's wrapping function.
 *
 * @param {string}        source The script source.
 * @param {Object}        body   The AST node list of the wrapping function body.
 * @param {Array<string>} names  The function names to read.
 * @return {string} Source of the functions.
 */
function sliceFunctions( source, body, names ) {
	return names.map( name => {
		const declaration = body.find( node => node.id?.name === name );
		assert.ok( declaration, `${ name } must exist` );
		return source.slice( declaration.start, declaration.end );
	} ).join( '\n' );
}

/**
 * Read named functions from inside frmFrontFormJS() in formidable.js.
 *
 * @param {Array<string>} names The function names to read.
 * @return {string} Source of the functions.
 */
function readFormidableFunctions( names ) {
	const ast = parseSync( FORMIDABLE_SOURCE, { configFile: false, babelrc: false } );
	const wrapper = ast.program.body.find( node => 'frmFrontFormJS' === node.id?.name );
	return sliceFunctions( FORMIDABLE_SOURCE, wrapper.body.body, names );
}

/**
 * Read named functions from the IIFE in frmstrp.js.
 *
 * @param {Array<string>} names The function names to read.
 * @return {string} Source of the functions.
 */
function readStripeFunctions( names ) {
	const ast = parseSync( STRIPE_SOURCE, { configFile: false, babelrc: false } );
	const wrapper = ast.program.body.find( node => 'ExpressionStatement' === node.type ).expression.callee;
	return sliceFunctions( STRIPE_SOURCE, wrapper.body.body, names );
}

/**
 * A minimal jQuery stand-in that records triggered events, and that instanceof can recognize.
 *
 * @param {Array<Array>} triggered The list each trigger call is pushed to as [ elements, event ].
 * @return {Function} The fake jQuery.
 */
function fakeJQuery( triggered ) {
	class FakeCollection {
		/**
		 * @param {Object|Array<Object>|FakeCollection|null} value The elements to wrap.
		 */
		constructor( value ) {
			if ( value instanceof FakeCollection ) {
				this.items = value.items;
			} else if ( Array.isArray( value ) ) {
				this.items = value;
			} else {
				this.items = value ? [ value ] : [];
			}
			this.length = this.items.length;
		}

		/**
		 * @param {number} index The element index.
		 * @return {Object|undefined} The element.
		 */
		get( index ) {
			return this.items[ index ];
		}

		/**
		 * @param {string} event The event name.
		 * @return {FakeCollection} This collection.
		 */
		trigger( event ) {
			triggered.push( [ this.items, event ] );
			return this;
		}

		ready() {
			return this;
		}

		on() {
			return this;
		}

		off() {
			return this;
		}
	}

	function jQuery( value ) {
		return new FakeCollection( value );
	}
	jQuery.prototype = FakeCollection.prototype;
	jQuery.fn = FakeCollection.prototype;
	return jQuery;
}

/**
 * A fake element with layout values.
 *
 * @param {Object} props Properties to set on the element.
 * @return {Object} The fake element.
 */
function fakeElement( props = {} ) {
	const classes = new Set( props.classes || [] );
	const attributes = { ...props.attributes };
	const element = {
		nodeName: 'DIV',
		offsetWidth: 0,
		offsetHeight: 0,
		rects: [],
		top: 0,
		previousElementSibling: null,
		parentElements: [],
		classList: {
			contains: name => classes.has( name )
		},
		getClientRects() {
			return this.rects;
		},
		getBoundingClientRect() {
			return { top: this.top };
		},
		hasAttribute: name => name in attributes,
		setAttribute( name, value ) {
			attributes[ name ] = String( value );
		},
		getAttribute: name => name in attributes ? attributes[ name ] : null,
		closest( selector ) {
			const className = selector.replace( '.', '' );
			if ( classes.has( className ) ) {
				return element;
			}
			return this.parentElements.find( parent => parent.classList.contains( className ) ) || null;
		},
		...props
	};
	return element;
}

/**
 * A fake option.
 *
 * @param {string}  value               The option value.
 * @param {Object}  settings            The option states.
 * @param {boolean} settings.selected   True for a selected option.
 * @param {boolean} settings.disabled   True for a disabled option.
 * @param {Object}  settings.parentNode The select or optgroup holding the option.
 * @return {Object} The fake option.
 */
function option( value, { selected = false, disabled = false, parentNode = null } = {} ) {
	return { value, selected, disabled, parentNode };
}

/**
 * A fake select. Options without a parent get the select as their parent.
 *
 * @param {string}        type     'select-one' or 'select-multiple'.
 * @param {Array<Object>} options  The options.
 * @param {boolean}       disabled True for a disabled select.
 * @return {Object} The fake select.
 */
function select( type, options, disabled = false ) {
	const element = { nodeName: 'SELECT', type, options, disabled };
	options.forEach( item => {
		item.parentNode = item.parentNode || element;
	} );
	element.selectedIndex = options.findIndex( item => item.selected );
	return element;
}

const formidableHelpers = readFormidableFunctions( [
	'isVisible',
	'getFieldValue',
	'getSelectValue',
	'getOffsetTop',
	'openCollapsedSection'
] );

/**
 * Load the formidable.js helpers.
 *
 * @return {Object} The helpers and the triggered events.
 */
function loadFormidableHelpers() {
	const triggered = [];
	const context = { jQuery: fakeJQuery( triggered ) };
	runInNewContext(
		`${ formidableHelpers }\nthis.helpers = { isVisible, getFieldValue, getOffsetTop, openCollapsedSection };`,
		context
	);
	return { ...context.helpers, triggered };
}

test( 'isVisible matches jQuery :visible', () => {
	const { isVisible } = loadFormidableHelpers();

	assert.equal( isVisible( fakeElement( { offsetWidth: 10 } ) ), true );
	assert.equal( isVisible( fakeElement( { offsetHeight: 10 } ) ), true );
	// An empty inline element has no size but still has a client rect.
	assert.equal( isVisible( fakeElement( { rects: [ {} ] } ) ), true );
	// display:none, or inside a display:none parent.
	assert.equal( isVisible( fakeElement() ), false );
} );

test( 'getFieldValue matches jQuery .val() for inputs and textareas', () => {
	const { getFieldValue } = loadFormidableHelpers();

	assert.equal( getFieldValue( { nodeName: 'INPUT', value: 'abc' } ), 'abc' );
	assert.equal( getFieldValue( { nodeName: 'INPUT', value: '' } ), '' );
	assert.equal( getFieldValue( { nodeName: 'TEXTAREA', value: 'a\r\nb\r' } ), 'a\nb' );
	assert.equal( getFieldValue( { nodeName: 'DIV', value: undefined } ), '' );
	assert.equal( getFieldValue( { nodeName: 'DIV', value: null } ), '' );
} );

test( 'getFieldValue matches jQuery .val() for a single select', () => {
	const { getFieldValue } = loadFormidableHelpers();

	assert.equal( getFieldValue( select( 'select-one', [ option( 'a' ), option( 'b', { selected: true } ) ] ) ), 'b' );
	assert.equal( getFieldValue( select( 'select-one', [ option( '' ), option( 'b' ) ] ) ), null );
	// A disabled select still returns its value.
	assert.equal( getFieldValue( select( 'select-one', [ option( 'a', { selected: true } ) ], true ) ), 'a' );
	// A selected option that is disabled gives null, so a required select counts as blank.
	assert.equal( getFieldValue( select( 'select-one', [ option( 'a', { selected: true, disabled: true } ) ] ) ), null );

	const disabledGroup = { nodeName: 'OPTGROUP', disabled: true };
	assert.equal(
		getFieldValue( select( 'select-one', [ option( 'a', { selected: true, parentNode: disabledGroup } ) ] ) ),
		null
	);

	const enabledGroup = { nodeName: 'OPTGROUP', disabled: false };
	assert.equal(
		getFieldValue( select( 'select-one', [ option( 'a', { selected: true, parentNode: enabledGroup } ) ] ) ),
		'a'
	);
} );

test( 'getFieldValue matches jQuery .val() for a multiple select', () => {
	const { getFieldValue } = loadFormidableHelpers();
	const disabledGroup = { nodeName: 'OPTGROUP', disabled: true };
	// The array comes from the test context, so copy it into this realm to compare it.
	const values = field => {
		const value = getFieldValue( field );
		assert.ok( Array.isArray( value ) );
		return [ ...value ];
	};

	assert.deepEqual(
		values(
			select( 'select-multiple', [
				option( 'a', { selected: true } ),
				option( 'b', { selected: true, disabled: true } ),
				option( 'c' ),
				option( 'd', { selected: true, parentNode: disabledGroup } ),
				option( 'e', { selected: true } )
			] )
		),
		[ 'a', 'e' ]
	);
	assert.deepEqual( values( select( 'select-multiple', [ option( 'a' ) ] ) ), [] );
} );

test( 'getOffsetTop matches jQuery .offset().top', () => {
	const { getOffsetTop } = loadFormidableHelpers();
	const view = { pageYOffset: 300 };

	assert.equal( getOffsetTop( fakeElement( { rects: [ {} ], top: 50, ownerDocument: { defaultView: view } } ) ), 350 );
	// jQuery returns 0 for an element that is not rendered, not the scroll position.
	assert.equal( getOffsetTop( fakeElement( { top: 0, ownerDocument: { defaultView: view } } ) ), 0 );
} );

test( 'openCollapsedSection clicks the section trigger before the toggle container', () => {
	const { openCollapsedSection, triggered } = loadFormidableHelpers();
	const trigger = fakeElement( { classes: [ 'frm_trigger' ] } );
	const container = fakeElement( { classes: [ 'frm_toggle_container' ], previousElementSibling: trigger } );

	openCollapsedSection( fakeElement( { parentElements: [ container ] } ) );

	assert.deepEqual( triggered, [ [ [ trigger ], 'click' ] ] );
} );

test( 'openCollapsedSection skips a section description to reach the trigger', () => {
	const { openCollapsedSection, triggered } = loadFormidableHelpers();
	const trigger = fakeElement( { classes: [ 'frm_trigger' ] } );
	const description = fakeElement( { previousElementSibling: trigger } );
	const container = fakeElement( { classes: [ 'frm_toggle_container' ], previousElementSibling: description } );

	openCollapsedSection( fakeElement( { parentElements: [ container ] } ) );

	assert.deepEqual( triggered, [ [ [ trigger ], 'click' ] ] );
} );

test( 'openCollapsedSection does nothing without a trigger', () => {
	const { openCollapsedSection, triggered } = loadFormidableHelpers();
	const other = fakeElement();
	const description = fakeElement( { previousElementSibling: other } );

	// Not in a collapsed section.
	openCollapsedSection( fakeElement() );
	// No element before the container.
	openCollapsedSection( fakeElement( { parentElements: [ fakeElement( { classes: [ 'frm_toggle_container' ] } ) ] } ) );
	// The two elements before the container are not triggers.
	openCollapsedSection(
		fakeElement( {
			parentElements: [ fakeElement( { classes: [ 'frm_toggle_container' ], previousElementSibling: description } ) ]
		} )
	);

	assert.deepEqual( triggered, [] );
} );

/**
 * Load the real formidable.js on a page, to call frmFrontForm.scrollMsg() and scrollToID().
 *
 * @param {Object} elements Elements by id.
 * @return {Object} The frmFrontForm API, the fake jQuery, the triggered events and the document.
 */
function loadFrontForm( elements ) {
	const triggered = [];
	const jQuery = fakeJQuery( triggered );
	const documentElement = { scrollTop: 0 };
	const document = {
		documentElement,
		body: { scrollTop: 0, classList: { contains: () => false } },
		getElementById: id => elements[ id ] || null,
		querySelector: () => null,
		querySelectorAll: () => [],
		addEventListener() {}
	};
	const context = {
		document,
		jQuery,
		frm_js: { offset: 4 },
		innerHeight: 800,
		getComputedStyle: () => ( { marginTop: '0px' } ),
		addEventListener() {}
	};
	context.window = context;
	runInNewContext( FORMIDABLE_SOURCE, context );
	return { frmFrontForm: context.window.frmFrontForm, jQuery, triggered, documentElement };
}

/**
 * A rendered element far down the page.
 *
 * @param {number} top The distance from the top of the viewport.
 * @return {Object} The fake element.
 */
function renderedElement( top ) {
	return fakeElement( { rects: [ {} ], top, ownerDocument: { defaultView: { pageYOffset: 0 } } } );
}

test( 'scrollToID focuses the element and scrolls to it', () => {
	const target = renderedElement( 1500 );
	const { frmFrontForm, triggered, documentElement } = loadFrontForm( { target } );

	frmFrontForm.scrollToID( 'target' );

	assert.deepEqual( triggered, [ [ [ target ], 'focus' ] ] );
	assert.equal( documentElement.scrollTop, 1496 );
} );

test( 'scrollMsg still accepts a jQuery object, and focuses every element in it', () => {
	const first = renderedElement( 1500 );
	const second = renderedElement( 2000 );
	const { frmFrontForm, jQuery, triggered, documentElement } = loadFrontForm( {} );

	frmFrontForm.scrollMsg( jQuery( [ first, second ] ), {} );

	assert.deepEqual( triggered, [ [ [ first, second ], 'focus' ] ] );
	// The position comes from the first element, as jQuery .offset() does.
	assert.equal( documentElement.scrollTop, 1496 );
} );

test( 'scrollMsg finds a field container by id inside the form', () => {
	const field = renderedElement( 1500 );
	const form = { querySelector: selector => '#frm_field_7_container' === selector ? field : null };
	const { frmFrontForm, triggered, documentElement } = loadFrontForm( {} );

	frmFrontForm.scrollMsg( '7', form );

	assert.deepEqual( triggered, [ [ [ field ], 'focus' ] ] );
	assert.equal( documentElement.scrollTop, 1496 );
} );

test( 'scrollMsg finds the form container when only a form id is passed', () => {
	const container = renderedElement( 1500 );
	const { frmFrontForm, documentElement } = loadFrontForm( { frm_form_3_container: container } );

	frmFrontForm.scrollMsg( 3 );

	assert.equal( documentElement.scrollTop, 1496 );
} );

test( 'scrollMsg does not scroll to an element that is not rendered', () => {
	const hidden = fakeElement( { ownerDocument: { defaultView: { pageYOffset: 900 } } } );
	const { frmFrontForm, documentElement } = loadFrontForm( { hidden } );

	frmFrontForm.scrollToID( 'hidden' );

	assert.equal( documentElement.scrollTop, 0 );
} );

test( 'scrollMsg returns quietly when there is nothing to scroll to', () => {
	const { frmFrontForm, jQuery, triggered, documentElement } = loadFrontForm( {} );
	const form = { querySelector: () => null };

	// Each of these threw a TypeError from .offset() on an empty jQuery object before.
	assert.doesNotThrow( () => frmFrontForm.scrollToID( 'missing' ) );
	assert.doesNotThrow( () => frmFrontForm.scrollMsg( '7', form ) );
	assert.doesNotThrow( () => frmFrontForm.scrollMsg( jQuery(), form ) );
	assert.doesNotThrow( () => frmFrontForm.scrollMsg( 99 ) );

	assert.deepEqual( triggered, [] );
	assert.equal( documentElement.scrollTop, 0 );
} );

const stripeHelpers = readStripeFunctions( [ 'isVisible', 'disableSubmit' ] );

/**
 * Load the Stripe Lite helpers.
 *
 * @param {boolean} paymentFieldHidden What paymentFieldIsConditionallyHidden() returns.
 * @return {Object} The helpers and the events triggered on the document.
 */
function loadStripeHelpers( paymentFieldHidden = false ) {
	const events = [];
	const context = {
		document: {},
		paymentFieldIsConditionallyHidden: () => paymentFieldHidden,
		triggerCustomEvent: ( target, name, data ) => events.push( [ name, data.form ] )
	};
	runInNewContext( `${ stripeHelpers }\nthis.helpers = { isVisible, disableSubmit };`, context );
	return { ...context.helpers, events };
}

/**
 * A fake submit button.
 *
 * @param {string[]} classes The class names.
 * @return {Object} The fake button.
 */
function button( classes = [] ) {
	return fakeElement( { classes } );
}

test( 'Stripe isVisible matches jQuery, the inverse of :hidden', () => {
	const { isVisible } = loadStripeHelpers();

	assert.equal( isVisible( fakeElement( { offsetHeight: 40 } ) ), true );
	assert.equal( isVisible( fakeElement( { rects: [ {} ] } ) ), true );
	assert.equal( isVisible( fakeElement() ), false );
} );

test( 'Stripe disableSubmit disables every submit button except the previous page button', () => {
	const { disableSubmit, events } = loadStripeHelpers();
	const submit = button();
	const previous = button( [ 'frm_prev_page' ] );
	const form = {
		querySelectorAll: selector => {
			assert.equal( selector, 'input[type="submit"],input[type="button"],button[type="submit"]' );
			return [ submit, previous ];
		}
	};

	disableSubmit( form );

	assert.equal( submit.getAttribute( 'disabled' ), 'disabled' );
	assert.equal( previous.getAttribute( 'disabled' ), null );
	assert.deepEqual( events, [ [ 'frmStripeLiteDisableSubmit', form ] ] );
} );

test( 'Stripe disableSubmit still fires its event when there is no form', () => {
	const { disableSubmit, events } = loadStripeHelpers();

	assert.doesNotThrow( () => disableSubmit( null ) );
	assert.deepEqual( events, [ [ 'frmStripeLiteDisableSubmit', null ] ] );
} );

test( 'Stripe disableSubmit leaves the buttons alone when the payment field is hidden', () => {
	const { disableSubmit, events } = loadStripeHelpers( true );
	const submit = button();

	disableSubmit( { querySelectorAll: () => [ submit ] } );

	assert.equal( submit.getAttribute( 'disabled' ), null );
	assert.deepEqual( events, [] );
} );
