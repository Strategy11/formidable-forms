/**
 * Builds a browser-like window for the dialog tests: jsdom with the real jQuery and the
 * jQuery UI files WordPress ships in its jquery-ui-core bundle, plus, on request, the real
 * jQuery UI dialog, Formidable's replacement for it in js/admin/dialog.js, and js/admin/dom.js.
 */
import { readFileSync } from 'node:fs';
import { createRequire } from 'node:module';
import { JSDOM } from 'jsdom';

const require = createRequire( import.meta.url );
const jqueryPath = require.resolve( 'jquery/dist/jquery.js' );
const jqueryUiDir = require.resolve( 'jquery-ui/package.json' ).replace( /package\.json$/, 'ui/' );

// The files WordPress bundles as jquery-ui-core (see the header of wp-includes/js/jquery/ui/core.js).
const JQUERY_UI_CORE = [
	'version.js',
	'jquery-patch.js',
	'widget.js',
	'position.js',
	'data.js',
	'disable-selection.js',
	'focusable.js',
	'form-reset-mixin.js',
	'keycode.js',
	'labels.js',
	'scroll-parent.js',
	'tabbable.js',
	'unique-id.js'
];

// jquery-ui-button and the widgets it needs.
const JQUERY_UI_BUTTON = [
	'widgets/controlgroup.js',
	'widgets/checkboxradio.js',
	'widgets/button.js'
];

// jquery-ui-dialog and the widgets WordPress loads with it. Draggable and resizable are left
// out, since every Formidable dialog turns them off.
const JQUERY_UI_DIALOG = [ ...JQUERY_UI_BUTTON, 'widgets/dialog.js' ];

const shimSource = readFileSync( new URL( '../../js/admin/dialog.js', import.meta.url ), 'utf8' );
const domSource = readFileSync( new URL( '../../js/admin/dom.js', import.meta.url ), 'utf8' );

/**
 * Reads a jQuery UI source file.
 *
 * @param {string} file Path relative to the jquery-ui package's ui folder.
 * @return {string} The file's source.
 */
function jqueryUi( file ) {
	return readFileSync( jqueryUiDir + file, 'utf8' );
}

/**
 * jsdom does no layout, so jQuery would treat every element as hidden and jQuery UI would find
 * nothing tabbable. Report an element as rendered when it and its ancestors are displayed.
 *
 * @param {Window} window The jsdom window.
 * @return {void}
 */
function stubLayout( window ) {
	window.Element.prototype.getClientRects = function() {
		if ( ! this.isConnected ) {
			return [];
		}
		for ( let element = this; element && 1 === element.nodeType; element = element.parentElement ) {
			if ( 'none' === window.getComputedStyle( element ).display ) {
				return [];
			}
		}
		return [ {} ];
	};
}

/**
 * Creates a window with jQuery and jQuery UI core loaded.
 *
 * @param {Object}  [options]
 * @param {boolean} [options.core=true]  Load the jquery-ui-core files.
 * @param {boolean} [options.realDialog] Load the real jQuery UI dialog before anything else.
 * @param {boolean} [options.button]     Load the jQuery UI button widget, without the dialog.
 * @param {boolean} [options.shim=true]  Load js/admin/dialog.js.
 * @param {boolean} [options.dom]        Load js/admin/dom.js after the dialog code.
 * @param {string}  [options.body]       Markup for the body.
 * @return {Object} The window, its document and jQuery, and helpers.
 */
export function createDialogWindow( { core = true, realDialog = false, button = false, shim = true, dom = false, body = '' } = {} ) {
	const { window } = new JSDOM(
		`<!DOCTYPE html><html><head><style>.frm_hidden { display: none; }</style></head><body>${ body }</body></html>`,
		{ runScripts: 'outside-only', pretendToBeVisual: true, url: 'https://example.test/wp-admin/admin.php?page=formidable' }
	);
	stubLayout( window );

	window.eval( readFileSync( jqueryPath, 'utf8' ) );

	if ( core ) {
		// WordPress adds this before jquery-ui-core, which turns on the dialogClass option.
		window.jQuery.uiBackCompat = true;
		JQUERY_UI_CORE.forEach( file => window.eval( jqueryUi( file ) ) );
	}

	const loadRealDialog = () => JQUERY_UI_DIALOG.forEach( file => window.eval( jqueryUi( file ) ) );
	const loadShim = () => window.eval( shimSource );

	if ( realDialog ) {
		loadRealDialog();
	} else if ( button ) {
		JQUERY_UI_BUTTON.forEach( file => window.eval( jqueryUi( file ) ) );
	}

	if ( shim ) {
		loadShim();
	}

	if ( dom ) {
		window.wp = { i18n: { __: text => text } };
		window.frmGlobal = { nonce: 'nonce' };
		window.ajaxurl = '/wp-admin/admin-ajax.php';
		window.eval( domSource );
	}

	return {
		window,
		document: window.document,
		$: window.jQuery,
		loadRealDialog,
		loadShim,
		/**
		 * Resolves after the timers jQuery UI uses for _delay() have run.
		 *
		 * @return {Promise<void>}
		 */
		tick: () => new Promise( resolve => window.setTimeout( resolve, 5 ) )
	};
}

/**
 * Dispatches a keydown event the way a browser would, so jQuery handlers see keyCode.
 *
 * @param {Window}  window  The jsdom window.
 * @param {Element} target  The element that has focus.
 * @param {number}  keyCode The key code, for example 27 for Escape.
 * @param {Object}  [init]  Extra KeyboardEvent properties, such as shiftKey.
 * @return {KeyboardEvent} The dispatched event.
 */
export function pressKey( window, target, keyCode, init = {} ) {
	const event = new window.KeyboardEvent( 'keydown', { bubbles: true, cancelable: true, ...init } );
	Object.defineProperty( event, 'keyCode', { value: keyCode } );
	target.dispatchEvent( event );
	return event;
}
