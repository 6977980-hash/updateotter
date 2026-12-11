// Treadmill and trail optimizer rules (speed-upgrades.js; SpeedUpgrades.php is its twin, checked by
// speed-upgrades.test.php). Run: node --test modules/rbx-tools/tests/speed-upgrades.test.mjs
import { test } from 'node:test';
import assert from 'node:assert/strict';
import { compute, steps } from '../assets/js/speed-upgrades.js';

const data = {
	treadmills: [
		{ name: 'Base', slug: 'base', step: 2, price: 0 },
		{ name: 'Sci', slug: 'sci', step: 5, price: 15000 },
		{ name: 'Flame', slug: 'flame', step: 12, price: 250000 },
	],
	trails: [
		{ name: 'No trail', slug: 'none', mult: 1, price: 0 },
		{ name: 'Grey', slug: 'grey', mult: 1.5, price: 100 },
		{ name: 'Green', slug: 'green', mult: 2, price: 5000 },
	],
	zones: [
		{ name: 'Forest', speed: 0 },
		{ name: 'Lake', speed: 900 },
		{ name: 'Desert', speed: 10000 },
	],
};

test( 'steps round up, but an exact fit is not rounded up', () => {
	assert.equal( steps( 900, 2 ), 450 );
	assert.equal( steps( 901, 2 ), 451 );
	assert.equal( steps( 0, 2 ), 0 );
	assert.equal( steps( -5, 2 ), 0 );
} );

test( 'speed per step = treadmill × trail; goal = next biome', () => {
	const r = compute( data, 0, 0, 0, 1, -1, null );
	assert.equal( r.per, 3 );
	assert.equal( data.zones[ r.zone ].name, 'Lake' );
	assert.equal( r.now, 300 );
} );

test( 'best buy is the affordable upgrade with the most Speed per step', () => {
	// 6,000 Cash: Grey (×1.5 → 3) and Green (×2 → 4) are affordable, Sci (5) is not.
	const r = compute( data, 6000, 0, 0, 0, -1, 1000 );
	assert.equal( r.opts[ r.best ].name, 'Green' );
	assert.equal( r.opts[ r.best ].steps, 225 );
	assert.equal( r.opts[ r.best ].saved, 450 - 225 );
	// Next to save for: the cheapest one still out of reach, with time to afford from income.
	assert.equal( r.opts[ r.save ].name, 'Sci' );
	assert.equal( r.opts[ r.save ].wait, 9 );
} );

test( 'no income typed: no time to afford; nothing affordable: no best buy', () => {
	const r = compute( data, 0, 0, 0, 0, -1, null );
	assert.equal( r.best, null );
	assert.equal( r.opts[ r.save ].name, 'Grey' );
	assert.equal( r.opts[ r.save ].wait, null );
} );

test( 'a chosen biome goal and the per-biome table', () => {
	const r = compute( data, 0, 1000, 1, 2, 2, null );
	assert.equal( r.per, 10 );
	assert.equal( r.gap, 9000 );
	assert.equal( r.now, 900 );
	assert.deepEqual( r.zones.map( ( z ) => z.i ), [ 2 ] );
	// Goal already reached.
	const s = compute( data, 0, 1000, 0, 0, 1, null );
	assert.equal( s.gap, 0 );
	assert.equal( s.now, 0 );
} );

test( 'top of both lines: nothing left to buy', () => {
	const r = compute( data, 1e9, 0, 2, 2, -1, null );
	assert.equal( r.opts.length, 0 );
	assert.equal( r.best, null );
	assert.equal( r.save, null );
} );
