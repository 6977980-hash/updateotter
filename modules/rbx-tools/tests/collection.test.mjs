// Collection tracker rules (collection.js). RBX\Tools\Collection builds the items; this checks the
// ticking, counting, views, the easiest-next pick and the backup code.
// Run: node --test modules/rbx-tools/tests/collection.test.mjs
import { test } from 'node:test';
import assert from 'node:assert/strict';
import { restore, progress, view, nextUp, exportCode, importCode } from '../assets/js/collection.js';

const items = [
	{ k: 'chicken', n: 'Chicken', g: [ 0 ], x: 0, e: 0 },
	{ k: 'dog', n: 'Dog', g: [ 0 ], x: 0, e: 1 },
	{ k: 'kong', n: 'Kong', g: [ 1 ], x: 0, e: 2, o: [ 'abomination-kong' ] },
	{ k: 'ghost', n: 'Ghost Cat', g: [ 1 ], x: 1, e: null },
	{ k: 'reef-fish', n: 'Reef Fish', g: [ 0, 1 ], x: 0, e: 3 },
];

test( 'restore(): keeps known slugs, moves old slugs, drops the rest', () => {
	const s = restore( [ 'chicken', 'abomination-kong', 'gone-pet', 42, null ], items );
	assert.deepEqual( [ ...s ].sort(), [ 'chicken', 'kong' ] );
	assert.equal( restore( 'not an array', items ).size, 0 );
	assert.equal( restore( null, items ).size, 0 );
} );

test( 'progress(): totals, can-get-now and per group (an item in two groups counts in both)', () => {
	const p = progress( items, 2, new Set( [ 'chicken', 'reef-fish', 'ghost' ] ) );
	assert.equal( p.have, 3 );
	assert.equal( p.total, 5 );
	// Missing and can be got now: dog, kong (ghost is owned, and limited anyway).
	assert.equal( p.leftNow, 2 );
	assert.deepEqual( p.groups, [ [ 2, 3 ], [ 2, 3 ] ] );
	assert.equal( progress( items, 2, new Set() ).leftNow, 4 );
} );

test( 'view(): group, missing/owned/all and name search', () => {
	const owned = new Set( [ 'chicken' ] );
	const names = ( a ) => a.map( ( it ) => it.k );
	assert.deepEqual( names( view( items, owned ) ), [ 'dog', 'kong', 'ghost', 'reef-fish' ] );
	assert.deepEqual( names( view( items, owned, { g: 0, show: 'missing' } ) ), [ 'dog', 'reef-fish' ] );
	assert.deepEqual( names( view( items, owned, { g: 0, show: 'owned' } ) ), [ 'chicken' ] );
	assert.deepEqual( names( view( items, owned, { show: 'all', q: '  CAT ' } ) ), [ 'ghost' ] );
	assert.deepEqual( names( view( items, owned, { g: 1, show: 'all' } ) ), [ 'kong', 'ghost', 'reef-fish' ] );
} );

test( 'nextUp(): easiest missing items that can be got now, optionally in one group', () => {
	const owned = new Set( [ 'chicken' ] );
	assert.deepEqual( nextUp( items, owned, 2 ).map( ( it ) => it.k ), [ 'dog', 'kong' ] );
	assert.deepEqual( nextUp( items, owned, 5, 1 ).map( ( it ) => it.k ), [ 'kong', 'reef-fish' ] );
	assert.deepEqual( nextUp( items, new Set( items.map( ( it ) => it.k ) ) ), [] );
} );

test( 'backup code round trip, and a code for another game is refused', () => {
	const owned = new Set( [ 'dog', 'kong' ] );
	const code = exportCode( 'sae', owned, items );
	assert.equal( code, 'uo1:sae:dog,kong' );
	assert.deepEqual( [ ...importCode( '  ' + code + '\n', 'sae', items ) ].sort(), [ 'dog', 'kong' ] );
	assert.equal( importCode( code, 'fsch', items ), null );
	assert.equal( importCode( 'hello', 'sae', items ), null );
	assert.equal( importCode( 'uo1:sae:', 'sae', items ).size, 0 );
	assert.deepEqual( [ ...importCode( 'uo1:sae:abomination-kong,unknown', 'sae', items ) ], [ 'kong' ] );
} );
