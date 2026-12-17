/* oxlint-disable import/no-nodejs-modules -- Tests run with the Node test runner. */
import assert from 'node:assert/strict';
import { registerHooks } from 'node:module';
import { test } from 'node:test';

const stubs = {
	'@wordpress/i18n': `
		const sprintf = ( template, ...values ) => values.reduce( ( text, value ) => text.replace( /%[sd]/, String( value ) ), template );
		export const __ = text => text;
		export const _n = ( single, plural, count ) => 1 === count ? single : plural;
		export { sprintf };
	`,
	'../api/class-addon-api': 'export const frmAddonAPI = { toggleAddonState: ( ...args ) => globalThis.toggleAddonState( ...args ) };'
};

// Replace the WordPress and add-on API imports with stand-ins.
registerHooks( {
	resolve( specifier, context, next ) {
		if ( stubs[ specifier ] ) {
			return { url: `data:text/javascript,${ encodeURIComponent( stubs[ specifier ] ) }`, shortCircuit: true };
		}
		return next( specifier, context );
	}
} );

/**
 * A minimal element with the parts of the DOM the dialog uses.
 *
 * @param {string} tagName The element name.
 * @param {Object} args    The className, text, child and children.
 * @return {Object} The element.
 */
function createElement( tagName, args = {} ) {
	const classes = new Set( ( args.className || '' ).split( ' ' ).filter( Boolean ) );
	const attributes = new Map();
	const listeners = {};
	const element = {
		tagName,
		id: args.id || '',
		dataset: {},
		hidden: false,
		textContent: args.text || '',
		children: args.children || ( args.child ? [ args.child ] : [] ),
		classList: {
			add: ( ...names ) => names.forEach( name => classes.add( name ) ),
			contains: name => classes.has( name ),
			toggle: ( name, force ) => force ? classes.add( name ) : classes.delete( name )
		},
		setAttribute: ( name, value ) => attributes.set( name, value ),
		removeAttribute: name => attributes.delete( name ),
		hasAttribute: name => attributes.has( name ),
		prepend: child => element.children.unshift( child ),
		replaceChildren: ( ...children ) => {
			element.children = children.filter( child => 'object' === typeof child );
			element.textContent = children.map( child => 'object' === typeof child ? child.textContent : child ).join( '' );
		},
		addEventListener: ( type, listener ) => {
			listeners[ type ] = listener;
		},
		click: () => listeners.click?.(),
		querySelector: () => null
	};
	return element;
}

/**
 * @param {Object}   element The element to search.
 * @param {Function} match   Whether an element matches.
 * @return {Object|undefined} The first match, depth first.
 */
function find( element, match ) {
	if ( match( element ) ) {
		return element;
	}
	for ( const child of element.children ) {
		const found = 'object' === typeof child ? find( child, match ) : undefined;
		if ( found ) {
			return found;
		}
	}
}

let modalArgs;
let onDialog = () => {};
globalThis.window = globalThis;
globalThis.jQuery = () => ( { one: () => {}, dialog: ( ...args ) => onDialog( ...args ) } );
globalThis.frmDom = {
	div: args => createElement( 'div', args ),
	span: args => createElement( 'span', args ),
	tag: ( name, args ) => createElement( name, args ),
	svg: () => createElement( 'svg' ),
	modal: {
		// Mirror the frmDom.modal helpers in js/admin/dom.js.
		setPosition: ( target, position ) => globalThis.jQuery( target ).dialog( 'option', 'position', position || { my: 'center', at: 'center', of: globalThis } ),
		onClose: ( target, callback ) => globalThis.jQuery( target ).one( 'dialogclose', callback ),
		maybeCreateModal: ( id, args ) => {
			modalArgs = args;
			const modal = createElement( 'div' );
			const closeButton = createElement( 'button' );
			modal.querySelector = () => closeButton;
			return modal;
		}
	}
};

const { showTemplateDependencies } = await import( '../../js/src/admin/template-dependencies.js' );

const signatures = { name: 'Signatures', action: 'frm_activate_addon', plugin: 'formidable-signature/signature.php' };
const opener = { getClientRects: () => [ {} ], focus: () => {} };

/**
 * @return {Object} The dialog's error text, status label and buttons.
 */
function getDialog() {
	const byText = text => find( modalArgs.footer, element => 'button' === element.tagName && text === element.textContent );
	return {
		error: find( modalArgs.content, element => element.classList.contains( 'frm-template-deps-error' ) ).textContent,
		status: find( modalArgs.content, element => element.classList.contains( 'frm-template-deps-status' ) ).textContent,
		skipButton: byText( 'Use Template Anyway' ),
		primaryButton: byText( 'Activate and Use Template' )
	};
}

test( 'an add-on that is still inactive after a successful setup explains why it is shown again', () => {
	showTemplateDependencies( [ signatures ], opener, () => {}, [ 'Signatures' ] );
	const { error, status, skipButton } = getDialog();

	assert.match( error, /Signatures reported success but is still not active/ );
	assert.equal( status, 'Failed' );
	assert.equal( skipButton.hidden, false );
} );

test( 'a first check shows no error', () => {
	showTemplateDependencies( [ signatures ], opener, () => {} );
	const { error, status, skipButton } = getDialog();

	assert.equal( error, '' );
	assert.equal( status, 'Inactive' );
	assert.equal( skipButton.hidden, true );
} );

test( 'a successful setup passes the add-on names to the import retry', async () => {
	const imports = [];
	globalThis.toggleAddonState = async () => ( { success: true, data: 'Activated' } );
	showTemplateDependencies( [ signatures ], opener, ( ...args ) => imports.push( args ), [] );
	const { primaryButton } = getDialog();

	await primaryButton.click();

	assert.deepEqual( imports, [ [ false, [ 'Signatures' ] ] ] );
} );

test( 'the dialog is centred again each time the skip button changes its width', async () => {
	globalThis.toggleAddonState = async () => ( { success: false, data: { message: 'No license' } } );
	showTemplateDependencies( [ signatures ], opener, () => {} );
	const { skipButton, primaryButton } = getDialog();
	const positions = [];
	onDialog = ( ...args ) => positions.push( { args, skipHidden: skipButton.hidden } );

	await primaryButton.click();
	assert.deepEqual( positions, [
		{ args: [ 'option', 'position', { my: 'center', at: 'center', of: globalThis } ], skipHidden: true },
		{ args: [ 'option', 'position', { my: 'center', at: 'center', of: globalThis } ], skipHidden: false }
	] );

	await primaryButton.click();
	onDialog = () => {};
	assert.equal( positions.length, 4 );
	assert.equal( positions[ 2 ].skipHidden, true );
	assert.equal( positions[ 3 ].skipHidden, false );
} );
