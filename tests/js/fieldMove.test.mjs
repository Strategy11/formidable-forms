/* oxlint-disable import/no-nodejs-modules -- Tests run with the Node test runner. */
import assert from 'node:assert/strict';
import { test } from 'node:test';
import { require } from './adminHarness.mjs';

/**
 * A small element, enough for the parts of the builder that fieldMove.js walks.
 * Selectors cover what the module uses: tags, classes, IDs, [data-fid], :not(.class) and lists.
 */
class FakeElement {
	constructor( tagName, { id = '', classes = [], fid = '' } = {} ) {
		this.tagName = tagName.toUpperCase();
		this.id = id;
		this.classes = new Set( classes );
		this.dataset = fid ? { fid: String( fid ) } : {};
		this.children = [];
		this.parentElement = null;
		this.attributes = {};
		this.textContent = '';
		this.classList = {
			contains: name => this.classes.has( name ),
			add: ( ...names ) => names.forEach( name => this.classes.add( name ) ),
			remove: ( ...names ) => names.forEach( name => this.classes.delete( name ) ),
		};
	}

	get firstElementChild() {
		return this.children[ 0 ] || null;
	}

	get nextElementSibling() {
		return this.sibling( 1 );
	}

	get previousElementSibling() {
		return this.sibling( -1 );
	}

	sibling( offset ) {
		if ( ! this.parentElement ) {
			return null;
		}
		const siblings = this.parentElement.children;
		return siblings[ siblings.indexOf( this ) + offset ] || null;
	}

	append( ...children ) {
		children.forEach( child => this.insertBefore( child, null ) );
	}

	insertBefore( child, before ) {
		child.remove();
		child.parentElement = this;
		const index = before ? this.children.indexOf( before ) : -1;
		if ( index < 0 ) {
			this.children.push( child );
		} else {
			this.children.splice( index, 0, child );
		}
		return child;
	}

	remove() {
		if ( this.parentElement ) {
			this.parentElement.children.splice( this.parentElement.children.indexOf( this ), 1 );
			this.parentElement = null;
		}
	}

	contains( element ) {
		for ( let current = element; current; current = current.parentElement ) {
			if ( current === this ) {
				return true;
			}
		}
		return false;
	}

	matches( selector ) {
		return selector.split( ',' ).some( part => matchesSimple( this, part.trim() ) );
	}

	closest( selector ) {
		for ( let current = this; current; current = current.parentElement ) {
			if ( current.matches( selector ) ) {
				return current;
			}
		}
		return null;
	}

	querySelectorAll( selector ) {
		const found = [];
		const walk = element => element.children.forEach( child => {
			if ( child.matches( selector ) ) {
				found.push( child );
			}
			walk( child );
		} );
		walk( this );
		return found;
	}

	querySelector( selector ) {
		return this.querySelectorAll( selector )[ 0 ] || null;
	}

	setAttribute( name, value ) {
		this.attributes[ name ] = value;
	}

	scrollIntoView() {}

	focus() {
		focused = this;
	}
}

function matchesSimple( element, selector ) {
	const pattern = /^([a-z]*)((?:[#.][\w-]+|\[data-fid\]|:not\(\.[\w-]+\))*)$/;
	const parsed = selector.match( pattern );
	if ( ! parsed ) {
		// Selectors this fake doesn't know, such as :scope, match nothing.
		return false;
	}
	if ( parsed[ 1 ] && parsed[ 1 ].toUpperCase() !== element.tagName ) {
		return false;
	}
	const tokens = parsed[ 2 ].match( /[#.][\w-]+|\[data-fid\]|:not\(\.[\w-]+\)/g ) || [];
	return tokens.every( token => {
		if ( token.startsWith( '#' ) ) {
			return element.id === token.slice( 1 );
		}
		if ( token.startsWith( '.' ) ) {
			return element.classes.has( token.slice( 1 ) );
		}
		if ( '[data-fid]' === token ) {
			return Boolean( element.dataset.fid );
		}
		return ! element.classes.has( token.slice( 6, -1 ) );
	} );
}

let focused = null;
let fieldsList;
const body = new FakeElement( 'body' );

globalThis.document = {
	getElementById: id => ( 'frm-show-fields' === id ? fieldsList : fieldsList?.querySelector( `#${ id }` ) ) || null,
	querySelector: () => null,
	querySelectorAll: () => [],
	body,
};
globalThis.frmDom = {
	div: ( { id = '', className = '' } = {} ) => new FakeElement( 'div', { id, classes: className.split( ' ' ).filter( Boolean ) } ),
	tag: ( tagName, { className = '' } = {} ) => new FakeElement( tagName, { classes: className.split( ' ' ).filter( Boolean ) } ),
};
globalThis.jQuery = element => ( { 0: element } );

const createFieldMove = require( '../../js/src/admin/builder/fieldMove.js' );

function field( fid ) {
	return new FakeElement( 'li', { id: `frm_field_id_${ fid }`, classes: [ 'form-field', 'frm_field_box' ], fid } );
}

/**
 * Build a form from rows of field IDs, as the builder nests them: list > row > ul > field.
 *
 * @param {Array<Array<number>>} rows The field IDs in each row.
 * @return {Object} The fields by ID and the rows in order.
 */
function buildForm( rows ) {
	fieldsList = new FakeElement( 'ul', { id: 'frm-show-fields', classes: [ 'frm_sorting' ] } );
	const fields = {};
	const rowElements = rows.map( ids => {
		const row = new FakeElement( 'li', { classes: [ 'frm_field_box' ] } );
		const ul = new FakeElement( 'ul', { classes: [ 'frm_grid_container', 'frm_sorting' ] } );
		ids.forEach( id => {
			fields[ id ] = field( id );
			ul.append( fields[ id ] );
		} );
		row.append( ul );
		fieldsList.append( row );
		return row;
	} );
	return { fields, rows: rowElements };
}

/**
 * Create the module with a drop rule and a mover that does what the drop clean up does.
 *
 * @param {Function} allow Decides whether a drop is allowed.
 * @return {Object} The module and what it called.
 */
function setUp( allow = () => true ) {
	const calls = { allowDrop: [], moves: [] };
	const builder = {
		dragDrop: {
			allowDrop( moving, list, event, listIndex ) {
				calls.allowDrop.push( { moving, list, event, listIndex } );
				return allow( moving, list, listIndex );
			},
			moveFieldWithoutDragging( moving, placeholder ) {
				calls.moves.push( { moving, list: placeholder.parentElement, index: placeholder.parentElement.children.indexOf( placeholder ) } );
				placeholder.parentElement.insertBefore( moving, placeholder );
				placeholder.remove();
			},
		},
		fieldActions: {
			wrapFieldLiInPlace() {},
			closeOpenFieldDropdowns() {},
		},
	};
	const getFieldsInRow = $row => ( { get: () => $row[ 0 ].children.filter( child => child.classes.has( 'form-field' ) ) } );
	return { move: createFieldMove( { getFieldsInRow }, builder ), calls };
}

test( 'above and below place a new row before or after the target row in the same list', () => {
	const { fields, rows } = buildForm( [ [ 1 ], [ 2 ], [ 3 ] ] );
	const { move, calls } = setUp();

	assert.deepEqual( move.getDestination( fields[ 3 ], fields[ 1 ], 'above' ), { list: fieldsList, before: rows[ 0 ] } );
	assert.equal( calls.allowDrop[ 0 ].listIndex, 0 );
	assert.equal( calls.allowDrop[ 0 ].event, null, 'The drop rules run without a drag event.' );

	assert.deepEqual( move.getDestination( fields[ 1 ], fields[ 3 ], 'below' ), { list: fieldsList, before: null } );
	assert.equal( calls.allowDrop[ 1 ].listIndex, 3 );
} );

test( 'before and after place the field inside the target row', () => {
	const { fields } = buildForm( [ [ 1, 2 ], [ 3 ] ] );
	const { move, calls } = setUp();
	const targetRowList = fields[ 1 ].parentElement;

	assert.deepEqual( move.getDestination( fields[ 3 ], fields[ 1 ], 'before' ), { list: targetRowList, before: fields[ 1 ] } );
	assert.deepEqual( move.getDestination( fields[ 3 ], fields[ 2 ], 'after' ), { list: targetRowList, before: null } );
	assert.equal( calls.allowDrop[ 1 ].list, targetRowList );
	assert.equal( calls.allowDrop[ 1 ].listIndex, 2 );
} );

test( 'a whole row cannot go inside another row, and nothing moves next to itself', () => {
	const { fields, rows } = buildForm( [ [ 1, 2 ], [ 3 ] ] );
	const { move, calls } = setUp();

	assert.equal( move.getDestination( rows[ 0 ], fields[ 3 ], 'before' ), false );
	assert.equal( move.getDestination( fields[ 1 ], fields[ 1 ], 'below' ), false );
	assert.equal( move.getDestination( rows[ 0 ], fields[ 2 ], 'below' ), false, 'A row cannot move next to its own field.' );
	assert.equal( calls.allowDrop.length, 0, 'These never reach the drop rules.' );
} );

test( 'a place the drop rules refuse is not offered', () => {
	const { fields } = buildForm( [ [ 1 ], [ 2 ] ] );
	const { move } = setUp( () => false );

	assert.equal( move.getDestination( fields[ 1 ], fields[ 2 ], 'below' ), false );
} );

test( 'moving up takes a field out of a shared row into a row of its own above it', t => {
	t.mock.timers.enable( { apis: [ 'setTimeout' ] } );
	const { fields, rows } = buildForm( [ [ 1 ], [ 2, 3 ] ] );
	const { move, calls } = setUp();

	move.moveStep( fields[ 3 ], false, -1 );

	assert.equal( calls.moves.length, 1 );
	assert.equal( calls.moves[ 0 ].moving, fields[ 3 ] );
	assert.equal( calls.moves[ 0 ].list, fieldsList );
	assert.equal( calls.moves[ 0 ].index, fieldsList.children.indexOf( rows[ 1 ] ) - 1, 'The placeholder sat right above the old row.' );
} );

test( 'moving a field alone in its row up places it above the row before it', t => {
	t.mock.timers.enable( { apis: [ 'setTimeout' ] } );
	const { fields, rows } = buildForm( [ [ 1 ], [ 2 ] ] );
	const { move, calls } = setUp();

	move.moveStep( fields[ 2 ], false, -1 );

	assert.equal( calls.moves[ 0 ].moving, fields[ 2 ] );
	assert.equal( calls.moves[ 0 ].list, fieldsList );
	assert.equal( fieldsList.children.indexOf( fields[ 2 ] ), fieldsList.children.indexOf( rows[ 0 ] ) - 1 );
} );

test( 'moving a whole row down swaps it with the row below', t => {
	t.mock.timers.enable( { apis: [ 'setTimeout' ] } );
	const { fields, rows } = buildForm( [ [ 1, 2 ], [ 3 ] ] );
	const { move, calls } = setUp();

	move.moveStep( fields[ 1 ], true, 1 );

	assert.equal( calls.moves[ 0 ].moving, rows[ 0 ] );
	assert.deepEqual( fieldsList.children, [ rows[ 1 ], rows[ 0 ] ] );
} );

test( 'a field at the top does not move, and says why', t => {
	t.mock.timers.enable( { apis: [ 'setTimeout' ] } );
	const { fields } = buildForm( [ [ 1 ], [ 2 ] ] );
	const { move, calls } = setUp();

	move.moveStep( fields[ 1 ], false, -1 );
	t.mock.timers.tick( 200 );

	assert.equal( calls.moves.length, 0 );
	const status = body.children.find( child => 'frm-move-field-status' === child.id );
	assert.match( status.textContent, /Already at the top/ );
	assert.equal( status.attributes[ 'aria-live' ], 'polite' );
} );

test( 'a step the drop rules refuse does not move', t => {
	t.mock.timers.enable( { apis: [ 'setTimeout' ] } );
	const { fields } = buildForm( [ [ 1 ], [ 2 ] ] );
	const { move, calls } = setUp( () => false );

	move.moveStep( fields[ 1 ], false, 1 );
	t.mock.timers.tick( 200 );

	assert.equal( calls.moves.length, 0 );
	assert.equal( calls.allowDrop.length, 1 );
} );
