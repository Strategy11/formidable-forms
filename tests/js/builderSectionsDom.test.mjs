import assert from 'node:assert/strict';
import { beforeEach, test } from 'node:test';
import { JSDOM } from 'jsdom';

const FORM_ID = '3';
const STORAGE_KEY = `frm-builder-sections-${ FORM_ID }`;

/**
 * A section preview as the builder renders it, with its fields inside.
 *
 * @param {string} id     The section field ID.
 * @param {string} name   The section name.
 * @param {string} fields Markup for the fields inside the section.
 * @return {string} The section markup.
 */
function sectionMarkup( id, name, fields = '' ) {
	return `<li id="frm_field_id_${ id }" class="form-field edit_field_type_divider" data-fid="${ id }" data-type="divider">
		<div class="divider_section_only">
			<div class="frm_inner_field_container">
				<div class="frm-field-action-icons"><a href="#" class="frm-collapse-section"></a></div>
				<label class="frm_primary_label"><span class="frm_builder_field_name">${ name }</span></label>
			</div>
		</div>
		<ul class="start_divider">${ fields }</ul>
	</li>`;
}

const textField = id => `<li class="form-field edit_field_type_text" data-fid="${ id }" data-type="text"></li>`;

let window;
let document;
let initBuilderSections;
let storage;
let storageBlocked;

/**
 * Wait for the scheduled refresh: the observer callback runs as a microtask, then the refresh runs in the next frame.
 *
 * @return {Promise<void>}
 */
function nextRefresh() {
	return new Promise( resolve => window.requestAnimationFrame( () => setTimeout( resolve ) ) );
}

/**
 * Build the builder canvas and start the section cards on it.
 *
 * @param {string} markup The canvas content.
 * @return {HTMLElement} The canvas.
 */
function setUp( markup ) {
	document.body.innerHTML = `<input id="form_id" value="${ FORM_ID }" /><ul id="frm-show-fields">${ markup }</ul>`;
	const canvas = document.getElementById( 'frm-show-fields' );
	initBuilderSections( canvas );
	return canvas;
}

const control = id => document.querySelector( `#frm_field_id_${ id } .js-frm-builder-collapse` );
const list = id => document.querySelector( `#frm_field_id_${ id } > ul.start_divider` );
const stored = () => JSON.parse( storage.get( STORAGE_KEY ) || '[]' );

beforeEach( async () => {
	( { window } = new JSDOM( '<!doctype html><html><body></body></html>', { pretendToBeVisual: true } ) );
	( { document } = window );
	storage = new Map();
	storageBlocked = false;

	globalThis.window = window;
	globalThis.wp = {
		i18n: {
			__: text => text,
			_n: ( single, plural, count ) => 1 === count ? single : plural,
			sprintf: ( template, ...values ) => values.reduce( ( text, value ) => text.replace( /%[sd]/, String( value ) ), template ),
		},
	};
	globalThis.document = document;
	globalThis.MutationObserver = window.MutationObserver;
	globalThis.requestAnimationFrame = window.requestAnimationFrame.bind( window );
	globalThis.localStorage = {
		getItem( key ) {
			if ( storageBlocked ) {
				throw new Error( 'SecurityError' );
			}
			return storage.has( key ) ? storage.get( key ) : null;
		},
		setItem( key, value ) {
			if ( storageBlocked ) {
				throw new Error( 'SecurityError' );
			}
			storage.set( key, String( value ) );
		}
	};
	globalThis.frmDom = {
		tag( name, { className, child } = {} ) {
			const element = document.createElement( name );
			element.className = className || '';
			if ( child ) {
				element.append( child );
			}
			return element;
		},
		span( { className } = {} ) {
			const element = document.createElement( 'span' );
			element.className = className || '';
			return element;
		},
		svg() {
			return document.createElementNS( 'http://www.w3.org/2000/svg', 'svg' );
		}
	};

	( { initBuilderSections } = await import( '../../js/src/admin/builderSections.js' ) );
} );

test( 'replaces the link with a button that controls the section list', () => {
	setUp( sectionMarkup( '7', 'Contact', textField( '8' ) + textField( '9' ) ) );

	const button = control( '7' );
	assert.equal( button.tagName, 'BUTTON' );
	assert.equal( button.type, 'button' );
	assert.equal( button.getAttribute( 'aria-controls' ), list( '7' ).id );
	assert.equal( button.getAttribute( 'aria-expanded' ), 'true' );
	assert.equal( button.getAttribute( 'aria-label' ), 'Collapse Contact in builder' );
	assert.equal( document.querySelector( '#frm_field_id_7 a.frm-collapse-section' ), null );
	assert.equal( document.querySelector( '#frm_field_id_7 .frm-builder-section-count' ).textContent, '2 fields' );
} );

test( 'a click toggles the section once, updates aria state and storage, and does not reach the builder', () => {
	const canvas = setUp( sectionMarkup( '7', 'Contact', textField( '8' ) ) );
	let bubbled = 0;
	canvas.addEventListener( 'click', () => bubbled++ );
	document.body.addEventListener( 'click', () => bubbled++ );

	const event = new window.MouseEvent( 'click', { bubbles: true, cancelable: true } );
	control( '7' ).dispatchEvent( event );

	const section = document.getElementById( 'frm_field_id_7' );
	assert.equal( section.classList.contains( 'frm-section-collapsed' ), true );
	assert.equal( list( '7' ).hidden, true );
	assert.equal( control( '7' ).getAttribute( 'aria-expanded' ), 'false' );
	assert.equal( control( '7' ).getAttribute( 'aria-label' ), 'Expand Contact in builder' );
	assert.deepEqual( stored(), [ '7' ] );
	assert.equal( event.defaultPrevented, true );
	assert.equal( bubbled, 0, 'The builder field selection handlers must not run.' );

	control( '7' ).dispatchEvent( new window.MouseEvent( 'click', { bubbles: true, cancelable: true } ) );
	assert.equal( section.classList.contains( 'frm-section-collapsed' ), false );
	assert.equal( list( '7' ).hidden, false );
	assert.equal( control( '7' ).getAttribute( 'aria-expanded' ), 'true' );
	assert.deepEqual( stored(), [] );
} );

test( 'restores collapsed sections from storage', () => {
	storage.set( STORAGE_KEY, JSON.stringify( [ 7 ] ) );
	setUp( sectionMarkup( '7', 'Contact' ) + sectionMarkup( '15', 'Billing' ) );

	assert.equal( document.getElementById( 'frm_field_id_7' ).classList.contains( 'frm-section-collapsed' ), true );
	assert.equal( list( '7' ).hidden, true );
	assert.equal( control( '7' ).getAttribute( 'aria-expanded' ), 'false' );
	assert.equal( list( '15' ).hidden, false );
} );

test( 'ignores stored values that are not a list', () => {
	storage.set( STORAGE_KEY, '{"7":true}' );
	setUp( sectionMarkup( '7', 'Contact' ) );

	assert.equal( list( '7' ).hidden, false );
} );

test( 'collapsing still works when storage is blocked', () => {
	storageBlocked = true;
	setUp( sectionMarkup( '7', 'Contact' ) );

	assert.doesNotThrow( () => control( '7' ).click() );
	assert.equal( list( '7' ).hidden, true );
	assert.equal( control( '7' ).getAttribute( 'aria-expanded' ), 'false' );
} );

test( 'follows other code that toggles the collapsed class', async () => {
	setUp( sectionMarkup( '7', 'Contact' ) );
	const section = document.getElementById( 'frm_field_id_7' );

	section.classList.add( 'frm-section-collapsed' );
	await nextRefresh();
	assert.equal( list( '7' ).hidden, true );
	assert.equal( control( '7' ).getAttribute( 'aria-expanded' ), 'false' );
	assert.deepEqual( stored(), [ '7' ] );

	section.classList.remove( 'frm-section-collapsed' );
	await nextRefresh();
	assert.equal( list( '7' ).hidden, false );
	assert.equal( control( '7' ).getAttribute( 'aria-expanded' ), 'true' );
	assert.deepEqual( stored(), [] );
} );

test( 'updates the count when a field is added', async () => {
	setUp( sectionMarkup( '7', 'Contact', textField( '8' ) ) );

	list( '7' ).insertAdjacentHTML( 'beforeend', textField( '9' ) );
	await nextRefresh();
	assert.equal( document.querySelector( '#frm_field_id_7 .frm-builder-section-count' ).textContent, '2 fields' );
} );

test( 'updates the button label when the section is renamed', async () => {
	setUp( sectionMarkup( '7', 'Contact' ) );
	// The name setting may not be updated yet when the preview changes.
	document.body.insertAdjacentHTML( 'beforeend', '<input id="frm_name_7" value="Contact" />' );
	const name = document.querySelector( '#frm_field_id_7 .frm_builder_field_name' );

	// The builder writes the new name with innerHTML.
	name.innerHTML = 'Shipping';
	await nextRefresh();
	assert.equal( control( '7' ).getAttribute( 'aria-label' ), 'Collapse Shipping in builder' );

	// Editing the text node in place.
	name.firstChild.data = 'Delivery';
	await nextRefresh();
	assert.equal( control( '7' ).getAttribute( 'aria-label' ), 'Collapse Delivery in builder' );
} );
