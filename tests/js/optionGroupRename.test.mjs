/* oxlint-disable import/no-nodejs-modules -- Tests run with the Node test runner. */
import assert from 'node:assert/strict';
import { test } from 'node:test';

// Provides the global wp.i18n, so it must be imported before the module that reads it.
import './wpI18nGlobal.mjs';
import { initOptionGroupLists, setupOptionGroups } from '../../js/src/admin/optionGroups.js';

/**
 * A minimal stand-in for the DOM nodes the option group code touches.
 */
class FakeElement {
	constructor( classes = [] ) {
		this.classes = new Set( classes );
		this.children = [];
		this.parentElement = null;
		this.dataset = {};
		this.attributes = {};
		this.value = '';
		this.classList = {
			contains: name => this.classes.has( name ),
			toggle: ( name, force ) => {
				if ( force ) {
					this.classes.add( name );
				} else {
					this.classes.delete( name );
				}
			},
		};
	}

	append( child ) {
		this.adopt( [ ...this.children, child ] );
	}

	prepend( child ) {
		this.adopt( [ child, ...this.children ] );
	}

	adopt( children ) {
		children.forEach( child => {
			child.parentElement = this;
		} );
		this.children = children;
	}

	remove() {
		const siblings = this.parentElement.children;
		siblings.splice( siblings.indexOf( this ), 1 );
		this.parentElement = null;
	}

	matches( selector ) {
		const [ first, ...not ] = selector.split( ':not(' );
		return this.classes.has( first.slice( 1 ) ) && not.every( part => ! this.classes.has( part.slice( 1, -1 ) ) );
	}

	/**
	 * Supports "li" for a row, ".class", "#id" and comma separated lists of those.
	 *
	 * @param {string} selector
	 * @return {FakeElement|null} The closest match.
	 */
	closest( selector ) {
		const selectors = selector.split( ', ' );
		let node = this;
		while ( node ) {
			const current = node;
			if ( selectors.some( one => ( 'li' === one && current.isRow ) || ( one.startsWith( '.' ) && current.classes.has( one.slice( 1 ) ) ) || ( one.startsWith( '#' ) && current.id === one.slice( 1 ) ) ) ) {
				return node;
			}
			node = node.parentElement;
		}
		return null;
	}

	/**
	 * Supports ".class" for any descendant and ":scope > .class" for a direct child.
	 *
	 * @param {string} selector
	 * @return {FakeElement|null} The first match.
	 */
	querySelector( selector ) {
		const directOnly = selector.startsWith( ':scope > ' );
		const className = selector.replace( ':scope > ', '' ).slice( 1 );

		for ( const child of this.children ) {
			if ( child.classes.has( className ) ) {
				return child;
			}

			const nested = directOnly ? null : child.querySelector( selector );
			if ( nested ) {
				return nested;
			}
		}

		return null;
	}

	querySelectorAll( selector ) {
		if ( ':scope > li > .frm-option-group-header' === selector ) {
			return this.children.flatMap( row => row.children.filter( child => child.classes.has( 'frm-option-group-header' ) ) );
		}
		return [];
	}

	dispatchEvent() {}

	setAttribute( name, value ) {
		this.attributes[ name ] = String( value );
	}

	getAttribute( name ) {
		return this.attributes[ name ] ?? null;
	}

	removeAttribute( name ) {
		delete this.attributes[ name ];
	}
}

function makeRow( group ) {
	const row = new FakeElement( [ 'frm_single_option' ] );
	row.isRow = true;
	const input = new FakeElement( [ 'frm-option-group-input' ] );
	input.value = group;
	row.append( input );
	return row;
}

function makeTag( name, { className = '', data = {}, child, children = [] } = {} ) {
	const element = new FakeElement( className.split( ' ' ).filter( Boolean ) );
	Object.assign( element.dataset, data );
	element.adopt( [ child, ...children ].filter( item => item instanceof FakeElement ) );
	return element;
}

const list = new FakeElement( [ 'frm_sortable_field_opts', 'frm-option-groups-on' ] );
list.id = 'frm_field_5_opts';
const listeners = {};
const builder = {
	addEventListener: ( type, listener ) => {
		listeners[ type ] = listener;
	},
};
const checkbox = new FakeElement( [ 'frm-option-groups-enable' ] );
checkbox.id = 'frm-option-groups-enable-5';
checkbox.checked = true;
const controls = {
	'frm-option-groups-enable-5': checkbox,
	'frm-option-groups-add-5': { parentElement: { hidden: false } },
	frm_field_5_opts: list,
};
const documentListeners = {};
const confirmLinks = [];

globalThis.document = {
	addEventListener: ( type, listener ) => {
		documentListeners[ listener.name ] = listener;
	},
	getElementById: id => 'frm_builder_page' === id ? builder : controls[ id ],
};
globalThis.frmDom = {
	tag: makeTag,
	div: options => makeTag( 'div', options ),
	svg: () => new FakeElement(),
	setAttributes: ( element, attributes ) => Object.entries( attributes ).forEach( ( [ name, value ] ) => element.setAttribute( name, value ) ),
};
globalThis.frmAdminBuild = {
	adjustConditionalLogicOptionOrders: () => {},
	confirmLinkClick: link => confirmLinks.push( link ),
};
globalThis.MutationObserver = class {
	observe() {}

	takeRecords() {
		return [];
	}
};

setupOptionGroups();

function getGroups() {
	return list.children.map( row => row.querySelector( ':scope > .frm-option-group-input' ).value );
}

function startRows( groups ) {
	list.adopt( groups.map( makeRow ) );
}

// The list only reacts to the "Option groups" checkbox once it has been set up.
startRows( [ 'Veg' ] );
initOptionGroupLists( { querySelectorAll: () => [ list ] } );

/**
 * Unchecks the "Option groups" checkbox the way a click would.
 */
function uncheckGroups() {
	checkbox.checked = false;
	listeners.change( { target: checkbox, stopPropagation: () => {} } );
}

/**
 * Types a name into a group heading one keystroke at a time, then commits it.
 *
 * @param {FakeElement} headRow The first row of the group being renamed.
 * @param {string}      name    The new group name.
 * @param {Array}       seen    Collects the groups after each keystroke.
 */
function typeGroupName( headRow, name, seen ) {
	const nameInput = new FakeElement( [ 'frm-option-group-name' ] );
	nameInput.dataset.group = headRow.querySelector( ':scope > .frm-option-group-input' ).value;
	headRow.append( nameInput );

	for ( let length = 1; length <= name.length; length++ ) {
		nameInput.value = name.slice( 0, length );
		listeners.input?.( { target: nameInput } );
		seen.push( getGroups() );
	}

	listeners.change( { target: nameInput } );
}

test( 'typing a neighbouring group name into a heading does not merge the groups', () => {
	startRows( [ 'Veg', 'Fruit', 'Fruit' ] );
	const seen = [];

	typeGroupName( list.children[ 1 ], 'Veggies', seen );

	// "Veg" is typed on the way to "Veggies". The groups must stay apart while typing.
	seen.forEach( groups => assert.deepEqual( groups, [ 'Veg', 'Fruit', 'Fruit' ] ) );
	assert.deepEqual( getGroups(), [ 'Veg', 'Veggies', 'Veggies' ] );
} );

test( 'renaming a group to its neighbour name and beyond renames only that group', () => {
	startRows( [ 'Veg', 'Fruit', 'Fruit' ] );

	typeGroupName( list.children[ 1 ], 'VegX', [] );

	assert.deepEqual( getGroups(), [ 'Veg', 'VegX', 'VegX' ] );
} );

test( 'renaming a group to the name of the group next to it is rejected and announced', () => {
	const spoken = [];
	globalThis.wp.a11y = { speak: ( message, politeness ) => spoken.push( [ message, politeness ] ) };
	startRows( [ 'Veg', 'Fruit', 'Fruit', 'Nuts' ] );
	const nameInput = new FakeElement( [ 'frm-option-group-name' ] );
	nameInput.dataset.group = 'Fruit';
	list.children[ 1 ].append( nameInput );

	nameInput.value = 'Veg';
	listeners.change( { target: nameInput } );

	assert.deepEqual( getGroups(), [ 'Veg', 'Fruit', 'Fruit', 'Nuts' ] );
	assert.equal( nameInput.value, 'Fruit' );
	assert.equal( nameInput.dataset.group, 'Fruit' );

	nameInput.value = 'Nuts';
	listeners.change( { target: nameInput } );

	assert.deepEqual( getGroups(), [ 'Veg', 'Fruit', 'Fruit', 'Nuts' ] );
	assert.deepEqual( spoken, [
		[ 'The group next to this one is already named Veg. Choose a different name.', 'assertive' ],
		[ 'The group next to this one is already named Nuts. Choose a different name.', 'assertive' ],
	] );
	delete globalThis.wp.a11y;
} );

test( 'renaming a group keeps its heading, so the focused name field stays in the page', () => {
	startRows( [ 'Veg', 'Fruit', 'Fruit' ] );
	// The first rename draws the headings.
	typeGroupName( list.children[ 1 ], 'Fruits', [] );
	const header = list.children[ 1 ].querySelector( ':scope > .frm-option-group-header' );
	const nameInput = header.querySelector( '.frm-option-group-name' );

	nameInput.value = 'Berries';
	listeners.change( { target: nameInput } );

	assert.deepEqual( getGroups(), [ 'Veg', 'Berries', 'Berries' ] );
	assert.equal( list.children[ 1 ].querySelector( ':scope > .frm-option-group-header' ), header );
	assert.equal( nameInput.parentElement, header );
	assert.equal( nameInput.dataset.group, 'Berries' );
} );

test( 'an empty group name keeps the saved name', () => {
	startRows( [ 'Veg', 'Fruit', 'Fruit' ] );
	const nameInput = new FakeElement( [ 'frm-option-group-name' ] );
	nameInput.dataset.group = 'Fruit';
	nameInput.value = '  ';
	list.children[ 1 ].append( nameInput );

	listeners.change( { target: nameInput } );

	assert.equal( nameInput.value, 'Fruit' );
	assert.deepEqual( getGroups(), [ 'Veg', 'Fruit', 'Fruit' ] );
} );

test( 'each group name field has its own label', () => {
	startRows( [ 'Veg', 'Fruit', 'Fruit' ] );
	// A rename draws the headings.
	typeGroupName( list.children[ 1 ], 'Fruits', [] );

	const labelOf = row => {
		const header = row.querySelector( ':scope > .frm-option-group-header' );
		return header.querySelector( '.frm-option-group-name' ).getAttribute( 'aria-label' );
	};
	assert.equal( labelOf( list.children[ 0 ] ), 'Group 1 name' );
	assert.equal( labelOf( list.children[ 1 ] ), 'Group 2 name' );
} );

test( 'turning groups off asks first, and cancelling keeps the group names', () => {
	startRows( [ 'Veg', 'Fruit' ] );
	confirmLinks.length = 0;

	uncheckGroups();

	assert.equal( confirmLinks.length, 1 );
	assert.equal( confirmLinks[ 0 ].getAttribute( 'data-optiongroupsoff' ), '5' );
	assert.ok( confirmLinks[ 0 ].getAttribute( 'data-frmverify' ) );
	// Nothing changes until the modal is confirmed, and closing it does nothing.
	assert.equal( checkbox.checked, true );
	assert.deepEqual( getGroups(), [ 'Veg', 'Fruit' ] );
} );

test( 'confirming the modal turns groups off', () => {
	startRows( [ 'Veg', 'Fruit' ] );
	confirmLinks.length = 0;
	uncheckGroups();

	// The confirm modal copies the link's data attributes to its button.
	const confirmButton = new FakeElement();
	confirmButton.id = 'frm-confirmed-click';
	confirmButton.setAttribute( 'data-optiongroupsoff', confirmLinks[ 0 ].getAttribute( 'data-optiongroupsoff' ) );
	let prevented = false;
	documentListeners.maybeTurnOffConfirmed( { target: confirmButton, preventDefault: () => {
		prevented = true;
	} } );

	assert.ok( prevented );
	assert.equal( checkbox.checked, false );
	assert.deepEqual( getGroups(), [ '', '' ] );
	assert.equal( confirmButton.getAttribute( 'data-optiongroupsoff' ), null );
} );

/**
 * @param {string}      key    The key that was pressed.
 * @param {FakeElement} target The focused element.
 * @return {Object} The event, with how often preventDefault ran.
 */
function pressKey( key, target ) {
	const event = {
		key,
		target,
		prevented: 0,
		preventDefault() {
			this.prevented++;
		},
	};
	listeners.keydown( event );
	return event;
}

test( 'Enter in a group name commits it with a change event and keeps the builder form from submitting', () => {
	startRows( [ 'Veg', 'Fruit', 'Fruit' ] );
	const nameInput = new FakeElement( [ 'frm-option-group-name' ] );
	nameInput.dataset.group = 'Fruit';
	nameInput.value = 'Berries';
	list.children[ 1 ].append( nameInput );
	const dispatched = [];
	nameInput.dispatchEvent = event => {
		dispatched.push( event );
		listeners.change( { target: nameInput } );
	};

	const event = pressKey( 'Enter', nameInput );

	assert.equal( event.prevented, 1 );
	assert.equal( dispatched.length, 1 );
	assert.equal( dispatched[ 0 ].type, 'change' );
	assert.equal( dispatched[ 0 ].bubbles, true );
	assert.deepEqual( getGroups(), [ 'Veg', 'Berries', 'Berries' ] );
} );

test( 'Space on the Add Group link clicks it instead of scrolling the page', () => {
	const addLink = new FakeElement( [ 'frm-option-groups-add' ] );
	let clicks = 0;
	addLink.click = () => clicks++;

	const event = pressKey( ' ', addLink );

	assert.equal( event.prevented, 1 );
	assert.equal( clicks, 1 );
} );

test( 'other keys on the Add Group link are left alone', () => {
	const addLink = new FakeElement( [ 'frm-option-groups-add' ] );
	let clicks = 0;
	addLink.click = () => clicks++;

	const event = pressKey( 'a', addLink );

	assert.equal( event.prevented, 0 );
	assert.equal( clicks, 0 );
} );
