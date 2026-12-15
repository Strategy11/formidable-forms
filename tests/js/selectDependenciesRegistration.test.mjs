/* oxlint-disable import/no-nodejs-modules -- Tests run with the Node test runner. */
/* eslint-disable sonarjs/code-eval -- The test runs the checked-in builder in a fixture context. */
import assert from 'node:assert/strict';
import { readFileSync } from 'node:fs';
import { test } from 'node:test';
import { runInNewContext } from 'node:vm';

const source = readFileSync( new URL( '../../js/src/admin/shared/toggles.js', import.meta.url ), 'utf8' );
const bundle = readFileSync( new URL( '../../js/formidable_admin.js', import.meta.url ), 'utf8' );
const builderBundle = readFileSync( new URL( '../../js/formidable_builder.js', import.meta.url ), 'utf8' );

/**
 * Run the real initSelectDependencies() and collect what it registers.
 *
 * @return {Object} The actions it added and the containers it toggled.
 */
function runInitSelectDependencies() {
	const start = source.indexOf( 'function initSelectDependencies(' );
	const end = source.indexOf( '\n}\n', start );
	assert.ok( start >= 0 && end > start, 'initSelectDependencies boundaries must exist.' );

	const actions = {};
	const toggled = [];
	const context = {
		document: 'document',
		frmDom: { util: { documentOn: () => {} } },
		wp: { hooks: { addAction: ( hook, namespace, callback ) => {
			actions[ hook ] = callback;
		} } },
		toggleSelectDependencies: () => {},
		toggleSelectDependenciesIn: container => toggled.push( container )
	};
	runInNewContext( `${ source.slice( start, end + 2 ) }\ninitSelectDependencies();`, context );
	return { actions, toggled };
}

test( 'the builder applies select dependencies to deferred field settings when they load', () => {
	const { actions, toggled } = runInitSelectDependencies();
	assert.deepEqual( toggled, [ 'document' ], 'The first pass covers the page as loaded.' );
	assert.equal( typeof actions.frm_field_settings_loaded, 'function', 'Deferred panels need the frm_field_settings_loaded action.' );

	actions.frm_field_settings_loaded( 'panel' );
	assert.deepEqual( toggled, [ 'document', 'panel' ] );
} );

test( 'the built admin script registers the same action', () => {
	assert.match( bundle, /addAction\(\s*['"]frm_field_settings_loaded['"],\s*['"]formidable-select-dependencies['"]/ );
} );

test( 'the built builder script remaps a duplicate\'s dropdown dependencies', () => {
	assert.match( builderBundle, /querySelectorAll\("\[data-dependency\]"\)\.forEach\(/ );
} );
