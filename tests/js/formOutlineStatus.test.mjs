/* oxlint-disable import/no-nodejs-modules -- Tests run with the Node test runner. */
import assert from 'node:assert/strict';
import { test } from 'node:test';
import { announceStatus } from '../../js/src/admin/formOutlineModel.js';

/**
 * A live region that counts how often its text is written.
 *
 * @return {Object} The live region.
 */
function liveRegion() {
	let text = '';
	return {
		writes: 0,
		get textContent() {
			return text;
		},
		set textContent( value ) {
			this.writes++;
			text = value;
		},
	};
}

test( 'the outline status is only written when its message changes', () => {
	const status = liveRegion();

	announceStatus( status, '3 pages' );
	announceStatus( status, '3 pages' );
	announceStatus( status, '3 pages' );

	assert.equal( status.textContent, '3 pages' );
	assert.equal( status.writes, 1 );

	announceStatus( status, '4 pages' );

	assert.equal( status.textContent, '4 pages' );
	assert.equal( status.writes, 2 );
} );
