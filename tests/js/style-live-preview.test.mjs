import assert from 'node:assert/strict';
import { readFileSync } from 'node:fs';
import { test } from 'node:test';
import { runInNewContext } from 'node:vm';
import { parseSync } from '@babel/core';

// Load the real nested functions without initializing the styler or copying its logic.
const source = readFileSync( new URL( '../../js/admin/style.js', import.meta.url ), 'utf8' );
const ast = parseSync( source, { configFile: false, babelrc: false } );
const styler = ast.program.body[ 0 ].expression.callee.body.body;
const editor = styler.find( node => node.type === 'FunctionDeclaration' && node.id.name === 'initEditPage' );
const names = [
	'canUpdateLive', 'usesBaseFontSize', 'isSafeLiveValue', 'isIncompleteHexColor', 'updatePreview', 'changeStyling',
	'switchesTemplateBranch', 'usesFieldShapeValue', 'getCssVarNames'
];
const functions = names.map( name => {
	const declaration = editor.body.body.find(
		node => node.type === 'FunctionDeclaration' && node.id.name === name
	);
	assert.ok( declaration, `${ name } must exist in the styler` );
	return source.slice( declaration.start, declaration.end );
} ).join( '\n' );

/**
 * Load the preview decisions with independent settings for each test.
 *
 * @since 7.1
 *
 * @return {Object} The production decision functions.
 */
function loadDecisions() {
	return runInNewContext( `${ functions }\n({ canUpdateLive, isSafeLiveValue, getCssVarNames })`, {
		livePreview: {
			settings: new Set( [
				'title_color', 'field_font_size', 'title_size', 'field_height', 'submit_width', 'submit_height',
				'border_radius', 'field_border_width', 'border_width_error'
			] ),
			baseFontSizeSettings: new Set( [ 'field_font_size', 'title_size' ] )
		},
		getCssVarName: key => `--${ key.replace( /_/g, '-' ) }`
	} );
}

/**
 * Load preview updates with observable rendering and request scheduling.
 *
 * @return {Object} The preview state and update function.
 */
function loadPreview() {
	const preview = {
		values: { title_color: '#000' },
		renders: 0,
		requests: 0,
		rechecks: [],
		ajax: [],
		abortedRequests: [],
		responses: [],
		vars: new Map()
	};
	preview.livePreview = {
		settings: new Set( [ 'title_color' ] ),
		colorSettings: new Set( [ 'title_color' ] ),
		baseFontSizeSettings: new Set(),
		values: { ...preview.values },
		vars: preview.vars,
		updateCount: 0
	};
	const jQuery = () => ( { serializeArray: () => [] } );
	jQuery.ajax = options => {
		preview.ajax.push( options );
		return {
			abort: () => {
				preview.abortedRequests.push( options );
				options.error( null, 'abort' );
			}
		};
	};
	const requestState = 'let stylingRequest = 0; let pendingStylingRequest = null;';
	[ preview.update, preview.changeStyling ] = runInNewContext( `${ requestState }\n${ functions }\n[ updatePreview, changeStyling ]`, {
		livePreview: preview.livePreview,
		jQuery,
		ajaxurl: '',
		frmGlobal: {},
		getStyleInputs: () => [],
		handleChangeStylingSuccess: ( css, updateCount ) => preview.responses.push( { css, updateCount } ),
		setSelectPlaceholderColor: () => {},
		getStyleSettingValues: () => preview.values,
		getCssVarName: key => key,
		getCssVarNames: key => [ key ],
		prepareLiveValue: ( key, value ) => value,
		renderLiveVars: () => preview.renders++,
		debouncedChangeStyling: () => preview.requests++,
		queueMicrotask: callback => preview.rechecks.push( callback )
	} );
	return preview;
}

test( 'each intermediate local value renders immediately without scheduling a request', () => {
	const preview = loadPreview();
	for ( const color of [ '#123', '#456', '#789' ] ) {
		preview.values = { title_color: color };
		preview.update();
		assert.equal( preview.vars.get( 'title_color' ).value, color );
	}
	assert.equal( preview.renders, 3 );
	assert.equal( preview.requests, 0 );
	assert.equal( preview.rechecks.length, 0 );
} );

test( 'mixed changes render local values while scheduling server CSS for the rest', () => {
	const preview = loadPreview();
	preview.values = { title_color: '#abc', custom_setting: '12px' };
	preview.update();
	assert.equal( preview.vars.get( 'title_color' ).value, '#abc' );
	assert.equal( preview.vars.has( 'custom_setting' ), false );
	assert.equal( preview.renders, 1 );
	assert.equal( preview.requests, 1 );
} );

test( 'late component values render in a microtask without a debounce or repeated rechecks', () => {
	const preview = loadPreview();
	preview.update();
	assert.equal( preview.rechecks.length, 1 );
	preview.values = { title_color: '#abc' };
	preview.rechecks.shift()();
	assert.equal( preview.vars.get( 'title_color' ).value, '#abc' );
	assert.equal( preview.rechecks.length, 0 );
	preview.update();
	preview.rechecks.shift()();
	assert.equal( preview.rechecks.length, 0 );
} );

test( 'safe CSS values can update live', () => {
	const { isSafeLiveValue } = loadDecisions();
	for ( const value of [ '#abc', 'abcdef', '0', '12px', ' 1.5rem ', '10px 20px', '100%',
		'rgb(10, 20, 30)', 'rgba(0, 0, 0, 0.5)', 'hsl(120, 50%, 50%)',
		'hsla(120, 50%, 50%, 0.5)', 'hwb(120 0% 0%)', 'var(--title-color)',
		'calc(100% - (2 * 1rem))' ] ) {
		assert.equal( isSafeLiveValue( value ), true, value );
	}
} );

test( 'missing, empty and non-string values require server CSS', () => {
	const { isSafeLiveValue } = loadDecisions();
	for ( const value of [ undefined, null, false, true, 0, 12, [], {}, '', ' \t\n ' ] ) {
		assert.equal( isSafeLiveValue( value ), false, String( value ) );
	}
} );

test( 'values changed by server sanitization require server CSS', () => {
	const { isSafeLiveValue } = loadDecisions();
	for ( const character of [ '{', '}', '[', ']', ';', '<', '>', '&', '"', "'", '\\' ] ) {
		assert.equal( isSafeLiveValue( `red${ character }` ), false, character );
	}
	for ( const value of [ '%3c', '%3C', 'red%00', 'function(test)', 'FUNCTION(test)',
		'rgb(1, 2, 3', 'red)', 'calc((1px)' ] ) {
		assert.equal( isSafeLiveValue( value ), false, value );
	}
} );

test( 'only allowlisted settings with safe submitted values update live', () => {
	const { canUpdateLive } = loadDecisions();
	assert.equal( canUpdateLive( 'title_color', { title_color: '#abc' }, { title_color: '#000' } ), true );
	assert.equal( canUpdateLive( 'style_name', { style_name: 'Example' }, { style_name: 'Old' } ), false );
	assert.equal( canUpdateLive( 'custom_setting', { custom_setting: '12px' }, { custom_setting: '10px' } ), false );
	assert.equal( canUpdateLive( 'title_color', {}, { title_color: '#000' } ), false );
	assert.equal( canUpdateLive( 'title_color', { title_color: '' }, { title_color: '#000' } ), false );
	assert.equal( canUpdateLive( 'title_color', { title_color: 'red; color: blue' }, { title_color: '#000' } ), false );
} );

test( 'a change to or from an empty value requires server CSS', () => {
	const { canUpdateLive } = loadDecisions();
	assert.equal( canUpdateLive( 'title_color', { title_color: '#abc' }, { title_color: '' } ), false );
	assert.equal( canUpdateLive( 'title_color', { title_color: '#abc' }, {} ), false );
	assert.equal( canUpdateLive( 'title_color', { title_color: '' }, { title_color: '#abc' } ), false );
	assert.equal( canUpdateLive( 'title_color', { title_color: '#abc' }, { title_color: '#def' } ), true );
} );

test( 'auto heights and widths require server CSS because the template switches branches', () => {
	const { canUpdateLive } = loadDecisions();
	for ( const key of [ 'field_height', 'submit_width', 'submit_height' ] ) {
		assert.equal( canUpdateLive( key, { [ key ]: 'auto' }, { [ key ]: '32px' } ), false, `${ key } to auto` );
		assert.equal( canUpdateLive( key, { [ key ]: ' auto ' }, { [ key ]: '32px' } ), false, `${ key } to padded auto` );
		assert.equal( canUpdateLive( key, { [ key ]: '40px' }, { [ key ]: 'auto' } ), false, `${ key } from auto` );
		assert.equal( canUpdateLive( key, { [ key ]: '40px' }, { [ key ]: '32px' } ), true, `${ key } between sizes` );
	}
	assert.equal( canUpdateLive( 'title_color', { title_color: 'auto' }, { title_color: '#abc' } ), true );
} );

test( 'settings the field shape overrides require server CSS', () => {
	const { canUpdateLive } = loadDecisions();
	const check = ( key, shape ) => canUpdateLive(
		key,
		{ [ key ]: '5px', field_shape_type: shape },
		{ [ key ]: '4px', field_shape_type: shape }
	);
	for ( const shape of [ 'circle', 'regular', 'underline' ] ) {
		assert.equal( check( 'border_radius', shape ), false, `border_radius with ${ shape }` );
	}
	assert.equal( check( 'border_radius', 'rounded_corner' ), true );
	assert.equal( check( 'border_radius', '' ), true );
	for ( const key of [ 'field_border_width', 'border_width_error' ] ) {
		assert.equal( check( key, 'underline' ), false, `${ key } with underline` );
		assert.equal( check( key, 'circle' ), true, `${ key } with circle` );
		assert.equal( check( key, '' ), true, `${ key } without a shape` );
	}
} );

test( 'field width also sets the auto width variable unless automatic width is on', () => {
	const { getCssVarNames } = loadDecisions();
	assert.deepEqual( [ ...getCssVarNames( 'field_width', { auto_width: '0' } ) ], [ '--field-width', '--auto-width' ] );
	assert.deepEqual( [ ...getCssVarNames( 'field_width', {} ) ], [ '--field-width', '--auto-width' ] );
	assert.deepEqual( [ ...getCssVarNames( 'field_width', { auto_width: '1' } ) ], [ '--field-width' ] );
	assert.deepEqual( [ ...getCssVarNames( 'title_color', { auto_width: '0' } ) ], [ '--title-color' ] );
} );

test( 'scaled font sizes require server CSS when base font size is enabled', () => {
	const { canUpdateLive } = loadDecisions();
	for ( const useBaseFontSize of [ '1', 'true', 'on' ] ) {
		const values = {
			base_font_size: '16px',
			use_base_font_size: useBaseFontSize,
			field_font_size: '20px',
			title_size: '24px',
			title_color: '#abc'
		};
		assert.equal( canUpdateLive( 'field_font_size', values, values ), false );
		assert.equal( canUpdateLive( 'title_size', values, values ), false );
		assert.equal( canUpdateLive( 'title_color', values, values ), true );
	}
} );

test( 'font sizes update live when base font size is absent or disabled', () => {
	const { canUpdateLive } = loadDecisions();
	for ( const baseFontSize of [ undefined, '', '0' ] ) {
		const values = { field_font_size: '20px', base_font_size: baseFontSize, use_base_font_size: '1' };
		assert.equal( canUpdateLive( 'field_font_size', values, values ), true );
	}
	for ( const useBaseFontSize of [ undefined, '', '0', 'false' ] ) {
		const values = { field_font_size: '20px', base_font_size: '16px', use_base_font_size: useBaseFontSize };
		assert.equal( canUpdateLive( 'field_font_size', values, values ), true );
	}
} );

test( 'partial hex colors typed by hand wait until the color is complete', () => {
	const preview = loadPreview();
	for ( const color of [ '#', '#1', '#12', '#1234', '#12345', '1' ] ) {
		preview.values = { title_color: color };
		preview.update( false, true );
	}
	assert.equal( preview.renders, 0 );
	assert.equal( preview.requests, 0 );
	assert.equal( preview.livePreview.values.title_color, '#000' );

	for ( const color of [ '#123', '#123456', '12345678' ] ) {
		preview.values = { title_color: color };
		preview.update( false, true );
		assert.equal( preview.vars.get( 'title_color' ).value, color );
	}
	assert.equal( preview.renders, 3 );
} );

test( 'clearing a color or leaving a partial hex color still updates the preview', () => {
	const preview = loadPreview();
	preview.values = { title_color: '' };
	preview.update( false, true );
	assert.equal( preview.requests, 1 );

	// A color set after an empty value needs the server, since the template skips some rules for empty values.
	preview.values = { title_color: '#34' };
	preview.update();
	assert.equal( preview.requests, 2 );
	assert.equal( preview.vars.has( 'title_color' ), false );

	preview.values = { title_color: '#12' };
	preview.update();
	assert.equal( preview.vars.get( 'title_color' ).value, '#12' );
	assert.equal( preview.requests, 2 );
} );

test( 'a failed styling request makes the next change send every setting again', () => {
	const preview = loadPreview();
	preview.values = { title_color: '#000', custom_setting: '70px' };
	preview.update();
	assert.equal( preview.requests, 1 );

	preview.changeStyling();
	preview.ajax[ 0 ].error();

	preview.values = { title_color: '#abc', custom_setting: '70px' };
	preview.update();
	assert.equal( preview.requests, 2 );
	// The previous values are unknown after a failure, so the server CSS shows this change.
	assert.equal( preview.vars.has( 'title_color' ), false );

	preview.values = { title_color: '#def', custom_setting: '70px' };
	preview.update();
	assert.equal( preview.requests, 2 );
	assert.equal( preview.vars.get( 'title_color' ).value, '#def' );
} );

test( 'outdated styling responses cannot overwrite a newer preview', () => {
	const preview = loadPreview();
	preview.changeStyling();
	preview.livePreview.updateCount = 1;
	preview.changeStyling();
	assert.deepEqual( preview.abortedRequests, [ preview.ajax[ 0 ] ] );
	preview.ajax[ 1 ].success( 'new CSS' );
	preview.ajax[ 0 ].success( 'old CSS' );
	assert.equal( preview.responses.length, 1 );
	assert.equal( preview.responses[ 0 ].css, 'new CSS' );
	assert.equal( preview.responses[ 0 ].updateCount, 1 );
} );

test( 'only bare hex colors get a hash in the live preview', () => {
	const helper = styler.find( node => node.type === 'FunctionDeclaration' && node.id.name === 'addColorHash' );
	const prepare = editor.body.body.find( node => node.type === 'FunctionDeclaration' && node.id.name === 'prepareLiveValue' );
	const prepareLiveValue = runInNewContext(
		`${ source.slice( helper.start, helper.end ) }\n${ source.slice( prepare.start, prepare.end ) }\nprepareLiveValue`,
		{ livePreview: { colorSettings: new Set( [ 'title_color' ] ) } }
	);
	for ( const [ value, expected ] of [
		[ '344054', '#344054' ], [ ' fff ', '#fff' ], [ 'ffff', '#ffff' ], [ 'ff000080', '#ff000080' ],
		[ '#344054', '#344054' ], [ 'transparent', 'transparent' ], [ 'rgba(0, 0, 0, 0.5)', 'rgba(0, 0, 0, 0.5)' ],
		[ 'hwb(120 0% 0%)', 'hwb(120 0% 0%)' ], [ 'var(--x)', 'var(--x)' ], [ '12345', '12345' ], [ 'abcdeg', 'abcdeg' ]
	] ) {
		assert.equal( prepareLiveValue( 'title_color', value ), expected, value );
	}
	assert.equal( prepareLiveValue( 'field_font_size', ' 12px ' ), '12px' );
	assert.equal( prepareLiveValue( 'field_font_size', 'fff' ), 'fff' );
} );
