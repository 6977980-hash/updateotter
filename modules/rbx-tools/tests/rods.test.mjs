// Fisch rod picker: rod-picker.js compute() against the vectors written by rods-make-vectors.py
// from the real rods.csv (path in RODS_VECTORS); rods.test.php checks the PHP twin against the same
// file. Then texts() on a small hand-made set.
import { test } from 'node:test';
import assert from 'node:assert/strict';
import { readFileSync } from 'node:fs';
import { compute, texts } from '../assets/js/rod-picker.js';

const v = JSON.parse( readFileSync( process.env.RODS_VECTORS, 'utf8' ) );

test( `compute: ${ v.cases.length } real budget, goal and rod picks`, () => {
	for ( const c of v.cases ) {
		const r = compute( v.data, c.pick );
		assert.deepEqual( { best: r.best, top: r.top, next: r.next, need: r.need, keep: r.keep, left: r.left }, c.expect, JSON.stringify( c.pick ) );
	}
} );

const t = {
	best: '%1$s|%2$s|%3$s|%4$s', best_nowhere: '%1$s|%2$s|%3$s', no_best: 'NB', next: '%1$s|%2$s|%3$s|%4$s', no_next: 'NN', no_have: 'NH', keep: 'K:%s', upgrade: 'U:%1$s>%2$s',
	have_tba: 'HT:%s', left: 'L%s', left_one: 'L1:%s', s_luck: 'luck %s', s_lure: 'lure %s', s_kg: 'kg %s', s_easy: 'EASY', s_balanced: 'BAL',
	no_limit: 'inf', tba: 'TBA', free: 'free', no_price: 'np', merchant: 'merchant', merchant_note: 'MN',
};
const g = ( x ) => ( { luck: x, speed: x, heavy: x, easy: x, balanced: x } );
const data = {
	rods: [
		{ name: 'Cheap', o: 'free', c: 0, w: 'Moosewood', luck: 0, lure: 0, control: 0, res: 0, kg: 10.4, inf: false, g: g( 0.1 ) },
		{ name: 'Mid', o: 'merchant', c: 4500, w: '', luck: 177, lure: 20, control: 0.07, res: 7, kg: null, inf: true, g: g( 0.6 ) },
		{ name: 'Top', o: 'buy', c: 1500000, w: 'Atlantis', luck: null, lure: 90, control: 0.15, res: 40, kg: 80000, inf: false, g: { ...g( 0.9 ), luck: null } },
		{ name: 'Mine', o: 'event', c: null, w: '', luck: 300, lure: 120, control: 0.05, res: 30, kg: null, inf: true, g: g( 0.95 ) },
	],
	pool: [ 0, 1, 2 ],
};

test( 'texts(): best, merchant note, next, keep and left out', () => {
	let x = texts( compute( data, { budget: 5000, goal: 'luck', have: -1 } ), data, t, 'en', null );
	assert.equal( x.best, 'Mid|luck 177%|4.5K C$|merchant MN' );
	assert.equal( x.next, 'NN' );
	assert.equal( x.have, 'NH' );
	assert.equal( x.left, 'L1:1' );
	assert.equal( x.rows[ 0 ].kg, 'inf' );
	assert.equal( x.rows[ 1 ].price, 'free' );
	x = texts( compute( data, { budget: 5000, goal: 'heavy', have: -1 } ), data, t, 'en', null );
	assert.equal( x.next, 'Top|1.5M C$|1.5M|kg 80K kg' );
	x = texts( compute( data, { budget: 5000, goal: 'speed', have: 3 } ), data, t, 'en', null );
	assert.equal( x.have, 'K:Mine' );
	assert.equal( x.next, 'NN' );
	x = texts( compute( data, { budget: 5000, goal: 'speed', have: 0 } ), data, t, 'en', null );
	assert.equal( x.have, 'U:Cheap>Mid' );
	assert.equal( x.left, '' );
	const d2 = { ...data, rods: data.rods.map( ( r ) => ( r.name === 'Mid' ? { ...r, o: 'buy' } : r ) ) };
	x = texts( compute( d2, { budget: 5000, goal: 'luck', have: -1 } ), d2, t, 'en', null );
	assert.equal( x.best, 'Mid|luck 177%|4.5K C$' );
	assert.equal( x.rows[ 0 ].where, '—' );
	x = texts( compute( data, { budget: -1, goal: 'balanced', have: -1 } ), data, t, 'en', null );
	assert.equal( x.best, 'NB' );
	assert.equal( x.rows.length, 0 );
} );

test( 'payback(): own numbers only, free rod, next rod, minutes', async () => {
	const { payback, hoursText } = await import( '../assets/js/rod-picker.js' );
	const pt = { pay_none: 'NONE', pay_rate: 'R:%s', pay_best: 'B:%1$s|%2$s', pay_free: 'F:%s', pay_next: 'N:%1$s|%2$s|%3$s', pay_hours: '%s h', pay_min: '%s min' };
	let r = compute( data, { budget: 5000, goal: 'speed', have: -1 } );
	assert.equal( payback( r, data, null, pt, 'en', null ), 'NONE' );
	assert.equal( payback( r, data, 0, pt, 'en', null ), 'NONE' );
	// 40 fish x 100 C$ = 4,000 C$/h: Mid (4,500) = 1.1 h; Top needs 1,495,000 more = 373.8 h.
	assert.equal( payback( r, data, 4000, pt, 'en', null ), 'R:4K B:Mid|1.1 h N:1.5M|Top|373.8 h' );
	r = compute( data, { budget: 0, goal: 'speed', have: -1 } );
	assert.equal( payback( r, data, 4000, pt, 'en', null ), 'R:4K F:Cheap N:4.5K|Mid|1.1 h' );
	assert.equal( hoursText( 0.25, pt, 'en' ), '15 min' );
	assert.equal( hoursText( 0.001, pt, 'en' ), '1 min' );
} );
