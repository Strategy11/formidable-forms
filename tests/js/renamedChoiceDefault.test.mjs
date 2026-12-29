/**
 * Renaming a choice in the builder keeps its default button in step.
 */
import assert from 'node:assert/strict';
import { createRequire } from 'node:module';
import { test } from 'node:test';

// Read by the required modules as they load.
globalThis.wp = { i18n: { __: ( text ) => text } };
globalThis.frmDom = { svg: () => null };

const require = createRequire( import.meta.url );
const createFieldEditor = require( '../../js/src/admin/builder/fieldEditor.js' );

/**
 * Rename choice 1 of field 7.
 *
 * @param {Object}  options
 * @param {string}  options.defaultName Name attribute of the default button.
 * @param {boolean} [options.separate]  State of "Use separate values". Omitted when the box has no ID, as in Lite.
 * @return {string} The value of the default button afterwards.
 */
function rename( { defaultName, separate } ) {
	const defaultInput = { name: defaultName, value: 'Option 1' };
	const li = {
		tagName: 'LI',
		id: 'frm_delete_field_7-1_container',
		getAttribute: () => '1',
		querySelector: ( selector ) => selector.split( ',' ).some( ( part ) => {
			const [ , operator, name ] = part.match( /name(\^?)="([^"]+)"/ );
			return operator ? defaultInput.name.startsWith( name ) : defaultInput.name === name;
		} ) ? defaultInput : null,
	};
	const label = { value: 'Plum', parentNode: li, getAttribute: () => 'updateOption' };
	const savedValue = { value: 'Option 1', parentNode: li };

	globalThis.document = {
		getElementById: ( id ) => {
			if ( 'separate_value_7' === id ) {
				return undefined === separate ? null : { checked: separate };
			}
			return 'field_key_7-1' === id ? savedValue : null;
		},
	};

	createFieldEditor( {}, {} ).changeInputtedValue.call( label );
	return defaultInput.value;
}

test( 'the default follows the new name when there is no separate values box', () => {
	assert.equal( rename( { defaultName: 'default_value_7' } ), 'Plum' );
} );

test( 'a checkbox default follows the new name', () => {
	assert.equal( rename( { defaultName: 'default_value_7[1]' } ), 'Plum' );
	assert.equal( rename( { defaultName: 'default_value_7[1]', separate: false } ), 'Plum' );
} );

test( 'the default keeps its saved value when separate values are on', () => {
	assert.equal( rename( { defaultName: 'default_value_7', separate: true } ), 'Option 1' );
} );
