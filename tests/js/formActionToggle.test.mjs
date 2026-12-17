import assert from 'node:assert/strict';
import { test } from 'node:test';
import { require } from './adminHarness.mjs';

/*
 * Form action boxes used to open and close through core's widgets.js. Formidable no longer loads
 * that script, so its own click handler decides when a box toggles. These tests pin which events
 * count as a toggle.
 */

const { shouldToggleFormAction } = require( '../../js/src/admin/shared/widgets.js' );

/**
 * A small element stand-in with a parent chain, enough for contains() and closest().
 *
 * @param {string}      className The element's class names, space separated.
 * @param {Object|null} parent    The parent element, or null for a root.
 * @return {Object} The element.
 */
function el( className, parent = null ) {
	const element = {
		className,
		parentElement: parent,
		contains( other ) {
			for ( let node = other; node; node = node.parentElement ) {
				if ( node === element ) {
					return true;
				}
			}
			return false;
		},
		closest( selectors ) {
			const wanted = selectors.split( ',' ).map( selector => selector.trim().replace( /^\./, '' ) );
			for ( let node = element; node; node = node.parentElement ) {
				const classes = node.className.split( ' ' );
				if ( wanted.some( name => classes.includes( name ) ) ) {
					return node;
				}
			}
			return null;
		},
	};
	return element;
}

const action = el( 'widget frm_form_action_settings' );
const header = el( 'widget-top', action );
const title = el( 'widget-title', header );
const titleText = el( 'frm-h-stack-xs', title );
const arrowButton = el( 'widget-action', el( 'widget-title-action', header ) );
const icons = el( 'frm_email_icons', header );
const duplicateIcon = el( 'frm-copy-icon', el( 'frm_duplicate_form_action', icons ) );
const statusToggle = el( 'frm_toggle_slider', el( 'frm_toggle', header ) );
const settings = el( 'widget-inside', action );

test( 'a click on the title or the arrow button toggles the action', () => {
	assert.equal( shouldToggleFormAction( { type: 'click', target: titleText }, header ), true );
	assert.equal( shouldToggleFormAction( { type: 'click', target: arrowButton }, header ), true );
} );

test( 'Enter or Space on the focused header toggles the action', () => {
	assert.equal( shouldToggleFormAction( { type: 'keydown', target: header }, header ), true );
} );

test( 'a click triggered on the header itself only loads the settings', () => {
	// The duplicate flow triggers a click on the header to load an action before copying it.
	assert.equal( shouldToggleFormAction( { type: 'click', target: header }, header ), false );
} );

test( 'clicks on the duplicate and delete icons and the on/off toggle do not toggle the action', () => {
	assert.equal( shouldToggleFormAction( { type: 'click', target: duplicateIcon }, header ), false );
	assert.equal( shouldToggleFormAction( { type: 'click', target: statusToggle }, header ), false );
} );

test( 'a click outside the header does not toggle the action', () => {
	assert.equal( shouldToggleFormAction( { type: 'click', target: settings }, header ), false );
	assert.equal( shouldToggleFormAction( { type: 'click', target: undefined }, header ), false );
} );
