/* oxlint-disable import/no-nodejs-modules -- Tests run with the Node test runner. */
import { existsSync } from 'node:fs';
import { createRequire, registerHooks } from 'node:module';
import path from 'node:path';
import { fileURLToPath } from 'node:url';

/*
 * Loads js/src/admin/admin.js in Node with stand-ins for the browser globals, so a test can read
 * what it builds without a page.
 */

const sourceDir = fileURLToPath( new URL( '../../js/src/', import.meta.url ) );
export const require = createRequire( import.meta.url );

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
export function anything() {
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

export const filters = {};
export const actions = [];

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
		doAction( name, ...args ) {
			actions.push( { name, args } );
		},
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

export const adminPath = require.resolve( '../../js/src/admin/admin.js' );

/**
 * Run admin.js again, the way the page builds window.frmAdminBuild.
 *
 * @return {Object} window.frmAdminBuild.
 */
export function loadAdmin() {
	delete require.cache[ adminPath ];
	// oxlint-disable-next-line import/no-dynamic-require -- Loads admin.js again after a filter is added.
	require( adminPath );
	return window.frmAdminBuild;
}
