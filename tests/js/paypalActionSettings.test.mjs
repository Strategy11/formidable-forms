/* oxlint-disable import/no-nodejs-modules -- Tests run with the Node test runner. */
/* eslint-disable sonarjs/code-eval -- The test runs the checked-in PayPal action settings script in a fixture context. */
import assert from 'node:assert/strict';
import { readFileSync } from 'node:fs';
import { test } from 'node:test';
import { runInNewContext } from 'node:vm';

const source = readFileSync( new URL( '../../paypal/js/action.js', import.meta.url ), 'utf8' );

const LAYOUT_SELECTOR = 'select[name*="[post_content][paypal_layout]"]';
const TYPE_SELECTOR = 'select.frm_trans_type';
const PAYPAL_CHECKED_SELECTOR = 'input[name*="[post_content][gateway]"][value="paypal"]:checked';

/**
 * Build a fake element with a class list.
 *
 * @param {string[]} classes The starting class names.
 * @return {Object} The fake element.
 */
function fakeElement( classes = [] ) {
	const classSet = new Set( classes );
	return {
		classList: {
			contains: name => classSet.has( name ),
			toggle: ( name, force ) => {
				if ( force ) {
					classSet.add( name );
				} else {
					classSet.delete( name );
				}
			}
		}
	};
}

/**
 * Run the real PayPal action settings script against a fake action.
 *
 * @param {Object} values           The starting setting values.
 * @param {string} values.layout    The PayPal layout value.
 * @param {string} values.type      The payment type value.
 * @param {string} [values.gateway] The selected gateway.
 * @return {Object} The fake elements and a change trigger.
 */
function setUp( { layout, type, gateway = 'paypal' } ) {
	const buttonSettings = fakeElement( 'card_only' === layout || 'paypal' !== gateway ? [ 'frm_hidden' ] : [] );
	const layoutSetting = fakeElement( 'recurring' === type ? [ 'frm_hidden' ] : [] );
	const elements = {
		'.frm_paypal_button_settings': buttonSettings,
		'.frm_paypal_layout_setting': layoutSetting
	};
	const settings = { querySelector: selector => elements[ selector ] || null };
	const layoutSelect = { value: layout, closest: () => settings };
	const typeSelect = { value: type, closest: () => settings };
	elements[ LAYOUT_SELECTOR ] = layoutSelect;
	elements[ TYPE_SELECTOR ] = typeSelect;
	elements[ PAYPAL_CHECKED_SELECTOR ] = 'paypal' === gateway ? {} : null;

	const handlers = {};
	const jQuery = () => ( {
		on: ( event, selector, handler ) => {
			handlers[ selector ] = handler;
		}
	} );

	runInNewContext( source, {
		document: { getElementById: () => new EventTarget() },
		jQuery
	} );

	return {
		buttonSettings,
		layoutSetting,
		change( which, value ) {
			const select = 'layout' === which ? layoutSelect : typeSelect;
			select.value = value;
			handlers[ 'layout' === which ? LAYOUT_SELECTOR : TYPE_SELECTOR ].call( select );
		}
	};
}

test( 'Card only layout hides the PayPal button settings for a one-time payment', () => {
	const { buttonSettings, change } = setUp( { layout: 'card_and_checkout', type: 'single' } );

	change( 'layout', 'card_only' );
	assert.equal( buttonSettings.classList.contains( 'frm_hidden' ), true );
} );

test( 'Card only layout keeps the PayPal button settings for a subscription', () => {
	const { buttonSettings, change } = setUp( { layout: 'card_and_checkout', type: 'recurring' } );

	change( 'layout', 'card_only' );
	assert.equal( buttonSettings.classList.contains( 'frm_hidden' ), false );
} );

test( 'switching a Card only action to a subscription shows the PayPal button settings', () => {
	const { buttonSettings, layoutSetting, change } = setUp( { layout: 'card_only', type: 'single' } );

	change( 'type', 'recurring' );
	assert.equal( layoutSetting.classList.contains( 'frm_hidden' ), true );
	assert.equal( buttonSettings.classList.contains( 'frm_hidden' ), false );

	change( 'type', 'single' );
	assert.equal( layoutSetting.classList.contains( 'frm_hidden' ), false );
	assert.equal( buttonSettings.classList.contains( 'frm_hidden' ), true );
} );

[ 'square', 'stripe' ].forEach( gateway => {
	test( `changing the payment type keeps the PayPal button settings hidden for ${ gateway }`, () => {
		const { buttonSettings, change } = setUp( { layout: 'card_and_checkout', type: 'single', gateway } );

		change( 'type', 'recurring' );
		assert.equal( buttonSettings.classList.contains( 'frm_hidden' ), true );

		change( 'type', 'single' );
		assert.equal( buttonSettings.classList.contains( 'frm_hidden' ), true );
	} );
} );
