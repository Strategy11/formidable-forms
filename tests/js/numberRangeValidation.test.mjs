import assert from 'node:assert/strict';
import { readFileSync } from 'node:fs';
import { test } from 'node:test';
import { runInNewContext } from 'node:vm';

const source = readFileSync( new URL( '../../js/formidable.js', import.meta.url ), 'utf8' );

/**
 * Run JavaScript validation for a form holding one field, a number field unless props sets another type.
 *
 * @param {string} value    The typed value.
 * @param {Object} validity The field's ValidityState flags.
 * @param {Object} attrs    The field's data attributes.
 * @param {Object} props    Other field properties, like disabled or type.
 * @return {string|undefined} The error for the field.
 */
function getFieldErrors( value, validity, attrs, props = {} ) {
	const field = {
		type: 'number',
		...props,
		name: 'item_meta[12]',
		value,
		validity: { valid: ! Object.values( validity ).includes( true ), ...validity },
		pattern: null,
		classList: { contains: () => false },
		getAttribute: name => attrs[ name ] ?? null,
		hasAttribute: name => name in attrs
	};
	const form = {
		classList: { contains: () => false },
		querySelector: () => null,
		querySelectorAll: selector => selector === 'input,select,textarea' ? [ field ] : []
	};
	function jQuery() {
		return { ready() {}, hasClass: () => true, querySelectorAll: () => [] };
	}
	const context = {
		window: {},
		document: { body: { classList: { contains: () => false } }, dispatchEvent() {} },
		jQuery,
		CustomEvent() {}
	};

	runInNewContext( source, context );
	context.frmFrontForm = context.window.frmFrontForm;

	return context.window.frmFrontForm.getAjaxFormErrors( form )[ 12 ];
}

const attrs = {
	'data-invmsg': 'Enter a number',
	'data-minmsg': 'Please select a higher number',
	'data-maxmsg': 'Please select a lower number'
};

test( 'A number below the minimum shows the minimum message', () => {
	assert.equal( getFieldErrors( '1', { rangeUnderflow: true }, attrs ), 'Please select a higher number' );
} );

test( 'A number above the maximum shows the maximum message', () => {
	assert.equal( getFieldErrors( '5000', { rangeOverflow: true }, attrs ), 'Please select a lower number' );
} );

test( 'A number within range has no error', () => {
	assert.equal( getFieldErrors( '10', {}, attrs ), undefined );
} );

test( 'A range failure without range messages falls back to the invalid message', () => {
	assert.equal( getFieldErrors( '1', { rangeUnderflow: true }, { 'data-invmsg': 'Enter a number' } ), 'Enter a number' );
} );

test( 'A disabled number outside the range has no error, since it is not submitted', () => {
	assert.equal( getFieldErrors( '1', { rangeUnderflow: true }, attrs, { disabled: true } ), undefined );
} );

test( 'A disabled URL the browser rejects has no error, since it is not submitted', () => {
	// The value passes Formidable's URL pattern, so only the browser's typeMismatch (bad port) flags it.
	const value = 'http://example.com:abc';
	const urlAttrs = { 'data-invmsg': 'Website is invalid' };

	assert.equal( getFieldErrors( value, { typeMismatch: true }, urlAttrs, { type: 'url' } ), 'Website is invalid' );
	assert.equal( getFieldErrors( value, { typeMismatch: true }, urlAttrs, { type: 'url', disabled: true } ), undefined );
} );
