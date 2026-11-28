// Fisch "Where to earn money with your rod". Twin of RBX\Tools\MoneySpots::compute() and its text
// helpers; the server renders the example, this module recomputes as the player changes a pick.
// DOM nodes only.
import { formatValue } from './format.js';

const DIMS = [ 'time', 'weather', 'season' ];
export const EVERYDAY = 4;
export const SHOW = 10;
export const LUCK_BANDS = [ 50, 85, 145 ];

const cmp = ( a, b ) => ( a < b ? -1 : ( a > b ? 1 : 0 ) );

function order( k, data ) {
	return ( a, b ) => {
		if ( ( a[ k ] === null ) !== ( b[ k ] === null ) ) {
			return a[ k ] === null ? 1 : -1;
		}
		const c = ( b[ k ] ?? 0 ) - ( a[ k ] ?? 0 );
		if ( c !== 0 ) {
			return c > 0 ? 1 : -1;
		}
		if ( b.n !== a.n ) {
			return b.n > a.n ? 1 : -1;
		}
		return cmp( data.spots[ a.spot ].name, data.spots[ b.spot ].name );
	};
}

export function compute( data, pick ) {
	const mode = pick.mode === 'top' ? 'top' : 'steady';
	const rod = Number.isInteger( pick.rod ) && data.rods[ pick.rod ] ? pick.rod : null;
	const r = rod === null ? null : data.rods[ rod ];
	const limit = r === null || r.inf || r.kg === null ? null : r.kg;
	const spots = data.spots.map( ( s, i ) => ( { spot: i, n: 0, blocked: 0, sum: 0, cnt: 0, top: null } ) );
	data.fish.forEach( ( f, fi ) => {
		for ( const key of DIMS ) {
			const want = pick[ key ] || '';
			const has = f[ key ];
			if ( has !== null && want !== '' && has.length && ! has.includes( want ) ) {
				return;
			}
		}
		const can = limit === null || f.mn === null || f.mn <= limit;
		for ( const i of f.l ) {
			const s = spots[ i ];
			if ( ! can ) {
				s.blocked++;
				continue;
			}
			s.n++;
			if ( f.v === null ) {
				continue;
			}
			const t = s.top === null ? null : data.fish[ s.top ];
			if ( t === null || f.v > t.v || ( f.v === t.v && cmp( f.name, t.name ) < 0 ) ) {
				s.top = fi;
			}
			if ( f.ro >= 1 && f.ro <= EVERYDAY && ! f.bs ) {
				s.sum += f.v;
				s.cnt++;
			}
		}
	} );
	const rows = spots
		.filter( ( s ) => s.n > 0 || s.blocked > 0 )
		.map( ( s ) => ( {
			spot: s.spot,
			n: s.n,
			blocked: s.blocked,
			steady: s.cnt >= 2 ? s.sum / s.cnt : null,
			top: s.top,
			topv: s.top === null ? null : data.fish[ s.top ].v,
		} ) );
	const bySteady = [ ...rows ].sort( order( 'steady', data ) );
	const byTop = [ ...rows ].sort( order( 'topv', data ) );
	return {
		rows: mode === 'top' ? byTop : bySteady,
		steady: bySteady.length && bySteady[ 0 ].steady !== null ? bySteady[ 0 ].spot : null,
		top: byTop.length && byTop[ 0 ].topv !== null ? byTop[ 0 ].spot : null,
		rod,
		kg_unknown: r !== null && ! r.inf && r.kg === null,
		mode,
	};
}

export function band( luck ) {
	if ( luck === null ) {
		return '';
	}
	if ( luck < LUCK_BANDS[ 0 ] ) {
		return 'low';
	}
	if ( luck < LUCK_BANDS[ 1 ] ) {
		return 'medium';
	}
	return luck <= LUCK_BANDS[ 2 ] ? 'decent' : 'high';
}

// One placeholder may be written %s (translator convention); it is the first argument.
const fill = ( s, ...args ) => args.reduce( ( out, a, i ) => out.split( '%' + ( i + 1 ) + '$s' ).join( a ), args.length === 1 ? s.split( '%s' ).join( args[ 0 ] ) : s );

export function texts( r, data, t, locale, ladder ) {
	const fmt = ( v ) => formatValue( v, 'abbr', locale, ladder );
	const int = ( n ) => formatValue( n, 'int', locale );
	const find = ( spot ) => r.rows.find( ( row ) => row.spot === spot ) || null;
	const s = find( r.steady );
	const steady = s === null ? t.no_steady : fill( t.steady, data.spots[ s.spot ].name, fmt( s.steady ) );
	const b = find( r.top );
	let top = b === null ? t.no_top : fill( t.top, data.spots[ b.spot ].name, data.fish[ b.top ].name, fmt( b.topv ) );
	if ( b !== null && data.fish[ b.top ].bs ) {
		top += ' ' + t.top_bait;
	}
	let rod = t.no_rod;
	if ( r.rod !== null ) {
		const x = data.rods[ r.rod ];
		const bd = band( x.luck );
		rod = bd === '' ? fill( t.rod_tba, x.name ) : fill( t[ 'luck_' + bd ], x.name, formatValue( x.luck, 'decimal(3)', locale ) + '%' );
		if ( r.kg_unknown ) {
			rod += ' ' + t.kg_tba;
		} else {
			const blocked = r.rows.reduce( ( n, row ) => n + row.blocked, 0 );
			if ( blocked > 0 ) {
				rod += ' ' + fill( t.blocked, x.inf || x.kg === null ? '' : fmt( x.kg ) + ' kg' );
			}
		}
	}
	const rows = r.rows.slice( 0, SHOW ).map( ( row ) => {
		const f = row.top === null ? null : data.fish[ row.top ];
		return {
			name: data.spots[ row.spot ].name,
			steady: row.steady === null ? t.few : fmt( row.steady ) + ' C$',
			top: f === null ? t.tba : f.name + ' (' + fmt( f.v ) + ' C$)',
			url: f === null ? '' : f.url,
			n: int( row.n ),
			blocked: int( row.blocked ),
		};
	} );
	return { steady, top, rod, rows };
}

const COLS = [ 'steady', 'top', 'n', 'blocked' ];

function init( root ) {
	const cfgEl = root.querySelector( '.rbx-money-config' );
	const inputs = {};
	root.querySelectorAll( '[data-rbx-money]' ).forEach( ( el ) => {
		inputs[ el.dataset.rbxMoney ] = el;
	} );
	if ( ! cfgEl || ! inputs.rod || ! inputs.mode ) {
		return;
	}
	const cfg = JSON.parse( cfgEl.textContent );
	const t = cfg.i18n;
	const out = {};
	root.querySelectorAll( '[data-rbx-out]' ).forEach( ( el ) => {
		out[ el.dataset.rbxOut ] = el;
	} );
	const body = root.querySelector( '[data-rbx-rows]' );
	const empty = root.querySelector( '[data-rbx-empty]' );
	const live = root.querySelector( '[data-rbx-live]' );
	let timer;
	const KEYS = [ 'rod', 'mode', ...DIMS ];

	// Picks are kept in the URL fragment so a result can be shared: #rod=12&mode=top.
	const readHash = () => {
		const p = new URLSearchParams( window.location.hash.replace( /^#/, '' ) );
		for ( const key of KEYS ) {
			const v = p.get( key );
			if ( v !== null && inputs[ key ] && [ ...inputs[ key ].options ].some( ( o ) => o.value === v ) ) {
				inputs[ key ].value = v;
			}
		}
	};

	const update = ( announce ) => {
		const pick = { rod: parseInt( inputs.rod.value, 10 ), mode: inputs.mode.value };
		DIMS.forEach( ( k ) => {
			pick[ k ] = inputs[ k ] ? inputs[ k ].value : '';
		} );
		const x = texts( compute( cfg, pick ), cfg, t, cfg.locale, cfg.ladder );
		out.steady.textContent = x.steady;
		out.top.textContent = x.top;
		out.rod.textContent = x.rod;
		empty.hidden = x.rows.length > 0;
		body.replaceChildren(
			...x.rows.map( ( e ) => {
				const tr = document.createElement( 'tr' );
				const th = document.createElement( 'th' );
				th.scope = 'row';
				th.className = 'rbx-cell-name';
				th.textContent = e.name;
				tr.append( th );
				for ( const k of COLS ) {
					const td = document.createElement( 'td' );
					td.dataset.label = t[ 'col_' + k ];
					if ( k === 'top' && e.url ) {
						const a = document.createElement( 'a' );
						a.href = e.url;
						a.textContent = e.top;
						td.append( a );
					} else {
						td.textContent = e[ k ];
					}
					tr.append( td );
				}
				return tr;
			} )
		);
		if ( announce ) {
			const p = new URLSearchParams();
			KEYS.forEach( ( k ) => inputs[ k ] && inputs[ k ].value !== '' && p.set( k, inputs[ k ].value ) );
			history.replaceState( null, '', '#' + p.toString() );
			clearTimeout( timer );
			timer = setTimeout( () => {
				live.textContent = ( pick.mode === 'top' ? x.top : x.steady );
			}, 600 );
		}
	};

	Object.values( inputs ).forEach( ( el ) => el.addEventListener( 'change', () => update( true ) ) );
	root.querySelector( 'form' ).addEventListener( 'submit', ( e ) => {
		e.preventDefault();
		update( true );
	} );
	if ( window.location.hash ) {
		readHash();
		update( false );
	}
}

if ( typeof document !== 'undefined' ) {
	document.querySelectorAll( '[data-rbx-money-spots]' ).forEach( init );
}
