// Embed code box: the JS code text matches RBX\Tools\Embed::snippet() and only clean pet slugs reach the URL.
import { test } from 'node:test';
import assert from 'node:assert/strict';
import { embedSrc, snippet } from '../assets/js/embed-code.js';

const cfg = { base: 'https://updateotter.com/embed/steal-an-egg/calculator/', name: 'Steal an Egg', credit: 'https://updateotter.com/steal-an-egg/calculator/', height: 680 };

test( 'default code has no fragment', () => {
	assert.equal( snippet( cfg, '' ),
		'<iframe src="https://updateotter.com/embed/steal-an-egg/calculator/" title="Steal an Egg calculator" width="100%" height="680" style="border:0;max-width:720px" loading="lazy"></iframe>\n'
		+ '<p>Steal an Egg calculator by <a href="https://updateotter.com/steal-an-egg/calculator/">UpdateOtter</a></p>' );
} );

test( 'a pet slug becomes calculator state in the fragment', () => {
	assert.equal( embedSrc( cfg.base, 'nebuloth-kraken' ), cfg.base + '#v=1&pet=nebuloth-kraken' );
} );

test( 'anything that is not a slug is dropped', () => {
	assert.equal( embedSrc( cfg.base, '"><script>' ), cfg.base );
	assert.equal( embedSrc( cfg.base, 'Kraken' ), cfg.base );
} );
