// Speed calculator rules (speed.js; SpeedCalculator::compute() is its twin). UO2-09 (2026-12-08):
// bad input never yields a result.
// Run: node --test modules/rbx-tools/tests/speed.test.mjs
import { test } from 'node:test';
import assert from 'node:assert/strict';
import { compute, zoneReach } from '../assets/js/speed.js';
import { parseNumber } from '../assets/js/parse-input.js';

const data = {
	zones: [
		{ name: 'Forest', speed: 0 },
		{ name: 'Lake', speed: 900 },
		{ name: 'Alien Planet', speed: 150e9 },
		{ name: 'Tundra (event)', speed: 300e9, event: true },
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
	assert.equal( r.gap, 150e9 - 1000 );
	assert.deepEqual( r.eggs.map( ( e ) => e.name ), [ 'Lake Egg', 'Forest Egg' ] );
	assert.equal( r.eggs[ 0 ].need, Math.ceil( ( 150e9 - 1000 ) / 100 ) );
} );

test( 'F1: an event biome is never the farthest or the next biome', () => {
	const before = compute( data, 149.99e9, 5 );
	assert.equal( before.far, 'Lake' );
	assert.equal( before.next.name, 'Alien Planet' );
	for ( const speed of [ 150e9, 299.99e9, 300e9, 400e9 ] ) {
		const r = compute( data, speed, 5 );
		assert.equal( r.far, 'Alien Planet', String( speed ) );
		assert.equal( r.next, null, String( speed ) );
		assert.equal( r.gap, 0 );
		assert.equal( r.eggs[ 0 ].need, null );
	}
} );

test( 'F1: the event row has the same event text at every Speed', () => {
	const t = { yes: 'Yes', no: 'Not yet', event: 'Event only' };
	const [ , , alien, tundra ] = data.zones;
	for ( const speed of [ 0, 10000, 299.99e9, 300e9, 400e9 ] ) {
		assert.equal( zoneReach( tundra, speed, t ), t.event, String( speed ) );
	}
	assert.equal( zoneReach( alien, 149.99e9, t ), t.no );
	assert.equal( zoneReach( alien, 150e9, t ), t.yes );
} );

test( 'bad input is rejected before compute()', () => {
	for ( const [ v, code ] of [ [ '-5', 'negative' ], [ 'abc', 'invalid' ], [ '1e9', 'invalid' ], [ '', 'empty' ] ] ) {
		const p = parseNumber( v, 'en', null, '', { max: 1e21 } );
		assert.equal( p.ok, false, v );
		assert.equal( p.error, code, v );
	}
	assert.equal( parseNumber( '250B', 'en', null, '', { max: 1e21 } ).value, 250e9 );
} );
