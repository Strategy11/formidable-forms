/* oxlint-disable import/no-nodejs-modules -- Tests run with the Node test runner. */
import assert from 'node:assert/strict';
import { test } from 'node:test';
import collapsibleSettings from '../../js/src/admin/collapsibleSettings.js';

const { addSlideAnimationCssVars, maybeCollapseSettings } = collapsibleSettings;

/**
 * The settings block below a heading.
 *
 * @param {number} scrollHeight The block's height.
 * @return {Object} The block, with the CSS variables set on it.
 */
function settingsBlock( scrollHeight ) {
	const vars = {};
	return {
		scrollHeight,
		vars,
		style: {
			animation: 'none',
			setProperty: ( name, value ) => {
				vars[ name ] = value;
			},
		},
	};
}

/**
 * A collapsible heading.
 *
 * @param {string}      expanded Its aria-expanded value.
 * @param {Object|null} next     The settings block after it.
 * @return {Object} The heading.
 */
function heading( expanded, next ) {
	const classes = new Set();
	const attributes = { 'aria-expanded': expanded };
	return {
		classes,
		attributes,
		nextElementSibling: next,
		classList: {
			toggle: name => classes.has( name ) ? classes.delete( name ) : classes.add( name ),
		},
		getAttribute: name => attributes[ name ] ?? null,
		setAttribute: ( name, value ) => {
			attributes[ name ] = String( value );
		},
	};
}

test( 'clicking an expanded heading collapses it and sizes the slide animation', () => {
	const block = settingsBlock( 150 );
	const button = heading( 'true', block );

	maybeCollapseSettings.call( button );

	assert.ok( button.classes.has( 'frm-collapsed' ) );
	assert.equal( button.attributes[ 'aria-expanded' ], 'false' );
	assert.equal( block.style.animation, '' );
	assert.deepEqual( block.vars, { '--slide-height': '400px', '--slide-time': '320ms' } );
} );

test( 'clicking a collapsed heading expands it again', () => {
	const button = heading( 'false', settingsBlock( 10 ) );
	button.classes.add( 'frm-collapsed' );

	maybeCollapseSettings.call( button );

	assert.ok( ! button.classes.has( 'frm-collapsed' ) );
	assert.equal( button.attributes[ 'aria-expanded' ], 'true' );
} );

test( 'a heading with no settings after it still toggles', () => {
	const button = heading( null, null );

	maybeCollapseSettings.call( button );

	assert.ok( button.classes.has( 'frm-collapsed' ) );
	assert.equal( button.attributes[ 'aria-expanded' ], 'true' );
} );

test( 'a hidden settings block gets no slide variables', () => {
	const block = settingsBlock( 0 );

	addSlideAnimationCssVars( block );
	addSlideAnimationCssVars( null );

	assert.deepEqual( block.vars, {} );
} );
