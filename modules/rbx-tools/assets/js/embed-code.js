// Copy-paste box for the embeddable calculator. Twin of RBX\Tools\Embed::snippet():
// the code text must stay the same as the server's, so a visitor without JS copies the same thing.
// Text and values only (no HTML parsing).

const esc = ( s ) => String( s ).replace( /&/g, '&amp;' ).replace( /"/g, '&quot;' ).replace( /</g, '&lt;' ).replace( />/g, '&gt;' );

export function embedSrc( base, pet ) {
	return base + ( /^[a-z0-9-]+$/.test( pet || '' ) ? '#v=1&pet=' + pet : '' );
}

export function snippet( cfg, pet ) {
	return '<iframe src="' + embedSrc( cfg.base, pet ).replace( /"/g, '' ) + '" title="' + esc( cfg.name + ' calculator' ) + '" width="100%" height="' + cfg.height + '" style="border:0;max-width:720px" loading="lazy"></iframe>\n'
		+ '<p>' + esc( cfg.name ) + ' calculator by <a href="' + esc( cfg.credit ) + '">UpdateOtter</a></p>';
}

function init( root ) {
	const cfgEl = root.querySelector( '.rbx-embed-config' );
	if ( ! cfgEl ) {
		return;
	}
	const cfg = JSON.parse( cfgEl.textContent );
	const pet = root.querySelector( '[data-rbx-embed-pet]' );
	const code = root.querySelector( '[data-rbx-embed-code]' );
	const copy = root.querySelector( '[data-rbx-embed-copy]' );
	const status = root.querySelector( '[data-rbx-embed-status]' );
	let preview = root.querySelector( '[data-rbx-embed-preview]' );
	const update = () => {
		code.value = snippet( cfg, pet.value );
		if ( preview ) {
			// A new frame: changing only the #fragment of the old one would not reload the calculator.
			const next = preview.cloneNode( false );
			next.src = embedSrc( cfg.base, pet.value );
			preview.replaceWith( next );
			preview = next;
		}
		status.textContent = '';
	};
	pet.addEventListener( 'change', update );
	code.addEventListener( 'focus', () => code.select() );
	copy.hidden = false;
	copy.addEventListener( 'click', async () => {
		try {
			await navigator.clipboard.writeText( code.value );
			status.textContent = 'Copied';
		} catch ( e ) {
			code.focus();
			code.select();
			status.textContent = 'Press Ctrl+C to copy';
		}
	} );
}

if ( typeof document !== 'undefined' ) {
	document.querySelectorAll( '[data-rbx-embed]' ).forEach( init );
}
