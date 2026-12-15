/* oxlint-disable import/no-nodejs-modules -- Tests run with the Node test runner. */
import assert from 'node:assert/strict';
import { existsSync } from 'node:fs';
import { createRequire, registerHooks } from 'node:module';
import path from 'node:path';
import { test } from 'node:test';
import { fileURLToPath } from 'node:url';

/*
 * Pro and Views call these on window.frmAdminBuild from screens other than the form builder,
 * like form settings, styles and views, where builder.js is not loaded.
 */
const SHARED_KEYS = [
	'adjustConditionalLogicOptionOrders',
	'confirmLinkClick',
	'fillDropdownOpts',
	'hooks',
	'infoModal',
	'initModal',
	'maybeCollapseSettings',
	'moveFieldSettings',
	'purifyHtml',
	'syncLayoutClasses',
	'triggerRemoveLogic',
];

// Only the form builder adds these, through builder.js's frmAdminBuilder filter.
const BUILDER_KEYS = [
	'addRadioCheckboxOpt',
	'buildInit',
	'handleAddFieldClickResponse',
	'handleInsertFieldByDraggingResponse',
	'insertFormField',
	'syncAfterDragAndDrop',
	'updateOpts',
];

const sourceDir = fileURLToPath( new URL( '../../js/src/', import.meta.url ) );
const require = createRequire( import.meta.url );

// Resolve imports the way webpack does: without an extension, and with the "core" alias.
registerHooks( {
	resolve( specifier, context, next ) {
		let target = specifier.startsWith( 'core/' ) ? sourceDir + specifier : specifier;
		const isPath = target.startsWith( '.' ) || target.startsWith( '/' );
		if ( isPath && ! /\.[cm]?js$/.test( target ) && context.parentURL ) {
			const base = target.startsWith( '/' ) ? target : path.resolve( path.dirname( fileURLToPath( context.parentURL ) ), target );
			if ( existsSync( `${ base }.js` ) ) {
				target = `${ base }.js`;
			} else if ( existsSync( `${ base }/index.js` ) ) {
				target = `${ base }/index.js`;
			}
		}
		return next( target, context );
	},
} );

/**
 * Something that can be called, read or chained in any way, standing in for jQuery and frmDom.
 *
 * @return {Proxy} The stand-in.
 */
function anything() {
	const handler = {
		get( target, property ) {
			if ( Symbol.toPrimitive === property ) {
				return () => '';
			}
			if ( 'then' === property ) {
				// Not a promise.
				return null;
			}
			if ( ! ( property in target ) ) {
				target[ property ] = anything();
			}
			return target[ property ];
		},
		apply: () => anything(),
	};
	return new Proxy( function() {}, handler );
}

const filters = {};
globalThis.window = globalThis;
globalThis.wp = {
	i18n: {
		__: text => text,
		_n: text => text,
		_x: text => text,
		sprintf: text => text,
	},
	hooks: {
		addFilter( name, namespace, callback ) {
			filters[ name ] ??= [];
			filters[ name ].push( callback );
		},
		applyFilters: ( name, value, ...args ) => ( filters[ name ] ?? [] ).reduce( ( current, callback ) => callback( current, ...args ), value ),
		addAction() {},
		doAction() {},
	},
};
globalThis.frm_admin_js = {};
globalThis.frmGlobal = {};
globalThis.frmDom = anything();
globalThis.jQuery = anything();
// An admin page without the builder's elements.
globalThis.document = {
	getElementById: () => null,
	querySelector: () => null,
	querySelectorAll: () => [],
	getElementsByClassName: () => [],
	addEventListener() {},
	createElement: () => anything(),
	body: anything(),
};
globalThis.location = { href: 'https://example.com/wp-admin/admin.php?page=formidable' };

const adminPath = require.resolve( '../../js/src/admin/admin.js' );

/**
 * Run admin.js again, the way the page builds window.frmAdminBuild.
 *
 * @return {string[]} The keys of window.frmAdminBuild.
 */
function loadAdmin() {
	delete require.cache[ adminPath ];
	// oxlint-disable-next-line import/no-dynamic-require -- Loads admin.js again after the builder filter is added.
	require( adminPath );
	return Object.keys( window.frmAdminBuild );
}

test( 'frmAdminBuild keeps the keys Pro and Views use without the builder', () => {
	const keys = loadAdmin();

	SHARED_KEYS.forEach( key => assert.ok( keys.includes( key ), `frmAdminBuild.${ key } is missing.` ) );
	BUILDER_KEYS.forEach( key => assert.equal( keys.includes( key ), false, `frmAdminBuild.${ key } needs the builder.` ) );
	assert.equal( typeof window.frmAdminBuild.hooks.addFilter, 'function' );
} );

test( 'frmAdminBuild adds the builder keys once builder.js adds its filter', () => {
	require( '../../js/src/admin/builder.js' );
	const keys = loadAdmin();

	[ ...SHARED_KEYS, ...BUILDER_KEYS ].forEach( key => {
		assert.ok( keys.includes( key ), `frmAdminBuild.${ key } is missing.` );
		assert.notEqual( window.frmAdminBuild[ key ], undefined, `frmAdminBuild.${ key } is undefined.` );
	} );
} );
