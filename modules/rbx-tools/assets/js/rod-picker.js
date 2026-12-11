// Fisch rod picker. Twin of RBX\Tools\RodPicker::compute() and its text helpers; the server
// builds the rods with their goal scores and renders the example, this module recomputes as the
// player changes a pick. DOM nodes only.
import { parseNumber } from './parse-input.js';
import { formatValue } from './format.js';

export const GOALS = [ 'luck', 'speed', 'heavy', 'easy', 'balanced' ];
export const TOP = 5;

// Higher score first, then cheaper, then name (twin of RodPicker::rank()).
export function rank( rods, goal ) {
	return ( a, b ) => {
		const ga = rods[ a ].g[ goal ];
		const gb = rods[ b ].g[ goal ];
		if ( ga !== gb ) {
			return gb > ga ? 1 : -1;
		}
		if ( rods[ a ].c !== rods[ b ].c ) {
			return rods[ a ].c < rods[ b ].c ? -1 : 1;
		}
		return cmp( rods[ a ].name, rods[ b ].name );
	};
}

const cmp = ( a, b ) => ( a < b ? -1 : ( a > b ? 1 : 0 ) );

export function compute( data, pick ) {
	const rods = data.rods;
	const goal = GOALS.includes( pick.goal ) ? pick.goal : 'luck';
	const budget = Number( pick.budget ) || 0;
	const have = Number.isInteger( pick.have ) && rods[ pick.have ] ? pick.have : null;
	const cand = [];
	let left = 0;
	for ( const i of data.pool ) {
		if ( rods[ i ].g[ goal ] === null ) {
			left++;
		} else {
			cand.push( i );
		}
	}
	const afford = cand.filter( ( i ) => rods[ i ].c <= budget ).sort( rank( rods, goal ) );
	const best = afford.length ? afford[ 0 ] : null;
	let floor = best === null ? -1 : rods[ best ].g[ goal ];
	const hs = have === null ? null : rods[ have ].g[ goal ];
	const keep = hs !== null && ( best === null || hs >= floor );
	if ( hs !== null && hs > floor ) {
		floor = hs;
	}
	let next = null;
	for ( const i of cand ) {
		const r = rods[ i ];
		if ( r.c <= budget || r.g[ goal ] <= floor ) {
			continue;
		}
		if ( next === null ) {
			next = i;
			continue;
		}
		const n = rods[ next ];
		if ( r.c !== n.c ? r.c < n.c : ( r.g[ goal ] !== n.g[ goal ] ? r.g[ goal ] > n.g[ goal ] : cmp( r.name, n.name ) < 0 ) ) {
			next = i;
		}
	}
	return {
		best,
		top: afford.slice( 0, TOP ),
		next,
		need: next === null ? 0 : rods[ next ].c - budget,
		keep,
		left,
		have,
		goal,
	};
}

// One placeholder may be written %s (translator convention); it is the first argument.
const fill = ( s, ...args ) => args.reduce( ( out, a, i ) => out.split( '%' + ( i + 1 ) + '$s' ).join( a ), args.length === 1 ? s.split( '%s' ).join( args[ 0 ] ) : s );

function kg( rod, t, locale, ladder ) {
	if ( rod.inf ) {
		return t.no_limit;
	}
	return rod.kg === null ? t.tba : formatValue( rod.kg, 'abbr', locale, ladder ) + ' kg';
}

function price( rod, t, locale, ladder ) {
	if ( rod.c === null ) {
		return t.no_price;
	}
	return rod.c === 0 ? t.free : formatValue( rod.c, 'abbr', locale, ladder ) + ' C$';
}

export function statText( rod, goal, t, locale, ladder ) {
	const p = ( v ) => ( v === null ? t.tba : formatValue( v, 'decimal(3)', locale ) + '%' );
	if ( goal === 'luck' ) {
		return fill( t.s_luck, p( rod.luck ) );
	}
	if ( goal === 'speed' ) {
		return fill( t.s_lure, p( rod.lure ) );
	}
	if ( goal === 'heavy' ) {
		return fill( t.s_kg, kg( rod, t, locale, ladder ) );
	}
	return t[ 's_' + goal ];
}

export function texts( r, data, t, locale, ladder ) {
	const rods = data.rods;
	const goal = r.goal;
	let best = t.no_best;
	if ( r.best !== null ) {
		const b = rods[ r.best ];
		const where = b.o === 'merchant' ? t.merchant : b.w;
		best = fill( where === '' ? t.best_nowhere : t.best, b.name, statText( b, goal, t, locale, ladder ), price( b, t, locale, ladder ), where );
		if ( b.o === 'merchant' ) {
			best += ' ' + t.merchant_note;
		}
	}
	let next = t.no_next;
	if ( r.next !== null ) {
		const n = rods[ r.next ];
		next = fill( t.next, n.name, price( n, t, locale, ladder ), formatValue( r.need, 'abbr', locale, ladder ), statText( n, goal, t, locale, ladder ) );
	}
	let have = t.no_have;
	if ( r.have !== null ) {
		const h = rods[ r.have ];
		if ( h.g[ goal ] === null ) {
			have = fill( t.have_tba, h.name );
		} else if ( r.keep ) {
			have = fill( t.keep, h.name );
		} else if ( r.best !== null ) {
			have = fill( t.upgrade, h.name, rods[ r.best ].name );
		}
	}
	const left = r.left === 0 ? '' : fill( r.left === 1 ? t.left_one : t.left, String( r.left ) );
	const p = ( v, f ) => ( v === null ? t.tba : formatValue( v, f, locale ) );
	const rows = r.top.map( ( i ) => {
		const x = rods[ i ];
		return {
			name: x.name,
			price: price( x, t, locale, ladder ),
			where: x.o === 'merchant' ? t.merchant : ( x.w === '' ? '—' : x.w ),
			luck: p( x.luck, 'decimal(3)' ),
			lure: p( x.lure, 'decimal(3)' ),
			control: p( x.control, 'decimal(3)' ),
			res: p( x.res, 'decimal(3)' ),
			kg: kg( x, t, locale, ladder ),
		};
	} );
	return { best, next, have, left, rows };
}

// Phase 5 T04: "hours of fishing" from the player's own catches per hour and C$ per fish.
// We do not know catch rates, so nothing here is our number except the rod price.
export function hoursText( h, t, locale ) {
	if ( h < 1 ) {
		return fill( t.pay_min, String( Math.max( 1, Math.round( h * 60 ) ) ) );
	}
	return fill( t.pay_hours, formatValue( h, 'decimal(1)', locale ) );
}

// rate = C$ per hour (catches x average C$), or null. Returns one sentence block.
export function payback( r, data, rate, t, locale, ladder ) {
	if ( ! ( rate > 0 ) ) {
		return t.pay_none;
	}
	const parts = [ fill( t.pay_rate, formatValue( rate, 'abbr', locale, ladder ) ) ];
	if ( r.best !== null ) {
		const b = data.rods[ r.best ];
		parts.push( b.c === 0 ? fill( t.pay_free, b.name ) : fill( t.pay_best, b.name, hoursText( b.c / rate, t, locale ) ) );
	}
	if ( r.next !== null && r.need > 0 ) {
		parts.push( fill( t.pay_next, formatValue( r.need, 'abbr', locale, ladder ), data.rods[ r.next ].name, hoursText( r.need / rate, t, locale ) ) );
	}
	return parts.join( ' ' );
}

const COLS = [ 'price', 'where', 'luck', 'lure', 'control', 'res', 'kg' ];

function init( root ) {
	const cfgEl = root.querySelector( '.rbx-rods-config' );
	const inputs = {};
	root.querySelectorAll( '[data-rbx-rods]' ).forEach( ( el ) => {
		inputs[ el.dataset.rbxRods ] = el;
	} );
	if ( ! cfgEl || ! inputs.budget || ! inputs.goal ) {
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
	const err = document.getElementById( inputs.budget.id + '-e' );
	let timer;
	let typing;

	// Picks are kept in the URL fragment so a result can be shared: #budget=25000&goal=speed.
	const readHash = () => {
		const p = new URLSearchParams( window.location.hash.replace( /^#/, '' ) );
		const b = p.get( 'budget' );
		if ( b !== null && /^\d{1,16}(\.\d+)?$/.test( b ) ) {
			inputs.budget.value = formatValue( Number( b ), 'abbr', cfg.locale, cfg.ladder );
		}
		for ( const key of [ 'cph', 'avg' ] ) {
			const v = p.get( key );
			if ( v !== null && inputs[ key ] && /^\d{1,16}(\.\d+)?$/.test( v ) ) {
				inputs[ key ].value = formatValue( Number( v ), 'abbr', cfg.locale, cfg.ladder );
			}
		}
		for ( const key of [ 'goal', 'have' ] ) {
			const v = p.get( key );
			if ( v !== null && inputs[ key ] && [ ...inputs[ key ].options ].some( ( o ) => o.value === v ) ) {
				inputs[ key ].value = v;
			}
		}
	};

	const update = ( announce ) => {
		const parsed = parseNumber( inputs.budget.value, cfg.locale, cfg.ladder, '', { max: 1e15 } );
		if ( ! parsed.ok ) {
			err.textContent = t[ parsed.error ] || t.invalid;
			err.hidden = false;
			inputs.budget.setAttribute( 'aria-invalid', 'true' );
			return;
		}
		err.hidden = true;
		inputs.budget.removeAttribute( 'aria-invalid' );
		const pick = {
			budget: parsed.value,
			goal: inputs.goal.value,
			have: inputs.have ? parseInt( inputs.have.value, 10 ) : -1,
		};
		// Optional own numbers: an empty box means "not typed"; a bad one shows its error and no hours.
		const own = {};
		for ( const [ key, max ] of [ [ 'cph', 1e6 ], [ 'avg', 1e15 ] ] ) {
			const el = inputs[ key ];
			if ( ! el ) {
				continue;
			}
			const e = document.getElementById( el.id + '-e' );
			const pr = el.value.trim() === '' ? { ok: true, value: null } : parseNumber( el.value, cfg.locale, cfg.ladder, '', { max } );
			own[ key ] = pr.ok ? pr.value : null;
			e.hidden = pr.ok;
			e.textContent = pr.ok ? '' : t[ pr.error ] || t.invalid;
			if ( pr.ok ) {
				el.removeAttribute( 'aria-invalid' );
			} else {
				el.setAttribute( 'aria-invalid', 'true' );
			}
		}
		const rate = own.cph > 0 && own.avg > 0 ? own.cph * own.avg : null;
		const res = compute( cfg, pick );
		const x = texts( res, cfg, t, cfg.locale, cfg.ladder );
		if ( out.pay ) {
			out.pay.textContent = payback( res, cfg, rate, t, cfg.locale, cfg.ladder );
		}
		out.best.textContent = x.best;
		out.next.textContent = x.next;
		out.have.textContent = x.have;
		out.left.textContent = x.left;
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
					td.textContent = e[ k ];
					td.dataset.label = t[ 'col_' + k ];
					tr.append( td );
				}
				return tr;
			} )
		);
		if ( announce ) {
			const p = new URLSearchParams();
			p.set( 'budget', String( pick.budget ) );
			p.set( 'goal', pick.goal );
			if ( pick.have >= 0 ) {
				p.set( 'have', String( pick.have ) );
			}
			if ( rate !== null ) {
				p.set( 'cph', String( own.cph ) );
				p.set( 'avg', String( own.avg ) );
			}
			history.replaceState( null, '', '#' + p.toString() );
			clearTimeout( timer );
			timer = setTimeout( () => {
				live.textContent = x.best;
			}, 600 );
		}
	};

	inputs.goal.addEventListener( 'change', () => update( true ) );
	if ( inputs.have ) {
		inputs.have.addEventListener( 'change', () => update( true ) );
	}
	for ( const key of [ 'budget', 'cph', 'avg' ] ) {
		if ( ! inputs[ key ] ) {
			continue;
		}
		inputs[ key ].addEventListener( 'input', () => {
			clearTimeout( typing );
			typing = setTimeout( () => update( true ), 300 );
		} );
	}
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
	document.querySelectorAll( '[data-rbx-rod-picker]' ).forEach( init );
}
