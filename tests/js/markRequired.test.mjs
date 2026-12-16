import assert from 'node:assert/strict';
import { createRequire } from 'node:module';
import { test } from 'node:test';

// Provides the global wp.i18n, so it must be imported before the module that reads it.
import './wpI18nGlobal.mjs';

const require = createRequire( import.meta.url );

const labelCalls = [];

/**
 * A jQuery collection that records the classes added to or removed from the field label.
 *
 * @param {string} selector The selector the collection was made from.
 * @return {Object} The collection.
 */
function collection( selector ) {
	const self = {
		length: 1,
		0: {},
		addClass: name => {
			labelCalls.push( { selector, call: 'addClass', name } );
			return self;
		},
		removeClass: name => {
			labelCalls.push( { selector, call: 'removeClass', name } );
			return self;
		},
		val: () => '*',
		css: () => self,
		children: () => self,
		fadeIn: () => self,
		fadeOut: () => self,
		closest: () => self
	};
	return self;
}

globalThis.jQuery = collection;

const { markRequired } = require( '../../js/src/admin/builder/fieldOptions.js' )( {}, {} );

/**
 * The Required checkbox of field 5, as it is when its click handler runs.
 *
 * @param {boolean} checked  The checked state during the click, after the browser toggled it.
 * @param {boolean} readOnly Whether the box is read-only.
 * @return {Object} The checkbox.
 */
function requiredBox( checked, readOnly ) {
	return { id: 'frm_req_field_5', checked, readOnly };
}

test( 'clicking the read-only Required box keeps the required asterisk', () => {
	labelCalls.length = 0;

	// The browser has toggled the box to unchecked while the click runs, and reverts it after "return false".
	markRequired.call( requiredBox( false, true ) );

	assert.deepEqual( labelCalls, [], 'The label is left alone.' );
} );

test( 'unchecking the Required box hides the required asterisk', () => {
	labelCalls.length = 0;

	markRequired.call( requiredBox( false, false ) );

	assert.deepEqual( labelCalls, [ { selector: '#field_label_5 .frm_required', call: 'addClass', name: 'frm_hidden' } ] );
} );

test( 'checking the Required box shows the required asterisk', () => {
	labelCalls.length = 0;

	markRequired.call( requiredBox( true, false ) );

	assert.deepEqual( labelCalls, [ { selector: '#field_label_5 .frm_required', call: 'removeClass', name: 'frm_hidden' } ] );
} );
