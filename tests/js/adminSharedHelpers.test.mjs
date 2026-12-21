import assert from 'node:assert/strict';
import { test } from 'node:test';
import { require } from './adminHarness.mjs';

/*
 * Unit tests for the helpers moved out of admin.js into js/src/admin/shared/. They pin the
 * behavior that is easiest to lose in a move: handlers that read the element from `this`,
 * conditions that were merged, and row and form serialization rules.
 */

/**
 * A small element stand-in with classes, attributes, children and a parent.
 *
 * @param {Object} props Initial properties: tagName, id, className, type, checked, value, attrs.
 * @return {Object} The element.
 */
function el( props = {} ) {
	const classes = new Set( ( props.className || '' ).split( ' ' ).filter( Boolean ) );
	const attrs = { ...props.attrs };
	const element = {
		nodeName: ( props.tagName || 'div' ).toUpperCase(),
		tagName: ( props.tagName || 'div' ).toUpperCase(),
		id: props.id || '',
		type: props.type || '',
		checked: Boolean( props.checked ),
		value: props.value ?? '',
		name: props.name || '',
		children: [],
		parentElement: null,
		parentNode: null,
		style: {},
		dataset: { ...props.dataset },
		textContent: '',
		classList: {
			add: ( ...names ) => names.forEach( name => classes.add( name ) ),
			remove: ( ...names ) => names.forEach( name => classes.delete( name ) ),
			contains: name => classes.has( name ),
			toggle( name, force ) {
				const on = force === undefined ? ! classes.has( name ) : Boolean( force );
				if ( on ) {
					classes.add( name );
				} else {
					classes.delete( name );
				}
				return on;
			},
			[ Symbol.iterator ]: () => classes[ Symbol.iterator ](),
		},
		getAttribute: name => name in attrs ? attrs[ name ] : null,
		setAttribute( name, value ) {
			attrs[ name ] = String( value );
		},
		removeAttribute( name ) {
			delete attrs[ name ];
		},
		hasAttribute: name => name in attrs,
		append( ...nodes ) {
			nodes.forEach( node => {
				node.parentElement = element;
				node.parentNode = element;
				element.children.push( node );
			} );
		},
		remove() {
			const siblings = element.parentElement?.children;
			if ( siblings ) {
				siblings.splice( siblings.indexOf( element ), 1 );
			}
		},
		get lastElementChild() {
			return element.children[ element.children.length - 1 ] ?? null;
		},
		closest: () => null,
		querySelectorAll: () => [],
		querySelector: () => null,
		attrs,
	};
	return element;
}

/**
 * A jQuery stand-in that records each call as [ selector, method, ...args ].
 *
 * @return {Object} The stand-in, with its calls on .calls.
 */
function recordingJQuery() {
	const calls = [];
	const $ = subject => {
		const wrapped = new Proxy( {}, {
			get: ( target, method ) => {
				if ( 'subject' === method ) {
					return subject;
				}
				return ( ...args ) => {
					calls.push( [ subject, method, ...args ] );
					return wrapped;
				};
			},
		} );
		return wrapped;
	};
	$.calls = calls;
	return $;
}

test( 'getNewRowId uses one more than the highest number and skips ids without one', () => {
	const { getNewRowId } = require( '../../js/src/admin/shared/logicRows' );
	const rows = [ el( { id: 'frm_logic_5_3' } ), el( { id: 'frm_logic_5_10' } ), el( { id: 'frm_logic_5_x' } ), el( { id: 'frm_logic_5_2' } ) ];

	assert.equal( getNewRowId( rows, 'frm_logic_5_' ), 11 );
	assert.equal( getNewRowId( [], 'frm_logic_5_' ), 0 );
	assert.equal( getNewRowId( [], 'frm_logic_5_', 4 ), 4 );
	assert.equal( getNewRowId( [ el( { id: 'frm_logic_5_x' } ) ], 'frm_logic_5_', 1 ), 1 );
} );

test( 'getAppendedLogicRow returns the last child only when it is a logic row', () => {
	const { getAppendedLogicRow } = require( '../../js/src/admin/shared/logicRows' );
	const container = el();
	assert.equal( getAppendedLogicRow( container ), null );

	const row = el( { className: 'frm_logic_row' } );
	container.append( el( { className: 'frm_logic_row' } ), row );
	assert.equal( getAppendedLogicRow( container ), row );

	container.append( el( { className: 'frm_logic_group' } ) );
	assert.equal( getAppendedLogicRow( container ), null );
} );

test( 'triggerLogicRowEvent sends the row, container, trigger, type and id', () => {
	const { triggerLogicRowEvent } = require( '../../js/src/admin/shared/logicRows' );
	const dispatched = [];
	globalThis.document.dispatchEvent = event => dispatched.push( event );

	const container = el( { id: 'frm_logic_row_42' } );
	container.closest = selector => '.frm_form_action_settings' === selector ? el() : null;
	const row = el();

	triggerLogicRowEvent( 'frm_logic_row_added', row, container );

	assert.equal( dispatched.length, 1 );
	const [ event ] = dispatched;
	assert.equal( event.type, 'frm_logic_row_added' );
	assert.equal( event.frmData, event.detail );
	assert.deepEqual( { ...event.frmData }, { row, container, trigger: null, type: 'action', id: '42' } );

	container.closest = () => null;
	triggerLogicRowEvent( 'frm_logic_row_removed', row, container, row );
	assert.equal( dispatched[ 1 ].frmData.type, 'field' );
	assert.equal( dispatched[ 1 ].frmData.trigger, row );
} );

test( 'triggerEvent dispatches a cancelable event that does not bubble', () => {
	const { triggerEvent } = require( '../../js/src/admin/shared/events' );
	let received;
	triggerEvent( { dispatchEvent: event => ( received = event ) }, 'change' );

	assert.equal( received.type, 'change' );
	assert.equal( received.bubbles, false );
	assert.equal( received.cancelable, true );
} );

test( 'triggerSubmit clicks a hidden submit button and removes it', () => {
	const { triggerSubmit } = require( '../../js/src/admin/shared/events' );
	const form = el( { tagName: 'form' } );
	let clicked;
	form.ownerDocument = {
		createElement: tag => {
			const button = el( { tagName: tag } );
			button.click = () => ( clicked = { button, inForm: form.children.includes( button ) } );
			return button;
		},
	};

	triggerSubmit( form );

	assert.equal( clicked.button.type, 'submit' );
	assert.equal( clicked.button.style.display, 'none' );
	assert.equal( clicked.inForm, true );
	assert.equal( form.children.length, 0 );
} );

test( 'formToData nests bracket names, repeats names into arrays and skips unchecked boxes', () => {
	const { formToData } = require( '../../js/src/admin/shared/ajax' );
	const form = {
		elements: [
			el( { name: 'template_name', value: 'Contact' } ),
			el( { name: 'opts[color]', value: 'red' } ),
			el( { name: 'opts[size]', value: 'large' } ),
			el( { name: 'tag', value: 'a' } ),
			el( { name: 'tag', value: 'b' } ),
			el( { name: 'tag', value: 'c' } ),
			el( { name: 'agree', type: 'checkbox', value: '1', checked: false } ),
			el( { name: 'pick', type: 'radio', value: 'x', checked: false } ),
			el( { name: 'pick', type: 'radio', value: 'y', checked: true } ),
		],
	};

	assert.deepEqual( formToData( form ), {
		template_name: 'Contact',
		opts: { color: 'red', size: 'large' },
		tag: [ 'a', 'b', 'c' ],
		pick: 'y',
	} );
} );

test( 'hideShowItem swaps hide and show for an unchecked checkbox', () => {
	const { hideShowItem } = require( '../../js/src/admin/shared/toggles' );
	const $ = recordingJQuery();
	globalThis.jQuery = $;

	const checkbox = el( { tagName: 'input', type: 'checkbox', checked: false, attrs: { 'data-frmhide': '.a' } } );
	checkbox.parentNode = el();
	let prevented = false;

	const result = hideShowItem.call( checkbox, { preventDefault: () => ( prevented = true ) } );

	assert.equal( result, undefined, 'Inputs keep bubbling to delegated listeners.' );
	assert.equal( prevented, true );
	assert.deepEqual( $.calls, [ [ '.a', 'removeClass', 'frm_hidden' ] ] );

	$.calls.length = 0;
	checkbox.checked = true;
	checkbox.setAttribute( 'data-toggleclass', 'frm_off' );
	hideShowItem.call( checkbox, { preventDefault() {} } );
	assert.deepEqual( $.calls, [ [ '.a', 'addClass', 'frm_off' ] ] );
} );

test( 'hideShowItem marks the clicked link current and unchecks the listed inputs', () => {
	const { hideShowItem } = require( '../../js/src/admin/shared/toggles' );
	globalThis.jQuery = recordingJQuery();

	const oldCurrent = el( { className: 'current' } );
	const link = el( { tagName: 'a', attrs: { 'data-frmshow': '.b', 'data-frmuncheck': '#one,#two' } } );
	link.parentNode = { querySelectorAll: () => [ oldCurrent ] };
	const one = el( { checked: true } );
	const two = el( { checked: true } );
	const previousQuery = globalThis.document.querySelector;
	globalThis.document.querySelector = selector => ( { '#one': one, '#two': two }[ selector ] ?? null );

	hideShowItem.call( link, { preventDefault() {} } );
	globalThis.document.querySelector = previousQuery;

	assert.equal( oldCurrent.classList.contains( 'current' ), false );
	assert.equal( link.classList.contains( 'current' ), true );
	assert.equal( one.checked, false );
	assert.equal( two.checked, false );
} );

test( 'toggleItem swaps the link text with data-toggletext', () => {
	const { toggleItem } = require( '../../js/src/admin/shared/toggles' );
	const $ = recordingJQuery();
	globalThis.jQuery = $;

	const link = el( { tagName: 'a', attrs: { 'data-frmtoggle': '.more', 'data-toggletext': 'Show less' } } );
	link.innerHTML = 'Show more';

	assert.equal( toggleItem.call( link, { preventDefault() {} } ), false );
	assert.equal( link.textContent, 'Show less' );
	assert.equal( link.getAttribute( 'data-toggletext' ), 'Show more' );
	assert.deepEqual( $.calls, [ [ '.more', 'toggle' ] ] );
} );

/**
 * A radio-backed tab label.
 *
 * @param {boolean} checked Whether its radio is checked.
 * @param {boolean} hidden  Whether the tab is hidden.
 * @return {Object} The label.
 */
function tab( checked, hidden = false ) {
	const label = el( { tagName: 'label', className: hidden ? 'frm_hidden' : '' } );
	label.control = { checked };
	label.closest = () => label;
	label.focus = () => ( label.focused = true );
	label.click = () => ( label.clicked = true );
	return label;
}

test( 'syncTablistState puts the Tab stop on the checked tab, or the first visible one', () => {
	const { syncTablistState } = require( '../../js/src/admin/shared/tabs' );
	const tabs = [ tab( false, true ), tab( false ), tab( true ) ];
	const tablist = { querySelectorAll: () => tabs };

	syncTablistState( tablist );
	assert.deepEqual( tabs.map( label => label.getAttribute( 'tabindex' ) ), [ '-1', '-1', '0' ] );
	assert.deepEqual( tabs.map( label => label.getAttribute( 'aria-selected' ) ), [ 'false', 'false', 'true' ] );

	tabs[ 2 ].classList.add( 'frm_hidden' );
	syncTablistState( tablist );
	assert.deepEqual( tabs.map( label => label.getAttribute( 'tabindex' ) ), [ '-1', '0', '-1' ] );
} );

test( 'initTablistKeyboard wraps arrows, jumps with Home and End, and ignores other keys', () => {
	const { initTablistKeyboard } = require( '../../js/src/admin/shared/tabs' );
	const tabs = [ tab( true ), tab( false ), tab( false ) ];
	let handler;
	initTablistKeyboard( { querySelectorAll: () => tabs, addEventListener: ( type, callback ) => ( handler = callback ) } );

	const press = ( key, from ) => {
		tabs.forEach( label => {
			label.focused = false;
			label.clicked = false;
		} );
		let prevented = false;
		handler( { key, target: tabs[ from ], preventDefault: () => ( prevented = true ) } );
		return { target: tabs.findIndex( label => label.focused && label.clicked ), prevented };
	};

	assert.deepEqual( press( 'ArrowLeft', 0 ), { target: 2, prevented: true } );
	assert.deepEqual( press( 'ArrowRight', 2 ), { target: 0, prevented: true } );
	assert.deepEqual( press( 'End', 0 ), { target: 2, prevented: true } );
	assert.deepEqual( press( 'Home', 2 ), { target: 0, prevented: true } );
	assert.deepEqual( press( ' ', 1 ), { target: 1, prevented: true } );
	assert.deepEqual( press( 'a', 1 ), { target: -1, prevented: false } );
} );

test( 'add-on buttons pass the clicked button and their own action', () => {
	const addonStatePath = require.resolve( '../../js/src/admin/addon-state.js' );
	const received = [];
	require.cache[ addonStatePath ] = { id: addonStatePath, filename: addonStatePath, loaded: true, exports: { toggleAddonState: ( ...args ) => received.push( args ) } };
	const { addonClickHandler } = require( '../../js/src/admin/shared/addons' );

	const button = el( { tagName: 'button' } );
	let prevented = false;
	addonClickHandler( 'frm_install_addon' ).call( button, { preventDefault: () => ( prevented = true ) } );

	assert.equal( prevented, true );
	assert.deepEqual( received, [ [ button, 'frm_install_addon' ] ] );
	delete require.cache[ addonStatePath ];
} );

test( 'choosing Everyone clears the specific roles, using the select from this', () => {
	const { adjustVisibilityValuesForEveryoneValues } = require( '../../js/src/admin/shared/multiselect' );
	const $ = recordingJQuery();
	globalThis.jQuery = $;
	const select = el( { tagName: 'select' } );

	adjustVisibilityValuesForEveryoneValues.call( select, null, el( { attrs: { value: '' } } ) );

	assert.deepEqual( $.calls[ 0 ], [ select, 'val', '' ] );
} );

test( 'getChoiceNewValueAndLabel reads the pair from a changed label or a changed saved value', () => {
	const { getChoiceNewValueAndLabel } = require( '../../js/src/admin/shared/fields' );
	const keyInput = el( { value: 'saved-value' } );
	const labelInput = el( { value: 'Label' } );
	const container = el( { className: 'frm_single_option' } );
	container.querySelector = selector => '.frm_option_key input[type="text"]' === selector ? keyInput : labelInput;

	labelInput.parentElement = container;
	labelInput.closest = () => container;
	assert.deepEqual( getChoiceNewValueAndLabel( labelInput ), { newValue: 'saved-value', newLabel: 'Label' } );

	keyInput.parentElement = el( { className: 'frm_option_key' } );
	keyInput.closest = () => container;
	assert.deepEqual( getChoiceNewValueAndLabel( keyInput ), { newValue: 'saved-value', newLabel: 'Label' } );
} );

/**
 * Build the field selection helpers against a fake builder.
 *
 * @return {Object} The helpers, the builder form and the jQuery calls.
 */
function fieldSelection() {
	const { createFieldSelection } = require( '../../js/src/admin/shared/fieldSelection' );
	const $ = recordingJQuery();
	globalThis.jQuery = $;
	const builderForm = el( { tagName: 'form' } );
	builderForm.insertBefore = ( fragment, marker ) => builderForm.inserted.push( { nodes: [ ...fragment.children ], marker } );
	builderForm.inserted = [];
	const fieldsContainer = el( { id: 'frm-show-fields' } );
	const helpers = createFieldSelection( { adminState: {}, builderForm, builderPage: el(), builderScreen: null, fieldsContainer } );
	return { ...helpers, builderForm, $ };
}

test( 'unselectFieldGroups keeps the selection for clicks on the builder and the merge and layout buttons', () => {
	const { unselectFieldGroups, $ } = fieldSelection();
	const clickOn = target => ( { originalEvent: { target } } );
	const keepOn = [
		Object.assign( el(), { closest: selector => '#frm-show-fields' === selector ? el() : null } ),
		Object.assign( el( { className: 'frm-merge-fields-into-row' } ), { closest( selector ) {
			return '.frm-merge-fields-into-row' === selector ? this : null;
		} } ),
		Object.assign( el(), { closest: selector => '.frm-merge-fields-into-row' === selector ? el() : null } ),
		el( { className: 'frm-custom-field-group-layout' } ),
		el( { className: 'frm-cancel-custom-field-group-layout' } ),
	];

	keepOn.forEach( target => unselectFieldGroups( clickOn( target ) ) );
	assert.equal( $.calls.length, 0 );

	unselectFieldGroups( clickOn( el() ) );
	assert.ok( $.calls.some( ( [ , method, , handler ] ) => 'off' === method && handler === unselectFieldGroups ) );
} );

test( 'moveFieldSettings moves one panel at once, or batches panels when used as a constructor', () => {
	const { moveFieldSettings, builderForm } = fieldSelection();
	const marker = el( { id: 'frm-end-form-marker' } );
	globalThis.document.getElementById = id => 'frm-end-form-marker' === id ? marker : null;
	globalThis.document.createDocumentFragment = () => el();

	const panel = field => {
		const settings = el();
		settings.parentElement = el( { className: field } );
		return settings;
	};

	assert.equal( moveFieldSettings( null ), undefined );
	assert.equal( builderForm.inserted.length, 0 );

	const one = panel( 'frm_field_box' );
	moveFieldSettings( one );
	assert.deepEqual( builderForm.inserted.at( -1 ), { nodes: [ one ], marker } );

	const batch = new moveFieldSettings();
	const two = panel( 'divider_section_only' );
	const three = panel( 'frm_field_box' );
	batch.append( two );
	batch.append( panel( 'somewhere_else' ) );
	batch.append( null );
	batch.append( three );
	batch.moveFields();
	assert.deepEqual( builderForm.inserted.at( -1 ), { nodes: [ two, three ], marker } );
	globalThis.document.getElementById = () => null;
} );

test( 'getFieldIdsToDelete adds section children, runs the filter and removes duplicates', () => {
	const { getFieldIdsToDelete } = require( '../../js/src/admin/shared/fieldDeletion' );
	const section = el( { className: 'edit_field_type_divider' } );
	section.querySelectorAll = () => [ el( { dataset: { fid: '7' } } ), el( { dataset: { fid: '8' } } ) ];
	globalThis.document.getElementById = id => 'frm_field_id_5' === id ? section : null;
	const previousFilters = globalThis.wp.hooks.applyFilters;
	globalThis.wp.hooks.applyFilters = ( name, ids ) => 'frm_delete_field_ids' === name ? [ ...ids, '8', '9' ] : ids;

	assert.deepEqual( getFieldIdsToDelete( [ '5', '6' ] ), [ '5', '6', '7', '8', '9' ] );

	globalThis.wp.hooks.applyFilters = previousFilters;
	globalThis.document.getElementById = () => null;
} );

test( 'renumberPageBreaks numbers pages and flags only the second page as the first real page', () => {
	const { renumberPageBreaks } = require( '../../js/src/admin/shared/fieldDeletion' );
	const fakePage = el();
	const pages = [ 0, 1, 2 ].map( () => {
		const container = el( { className: 'frm-first-page' } );
		const page = el();
		page.parentNode = { parentNode: { parentNode: container } };
		page.container = container;
		return page;
	} );
	globalThis.document.getElementsByClassName = () => pages;
	globalThis.document.getElementById = id => 'frm-fake-page' === id ? fakePage : null;

	renumberPageBreaks();

	assert.equal( fakePage.style.display, 'block' );
	assert.deepEqual( pages.map( page => page.textContent ), [ 1, 2, 3 ] );
	assert.deepEqual( pages.map( page => page.container.classList.contains( 'frm-first-page' ) ), [ false, true, false ] );

	globalThis.document.getElementsByClassName = () => [ pages[ 0 ] ];
	renumberPageBreaks();
	assert.equal( fakePage.style.display, 'none' );

	globalThis.document.getElementsByClassName = () => [];
	globalThis.document.getElementById = () => null;
} );

test( 'the quantity product option shows only when the form has two or more product fields', () => {
	const { createFieldDeletion } = require( '../../js/src/admin/shared/fieldDeletion' );
	const options = [ el(), el() ];
	globalThis.document.querySelectorAll = () => options;
	let productCount = 1;
	const $newFields = { find: () => ( { length: productCount } ) };
	const { maybeHideQuantityProductFieldOption } = createFieldDeletion( { $newFields, adminState: {}, builderScreen: null, fieldsContainer: el() } );

	maybeHideQuantityProductFieldOption();
	assert.deepEqual( options.map( option => option.classList.contains( 'frm_hidden' ) ), [ true, true ] );

	productCount = 2;
	maybeHideQuantityProductFieldOption();
	assert.deepEqual( options.map( option => option.classList.contains( 'frm_hidden' ) ), [ false, false ] );
	globalThis.document.querySelectorAll = () => [];
} );

test( 'toggleAllowedHTML shows the codes for custom HTML inputs only', () => {
	const { toggleAllowedHTML } = require( '../../js/src/admin/shared/insertPanel' );
	const $ = recordingJQuery();
	globalThis.jQuery = $;

	toggleAllowedHTML( el( { id: 'frm_field_7_custom_html', className: 'field_custom_html' } ) );
	assert.deepEqual( $.calls.slice( 1 ), [
		[ '.frm_code_list li:not(.show_field_custom_html)', 'addClass', 'frm_hidden' ],
		[ '.frm_code_list li.show_field_custom_html', 'removeClass', 'frm_hidden' ],
	] );

	$.calls.length = 0;
	toggleAllowedHTML( el( { id: 'success_msg' } ) );
	assert.deepEqual( $.calls, [ [ '#frm-adv-info-tab', 'attr', 'data-fills', 'success_msg' ] ] );

	$.calls.length = 0;
	toggleAllowedHTML( el( { id: 'template-search-input' } ) );
	assert.equal( $.calls.length, 0 );
} );

test( 'infoModal merges defaults, and swaps the close button style when there is an action link', () => {
	const { createModals } = require( '../../js/src/admin/shared/modals' );
	const parts = {};
	const modal = {
		querySelector: selector => ( parts[ selector ] ??= el() ),
	};
	const closeBtn = el();
	let opened = false;
	const $info = Object.assign( [ modal ], { dialog: action => ( opened = 'open' === action ) } );
	// Mirrors frmDom.modal.open from js/admin/dom.js.
	globalThis.frmDom = { modal: { open: target => target.dialog( 'open' ) } };
	globalThis.document.getElementById = id => 'frm-info-click' === id ? closeBtn : null;
	const purified = [];
	const { infoModal } = createModals( { initModal: () => $info, purifyHtml: html => purified.push( html ) && `clean:${ html }` } );

	assert.equal( infoModal( 'Plain message' ), false );
	assert.equal( opened, true );
	assert.deepEqual( purified, [ 'Plain message' ] );
	assert.equal( parts[ '.frm-info-msg' ].innerHTML, 'clean:Plain message' );
	assert.equal( closeBtn.textContent, 'Got it!' );
	assert.equal( closeBtn.classList.contains( 'button-primary' ), true );
	assert.equal( parts[ '.info-modal-action-link' ].classList.contains( 'frm_hidden' ), true );
	assert.equal( parts[ '.info-modal-title' ].classList.contains( 'frm_hidden' ), true );
	assert.equal( parts[ '.info-modal-inside' ].classList.contains( 'frmcenter' ), true );

	infoModal( { title: 'Heads up', msg: 'Go', actionUrl: 'https://example.com', actionText: 'Open', noCenter: true } );
	assert.equal( parts[ '.info-modal-title' ].textContent, 'Heads up' );
	assert.equal( closeBtn.classList.contains( 'button-primary' ), false );
	assert.equal( closeBtn.classList.contains( 'frm-button-secondary' ), true );
	assert.equal( parts[ '.info-modal-action-link' ].href, 'https://example.com' );
	assert.equal( parts[ '.info-modal-action-link' ].textContent, 'Open' );
	assert.equal( parts[ '.info-modal-action-link' ].classList.contains( 'frm_hidden' ), false );
	assert.equal( parts[ '.info-modal-buttons' ].classList.contains( 'frmright' ), true );
	globalThis.document.getElementById = () => null;
} );
