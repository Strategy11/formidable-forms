import assert from 'node:assert/strict';
import { register } from 'node:module';
import { test } from 'node:test';

// The source imports its siblings without an extension, the way webpack resolves them.
register( `data:text/javascript,${ encodeURIComponent( `
export async function resolve( specifier, context, next ) {
	if ( specifier.startsWith( './' ) && ! /\\.[cm]?js$/.test( specifier ) ) {
		return next( specifier + '.js', context );
	}
	return next( specifier, context );
}
` ) }` );

const requestedFieldIds = [];
const fields = new Map();
const scrollArea = { id: 'post-body-content' };
const observers = [];

globalThis.window = {};
globalThis.document = {
	getElementById: id => {
		if ( 'post-body-content' === id ) {
			return scrollArea;
		}
		return fields.get( id.replace( 'frm_field_id_', '' ) ) ?? null;
	}
};
globalThis.frmDom = {
	ajax: {
		doJsonPost( action, formData ) {
			const fieldIds = formData.getAll( 'field_ids[]' );
			requestedFieldIds.push( fieldIds );
			return Promise.resolve( { settings: Object.fromEntries( fieldIds.map( fieldId => [ fieldId, '<div></div>' ] ) ) } );
		}
	}
};
globalThis.IntersectionObserver = class {
	constructor( callback, options ) {
		this.callback = callback;
		this.options = options;
		this.observed = new Set();
		observers.push( this );
	}

	observe( element ) {
		this.observed.add( element );
	}

	unobserve( element ) {
		this.observed.delete( element );
	}
};

const loader = await import( '../../js/src/admin/fieldSettingsLoader.js' );

/**
 * @param {string} fid The field id.
 * @return {Object} A fake field preview that is in the page.
 */
function addField( fid ) {
	const field = { dataset: { fid } };
	fields.set( fid, field );
	return field;
}

loader.queueFieldSettings( { formId: '1', fieldIds: [ '1', '2', '3' ], onLoaded() {} } );
loader.startFieldSettingsQueue();

test( 'a field whose settings are not queued is not observed', () => {
	loader.observeFieldSettings( addField( '99' ) );

	assert.equal( observers.length, 0 );
} );

test( 'queued fields share one observer that watches the builder scroll area', () => {
	const first = addField( '1' );
	const second = addField( '2' );
	loader.observeFieldSettings( first );
	loader.observeFieldSettings( second );

	assert.equal( observers.length, 1 );
	assert.equal( observers[ 0 ].options.root, scrollArea );
	assert.equal( observers[ 0 ].options.rootMargin, '400px 0px' );
	assert.deepEqual( [ ...observers[ 0 ].observed ], [ first, second ] );
} );

test( 'a field coming near the viewport loads its settings and stops being observed', async () => {
	const [ observer ] = observers;
	const field = fields.get( '1' );

	observer.callback( [ { target: field, isIntersecting: true } ] );
	await loader.waitForFieldSettings( [ '1' ] );

	assert.deepEqual( requestedFieldIds, [ [ '1' ] ] );
	assert.equal( observer.observed.has( field ), false );
	assert.equal( loader.isFieldSettingsPending( '1' ), false );
} );

test( 'a cancelled field stops being observed and never loads its settings', async () => {
	const [ observer ] = observers;
	const field = fields.get( '2' );

	loader.cancelFieldSettings( '2' );

	assert.equal( observer.observed.has( field ), false );
	assert.equal( loader.isFieldSettingsPending( '2' ), false );

	observer.callback( [ { target: field, isIntersecting: true } ] );
	loader.requestFieldSettingsNow( '2' );
	await Promise.resolve();
	await loader.waitForFieldSettings( [ '2' ] );

	assert.deepEqual( requestedFieldIds, [ [ '1' ] ] );
} );
