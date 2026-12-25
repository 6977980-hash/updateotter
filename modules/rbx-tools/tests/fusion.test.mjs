// Fusion planner: fusion.js compute() against fusion-vectors.json (written by
// fusion-make-vectors.py from the real recipes plus edge cases). fusion.test.php checks the PHP twin
// against the same file, so the two can never drift apart.
import { test } from 'node:test';
import assert from 'node:assert/strict';
import { readFileSync } from 'node:fs';
import { dirname, join } from 'node:path';
import { fileURLToPath } from 'node:url';
import { compute, statusText, changeText, changeLines } from '../assets/js/fusion.js';

const here = dirname( fileURLToPath( import.meta.url ) );
const cases = JSON.parse( readFileSync( join( here, 'fusion-vectors.json' ), 'utf8' ) );

for ( const c of cases ) {
	test( `compute: ${ c.name }`, () => {
		assert.deepEqual( compute( c.data, c.owned ), c.expect );
	} );
}

test( 'texts', () => {
	const t = { ready: 'R', ready_n: 'R %s', need_1: 'N1', need_n: 'N %s', gain: '+%s', loss: '-%s', unknown: '?', slot_0: 'S0', slot_1: 'S1', need_any: 'ANY', slot_n: 'S %s', worth: 'W %s' };
	const num = String;
	const fmt = String;
	assert.equal( statusText( { ready: true, times: 3, missing: [] }, t, num ), 'R 3' );
	assert.equal( statusText( { ready: false, times: 0, missing: [ { need: 2 }, { need: 1 } ] }, t, num ), 'N 3' );
	assert.equal( changeText( { change: -5, slots: 2 }, fmt, t, num ), '-5 S 2 W 5' );
	assert.equal( changeText( { change: 0, slots: 1 }, fmt, t, num ), '+0 S1' );
	assert.equal( changeText( { change: null, slots: 1 }, fmt, t, num ), '? S1' );
	assert.equal( changeText( { change: 5, slots: 0 }, fmt, t, num ), '+5 S0' );
	assert.equal( changeText( { change: -5, slots: 0 }, fmt, t, num ), '-5 S0' );
	assert.equal( statusText( { ready: false, times: 0, any: true, missing: [ { need: 1 }, { need: 1 } ] }, t, num ), 'ANY' );
} );

test( 'the real recipes: Aetheron and Equinox show both results, one pet is enough', () => {
	const real = cases.find( ( c ) => c.name.startsWith( 'real 0' ) ).data;
	const r = compute( real, [] );
	const by = Object.fromEntries( r.rows.map( ( x ) => [ real.recipes[ x.recipe ].name, x ] ) );
	assert.deepEqual( [ by.Aetheron.change, by.Aetheron.slots, by.Aetheron.both ], [ 1.9e9, 0, { change: -3.1e9, slots: 1 } ] );
	assert.deepEqual( [ by.Equinox.change, by.Equinox.slots, by.Equinox.both ], [ 5e8, 0, { change: -8e8, slots: 1 } ] );
	assert.deepEqual( [ by.Xenorath.change, by.Xenorath.both, by[ 'Spirit World Guardian' ].change, by[ 'Spirit World Guardian' ].both ], [ 4e9, null, 5e9, null ] );
	const t = { gain: '+%s', loss: '-%s', slot_0: 'S0', slot_1: 'S1', worth: 'W %s', with_partner: 'P: %s', give_both: 'B: %s' };
	assert.deepEqual( changeLines( by.Equinox, String, t, String ), [ 'P: +500000000 S0', 'B: -800000000 S1 W 800000000' ] );
	const own = real.pets.map( ( p ) => ( p.name === 'ArchAngel' ? 1 : 0 ) );
	assert.equal( compute( real, own ).rows.find( ( x ) => real.recipes[ x.recipe ].name === 'Aetheron' ).ready, true );
} );
