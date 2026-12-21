/* oxlint-disable import/no-nodejs-modules -- Tests run with the Node test runner. */
import assert from 'node:assert/strict';
import { test } from 'node:test';
import {
	setupBuilderSettingDependencies,
	syncSettingDependencies,
	updateValidationSection,
} from '../../js/src/core/builderSettingDependencies.js';

const toDataAttribute = key => `data-${ key.replace( /[A-Z]/g, letter => `-${ letter.toLowerCase() }` ) }`;

// Matches one compound selector such as `select.a[data-b="c"]:not(.d)`.
function matchesCompound( node, selector ) {
	const notMatch = selector.match( /:not\((.+)\)$/ );
	if ( notMatch ) {
		return ! matchesCompound( node, notMatch[ 1 ] ) && matchesCompound( node, selector.slice( 0, notMatch.index ) );
	}
	let rest = selector;
	const tag = rest.match( /^[a-z]+/ );
	if ( tag ) {
		if ( node.tagName !== tag[ 0 ] ) {
			return false;
		}
		rest = rest.slice( tag[ 0 ].length );
	}
	for ( const part of rest.split( /(?=[.[:])/ ).filter( Boolean ) ) {
		if ( part === ':checked' ) {
			if ( ! node.checked ) {
				return false;
			}
		} else if ( part.startsWith( '.' ) ) {
			if ( ! node.classList.contains( part.slice( 1 ) ) ) {
				return false;
			}
		} else {
			const [ name, value ] = part.slice( 1, -1 ).split( '=' );
			const actual = node.getAttribute( name );
			if ( actual === null || ( value !== undefined && actual !== value.replace( /"/g, '' ) ) ) {
				return false;
			}
		}
	}
	return true;
}

// Supports comma lists and the descendant combinator.
function matches( node, selector ) {
	return selector.split( ', ' ).some( single => {
		const parts = single.trim().split( ' ' );
		if ( ! matchesCompound( node, parts.pop() ) ) {
			return false;
		}
		let ancestor = node.parentElement;
		while ( parts.length && ancestor ) {
			if ( matchesCompound( ancestor, parts[ parts.length - 1 ] ) ) {
				parts.pop();
			}
			ancestor = ancestor.parentElement;
		}
		return ! parts.length;
	} );
}

class FakeElement {
	constructor( tagName, attributes = {}, children = [] ) {
		this.tagName = tagName;
		this.attributes = {};
		this.children = [];
		this.parentElement = null;
		this.checked = false;
		this.value = '';
		this.selectedIndex = 0;
		this.listeners = {};
		const classes = new Set();
		this.classList = {
			contains: name => classes.has( name ),
			add: name => classes.add( name ),
			toggle: ( name, force ) => force ? classes.add( name ) : classes.delete( name ),
		};
		Object.entries( attributes ).forEach( ( [ name, value ] ) => {
			if ( name === 'class' ) {
				value.split( ' ' ).forEach( className => classes.add( className ) );
			} else if ( [ 'checked', 'value', 'type', 'name', 'id' ].includes( name ) ) {
				this[ name ] = value;
				this.attributes[ name ] = String( value );
			} else {
				this.attributes[ name ] = value;
			}
		} );
		this.dataset = new Proxy( {}, {
			get: ( target, key ) => this.attributes[ toDataAttribute( key ) ],
			set: ( target, key, value ) => {
				this.attributes[ toDataAttribute( key ) ] = String( value );
				return true;
			},
		} );
		children.forEach( child => {
			child.parentElement = this;
			this.children.push( child );
		} );
	}

	get options() {
		return this.children.filter( child => child.tagName === 'option' );
	}

	getAttribute( name ) {
		return name in this.attributes ? this.attributes[ name ] : null;
	}

	descendants() {
		return this.children.flatMap( child => [ child, ...child.descendants() ] );
	}

	matches( selector ) {
		return matches( this, selector );
	}

	closest( selector ) {
		for ( let node = this; node; node = node.parentElement ) {
			if ( node.matches( selector ) ) {
				return node;
			}
		}
		return null;
	}

	contains( node ) {
		return node === this || this.descendants().includes( node );
	}

	querySelectorAll( selector ) {
		return this.descendants().filter( node => node.matches( selector ) );
	}

	querySelector( selector ) {
		const direct = selector.match( /^:scope > (.+)$/ );
		if ( direct ) {
			return this.children.find( child => child.matches( direct[ 1 ] ) ) || null;
		}
		return this.querySelectorAll( selector )[ 0 ] || null;
	}

	addEventListener( type, listener ) {
		this.listeners[ type ] = listener;
	}

	change( props ) {
		Object.assign( this, props );
		let node = this;
		while ( node.parentElement ) {
			node = node.parentElement;
		}
		node.listeners.change?.( { target: this } );
	}
}

const el = ( tagName, attributes, children ) => new FakeElement( tagName, attributes, children );

const hidden = node => node.classList.contains( 'frm_hidden' );

function panel( fieldId, children ) {
	return el( 'div', { class: 'frm-single-settings', 'data-fid': fieldId }, children );
}

function row( control, value, className = '' ) {
	const attributes = { class: className, 'data-frm-setting-control': control };
	if ( value !== undefined ) {
		attributes[ 'data-frm-setting-value' ] = value;
	}
	return el( 'p', attributes );
}

function mountBuilder( children ) {
	const builder = el( 'div', { id: 'frm_builder_page' }, children );
	const actions = [];
	globalThis.document = {
		getElementById: id => [ builder, ...builder.descendants() ].find( node => node.id === id ) || null,
	};
	globalThis.wp = { hooks: { addAction: ( ...args ) => actions.push( args ) } };
	setupBuilderSettingDependencies();
	return { builder, actions };
}

test( 'a checkbox shows its row when checked and hides it when unchecked', () => {
	const checkbox = el( 'input', { type: 'checkbox', name: 'field_options[required_5]', value: '1' } );
	const target = row( 'field_options[required_5]', '1', 'frm_hidden' );
	mountBuilder( [ panel( '5', [ checkbox, target ] ) ] );

	checkbox.change( { checked: true } );
	assert.equal( hidden( target ), false );

	checkbox.change( { checked: false } );
	assert.equal( hidden( target ), true );
} );

test( 'a row with no expected value shows for any nonempty select value', () => {
	const select = el( 'select', { name: 'field_options[conf_field_6]', value: '' } );
	const target = row( 'field_options[conf_field_6]', undefined, 'frm_hidden' );
	mountBuilder( [ panel( '6', [ select, target ] ) ] );

	select.change( { value: 'inline' } );
	assert.equal( hidden( target ), false );

	select.change( { value: '' } );
	assert.equal( hidden( target ), true );
} );

test( 'a row with an expected value shows only when the select matches it', () => {
	const select = el( 'select', { name: 'field_options[format_12]', value: '' } );
	const target = row( 'field_options[format_12]', 'custom', 'frm_hidden' );
	mountBuilder( [ panel( '12', [ select, target ] ) ] );

	select.change( { value: 'custom' } );
	assert.equal( hidden( target ), false );

	select.change( { value: 'number' } );
	assert.equal( hidden( target ), true );
} );

test( 'a row in another settings panel with the same control name is left alone', () => {
	const checkbox = el( 'input', { type: 'checkbox', name: 'field_options[required_7]', value: '1' } );
	const own = row( 'field_options[required_7]', '1', 'frm_hidden' );
	const other = row( 'field_options[required_7]', '1', 'frm_hidden' );
	mountBuilder( [ panel( '7', [ checkbox, own ] ), panel( '7', [ other ] ) ] );

	checkbox.change( { checked: true } );
	assert.equal( hidden( own ), false );
	assert.equal( hidden( other ), true );
} );

test( 'a legacy select dependency only toggles targets inside its own panel', () => {
	const select = el( 'select', { class: 'frm_select_with_dependency', name: 'field_options[format_8]' }, [
		el( 'option', { value: '', 'data-dependency': '#format-none-8' } ),
		el( 'option', { value: 'custom', 'data-dependency': '#format-custom-8' } ),
	] );
	const custom = el( 'p', { id: 'format-custom-8', class: 'frm_hidden' } );
	const outside = el( 'p', { id: 'format-none-8' } );
	mountBuilder( [ panel( '8', [ select, custom ] ), outside ] );

	select.change( { selectedIndex: 1 } );
	assert.equal( hidden( custom ), false );
	assert.equal( hidden( outside ), false, 'a target outside the panel is not touched' );

	select.change( { selectedIndex: 0 } );
	assert.equal( hidden( custom ), true );
} );

test( 'the validation section hides when every row in it is hidden', () => {
	const required = el( 'p', { class: 'frm_required_details9 frm_hidden' } );
	const unique = el( 'p', { class: 'frm_unique_details9' } );
	const box = el( 'div', { class: 'frm_validation_box' }, [ required, unique ] );
	const section = el( 'div', { class: 'frm_validation_msg' }, [ box ] );

	updateValidationSection( unique );
	assert.equal( hidden( section ), false );

	unique.classList.add( 'frm_hidden' );
	updateValidationSection( unique );
	assert.equal( hidden( section ), true );

	required.classList.toggle( 'frm_hidden', false );
	updateValidationSection( required );
	assert.equal( hidden( section ), false );
} );

test( 'a checkbox change updates the validation section through its row', () => {
	const checkbox = el( 'input', { type: 'checkbox', name: 'field_options[unique_10]', value: '1' } );
	const target = row( 'field_options[unique_10]', '1', 'frm_hidden' );
	const section = el( 'div', { class: 'frm_validation_msg frm_hidden' }, [
		el( 'div', { class: 'frm_validation_box' }, [ target ] ),
	] );
	mountBuilder( [ panel( '10', [ checkbox, section ] ) ] );

	checkbox.change( { checked: true } );
	assert.equal( hidden( section ), false );
} );

test( 'syncing a mounted panel applies the state of pre-checked controls', () => {
	const checkbox = el( 'input', { type: 'checkbox', name: 'field_options[required_11]', value: '1', checked: true } );
	const shown = row( 'field_options[required_11]', '1', 'frm_hidden' );
	const unchecked = el( 'input', { type: 'checkbox', name: 'field_options[unique_11]', value: '1' } );
	const notShown = row( 'field_options[unique_11]', '1' );
	const settings = panel( '11', [ checkbox, shown, unchecked, notShown ] );

	syncSettingDependencies( settings );
	assert.equal( hidden( shown ), false );
	assert.equal( hidden( notShown ), true );
} );

test( 'setup listens once and syncs panels loaded later', () => {
	const { builder, actions } = mountBuilder( [] );
	assert.deepEqual( actions.map( args => args[ 0 ] ), [ 'frm_field_settings_loaded' ] );
	assert.equal( actions[ 0 ][ 2 ], syncSettingDependencies );
	assert.equal( builder.dataset.frmSettingDependenciesReady, '1' );

	globalThis.wp.hooks.addAction = () => assert.fail( 'setup ran twice' );
	setupBuilderSettingDependencies();
} );
