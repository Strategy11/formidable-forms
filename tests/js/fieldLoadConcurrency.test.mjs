import assert from 'node:assert/strict';
import { createRequire, register } from 'node:module';
import { test } from 'node:test';

const require = createRequire( import.meta.url );

// The source imports its siblings without an extension, the way webpack resolves them.
register( `data:text/javascript,${ encodeURIComponent( `
export async function resolve( specifier, context, next ) {
	if ( specifier.startsWith( './' ) && ! /\\.[cm]?js$/.test( specifier ) ) {
		return next( specifier + '.js', context );
	}
	return next( specifier, context );
}
` ) }` );

// Each frm_load_field request waits until the test settles it.
const requests = [];
let afterAllFieldsLoadCalls = 0;

/**
 * A minimal stand in for a field placeholder that tracks its classes.
 *
 * @param {string} fieldId The field id.
 * @return {Object} The placeholder.
 */
function createPlaceholder( fieldId ) {
	const classes = new Set( [ 'frm_field_loading' ] );
	return {
		dataset: { fid: fieldId, type: 'select' },
		nextElementSibling: null,
		classList: {
			add: name => classes.add( name ),
			contains: name => classes.has( name )
		}
	};
}

// Select fields weigh 10, so each request carries 4 of them. 20 fields make 5 requests.
const placeholders = Array.from( { length: 20 }, ( value, index ) => createPlaceholder( String( index + 1 ) ) );
placeholders.forEach( ( placeholder, index ) => {
	placeholder.nextElementSibling = placeholders[ index + 1 ] || null;
} );

globalThis.ajaxurl = 'admin-ajax.php';
globalThis.frm_admin_js = {};
globalThis.frmGlobal = { nonce: 'nonce' };
globalThis.frmDom = { span: () => ( {} ) };
globalThis.wp = { i18n: { __: text => text, _n: text => text, sprintf: text => text } };
globalThis.document = {
	createElement: () => ( {} ),
	getElementById: id => placeholders.find( placeholder => `frm_field_id_${ placeholder.dataset.fid }` === id ) || null
};
globalThis.jQuery = {
	ajax: options => requests.push( options )
};

// The module under test require()s its siblings. Import them through the hook above and hand
// require() the loaded modules, so this does not depend on the synchronous registerHooks().
const siblings = [ 'fieldPreviewSelectors', 'fieldPreviewQueue', 'deferredFieldSettings', 'fieldSettingsLoader', 'fieldPreviews', 'fieldLoadBatch', 'fieldLoadWeights' ];
for ( const sibling of siblings ) {
	const filename = require.resolve( `../../js/src/admin/${ sibling }.js` );
	require.cache[ filename ] = { id: filename, filename, loaded: true, exports: await import( filename ) };
}

const createFieldLoading = require( '../../js/src/admin/builder/fieldLoading.js' );

const builder = {
	state: {
		activeFieldLoadRequests: 0,
		thisFormId: '1'
	},
	fieldOptions: {
		scheduleBulkOptionsOverlay: () => {
			afterAllFieldsLoadCalls++;
		}
	}
};

const fieldLoading = createFieldLoading( {
	fieldsContainer: {
		querySelector: () => placeholders.find( placeholder => ! placeholder.classList.contains( 'frm_load_now' ) ) || null,
		querySelectorAll: () => []
	},
	maybeHideQuantityProductFieldOption: () => {},
	renumberPageBreaks: () => {}
}, builder );

test( 'only FIELD_LOAD_CONCURRENCY field batches load at once', () => {
	fieldLoading.fillFieldLoadQueue();

	assert.equal( requests.length, 3 );
	assert.equal( builder.state.activeFieldLoadRequests, 3 );
	assert.equal( afterAllFieldsLoadCalls, 0, 'Nothing has loaded yet' );
} );

test( 'a finished batch frees its slot for the next one', () => {
	requests[ 0 ].error();

	assert.equal( requests.length, 4 );
	assert.equal( builder.state.activeFieldLoadRequests, 3 );
	assert.equal( afterAllFieldsLoadCalls, 0 );
} );

test( 'the whole form is handled once, after the last batch', () => {
	// Settling a batch can start another, so keep going until nothing is waiting.
	for ( let index = 1; index < requests.length; index++ ) {
		requests[ index ].error();
		assert.equal( afterAllFieldsLoadCalls, index === requests.length - 1 ? 1 : 0 );
	}

	assert.equal( requests.length, 5 );
	assert.equal( builder.state.activeFieldLoadRequests, 0 );
	assert.equal( afterAllFieldsLoadCalls, 1 );
} );
