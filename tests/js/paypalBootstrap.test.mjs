/* oxlint-disable import/no-nodejs-modules -- Tests run with the Node test runner. */
import assert from 'node:assert/strict';
import { readFileSync } from 'node:fs';
import { test } from 'node:test';
import { runInNewContext } from 'node:vm';

const source = readFileSync( new URL( '../../paypal/js/frontend.js', import.meta.url ), 'utf8' );

/**
 * Run the real PayPal frontend script with a fake document.
 *
 * Reading the card element is the first thing paypalInit() does.
 *
 * @param {string} readyState The document's readyState when the script runs.
 *
 * @return {Object} The DOMContentLoaded listeners and the number of init runs.
 */
function runScript( readyState ) {
	const state = { listeners: [], initRuns: 0 };
	const document = {
		readyState,
		addEventListener: ( type, callback ) => state.listeners.push( { type, callback } ),
		querySelector: () => {
			state.initRuns++;
			return null;
		}
	};
	const jQuery = () => ( { on: () => {} } );

	runInNewContext( source, {
		window: { frmPayPalVars: {}, paypal: {} },
		frmPayPalVars: { settings: [] },
		document,
		jQuery,
		setInterval,
		clearInterval
	} );

	return state;
}

test( 'PayPal initializes right away when the script runs after DOMContentLoaded', () => {
	const state = runScript( 'complete' );

	assert.equal( state.initRuns, 1 );
} );

test( 'PayPal initializes once on DOMContentLoaded when the script runs while loading', () => {
	const state = runScript( 'loading' );

	assert.equal( state.initRuns, 0 );

	const listeners = state.listeners.filter( listener => 'DOMContentLoaded' === listener.type );
	assert.equal( listeners.length, 1 );

	listeners[ 0 ].callback();
	assert.equal( state.initRuns, 1 );
} );

/**
 * Let pending microtasks run until a condition holds, giving up after a few ticks.
 *
 * @param {Function} isDone Returns true once the awaited state is reached.
 * @return {Promise<void>} Resolves when the condition holds or the tick limit is reached.
 */
async function flushMicrotasksUntil( isDone ) {
	for ( let tick = 0; tick < 10 && ! isDone(); tick++ ) {
		await Promise.resolve();
	}
}

/**
 * Exercise the real initializer while wallet discovery is still waiting.
 *
 * @return {Promise<void>} Resolves after both competing initialization runs finish.
 */
async function checkOverlappingInitialization() {
	const start = source.indexOf( '\tasync function paypalInit()' );
	const end = source.indexOf( '\n\t// ---- Discovery ----', start );
	assert.ok( start >= 0 && end > start, 'PayPal initializer boundaries must exist.' );
	let resume;
	const gate = new Promise( resolve => {
		resume = resolve;
	} );
	let waiting = 0;
	let selectorCount = 0;
	const form = { addEventListener() {} };
	const element = { innerHTML: '', closest: () => form, append() {}, classList: { add() {} } };
	const methods = new Map();
	const context = {
		window: { paypal: { Buttons() {} } },
		document: {
			querySelector: () => element,
			createElement: () => ( { classList: { add() {} }, append() {} } ),
		},
		getPayPalSettings: () => [ { one: 'recurring', paypalLayout: 'card_only' } ],
		getPayPalCardElement: root => root.querySelector( '.frm-card-element' ),
		waitForVisiblePaymentField: async () => {},
		listenForFieldMutations() {},
		listenForSubmitButtonMutations() {},
		paymentMethods: methods,
		discoverPaymentMethods: async ( { buttonsAreEnabled } ) => {
			if ( buttonsAreEnabled ) {
				methods.set( 'paypal', { eligible: true, render: async () => {} } );
			}
		},
		discoverDeferredPaymentMethods: () => {
			waiting++; return gate;
		},
		displayPaymentFailure() {},
		buildRadioGroup: () => {
			selectorCount++; return { style: {} };
		},
		renderMarks() {},
		PRE_RENDER_METHODS: new Set( [ 'paypal' ] ),
		selectPaymentMethod: async () => {},
		handleFormSubmission() {},
		actionsUseConditionalLogic: () => false,
	};
	runInNewContext( `let thisForm, cardElementContainer, isRecurring, selectedMethod; let initRunId = 0;${ source.slice( start, end ) }`, context );
	const first = context.paypalInit();
	await flushMicrotasksUntil( () => waiting >= 1 );
	assert.equal( waiting, 1 );
	const second = context.paypalInit();
	await flushMicrotasksUntil( () => waiting >= 2 );
	assert.equal( waiting, 2 );
	resume();
	await Promise.all( [ first, second ] );
	assert.equal( selectorCount, 1, 'Only the latest run should render the payment selector.' );
}

test( 'PayPal renders only the latest subscription buttons with a saved Card only layout', checkOverlappingInitialization );

test( 'superseded wallet discovery does not register methods in the current run', async () => {
	const start = source.indexOf( '\tasync function discoverDeferredPaymentMethods(' );
	const end = source.indexOf( '\n\t/**', start );
	assert.ok( start >= 0 && end > start, 'Wallet discovery boundaries must exist.' );
	const registered = [];
	const context = {
		frmPayPalVars: { includeGooglePay: true, includeApplePay: false },
		resolveGooglePayEligibility: async () => true,
		registerMethod: key => registered.push( key ),
		renderGooglePayButton() {},
	};
	runInNewContext( `let initRunId = 2;${ source.slice( start, end ) }`, context );
	await context.discoverDeferredPaymentMethods( { buttonsAreEnabled: true, isRecurring: false, runId: 1 } );
	assert.deepEqual( registered, [] );
	await context.discoverDeferredPaymentMethods( { buttonsAreEnabled: true, isRecurring: false, runId: 2 } );
	assert.deepEqual( registered, [ 'google_pay' ] );
} );

test( 'a page change before the PayPal SDK loads leaves initialization to the bootstrap poll', async () => {
	const start = source.indexOf( '\tasync function paypalInit()' );
	const end = source.indexOf( '\n\t// ---- Discovery ----', start );
	assert.ok( start >= 0 && end > start );
	const context = {
		window: {},
		document: { querySelector: () => ( { closest: () => ( {} ) } ) },
		getPayPalSettings: () => [ { one: 'single' } ],
		getPayPalCardElement: root => root.querySelector( '.frm-card-element' ),
	};
	runInNewContext( `let thisForm, cardElementContainer, isRecurring;${ source.slice( start, end ) }`, context );
	await context.paypalInit();
} );

/**
 * Run the real onCancel() with the given in-flight order count and selected method.
 *
 * @param {number}      running  The number of orders in flight when the pop-up closes.
 * @param {string|null} selected The selected payment method key.
 *
 * @return {Object} The remaining count and the keys passed to updateSubmitButtonVisibility().
 */
function cancelWith( running, selected ) {
	const start = source.indexOf( '\tfunction onCancel()' );
	const end = source.indexOf( '\n\t// ---- Submit Button Helpers ----', start );
	assert.ok( start >= 0 && end > start, 'onCancel boundaries must exist.' );
	const updated = [];
	const context = {
		thisForm: { classList: { add() {} } },
		frmFrontForm: { removeSubmitLoading() {} },
		jQuery: value => value,
		updateSubmitButtonVisibility: key => updated.push( key ),
	};
	runInNewContext( `let running = ${ running }; let selectedMethod = ${ JSON.stringify( selected ) };${ source.slice( start, end ) }; function getRunning() { return running; }`, context );
	context.onCancel();

	return { running: context.getRunning(), updated };
}

test( 'closing the PayPal pop-up releases the order it started so Credit Card can enable Submit', () => {
	const result = cancelWith( 1, 'paypal' );

	assert.equal( result.running, 0 );
	assert.deepEqual( result.updated, [ 'paypal' ] );
} );

test( 'cancelling without an order in flight does not push the order count below zero', () => {
	const result = cancelWith( 0, 'paypal' );

	assert.equal( result.running, 0 );
} );

test( 'cancelling while another order is still in flight leaves Submit state alone', () => {
	const result = cancelWith( 2, 'card' );

	assert.equal( result.running, 1 );
	assert.deepEqual( result.updated, [] );
} );

/**
 * Run the real createPayPalButton() and return the config passed to paypal.Buttons().
 *
 * @param {string} fundingSource The PayPal FUNDING constant.
 * @param {string} color         The saved button color.
 *
 * @return {Object} The button config.
 */
function createButtonConfig( fundingSource, color ) {
	const start = source.indexOf( '\tfunction createPayPalButton(' );
	const end = source.indexOf( '\n\t// ---- Google Pay ----', start );
	assert.ok( start >= 0 && end > start, 'Button creation boundaries must exist.' );
	let config;
	const context = {
		frmPayPalVars: { buttonStyle: { color, label: 'paypal' } },
		paypal: {
			Buttons: buttonConfig => {
				config = buttonConfig;
			}
		},
		onApprove() {},
		onError() {},
		onCancel() {},
		createOrder() {},
		createSubscription() {},
	};
	runInNewContext( `${ source.slice( start, end ) }\ncreatePayPalButton( fundingSource, false );`, { ...context, fundingSource } );
	return config;
}

test( 'the PayPal button keeps every color PayPal supports for it', () => {
	[ 'gold', 'blue', 'silver', 'white', 'black' ].forEach( color => {
		assert.equal( createButtonConfig( 'paypal', color ).style.color, color );
	} );
} );

test( 'a funding source drops a color it does not support', () => {
	assert.equal( 'color' in createButtonConfig( 'venmo', 'gold' ).style, false );
	assert.equal( 'color' in createButtonConfig( 'paypal', 'purple' ).style, false );
} );

/**
 * Load the real onError() and createSubscription() with fake form plumbing.
 *
 * @param {number} running The number of orders in flight to start with.
 *
 * @return {Object} The loaded context and the submit-loading calls it made.
 */
function loadErrorHandling( running ) {
	const errorStart = source.indexOf( '\tfunction onError(' );
	const errorEnd = source.indexOf( '\n\t/**', errorStart );
	const subscriptionStart = source.indexOf( '\tasync function createSubscription(' );
	const subscriptionEnd = source.indexOf( '\n\t/**', subscriptionStart );
	assert.ok( errorStart >= 0 && errorEnd > errorStart, 'onError boundaries must exist.' );
	assert.ok( subscriptionStart >= 0 && subscriptionEnd > subscriptionStart, 'createSubscription boundaries must exist.' );
	const restored = [];
	const context = {
		console: { error() {} },
		thisForm: { classList: { add() {}, remove() {} } },
		frmFrontForm: { removeSubmitLoading: ( form, enable ) => restored.push( enable ) },
		frmPayPalVars: { ajax: '', nonce: '' },
		FormData: class {
			append() {}
			delete() {}
		},
		fetch: async () => ( { ok: false, json: async () => ( { data: 'Declined' } ) } ),
		throwServerError: message => {
			throw new Error( message );
		},
		jQuery: value => value,
		enableSubmit() {},
		reportErrorToServer() {},
	};
	runInNewContext(
		`let running = ${ running }; let selectedMethod = 'paypal'; let cardFieldsValid = false;` +
		`${ source.slice( errorStart, errorEnd ) }${ source.slice( subscriptionStart, subscriptionEnd ) }` +
		'function getRunning() { return running; }',
		context
	);

	return { context, restored };
}

test( 'a failed subscription releases the order it started so Submit is restored', async () => {
	const { context, restored } = loadErrorHandling( 0 );

	await assert.rejects( context.createSubscription( {} ) );
	assert.equal( context.getRunning(), 1 );

	context.onError( new Error( 'Declined' ) );
	assert.equal( context.getRunning(), 0 );
	assert.deepEqual( restored, [ 'disable' ] );
} );

test( 'an error without an order in flight does not push the order count below zero', () => {
	const { context, restored } = loadErrorHandling( 0 );

	context.onError( new Error( 'Google Pay failed' ) );
	assert.equal( context.getRunning(), 0 );
	assert.deepEqual( restored, [ 'disable' ] );
} );
