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
	const classes = new Set();
	return {
		name,
		text: 'string' === typeof child ? child : '',
		value: '',
		children: [],
		dataset: {},
		listeners: {},
		attributes: {},
		classList: {
			add: className => classes.add( className ),
			remove: className => classes.delete( className ),
			toggle: ( className, force ) => force ? classes.add( className ) : classes.delete( className ),
			contains: className => classes.has( className )
		},
		append( ...items ) {
			this.children.push( ...items );
		},
		replaceChildren( ...items ) {
			this.children = items;
		},
		addEventListener( type, callback ) {
			( this.listeners[ type ] ??= [] ).push( callback );
		},
		removeEventListener() {},
		dispatch( type ) {
			( this.listeners[ type ] ?? [] ).forEach( callback => callback( { currentTarget: this } ) );
		},
		setAttribute( attribute, value ) {
			this.attributes[ attribute ] = value;
		},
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
 * @return {Object} The heading text, the input placeholder, and handles to drive the modal.
 */
function openModal( checkedRows ) {
	const copyWrapper = fakeElement( 'div' );
	const modalWrapper = fakeElement( 'div' );
	modalWrapper.querySelector = () => copyWrapper;
	const confirmButton = fakeElement( 'a' );
	const elements = {
		frm_confirm_modal: modalWrapper,
		'frm-confirmed-click': confirmButton
	};
	const filters = {};
	const modalEvents = {};
	const timers = new Map();
	let nextTimer = 0;
	const context = {
		window: {
			frmAdminBuild: {
				applyZebraStriping() {},
				initModal: () => ( {
					dialog() {},
					one: ( type, callback ) => {
						modalEvents[ type ] = callback;
					}
				} )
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
		setTimeout: callback => {
			timers.set( ++nextTimer, callback );
			return nextTimer;
		},
		clearTimeout: id => timers.delete( id )
	};

	runInNewContext( source, context );

	const link = { dataset: { frmverify: '', frmverifyBtn: 'frm-button-red' }, getAttribute: () => '#delete-entries' };
	filters.frm_on_multiple_entries_delete( { link } );

	const [ heading, , input ] = copyWrapper.children;
	return {
		heading: heading.text,
		placeholder: input.placeholder,
		input,
		confirmButton,
		closeModal: () => modalEvents.dialogclose(),
		runTimers: () => {
			const pending = [ ...timers.values() ];
			timers.clear();
			pending.forEach( callback => callback() );
		}
	};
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

test( 'A pasted confirmation enables the delete button', () => {
	const { input, confirmButton, runTimers } = openModal( 3 );

	// A context-menu paste or a drop fires input, never keydown.
	input.value = 'DELETE ALL';
	input.dispatch( 'input' );
	runTimers();

	assert.equal( confirmButton.classList.contains( 'frm-btn-inactive' ), false );
	assert.equal( confirmButton.attributes.href, '#delete-entries' );
} );

test( 'Closing the modal cancels a pending confirmation check', () => {
	const { input, confirmButton, closeModal, runTimers } = openModal( 3 );

	input.value = 'DELETE ALL';
	input.dispatch( 'input' );
	closeModal();
	runTimers();

	assert.equal( confirmButton.classList.contains( 'dismiss' ), false );
	assert.equal( confirmButton.attributes.href, '#' );
} );
