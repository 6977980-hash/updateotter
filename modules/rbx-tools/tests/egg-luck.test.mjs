// Egg luck rules (egg-luck.js; EggLuck.php is its twin and is checked against it in the browser).
// Run: node --test modules/rbx-tools/tests/egg-luck.test.mjs
import { test } from 'node:test';
import assert from 'node:assert/strict';
import { spawns, after, compute, oneIn, count } from '../assets/js/egg-luck.js';

const t = { one_in_pct: '1 in %1$s (%2$s)', egg_one: '1 egg', eggs_n: '%s eggs', never: 'Never', unknown: 'Unknown' };

test( 'spawns(): smallest egg count that reaches the chance', () => {
	assert.equal( spawns( 1 / 450, 0.5 ), 312 );
	assert.equal( spawns( 1 / 450, 0.9 ), 1036 );
	assert.equal( spawns( 1 / 450, 0.99 ), 2071 );
	assert.equal( spawns( 0.5, 0.5 ), 1 );
	assert.equal( spawns( 0.5, 0.75 ), 2 );
	assert.equal( spawns( 1, 0.99 ), 1 );
	assert.equal( spawns( 0, 0.5 ), null );
	// Every answer really reaches the line, and one egg fewer does not.
	for ( const p of [ 0.34, 0.04, 0.0057, 0.0002, 0.0000224 ] ) {
		for ( const target of [ 0.5, 0.9, 0.99 ] ) {
			const n = spawns( p, target );
			assert.ok( after( p, n ) >= target - 1e-12, `${ p } ${ target }` );
			assert.ok( n === 1 || after( p, n - 1 ) < target, `${ p } ${ target } minus one` );
		}
	}
} );

test( 'after(): chance of at least one in n eggs', () => {
	assert.ok( Math.abs( after( 0.01, 100 ) - 0.63397 ) < 1e-5 );
	assert.equal( after( 0.2, 0 ), 0 );
	assert.equal( after( 1, 3 ), 1 );
} );

test( 'a colour mutation multiplies the egg chance', () => {
	const r = compute( 1 / 450, { chance: 0.04 }, 500 );
	assert.ok( Math.abs( r.p - 1 / 11250 ) < 1e-15 );
	assert.deepEqual( r.need, [ spawns( 1 / 11250, 0.5 ), spawns( 1 / 11250, 0.9 ), spawns( 1 / 11250, 0.99 ) ] );
	assert.equal( compute( 0.2, null, 0 ).p, 0.2 );
} );

test( 'texts', () => {
	assert.equal( oneIn( 1 / 450, t, 'en' ), '1 in 450 (0.22%)' );
	assert.equal( oneIn( 0, t, 'en' ), 'Unknown' );
	// N1: a common egg (Jellynova Egg, 0.73) shows a percent, not "1 in 1".
	assert.equal( oneIn( 0.73, t, 'en' ), '73%' );
	assert.equal( oneIn( 0.5, t, 'en' ), '50%' );
	assert.equal( oneIn( 0.49, t, 'en' ), '1 in 2 (49%)' );
	assert.equal( count( 1, t, 'en' ), '1 egg' );
	assert.equal( count( 1036, t, 'en' ), '1,036 eggs' );
	assert.equal( count( null, t, 'en' ), 'Never' );
} );

test( 'readChecked(): eggs checked must be a whole number from 1 (UO2-25)', async () => {
	const { readChecked } = await import( '../assets/js/egg-luck.js' );
	assert.deepEqual( readChecked( '500', 'en' ), { ok: true, value: 500, error: null } );
	assert.equal( readChecked( '1.5K', 'en' ).value, 1500 );
	assert.equal( readChecked( '1.000', 'id' ).value, 1000 );
	assert.equal( readChecked( '0', 'en' ).error, 'too_small' );
	assert.equal( readChecked( '-3', 'en' ).error, 'negative' );
	assert.equal( readChecked( 'abc', 'en' ).error, 'invalid' );
	assert.equal( readChecked( '', 'en' ).error, 'empty' );
	assert.equal( readChecked( '2B', 'en' ).error, 'too_big' );
} );

// Phase 6: "your seconds per egg" turns egg counts into time. The same cases are checked
// against the PHP twin in egg-luck.test.php.
test( 'readTrip(): optional seconds per egg, 1 to 3600', async () => {
	const { readTrip } = await import( '../assets/js/egg-luck.js' );
	assert.deepEqual( readTrip( '', 'en' ), { ok: true, value: null, error: null } );
	assert.deepEqual( readTrip( '  ', 'en' ), { ok: true, value: null, error: null } );
	assert.equal( readTrip( '20', 'en' ).value, 20 );
	assert.equal( readTrip( '12.5', 'en' ).value, 12.5 );
	assert.equal( readTrip( '0.5', 'en' ).error, 'too_small' );
	assert.equal( readTrip( '4000', 'en' ).error, 'too_big' );
	assert.equal( readTrip( 'abc', 'en' ).error, 'invalid' );
} );

test( 'hours() and timeText()', async () => {
	const { hours, timeText } = await import( '../assets/js/egg-luck.js' );
	const tt = { never: 'Never', time_min: '%s min', time_hour_one: '1 hour', time_hours: '%s hours' };
	assert.equal( hours( 1036, 20 ), ( 1036 * 20 ) / 3600 );
	assert.equal( hours( null, 20 ), null );
	assert.equal( hours( 100, null ), null );
	assert.equal( timeText( hours( 1036, 20 ), 1036, tt, 'en' ), '5.8 hours' );
	assert.equal( timeText( hours( 312, 20 ), 312, tt, 'en' ), '1.7 hours' );
	assert.equal( timeText( hours( 100, 20 ), 100, tt, 'en' ), '33 min' );
	assert.equal( timeText( hours( 1, 1 ), 1, tt, 'en' ), '1 min' );
	assert.equal( timeText( hours( 180, 20 ), 180, tt, 'en' ), '1 hour' );
	assert.equal( timeText( hours( 178, 20 ), 178, tt, 'en' ), '59 min' );
	assert.equal( timeText( hours( 100000, 30 ), 100000, tt, 'en' ), '833.3 hours' );
	assert.equal( timeText( null, 500, tt, 'en' ), '—' );
	assert.equal( timeText( null, null, tt, 'en' ), 'Never' );
} );
