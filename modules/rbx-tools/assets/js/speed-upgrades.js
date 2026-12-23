// Treadmill and trail optimizer (SAE, Phase 4 T01). Twin of RBX\Tools\SpeedUpgrades::steps(),
// compute() and texts(); the server renders the example and the reference tables, this module
// recomputes as the player types. The inputs are kept in the address (#cash=…&tm=…), so a player
// can share or bookmark their setup; #income= also works on its own. DOM nodes only.
import { parseNumber } from './parse-input.js';
import { formatValue } from './format.js';

const fill = ( s, ...args ) => args.reduce( ( out, a, i ) => out.split( '%' + ( i + 1 ) + '$s' ).join( a ), s );

// A time span, same rules as span() in goal.js and Goal::span() (the PHP twin uses that one). Kept
// here so this module needs no other tool's module on the page.
export function span( s, t, locale, ladder ) {
	s = Math.max( 0, s );
	if ( s >= 365 * 86400 ) {
		const y = s / ( 365 * 86400 );
		return y >= 1000 ? t.years.split( '%s' ).join( formatValue( y, 'abbr', locale, ladder ) ) : t.years.split( '%s' ).join( formatValue( Math.round( y ), 'int', locale ) );
	}
	const n = Math.floor( s + 0.5 );
	const pad = ( x ) => String( x ).padStart( 2, '0' );
	if ( n < 60 ) {
		return n + 's';
	}
	if ( n < 3600 ) {
		return Math.floor( n / 60 ) + 'm ' + pad( n % 60 ) + 's';
	}
	if ( n < 86400 ) {
		return Math.floor( n / 3600 ) + 'h ' + pad( Math.floor( ( n % 3600 ) / 60 ) ) + 'm';
	}
	return Math.floor( n / 86400 ) + 'd ' + Math.floor( ( n % 86400 ) / 3600 ) + 'h';
}

// Treadmill steps to close `gap` Speed at `per` Speed per step.
export function steps( gap, per ) {
	if ( gap <= 0 ) {
		return 0;
	}
	return Math.ceil( gap / per - 1e-9 );
}

const byPrice = ( a, b ) => a.price - b.price || b.per - a.per || ( a.kind < b.kind ? -1 : a.kind > b.kind ? 1 : 0 );

export function compute( data, cash, speed, tm, tr, target, income ) {
	const t = data.treadmills[ tm ];
	const l = data.trails[ tr ];
	const per = t.step * l.mult;
	let zone = null;
	if ( target >= 0 && data.zones[ target ] ) {
		zone = target;
	} else {
		const i = data.zones.findIndex( ( z ) => ! z.event && z.speed > speed );
		zone = i === -1 ? null : i;
	}
	const gap = zone === null ? 0 : Math.max( 0, data.zones[ zone ].speed - speed );
	const now = steps( gap, per );
	const opts = [];
	data.treadmills.forEach( ( x, i ) => {
		if ( x.step > t.step ) {
			opts.push( { kind: 'tm', i, name: x.name, price: x.price, per: x.step * l.mult } );
		}
	} );
	data.trails.forEach( ( x, i ) => {
		if ( x.mult > l.mult ) {
			opts.push( { kind: 'tr', i, name: x.name, price: x.price, per: t.step * x.mult } );
		}
	} );
	for ( const o of opts ) {
		o.steps = steps( gap, o.per );
		o.saved = now - o.steps;
		o.afford = o.price <= cash;
		o.wait = o.afford ? 0 : income !== null && income > 0 ? ( o.price - cash ) / income : null;
	}
	opts.sort( byPrice );
	let best = null;
	let save = null;
	opts.forEach( ( o, k ) => {
		if ( o.afford ) {
			if ( best === null || o.per > opts[ best ].per ) {
				best = k;
			}
		} else if ( save === null ) {
			save = k;
		}
	} );
	const zones = [];
	data.zones.forEach( ( z, i ) => {
		if ( z.speed > speed ) {
			const g = z.speed - speed;
			zones.push( { i, now: steps( g, per ), best: best === null ? null : steps( g, opts[ best ].per ) } );
		}
	} );
	return { per, zone, gap, now, opts, best, save, zones };
}

export function texts( data, r, t, locale, ladder, spm ) {
	const abbr = ( v ) => formatValue( v, 'abbr', locale, ladder );
	// Speed per step stays exact (12,750, not 12.8K) below a million.
	const step = ( v ) => ( v < 1e6 ? formatValue( v, 'decimal(1)', locale ) : abbr( v ) );
	const count = ( n ) => {
		const s = fill( n === 1 ? t.step_one : t.steps_n, formatValue( n, 'int', locale ) );
		return spm !== null && spm > 0 && n > 0 ? fill( t.steps_time, s, span( ( n / spm ) * 60, t, locale, ladder ) ) : s;
	};
	const zname = r.zone === null ? '' : data.zones[ r.zone ].name;
	let goal;
	if ( r.zone === null ) {
		goal = t.all;
	} else if ( r.gap <= 0 ) {
		goal = fill( t.reached, zname );
	} else {
		goal = fill( t.goal, count( r.now ), zname, abbr( r.gap ) );
	}
	const wait = ( w ) => ( w === null ? t.type_income : w <= 0 ? t.now : span( w, t, locale, ladder ) );
	let best = r.opts.length ? t.none_afford : t.none_left;
	if ( r.best !== null ) {
		const o = r.opts[ r.best ];
		best = r.zone === null || r.gap <= 0 ? fill( t.best_nogoal, o.name, abbr( o.price ), step( o.per ) ) : fill( t.best, o.name, abbr( o.price ), step( o.per ), count( o.steps ) );
	}
	let save = t.none_left;
	if ( r.save !== null ) {
		const o = r.opts[ r.save ];
		save = fill( t.save, o.name, abbr( o.price ), step( o.per ), wait( o.wait ) );
	}
	const opts = r.opts.map( ( o, k ) => ( {
		name: o.name,
		kind: o.kind === 'tm' ? t.kind_tm : t.kind_tr,
		mark: k === r.best ? t.mark_best : k === r.save ? t.mark_save : '',
		price: abbr( o.price ),
		per: step( o.per ),
		steps: r.zone === null ? '—' : count( o.steps ),
		saved: r.zone === null ? '—' : formatValue( o.saved, 'int', locale ),
		wait: wait( o.wait ),
	} ) );
	const zones = r.zones.map( ( z ) => ( {
		name: data.zones[ z.i ].name,
		need: abbr( data.zones[ z.i ].speed ),
		now: count( z.now ),
		after: z.best === null ? '—' : count( z.best ),
	} ) );
	return { per: step( r.per ), goal, best, save, opts, zones };
}

function el( tag, text, attrs = {} ) {
	const c = document.createElement( tag );
	if ( text !== undefined ) {
		c.textContent = text;
	}
	for ( const [ k, v ] of Object.entries( attrs ) ) {
		if ( k === 'label' ) {
			c.dataset.label = v;
		} else {
			c.setAttribute( k, v );
		}
	}
	return c;
}

function init( root ) {
	const cfgEl = root.querySelector( '.rbx-upg-config' );
	const inputs = {};
	root.querySelectorAll( '[data-rbx-upg]' ).forEach( ( e ) => {
		inputs[ e.dataset.rbxUpg ] = e;
	} );
	if ( ! cfgEl || ! inputs.cash || ! inputs.speed || ! inputs.tm || ! inputs.tr ) {
		return;
	}
	const cfg = JSON.parse( cfgEl.textContent );
	const t = cfg.i18n;
	const data = cfg.data;
	const out = {};
	root.querySelectorAll( '[data-rbx-out]' ).forEach( ( e ) => {
		out[ e.dataset.rbxOut ] = e;
	} );
	const optsBody = root.querySelector( '[data-rbx-upg-opts]' );
	const zoneBody = root.querySelector( '[data-rbx-upg-zones]' );
	const live = root.querySelector( '[data-rbx-live]' );
	let timer;

	// One number box: its value, null when it is optional and empty, or false on an error.
	const read = ( key, optional ) => {
		const box = inputs[ key ];
		const err = document.getElementById( box.id + '-e' );
		if ( optional && box.value.trim() === '' ) {
			err.hidden = true;
			box.removeAttribute( 'aria-invalid' );
			return null;
		}
		const p = parseNumber( box.value, cfg.locale, cfg.ladder, '', { max: 1e21 } );
		if ( ! p.ok ) {
			err.textContent = t[ p.error ] || t.invalid;
			err.hidden = false;
			box.setAttribute( 'aria-invalid', 'true' );
			return false;
		}
		err.hidden = true;
		box.removeAttribute( 'aria-invalid' );
		return p.value;
	};

	const slugAt = ( rows, i ) => ( rows[ i ] ? rows[ i ].slug : '' );
	const writeHash = () => {
		const p = new URLSearchParams();
		for ( const k of [ 'cash', 'speed', 'income', 'spm' ] ) {
			if ( inputs[ k ] && inputs[ k ].value.trim() !== '' ) {
				p.set( k, inputs[ k ].value.trim() );
			}
		}
		p.set( 'tm', slugAt( data.treadmills, Number( inputs.tm.value ) ) );
		p.set( 'tr', slugAt( data.trails, Number( inputs.tr.value ) ) );
		if ( inputs.to && inputs.to.value !== '-1' ) {
			p.set( 'to', inputs.to.value );
		}
		history.replaceState( null, '', '#' + p.toString() );
	};

	const update = ( announce, save ) => {
		const cash = read( 'cash', false );
		const speed = read( 'speed', false );
		const income = inputs.income ? read( 'income', true ) : null;
		const spm = inputs.spm ? read( 'spm', true ) : null;
		if ( cash === false || speed === false || income === false || spm === false ) {
			// A bad box never leaves an old answer on screen.
			for ( const k of [ 'per', 'goal', 'best', 'save' ] ) {
				out[ k ].textContent = '—';
			}
			optsBody.replaceChildren();
			zoneBody.replaceChildren();
			return;
		}
		const r = compute( data, cash, speed, Number( inputs.tm.value ), Number( inputs.tr.value ), inputs.to ? Number( inputs.to.value ) : -1, income );
		const x = texts( data, r, t, cfg.locale, cfg.ladder, spm );
		for ( const k of [ 'per', 'goal', 'best', 'save' ] ) {
			out[ k ].textContent = x[ k ];
		}
		if ( x.opts.length ) {
			optsBody.replaceChildren(
				...x.opts.map( ( o ) => {
					const tr = document.createElement( 'tr' );
					const th = el( 'th', o.name, { scope: 'row', class: 'rbx-cell-name' } );
					th.append( el( 'span', o.kind + ( o.mark ? ' · ' + o.mark : '' ), { class: 'rbx-advisor__pet' } ) );
					tr.append( th, el( 'td', o.price, { label: t.col_price } ), el( 'td', o.per, { label: t.col_per } ), el( 'td', o.steps, { label: t.col_steps } ), el( 'td', o.saved, { label: t.col_saved } ), el( 'td', o.wait, { label: t.col_wait } ) );
					return tr;
				} )
			);
		} else {
			const tr = document.createElement( 'tr' );
			tr.append( el( 'td', t.none_left, { colspan: '6' } ) );
			optsBody.replaceChildren( tr );
		}
		if ( x.zones.length ) {
			zoneBody.replaceChildren(
				...x.zones.map( ( z ) => {
					const tr = document.createElement( 'tr' );
					tr.append( el( 'th', z.name, { scope: 'row' } ), el( 'td', z.need, { label: t.col_need } ), el( 'td', z.now, { label: t.col_now } ), el( 'td', z.after, { label: t.col_after } ) );
					return tr;
				} )
			);
		} else {
			const tr = document.createElement( 'tr' );
			tr.append( el( 'td', t.all, { colspan: '4' } ) );
			zoneBody.replaceChildren( tr );
		}
		if ( save ) {
			writeHash();
		}
		if ( announce ) {
			clearTimeout( timer );
			timer = setTimeout( () => {
				live.textContent = fill( t.live, x.per, x.goal );
			}, 600 );
		}
	};

	// Shared or bookmarked setup.
	if ( window.location.hash ) {
		const p = new URLSearchParams( window.location.hash.replace( /^#/, '' ) );
		for ( const k of [ 'cash', 'speed', 'income', 'spm' ] ) {
			const v = p.get( k );
			if ( inputs[ k ] && v !== null && v.length <= 24 ) {
				inputs[ k ].value = v;
			}
		}
		const tm = data.treadmills.findIndex( ( x ) => x.slug === p.get( 'tm' ) );
		const tr = data.trails.findIndex( ( x ) => x.slug === p.get( 'tr' ) );
		if ( tm >= 0 ) {
			inputs.tm.value = String( tm );
		}
		if ( tr >= 0 ) {
			inputs.tr.value = String( tr );
		}
		const to = Number( p.get( 'to' ) );
		if ( inputs.to && p.get( 'to' ) !== null && Number.isInteger( to ) && data.zones[ to ] ) {
			inputs.to.value = String( to );
		}
		update( false, false );
	}

	Object.values( inputs ).forEach( ( e ) => {
		e.addEventListener( e.tagName === 'SELECT' ? 'change' : 'input', () => update( true, true ) );
	} );
	root.querySelector( 'form' ).addEventListener( 'submit', ( e ) => {
		e.preventDefault();
		update( true, true );
	} );
}

if ( typeof document !== 'undefined' ) {
	document.querySelectorAll( '[data-rbx-upg-tool]' ).forEach( init );
}
