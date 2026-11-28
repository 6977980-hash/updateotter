// Collection tracker (SAE pets, Fisch bestiary). RBX\Tools\Collection renders the frame, the
// per-place table and the item list as JSON; this module builds the checklist and keeps the ticks
// in localStorage (`uo-collection-<game>`), only in this browser. Built from DOM nodes only.
import { formatValue } from './format.js';

const fill = ( s, ...args ) => args.reduce( ( out, a, i ) => out.split( '%' + ( i + 1 ) + '$s' ).join( a ), args.length === 1 ? s.split( '%s' ).join( args[ 0 ] ) : s );

export const CODE_PREFIX = 'uo1';

// Saved keys -> Set of current slugs. Unknown keys are dropped; an old slug (renamed record)
// counts for its new slug.
export function restore( saved, items ) {
	const byKey = new Map();
	items.forEach( ( it ) => {
		byKey.set( it.k, it.k );
		( it.o || [] ).forEach( ( old ) => {
			if ( ! byKey.has( old ) ) {
				byKey.set( old, it.k );
			}
		} );
	} );
	const owned = new Set();
	( Array.isArray( saved ) ? saved : [] ).forEach( ( k ) => {
		const cur = typeof k === 'string' ? byKey.get( k ) : undefined;
		if ( cur ) {
			owned.add( cur );
		}
	} );
	return owned;
}

// Overall and per-group progress. Per group: [owned, total].
export function progress( items, groupCount, owned ) {
	const groups = Array.from( { length: groupCount }, () => [ 0, 0 ] );
	let have = 0;
	let leftNow = 0;
	items.forEach( ( it ) => {
		const mine = owned.has( it.k );
		if ( mine ) {
			have++;
		} else if ( ! it.x ) {
			leftNow++;
		}
		it.g.forEach( ( g ) => {
			if ( groups[ g ] ) {
				groups[ g ][ 1 ]++;
				if ( mine ) {
					groups[ g ][ 0 ]++;
				}
			}
		} );
	} );
	return { have, total: items.length, leftNow, groups };
}

// Items for the current view. g: group index or null (all); show: missing | all | owned.
export function view( items, owned, { g = null, show = 'missing', q = '' } = {} ) {
	const needle = q.trim().toLowerCase();
	return items.filter( ( it ) => {
		if ( g !== null && ! it.g.includes( g ) ) {
			return false;
		}
		const mine = owned.has( it.k );
		if ( ( show === 'missing' && mine ) || ( show === 'owned' && ! mine ) ) {
			return false;
		}
		return needle === '' || it.n.toLowerCase().includes( needle );
	} );
}

// The n easiest items still missing that can be got now (server rank `e`, lower = easier).
export function nextUp( items, owned, n = 5, g = null ) {
	return items
		.filter( ( it ) => it.e !== null && it.e !== undefined && ! it.x && ! owned.has( it.k ) && ( g === null || it.g.includes( g ) ) )
		.sort( ( a, b ) => a.e - b.e )
		.slice( 0, n );
}

// Backup code: "uo1:<game>:slug,slug,...". Only the ticked names, nothing about the player.
export function exportCode( game, owned, items ) {
	return CODE_PREFIX + ':' + game + ':' + items.filter( ( it ) => owned.has( it.k ) ).map( ( it ) => it.k ).join( ',' );
}

// Code -> Set of slugs, or null when the code is not for this game.
export function importCode( text, game, items ) {
	const m = String( text ).trim().match( /^uo1:([a-z0-9-]+):([a-z0-9,\-]*)$/i );
	if ( ! m || m[ 1 ] !== game ) {
		return null;
	}
	return restore( m[ 2 ] === '' ? [] : m[ 2 ].split( ',' ), items );
}

function storage() {
	try {
		const s = window.localStorage;
		const probe = 'uo-collection-probe';
		s.setItem( probe, '1' );
		s.removeItem( probe );
		return s;
	} catch ( e ) {
		return null;
	}
}

function el( tag, attrs = {}, ...kids ) {
	const n = document.createElement( tag );
	Object.entries( attrs ).forEach( ( [ k, v ] ) => {
		if ( k === 'text' ) {
			n.textContent = v;
		} else if ( k === 'class' ) {
			n.className = v;
		} else {
			n.setAttribute( k, v );
		}
	} );
	kids.forEach( ( c ) => c && n.appendChild( c ) );
	return n;
}

function init( root ) {
	const cfgEl = root.querySelector( '.rbx-collect-config' );
	if ( ! cfgEl ) {
		return;
	}
	const cfg = JSON.parse( cfgEl.textContent );
	const t = cfg.i18n;
	const items = cfg.items;
	const key = 'uo-collection-' + cfg.game;
	const store = storage();
	const inputs = {};
	root.querySelectorAll( '[data-rbx-collect]' ).forEach( ( n ) => {
		inputs[ n.dataset.rbxCollect ] = n;
	} );
	const out = {};
	root.querySelectorAll( '[data-rbx-out]' ).forEach( ( n ) => {
		out[ n.dataset.rbxOut ] = n;
	} );
	// The per-place table follows the tool on the page.
	const yours = new Map();
	let sib = root.nextElementSibling;
	while ( sib && ! sib.querySelector( '.rbx-collect__table' ) ) {
		sib = sib.nextElementSibling;
	}
	if ( sib ) {
		sib.querySelectorAll( 'tr[data-g]' ).forEach( ( tr ) => yours.set( Number( tr.dataset.g ), tr.querySelector( '[data-rbx-yours]' ) ) );
	}
	const num = ( n ) => formatValue( n, 'int', cfg.locale );

	let owned = new Set();
	if ( store ) {
		try {
			owned = restore( JSON.parse( store.getItem( key ) || '[]' ), items );
		} catch ( e ) {
			owned = new Set();
		}
	} else {
		out.store.textContent = t.no_store;
	}
	const save = () => {
		if ( ! store ) {
			return;
		}
		try {
			if ( owned.size ) {
				store.setItem( key, JSON.stringify( Array.from( owned ) ) );
			} else {
				store.removeItem( key );
			}
		} catch ( e ) {
			// Full or blocked: the ticks still work on this page.
		}
	};

	const filters = () => ( {
		g: inputs.g.value === '' ? null : Number( inputs.g.value ),
		show: inputs.show.value,
		q: inputs.q.value,
	} );

	const summary = () => {
		const p = progress( items, cfg.groups.length, owned );
		out.have.textContent = fill( t.n_of_n, num( p.have ), num( p.total ) );
		out.pct.textContent = formatValue( p.total ? p.have / p.total : 0, 'prob', cfg.locale );
		out.left.textContent = num( p.leftNow );
		out.bar.value = p.have;
		p.groups.forEach( ( [ have, total ], g ) => {
			const cell = yours.get( g );
			if ( cell ) {
				cell.textContent = fill( t.n_of_n, num( have ), num( total ) );
			}
		} );
		inputs.code.value = exportCode( cfg.game, owned, items );
		const f = filters();
		const next = nextUp( items, owned, 5, f.g );
		out.next.replaceChildren( ...next.map( ( it ) => el( 'li', {}, el( 'strong', { text: it.n } ), el( 'span', { class: 'rbx-collect__how', text: ' ' + it.h } ) ) ) );
		out.next_box.hidden = next.length === 0;
		return p;
	};

	const row = ( it ) => {
		const id = root.id + '-i-' + it.k;
		const box = el( 'input', { type: 'checkbox', id, value: it.k } );
		box.checked = owned.has( it.k );
		const badges = el( 'span', { class: 'rbx-collect__meta' } );
		if ( it.r ) {
			badges.appendChild( el( 'span', { class: 'rbx-collect__rarity', text: it.r } ) );
		}
		if ( it.x ) {
			badges.appendChild( el( 'span', { class: 'rbx-collect__lim', text: cfg.kind === 'fish' ? t.event_only : t.limited } ) );
		}
		const li = el(
			'li',
			{ class: 'rbx-collect__item' + ( box.checked ? ' is-owned' : '' ) },
			box,
			el( 'label', { for: id }, el( 'span', { class: 'rbx-collect__name', text: it.n } ), badges, el( 'span', { class: 'rbx-collect__how', text: it.h } ) )
		);
		if ( it.u ) {
			li.appendChild( el( 'a', { href: it.u, class: 'rbx-collect__link', text: cfg.kind === 'fish' && it.u.includes( '#v=' ) ? t.open_calc : t.details, 'aria-label': ( cfg.kind === 'fish' && it.u.includes( '#v=' ) ? t.open_calc : t.details ) + ': ' + it.n } ) );
		}
		return li;
	};

	const list = () => {
		const f = filters();
		const all = view( items, owned, { g: f.g, show: 'all', q: '' } );
		const shown = view( items, owned, f );
		out.list.replaceChildren( ...shown.map( row ) );
		if ( shown.length === 0 ) {
			let msg = t.none_found;
			if ( f.q.trim() === '' ) {
				msg = f.show === 'owned' ? t.none_owned : t.none_left;
			}
			out.shown.textContent = msg;
		} else {
			out.shown.textContent = fill( t.shown, num( shown.length ), num( all.length ) );
		}
	};

	let timer;
	out.list.addEventListener( 'change', ( e ) => {
		const box = e.target;
		if ( ! box || box.type !== 'checkbox' ) {
			return;
		}
		if ( box.checked ) {
			owned.add( box.value );
		} else {
			owned.delete( box.value );
		}
		box.closest( 'li' ).classList.toggle( 'is-owned', box.checked );
		save();
		const p = summary();
		const it = items.find( ( x ) => x.k === box.value );
		clearTimeout( timer );
		timer = setTimeout( () => {
			out.shown.textContent = fill( box.checked ? t.live : t.live_off, it ? it.n : '', num( p.have ), num( p.total ) );
		}, 300 );
		// The row stays until the view changes, so a mis-tap can be undone in place.
	} );
	[ inputs.g, inputs.show ].forEach( ( n ) => n.addEventListener( 'change', () => {
		list();
		summary();
	} ) );
	inputs.q.addEventListener( 'input', list );
	root.querySelector( 'form' ).addEventListener( 'submit', ( e ) => e.preventDefault() );

	inputs.load_btn.addEventListener( 'click', () => {
		const got = importCode( inputs.load.value, cfg.game, items );
		if ( ! got ) {
			out.msg.textContent = t.code_bad;
			return;
		}
		owned = got;
		save();
		inputs.load.value = '';
		out.msg.textContent = fill( t.code_ok, num( owned.size ) );
		list();
		summary();
	} );
	let armed = false;
	inputs.clear.addEventListener( 'click', () => {
		if ( ! armed ) {
			armed = true;
			inputs.clear.textContent = t.clear_again;
			setTimeout( () => {
				armed = false;
				inputs.clear.textContent = t.clear;
			}, 4000 );
			return;
		}
		armed = false;
		inputs.clear.textContent = t.clear;
		owned = new Set();
		save();
		out.msg.textContent = t.cleared;
		list();
		summary();
	} );
	inputs.code.addEventListener( 'focus', () => inputs.code.select() );

	list();
	summary();
}

if ( typeof document !== 'undefined' ) {
	document.querySelectorAll( '[data-rbx-collect-tool]' ).forEach( init );
}
