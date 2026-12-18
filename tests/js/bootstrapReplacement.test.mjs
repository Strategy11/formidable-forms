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

const option = ( value, classes, id, label, title, extra = {} ) => `<button type="button" class="multiselect-option dropdown-item frm_no_style_button${ classes }" title="${ title || label }"><span class="form-check"><input class="form-check-input" type="${ extra.type || 'checkbox' }" value="${ value }" id="multiselect_ID_0_${ id }"${ extra.disabled ? ' disabled=""' : '' }><label class="form-check-label" for="multiselect_ID_0_${ id }">${ label }</label></span></button>`;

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

test( 'single select checks one option and enable and disable toggle the button', () => {
	area.innerHTML = SELECTS;
	$( '#ms2, #ms3' ).multiselect( multiselectOptions );
	const ms2 = area.querySelector( '#ms2' ).closest( '.multiselect-native-select' );
	ms2.querySelectorAll( '.multiselect-option' )[ 0 ].click();
	assert.equal( $( '#ms2' ).val(), 'x' );
	assert.deepEqual( [ ...ms2.querySelectorAll( 'input' ) ].map( input => input.checked ), [ true, false ] );

	const ms3 = area.querySelector( '#ms3' );
	const button = ms3.closest( '.multiselect-native-select' ).querySelector( '.multiselect' );
	$( ms3 ).multiselect( 'enable' );
	assert.equal( button.disabled, false );
	assert.equal( button.classList.contains( 'disabled' ), false );
	$( ms3 ).multiselect( 'disable' );
	assert.equal( button.disabled, true );
	assert.equal( ms3.disabled, true );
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
		'<div class="dropdown"><button type="button" id="dds" data-bs-toggle="dropdown" data-bs-display="static">Static</button><div class="dropdown-menu"><a class="dropdown-item" href="#">Two</a></div></div>' +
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

	// The static display leaves Popper out.
	const staticToggle = area.querySelector( '#dds' );
	staticToggle.click();
	assert.equal( staticToggle.nextElementSibling.getAttribute( 'data-bs-popper' ), 'static' );
	staticToggle.dispatchEvent( new window.KeyboardEvent( 'keydown', { key: 'Escape', bubbles: true, cancelable: true } ) );
	assert.equal( staticToggle.nextElementSibling.classList.contains( 'show' ), false );
	assert.equal( staticToggle.nextElementSibling.hasAttribute( 'data-bs-popper' ), false );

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
