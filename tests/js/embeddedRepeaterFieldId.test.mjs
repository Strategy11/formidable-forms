/* oxlint-disable import/no-nodejs-modules -- Tests run with the Node test runner. */
/* eslint-disable sonarjs/code-eval -- The test loads the checked-in frontend bundle. */
import assert from 'node:assert/strict';
import { readFileSync } from 'node:fs';
import { test } from 'node:test';
import { runInNewContext } from 'node:vm';

for ( const script of [ 'formidable.js', 'formidable.min.js' ] ) {
	test( `field IDs in ${ script }`, () => {
		const window = {};
		const document = { querySelector: selector => selector.includes( 'item_meta[10][form]' ) };
		function jQuery() {
			return { ready() {} };
		}
		runInNewContext( readFileSync( new URL( `../../js/${ script }`, import.meta.url ), 'utf8' ), { window, document, jQuery } );

		for ( const [ path, id, fullId ] of [
			[ '[30]', '30', '30' ],
			[ '[10][i2][30][]', '30', '30-10-i2' ],
			[ '[10][i2][other][30]', '30', '30-10-i2' ]
		] ) {
			const field = {
				name: `item_meta${ path }`,
				closest: () => null
			};
			assert.equal( window.frmFrontForm.getFieldId( field, false ), id, path );
			assert.equal( window.frmFrontForm.getFieldId( field, true ), fullId, path );
		}
		const field = { name: 'item_meta[30]' };
		window.frmProForm = {};
		assert.equal( window.frmFrontForm.getFieldId( field ), '30' );
		window.frmProForm.getEmbeddedRepeaterFieldId = () => 0;
		assert.equal( window.frmFrontForm.getFieldId( field ), 0 );
	} );
}
