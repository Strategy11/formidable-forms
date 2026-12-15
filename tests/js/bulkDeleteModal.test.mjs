/* oxlint-disable import/no-nodejs-modules -- Tests run with the Node test runner. */
/* eslint-disable sonarjs/code-eval -- The test runs the checked-in admin script in a fixture context. */
import assert from 'node:assert/strict';
import { readFileSync } from 'node:fs';
import { test } from 'node:test';
import { runInNewContext } from 'node:vm';

const source = readFileSync( new URL( '../../js/admin/entries.js', import.meta.url ), 'utf8' );

/**
 * A fake element that keeps what the modal puts in it.
 *
 * @param {string} name  The tag name.
 * @param {*}      child The text or options passed to frmDom.tag().
 * @return {Object} The fake element.
 */
function fakeElement( name, child ) {
	return {
		name,
		text: 'string' === typeof child ? child : '',
		children: [],
		dataset: {},
		classList: { add() {}, remove() {}, toggle() {}, contains: () => false },
		append( ...items ) {
			this.children.push( ...items );
		},
		replaceChildren( ...items ) {
			this.children = items;
		},
		addEventListener() {},
		removeEventListener() {},
		setAttribute() {},
		querySelector() {
			return null;
		},
		querySelectorAll: () => []
	};
}

/**
 * Open the bulk delete modal and return its heading and confirmation placeholder.
 *
 * @param {number} checkedRows The number of ticked rows.
 * @return {Object} The heading text and the input placeholder.
 */
function openModal( checkedRows ) {
	const copyWrapper = fakeElement( 'div' );
	const modalWrapper = fakeElement( 'div' );
	modalWrapper.querySelector = () => copyWrapper;
	const elements = {
		frm_confirm_modal: modalWrapper,
		'frm-confirmed-click': fakeElement( 'a' )
	};
	const filters = {};
	const context = {
		window: {
			frmAdminBuild: {
				applyZebraStriping() {},
				initModal: () => ( { dialog() {}, one() {} } )
			}
		},
		frmBulkDeleteEntries: { selectAll: false },
		frmDom: {
			util: { onClickPreventDefault() {} },
			tag: fakeElement,
			div: () => fakeElement( 'div' )
		},
		document: {
			body: { classList: { contains: () => false } },
			getElementById: id => elements[ id ] ?? null,
			querySelectorAll: () => Array.from( { length: checkedRows } ),
			createDocumentFragment: () => fakeElement( 'fragment' )
		},
		wp: {
			domReady: callback => callback(),
			hooks: {
				addFilter: ( hook, namespace, callback ) => {
					filters[ hook ] = callback;
				},
				applyFilters: ( hook, value ) => value
			},
			i18n: {
				__: text => text,
				_n: ( single, plural, number ) => 1 === number ? single : plural,
				sprintf: ( template, value ) => template.replace( /%d/, () => String( value ) )
			}
		},
		setTimeout,
		clearTimeout
	};

	runInNewContext( source, context );

	const link = { dataset: { frmverify: '', frmverifyBtn: 'frm-button-red' }, getAttribute: () => '#' };
	filters.frm_on_multiple_entries_delete( { link } );

	const [ heading, , input ] = copyWrapper.children;
	return { heading: heading.text, placeholder: input.placeholder };
}

test( 'Ticked rows get a heading with their count, not "all"', () => {
	assert.equal( openModal( 3 ).heading, 'Delete 3 entries?' );
} );

test( 'One ticked row asks about the entry', () => {
	assert.equal( openModal( 1 ).heading, 'Delete the entry?' );
} );

test( 'The placeholder names the typed confirmation the modal checks for', () => {
	const { placeholder } = openModal( 3 );

	assert.equal( placeholder, 'Type in "DELETE ALL" to confirm' );
	assert.match( source, /'delete all' === confirmationInput\.value\.toLowerCase\(\)\.trim\(\)/ );
} );
