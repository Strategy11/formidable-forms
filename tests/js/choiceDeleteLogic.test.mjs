import assert from 'node:assert/strict';
import { createRequire } from 'node:module';
import { test } from 'node:test';

// Provides the global wp.i18n, so it must be imported before the module that reads it.
import './wpI18nGlobal.mjs';

const require = createRequire( import.meta.url );

const events = [];
const waiting = [];
let logicLoaded = true;

/**
 * A choice row of field 5, with its delete link, in the field's choice list.
 *
 * @param {Object} list The choice list.
 * @return {Object} The delete link.
 */
function addChoice( list ) {
	const row = {
		parentNode: list,
		attached: true,
		querySelector: () => null
	};
	const link = {
		parentNode: row,
		getAttribute: name => 'data-fid' === name ? '5' : null
	};
	list.rows.push( row );
	return link;
}

function choiceList() {
	const list = { rows: [] };
	list.querySelectorAll = () => list.rows;
	return list;
}

globalThis.document = { getElementById: () => null };
globalThis.wp.hooks = {
	doAction( hook, option ) {
		events.push( { hook, attached: option.attached } );
	}
};
// The jQuery calls deleteFieldOption makes. fadeOut runs its callback right away, with the row as "this".
globalThis.jQuery = element => ( {
	fadeOut( speed, callback ) {
		callback.call( element );
	},
	remove() {
		element.attached = false;
		events.push( 'remove' );
	},
	find: () => ( { length: 1 } ),
	fadeIn() {}
} );

const { deleteFieldOption } = require( '../../js/src/admin/builder/fieldOptions.js' )(
	{
		fieldUpdated() {},
		prepareLoadedFieldMarkup() {}
	},
	{
		fieldLoading: {
			whenLogicSettingsLoaded( fieldId, update ) {
				waiting.push( fieldId );
				if ( logicLoaded ) {
					update();
				} else {
					// Like fieldLoading, the update runs once the logic settings arrive.
					events.push( 'loading' );
					waiting.update = update;
				}
			}
		}
	}
);

test( 'deleting a choice runs the hook before the row is removed when the logic settings are loaded', () => {
	events.length = 0;
	waiting.length = 0;
	logicLoaded = true;
	const list = choiceList();
	const link = addChoice( list );
	addChoice( list );
	addChoice( list );

	deleteFieldOption.call( link );

	assert.deepEqual( waiting, [ '5' ], 'The delete asks for the logic settings that use field 5.' );
	assert.deepEqual( events, [ { hook: 'frm_before_delete_field_option', attached: true }, 'remove' ] );
} );

test( 'deleting a choice runs the hook once, after pending logic settings load', () => {
	events.length = 0;
	waiting.length = 0;
	logicLoaded = false;
	const list = choiceList();
	const link = addChoice( list );
	addChoice( list );
	addChoice( list );

	deleteFieldOption.call( link );

	assert.deepEqual( events, [ 'loading', 'remove' ], 'The hook waits for the logic settings.' );

	waiting.update();
	assert.deepEqual( events, [ 'loading', 'remove', { hook: 'frm_before_delete_field_option', attached: false } ], 'The hook runs once.' );
} );
