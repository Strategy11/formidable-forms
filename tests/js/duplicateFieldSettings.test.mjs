/* oxlint-disable import/no-nodejs-modules -- Tests run with the Node test runner. */
import assert from 'node:assert/strict';
import { test } from 'node:test';
import { restoreFieldSettingValues } from '../../js/src/admin/duplicateFieldSettings.js';

function restoreSettings( repeat ) {
	const controls = [ 'form_select', 'name', 'field_key', 'field_order', 'form_id' ];
	const targets = controls.map( key => ( {
		name: `field_options[${ key }_202]`,
		value: `new-${ key }`,
		checked: false,
	} ) );
	const snapshot = {
		fieldId: '101',
		controls: controls.map( key => ( {
			name: `field_options[${ key }_101]`,
			value: `original-${ key }`,
			type: 'hidden',
			checked: false,
			disabled: false,
			select: null,
		} ) ),
	};
	const settings = {
		dataset: { fid: '202' },
		querySelectorAll: () => targets,
		querySelector: () => repeat === null ? null : { value: repeat },
	};

	restoreFieldSettingValues( snapshot, settings );
	return targets.map( target => target.value );
}

test( 'duplicated repeaters keep their new child form and generated identities', () => {
	assert.deepEqual( restoreSettings( '1' ), [
		'new-form_select', 'original-name', 'new-field_key', 'new-field_order', 'new-form_id',
	] );
} );

test( 'non-repeating fields still copy an unsaved form or field selection', () => {
	for ( const repeat of [ '0', '', null ] ) {
		assert.deepEqual( restoreSettings( repeat ), [
			'original-form_select', 'original-name', 'new-field_key', 'new-field_order', 'new-form_id',
		] );
	}
} );

/**
 * A stand-in for a Format dropdown's markup: a select with one option that points at a box by ID.
 *
 * @param {string} dependency The option's data-dependency.
 * @return {Object} The select.
 */
function selectWithDependency( dependency ) {
	const option = { dataset: { dependency }, selected: true, matches: () => false };
	const select = {
		tagName: 'SELECT',
		value: 'custom',
		type: 'select-one',
		options: [ option ],
		childNodes: [ option ],
		matches: selector => selector.includes( 'select' ),
		querySelectorAll: selector => selector === '[data-dependency]' ? [ option ] : [],
		cloneNode() {
			const copy = selectWithDependency( option.dataset.dependency );
			copy.options[ 0 ].selected = option.selected;
			return copy;
		}
	};
	return select;
}

test( 'a duplicated dropdown points its options at the duplicate\'s own boxes', () => {
	const target = {
		name: 'field_options[format_dropdown_202]',
		value: '',
		checked: false,
		replaceChildren( ...nodes ) {
			this.options = nodes;
		}
	};
	const snapshot = {
		fieldId: '101',
		controls: [ {
			name: 'field_options[format_dropdown_101]',
			value: 'custom',
			type: 'select-one',
			checked: false,
			disabled: false,
			select: selectWithDependency( '#frm-field-format-custom-101' )
		} ]
	};
	restoreFieldSettingValues( snapshot, {
		dataset: { fid: '202' },
		querySelectorAll: () => [ target ],
		querySelector: () => null
	} );
	assert.equal( target.options[ 0 ].dataset.dependency, '#frm-field-format-custom-202' );
	assert.equal( snapshot.controls[ 0 ].select.options[ 0 ].dataset.dependency, '#frm-field-format-custom-101', 'The snapshot keeps the original.' );
} );

test( 'a duplicated dropdown remaps a dependency that ends with an underscore and the field ID', () => {
	const target = {
		name: 'field_options[crop_shape_202]',
		value: '',
		checked: false,
		replaceChildren( ...nodes ) {
			this.options = nodes;
		}
	};
	const snapshot = {
		fieldId: '101',
		controls: [ {
			name: 'field_options[crop_shape_101]',
			value: 'custom',
			type: 'select-one',
			checked: false,
			disabled: false,
			select: selectWithDependency( '#frm_image_editor_choices_101' )
		} ]
	};
	restoreFieldSettingValues( snapshot, {
		dataset: { fid: '202' },
		querySelectorAll: () => [ target ],
		querySelector: () => null
	} );
	assert.equal( target.options[ 0 ].dataset.dependency, '#frm_image_editor_choices_202' );
} );

test( 'a duplicated dropdown leaves a dependency on a longer ID alone', () => {
	const target = {
		name: 'field_options[crop_shape_202]',
		value: '',
		checked: false,
		replaceChildren( ...nodes ) {
			this.options = nodes;
		}
	};
	const snapshot = {
		fieldId: '101',
		controls: [ {
			name: 'field_options[crop_shape_101]',
			value: 'custom',
			type: 'select-one',
			checked: false,
			disabled: false,
			select: selectWithDependency( '#frm_choices_5101' )
		} ]
	};
	restoreFieldSettingValues( snapshot, {
		dataset: { fid: '202' },
		querySelectorAll: () => [ target ],
		querySelector: () => null
	} );
	assert.equal( target.options[ 0 ].dataset.dependency, '#frm_choices_5101' );
} );
