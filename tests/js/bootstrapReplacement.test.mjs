/* oxlint-disable import/no-nodejs-modules -- Tests run with the Node test runner. */
/**
 * The dropdowns, tooltips and multiselects in js/src/admin/bootstrap replaced Bootstrap 5.0.2, Popper 2.11.8
 * and Bootstrap Multiselect 2.0.0. The expected markup below is what those libraries built for the same
 * input in Chromium, so a change here is a change add-ons and stylesheets can see.
 */
import assert from 'node:assert/strict';
import { readFileSync } from 'node:fs';
import { createRequire } from 'node:module';
import { test } from 'node:test';
import { JSDOM } from 'jsdom';

const require = createRequire( import.meta.url );

const { window } = new JSDOM( '<!DOCTYPE html><html><body><div id="area"></div></body></html>', {
	runScripts: 'outside-only',
	pretendToBeVisual: true,
	url: 'https://example.test/wp-admin/admin.php?page=formidable',
} );
window.eval( readFileSync( require.resolve( 'jquery/dist/jquery.js' ), 'utf8' ) );

// The modules run in the page, where these are globals.
[ 'window', 'document', 'Element', 'HTMLElement', 'Node', 'ShadowRoot', 'CustomEvent', 'Event', 'KeyboardEvent', 'getComputedStyle' ].forEach( name => {
	globalThis[ name ] = 'window' === name ? window : window[ name ];
} );

// Another plugin's Bootstrap, loaded first, keeps the components this does not replace.
class OtherModal {}
window.bootstrap = { Modal: OtherModal };

const { installBootstrap } = require( '../../js/src/admin/bootstrap' );
installBootstrap();

const $ = window.jQuery;
const area = window.document.getElementById( 'area' );
const normalizeIds = html => html.replace( /multiselect_[a-z0-9]+_0_/g, 'multiselect_ID_0_' ).replace( /tooltip\d+/g, 'tooltipID' );
const tick = ( ms = 20 ) => new Promise( resolve => window.setTimeout( resolve, ms ) );

// The options frmDom.bootstrap.multiselect.init passes, in js/admin/dom.js.
const multiselectOptions = {
	templates: {
		popupContainer: '<div class="multiselect-container frm-dropdown-menu dropdown-menu"></div>',
		option: '<button type="button" class="multiselect-option dropdown-item frm_no_style_button"></button>',
		button: '<button type="button" class="multiselect dropdown-toggle btn" data-bs-toggle="dropdown" aria-labelledby="lab"><span class="multiselect-selected-text"></span> <b class="caret"></b></button>',
	},
	buttonContainer: '<div class="btn-group frm-btn-group dropdown" />',
	nonSelectedText: '— Select —',
	allSelectedText: '',
	numberDisplayed: 8,
};

const SELECTS = '<select id="ms1" multiple tabindex="3"><option value="a" class="opt-a" selected>Alpha</option><option value="b" title="Bee">Beta &amp; co</option><option value="c" disabled>Gamma</option><optgroup label="Group 1" class="grp"><option value="d">Delta</option><option value="e" selected label="Echo label">E</option></optgroup></select><select id="ms2"><option value="x">Ex</option><option value="y" selected>Why</option></select><select id="ms3" multiple disabled><option value="1">One</option></select>';

// A disabled option also gets aria-disabled, which Bootstrap Multiselect did not add.
const option = ( value, classes, id, label, title, extra = {} ) => `<button type="button" class="multiselect-option dropdown-item frm_no_style_button${ classes }" title="${ title || label }"${ extra.disabled ? ' aria-disabled="true"' : '' }><span class="form-check"><input class="form-check-input" type="${ extra.type || 'checkbox' }" value="${ value }" id="multiselect_ID_0_${ id }"${ extra.disabled ? ' disabled=""' : '' }><label class="form-check-label" for="multiselect_ID_0_${ id }">${ label }</label></span></button>`;

const ms1Menu = gammaDisabled => [
	option( 'a', ' opt-a active', 0, 'Alpha' ),
	option( 'b', '', 1, 'Beta &amp; co', 'Bee' ),
	option( 'c', gammaDisabled ? ' disabled' : '', 2, 'Gamma', '', { disabled: gammaDisabled } ),
	'<span class="multiselect-group dropdown-item-text grp"> Group 1</span>',
].join( '' );

const EXPECTED_INIT = [
	'<span class="multiselect-native-select"><select id="ms1" multiple="" tabindex="-1" style="display: none;"><option value="a" class="opt-a" selected="" data-multiselectid="multiselect_ID_0_0">Alpha</option><option value="b" title="Bee" data-multiselectid="multiselect_ID_0_1">Beta &amp; co</option><option value="c" disabled="" data-multiselectid="multiselect_ID_0_2">Gamma</option><optgroup label="Group 1" class="grp"><option value="d" data-multiselectid="multiselect_ID_0_3">Delta</option><option value="e" selected="" label="Echo label" data-multiselectid="multiselect_ID_0_4">E</option></optgroup></select>',
	'<div class="btn-group frm-btn-group dropdown"><button type="button" class="multiselect dropdown-toggle btn custom-select text-center" data-bs-toggle="dropdown" aria-labelledby="lab" tabindex="3" title="Alpha, Echo label"><span class="multiselect-selected-text">Alpha, Echo label</span> <b class="caret"></b></button><div class="multiselect-container frm-dropdown-menu dropdown-menu">',
	ms1Menu( true ),
	option( 'd', ' multiselect-group-option-indented', 3, 'Delta' ),
	option( 'e', ' multiselect-group-option-indented active', 4, 'Echo label' ),
	'</div></div></span>',
	'<span class="multiselect-native-select"><select id="ms2" style="display: none;" tabindex="-1"><option value="x" data-multiselectid="multiselect_ID_0_0">Ex</option><option value="y" selected="" data-multiselectid="multiselect_ID_0_1">Why</option></select>',
	'<div class="btn-group frm-btn-group dropdown"><button type="button" class="multiselect dropdown-toggle btn custom-select text-center" data-bs-toggle="dropdown" aria-labelledby="lab" title="Why"><span class="multiselect-selected-text">Why</span> <b class="caret"></b></button><div class="multiselect-container frm-dropdown-menu dropdown-menu">',
	option( 'x', '', 0, 'Ex', '', { type: 'radio' } ),
	option( 'y', ' active', 1, 'Why', '', { type: 'radio' } ),
	'</div></div></span>',
	'<span class="multiselect-native-select"><select id="ms3" multiple="" disabled="" style="display: none;" tabindex="-1"><option value="1" data-multiselectid="multiselect_ID_0_0">One</option></select>',
	'<div class="btn-group frm-btn-group dropdown"><button type="button" class="multiselect dropdown-toggle btn custom-select disabled text-center" data-bs-toggle="dropdown" aria-labelledby="lab" disabled="" title="— Select —"><span class="multiselect-selected-text">— Select —</span> <b class="caret"></b></button><div class="multiselect-container frm-dropdown-menu dropdown-menu">',
	option( '1', '', 0, 'One' ),
	'</div></div></span>',
].join( '' );

const EXPECTED_REFRESH = [
	'<span class="multiselect-native-select"><select id="ms1" multiple="" tabindex="-1" style="display: none;"><option value="a" class="opt-a" selected="" data-multiselectid="multiselect_ID_0_0">Alpha</option><option value="b" title="Bee" data-multiselectid="multiselect_ID_0_1">Beta &amp; co</option><option value="c" data-multiselectid="multiselect_ID_0_2">Gamma</option><optgroup label="Group 1" class="grp"><option value="d" data-multiselectid="multiselect_ID_0_3">Delta</option><option value="e" selected="" label="Echo label" data-multiselectid="multiselect_ID_0_4">E</option></optgroup></select>',
	'<div class="btn-group frm-btn-group dropdown"><button type="button" class="multiselect dropdown-toggle btn custom-select text-center" data-bs-toggle="dropdown" aria-labelledby="lab" tabindex="3" title="Alpha, Delta, Echo label"><span class="multiselect-selected-text">Alpha, Delta, Echo label</span> <b class="caret"></b></button><div class="multiselect-container frm-dropdown-menu dropdown-menu">',
	ms1Menu( false ),
	option( 'd', ' multiselect-group-option-indented active', 3, 'Delta' ),
	option( 'e', ' multiselect-group-option-indented active', 4, 'Echo label' ),
	'</div></div></span>',
].join( '' );

test( 'installs window.bootstrap and the jQuery plugins once', () => {
	const installed = window.bootstrap;
	assert.equal( typeof installed.Dropdown, 'function' );
	assert.equal( typeof installed.Tooltip, 'function' );
	assert.equal( typeof $.fn.dropdown, 'function' );
	assert.equal( typeof $.fn.tooltip, 'function' );
	assert.equal( typeof $.fn.multiselect.Constructor, 'function' );
	assert.equal( installed.Modal, OtherModal );

	// A second bundle on the same page keeps the first one's classes and instances.
	installBootstrap();
	assert.equal( window.bootstrap, installed );
} );

test( 'multiselect markup matches Bootstrap Multiselect', () => {
	area.innerHTML = SELECTS;
	$( '#ms1, #ms2, #ms3' ).each( function() {
		$( this ).hide().multiselect( multiselectOptions );
	} );
	assert.equal( normalizeIds( area.innerHTML ), EXPECTED_INIT );
	assert.ok( $( '#ms1' ).data( 'multiselect' ) instanceof $.fn.multiselect.Constructor );

	window.document.querySelector( '#ms1 option[value="d"]' ).selected = true;
	window.document.querySelector( '#ms1 option[value="c"]' ).disabled = false;
	$( '#ms1' ).multiselect( 'refresh' );
	assert.equal( normalizeIds( area.querySelector( '#ms1' ).parentNode.outerHTML ), EXPECTED_REFRESH );
} );

test( 'multiselect clicks update the select and fire onChange and change', () => {
	area.innerHTML = SELECTS;
	const changes = [];
	$( '#ms1' ).on( 'change', () => changes.push( JSON.stringify( $( '#ms1' ).val() ) ) );
	$( '#ms1' ).multiselect( {
		...multiselectOptions,
		onChange( $option, checked ) {
			changes.push( `${ $option.val() } ${ checked }` );
		},
	} );

	const selectedText = area.querySelector( '.multiselect-selected-text' );
	area.querySelectorAll( '.multiselect-option' )[ 1 ].click();
	assert.deepEqual( changes, [ 'b true', '["a","b","e"]' ] );
	assert.equal( selectedText.textContent, 'Alpha, Beta & co, Echo label' );

	// Rebuild picks up a new option, keeps the selection and numbers the ids from 0 again.
	$( '#ms1' ).append( '<option value="f" selected>Foxtrot</option>' ).multiselect( 'rebuild' );
	assert.equal( area.getElementsByClassName( 'multiselect-option' ).length, 6 );
	assert.equal( selectedText.textContent, 'Alpha, Beta & co, Echo label, Foxtrot' );
	assert.match( area.querySelector( '#ms1 option[value="f"]' ).dataset.multiselectid, /_0_5$/ );
} );

test( 'single select checks one option, and a disabled option cannot be picked', () => {
	area.innerHTML = SELECTS;
	$( '#ms1, #ms2' ).multiselect( multiselectOptions );
	const items = id => area.querySelector( id ).closest( '.multiselect-native-select' ).querySelectorAll( '.multiselect-option' );
	const [ ex ] = items( '#ms2' );
	ex.click();
	assert.equal( $( '#ms2' ).val(), 'x' );
	assert.deepEqual( [ ...area.querySelectorAll( '#ms2 ~ .btn-group input' ) ].map( input => input.checked ), [ true, false ] );

	// The item is a button, so a click or Enter reaches it even though its checkbox is disabled.
	const gamma = items( '#ms1' ).item( 2 );
	gamma.click();
	assert.equal( $( '#ms1' ).val().join( ',' ), 'a,e' );
	assert.equal( gamma.querySelector( 'input' ).checked, false );
} );

test( 'tooltip moves the title and adds aria-label only to elements without text', async () => {
	area.innerHTML = '<p><span id="t1" title="Help text">?</span> <a id="t2" href="#" title="Link tip"><svg></svg></a></p>';
	const trigger = area.querySelector( '#t1' );
	const tooltip = new window.bootstrap.Tooltip( trigger );
	$( '#t2' ).tooltip();
	assert.equal( area.innerHTML, '<p><span id="t1" title="" data-bs-original-title="Help text">?</span> <a id="t2" href="#" title="" data-bs-original-title="Link tip" aria-label="Link tip"><svg></svg></a></p>' );

	tooltip.show();
	const tip = area.ownerDocument.body.lastElementChild;
	assert.ok( tip.classList.contains( 'tooltip' ) );
	assert.equal(
		normalizeIds( tip.outerHTML.replace( / style="[^"]*"/g, '' ).replace( / data-popper-[a-z-]+="[^"]*"/g, '' ) ),
		'<div class="tooltip fade bs-tooltip-top show" role="tooltip" id="tooltipID"><div class="tooltip-arrow"></div><div class="tooltip-inner">Help text</div></div>'
	);
	assert.equal( normalizeIds( trigger.outerHTML ), '<span id="t1" title="" data-bs-original-title="Help text" aria-describedby="tooltipID">?</span>' );
	assert.equal( window.bootstrap.Tooltip.getOrCreateInstance( trigger ), tooltip );

	tooltip.hide();
	await tick();
	assert.equal( tip.isConnected, false );
	assert.equal( trigger.hasAttribute( 'aria-describedby' ), false );
	tooltip.dispose();
	assert.equal( window.bootstrap.Tooltip.getInstance( trigger ), null );
} );

test( 'dropdown opens from its toggle, closes on an outside click and on Escape, and honors a prevented show', async () => {
	area.innerHTML = '<div class="dropdown"><button type="button" id="dd" data-bs-toggle="dropdown">Open</button><div class="dropdown-menu"><a class="dropdown-item" href="#">One</a></div></div>' +
				'<p id="outside">Outside</p>';
	const toggle = area.querySelector( '#dd' );
	const menu = toggle.nextElementSibling;
	const events = [];
	[ 'show', 'shown', 'hide', 'hidden' ].forEach( name => {
		$( toggle ).on( `${ name }.bs.dropdown`, event => events.push( `jq ${ event.type }` ) );
		toggle.addEventListener( `${ name }.bs.dropdown`, event => events.push( `native ${ event.type }` ) );
	} );

	toggle.click();
	assert.ok( menu.classList.contains( 'show' ) );
	assert.equal( toggle.getAttribute( 'aria-expanded' ), 'true' );
	assert.deepEqual( events.splice( 0 ), [ 'jq show', 'native show.bs.dropdown', 'jq shown', 'native shown.bs.dropdown' ] );

	area.querySelector( '#outside' ).click();
	assert.equal( menu.classList.contains( 'show' ), false );
	assert.equal( toggle.getAttribute( 'aria-expanded' ), 'false' );
	assert.deepEqual( events.splice( 0 ), [ 'jq hide', 'native hide.bs.dropdown', 'jq hidden', 'native hidden.bs.dropdown' ] );

	// Escape closes it and clears the position styles.
	toggle.click();
	await tick();
	assert.equal( menu.style.position, 'fixed' );
	toggle.dispatchEvent( new window.KeyboardEvent( 'keydown', { key: 'Escape', bubbles: true, cancelable: true } ) );
	assert.equal( menu.classList.contains( 'show' ), false );
	assert.equal( menu.getAttribute( 'style' ), '' );

	// A jQuery handler that prevents show keeps the menu closed.
	$( toggle ).one( 'show.bs.dropdown', event => event.preventDefault() );
	toggle.click();
	assert.equal( menu.classList.contains( 'show' ), false );

	$( toggle ).dropdown( 'toggle' );
	await tick();
	assert.ok( menu.classList.contains( 'show' ) );
	window.bootstrap.Dropdown.getInstance( toggle ).hide();
	assert.equal( menu.classList.contains( 'show' ), false );
} );

// jsdom has no layout, and menu items are only reachable when they are visible.
function markItemsVisible( menu ) {
	const items = menu.querySelectorAll( '.dropdown-item' );
	items.forEach( item => {
		item.getClientRects = () => [ {} ];
	} );
	return items;
}

// jsdom has no layout, so the tests give the viewport, the trigger and the popup their sizes.
const { positionPopup } = require( '../../js/src/admin/bootstrap/position' );
Object.defineProperty( window.document.documentElement, 'clientWidth', { value: 1000, configurable: true } );
Object.defineProperty( window.document.documentElement, 'clientHeight', { value: 600, configurable: true } );
const toRect = ( left, top, width, height ) => ( { left, top, width, height, right: left + width, bottom: top + height, x: left, y: top } );

// The popup's rect follows the translate the positioner writes, as it would in a browser.
function stubPopup( popup, width, height ) {
	popup.getBoundingClientRect = () => {
		const match = popup.style.transform.match( /translate\(([-\d.]+)px, ([-\d.]+)px\)/ );
		return toRect( match ? Number( match[ 1 ] ) : 0, match ? Number( match[ 2 ] ) : 0, width, height );
	};
}

const translateOf = popup => popup.style.transform;
const flush = () => new Promise( resolve => window.queueMicrotask( resolve ) );

test( 'popups are fixed below their trigger, flip and slide to stay on screen, and follow scrolling', async () => {
	area.innerHTML = '<div id="scroller"><button type="button" id="pt">Open</button><div id="pp">Menu</div></div>';
	const trigger = area.querySelector( '#pt' );
	const popup = area.querySelector( '#pp' );
	const scroller = trigger.parentElement;
	let triggerRect = toRect( 100, 100, 80, 30 );
	trigger.getBoundingClientRect = () => triggerRect;
	stubPopup( popup, 200, 150 );

	const placements = [];
	const instance = positionPopup( trigger, popup, { placement: 'bottom-start', distance: 2, onUpdate: placement => placements.push( placement ) } );
	await flush();
	assert.equal( popup.style.position, 'fixed' );
	assert.equal( popup.style.width, '200px' );
	assert.equal( translateOf( popup ), 'translate(100px, 132px)' );

	// Near the bottom of the viewport, it opens above.
	triggerRect = toRect( 100, 500, 80, 30 );
	scroller.dispatchEvent( new window.Event( 'scroll' ) );
	await flush();
	assert.equal( translateOf( popup ), 'translate(100px, 348px)' );
	assert.equal( placements.at( -1 ), 'top-start' );

	// Near the right edge, it lines up with the trigger's right edge instead.
	triggerRect = toRect( 900, 100, 80, 30 );
	window.document.dispatchEvent( new window.Event( 'scroll' ) );
	await flush();
	assert.equal( translateOf( popup ), 'translate(780px, 132px)' );
	assert.equal( placements.at( -1 ), 'bottom-end' );

	// When neither alignment fits, as for a trigger partly off screen, it slides to stay on screen.
	stubPopup( popup, 400, 150 );
	triggerRect = toRect( 820, 100, 200, 30 );
	window.dispatchEvent( new window.Event( 'resize' ) );
	await flush();
	assert.equal( translateOf( popup ), 'translate(600px, 132px)' );

	// Scrolled out of its panel, the trigger takes its popup out of sight with it.
	scroller.style.overflowY = 'auto';
	scroller.getBoundingClientRect = () => toRect( 0, 200, 1000, 300 );
	window.document.dispatchEvent( new window.Event( 'scroll' ) );
	await flush();
	assert.equal( popup.style.visibility, 'hidden' );
	triggerRect = toRect( 820, 250, 200, 30 );
	window.document.dispatchEvent( new window.Event( 'scroll' ) );
	await flush();
	assert.equal( popup.style.visibility, '' );

	instance.destroy();
	assert.equal( popup.getAttribute( 'style' ), '' );
	window.document.dispatchEvent( new window.Event( 'scroll' ) );
	await flush();
	assert.equal( popup.getAttribute( 'style' ), '' );
} );

test( 'a tooltip flips to a side that fits and points its arrow at the trigger', async () => {
	area.innerHTML = '<span id="tt" title="Tip">?</span>';
	const trigger = area.querySelector( '#tt' );
	trigger.getBoundingClientRect = () => toRect( 300, 5, 20, 20 );
	const tooltip = new window.bootstrap.Tooltip( trigger );
	tooltip.show();
	const tip = tooltip.getTipElement();
	stubPopup( tip, 100, 30 );
	await flush();

	// No room above the trigger, so it goes on the right, the next fallback.
	assert.ok( tip.classList.contains( 'bs-tooltip-end' ) );
	assert.equal( tip.classList.contains( 'bs-tooltip-top' ), false );
	assert.equal( translateOf( tip ), 'translate(320px, 0px)' );
	tooltip.dispose();

	trigger.getBoundingClientRect = () => toRect( 300, 200, 20, 20 );
	const second = new window.bootstrap.Tooltip( trigger );
	second.show();
	stubPopup( second.getTipElement(), 100, 30 );
	await flush();
	const secondTip = second.getTipElement();
	assert.ok( secondTip.classList.contains( 'bs-tooltip-top' ) );
	assert.equal( translateOf( secondTip ), 'translate(260px, 170px)' );
	// The arrow's width is 0 in jsdom, so it points at the trigger's middle: 310 - 260.
	assert.equal( secondTip.firstElementChild.style.transform, 'translate(50px, 0px)' );
	second.dispose();
} );

const keydown = ( element, key ) => element.dispatchEvent( new window.KeyboardEvent( 'keydown', { key, bubbles: true, cancelable: true } ) );

test( 'keyboard: Enter and Space open a toggle that is not a button, and Home and End reach the ends of the menu', () => {
	area.innerHTML = '<div class="dropdown"><span id="kb" role="button" tabindex="0" data-bs-toggle="dropdown">Open</span><div class="dropdown-menu"><a class="dropdown-item" href="#">One</a><a class="dropdown-item" href="#">Two</a><a class="dropdown-item" href="#">Three</a></div></div>' +
		'<div class="dropdown"><a id="kl" href="#" data-bs-toggle="dropdown">Link</a><div class="dropdown-menu"><a class="dropdown-item" href="#">Four</a></div></div>';
	const toggle = area.querySelector( '#kb' );
	const menu = toggle.nextElementSibling;
	const items = markItemsVisible( menu );

	assert.equal( keydown( toggle, 'Enter' ), false );
	assert.ok( menu.classList.contains( 'show' ) );
	keydown( toggle, 'End' );
	assert.equal( window.document.activeElement, items[ 2 ] );
	keydown( items[ 2 ], 'Home' );
	assert.equal( window.document.activeElement, items[ 0 ] );
	keydown( items[ 0 ], 'Escape' );
	assert.equal( menu.classList.contains( 'show' ), false );
	assert.equal( window.document.activeElement, toggle );

	keydown( toggle, ' ' );
	assert.ok( menu.classList.contains( 'show' ) );
	keydown( toggle, ' ' );
	assert.equal( menu.classList.contains( 'show' ), false );

	// An item that wraps its link, as Formidable's menus do, moves focus to the link.
	area.insertAdjacentHTML( 'beforeend', '<div class="dropdown"><button type="button" id="kw" data-bs-toggle="dropdown">Wrapped</button><div class="dropdown-menu"><div class="dropdown-item"><a href="#" id="kw1">Five</a></div><div class="dropdown-item"><a href="#" id="kw2">Six</a></div></div></div>' );
	const wrapped = area.querySelector( '#kw' );
	markItemsVisible( wrapped.nextElementSibling );
	keydown( wrapped, 'ArrowDown' );
	assert.equal( window.document.activeElement.id, 'kw1' );
	keydown( window.document.activeElement, 'ArrowDown' );
	assert.equal( window.document.activeElement.id, 'kw2' );
	keydown( window.document.activeElement, 'Escape' );

	// A link already clicks itself on Enter, so only Space is handled for it.
	const link = area.querySelector( '#kl' );
	assert.equal( keydown( link, 'Enter' ), true );
	assert.equal( link.nextElementSibling.classList.contains( 'show' ), false );
	keydown( link, ' ' );
	assert.ok( link.nextElementSibling.classList.contains( 'show' ) );
} );

test( 'a tooltip disposed while it fades out, as the styler copy button does, throws nothing', async () => {
	area.innerHTML = '<button type="button" id="tc" title="Copy class">Copy</button>';
	const trigger = area.querySelector( '#tc' );
	const errors = [];
	const onError = event => errors.push( event.error?.message || event.message );
	window.addEventListener( 'error', onError );

	let tooltip = new window.bootstrap.Tooltip( trigger, { container: 'body', placement: 'top', trigger: 'hover focus' } );
	trigger.dispatchEvent( new window.MouseEvent( 'mouseover', { bubbles: true } ) );
	await tick();
	// The pointer leaves, which starts the fade out, and the styler swaps the tooltip before the fade ends.
	trigger.dispatchEvent( new window.MouseEvent( 'mouseout', { bubbles: true, relatedTarget: area } ) );
	tooltip.dispose();
	trigger.setAttribute( 'title', 'Class copied' );
	tooltip = new window.bootstrap.Tooltip( trigger, { container: 'body', placement: 'top', trigger: 'hover focus' } );
	await tick();

	window.removeEventListener( 'error', onError );
	assert.deepEqual( errors, [] );
	assert.equal( tooltip.getTitle(), 'Class copied' );
	tooltip.dispose();
} );

test( 'keyboard: Escape closes an open tooltip', async () => {
	area.innerHTML = '<span id="te" title="Escape me">?</span>';
	const trigger = area.querySelector( '#te' );
	const tooltip = new window.bootstrap.Tooltip( trigger );
	tooltip.show();
	const tip = trigger.ownerDocument.getElementById( trigger.getAttribute( 'aria-describedby' ) );
	assert.ok( tip.classList.contains( 'show' ) );

	keydown( window.document.body, 'Escape' );
	assert.equal( tip.classList.contains( 'show' ), false );
	await tick();
	assert.equal( tip.isConnected, false );
	tooltip.dispose();
} );
