// Egg luck calculator (SAE). Twin of RBX\Tools\EggLuck::spawns(), after(), compute(), one_in()
// and count(); the server renders the example and the tables, this module recomputes as the
// player picks an egg. DOM nodes only.
import { parseNumber } from './parse-input.js';
import { formatValue, PCT_ODDS } from './format.js';

// One placeholder may be written %s (translator convention); it is the first argument.
const fill = ( s, ...args ) => args.reduce( ( out, a, i ) => out.split( '%' + ( i + 1 ) + '$s' ).join( a ), args.length === 1 ? s.split( '%s' ).join( args[ 0 ] ) : s );

export const TARGETS = [ 0.5, 0.9, 0.99 ];

// Eggs to check for at least one success with chance `target`, each egg a roll of `p`.
export function spawns( p, target ) {
	if ( p <= 0 || target <= 0 || target >= 1 ) {
		return p > 0 && target <= 0 ? 0 : null;
	}
	if ( p >= 1 ) {
		return 1;
	}
	return Math.max( 1, Math.ceil( Math.log1p( -target ) / Math.log1p( -p ) - 1e-9 ) );
}

// Chance of at least one success in `n` rolls of `p`.
export function after( p, n ) {
	if ( n <= 0 || p <= 0 ) {
		return 0;
	}
	if ( p >= 1 ) {
		return 1;
	}
	return -Math.expm1( n * Math.log1p( -p ) );
}

export function compute( chance, mut, n, targets = TARGETS ) {
	const p = chance * ( mut ? mut.chance : 1 );
	return { p, need: targets.map( ( t ) => spawns( p, t ) ), after: after( p, n ) };
}

export function oneIn( p, t, locale ) {
	if ( p <= 0 ) {
		return t.unknown;
	}
	if ( p >= PCT_ODDS ) {
		return formatValue( p, 'prob', locale );
	}
	return fill( t.one_in_pct, formatValue( Math.max( 1, Math.floor( 1 / p + 0.5 ) ), 'int', locale ), formatValue( p, 'prob', locale ) );
}

// The "eggs checked" box (UO2-25): a whole number from 1 to 1e9, or a parse error code.
export function readChecked( text, locale ) {
	const p = parseNumber( text, locale, null, '', { min: 1, max: 1e9 } );
	return p.ok ? { ok: true, value: Math.floor( p.value ), error: null } : p;
}

export function count( n, t, locale ) {
	return n === null ? t.never : fill( n === 1 ? t.egg_one : t.eggs_n, formatValue( n, 'int', locale ) );
}

function init( root ) {
	const cfgEl = root.querySelector( '.rbx-luck-config' );
	const inputs = {};
	root.querySelectorAll( '[data-rbx-luck]' ).forEach( ( el ) => {
		inputs[ el.dataset.rbxLuck ] = el;
	} );
	if ( ! cfgEl || ! inputs.egg || ! inputs.n ) {
		return;
	}
	const cfg = JSON.parse( cfgEl.textContent );
	const t = cfg.i18n;
	const out = {};
	root.querySelectorAll( '[data-rbx-out]' ).forEach( ( el ) => {
		out[ el.dataset.rbxOut ] = el;
	} );
	const live = root.querySelector( '[data-rbx-live]' );
	const err = document.getElementById( inputs.n.id + '-e' );
	let timer;

	// UO2-25: a bad count shows the error and blanks only the answer that uses it; the
	// per-egg odds still follow the egg box.
	const readN = () => {
		const p = readChecked( inputs.n.value, cfg.locale );
		if ( ! p.ok ) {
			err.textContent = t[ p.error ] || t.invalid;
			err.hidden = false;
			inputs.n.setAttribute( 'aria-invalid', 'true' );
			return null;
		}
		err.hidden = true;
		inputs.n.removeAttribute( 'aria-invalid' );
		return p.value;
	};

	const update = ( announce ) => {
		const egg = cfg.eggs[ Number( inputs.egg.value ) ];
		const mut = inputs.mut && inputs.mut.value !== '' ? cfg.muts[ Number( inputs.mut.value ) ] : null;
		const n = readN();
		if ( ! egg ) {
			return;
		}
		const r = compute( egg.chance, mut, n === null ? 0 : n, cfg.targets );
		out.each.textContent = oneIn( r.p, t, cfg.locale );
		out.n50.textContent = count( r.need[ 0 ], t, cfg.locale );
		out.n90.textContent = count( r.need[ 1 ], t, cfg.locale );
		out.n99.textContent = count( r.need[ 2 ], t, cfg.locale );
		if ( n === null ) {
			out.after_label.textContent = fill( t.after_label, '—' );
			out.after.textContent = '—';
		} else {
			out.after_label.textContent = fill( t.after_label, formatValue( n, 'int', cfg.locale ) );
			out.after.textContent = formatValue( r.after, 'prob', cfg.locale );
		}
		if ( announce ) {
			clearTimeout( timer );
			timer = setTimeout( () => {
				live.textContent = n === null ? err.textContent : fill( t.live, out.each.textContent, out.n90.textContent );
			}, 600 );
		}
	};

	Object.values( inputs ).forEach( ( el ) => {
		el.addEventListener( el.tagName === 'SELECT' ? 'change' : 'input', () => update( true ) );
	} );
	root.querySelector( 'form' ).addEventListener( 'submit', ( e ) => {
		e.preventDefault();
		update( true );
	} );
}

if ( typeof document !== 'undefined' ) {
	document.querySelectorAll( '[data-rbx-luck-tool]' ).forEach( init );
}
