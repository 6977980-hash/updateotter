// "Total for several pets" under the full calculator (Phase 5 T02, 2026-12-11). The main form is
// pet 1; the player can add more pet rows and tick a Cash game pass (X2 Money), and this module
// adds up their income. It only adds up what the player enters: it does not choose pets.
// Extra rows ride in the URL fragment as r=slug~mutation~weight~count, the pass as x2=1.
// DOM nodes only, text via textContent.
import { parseNumber } from './parse-input.js';
import { formatValue, formatExact } from './format.js';

export const SEP = '~';

// Pure: one row's values (in input order) -> "slug~mut~12.5~3". Empty or null -> ''.
export function encodeRow( values, inputs ) {
	return inputs
		.map( ( d ) => {
			const v = values[ d.key ];
			if ( v === null || v === undefined || v === '' ) {
				return '';
			}
			if ( d.type === 'bool' ) {
				return v ? '1' : '0';
			}
			return typeof v === 'number' ? ( Number.isFinite( v ) ? String( v ) : '' ) : String( v ).split( SEP ).join( '' );
		} )
		.join( SEP );
}

// Pure: "slug~mut~12.5~3" -> raw strings per input key, or null when the part count is wrong.
export function decodeRow( s, inputs ) {
	const parts = String( s ).split( SEP );
	if ( parts.length !== inputs.length ) {
		return null;
	}
	const out = {};
	inputs.forEach( ( d, i ) => {
		out[ d.key ] = parts[ i ];
	} );
	return out;
}

// Pure: row results -> { state, value, pets }. A row is { v, count } or { waiting } or { na } or { bad }.
// state: 'bad' (an input needs fixing) > 'waiting' (data still loading) > 'na' (a pet has no known
// income) > 'ok'. pets = the sum of "how many" over rows, value = sum of incomes x pass multiplier.
export function total( rows, mult ) {
	let value = 0;
	let pets = 0;
	let state = 'ok';
	const rank = { ok: 0, na: 1, waiting: 2, bad: 3 };
	for ( const r of rows ) {
		const s = r.bad ? 'bad' : ( r.waiting ? 'waiting' : ( r.na !== undefined ? 'na' : 'ok' ) );
		if ( rank[ s ] > rank[ state ] ) {
			state = s;
		}
		pets += Number.isFinite( r.count ) ? r.count : 0;
		if ( s === 'ok' ) {
			value += r.v;
		}
	}
	return { state, value: value * ( mult > 0 ? mult : 1 ), pets };
}

const fill = ( s, a ) => String( s ).split( '%s' ).join( a );

export function createMulti( root, cfg, ui ) {
	const box = root.querySelector( '[data-rbx-multi]' );
	if ( ! box || ! cfg.multi ) {
		return null;
	}
	const m = cfg.multi;
	const t = cfg.i18n;
	const list = box.querySelector( '[data-rbx-rows]' );
	const add = box.querySelector( '[data-rbx-add]' );
	const pass = box.querySelector( '[data-rbx-pass]' );
	const out = box.querySelector( '[data-rbx-total]' );
	const outLabel = box.querySelector( '[data-rbx-total-label]' );
	const maxNote = box.querySelector( '[data-rbx-max]' );
	const inputs = cfg.inputs.filter( ( d ) => ui.controls.has( d.key ) && ! cfg.fixed.includes( d.key ) );
	const countKey = ( inputs.find( ( d ) => d.type === 'number' && d.integer && ! d.optional ) || {} ).key;
	const f0 = cfg.formulas[ 0 ] || {};
	const maxRows = Math.max( 1, ( m.max_rows || 10 ) - 1 );
	const rows = [];
	let seq = 0;
	let onChange = () => {};
	box.hidden = false;

	const labelOf = ( c ) => ( c.id ? root.querySelector( 'label[for="' + CSS.escape( c.id ) + '"]' )?.textContent || '' : '' );

	// Type-to-find box for a long cloned select (same rules as ui.js, UO-32 / CR-06).
	function findBox( sel, label, main ) {
		const key = ( v ) => v.trim().toLowerCase();
		const names = new Map();
		for ( const o of sel.options ) {
			if ( o.value !== '' && ! names.has( key( o.textContent ) ) ) {
				names.set( key( o.textContent ), o.value );
			}
		}
		const find = document.createElement( 'input' );
		find.type = 'text';
		find.className = 'rbx-calc__find';
		if ( main && main.id && document.getElementById( main.id + '-list' ) ) {
			find.setAttribute( 'list', main.id + '-list' );
		}
		find.setAttribute( 'aria-label', t.find + ': ' + label );
		find.placeholder = t.find;
		find.autocomplete = 'off';
		find.spellcheck = false;
		find.addEventListener( 'input', ( e ) => {
			e.stopPropagation();
			const slug = names.get( key( find.value ) );
			if ( slug !== undefined && sel.value !== slug ) {
				sel.value = slug;
				onChange();
			}
		} );
		find.addEventListener( 'change', ( e ) => e.stopPropagation() );
		return find;
	}

	function renumber() {
		rows.forEach( ( r, i ) => {
			r.legend.textContent = fill( t.petN, String( i + 2 ) );
			r.remove.setAttribute( 'aria-label', fill( t.removeN, String( i + 2 ) ) );
		} );
		add.disabled = rows.length >= maxRows;
		maxNote.hidden = rows.length < maxRows;
	}

	function addRow( raw = null ) {
		if ( rows.length >= maxRows ) {
			return null;
		}
		const n = ++seq;
		const li = document.createElement( 'li' );
		li.className = 'rbx-calc__row';
		const fs = document.createElement( 'fieldset' );
		const legend = document.createElement( 'legend' );
		fs.append( legend );
		const ctl = new Map();
		for ( const d of inputs ) {
			const main = ui.controls.get( d.key );
			const fid = root.id + '-r' + n + '-' + d.key;
			const wrap = document.createElement( 'div' );
			wrap.className = 'rbx-calc__field';
			const label = document.createElement( 'label' );
			label.htmlFor = fid;
			label.textContent = labelOf( main ) || d.key;
			let c;
			if ( d.type === 'ref' ) {
				c = main.cloneNode( true );
				c.removeAttribute( 'data-rbx-input' );
				c.removeAttribute( 'aria-invalid' );
				// The pet list starts on the first pet, like a fresh calculator; mutation on "none".
				c.value = d.optional ? '' : ( cfg.defaults[ d.key ] || c.options[ 0 ]?.value || '' );
			} else if ( d.type === 'bool' ) {
				c = document.createElement( 'input' );
				c.type = 'checkbox';
				wrap.className += ' rbx-calc__field--check';
			} else {
				c = document.createElement( 'input' );
				c.type = 'text';
				c.inputMode = d.integer ? 'numeric' : 'decimal';
				c.autocomplete = 'off';
				c.spellcheck = false;
				c.maxLength = 24;
				c.value = typeof cfg.defaults[ d.key ] === 'number' ? formatValue( cfg.defaults[ d.key ], d.integer ? 'int' : 'plain', cfg.locale ) : '';
			}
			c.id = fid;
			c.dataset.rbxRowInput = d.key;
			const err = document.createElement( 'p' );
			err.className = 'rbx-calc__err';
			err.id = fid + '-e';
			err.hidden = true;
			c.setAttribute( 'aria-describedby', err.id );
			if ( d.type === 'bool' ) {
				wrap.append( c, ' ', label );
			} else {
				wrap.append( label );
				if ( c.tagName === 'SELECT' && c.options.length > 30 ) {
					wrap.append( findBox( c, label.textContent, main ) );
				}
				wrap.append( c, err );
			}
			fs.append( wrap );
			ctl.set( d.key, { c, err, d } );
		}
		const res = document.createElement( 'p' );
		res.className = 'rbx-calc__row-out';
		const resLabel = document.createElement( 'span' );
		resLabel.textContent = t.rowIncome + ' ';
		const resVal = document.createElement( 'span' );
		resVal.className = 'rbx-calc__v';
		res.append( resLabel, resVal );
		const remove = document.createElement( 'button' );
		remove.type = 'button';
		remove.className = 'button button-secondary rbx-calc__row-remove';
		remove.textContent = t.remove;
		fs.append( res, remove );
		li.append( fs );
		list.append( li );
		const row = { li, legend, remove, ctl, resVal };
		rows.push( row );
		remove.addEventListener( 'click', () => {
			const i = rows.indexOf( row );
			dropRow( row );
			const next = rows[ i ] || rows[ i - 1 ];
			( next ? next.remove : add ).focus();
			onChange();
		} );
		if ( raw ) {
			writeRow( row, raw );
		}
		renumber();
		return row;
	}

	function dropRow( row ) {
		const i = rows.indexOf( row );
		if ( i >= 0 ) {
			rows.splice( i, 1 );
		}
		row.li.remove();
		renumber();
	}

	// raw strings (from the URL) -> controls. Returns false when a pick is unknown (row dropped by caller).
	function writeRow( row, raw ) {
		let ok = true;
		for ( const [ key, { c, d } ] of row.ctl ) {
			const v = raw[ key ] ?? '';
			if ( d.type === 'ref' ) {
				if ( [ ...c.options ].some( ( o ) => o.value === v ) ) {
					c.value = v;
				} else {
					ok = false;
				}
			} else if ( d.type === 'bool' ) {
				c.checked = v === '1';
			} else {
				const num = /^-?\d+(\.\d+)?$/.test( v ) ? Number( v ) : NaN;
				c.value = Number.isFinite( num ) ? formatValue( num, d.integer ? 'int' : 'plain', cfg.locale ) : '';
			}
		}
		return ok;
	}

	function readRow( row ) {
		const values = {};
		let bad = false;
		for ( const [ key, { c, err, d } ] of row.ctl ) {
			let code = null;
			if ( d.type === 'ref' ) {
				values[ key ] = c.value;
				if ( ! d.optional && c.value === '' ) {
					code = 'empty';
				}
			} else if ( d.type === 'bool' ) {
				values[ key ] = c.checked;
			} else if ( d.optional && c.value.trim() === '' ) {
				values[ key ] = null;
			} else {
				const r = parseNumber( c.value, cfg.locale, cfg.ladder, '', {
					integer: !! d.integer,
					min: d.min,
					max: d.max,
					allow_negative: !! d.allow_negative,
				} );
				if ( r.ok ) {
					values[ key ] = r.value;
				} else {
					code = r.error;
				}
			}
			if ( code ) {
				bad = true;
				c.setAttribute( 'aria-invalid', 'true' );
				err.textContent = t[ code ] || t.invalid;
				err.hidden = false;
			} else {
				c.removeAttribute( 'aria-invalid' );
				err.hidden = true;
				err.textContent = '';
			}
		}
		return { values, bad };
	}

	const show = ( node, v ) => {
		node.textContent = formatValue( v, f0.format || 'abbr', cfg.locale, cfg.ladder ) + ( f0.unit ? ' ' + f0.unit : '' );
		node.title = formatExact( v, cfg.locale, cfg.ladder );
	};

	function result( values, bad, data ) {
		const count = countKey && typeof values[ countKey ] === 'number' ? values[ countKey ] : ( countKey ? NaN : 1 );
		if ( bad ) {
			return { bad: true, count };
		}
		return { ...ui.evalFirst( values, data ), count };
	}

	function compute( data ) {
		const main = ui.read();
		const all = [ result( main.values, Object.keys( main.errors ).length > 0, data ) ];
		for ( const row of rows ) {
			const { values, bad } = readRow( row );
			const r = result( values, bad, data );
			all.push( r );
			if ( r.v !== undefined ) {
				show( row.resVal, r.v );
			} else {
				row.resVal.title = '';
				row.resVal.textContent = r.bad ? '—' : ( r.waiting ? '…' : t.unknown );
			}
		}
		const mult = pass && pass.checked ? Number( m.pass_mult ) || 1 : 1;
		const sum = total( all, mult );
		outLabel.textContent = sum.pets === 1 ? t.totalOne : fill( t.totalN, formatValue( sum.pets, 'int', cfg.locale ) );
		out.title = '';
		if ( sum.state === 'ok' ) {
			show( out, sum.value );
		} else {
			out.textContent = sum.state === 'bad' ? t.multiFix : ( sum.state === 'waiting' ? '…' : t.multiUnknown );
		}
		box.classList.toggle( 'is-stale', sum.state === 'bad' );
	}

	// URL fragment parts for the extra rows and the pass.
	function hash() {
		const p = new URLSearchParams();
		for ( const row of rows ) {
			const { values } = readRow( row );
			p.append( 'r', encodeRow( values, inputs ) );
		}
		if ( pass && pass.checked ) {
			p.set( 'x2', '1' );
		}
		const s = p.toString();
		return s === '' ? '' : '&' + s;
	}

	// Returns true when a row in the link named a pick that no longer exists (it is left out).
	function load( params ) {
		let dropped = false;
		for ( const s of params.getAll( 'r' ).slice( 0, maxRows ) ) {
			const raw = decodeRow( s, inputs );
			if ( ! raw ) {
				dropped = true;
				continue;
			}
			const row = addRow();
			if ( row && ! writeRow( row, raw ) ) {
				dropRow( row );
				dropped = true;
			}
		}
		if ( pass ) {
			pass.checked = params.get( 'x2' ) === '1';
		}
		return dropped;
	}

	function reset() {
		rows.splice( 0 ).forEach( ( r ) => r.li.remove() );
		if ( pass ) {
			pass.checked = false;
		}
		renumber();
	}

	add.addEventListener( 'click', () => {
		const row = addRow();
		if ( row ) {
			row.ctl.values().next().value?.c.focus();
		}
		onChange();
	} );
	const debounce = ( fn, ms ) => {
		let id;
		return () => {
			clearTimeout( id );
			id = setTimeout( fn, ms );
		};
	};
	const typed = debounce( () => onChange(), 150 );
	list.addEventListener( 'input', ( e ) => ( e.target.tagName === 'INPUT' && e.target.type === 'text' && ! e.target.classList.contains( 'rbx-calc__find' ) ? typed() : null ) );
	list.addEventListener( 'change', ( e ) => ( e.target.tagName === 'SELECT' || e.target.type === 'checkbox' ) && onChange() );
	if ( pass ) {
		pass.addEventListener( 'change', () => onChange() );
	}
	renumber();

	return {
		compute,
		hash,
		load,
		reset,
		set onChange( fn ) {
			onChange = fn;
		},
	};
}
