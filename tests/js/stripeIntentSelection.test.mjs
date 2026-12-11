/* oxlint-disable import/no-nodejs-modules -- Tests run with the Node test runner. */
/* eslint-disable sonarjs/code-eval -- The test runs functions from the checked-in Stripe script in a fixture context. */
import assert from 'node:assert/strict';
import { readFileSync } from 'node:fs';
import { test } from 'node:test';
import { runInNewContext } from 'node:vm';
import { parseSync } from '@babel/core';

/**
 * Read named function declarations from the IIFE of the Stripe script.
 *
 * @param {Array<string>} names Function names to read.
 * @return {string} Source of the functions.
 */
function readFunctions( names ) {
	const source = readFileSync( new URL( '../../stripe/js/frmstrp.js', import.meta.url ), 'utf8' );
	const ast = parseSync( source, { configFile: false, babelrc: false } );
	const wrapper = ast.program.body.find( node => 'ExpressionStatement' === node.type ).expression.callee;
	return names.map( name => {
		const declaration = wrapper.body.body.find( node => node.id?.name === name );
		assert.ok( declaration, `${ name } must exist in frmstrp.js` );
		return source.slice( declaration.start, declaration.end );
	} ).join( '\n' );
}

const stripeFunctions = readFunctions( [
	'each',
	'getStripeSettings',
	'getSettingForAction',
	'getActiveStripeSetting',
	'getIntentInputToMount',
	'isSetupIntentMounted',
	'isRecurring',
	'getIntentInputForSecret',
	'stripeLinkMountIsInDocument',
	'handleAmountResponse'
] );

/**
 * A hidden intent input.
 *
 * @param {string} value The client secret.
 * @param {Object} attrs The data attributes.
 * @return {Object} The fake input.
 */
function intentInput( value, attrs = {} ) {
	return {
		value,
		attrs: { ...attrs },
		getAttribute( name ) {
			return this.attrs[ name ] ?? null;
		},
		setAttribute( name, attrValue ) {
			this.attrs[ name ] = String( attrValue );
		}
	};
}

/**
 * A form holding intent inputs.
 *
 * @param {Array<Object>} inputs The intent inputs.
 * @return {Object} The fake form.
 */
function intentForm( inputs ) {
	return {
		querySelectorAll: () => inputs,
		querySelector: selector => selector.includes( '[data-active="1"]' ) ? inputs.find( input => '1' === input.getAttribute( 'data-active' ) ) || null : inputs[ 0 ] || null
	};
}

const oneTimeAndRecurring = [
	{ id: 11, gateways: [ 'stripe' ], one: 'single' },
	{ id: 12, gateways: [ 'stripe' ], one: 'recurring' }
];

/**
 * Load the Stripe functions with fake globals.
 *
 * @param {Array<Object>} settings Gateway settings, as in frm_stripe_vars.settings.
 * @return {Object} The loaded functions and what they did.
 */
function loadStripe( settings = oneTimeAndRecurring ) {
	const state = { remounted: false, fetched: 0, attached: true };
	const context = {
		frm_stripe_vars: { settings },
		document: { contains: () => state.attached },
		elements: { fetchUpdates: () => state.fetched++ },
		remountStripeLinkElements: input => {
			state.remounted = input;
		}
	};
	const code = `const SETUP_INTENT_PREFIX = 'seti_';
let mountedIntentInput = false;
let isStripeLink = true;
let stripeLinkMount = false;
let linkSubmitting = false;
${ stripeFunctions }
({
	getIntentInputToMount,
	isSetupIntentMounted,
	getActiveStripeSetting,
	handleAmountResponse,
	mount: input => {
		mountedIntentInput = input;
		stripeLinkMount = { cardElement: {} };
	},
	setLinkSubmitting: value => {
		linkSubmitting = value;
	}
})`;
	return { ...runInNewContext( code, context ), state };
}

test( 'Stripe mounts the intent the server marked active, not the first one', () => {
	const setup = intentInput( 'seti_1_secret_a', { 'data-action': '12', 'data-active': '0' } );
	const payment = intentInput( 'pi_1_secret_b', { 'data-action': '11', 'data-active': '1' } );
	const stripe = loadStripe();

	assert.equal( stripe.getIntentInputToMount( intentForm( [ setup, payment ] ), 5 ), payment );
} );

test( 'Stripe falls back to the first input with a known action when none is active', () => {
	const unknown = intentInput( 'pi_1_secret_a', { 'data-action': '99' } );
	const known = intentInput( 'pi_2_secret_b', { 'data-action': '11' } );
	const stripe = loadStripe();

	assert.equal( stripe.getIntentInputToMount( intentForm( [ unknown, known ] ), 5 ), known );
	assert.equal( stripe.getIntentInputToMount( intentForm( [ unknown ] ), 5 ), unknown );
	assert.equal( stripe.getIntentInputToMount( intentForm( [] ), 5 ), false );
} );

test( 'Stripe confirms with the type of the mounted intent, not whether any action is recurring', () => {
	const stripe = loadStripe();

	// With nothing mounted, any recurring action still means a setup intent, as before.
	assert.equal( stripe.isSetupIntentMounted(), true );

	stripe.mount( intentInput( 'pi_1_secret_b', { 'data-action': '11' } ) );
	assert.equal( stripe.isSetupIntentMounted(), false );
	assert.equal( stripe.getActiveStripeSetting().id, 11 );

	stripe.mount( intentInput( 'seti_1_secret_a', { 'data-action': '12' } ) );
	assert.equal( stripe.isSetupIntentMounted(), true );
	assert.equal( stripe.getActiveStripeSetting().id, 12 );
} );

test( 'Stripe remounts when conditional logic moves the payment to the other intent', () => {
	const setup = intentInput( 'seti_1_secret_a', { 'data-action': '12', 'data-active': '0' } );
	const payment = intentInput( 'pi_1_secret_b', { 'data-action': '11', 'data-active': '1' } );
	const form = intentForm( [ setup, payment ] );
	const stripe = loadStripe();

	stripe.mount( payment );
	stripe.handleAmountResponse(
		{
			success: true,
			data: {
				intents: [
					{ id: setup.value, action: 12, active: true },
					{ id: payment.value, action: 11, active: false, changed: false }
				]
			}
		},
		form
	);

	assert.equal( stripe.state.remounted, setup );
	assert.equal( setup.getAttribute( 'data-active' ), '1' );
	assert.equal( payment.getAttribute( 'data-active' ), '0' );
	assert.equal( stripe.state.fetched, 0 );
} );

test( 'Stripe only refreshes the elements when the mounted intent stays active and its amount changed', () => {
	const payment = intentInput( 'pi_1_secret_b', { 'data-action': '11', 'data-active': '1' } );
	const form = intentForm( [ payment ] );
	const stripe = loadStripe();

	stripe.mount( payment );
	stripe.handleAmountResponse( { success: true, data: { intents: [ { id: payment.value, action: 11, active: true, changed: true } ] } }, form );

	assert.equal( stripe.state.remounted, false );
	assert.equal( stripe.state.fetched, 1 );

	stripe.handleAmountResponse( '', form );
	assert.equal( stripe.state.fetched, 1 );
} );

test( 'Stripe ignores an amount response that arrives while a Stripe Link payment is being submitted', () => {
	const payment = intentInput( 'pi_1_secret_b', { 'data-action': '11', 'data-active': '1' } );
	const form = intentForm( [ payment ] );
	const stripe = loadStripe();
	const response = { success: true, data: { intents: [ { id: payment.value, action: 11, active: true, changed: true } ] } };

	stripe.mount( payment );
	stripe.setLinkSubmitting( true );
	stripe.handleAmountResponse( response, form );

	assert.equal( stripe.state.fetched, 0, 'The filled Payment Element should not be refreshed while paying.' );

	stripe.setLinkSubmitting( false );
	stripe.handleAmountResponse( response, form );

	assert.equal( stripe.state.fetched, 1, 'The amount should refresh again once the submit is over.' );
} );

test( 'Stripe ignores an amount response that arrives after a page change replaced the elements', () => {
	const payment = intentInput( 'pi_1_secret_b', { 'data-action': '11', 'data-active': '1' } );
	const form = intentForm( [ payment ] );
	const stripe = loadStripe();

	stripe.mount( payment );
	stripe.state.attached = false;
	stripe.handleAmountResponse( { success: true, data: { intents: [ { id: payment.value, action: 11, active: true, changed: true } ] } }, form );

	assert.equal( stripe.state.remounted, false );
	assert.equal( stripe.state.fetched, 0 );
} );
