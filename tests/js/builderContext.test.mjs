import assert from 'node:assert/strict';
import { test } from 'node:test';

globalThis.wp = {
	hooks: { applyFilters: ( hook, value ) => value },
	i18n: {
		__: text => text,
		_n: ( single, plural, count ) => 1 === count ? single : plural,
		sprintf: ( template, ...values ) => values.reduce( ( text, value ) => text.replace( /%[sd]/, String( value ) ), template ),
	},
};

const { getBadges } = await import( '../../js/src/admin/builderContext.js' );

const context = {
	12: { name: 'Quantity' },
	13: { name: 'Price' },
};

/**
 * A field preview list item, as the builder renders it.
 *
 * @param {string} type The field type.
 * @return {Object} An element-like object.
 */
function field( type = 'text' ) {
	return { dataset: { type } };
}

/**
 * Get one badge by its label.
 *
 * @param {Object} options Field options.
 * @param {string} label   The badge label.
 * @param {string} type    The field type.
 * @return {Array|undefined} The label and description, if the badge is shown.
 */
function badge( options, label, type = 'text' ) {
	return getBadges( field( type ), options, context ).find( item => item[ 0 ] === label );
}

const conditional = options => badge( options, 'Conditional' )?.[ 1 ];

test( 'describes a show rule using the field name', () => {
	assert.equal(
		conditional( { show_hide: 'show', any_all: 'any', hide_field: [ '12' ], hide_field_cond: [ '==' ], hide_opt: [ '3' ] } ),
		'Shown when Quantity is 3'
	);
} );

test( 'describes a hide rule and joins rows by any or all', () => {
	const rows = { hide_field: [ '12', '13' ], hide_field_cond: [ '>', '!=' ], hide_opt: [ '2', '5' ] };
	assert.equal(
		conditional( { ...rows, show_hide: 'hide', any_all: 'any' } ),
		'Hidden when Quantity is greater than 2 or Price is not 5'
	);
	assert.equal(
		conditional( { ...rows, show_hide: 'hide', any_all: 'all' } ),
		'Hidden when Quantity is greater than 2 and Price is not 5'
	);
} );

test( 'keeps the row index when an earlier row has no field selected', () => {
	assert.equal(
		conditional( { show_hide: 'show', any_all: 'all', hide_field: [ '', '12' ], hide_field_cond: [ '==', '!=' ], hide_opt: [ '', 'y' ] } ),
		'Shown when Quantity is not y'
	);
} );

test( 'uses the grouped text when the rule cannot be summarized', () => {
	const grouped = 'Conditional rules control this field. Open its conditional logic settings to review the effects and conditions.';
	const simple = { show_hide: 'show', any_all: 'any', hide_field: [ '12' ], hide_field_cond: [ '==' ], hide_opt: [ '3' ] };
	assert.equal( conditional( { ...simple, has_rules: true } ), grouped );
	assert.equal( conditional( { ...simple, hide_group: [ '1' ] } ), grouped );
	assert.equal( conditional( { ...simple, hide_field: [ 'user_id' ] } ), grouped );
	assert.equal( conditional( { ...simple, hide_group: [ '0' ] } ), 'Shown when Quantity is 3' );
} );

test( 'shows no conditional badge when conditional logic is off', () => {
	const options = { enable_conditional_logic: '0', show_hide: 'show', hide_field: [ '12' ], hide_field_cond: [ '==' ], hide_opt: [ '3' ] };
	assert.equal( conditional( options ), undefined );
	assert.equal( conditional( {} ), undefined );
} );

test( 'shows the calculation with field names in place of IDs', () => {
	assert.deepEqual( badge( { calc: '[12] * [13] + [99]' }, 'Calculated' ), [ 'Calculated', '[Quantity] * [Price] + [99]' ] );
	assert.equal( badge( { calc: '' }, 'Calculated' ), undefined );
} );

test( 'marks hidden fields', () => {
	assert.equal(
		badge( {}, 'Hidden', 'hidden' )?.[ 1 ],
		'Stores a value without displaying an input on the published form.'
	);
	assert.equal( badge( {}, 'Hidden' ), undefined );
} );

test( 'marks restricted visibility only for a role restriction', () => {
	const restricted = adminOnly => badge( { admin_only: adminOnly }, 'Restricted visibility' ) !== undefined;
	assert.equal( restricted( '' ), false );
	assert.equal( restricted( 'everyone' ), false );
	assert.equal( restricted( '0' ), false );
	assert.equal( restricted( [ 'administrator' ] ), true );
	assert.equal( restricted( [ '', 'editor' ] ), true );
	assert.equal( badge( { admin_only: [ 'administrator' ] }, 'Restricted visibility', 'hidden' ), undefined );
} );
