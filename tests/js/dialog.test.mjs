/**
 * Tests for js/admin/dialog.js, the replacement for the jQuery UI dialog widget.
 *
 * The parity tests run the same steps against the real jQuery UI dialog and against the
 * replacement, then compare the resulting markup, events and focus, so the replacement is held
 * to what jQuery UI actually does rather than to what these tests assume it does.
 */
import test from 'node:test';
import assert from 'node:assert/strict';
import { createDialogWindow, pressKey } from './dialogHarness.mjs';

const ESCAPE = 27;
const TAB = 9;
const MODAL_BODY = '<button id="opener" type="button">Open</button>' +
	'<div id="modal" class="frm_hidden" title="From the title attribute">' +
	'<a href="#" class="dismiss">Close</a><input id="first-input" type="text"><button id="last-button" type="button">Save</button>' +
	'</div><div id="container"></div>';

// The options every Formidable dialog is set up with, from makeModalIntoADialogAndOpen in dom.js.
const LITE_OPTIONS = {
	dialogClass: 'frm-dialog',
	modal: true,
	autoOpen: false,
	closeOnEscape: true,
	width: '550px',
	resizable: false,
	draggable: false
};

const EVENT_NAMES = 'dialogcreate dialogopen dialogfocus dialogbeforeclose dialogclose';

/**
 * Runs the same steps against jQuery UI's dialog and the replacement.
 *
 * @param {Function} steps            Receives the window helpers and a log function, and drives the dialog.
 * @param {string}   [body]           Markup for the body.
 * @param {Object}   [options]
 * @param {boolean}  [options.button] Load the jQuery UI button widget in the replacement's window too.
 * @return {Promise<Object>} What each one left behind, as { real, shim }.
 */
async function runOnBoth( steps, body = MODAL_BODY, { button = false } = {} ) {
	const results = {};

	for ( const kind of [ 'real', 'shim' ] ) {
		const env = createDialogWindow( { realDialog: 'real' === kind, shim: 'shim' === kind, button, body } );
		const log = [];
		env.$( env.document ).on( EVENT_NAMES, event => log.push( `${ event.type }:${ event.target.id }` ) );
		env.document.getElementById( 'opener' ).focus();

		await steps( env, entry => log.push( entry ) );

		results[ kind ] = {
			html: env.document.body.innerHTML,
			log,
			activeElement: env.document.activeElement.id || env.document.activeElement.className || env.document.activeElement.tagName
		};
	}

	return results;
}

/**
 * Asserts both runs ended in the same state.
 *
 * @param {Object} results The return value of runOnBoth.
 * @return {void}
 */
function assertSameAsJqueryUi( results ) {
	assert.equal( results.shim.html, results.real.html );
	assert.deepEqual( results.shim.log, results.real.log );
	assert.equal( results.shim.activeElement, results.real.activeElement );
}

test( 'the replacement registers $.ui.dialog and $.fn.dialog when jQuery UI dialog is not loaded', () => {
	const { $ } = createDialogWindow();

	assert.equal( $.ui.dialog.prototype.isFormidableDialog, true );
	assert.equal( typeof $.fn.dialog, 'function' );
	assert.equal( $.ui.dialog.prototype.version, '1.14.2' );
} );

test( 'the replacement steps aside when the real jQuery UI dialog loaded first', () => {
	const { $ } = createDialogWindow( { realDialog: true } );

	assert.equal( $.ui.dialog.prototype.isFormidableDialog, undefined );
} );

test( 'the replacement does nothing without jquery-ui-core', () => {
	const { $ } = createDialogWindow( { core: false } );

	assert.equal( $.fn.dialog, undefined );
	assert.equal( $.ui, undefined );
} );

test( 'parity: a Formidable modal opened and closed has the same markup, events and focus', async () => {
	assertSameAsJqueryUi( await runOnBoth( async ( { $, document }, log ) => {
		$( '#modal' ).dialog( {
			...LITE_OPTIONS,
			open() {
				log( 'open callback' );
			},
			close() {
				log( 'close callback' );
			}
		} );
		log( `after init: ${ $( '#modal' ).dialog( 'isOpen' ) }` );
		$( '#modal' ).dialog( 'open' );
		log( `open: ${ document.activeElement?.className }` );
		log( $( '#modal' ).dialog( 'widget' )[ 0 ].outerHTML );
		$( '#modal' ).dialog( 'close' );
	} ) );
} );

test( 'parity: the open markup, overlay and inline styles match', async () => {
	assertSameAsJqueryUi( await runOnBoth( ( { $ } ) => {
		$( '#modal' ).dialog( LITE_OPTIONS ).dialog( 'open' );
	} ) );
} );

test( 'parity: default options open on init with the title from the title attribute', async () => {
	assertSameAsJqueryUi( await runOnBoth( ( { $ } ) => {
		$( '#modal' ).dialog();
	} ) );
} );

test( 'parity: title, closeText, a heading level, appendTo and a fixed height', async () => {
	assertSameAsJqueryUi( await runOnBoth( ( { $ } ) => {
		$( '#modal' ).dialog( {
			title: 'Delete <b>form</b>?',
			closeText: 'Dismiss',
			uiDialogTitleHeadingLevel: 2,
			appendTo: '#container',
			height: 300,
			width: 400
		} );
	} ) );
} );

test( 'parity: changing options on an open dialog', async () => {
	assertSameAsJqueryUi( await runOnBoth( ( { $ } ) => {
		const $modal = $( '#modal' ).dialog( LITE_OPTIONS ).dialog( 'open' );
		$modal.dialog( 'option', 'width', 800 );
		$modal.dialog( 'option', {
			dialogClass: 'frm-dialog frm-wide',
			title: 'New title',
			closeText: 'Shut',
			maxHeight: 500,
			minHeight: 50
		} );
		$modal.dialog( 'option', 'modal', false );
		$modal.dialog( 'option', 'appendTo', '#container' );
		$modal.dialog( 'option', 'disabled', true );
	} ) );
} );

test( 'parity: reading options back', async () => {
	assertSameAsJqueryUi( await runOnBoth( ( { $ }, log ) => {
		const $modal = $( '#modal' ).dialog( LITE_OPTIONS );
		log( $modal.dialog( 'option', 'width' ) );
		log( $modal.dialog( 'option', 'dialogClass' ) );
		log( String( $modal.dialog( 'option', 'modal' ) ) );
		log( Object.keys( $modal.dialog( 'option' ) ).toSorted().join( ',' ) );
	} ) );
} );

test( 'parity: calling .dialog( options ) again updates options without opening a closed dialog', async () => {
	assertSameAsJqueryUi( await runOnBoth( ( { $, window }, log ) => {
		$( '#modal' ).dialog( LITE_OPTIONS );
		$( '#modal' ).dialog( { position: { my: 'top', at: 'top+50px', of: window } } );
		log( `still closed: ${ ! $( '#modal' ).dialog( 'isOpen' ) }` );
		$( '#modal' ).dialog( { autoOpen: true } );
		log( `opened: ${ $( '#modal' ).dialog( 'isOpen' ) }` );
	} ) );
} );

test( 'parity: buttons, as an object and as an array', async () => {
	assertSameAsJqueryUi( await runOnBoth( ( { $, document }, log ) => {
		const $modal = $( '#modal' ).dialog( {
			buttons: {
				Ok() {
					log( `ok on ${ this.id }` );
				}
			}
		} );
		$modal.dialog( 'widget' ).find( '.ui-dialog-buttonset button' ).trigger( 'click' );
		$modal.dialog( 'option', 'buttons', [
			{
				text: 'Cancel',
				class: 'frm-cancel',
				id: 'cancel-button',
				click() {
					log( `cancel on ${ this.id }` );
				}
			}
		] );
		document.getElementById( 'cancel-button' ).click();
		$modal.dialog( 'option', 'buttons', [] );
	} ) );
} );

test( 'parity: destroy puts the content back where it was', async () => {
	assertSameAsJqueryUi( await runOnBoth( ( { $ } ) => {
		$( '#modal' ).dialog( LITE_OPTIONS ).dialog( 'open' );
		$( '#modal' ).dialog( 'destroy' );
	} ) );
} );

test( 'parity: content that already has an aria-describedby keeps it', async () => {
	const body = '<button id="opener" type="button">Open</button><div id="modal"><p aria-describedby="x">Text</p></div>';
	assertSameAsJqueryUi( await runOnBoth( ( { $ } ) => {
		$( '#modal' ).dialog();
	}, body ) );
} );

test( 'parity: a second modal stacks above the first and closing both restores focus', async () => {
	const body = `${ MODAL_BODY }<div id="second"><input id="second-input" type="text"></div>`;
	assertSameAsJqueryUi( await runOnBoth( async ( { $, tick } ) => {
		$( '#modal' ).dialog( LITE_OPTIONS ).dialog( 'open' );
		await tick();
		$( '#second' ).dialog( LITE_OPTIONS ).dialog( 'open' );
		await tick();
		$( '#second' ).dialog( 'close' );
		$( '#modal' ).dialog( 'close' );
	}, body ) );
} );

test( 'parity: moveToTop and mousedown on a lower dialog raise it', async () => {
	const body = `${ MODAL_BODY }<div id="second"><input id="second-input" type="text"></div>`;
	assertSameAsJqueryUi( await runOnBoth( ( { $ } ) => {
		$( '#modal' ).dialog( { modal: false } );
		$( '#second' ).dialog( { modal: false } );
		$( '#modal' ).dialog( 'moveToTop' );
		$( '#second' ).dialog( 'widget' ).trigger( 'mousedown' );
	}, body ) );
} );

test( 'parity: with the jQuery UI button widget on the page, the close button comes from it', async () => {
	assertSameAsJqueryUi( await runOnBoth( ( { $ } ) => {
		$( '#modal' ).dialog( { ...LITE_OPTIONS, closeText: 'Dismiss' } ).dialog( 'open' );
		$( '#modal' ).dialog( 'option', 'closeText', 'Shut' );
	}, MODAL_BODY, { button: true } ) );
} );

test( 'another $.fn.button, such as Bootstrap\'s, gets the close button just as jQuery UI would hand it over', () => {
	const { $ } = createDialogWindow( { body: MODAL_BODY } );
	const calls = [];
	// Bootstrap's jQuery plugin ignores an options object and leaves the button untouched.
	$.fn.button = function( options ) {
		calls.push( { element: this[ 0 ], options } );
		return this;
	};

	const $modal = $( '#modal' ).dialog( { ...LITE_OPTIONS, closeText: 'Dismiss <b>me</b>' } );
	$modal.dialog( 'option', 'closeText', 'Shut' );
	const [ closeButton ] = $modal.dialog( 'widget' ).find( '.ui-dialog-titlebar-close' );

	// The options objects come from the page's realm, so compare plain copies.
	assert.deepEqual( structuredClone( calls.map( call => call.options ) ), [
		{ label: 'Dismiss &lt;b&gt;me&lt;/b&gt;', icon: 'ui-icon-closethick', showLabel: false },
		{ label: 'Shut' }
	] );
	assert.ok( calls.every( call => call.element === closeButton ) );
	assert.equal( closeButton.outerHTML, '<button type="button" class="ui-dialog-titlebar-close"></button>' );
} );

test( 'Escape closes the dialog unless closeOnEscape is off or the event was handled', () => {
	const { $, window, document } = createDialogWindow( { body: MODAL_BODY } );
	document.getElementById( 'opener' ).focus();
	const $modal = $( '#modal' ).dialog( LITE_OPTIONS ).dialog( 'open' );
	const input = document.getElementById( 'first-input' );

	input.addEventListener( 'keydown', event => event.preventDefault(), { once: true } );
	pressKey( window, input, ESCAPE );
	assert.equal( $modal.dialog( 'isOpen' ), true, 'a handled Escape leaves it open' );

	$modal.dialog( 'option', 'closeOnEscape', false );
	pressKey( window, input, ESCAPE );
	assert.equal( $modal.dialog( 'isOpen' ), true, 'closeOnEscape false leaves it open' );

	$modal.dialog( 'option', 'closeOnEscape', true );
	const event = pressKey( window, input, ESCAPE );
	assert.equal( $modal.dialog( 'isOpen' ), false );
	assert.equal( event.defaultPrevented, true );
	assert.equal( document.activeElement.id, 'opener', 'focus goes back to the opener' );
} );

test( 'Tab and Shift+Tab wrap around inside the dialog', async () => {
	const { $, window, document, tick } = createDialogWindow( { body: MODAL_BODY } );
	const $modal = $( '#modal' ).dialog( LITE_OPTIONS ).dialog( 'open' );
	const [ wrapper ] = $modal.dialog( 'widget' );
	const closeButton = wrapper.querySelector( '.ui-dialog-titlebar-close' );
	const last = document.getElementById( 'last-button' );

	last.focus();
	const forward = pressKey( window, last, TAB );
	await tick();
	assert.equal( forward.defaultPrevented, true );
	assert.equal( document.activeElement, closeButton, 'Tab on the last element goes to the first' );

	const backward = pressKey( window, closeButton, TAB, { shiftKey: true } );
	await tick();
	assert.equal( backward.defaultPrevented, true );
	assert.equal( document.activeElement, last, 'Shift+Tab on the first element goes to the last' );

	document.getElementById( 'first-input' ).focus();
	const middle = pressKey( window, document.activeElement, TAB );
	assert.equal( middle.defaultPrevented, false, 'Tab in the middle is left to the browser' );

	last.focus();
	last.addEventListener( 'keydown', event => event.preventDefault(), { once: true } );
	pressKey( window, last, TAB );
	await tick();
	assert.equal( document.activeElement, last, 'Tab an earlier handler took over is left alone' );
} );

test( 'focus goes to [autofocus], then tabbable content, then the close button, then the dialog', () => {
	const cases = [
		[ '<div id="modal"><input id="plain"><input id="auto" autofocus></div>', 'auto' ],
		[ '<div id="modal"><p>No controls</p></div>', 'ui-dialog-titlebar-close' ],
		[ '<div id="modal"><input id="plain"></div>', 'plain' ]
	];

	for ( const [ body, expected ] of cases ) {
		const { $, document } = createDialogWindow( { body } );
		$( '#modal' ).dialog();
		const active = document.activeElement;
		assert.ok( active.id === expected || active.classList.contains( expected ), `${ body } focuses ${ expected }` );
	}

	const { $, document } = createDialogWindow( { body: '<div id="modal"><p>No controls</p></div>' } );
	$( '#modal' ).dialog( { autoOpen: false } );
	$( '#modal' ).dialog( 'widget' ).find( '.ui-dialog-titlebar-close' ).attr( 'tabindex', -1 );
	$( '#modal' ).dialog( 'open' );
	assert.equal( document.activeElement, $( '#modal' ).dialog( 'widget' )[ 0 ], 'the dialog itself is the last resort' );
} );

test( 'reopening a dialog returns focus to the element focused last time', () => {
	const { $, document } = createDialogWindow( { body: MODAL_BODY } );
	const $modal = $( '#modal' ).dialog( LITE_OPTIONS ).dialog( 'open' );

	document.getElementById( 'last-button' ).focus();
	$modal.dialog( 'close' );
	$modal.dialog( 'open' );

	assert.equal( document.activeElement.className, 'dismiss', 'close forgets the last focused element' );
} );

test( 'a modal dialog pulls focus back when something outside it is focused', async () => {
	const { $, document, tick } = createDialogWindow( { body: MODAL_BODY } );
	const $modal = $( '#modal' ).dialog( LITE_OPTIONS ).dialog( 'open' );
	await tick();

	document.getElementById( 'opener' ).focus();
	assert.ok( $modal.dialog( 'widget' )[ 0 ].contains( document.activeElement ), 'focus is kept inside' );

	const datepicker = $( '<div class="ui-datepicker"><input id="date"></div>' ).appendTo( document.body );
	document.getElementById( 'date' ).focus();
	assert.equal( document.activeElement.id, 'date', 'a datepicker may take focus' );
	datepicker.remove();

	$modal.dialog( 'close' );
	document.getElementById( 'first-input' ).blur();
	document.getElementById( 'opener' ).focus();
	assert.equal( document.activeElement.id, 'opener', 'once closed, focus is free again' );
	// eslint-disable-next-line no-jquery/no-other-utils -- Reading the handlers jQuery has bound is the only way to see the shared one is gone.
	assert.equal( $._data( document, 'events' )?.focusin, undefined, 'the shared focus handler is removed' );
} );

test( 'focus moved by the event that opened a modal dialog is left alone', async () => {
	const { $, document, tick } = createDialogWindow( { body: MODAL_BODY } );
	const $modal = $( '#modal' ).dialog( LITE_OPTIONS ).dialog( 'open' );

	// For example, the browser focusing the button that was clicked to open the dialog.
	document.getElementById( 'opener' ).focus();
	assert.equal( document.activeElement.id, 'opener' );

	await tick();
	document.getElementById( 'opener' ).blur();
	document.getElementById( 'opener' ).focus();
	assert.ok( $modal.dialog( 'widget' )[ 0 ].contains( document.activeElement ), 'later focus changes are pulled back' );
} );

test( 'mousedown on the overlay keeps focus in the dialog', () => {
	const { $, window, document } = createDialogWindow( { body: MODAL_BODY } );
	const $modal = $( '#modal' ).dialog( LITE_OPTIONS ).dialog( 'open' );
	const overlay = document.querySelector( '.ui-widget-overlay' );
	const event = new window.MouseEvent( 'mousedown', { bubbles: true, cancelable: true } );

	document.body.focus();
	overlay.dispatchEvent( event );

	assert.equal( event.defaultPrevented, true );
	assert.ok( $modal.dialog( 'widget' )[ 0 ].contains( document.activeElement ) );
} );

test( 'only a modal dialog gets an overlay and aria-modal', () => {
	const { $, document } = createDialogWindow( { body: MODAL_BODY } );
	const $modal = $( '#modal' ).dialog( { modal: false } );

	const overlayCount = () => document.getElementsByClassName( 'ui-widget-overlay' ).length;

	assert.equal( overlayCount(), 0 );
	assert.equal( $modal.dialog( 'widget' ).attr( 'aria-modal' ), undefined );

	$modal.dialog( 'close' ).dialog( 'option', 'modal', true ).dialog( 'open' );
	assert.equal( overlayCount(), 1 );
	assert.equal( $modal.dialog( 'widget' ).attr( 'aria-modal' ), 'true' );
} );

test( 'beforeClose can cancel closing, by returning false or preventing the event', () => {
	const { $ } = createDialogWindow( { body: MODAL_BODY } );
	let allow = false;
	const $modal = $( '#modal' ).dialog( {
		...LITE_OPTIONS,
		beforeClose: () => allow
	} ).dialog( 'open' );

	$modal.dialog( 'close' );
	assert.equal( $modal.dialog( 'isOpen' ), true );

	allow = true;
	$modal.one( 'dialogbeforeclose', event => event.preventDefault() );
	$modal.dialog( 'close' );
	assert.equal( $modal.dialog( 'isOpen' ), true );

	$modal.dialog( 'close' );
	assert.equal( $modal.dialog( 'isOpen' ), false );
} );

test( 'closing a closed dialog does nothing', () => {
	const { $ } = createDialogWindow( { body: MODAL_BODY } );
	const calls = [];
	const $modal = $( '#modal' ).dialog( { ...LITE_OPTIONS, close: () => calls.push( 'close' ) } );

	$modal.on( 'dialogclose', () => calls.push( 'event' ) );
	$modal.dialog( 'close' );

	assert.deepEqual( calls, [] );
} );

test( 'the close event fires before the close callback, and namespaced one-time handlers work', () => {
	const { $ } = createDialogWindow( { body: MODAL_BODY } );
	const calls = [];
	const $modal = $( '#modal' ).dialog( {
		...LITE_OPTIONS,
		close( event ) {
			calls.push( `callback ${ this.id } ${ event.type }` );
		}
	} );

	// The pattern the Stripe refund confirmation uses.
	$modal.off( 'dialogclose.frmtrans' ).one( 'dialogclose.frmtrans', () => calls.push( 'first' ) );
	$modal.off( 'dialogclose.frmtrans' ).one( 'dialogclose.frmtrans', () => calls.push( 'replacement' ) );
	$modal.dialog( 'open' ).dialog( 'close' );
	$modal.dialog( 'open' ).dialog( 'close' );

	assert.deepEqual( calls, [ 'replacement', 'callback modal dialogclose', 'callback modal dialogclose' ] );
} );

test( 'closing blurs the active element when the opener can no longer take focus', () => {
	const { $, document } = createDialogWindow( { body: MODAL_BODY } );
	const $modal = $( '#modal' ).dialog( LITE_OPTIONS ).dialog( 'open' );

	document.getElementById( 'opener' ).remove();
	$modal.dialog( 'close' );

	assert.equal( document.activeElement, document.body );
} );

test( 'opening an open dialog raises it above other dialogs and refocuses it', () => {
	const body = `${ MODAL_BODY }<div id="second"><input id="second-input" type="text"></div>`;
	const { $, document } = createDialogWindow( { body } );
	const $first = $( '#modal' ).dialog( { modal: false } );
	$( '#second' ).dialog( { modal: false } );
	const focusEvents = [];
	$first.on( 'dialogfocus', () => focusEvents.push( 'focus' ) );

	$first.dialog( 'open' );

	assert.ok( Number( $first.dialog( 'widget' ).css( 'z-index' ) ) > Number( $( '#second' ).dialog( 'widget' ).css( 'z-index' ) ) );
	assert.ok( $first.dialog( 'widget' )[ 0 ].contains( document.activeElement ) );
	assert.deepEqual( focusEvents, [ 'focus' ] );

	$first.dialog( 'open' );
	assert.deepEqual( focusEvents, [ 'focus' ], 'already on top, so nothing changes' );
} );

test( 'the close button closes the dialog, and the titlebar focuses the dialog on mousedown', () => {
	const { $, window, document } = createDialogWindow( { body: MODAL_BODY } );
	const $modal = $( '#modal' ).dialog( LITE_OPTIONS ).dialog( 'open' );
	const $wrapper = $modal.dialog( 'widget' );

	$wrapper.find( '.ui-dialog-title' ).trigger( 'mousedown' );
	assert.equal( document.activeElement, $wrapper[ 0 ] );

	document.getElementById( 'first-input' ).focus();
	$wrapper.find( '.ui-dialog-titlebar-close' ).trigger( 'mousedown' );
	assert.equal( document.activeElement.id, 'first-input', 'mousedown on the close button leaves focus alone' );

	const click = new window.MouseEvent( 'click', { bubbles: true, cancelable: true } );
	$wrapper.find( '.ui-dialog-titlebar-close' )[ 0 ].dispatchEvent( click );
	assert.equal( click.defaultPrevented, true );
	assert.equal( $modal.dialog( 'isOpen' ), false );
} );

test( 'position options go to jQuery UI position, on the wrapper, also while closed', () => {
	const { $, window } = createDialogWindow( { body: MODAL_BODY } );
	const calls = [];
	const originalPosition = $.fn.position;
	$.fn.position = function( ...args ) {
		calls.push( { element: this[ 0 ], options: args[ 0 ], visible: this.is( ':visible' ) } );
		return Reflect.apply( originalPosition, this, args );
	};

	const $modal = $( '#modal' ).dialog( LITE_OPTIONS );
	const [ wrapper ] = $modal.dialog( 'widget' );
	const top = { my: 'top', at: 'top+50px', of: window };

	$modal.dialog( 'option', 'position', top );
	$modal.dialog( { position: top } );
	$modal.dialog( 'open' );
	$modal.dialog( 'option', 'width', 700 );

	assert.equal( calls.length, 4 );
	assert.ok( calls.every( call => call.element === wrapper ) );
	assert.ok( calls.every( call => call.visible ), 'measured while shown' );
	assert.equal( calls[ 0 ].options, top );
	assert.equal( calls[ 3 ].options, top, 'resizing repositions with the current position' );
	assert.equal( $modal.dialog( 'widget' ).is( ':visible' ), true );
	assert.equal( wrapper.style.width, '700px' );

	$modal.dialog( 'close' ).dialog( 'option', 'position', top );
	assert.equal( $modal.dialog( 'widget' ).is( ':visible' ), false, 'a closed dialog stays hidden' );
} );

test( 'the default position keeps the titlebar on screen', () => {
	const { $ } = createDialogWindow( { body: MODAL_BODY } );
	const $modal = $( '#modal' ).dialog( LITE_OPTIONS ).dialog( 'open' );
	const [ wrapper ] = $modal.dialog( 'widget' );
	const { using, my, at, collision } = $modal.dialog( 'option', 'position' );

	assert.deepEqual( [ my, at, collision ], [ 'center', 'center', 'fit' ] );

	wrapper.getBoundingClientRect = () => ( { top: -40, left: 0, width: 100, height: 100, bottom: 60, right: 100 } );
	using.call( wrapper, { top: -40, left: 10 } );
	assert.equal( wrapper.style.top, '0px', 'moved down by the amount it was off screen' );

	wrapper.getBoundingClientRect = () => ( { top: 20, left: 0, width: 100, height: 100, bottom: 120, right: 100 } );
	using.call( wrapper, { top: 20, left: 10 } );
	assert.equal( wrapper.style.top, '20px' );
} );

test( 'sizing follows minWidth, minHeight, maxHeight and height', () => {
	const { $ } = createDialogWindow( { body: MODAL_BODY } );
	const $modal = $( '#modal' ).dialog( { ...LITE_OPTIONS, width: 100, minWidth: 200 } ).dialog( 'open' );
	const [ content ] = $modal;

	assert.equal( $modal.dialog( 'option', 'width' ), 200, 'minWidth wins over a smaller width' );
	assert.equal( content.style.minHeight, '150px' );
	assert.equal( content.style.maxHeight, 'none' );

	$modal.dialog( 'option', { minHeight: 40, maxHeight: 300 } );
	assert.equal( content.style.minHeight, '40px' );
	assert.equal( content.style.maxHeight, '300px' );

	$modal.dialog( 'option', 'height', 250 );
	assert.equal( content.style.height, '250px' );
} );

test( 'disable and enable do nothing, and the disabled option is ignored', () => {
	const { $ } = createDialogWindow( { body: MODAL_BODY } );
	const $modal = $( '#modal' ).dialog( { ...LITE_OPTIONS, disabled: true } );

	assert.equal( $modal.dialog( 'option', 'disabled' ), false );
	$modal.dialog( 'disable' ).dialog( 'enable' );
	assert.equal( $modal.dialog( 'widget' ).hasClass( 'ui-state-disabled' ), false );
	assert.equal( $modal.dialog( 'instance' ).widgetFullName, 'ui-dialog' );
} );

test( 'show and hide options animate open and close through jQuery', async () => {
	const { $, window } = createDialogWindow( { body: MODAL_BODY } );
	$.fx.off = true;
	const events = [];
	const $modal = $( '#modal' ).dialog( { ...LITE_OPTIONS, show: 'fadeIn', hide: { effect: 'fadeOut', duration: 10 } } );
	$modal.on( 'dialogfocus dialogclose', event => events.push( event.type ) );

	$modal.dialog( 'open' );
	$modal.dialog( 'close' );
	await new Promise( resolve => window.setTimeout( resolve, 30 ) );

	assert.deepEqual( events, [ 'dialogfocus', 'dialogclose' ] );
	assert.equal( $modal.dialog( 'widget' ).is( ':visible' ), false );
} );

test( 'appendTo accepts an element or a jQuery object', () => {
	const { $, document } = createDialogWindow( { body: MODAL_BODY } );
	const container = document.getElementById( 'container' );

	$( '#modal' ).dialog( { appendTo: container } );
	assert.equal( $( '#modal' ).dialog( 'widget' )[ 0 ].parentElement, container );

	$( '#modal' ).dialog( 'option', 'appendTo', $( document.body ) );
	assert.equal( $( '#modal' ).dialog( 'widget' )[ 0 ].parentElement, document.body );
} );

test( 'dialogs created before the real jQuery UI dialog loads keep working after it does', () => {
	const body = `${ MODAL_BODY }<div id="later"><input id="later-input"></div>`;
	const { $, loadRealDialog } = createDialogWindow( { body } );
	const $modal = $( '#modal' ).dialog( LITE_OPTIONS );

	loadRealDialog();

	assert.equal( $.ui.dialog.prototype.isFormidableDialog, undefined, 'new dialogs use jQuery UI' );
	$modal.dialog( 'open' );
	assert.equal( $modal.dialog( 'isOpen' ), true );
	assert.equal( $modal.dialog( 'instance' ).isFormidableDialog, true, 'the existing dialog still runs this file' );
	$modal.dialog( 'close' );
	assert.equal( $modal.dialog( 'isOpen' ), false );

	$( '#later' ).dialog();
	assert.equal( $( '#later' ).dialog( 'instance' ).isFormidableDialog, undefined, 'a new dialog runs jQuery UI' );
} );

test( 'frmDom.modal.maybeCreateModal builds a working modal on the replacement', () => {
	const { $, window, document } = createDialogWindow( { dom: true, body: '<button id="opener" type="button">Open</button>' } );
	document.getElementById( 'opener' ).focus();
	const { modal } = window.frmDom;
	const closed = [];

	const element = modal.maybeCreateModal( 'frm_test_modal', {
		title: 'Test modal',
		content: window.frmDom.div( { id: 'frm_test_content', text: 'Hello' } ),
		footer: modal.footerButton( { text: 'Done', buttonType: 'primary' } )
	} );
	const $wrapper = $( element ).dialog( 'widget' );

	assert.equal( $( element ).dialog( 'isOpen' ), true );
	assert.ok( $wrapper.hasClass( 'frm-dialog' ) );
	assert.equal( $wrapper.attr( 'aria-labelledby' ), 'frm_test_modal-title', 'named by the visible title' );
	assert.ok( $wrapper.find( '.ui-dialog-titlebar' ).hasClass( 'frm_hidden' ), 'the open callback hid the titlebar' );
	assert.ok( document.body.classList.contains( 'frm-body-with-open-modal' ) );

	modal.onClose( element, () => closed.push( 'once' ), 'test' );
	element.querySelector( 'a.dismiss' ).click();
	assert.equal( $( element ).dialog( 'isOpen' ), false, 'the dismiss link closes it' );
	assert.deepEqual( closed, [ 'once' ] );
	assert.equal( document.body.classList.contains( 'frm-body-with-open-modal' ), false );

	modal.open( element );
	document.querySelector( '.ui-widget-overlay' ).click();
	assert.equal( $( element ).dialog( 'isOpen' ), false, 'clicking the overlay closes it' );

	modal.open( '#frm_test_modal' );
	modal.setWidth( element, '700px' );
	modal.setPosition( element );
	assert.equal( $wrapper[ 0 ].style.width, '700px' );
	assert.equal( $( element ).dialog( 'option', 'position' ).my, 'center' );
	modal.close( $( element ) );
	assert.equal( $( element ).dialog( 'isOpen' ), false );
	assert.deepEqual( closed, [ 'once' ], 'the one-time callback ran once' );
} );

test( 'the patterns add-ons use directly keep working', () => {
	const body = '<div id="frm_edit_box_content_modal" class="frm_hidden"><span class="frm-modal-title">Edit box</span><a href="#" class="dismiss">x</a></div>';
	const { $, window, document } = createDialogWindow( { body } );
	const $info = $( '#frm_edit_box_content_modal' );

	// Surveys, Views and the upgrade popup set modals up like this.
	$info.dialog( {
		...LITE_OPTIONS,
		open() {
			$( '.ui-dialog-titlebar' ).addClass( 'frm_hidden' ).removeClass( 'ui-helper-clearfix' );
			$( '.frm-dialog' ).removeClass( 'ui-widget ui-widget-content ui-corner-all' );
			$info.removeClass( 'ui-dialog-content ui-widget-content' );
			$( '.ui-widget-overlay, a.dismiss' ).on( 'click', event => {
				event.preventDefault();
				$info.dialog( 'close' );
			} );
		}
	} );
	$info.dialog( 'open' );

	// Views names the dialog from its visible title and hides it while editing.
	$info.closest( '.ui-dialog' ).attr( 'aria-label', 'Edit box' );
	$( '.ui-dialog[aria-describedby="frm_edit_box_content_modal"]' ).css( { visibility: 'hidden' } );
	const wrapper = document.querySelector( '.ui-dialog' );
	assert.equal( wrapper.getAttribute( 'aria-label' ), 'Edit box' );
	assert.equal( wrapper.style.visibility, 'hidden' );
	assert.equal( wrapper.className, 'ui-dialog ui-front frm-dialog' );
	assert.equal( wrapper.nextElementSibling.className, 'ui-widget-overlay ui-front', 'the overlay follows the dialog, as the test mode CSS expects' );

	// AI, Pro applications and the Lite applications page recentre with .dialog( { position } ).
	$info.dialog( { position: { my: 'center', at: 'center', of: window } } );
	assert.equal( $info.dialog( 'option', 'position' ).at, 'center' );
	assert.equal( $info.dialog( 'isOpen' ), true );

	document.querySelector( '.ui-widget-overlay' ).click();
	assert.equal( $info.dialog( 'isOpen' ), false );
} );
