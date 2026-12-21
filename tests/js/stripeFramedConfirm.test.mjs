/* oxlint-disable import/no-nodejs-modules -- Tests run with the Node test runner. */
/* eslint-disable sonarjs/code-eval -- The test runs the checked-in Stripe script in a fixture context. */
import assert from 'node:assert/strict';
import { readFileSync } from 'node:fs';
import { test } from 'node:test';
import { runInNewContext } from 'node:vm';
import { parseSync } from '@babel/core';

const source = readFileSync( new URL( '../../stripe/js/frmstrp.js', import.meta.url ), 'utf8' );
const ast = parseSync( source, { configFile: false, babelrc: false } );
const wrapper = ast.program.body[ 0 ].expression.callee;
const linkSubmit = wrapper.body.body.find( node => 'stripeLinkSubmit' === node.id?.name );
if ( ! linkSubmit ) {
	throw new Error( 'stripeLinkSubmit must exist in the Stripe frontend' );
}

const names = [ 'confirmPayment', 'getReturnUrl', 'handleConfirmPromise', 'finishFramedConfirm' ];
const functions = names.map( name => {
	const declaration = linkSubmit.body.body.find( node => node.id?.name === name );
	assert.ok( declaration, `${ name } must exist in stripeLinkSubmit` );
	return source.slice( declaration.start, declaration.end );
} ).join( '\n' );

/**
 * Load the production confirmation functions with a mocked Stripe instance and window.
 *
 * @param {Object}  options
 * @param {boolean} options.framed    Whether the form runs inside a frame.
 * @param {Object}  options.result    The result the Stripe confirmation resolves with.
 * @param {boolean} options.recurring Whether the payment is recurring, so confirmSetup is used.
 * @param {string}  options.ajax      The admin AJAX URL used to build the return URL.
 * @return {Object} The loaded functions and the state they changed.
 */
function setup( { framed = true, result = {}, recurring = false, ajax = 'https://example.com/wp-admin/admin-ajax.php' } = {} ) {
	const top = {};
	const state = {
		params: null,
		confirmFunction: '',
		errors: [],
		window: { top, location: { href: '' } }
	};
	state.window.self = framed ? {} : top;

	const confirm = name => params => {
		state.params = params;
		state.confirmFunction = name;
		return Promise.resolve( result );
	};

	const context = {
		URL,
		window: state.window,
		elements: {},
		meta: {},
		frm_stripe_vars: { ajax },
		frmstripe: { confirmPayment: confirm( 'confirmPayment' ), confirmSetup: confirm( 'confirmSetup' ) },
		checkEventDataForError: () => true,
		reloadOnBackForward: () => {},
		isRecurring: () => recurring,
		addBillingDetailsToParams: params => {
			params.confirmParams.payment_method_data = { billing_details: {} };
			return params;
		},
		handleConfirmPaymentError: error => state.errors.push( error )
	};
	const loaded = runInNewContext( `${ functions }\n({ confirmPayment, handleConfirmPromise })`, context );
	return { ...loaded, state };
}

/**
 * Run the confirmation and wait for the Stripe promise to settle.
 *
 * @param {Object} options The setup options.
 * @return {Promise<Object>} The state after the confirmation finished.
 */
async function runConfirm( options ) {
	const { confirmPayment, state } = setup( options );
	confirmPayment( {} );
	await new Promise( resolve => setImmediate( resolve ) );
	return state;
}

test( 'a framed form asks Stripe to redirect only when required', async () => {
	const state = await runConfirm( { result: { paymentIntent: { id: 'pi_1', client_secret: 'secret', status: 'succeeded' } } } );
	assert.equal( state.params.redirect, 'if_required' );
} );

test( 'a top level form keeps the Stripe redirect', async () => {
	const state = await runConfirm( { framed: false, result: { paymentIntent: { id: 'pi_1', client_secret: 'secret', status: 'succeeded' } } } );
	assert.equal( state.params.redirect, undefined );
	assert.equal( state.window.location.href, '' );
} );

test( 'a framed payment opens the return URL with the payment intent parameters', async () => {
	const state = await runConfirm( { result: { paymentIntent: { id: 'pi_1', client_secret: 'pi_secret', status: 'succeeded' } } } );
	const url = new URL( state.window.location.href );
	assert.equal( url.origin + url.pathname, 'https://example.com/wp-admin/admin-ajax.php' );
	assert.equal( url.searchParams.get( 'action' ), 'frmstrplinkreturn' );
	assert.equal( url.searchParams.get( 'payment_intent' ), 'pi_1' );
	assert.equal( url.searchParams.get( 'payment_intent_client_secret' ), 'pi_secret' );
	assert.equal( url.searchParams.get( 'redirect_status' ), 'succeeded' );
} );

test( 'a framed recurring payment opens the return URL with the setup intent parameters', async () => {
	const state = await runConfirm( { recurring: true, result: { setupIntent: { id: 'seti_1', client_secret: 'seti_secret', status: 'succeeded' } } } );
	const url = new URL( state.window.location.href );
	assert.equal( state.confirmFunction, 'confirmSetup' );
	assert.equal( url.searchParams.get( 'setup_intent' ), 'seti_1' );
	assert.equal( url.searchParams.get( 'setup_intent_client_secret' ), 'seti_secret' );
	assert.equal( url.searchParams.get( 'payment_intent' ), null );
} );

test( 'intent statuses map to the redirect status Stripe would send', async () => {
	const expected = {
		succeeded: 'succeeded',
		processing: 'pending',
		requires_capture: 'succeeded',
		requires_payment_method: 'failed',
		canceled: 'failed'
	};

	for ( const [ status, redirectStatus ] of Object.entries( expected ) ) {
		const state = await runConfirm( { result: { paymentIntent: { id: 'pi_1', client_secret: 'secret', status } } } );
		assert.equal( new URL( state.window.location.href ).searchParams.get( 'redirect_status' ), redirectStatus, status );
	}
} );

test( 'an existing query string on the AJAX URL is kept', async () => {
	const state = await runConfirm( {
		ajax: 'https://example.com/wp-admin/admin-ajax.php?lang=fr',
		result: { paymentIntent: { id: 'pi_1', client_secret: 'secret', status: 'succeeded' } }
	} );
	const url = new URL( state.window.location.href );
	assert.equal( url.searchParams.get( 'lang' ), 'fr' );
	assert.equal( url.searchParams.get( 'action' ), 'frmstrplinkreturn' );
	assert.equal( url.searchParams.get( 'payment_intent' ), 'pi_1' );
} );

test( 'a confirmation error shows the error and does not navigate', async () => {
	const error = { message: 'Your card was declined.' };
	// The intent is present so only the early return after the error prevents the navigation.
	const state = await runConfirm( { result: { error, paymentIntent: { id: 'pi_1', client_secret: 'secret', status: 'requires_payment_method' } } } );
	assert.deepEqual( state.errors, [ error ] );
	assert.equal( state.window.location.href, '' );
} );

test( 'a result without an intent does not navigate', async () => {
	const state = await runConfirm( { result: {} } );
	assert.equal( state.window.location.href, '' );
	assert.deepEqual( state.errors, [] );
} );
