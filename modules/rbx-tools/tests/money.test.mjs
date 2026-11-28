// Fisch money spots: money-spots.js compute() against the vectors written by money-make-vectors.py
// from the real CSVs (path in MONEY_VECTORS); money.test.php checks the PHP twin against the same
// file. Then band() and texts() on a small hand-made set.
import { test } from 'node:test';
import assert from 'node:assert/strict';
import { readFileSync } from 'node:fs';
import { compute, texts, band } from '../assets/js/money-spots.js';

const v = JSON.parse( readFileSync( process.env.MONEY_VECTORS, 'utf8' ) );

test( `compute: ${ v.cases.length } real rod, mode and condition picks`, () => {
	for ( const c of v.cases ) {
		const r = compute( v.data, c.pick );
		assert.deepEqual( { spots: r.rows.map( ( x ) => x.spot ), rows: r.rows.slice( 0, 12 ), steady: r.steady, top: r.top }, c.expect, JSON.stringify( c.pick ) );
	}
} );

test( 'band(): wiki luck bands', () => {
	assert.equal( band( null ), '' );
	assert.equal( band( 49 ), 'low' );
	assert.equal( band( 50 ), 'medium' );
	assert.equal( band( 85 ), 'decent' );
	assert.equal( band( 145 ), 'decent' );
	assert.equal( band( 146 ), 'high' );
} );

const t = {
	steady: 'S:%1$s:%2$s', no_steady: 'NS', top: 'T:%1$s:%2$s:%3$s', top_bait: 'BAIT', no_top: 'NT', no_rod: 'NR',
	luck_low: 'LOW:%1$s:%2$s', luck_medium: 'MED:%1$s:%2$s', luck_decent: 'DEC:%1$s:%2$s', luck_high: 'HIGH:%1$s:%2$s',
	rod_tba: 'RT:%s', kg_tba: 'KT', blocked: 'BL:%s', few: 'FEW', tba: 'TBA',
};
const data = {
	spots: [ { name: 'Bay' }, { name: 'Cave' } ],
	fish: [
		{ name: 'Carp', url: '', ro: 2, l: [ 0, 1 ], time: [], weather: [], season: [], mn: 1, bs: false, v: 100 },
		{ name: 'Perch', url: '', ro: 3, l: [ 0 ], time: [], weather: [], season: [], mn: 2, bs: false, v: 300 },
		{ name: 'Whale', url: '/w', ro: 8, l: [ 1 ], time: [ 'Night' ], weather: [], season: [], mn: 5000, bs: true, v: 90000 },
	],
	rods: [ { name: 'Small', luck: 20, lure: 0, kg: 100, inf: false }, { name: 'Big', luck: 300, lure: 50, kg: null, inf: true }, { name: 'Odd', luck: null, lure: 1, kg: null, inf: false } ],
};

test( 'texts(): spots, max kg, luck band and conditions', () => {
	let x = texts( compute( data, { rod: 0, mode: 'steady', time: '', weather: '', season: '' } ), data, t, 'en', null );
	assert.equal( x.steady, 'S:Bay:200' );
	assert.equal( x.top, 'T:Bay:Perch:300' );
	assert.equal( x.rod, 'LOW:Small:20% BL:100 kg' );
	assert.equal( x.rows[ 1 ].blocked, '1' );
	assert.equal( x.rows[ 1 ].steady, 'FEW' );
	x = texts( compute( data, { rod: 1, mode: 'top', time: '', weather: '', season: '' } ), data, t, 'en', null );
	assert.equal( x.top, 'T:Cave:Whale:90K BAIT' );
	assert.equal( x.rows[ 0 ].name, 'Cave' );
	assert.equal( x.rows[ 0 ].url, '/w' );
	assert.equal( x.rod, 'HIGH:Big:300%' );
	x = texts( compute( data, { rod: 2, mode: 'top', time: 'Day', weather: '', season: '' } ), data, t, 'en', null );
	assert.equal( x.rod, 'RT:Odd KT' );
	assert.equal( x.top, 'T:Bay:Perch:300' );
	x = texts( compute( data, { rod: -1, mode: 'steady', time: '', weather: '', season: '' } ), data, t, 'en', null );
	assert.equal( x.rod, 'NR' );
} );
