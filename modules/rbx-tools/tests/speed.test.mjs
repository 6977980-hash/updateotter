// Speed calculator rules (speed.js; SpeedCalculator::compute() is its twin). UO2-09 (2026-12-08):
// a live event biome counts as a biome you can reach, and bad input never yields a result.
// Run: node --test modules/rbx-tools/tests/speed.test.mjs
import { test } from 'node:test';
import assert from 'node:assert/strict';
import { compute } from '../assets/js/speed.js';
import { parseNumber } from '../assets/js/parse-input.js';

const data = {
	zones: [
		{ name: 'Forest', speed: 0 },
		{ name: 'Lake', speed: 900 },
		{ name: 'Alien Planet', speed: 250e9 },
		{ name: 'Tundra (event)', speed: 300e9 },
	],
	eggs: [
		{ name: 'Big Egg', zone: 2, reward: 1e9 },
		{ name: 'Lake Egg', zone: 1, reward: 100 },
		{ name: 'Forest Egg', zone: 0, reward: 10 },
	],
};

test( 'farthest and next biome', () => {
	const r = compute( data, 1000, 5 );
	assert.equal( r.far, 'Lake' );
	assert.equal( r.next.name, 'Alien Planet' );
	assert.equal( r.gap, 250e9 - 1000 );
	assert.deepEqual( r.eggs.map( ( e ) => e.name ), [ 'Lake Egg', 'Forest Egg' ] );
	assert.equal( r.eggs[ 0 ].need, Math.ceil( ( 250e9 - 1000 ) / 100 ) );
} );

test( '250B does not reach the event biome; 300B does', () => {
	const a = compute( data, 250e9, 5 );
	assert.equal( a.far, 'Alien Planet' );
	assert.equal( a.next.name, 'Tundra (event)' );
	assert.equal( a.gap, 50e9 );
	const b = compute( data, 300e9, 5 );
	assert.equal( b.far, 'Tundra (event)' );
	assert.equal( b.next, null );
} );

test( 'bad input is rejected before compute()', () => {
	for ( const [ v, code ] of [ [ '-5', 'negative' ], [ 'abc', 'invalid' ], [ '1e9', 'invalid' ], [ '', 'empty' ] ] ) {
		const p = parseNumber( v, 'en', null, '', { max: 1e21 } );
		assert.equal( p.ok, false, v );
		assert.equal( p.error, code, v );
	}
	assert.equal( parseNumber( '250B', 'en', null, '', { max: 1e21 } ).value, 250e9 );
} );
