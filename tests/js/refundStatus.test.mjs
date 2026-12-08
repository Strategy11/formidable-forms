/* oxlint-disable import/no-nodejs-modules -- Tests run with the Node test runner. */
/* eslint-disable sonarjs/code-eval -- The test runs the checked-in payments admin script in a fixture context. */
import assert from 'node:assert/strict';
import { readFileSync } from 'node:fs';
import { test } from 'node:test';
import { runInNewContext } from 'node:vm';

const source = readFileSync( new URL( '../../stripe/js/frmtrans_admin.js', import.meta.url ), 'utf8' );

/**
 * Build a fake element that records its attributes and children.
 *
 * @return {Object} The fake element.
 */
function fakeElement() {
	const attributes = {};
	return {
		attributes,
		children: [],
		innerHTML: '',
		className: '',
		setAttribute: ( name, value ) => {
			attributes[ name ] = value;
		},
		getAttribute: name => attributes[ name ],
		append( ...nodes ) {
			this.children.push( ...nodes );
		}
	};
}

test( 'the refund result is placed in a polite status region so it is announced', () => {
	const start = source.indexOf( '\tfunction runAjaxLink(' );
	const end = source.indexOf( '\n\tjQuery( document ).ready', start );
	assert.ok( start >= 0 && end > start, 'runAjaxLink boundaries must exist.' );

	const href = 'admin-ajax.php?action=frm_trans_refund&id=1';
	let inserted;
	let request;
	const status = { textContent: 'Completed' };
	function jQuery( target ) {
		return {
			attr: () => href,
			replaceWith: node => {
				inserted = node;
			},
			html: html => {
				target.innerHTML = html;
				target.children = [];
			}
		};
	}
	jQuery.ajax = options => {
		request = options;
	};
	const context = {
		jQuery,
		frm_trans_vars: { nonce: 'nonce', refunded: 'Refunded' },
		document: {
			createElement: fakeElement,
			querySelector: () => status
		}
	};
	runInNewContext( `${ source.slice( start, end ) }\nthis.runAjaxLink = runAjaxLink;`, context );

	context.runAjaxLink.call( {}, { preventDefault() {}, currentTarget: { dataset: {} } } );

	assert.equal( inserted.getAttribute( 'role' ), 'status' );
	assert.equal( inserted.children[ 0 ].className, 'frm-loading-img' );

	const message = '<div class="frm_updated_message">Refund was successful</div>';
	request.success( message );

	assert.equal( inserted.innerHTML, message );
	assert.equal( status.textContent, 'Refunded' );
} );
