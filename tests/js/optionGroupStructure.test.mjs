/* oxlint-disable import/no-nodejs-modules -- Tests run with the Node test runner. */
import assert from 'node:assert/strict';
import { test } from 'node:test';

// Provides the global wp.i18n, so it must be imported before the module that reads it.
import './wpI18nGlobal.mjs';
import { initOptionGroupLists, setupOptionGroups } from '../../js/src/admin/optionGroups.js';

/**
 * Checks one simple selector like "li", ".a:not(.b)" or 'input[name$="[label]"]'.
 *
 * @param {FakeElement} element  The element to check.
 * @param {string}      selector The simple selector.
 * @return {boolean} Whether the element matches.
 */
function matchesSimple( element, selector ) {
	const nots = [ ...selector.matchAll( /:not\(\.([\w-]+)\)/g ) ].map( match => match[ 1 ] );
	const base = selector.replace( /:not\([^)]*\)/g, '' );
	const tagName = base.match( /^[a-z]+/ )?.[ 0 ];
	const classes = [ ...base.matchAll( /\.([\w-]+)/g ) ].map( match => match[ 1 ] );
	const nameSuffix = base.match( /\[name\$="([^"]+)"\]/ )?.[ 1 ];
	const namePrefix = base.match( /\[name\^="([^"]+)"\]/ )?.[ 1 ];

	return ( ! tagName || tagName === element.tagName ) &&
		classes.every( name => element.classes.has( name ) ) &&
		nots.every( name => ! element.classes.has( name ) ) &&
		( undefined === nameSuffix || ( element.name ?? '' ).endsWith( nameSuffix ) ) &&
		( undefined === namePrefix || ( element.name ?? '' ).startsWith( namePrefix ) );
}

/**
 * A small stand-in for the DOM nodes the option group code touches.
 */
class FakeElement {
	constructor( tagName = 'div', classes = [] ) {
		this.tagName = tagName;
		this.nodeType = 1;
		this.classes = new Set( classes );
		this.children = [];
		this.parentElement = null;
		this.dataset = {};
		this.attributes = {};
		this.value = '';
		this.classList = {
			contains: name => this.classes.has( name ),
			add: name => this.classes.add( name ),
			remove: name => this.classes.delete( name ),
			toggle: ( name, force ) => {
				if ( force ) {
					this.classes.add( name );
				} else {
					this.classes.delete( name );
				}
			},
		};
	}

	set className( value ) {
		value.split( ' ' ).filter( Boolean ).forEach( name => this.classes.add( name ) );
	}

	detach() {
		if ( this.parentElement ) {
			const siblings = this.parentElement.children;
			siblings.splice( siblings.indexOf( this ), 1 );
			this.parentElement = null;
		}
	}

	insertAt( index, nodes ) {
		nodes.forEach( node => node.detach() );
		this.children.splice( index, 0, ...nodes );
		nodes.forEach( node => {
			node.parentElement = this;
		} );
	}

	append( ...nodes ) {
		nodes.forEach( node => node.detach() );
		this.insertAt( this.children.length, nodes );
	}

	prepend( ...nodes ) {
		nodes.forEach( node => node.detach() );
		this.insertAt( 0, nodes );
	}

	before( ...nodes ) {
		const parent = this.parentElement;
		nodes.forEach( node => node.detach() );
		parent.insertAt( parent.children.indexOf( this ), nodes );
	}

	after( ...nodes ) {
		const parent = this.parentElement;
		nodes.forEach( node => node.detach() );
		parent.insertAt( parent.children.indexOf( this ) + 1, nodes );
	}

	remove() {
		this.detach();
	}

	matches( selector ) {
		return selector.split( ',' ).some( part => matchesSimple( this, part.trim() ) );
	}

	closest( selector ) {
		let node = this;
		while ( node ) {
			if ( node.matches( selector ) ) {
				return node;
			}
			node = node.parentElement;
		}
		return null;
	}

	descendants() {
		return this.children.flatMap( child => [ child, ...child.descendants() ] );
	}

	querySelectorAll( selector ) {
		const parts = selector.split( ' > ' ).map( part => part.trim() );
		if ( ':scope' !== parts[ 0 ] ) {
			return this.descendants().filter( node => node.matches( selector ) );
		}

		let found = [ this ];
		parts.slice( 1 ).forEach( part => {
			found = found.flatMap( node => node.children.filter( child => child.matches( part ) ) );
		} );
		return found;
	}

	querySelector( selector ) {
		return this.querySelectorAll( selector )[ 0 ] ?? null;
	}

	setAttribute( name, value ) {
		this.attributes[ name ] = value;
	}

	dispatchEvent() {}

	focus() {
		focused = this;
	}

	select() {}
}

let focused = null;
let currentList;
let observerCallback;
const listeners = {};
const builder = {
	addEventListener: ( type, listener ) => {
		listeners[ type ] = listener;
	},
};
const controls = {
	'frm-option-groups-enable-5': { checked: true },
	'frm-option-groups-add-5': { parentElement: { hidden: false } },
};

globalThis.window = globalThis;
globalThis.document = {
	addEventListener: () => {},
	getElementById: id => {
		if ( 'frm_builder_page' === id ) {
			return builder;
		}
		return 'frm_field_5_opts' === id ? currentList : controls[ id ];
	},
};
globalThis.MutationObserver = class {
	constructor( callback ) {
		observerCallback = callback;
	}

	observe() {}

	takeRecords() {
		return [];
	}
};
globalThis.frmDom = {
	tag: ( tagName, { className = '', child, children = [] } = {} ) => {
		const element = new FakeElement( tagName );
		element.className = className;
		element.append( ...[ child, ...children ].filter( item => item instanceof FakeElement ) );
		return element;
	},
	div: options => globalThis.frmDom.tag( 'div', options ),
	svg: () => new FakeElement( 'svg' ),
	setAttributes: ( element, attributes ) => Object.assign( element.attributes, attributes ),
};
globalThis.frmAdminBuild = { adjustConditionalLogicOptionOrders: () => {} };

setupOptionGroups();

/**
 * @param {string} group The row's group.
 * @param {string} label The row's label.
 * @return {FakeElement} An option row like the builder's, with the "+" button adding a "New Option" row after it.
 */
function makeRow( group, label = '' ) {
	const row = new FakeElement( 'li', [ 'frm_single_option' ] );
	const groupInput = new FakeElement( 'input', [ 'frm-option-group-input' ] );
	groupInput.value = group;
	const labelInput = new FakeElement( 'input' );
	labelInput.name = 'field_options[options_5][1][label]';
	labelInput.value = label;
	const valueInput = new FakeElement( 'input' );
	valueInput.name = 'field_options[options_5][1][value]';
	valueInput.value = label;
	const defaultInput = new FakeElement( 'input' );
	defaultInput.name = 'default_value_5';
	defaultInput.value = label;
	const add = new FakeElement( 'a', [ 'frm_add_opt' ] );
	add.click = () => {
		const added = makeRow( '', 'New Option' );
		row.after( added );
		observerCallback( [ { addedNodes: [ added ] } ] );
	};
	row.append( groupInput, labelInput, valueInput, defaultInput, add );
	return row;
}

/**
 * @param {Array<Array<string>>} rows Each row's group and label.
 * @return {FakeElement} A fresh, initialized option list.
 */
function setUpList( rows ) {
	const list = new FakeElement( 'ul', [ 'frm_sortable_field_opts' ] );
	list.id = 'frm_field_5_opts';
	list.append( ...rows.map( ( [ group, label ] ) => makeRow( group, label ) ) );
	const container = new FakeElement();
	container.append( list );
	initOptionGroupLists( container );
	currentList = list;
	return list;
}

/**
 * @param {FakeElement} list The option list.
 * @return {Array<Array<string>>} Each row's group and label.
 */
function getOptions( list ) {
	return list.children.map( row => [
		row.querySelector( '.frm-option-group-input' ).value,
		row.querySelector( 'input[name$="[label]"]' ).value,
	] );
}

/**
 * @param {FakeElement} row An option row.
 * @return {FakeElement|null} The group heading the row holds.
 */
function getHeader( row ) {
	return row.querySelector( ':scope > .frm-option-group-header' );
}

test( 'a group heading comes before the options it heads, so keyboard focus reaches it first', () => {
	const list = setUpList( [ [ 'Fruit', 'Apple' ], [ 'Fruit', 'Pear' ], [ 'Veg', 'Leek' ] ] );

	list.children.forEach( row => {
		const header = getHeader( row );
		if ( header ) {
			assert.equal( row.children[ 0 ], header );
		}
	} );
	const hasHeader = list.children.map( row => null !== getHeader( row ) );
	assert.deepEqual( hasHeader, [ true, false, true ] );
} );

test( 'each Add Group starts its group with a placeholder option no other option uses', () => {
	const list = setUpList( [ [ 'Fruit', 'Apple' ] ] );
	const addLink = new FakeElement( 'a', [ 'frm-option-groups-add' ] );
	addLink.id = 'frm-option-groups-add-5';
	const click = target => listeners.click( { target, preventDefault() {} } );

	click( addLink );
	click( addLink );

	assert.deepEqual( getOptions( list ), [
		[ 'Fruit', 'Apple' ],
		[ 'Group 2', 'New Option' ],
		[ 'Group 3', 'New Option 2' ],
	] );
	assert.equal( list.children[ 2 ].querySelector( 'input[name$="[value]"]' ).value, 'New Option 2' );
	assert.equal( list.children[ 2 ].querySelector( 'input[name^="default_value_"]' ).value, 'New Option 2', 'The default value radio submits the numbered value too.' );
} );

test( 'removing the first group moves its options into the group below, above its options', () => {
	const list = setUpList( [ [ 'Fruit', 'Apple' ], [ 'Fruit', 'Pear' ], [ 'Veg', 'Leek' ], [ 'Nuts', 'Pecan' ] ] );
	const removeButton = list.children[ 0 ].querySelector( '.frm-option-group-remove' );

	listeners.click( { target: removeButton } );

	assert.deepEqual( getOptions( list ), [
		[ 'Veg', 'Apple' ],
		[ 'Veg', 'Pear' ],
		[ 'Veg', 'Leek' ],
		[ 'Nuts', 'Pecan' ],
	] );
	// The merged group's heading moved to its new first row, and focus followed it.
	const nameInput = getHeader( list.children[ 0 ] ).querySelector( '.frm-option-group-name' );
	assert.equal( nameInput.value, 'Veg' );
	assert.equal( focused, nameInput );
	assert.equal( getHeader( list.children[ 2 ] ), null );
} );

test( 'the only group cannot be removed', () => {
	const list = setUpList( [ [ 'Fruit', 'Apple' ], [ 'Fruit', 'Pear' ] ] );

	listeners.click( { target: list.children[ 0 ].querySelector( '.frm-option-group-remove' ) } );

	assert.deepEqual( getOptions( list ), [ [ 'Fruit', 'Apple' ], [ 'Fruit', 'Pear' ] ] );
} );

test( 'an option added with a row "+" button joins that row\'s group', () => {
	const list = setUpList( [ [ 'Fruit', 'Apple' ], [ 'Veg', 'Leek' ] ] );

	list.children[ 0 ].querySelector( '.frm_add_opt' ).click();

	assert.deepEqual( getOptions( list ), [ [ 'Fruit', 'Apple' ], [ 'Fruit', 'New Option' ], [ 'Veg', 'Leek' ] ] );
} );

test( 'an option dragged between two options of one group takes their group', () => {
	const list = setUpList( [ [ 'Fruit', 'Apple' ], [ 'Fruit', 'Pear' ], [ 'Veg', 'Leek' ] ] );
	const leek = list.children.at( -1 );

	list.children[ 0 ].after( leek );
	observerCallback( [ { addedNodes: [ leek ] } ] );

	assert.deepEqual( getOptions( list ), [ [ 'Fruit', 'Apple' ], [ 'Fruit', 'Leek' ], [ 'Fruit', 'Pear' ] ] );
} );

test( 'an option dragged to the edge of its own group keeps its group', () => {
	const list = setUpList( [ [ 'Fruit', 'Apple' ], [ 'Veg', 'Leek' ], [ 'Veg', 'Kale' ] ] );
	const kale = list.children.at( -1 );

	list.children[ 1 ].before( kale );
	observerCallback( [ { addedNodes: [ kale ] } ] );

	assert.deepEqual( getOptions( list ), [ [ 'Fruit', 'Apple' ], [ 'Veg', 'Kale' ], [ 'Veg', 'Leek' ] ] );
} );
