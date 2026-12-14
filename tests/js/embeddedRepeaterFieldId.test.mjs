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

		for ( const [ path, id, fullId, subfield ] of [
			[ '[30]', '30', '30' ],
			[ '[10][i2][30][]', '30', '30-10-i2' ],
			[ '[10][i2][other][30]', '30', '30-10-i2' ],
			[ '[10][0][20][i2][30][]', '30', '30-20-i2' ],
			[ '[10][0][20][47][30][first]', '30', '30-20-47-first', 'first' ],
			[ '[10][0][20][i3][other][30]', '30', '30-20-i3' ],
			[ '[10][0][20][i3][other]', 0, 0 ],
			[ '[10][0][20][form]', 0, 0 ],
			[ '[10][0][20][row_ids][]', 0, 0 ],
			[ '[10][0][20][i3][form]', 0, 0 ],
			[ '[10][0][20][i3][row_ids][]', 0, 0 ]
		] ) {
			const field = {
				name: 'item_meta' + path,
				closest: selector => subfield && selector === '[data-sub-field-name]' ? { getAttribute: () => subfield } : null
			};
			assert.equal( window.frmFrontForm.getFieldId( field, false ), id, path );
			assert.equal( window.frmFrontForm.getFieldId( field, true ), fullId, path );
		}
	} );
}
