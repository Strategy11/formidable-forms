import assert from 'node:assert/strict';
import { createRequire } from 'node:module';
import { test } from 'node:test';

const require = createRequire( import.meta.url );

/**
 * A select option, as the browser builds it from the markup or from new Option().
 *
 * @param {string}      text  Option label.
 * @param {string}      value Option value.
 * @param {string|null} key   The data-key attribute, if any.
 * @return {Object} The option.
 */
function makeOption( text, value, key = null ) {
	return {
		textContent: text,
		value,
		dataset: null === key ? {} : { key },
		hasAttribute: name => 'data-key' === name && null !== key
	};
}

/**
 * A select element with its options and hidden state.
 *
 * @param {Object[]} options Options of the select.
 * @param {boolean}  hidden  Whether it starts hidden.
 * @return {Object} The select.
 */
function makeSelect( options, hidden ) {
	const classes = new Set( hidden ? [ 'frm_hidden' ] : [] );
	return {
		options,
		selectedIndex: 0,
		classList: {
			add: name => classes.add( name ),
			remove: name => classes.delete( name ),
			contains: name => classes.has( name )
		},
		append( fragment ) {
			options.push( ...fragment.children );
		}
	};
}

// The ID menu as mb_adv_info.php renders it, and the key menu with only its placeholder.
const idSelect = makeSelect(
	[
		makeOption( 'Select a Field', 'x' ),
		makeOption( 'Gamma <b>x</b>', '7', 'gamma' ),
		makeOption( 'Del\'ta', '8', 'delta' )
	],
	false
);
const keySelect = makeSelect( [ makeOption( 'Select a Field', 'x' ) ], true );
const idRadio = { checked: true };
const example = { innerHTML: '', setAttribute() {} };

const elements = {
	'frm-id-condition': idSelect,
	'frm-key-condition': keySelect,
	'frm-id-key-condition-id': idRadio,
	'frm-is-condition': { value: 'equals' },
	'frm-text-condition': { value: '' },
	'frm-insert-condition': example
};

globalThis.document = {
	getElementById: id => elements[ id ],
	createDocumentFragment: () => ( {
		children: [],
		append( ...nodes ) {
			this.children.push( ...nodes );
		}
	} )
};
globalThis.Option = function( text, value ) {
	return makeOption( text, value );
};

const { resetLogicBuilder } = require( '../../js/src/admin/shortcodes.js' )( {
	builderPage: null,
	frmAdminJs: { conditional_text: '' },
	triggerChange: () => {},
	triggerEvent: () => {}
} );

/**
 * Selects a mode the way the Use IDs / Use Keys radio does.
 *
 * @param {string} mode 'id' or 'key'.
 */
function switchTo( mode ) {
	idRadio.checked = 'id' === mode;
	resetLogicBuilder.call( { value: mode } );
}

test( 'builds the key menu from the ID menu on the first switch to keys', () => {
	assert.equal( keySelect.options.length, 1 );

	switchTo( 'key' );

	assert.deepEqual(
		keySelect.options.map( option => [ option.textContent, option.value ] ),
		[
			[ 'Select a Field', 'x' ],
			[ 'Gamma <b>x</b>', 'gamma' ],
			[ 'Del\'ta', 'delta' ]
		]
	);
	assert.ok( idSelect.classList.contains( 'frm_hidden' ) );
	assert.ok( ! keySelect.classList.contains( 'frm_hidden' ) );
} );

test( 'refreshes the example shortcode when the mode changes', () => {
	keySelect.selectedIndex = 1;
	idSelect.selectedIndex = 2;

	switchTo( 'id' );
	assert.equal( example.innerHTML, '[if 8 equals=""][/if 8]' );

	switchTo( 'key' );
	assert.equal( example.innerHTML, '[if gamma equals=""][/if gamma]' );
} );

test( 'does not add the key options again on later switches', () => {
	switchTo( 'id' );
	switchTo( 'key' );
	switchTo( 'key' );

	assert.equal( keySelect.options.length, 3 );
	assert.equal( keySelect.selectedIndex, 1 );
} );
