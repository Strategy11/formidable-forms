/* oxlint-disable import/no-nodejs-modules -- Tests run with the Node test runner. */
/* eslint-disable sonarjs/code-eval -- The test runs the checked-in builder in a fixture context. */
import assert from 'node:assert/strict';
import { readFileSync } from 'node:fs';
import { test } from 'node:test';
import { runInNewContext } from 'node:vm';

const source = readFileSync( new URL( '../../js/src/admin/builder/fieldLoading.js', import.meta.url ), 'utf8' );

/**
 * Load the real deferSaveForFieldSettings() with a wait the test settles.
 *
 * @return {Object} The deferred save function, the button, and helpers to settle the wait.
 */
function loadDeferredSave() {
	const start = source.indexOf( '\tfunction handleLoadedFieldSettings(' );
	const end = source.indexOf( '\tfunction confirmSaveWithoutFieldSettings(', start );
	assert.ok( start >= 0 && end > start, 'deferSaveForFieldSettings boundaries must exist.' );

	const waits = [];
	const attributes = {};
	const classes = new Set();
	const button = {
		classList: {
			add: name => classes.add( name ),
			remove: name => classes.delete( name ),
		},
		setAttribute: ( name, value ) => {
			attributes[ name ] = value;
		},
		removeAttribute: name => {
			delete attributes[ name ];
		},
	};
	const context = {
		fieldsAwaitingSettings: new Set( [ '30' ] ),
		fieldsFailedOnSave: new Set(),
		waitForAwaitedFieldSettings: () => new Promise( resolve => waits.push( resolve ) ),
		confirmSaveWithoutFieldSettings: () => true,
		console,
		__: text => text,
		WeakSet,
	};
	runInNewContext( `${ source.slice( start, end ) }\nthis.deferSaveForFieldSettings = deferSaveForFieldSettings;`, context );

	return { context, button, attributes, classes, waits };
}

test( 'clicking Update again while a save waits for field settings sends one save', async () => {
	const { context, button, attributes, waits } = loadDeferredSave();
	let saves = 0;
	const save = () => saves++;

	assert.equal( context.deferSaveForFieldSettings( save, button ), true );
	assert.equal( attributes[ 'aria-busy' ], 'true' );
	assert.equal( context.deferSaveForFieldSettings( save, button ), true );
	assert.equal( waits.length, 1 );

	waits.forEach( resolve => resolve( [] ) );
	await new Promise( resolve => setTimeout( resolve, 0 ) );

	assert.equal( saves, 1 );
	assert.equal( 'aria-busy' in attributes, false );
} );

test( 'a save can wait again once the earlier wait finished', async () => {
	const { context, button, waits } = loadDeferredSave();
	let saves = 0;
	const save = () => saves++;

	context.deferSaveForFieldSettings( save, button );
	waits[ 0 ]( [] );
	await new Promise( resolve => setTimeout( resolve, 0 ) );

	assert.equal( context.deferSaveForFieldSettings( save, button ), true );
	assert.equal( waits.length, 2 );
	waits[ 1 ]( [] );
	await new Promise( resolve => setTimeout( resolve, 0 ) );
	assert.equal( saves, 2 );
} );

test( 'nothing is deferred when no field settings are awaited', () => {
	const { context, button, attributes } = loadDeferredSave();
	context.fieldsAwaitingSettings.clear();

	assert.equal( context.deferSaveForFieldSettings( () => {}, button ), false );
	assert.equal( 'aria-busy' in attributes, false );
} );
