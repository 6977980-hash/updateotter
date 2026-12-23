// Treadmill and trail optimizer: writes vectors from the real treadmills, trails and biomes CSVs
// (path in argv[2]) with speed-upgrades.js compute() and texts() results; speed-upgrades.test.php
// checks the PHP twin against the same file.
// Run: node modules/rbx-tools/tests/speed-upgrades-make-vectors.mjs /tmp/upg-vectors.json
import { readFileSync, writeFileSync } from 'node:fs';
import { compute, texts } from '../assets/js/speed-upgrades.js';

const root = new URL( '../../../data/sae/', import.meta.url );
// Plain CSV reader (quoted fields, doubled quotes).
function csv( name ) {
	const text = readFileSync( new URL( name, root ), 'utf8' );
	const rows = [];
	let row = [];
	let f = '';
	let q = false;
	for ( let i = 0; i < text.length; i++ ) {
		const c = text[ i ];
		if ( q ) {
			if ( c === '"' && text[ i + 1 ] === '"' ) {
				f += '"';
				i++;
			} else if ( c === '"' ) {
				q = false;
			} else {
				f += c;
			}
		} else if ( c === '"' ) {
			q = true;
		} else if ( c === ',' ) {
			row.push( f );
			f = '';
		} else if ( c === '\n' ) {
			row.push( f );
			rows.push( row );
			row = [];
			f = '';
		} else if ( c !== '\r' ) {
			f += c;
		}
	}
	if ( f !== '' || row.length ) {
		row.push( f );
		rows.push( row );
	}
	const head = rows.shift();
	return rows.filter( ( r ) => r.length === head.length ).map( ( r ) => Object.fromEntries( head.map( ( h, i ) => [ h, r[ i ] ] ) ) );
}

const rar = Object.fromEntries( csv( 'rarities.csv' ).map( ( r ) => [ r.id, r.name ] ) );
const treadmills = csv( 'treadmills.csv' )
	.filter( ( r ) => r.status === 'live' && Number( r.speed_per_step ) > 0 && r.price_cash !== '' )
	.map( ( r ) => ( { name: r.name, slug: r.slug, step: Number( r.speed_per_step ), price: Number( r.price_cash ), rarity: rar[ r.rarity_id ] || '' } ) )
	.sort( ( a, b ) => a.price - b.price || a.step - b.step );
const trails = [ { name: 'No trail', slug: 'none', mult: 1, price: 0, rarity: '' } ].concat(
	csv( 'trails.csv' )
		.filter( ( r ) => r.status === 'live' && Number( r.speed_mult ) > 0 && r.price_cash !== '' )
		.map( ( r ) => ( { name: r.name, slug: r.slug, mult: Number( r.speed_mult ), price: Number( r.price_cash ), rarity: rar[ r.rarity_id ] || '' } ) )
		.sort( ( a, b ) => a.price - b.price || a.mult - b.mult )
);
// SpeedCalculator::data(): live and limited biomes with a Speed, limited ones named "(event)" and flagged.
const zones = csv( 'biomes.csv' )
	.filter( ( r ) => ( r.status === 'live' || r.status === 'limited' ) && r.unlock_speed_required !== '' && ! Number.isNaN( Number( r.unlock_speed_required ) ) )
	.map( ( r ) => ( { name: r.status === 'limited' ? r.name + ' (event)' : r.name, speed: Number( r.unlock_speed_required ), event: r.status === 'limited' } ) )
	.sort( ( a, b ) => a.speed - b.speed );
const data = { treadmills, trails, zones };

const t = {
	step_one: '1 step', steps_n: '%1$s steps', steps_time: '%1$s (~%2$s)', goal: 'G:%1$s|%2$s|%3$s', reached: 'R:%1$s', all: 'ALL',
	best: 'B:%1$s|%2$s|%3$s|%4$s', best_nogoal: 'BN:%1$s|%2$s|%3$s', none_afford: 'NA', save: 'S:%1$s|%2$s|%3$s|%4$s', none_left: 'NL',
	type_income: 'TI', now: 'NOW', years: '%s y', kind_tm: 'TM', kind_tr: 'TR', mark_best: 'MB', mark_save: 'MS',
};
const cases = [];
const cashes = [ 0, 100, 20000, 1e6, 3.2e9, 8e13, 1e18 ];
const speeds = [ 0, 950, 5e6, 1.5e11, 2.9999e11, 3e11, 1e15 ];
let n = 0;
for ( const cash of cashes ) {
	for ( const speed of speeds ) {
		const tm = n % treadmills.length;
		const tr = ( n * 5 ) % trails.length;
		const target = n % 4 === 0 ? ( n % zones.length ) : -1;
		const income = n % 3 === 0 ? null : 12345.5 * ( n + 1 );
		const spm = n % 2 ? 90 : null;
		const r = compute( data, cash, speed, tm, tr, target, income );
		cases.push( { in: { cash, speed, tm, tr, target, income, spm }, expect: r, texts: texts( data, r, t, 'en', null, spm ) } );
		n++;
	}
}
// Top of both lines: nothing left to buy.
{
	const r = compute( data, 1e20, 0, treadmills.length - 1, trails.length - 1, -1, 5 );
	cases.push( { in: { cash: 1e20, speed: 0, tm: treadmills.length - 1, tr: trails.length - 1, target: -1, income: 5, spm: null }, expect: r, texts: texts( data, r, t, 'en', null, null ) } );
}
writeFileSync( process.argv[ 2 ], JSON.stringify( { data, t, cases } ) );
console.log( cases.length + ' cases written' );
