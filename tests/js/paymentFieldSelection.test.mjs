/* oxlint-disable import/no-nodejs-modules -- Tests run with the Node test runner. */
import assert from 'node:assert/strict';
import { readFileSync } from 'node:fs';
import { test } from 'node:test';
import { runInNewContext } from 'node:vm';
import { parseSync } from '@babel/core';

/**
 * Read named function declarations from the IIFE of a gateway script.
 *
 * @param {string}        path  Script path, relative to this file.
 * @param {Array<string>} names Function names to read.
 * @return {string} Source of the functions.
 */
function readFunctions( path, names ) {
	const source = readFileSync( new URL( path, import.meta.url ), 'utf8' );
	const ast = parseSync( source, { configFile: false, babelrc: false } );
	const wrapper = ast.program.body.find( node => 'ExpressionStatement' === node.type ).expression.callee;
	return names.map( name => {
		const declaration = wrapper.body.body.find( node => node.id?.name === name );
		assert.ok( declaration, `${ name } must exist in ${ path }` );
		return source.slice( declaration.start, declaration.end );
	} ).join( '\n' );
}

/**
 * A minimal element supporting the selectors the gateway scripts use.
 */
class FakeElement {
	/**
	 * @param {string}             tag           Tag name.
	 * @param {Object}             attrs         The element attributes.
	 * @param {string}             attrs.id      The element id.
	 * @param {Array<string>}      attrs.classes The class names.
	 * @param {Array<FakeElement>} children      Child elements.
	 */
	constructor( tag, { id = '', classes = [] } = {}, children = [] ) {
		this.tag = tag;
		this.id = id;
		this.classes = new Set( classes );
		this.style = { display: '' };
		this.parentElement = null;
		this.children = children;
		this.attributes = {};
		this.classList = {
			add: name => this.classes.add( name ),
			contains: name => this.classes.has( name )
		};
		children.forEach( child => {
			child.parentElement = this;
		} );
	}

	/**
	 * @param {string} selector A tag, #id or .class selector.
	 * @return {boolean} True if this element matches.
	 */
	matches( selector ) {
		if ( selector.startsWith( '#' ) ) {
			return this.id === selector.slice( 1 );
		}
		if ( selector.startsWith( '.' ) ) {
			return this.classes.has( selector.slice( 1 ) );
		}
		return this.tag === selector;
	}

	/**
	 * @param {string} selector A simple selector.
	 * @return {FakeElement|null} This element or the nearest ancestor matching the selector.
	 */
	closest( selector ) {
		for ( let element = this; element; element = element.parentElement ) {
			if ( element.matches( selector ) ) {
				return element;
			}
		}
		return null;
	}

	/**
	 * @return {Array<FakeElement>} All descendants in document order.
	 */
	descendants() {
		return this.children.flatMap( child => [ child, ...child.descendants() ] );
	}

	/**
	 * @param {string} selector The submit button selector disableSubmit() uses.
	 * @return {Array<FakeElement>} The button descendants.
	 */
	querySelectorAll( selector ) {
		assert.equal( selector, 'input[type="submit"],input[type="button"],button[type="submit"]' );
		return this.descendants().filter( element => 'button' === element.tag );
	}

	/**
	 * @param {string} name  The attribute name.
	 * @param {string} value The attribute value.
	 */
	setAttribute( name, value ) {
		this.attributes[ name ] = String( value );
	}

	/**
	 * @param {string} name The attribute name.
	 * @return {string|null} The attribute value.
	 */
	getAttribute( name ) {
		return name in this.attributes ? this.attributes[ name ] : null;
	}

	/**
	 * @param {string} selector One simple selector, or an ancestor and a descendant selector.
	 * @return {FakeElement|null} The first matching descendant.
	 */
	querySelector( selector ) {
		const [ ancestor, target ] = selector.includes( ' ' ) ? selector.split( ' ' ) : [ null, selector ];
		return this.descendants().find( element => element.matches( target ) && ( ! ancestor || element.parentElement.closest( ancestor ) ) ) || null;
	}
}

/**
 * Build a form with a Payment field for two gateways.
 *
 * @param {number} firstFieldId  ID of the Payment field placed first in the form.
 * @param {number} secondFieldId ID of the Payment field placed second in the form.
 * @return {Object} The document, form, submit button, and card element of each field.
 */
function buildForm( firstFieldId, secondFieldId ) {
	const cards = {};
	const fields = [ firstFieldId, secondFieldId ].map( fieldId => {
		cards[ fieldId ] = new FakeElement( 'div', { classes: [ 'frm-card-element' ] } );
		return new FakeElement( 'div', { id: `frm_field_${ fieldId }_container`, classes: [ 'frm_form_field' ] }, [ cards[ fieldId ] ] );
	} );
	const submit = new FakeElement( 'button' );
	const previous = new FakeElement( 'button', { classes: [ 'frm_prev_page' ] } );
	const form = new FakeElement( 'form', {}, [ ...fields, previous, submit ] );
	const document = new FakeElement( '#document', {}, [ form ] );
	return { document, form, submit, previous, cards };
}

const stripeFunctions = readFunctions( '../../stripe/js/frmstrp.js', [
	'each',
	'getStripeSettings',
	'getSettingForAction',
	'getActiveStripeSetting',
	'getCardElement',
	'paymentFieldIsConditionallyHidden',
	'listenForFieldMutations',
	'readyToSubmitStripeLink',
	'submitButtonIsConditionallyDisabled',
	'enableSubmit',
	'disableSubmit'
] );

/**
 * Load the Stripe functions with fake globals.
 *
 * @param {Array<Object>} settings      Gateway settings, as in frm_stripe_vars.settings.
 * @param {boolean}       proDisablesIt Whether Pro's conditional logic disables the submit button.
 * @return {Object} The loaded functions and what they did to the submit button.
 */
function loadStripe( settings, proDisablesIt = false ) {
	const state = { enabled: 0, observers: [] };
	const context = {
		window: {
			frmProForm: { submitButtonIsConditionallyDisabled: () => proDisablesIt }
		},
		document: {},
		frm_stripe_vars: { settings },
		frmFrontForm: {
			removeSubmitLoading: () => state.enabled++
		},
		MutationObserver: class {
			constructor( callback ) {
				this.targets = [];
				state.observers.push( callback );
			}

			observe( target ) {
				this.targets.push( target );
			}
		}
	};
	const code = `let thisForm = false;
let running = 100;
let linkAuthenticationElementIsComplete = false;
let stripeLinkElementIsComplete = false;
let failedPaymentCleanupPending = false;
let mountedIntentInput = false;
const triggerCustomEvent = () => {};
${ stripeFunctions }
({
	getCardElement,
	paymentFieldIsConditionallyHidden,
	listenForFieldMutations,
	disableSubmit,
	setCleanupPending: value => {
		failedPaymentCleanupPending = value;
	}
})`;
	return { ...runInNewContext( code, context ), state };
}

const stripeAndPayPal = [
	{ gateways: [ 'paypal' ], credit_card: '6' },
	{ gateways: [ 'stripe' ], credit_card: '5' }
];

test( 'Stripe uses its own Payment field when another gateway\'s field comes first', () => {
	const { document, form, cards } = buildForm( 6, 5 );
	const stripe = loadStripe( stripeAndPayPal );

	assert.equal( stripe.getCardElement( document ), cards[ 5 ] );
	assert.equal( stripe.getCardElement( form ), cards[ 5 ] );
} );

test( 'Stripe falls back to the first Payment field when its action has none set', () => {
	const { document, cards } = buildForm( 6, 5 );
	const stripe = loadStripe( [ { gateways: [ 'stripe' ], credit_card: '' } ] );

	assert.equal( stripe.getCardElement( document ), cards[ 6 ] );
} );

test( 'Stripe does not disable submit while its Payment field is hidden', () => {
	const { form, submit, previous, cards } = buildForm( 6, 5 );
	const stripe = loadStripe( stripeAndPayPal );

	cards[ 5 ].parentElement.style.display = 'none';
	stripe.disableSubmit( form );
	assert.equal( submit.getAttribute( 'disabled' ), null );

	cards[ 5 ].parentElement.style.display = '';
	stripe.disableSubmit( form );
	assert.equal( submit.getAttribute( 'disabled' ), 'disabled' );
	assert.equal( previous.getAttribute( 'disabled' ), null );
} );

test( 'Stripe treats its Payment field as hidden when its section is hidden', () => {
	const { form, cards } = buildForm( 6, 5 );
	const section = new FakeElement( 'div', { classes: [ 'frm_section_heading' ] }, [ cards[ 5 ].parentElement ] );
	section.parentElement = form;
	form.children[ 1 ] = section;
	const stripe = loadStripe( stripeAndPayPal );

	assert.equal( stripe.paymentFieldIsConditionallyHidden( form ), false );
	section.style.display = 'none';
	assert.equal( stripe.paymentFieldIsConditionallyHidden( form ), true );
} );

test( 'Hiding the Stripe Payment field enables submit', () => {
	const { form, cards } = buildForm( 6, 5 );
	const stripe = loadStripe( stripeAndPayPal );

	stripe.listenForFieldMutations( form, cards[ 5 ] );
	cards[ 5 ].parentElement.style.display = 'none';
	stripe.state.observers[ 0 ]();

	assert.equal( stripe.state.enabled, 1 );
} );

test( 'Hiding the Stripe Payment field keeps a Pro rule that disables submit', () => {
	const { form, cards } = buildForm( 6, 5 );
	const stripe = loadStripe( stripeAndPayPal, true );

	stripe.listenForFieldMutations( form, cards[ 5 ] );
	cards[ 5 ].parentElement.style.display = 'none';
	stripe.state.observers[ 0 ]();

	assert.equal( stripe.state.enabled, 0 );
} );

test( 'Hiding the Stripe Payment field during failed-payment cleanup keeps submit disabled', () => {
	const { form, cards } = buildForm( 6, 5 );
	const stripe = loadStripe( stripeAndPayPal );

	stripe.listenForFieldMutations( form, cards[ 5 ] );
	stripe.setCleanupPending( true );
	cards[ 5 ].parentElement.style.display = 'none';
	stripe.state.observers[ 0 ]();
	assert.equal( stripe.state.enabled, 0 );

	stripe.setCleanupPending( false );
	stripe.state.observers[ 0 ]();
	assert.equal( stripe.state.enabled, 1 );
} );

test( 'PayPal uses its own Payment field when another gateway\'s field comes first', () => {
	const { document, form, cards } = buildForm( 5, 6 );
	const code = `${ readFunctions( '../../paypal/js/frontend.js', [ 'getPayPalSettings', 'getPayPalCardElement' ] ) }
getPayPalCardElement`;
	const getPayPalCardElement = runInNewContext( code, { frmPayPalVars: { settings: stripeAndPayPal } } );

	assert.equal( getPayPalCardElement( document ), cards[ 6 ] );
	assert.equal( getPayPalCardElement( form ), cards[ 6 ] );
} );

test( 'Square uses its own Payment field when another gateway\'s field comes first', () => {
	const { document, form, cards } = buildForm( 5, 6 );
	const code = `${ readFunctions( '../../square/js/frontend.js', [ 'getSquareCardElement' ] ) }
getSquareCardElement`;
	const settings = [
		{ gateways: [ 'stripe' ], credit_card: '5' },
		{ gateways: [ 'square' ], credit_card: '6' }
	];
	const getSquareCardElement = runInNewContext( code, { frmSquareVars: { settings } } );

	assert.equal( getSquareCardElement( document ), cards[ 6 ] );
	assert.equal( getSquareCardElement( form ), cards[ 6 ] );
} );
