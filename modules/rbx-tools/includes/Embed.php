<?php
/**
 * Embeddable calculator (Batch D #7, recovery plan Step 3, 2026-12-07).
 *
 * `/embed/{game folder}/calculator/` serves a bare page with only the game's calculator and a
 * visible credit line, for YouTubers, Discord server sites and fan pages to show in an iframe.
 * It is not a WordPress Page: it is answered at parse_request, so no theme header, menu, ads or
 * analytics load inside other people's sites. It is noindex (meta + X-Robots-Tag), and it is the
 * only URL on the site that may be framed by any origin (the rest stays SAMEORIGIN).
 *
 * `[rbx_embed_code game="sae"]` prints the copy-paste box (pick a starting pet, copy the code)
 * and a live preview on the "Add this calculator to your site" page.
 *
 * Credit link (owner rule: no spam links): the brand name only, visible, never hidden or
 * keyword-stuffed, and the site owner may drop it; Google's link spam policy names
 * keyword-rich or hidden widget links.
 *
 * @package RBX\Tools
 */

declare( strict_types=1 );

namespace RBX\Tools;

use RBX\Data\Api;
use RBX\Data\Config\Game;

defined( 'ABSPATH' ) || exit;

final class Embed {

	/** Games with an embeddable calculator (game key => tool key). */
	public const GAMES = array( 'sae' => 'calculator' );

	/** Height (px) the copy-paste code gives the iframe: fits the calculator and credit on a 390 px phone (676 px measured 2026-12-07; about 460 px in a 720 px column). */
	public const HEIGHT = 680;

	public static function boot(): void {
		add_action( 'parse_request', array( self::class, 'maybe_serve' ), 0 );
		add_shortcode( 'rbx_embed_code', array( self::class, 'shortcode' ) );
	}

	/** Game key for an embed request path such as `embed/steal-an-egg/calculator`, else null. */
	public static function game_for_path( string $path ): ?string {
		if ( ! preg_match( '#^embed/([a-z0-9-]+)/calculator/?$#', trim( $path, '/' ) . '/', $m ) ) {
			return null;
		}
		foreach ( array_keys( self::GAMES ) as $key ) {
			$g = Api::game( $key );
			if ( $g && $g->folder() === $m[1] ) {
				return $key;
			}
		}
		return null;
	}

	public static function url( Game $game ): string {
		return home_url( '/embed/' . $game->folder() . '/calculator/' );
	}

	public static function credit_url( Game $game ): string {
		return home_url( '/' . $game->folder() . '/calculator/' ) . '?utm_source=embed&utm_medium=widget&utm_campaign=calculator';
	}

	/** @param \WP $wp Request. */
	public static function maybe_serve( \WP $wp ): void {
		$key = self::game_for_path( (string) $wp->request );
		if ( null === $key ) {
			return;
		}
		$method = strtoupper( (string) ( $_SERVER['REQUEST_METHOD'] ?? 'GET' ) ); // phpcs:ignore WordPress.Security.ValidatedSanitizedInput
		if ( ! in_array( $method, array( 'GET', 'HEAD' ), true ) ) {
			return;
		}
		$html = self::document( (string) Api::game( $key )?->key() );
		if ( '' === $html ) {
			return;
		}
		status_header( 200 );
		header( 'Content-Type: text/html; charset=UTF-8' );
		header( 'X-Robots-Tag: noindex, follow' );
		header( 'X-Content-Type-Options: nosniff' );
		header( 'Referrer-Policy: strict-origin-when-cross-origin' );
		header( 'Content-Security-Policy: frame-ancestors *' );
		header_remove( 'X-Frame-Options' );
		header( 'Cache-Control: public, max-age=3600' );
		if ( 'HEAD' !== $method ) {
			echo $html; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- built from escaped parts.
		}
		exit;
	}

	/** The whole embed page (empty when the game or its calculator is missing). */
	public static function document( string $key ): string {
		$game = Api::game( $key );
		$tool = self::GAMES[ $key ] ?? '';
		if ( ! $game || '' === $tool ) {
			return '';
		}
		$calc = Calculator::render( $game->key(), $tool, array(), false, false );
		if ( '' === $calc ) {
			return '';
		}
		$name   = $game->name();
		/* translators: %s: game name */
		$title  = sprintf( __( '%s calculator', 'rbx-tools' ), $name );
		$styles = array(
			get_theme_file_uri( 'assets/css/site.css' ) . '?ver=' . rawurlencode( function_exists( 'updateotter_ver' ) ? updateotter_ver( 'assets/css/site.css' ) : RBX_TOOLS_VERSION ),
			RBX_TOOLS_URL . 'blocks/calculator/style.css?ver=' . rawurlencode( Plugin::ver( 'blocks/calculator/style.css' ) ),
		);
		$links = '';
		foreach ( $styles as $s ) {
			$links .= '<link rel="stylesheet" href="' . esc_url( $s ) . '">';
		}
		// Only the calculator's own modules: list/vote helpers that other modules enqueue site-wide have nothing to do here.
		foreach ( array( 'rbx-data-list', 'rbx-data-vote', 'updateotter' ) as $h ) {
			wp_dequeue_script_module( $h );
		}
		ob_start();
		wp_script_modules()->print_import_map();
		wp_script_modules()->print_enqueued_script_modules();
		$scripts = (string) ob_get_clean();

		$credit = sprintf(
			/* translators: %s: link to UpdateOtter */
			esc_html__( 'Calculator by %s', 'rbx-tools' ),
			'<a href="' . esc_url( self::credit_url( $game ) ) . '" target="_blank" rel="noopener">UpdateOtter</a>'
		);
		return '<!DOCTYPE html><html lang="en"><head><meta charset="utf-8">'
			. '<meta name="viewport" content="width=device-width, initial-scale=1">'
			. '<meta name="robots" content="noindex, follow">'
			. '<title>' . esc_html( $title . ' | UpdateOtter' ) . '</title>'
			. $links
			. '<style>' . self::css() . '</style>'
			. '</head><body class="uo-embed-page"><main class="uo-embed">'
			. '<h1 class="uo-embed__title">' . esc_html( $title ) . '</h1>'
			. $calc
			. '<p class="uo-embed__credit">' . $credit . ' · ' . esc_html__( 'Fan-made, not affiliated with Roblox.', 'rbx-tools' ) . '</p>'
			. '</main>' . $scripts . '</body></html>';
	}

	/** Compact layout so the calculator, its source line and the credit fit the iframe height. */
	private static function css(): string {
		return 'body{margin:0;padding:8px}'
			. '.uo-embed{max-width:720px;margin:0 auto}'
			. '.uo-embed__title{font-size:1rem;margin:0 0 6px}'
			. '.uo-embed .rbx-calc{margin:0;padding:12px}'
			. '.uo-embed .rbx-calc__form{gap:8px}.uo-embed .rbx-calc__field{align-content:start}'
			. '.uo-embed .rbx-calc select,.uo-embed .rbx-calc input[type="text"]{min-height:44px}'
			. '.uo-embed .rbx-calc__meta{margin:4px 0 0;font-size:.8rem}'
			. '.uo-embed .rbx-calc__actions,.uo-embed .rbx-calc__formula{display:none}'
			. '.uo-embed__credit{font-size:.85rem;margin:8px 0 0}'
			. '@media (min-width:560px){.uo-embed .rbx-calc__form{grid-template-columns:1fr 1fr;column-gap:12px}}';
	}

	/** Copy-paste code for a site owner; `$pet` is an optional starting pet slug. */
	public static function snippet( Game $game, string $pet = '' ): string {
		// Slugs are [a-z0-9-], so the "&" in the fragment is the only character to leave as it is.
		$src = self::url( $game ) . ( preg_match( '/^[a-z0-9-]+$/', $pet ) ? '#v=1&pet=' . $pet : '' );
		$name = $game->name();
		return '<iframe src="' . str_replace( '"', '', $src ) . '" title="' . esc_attr( $name . ' calculator' ) . '" width="100%" height="' . self::HEIGHT . '" style="border:0;max-width:720px" loading="lazy"></iframe>' . "\n"
			. '<p>' . esc_html( $name ) . ' calculator by <a href="' . esc_attr( home_url( '/' . $game->folder() . '/calculator/' ) ) . '">UpdateOtter</a></p>';
	}

	/** @param array<string, string>|string $atts Attributes. */
	public static function shortcode( $atts ): string {
		$a    = shortcode_atts( array( 'game' => 'sae' ), (array) $atts );
		$game = Api::game( (string) $a['game'] );
		if ( ! $game || ! isset( self::GAMES[ $game->key() ] ) ) {
			return '';
		}
		$ds   = Api::dataset( $game );
		$pets = array();
		foreach ( $ds->all( 'PET', array( 'live' ) ) as $r ) {
			if ( ! empty( $r['slug'] ) ) {
				$pets[ (string) $r['slug'] ] = (string) $r['name'];
			}
		}
		asort( $pets, SORT_NATURAL | SORT_FLAG_CASE );
		$opts = '<option value="">' . esc_html__( 'Default pet', 'rbx-tools' ) . '</option>';
		foreach ( $pets as $slug => $name ) {
			$opts .= '<option value="' . esc_attr( $slug ) . '">' . esc_html( $name ) . '</option>';
		}
		$cfg = array(
			'base'   => self::url( $game ),
			'name'   => $game->name(),
			'credit' => home_url( '/' . $game->folder() . '/calculator/' ),
			'height' => self::HEIGHT,
		);
		wp_enqueue_script_module( 'rbx-embed-code' );
		return '<div class="rbx-embed" data-rbx-embed>'
			. '<p><label for="rbx-embed-pet">' . esc_html__( 'Starting pet (optional)', 'rbx-tools' ) . '</label><br><select id="rbx-embed-pet" data-rbx-embed-pet>' . $opts . '</select></p>'
			. '<p><label for="rbx-embed-code">' . esc_html__( 'Code to paste into your site', 'rbx-tools' ) . '</label><br>'
			. '<textarea id="rbx-embed-code" rows="5" readonly spellcheck="false" style="width:100%;font-family:monospace;font-size:.85rem" data-rbx-embed-code>' . esc_textarea( self::snippet( $game ) ) . '</textarea></p>'
			. '<p><button type="button" class="button" data-rbx-embed-copy hidden>' . esc_html__( 'Copy code', 'rbx-tools' ) . '</button> <span class="rbx-live" role="status" data-rbx-embed-status></span></p>'
			. '<h2 id="preview">' . esc_html__( 'Preview', 'rbx-tools' ) . '</h2>'
			. '<iframe src="' . esc_url( self::url( $game ) ) . '" title="' . esc_attr( $cfg['name'] . ' calculator preview' ) . '" width="100%" height="' . self::HEIGHT . '" style="border:1px solid var(--uo-border,#ddd);border-radius:8px;max-width:720px" loading="lazy" data-rbx-embed-preview></iframe>'
			. '<script type="application/json" class="rbx-embed-config">' . wp_json_encode( $cfg, JSON_HEX_TAG | JSON_HEX_AMP | JSON_UNESCAPED_SLASHES ) . '</script>'
			. '</div>';
	}
}
