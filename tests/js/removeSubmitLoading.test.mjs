/* oxlint-disable import/no-nodejs-modules -- Tests run with the Node test runner. */
/* eslint-disable sonarjs/code-eval -- The test runs the checked-in frontend script in a fixture context. */
import assert from 'node:assert/strict';
import { readFileSync } from 'node:fs';
import { test } from 'node:test';
import { runInNewContext } from 'node:vm';

const source = readFileSync( new URL( '../../js/formidable.js', import.meta.url ), 'utf8' );

const LOADING_CLASSES = [ 'frm_loading_form', 'frm_loading_prev' ];

/**
 * Build a fake form with the given classes.
 *
 * @param {string}   id      The form identifier used in assertions.
 * @param {string[]} classes The starting class names.
 * @return {Object} The fake form.
 */
function fakeForm( id, classes ) {
	const classSet = new Set( classes );
	return {
		id,
		nodeType: 1,
		classList: {
			contains: name => classSet.has( name ),
			remove: ( ...names ) => names.forEach( name => classSet.delete( name ) )
		},
		matches: () => LOADING_CLASSES.some( name => classSet.has( name ) ),
		dispatchEvent( event ) {
			this.dispatched.push( event.type );
		},
		dispatched: [],
		isLoading() {
			return LOADING_CLASSES.some( name => classSet.has( name ) );
		}
	};
}

/**
 * Load the real frontend script with a page holding the given forms.
 *
 * @param {Object[]} forms The fake forms on the page.
 * @return {Object} The frmFrontForm API and the forms that fired frmEndFormLoading.
 */
function loadPage( forms ) {
	const context = {
		window: {},
		document: {
			readyState: 'loading',
			addEventListener() {},
			body: { classList: { contains: () => false } },
			querySelectorAll: () => forms.filter( form => form.isLoading() )
		},
		CustomEvent
	};
	runInNewContext( source, context );

	const ended = () => forms.flatMap( form => form.dispatched.map( type => [ type, form.id ] ) );

	/**
	 * Wrap elements like a jQuery object does, since Pro and add-ons still pass those.
	 *
	 * @param {...Object} items The elements.
	 * @return {Object} An array-like jQuery stand-in.
	 */
	const jQuery = ( ...items ) => ( { ...items, length: items.length, jquery: '3.7.1' } );

	return { frmFrontForm: context.window.frmFrontForm, jQuery, ended };
}

test( 'removeSubmitLoading only stops the form it is given', () => {
	const submitted = fakeForm( 'submitted', [ 'frm_loading_form' ] );
	const otherPrev = fakeForm( 'other-prev', [ 'frm_loading_prev' ] );
	const otherLoading = fakeForm( 'other-loading', [ 'frm_loading_form' ] );
	const { frmFrontForm, jQuery, ended } = loadPage( [ submitted, otherPrev, otherLoading ] );

	frmFrontForm.removeSubmitLoading( jQuery( submitted ) );

	assert.equal( submitted.isLoading(), false );
	assert.equal( otherPrev.isLoading(), true );
	assert.equal( otherLoading.isLoading(), true );
	assert.deepEqual( ended(), [ [ 'frmEndFormLoading', 'submitted' ] ] );
} );

test( 'removeSubmitLoading without a form stops every loading form', () => {
	const first = fakeForm( 'first', [ 'frm_loading_form' ] );
	const second = fakeForm( 'second', [ 'frm_loading_prev' ] );
	const { frmFrontForm, ended } = loadPage( [ first, second ] );

	frmFrontForm.removeSubmitLoading();

	assert.equal( first.isLoading(), false );
	assert.equal( second.isLoading(), false );
	assert.deepEqual( ended(), [ [ 'frmEndFormLoading', 'first' ], [ 'frmEndFormLoading', 'second' ] ] );
} );

test( 'removeSubmitLoading waits while other processes are still running', () => {
	const form = fakeForm( 'form', [ 'frm_loading_form' ] );
	const { frmFrontForm, jQuery, ended } = loadPage( [ form ] );

	frmFrontForm.removeSubmitLoading( jQuery( form ), 'enable', 1 );

	assert.equal( form.isLoading(), true );
	assert.deepEqual( ended(), [] );
} );
