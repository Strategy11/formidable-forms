/* oxlint-disable import/no-nodejs-modules -- Tests run with the Node test runner. */
import assert from 'node:assert/strict';
import { test } from 'node:test';
import { toggleSelectDependencies, toggleSelectDependenciesIn } from '../../js/src/admin/selectDependencies.js';

/**
 * A stand-in for an element that only tracks the frm_hidden class.
 *
 * @param {boolean} hidden Whether it starts hidden.
 * @return {Object} The element.
 */
function element( hidden = true ) {
	return {
		hidden,
		classList: {
			toggle( name, force ) {
				assert.equal( name, 'frm_hidden' );
				this.owner.hidden = force;
			},
			owner: null
		}
	};
}

/**
 * A Format dropdown whose Custom option points at a Custom Format box.
 *
 * @param {string} selected The selected option's value.
 * @return {Object} The select.
 */
function formatSelect( selected ) {
	const options = [ 'none', 'custom' ].map( value => ( {
		value,
		dataset: value === 'custom' ? { dependency: '#custom-box' } : {}
	} ) );
	return {
		options,
		selectedIndex: options.findIndex( option => option.value === selected ),
		querySelectorAll: () => options.filter( option => option.dataset.dependency )
	};
}

const box = element();
box.classList.owner = box;
globalThis.document = { querySelector: selector => selector === '#custom-box' ? box : null };

test( 'shows the box when its option is selected', () => {
	box.hidden = true;
	toggleSelectDependencies( formatSelect( 'custom' ) );
	assert.equal( box.hidden, false );
} );

test( 'hides the box when another option is selected', () => {
	box.hidden = false;
	toggleSelectDependencies( formatSelect( 'none' ) );
	assert.equal( box.hidden, true );
} );

test( 'toggles every dependency select inside a container, such as a deferred settings panel', () => {
	box.hidden = true;
	const container = { querySelectorAll: selector => selector === 'select.frm_select_with_dependency' ? [ formatSelect( 'custom' ) ] : [] };
	toggleSelectDependenciesIn( container );
	assert.equal( box.hidden, false );
} );

test( 'ignores a dependency that is not a valid selector', () => {
	globalThis.document = { querySelector: () => {
		throw new SyntaxError( 'not a selector' );
	} };
	assert.doesNotThrow( () => toggleSelectDependencies( formatSelect( 'custom' ) ) );
	globalThis.document = { querySelector: selector => selector === '#custom-box' ? box : null };
} );

test( 'ignores a settings loaded call that has no panel', () => {
	assert.doesNotThrow( () => toggleSelectDependenciesIn( undefined ) );
	assert.doesNotThrow( () => toggleSelectDependenciesIn( null ) );
} );
