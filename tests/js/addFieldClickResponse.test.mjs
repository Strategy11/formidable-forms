/* oxlint-disable import/no-nodejs-modules -- Tests run with the Node test runner. */
import assert from 'node:assert/strict';
import { createRequire } from 'node:module';
import { test } from 'node:test';

const require = createRequire( import.meta.url );

/**
 * A small stand-in for a jQuery collection, enough for handleAddFieldClickResponse.
 */
class FakeJQuery {
	constructor( elements = [] ) {
		this.elements = elements;
		this.replacedWith = null;
	}

	get( index ) {
		return this.elements[ index ];
	}

	add( other ) {
		return new FakeJQuery( this.elements.concat( other.elements ) );
	}

	each( callback ) {
		this.elements.forEach( element => callback.call( element ) );
		return this;
	}

	replaceWith( other ) {
		this.replacedWith = other;
		return this;
	}
}

// A jQuery call returns a FakeJQuery, so instanceof jQuery holds for collections, as in the browser.
globalThis.jQuery = function( elements ) {
	return new FakeJQuery( elements ? [ elements ].flat() : [] );
};
globalThis.jQuery.prototype = FakeJQuery.prototype;
globalThis.frmDom = {
	tag: () => ( {} ),
	// The response holds no field element, so the wrapped row is an empty collection.
	div: () => ( { children: [] } ),
};
globalThis.wp = {
	i18n: { __: text => text, sprintf: text => text },
	hooks: { applyFilters: ( name, value ) => value, doAction() {} },
};
globalThis.document = { getElementById: () => null, querySelector: () => null };

const createFieldActions = require( '../../js/src/admin/builder/fieldActions.js' );

/**
 * Builds the field actions with a form that has no submit button, so new rows are appended.
 *
 * @return {Object} The field actions and the rows appended to the form.
 */
function setUp() {
	const appended = [];
	const $newFields = {
		0: { querySelector: () => null },
		append: row => appended.push( row ),
	};
	const builder = {
		state: { formEditorContainer: { classList: { add() {} } } },
		dragDrop: { makeDroppable() {}, makeDraggable() {} },
	};
	return { actions: createFieldActions( { $newFields }, builder ), appended };
}

test( 'an older Pro slider call that passes the field type and form ID still adds the field', () => {
	const { actions, appended } = setUp();

	assert.doesNotThrow( () => actions.handleAddFieldClickResponse( '<li></li>', 'range', '12' ) );
	assert.equal( appended.length, 1 );
} );

test( 'a call with only the field HTML adds the field at the end of the form', () => {
	const { actions, appended } = setUp();

	actions.handleAddFieldClickResponse( '<li></li>' );
	assert.equal( appended.length, 1 );
} );

test( 'a reserved loading row still in the page is replaced by the field', () => {
	const { actions, appended } = setUp();
	const slot = jQuery( { isConnected: true } );

	actions.handleAddFieldClickResponse( '<li></li>', slot );
	assert.ok( slot.replacedWith instanceof jQuery );
	assert.equal( appended.length, 0 );
} );

test( 'a reserved loading row no longer in the page falls back to the end of the form', () => {
	const { actions, appended } = setUp();
	const slot = jQuery( { isConnected: false } );

	actions.handleAddFieldClickResponse( '<li></li>', slot );
	assert.equal( slot.replacedWith, null );
	assert.equal( appended.length, 1 );
} );
