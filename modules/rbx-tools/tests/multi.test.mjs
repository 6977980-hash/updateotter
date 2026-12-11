// "Total for several pets" (Phase 5 T02): the pure helpers of multi.js.
import { test } from 'node:test';
import assert from 'node:assert/strict';
import { encodeRow, decodeRow, total } from '../assets/js/multi.js';

const inputs = [
	{ key: 'pet', type: 'ref' },
	{ key: 'mutation', type: 'ref', optional: true },
	{ key: 'weight', type: 'number', optional: true },
	{ key: 'count', type: 'number', integer: true },
];

test( 'encodeRow / decodeRow round trip, empty parts kept', () => {
	const s = encodeRow( { pet: 'shark', mutation: '', weight: null, count: 3 }, inputs );
	assert.equal( s, 'shark~~~3' );
	assert.deepEqual( decodeRow( s, inputs ), { pet: 'shark', mutation: '', weight: '', count: '3' } );
	assert.equal( encodeRow( { pet: 'a~b', mutation: 'golden', weight: 12.5, count: 1 }, inputs ), 'ab~golden~12.5~1' );
	assert.equal( decodeRow( 'shark~3', inputs ), null );
} );

test( 'total(): sums rows, applies the pass, worst state wins', () => {
	assert.deepEqual( total( [ { v: 100, count: 1 }, { v: 250, count: 2 } ], 1 ), { state: 'ok', value: 350, pets: 3 } );
	assert.deepEqual( total( [ { v: 100, count: 1 }, { v: 250, count: 2 } ], 2 ), { state: 'ok', value: 700, pets: 3 } );
	assert.equal( total( [ { v: 100, count: 1 }, { na: 'state_m', count: 1 } ], 2 ).state, 'na' );
	assert.equal( total( [ { waiting: true, count: 1 }, { na: 'x', count: 1 } ], 1 ).state, 'waiting' );
	assert.equal( total( [ { bad: true, count: NaN }, { waiting: true, count: 1 } ], 1 ).state, 'bad' );
	assert.equal( total( [ { v: 5, count: 1 } ], 0 ).value, 5 );
} );
