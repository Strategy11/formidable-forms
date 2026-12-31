/* eslint-disable sonarjs/code-eval -- The test runs the checked-in frontend script in a fixture context. */
import assert from 'node:assert/strict';
import { readFileSync } from 'node:fs';
import { test } from 'node:test';
import { runInNewContext } from 'node:vm';
import { parseSync } from '@babel/core';

const source = readFileSync( new URL( '../../js/formidable.js', import.meta.url ), 'utf8' );
const ast = parseSync( source, { configFile: false, babelrc: false } );
const frontend = ast.program.body.find( node => node.id?.name === 'frmFrontFormJS' );
const names = [ 'preparePrice', 'getRegexForPrice', 'findDecimalPosition' ];
const functions = names.map( name => {
	const declaration = frontend.body.body.find( node => node.id?.name === name );
	assert.ok( declaration, `${ name } must exist in the frontend` );
	return source.slice( declaration.start, declaration.end );
} ).join( '\n' );

const { preparePrice } = runInNewContext( `${ functions }\n({ preparePrice });` );

// Shared with tests/phpunit/misc/test_FrmCurrencyHelper.php so the browser and
// FrmCurrencyHelper::prepare_price() keep parsing every price the same way.
const fixture = JSON.parse(
	readFileSync( new URL( '../phpunit/fixtures/currency/prepare-price.json', import.meta.url ), 'utf8' )
);

test( 'preparePrice matches FrmCurrencyHelper::prepare_price for every shared fixture row', () => {
	assert.ok( fixture.length > 0 );

	for ( const row of fixture ) {
		const currency = {
			thousand_separator: row.thousand_separator,
			decimal_separator: row.decimal_separator,
			decimals: row.decimals
		};

		assert.equal(
			preparePrice( row.price, currency ),
			row.expected,
			`${ row.currency } price "${ row.price }"`
		);
	}
} );

test( 'preparePrice returns 0 when there is nothing to parse', () => {
	const usd = { thousand_separator: ',', decimal_separator: '.' };

	assert.equal( preparePrice( '', usd ), 0 );
	assert.equal( preparePrice( 'abc', usd ), 0 );
} );

test( 'preparePrice reads a number as a plain number', () => {
	const eur = { thousand_separator: '.', decimal_separator: ',' };

	assert.equal( preparePrice( 12.5, eur ), '12.5' );
	assert.equal( preparePrice( 1030.21, eur ), '1030.21' );
} );
