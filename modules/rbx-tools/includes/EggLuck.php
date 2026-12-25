<?php
/**
 * Egg luck calculator (SAE): how many eggs a player has to check in a biome for a 50%, 90% or 99%
 * chance that the egg they want spawns at least once, optionally with a colour mutation rolled at
 * the hatch (Silver, Golden, Rainbow). Each spawned egg is an independent roll with the egg's
 * `spawn_chance_prob` (community wiki Drop Rates, from the game files); a mutation multiplies that
 * by its roll chance (`chance_prob`). Eggs come from Advisor::data(), so all SAE tools agree.
 * The server renders the example and the full reference table; egg-luck.js recomputes (twin).
 *
 * @package RBX\Tools
 */

declare( strict_types=1 );

namespace RBX\Tools;

use RBX\Data\Api;
use RBX\Data\Content\Lang;
use RBX\Data\Data\Dataset;
use RBX\Data\Format\Number;

defined( 'ABSPATH' ) || exit;

/**
 * Shortcode [rbx_egg_luck game="sae" egg="Phoenix Egg" eggs="500" trip=""].
 * `trip` is an optional example of the player's own seconds per egg (empty by default).
 */
final class EggLuck {

	/** The chances the calculator answers "how many eggs for…". */
	public const TARGETS = array( 0.5, 0.9, 0.99 );

	/** Seconds per egg the "your trip time" box accepts (Phase 6). Twin of TRIP_MIN/TRIP_MAX in egg-luck.js. */
	public const TRIP_MIN = 1;
	public const TRIP_MAX = 3600;

	/** @param array<string, string>|string $atts Attributes. */
	public static function shortcode( $atts ): string {
		$a = shortcode_atts(
			array(
				'game' => '',
				'egg'  => '',
				'eggs' => '100',
				'trip' => '',
			),
			(array) $atts
		);
		return self::render( (string) $a['game'], (string) $a['egg'], is_numeric( $a['eggs'] ) ? max( 0, (int) $a['eggs'] ) : 100, self::trip_ok( $a['trip'] ) );
	}

	/**
	 * Eggs with a known spawn chance, biome by biome (Speed order), most common first, and the
	 * live colour mutations that are rolled at the hatch with a known chance.
	 *
	 * @return array{zones: array<int, array{name: string, speed: float}>, eggs: array<int, array<string, mixed>>, muts: array<int, array<string, mixed>>, community: bool}
	 */
	public static function data( Dataset $ds ): array {
		$adv  = Advisor::data( $ds );
		$eggs = array_values( array_filter( $adv['eggs'], static fn( $e ) => null !== $e['chance'] ) );
		usort( $eggs, static fn( $a, $b ) => ( $a['zone'] <=> $b['zone'] ) ?: ( $b['chance'] <=> $a['chance'] ) ?: strcmp( $a['egg'], $b['egg'] ) );
		$eggs = array_map(
			static fn( $e ) => array(
				'egg'    => $e['egg'],
				'pet'    => $e['pet'],
				'url'    => $e['url'],
				'zone'   => $e['zone'],
				'chance' => $e['chance'],
				'event'  => $e['event'],
			),
			$eggs
		);
		$muts = array();
		foreach ( $ds->all( 'MUT', array( 'live' ) ) as $m ) {
			$c = $m['data']['chance_prob'] ?? null;
			if ( is_numeric( $c ) && (float) $c > 0 && (float) $c < 1 ) {
				$muts[] = array(
					'name'   => (string) $m['name'],
					'chance' => (float) $c,
					'mult'   => is_numeric( $m['data']['income_mult'] ?? null ) ? (float) $m['data']['income_mult'] : null,
				);
			}
		}
		// Most common roll first.
		usort( $muts, static fn( $a, $b ) => ( $b['chance'] <=> $a['chance'] ) ?: strcmp( $a['name'], $b['name'] ) );
		return array(
			'zones'     => $adv['zones'],
			'eggs'      => $eggs,
			'muts'      => $muts,
			'community' => $adv['community'],
		);
	}

	/**
	 * Eggs to check for at least one success with chance `target`, each egg a roll of `p`.
	 * Null when it can never happen. Twin of spawns() in egg-luck.js.
	 */
	public static function spawns( float $p, float $target ): ?int {
		if ( $p <= 0 || $target <= 0 || $target >= 1 ) {
			return $p > 0 && $target <= 0 ? 0 : null;
		}
		if ( $p >= 1 ) {
			return 1;
		}
		// The small epsilon keeps an exact answer (such as 1 egg at 50% for p = 0.5) from rounding up.
		return max( 1, (int) ceil( log1p( -$target ) / log1p( -$p ) - 1e-9 ) );
	}

	/** Chance of at least one success in `n` rolls of `p`. Twin of after() in egg-luck.js. */
	public static function after( float $p, int $n ): float {
		if ( $n <= 0 || $p <= 0 ) {
			return 0.0;
		}
		if ( $p >= 1 ) {
			return 1.0;
		}
		return -expm1( $n * log1p( -$p ) );
	}

	/**
	 * Twin of compute() in egg-luck.js.
	 *
	 * @param array<string, mixed>|null $mut One of data()['muts'], or null for any colour.
	 * @return array{p: float, need: array<int, int|null>, after: float}
	 */
	public static function compute( float $chance, ?array $mut, int $n ): array {
		$p    = $chance * ( null === $mut ? 1.0 : (float) $mut['chance'] );
		$need = array();
		foreach ( self::TARGETS as $t ) {
			$need[] = self::spawns( $p, $t );
		}
		return array(
			'p'     => $p,
			'need'  => $need,
			'after' => self::after( $p, $n ),
		);
	}

	/** "1 in 450 (0.22%)", or "73%" from Number::PCT_ODDS up (N1). Twin of oneIn() in egg-luck.js. */
	public static function one_in( float $p, array $t, string $loc ): string {
		if ( $p <= 0 ) {
			return $t['unknown'];
		}
		if ( $p >= Number::PCT_ODDS ) {
			return Number::format( $p, 'prob', $loc );
		}
		return self::fill( $t['one_in_pct'], Number::format( max( 1.0, floor( 1 / $p + 0.5 ) ), 'int', $loc ), Number::format( $p, 'prob', $loc ) );
	}

	/** A seconds-per-egg value inside TRIP_MIN..TRIP_MAX, or null. Twin of readTrip() in egg-luck.js. */
	public static function trip_ok( $v ): ?float {
		if ( ! is_numeric( $v ) ) {
			return null;
		}
		$v = (float) $v;
		return $v >= self::TRIP_MIN && $v <= self::TRIP_MAX ? $v : null;
	}

	/** Hours to check `need` eggs at `secs` seconds each, or null. Twin of hours() in egg-luck.js. */
	public static function hours( ?int $need, ?float $secs ): ?float {
		if ( null === $need || null === $secs || $secs <= 0 ) {
			return null;
		}
		return ( $need * $secs ) / 3600;
	}

	/** "45 min", "1 hour", "5.8 hours", "Never" or a dash. Twin of timeText() in egg-luck.js. */
	public static function time_text( ?float $h, ?int $need, array $t, string $loc ): string {
		if ( null === $need ) {
			return $t['never'];
		}
		if ( null === $h ) {
			return '—';
		}
		$min = max( 1, (int) round( $h * 60 ) );
		if ( $min < 60 ) {
			return self::fill( $t['time_min'], Number::format( (float) $min, 'int', $loc ) );
		}
		$txt = Number::format( $h, 'decimal(1)', $loc );
		return Number::format( 1.0, 'decimal(1)', $loc ) === $txt ? $t['time_hour_one'] : self::fill( $t['time_hours'], $txt );
	}

	/** An egg count, or "never". Twin of count() in egg-luck.js. */
	public static function count( ?int $n, array $t, string $loc ): string {
		return null === $n ? $t['never'] : self::fill( 1 === $n ? $t['egg_one'] : $t['eggs_n'], Number::format( (float) $n, 'int', $loc ) );
	}

	public static function render( string $game_key, string $egg_name, int $n, ?float $trip = null ): string {
		$game = Api::game( $game_key );
		if ( ! $game || null === $game->field( 'BIO', 'unlock_speed_required' ) || null === $game->field( 'EGG', 'spawn_chance_prob' ) || null === $game->entity( 'MUT' ) ) {
			return '';
		}
		$ds   = Api::dataset( $game );
		$data = self::data( $ds );
		if ( ! $data['eggs'] ) {
			return '';
		}
		\RBX\Data\Cache\Purge::tag_game( $game );
		$loc = Lang::num();
		$id  = 'rbx-luck-' . wp_unique_id();
		$t   = self::strings();
		$sel = 0;
		foreach ( $data['eggs'] as $i => $e ) {
			if ( 0 === strcasecmp( $e['egg'], $egg_name ) ) {
				$sel = $i;
				break;
			}
		}
		$egg = $data['eggs'][ $sel ];
		$r   = self::compute( $egg['chance'], null, $n );

		// Egg picker: one group per biome, most common egg first.
		$opts = '';
		$zone = null;
		foreach ( $data['eggs'] as $i => $e ) {
			if ( $e['zone'] !== $zone ) {
				$opts .= ( null === $zone ? '' : '</optgroup>' ) . '<optgroup label="' . esc_attr( $data['zones'][ $e['zone'] ]['name'] ) . '">';
				$zone  = $e['zone'];
			}
			$opts .= '<option value="' . esc_attr( (string) $i ) . '"' . selected( $i, $sel, false ) . '>' . esc_html( $e['egg'] . ' (' . Advisor::event_odds( $e['chance'] >= Number::PCT_ODDS ? Number::format( $e['chance'], 'prob', $loc ) : self::fill( $t['one_in'], Number::format( max( 1.0, floor( 1 / $e['chance'] + 0.5 ) ), 'int', $loc ) ), $e['event'], $t ) . ')' ) . '</option>';
		}
		$opts .= '</optgroup>';
		$mopts = '<option value="">' . esc_html( $t['any_colour'] ) . '</option>';
		foreach ( $data['muts'] as $i => $m ) {
			$mopts .= '<option value="' . esc_attr( (string) $i ) . '">' . esc_html( $m['name'] . ' (' . self::fill( $t['one_in_hatches'], Number::format( max( 1.0, floor( 1 / $m['chance'] + 0.5 ) ), 'int', $loc ) ) . ')' ) . '</option>';
		}
		$fid = static fn( string $k ): string => $id . '-' . $k;

		$out  = '<section class="rbx-calc rbx-advisor rbx-luck" id="' . esc_attr( $id ) . '" aria-label="' . esc_attr__( 'Egg luck calculator', 'rbx-tools' ) . '" data-rbx-luck-tool>';
		$out .= '<form class="rbx-calc__form" novalidate>';
		$out .= '<div class="rbx-calc__field"><label for="' . esc_attr( $fid( 'egg' ) ) . '">' . esc_html__( 'The egg you want', 'rbx-tools' ) . '</label><select id="' . esc_attr( $fid( 'egg' ) ) . '" name="egg" data-rbx-luck="egg">' . $opts . '</select></div>';
		if ( $data['muts'] ) {
			$out .= '<div class="rbx-calc__field"><label for="' . esc_attr( $fid( 'mut' ) ) . '">' . esc_html__( 'Colour mutation (optional)', 'rbx-tools' ) . '</label><p class="rbx-advisor__hint" id="' . esc_attr( $fid( 'mut' ) ) . '-h">' . esc_html__( 'A colour rolled when the egg hatches. Pick one to see the odds of that colour on that pet.', 'rbx-tools' ) . '</p><select id="' . esc_attr( $fid( 'mut' ) ) . '" name="mut" data-rbx-luck="mut" aria-describedby="' . esc_attr( $fid( 'mut' ) ) . '-h">' . $mopts . '</select></div>';
		}
		$out .= '<div class="rbx-calc__field"><label for="' . esc_attr( $fid( 'n' ) ) . '">' . esc_html__( 'Eggs you check in that biome', 'rbx-tools' ) . '</label><p class="rbx-advisor__hint" id="' . esc_attr( $fid( 'n' ) ) . '-h">' . esc_html__( 'Every egg that spawns there counts, whatever kind it turns out to be.', 'rbx-tools' ) . '</p>'
			. '<span class="rbx-calc__num"><input type="text" id="' . esc_attr( $fid( 'n' ) ) . '" name="n" value="' . esc_attr( Number::format( (float) $n, 'int', $loc ) ) . '" inputmode="numeric" autocomplete="off" spellcheck="false" maxlength="12" enterkeyhint="done" data-rbx-luck="n" aria-describedby="' . esc_attr( $fid( 'n' ) ) . '-h ' . esc_attr( $fid( 'n' ) ) . '-e"></span>'
			. '<p class="rbx-calc__err" id="' . esc_attr( $fid( 'n' ) ) . '-e" hidden></p></div>';
		$out .= '<div class="rbx-calc__field"><label for="' . esc_attr( $fid( 'trip' ) ) . '">' . esc_html__( 'Your seconds per egg (optional)', 'rbx-tools' ) . '</label><p class="rbx-advisor__hint" id="' . esc_attr( $fid( 'trip' ) ) . '-h">' . esc_html__( 'Your own timing: time one trip to an egg and back, or from one egg to the next, with a stopwatch. We do not know your Speed or route, so the hours below are only as good as this number.', 'rbx-tools' ) . '</p>'
			. '<span class="rbx-calc__num"><input type="text" id="' . esc_attr( $fid( 'trip' ) ) . '" name="trip" value="' . esc_attr( null === $trip ? '' : Number::format( $trip, 'decimal(1)', $loc ) ) . '" placeholder="' . esc_attr__( 'e.g. 20', 'rbx-tools' ) . '" inputmode="decimal" autocomplete="off" spellcheck="false" maxlength="8" enterkeyhint="done" data-rbx-luck="trip" aria-describedby="' . esc_attr( $fid( 'trip' ) ) . '-h ' . esc_attr( $fid( 'trip' ) ) . '-e"></span>'
			. '<p class="rbx-calc__err" id="' . esc_attr( $fid( 'trip' ) ) . '-e" hidden></p></div>';
		$out .= '</form>';
		$out .= '<noscript><p class="rbx-note">' . esc_html__( 'Turn on JavaScript to change the egg; the table below has the numbers for every egg.', 'rbx-tools' ) . '</p></noscript>';
		$out .= '<div class="rbx-calc__result"><dl class="rbx-calc__outs">'
			. '<div class="rbx-calc__out"><dt>' . esc_html__( 'Chance for each egg', 'rbx-tools' ) . '</dt><dd data-rbx-out="each">' . esc_html( self::one_in( $r['p'], $t, $loc ) ) . '</dd></div>'
			. '<div class="rbx-calc__out"><dt>' . esc_html__( 'Eggs for a 50% chance', 'rbx-tools' ) . '</dt><dd data-rbx-out="n50">' . esc_html( self::count( $r['need'][0], $t, $loc ) ) . '</dd></div>'
			. '<div class="rbx-calc__out"><dt>' . esc_html__( 'Eggs for a 90% chance', 'rbx-tools' ) . '</dt><dd data-rbx-out="n90">' . esc_html( self::count( $r['need'][1], $t, $loc ) ) . '</dd></div>'
			. '<div class="rbx-calc__out"><dt>' . esc_html__( 'Eggs for a 99% chance', 'rbx-tools' ) . '</dt><dd data-rbx-out="n99">' . esc_html( self::count( $r['need'][2], $t, $loc ) ) . '</dd></div>'
			. '<div class="rbx-calc__out"><dt data-rbx-out="after_label">' . esc_html( self::fill( $t['after_label'], Number::format( (float) $n, 'int', $loc ) ) ) . '</dt><dd data-rbx-out="after">' . esc_html( Number::format( $r['after'], 'prob', $loc ) ) . '</dd></div>'
			. '</dl>'
			. '<p class="rbx-calc__meta">' . esc_html__( 'In time, at your own pace (your timing, not ours):', 'rbx-tools' ) . '</p>'
			. '<dl class="rbx-calc__outs">'
			. '<div class="rbx-calc__out"><dt>' . esc_html__( 'Eggs you check per hour', 'rbx-tools' ) . '</dt><dd data-rbx-out="per_hour">' . esc_html( null === $trip ? '—' : Number::format( 3600 / $trip, 'decimal(1)', $loc ) ) . '</dd></div>'
			. '<div class="rbx-calc__out"><dt>' . esc_html__( 'Time for a 50% chance', 'rbx-tools' ) . '</dt><dd data-rbx-out="h50">' . esc_html( self::time_text( self::hours( $r['need'][0], $trip ), $r['need'][0], $t, $loc ) ) . '</dd></div>'
			. '<div class="rbx-calc__out"><dt>' . esc_html__( 'Time for a 90% chance', 'rbx-tools' ) . '</dt><dd data-rbx-out="h90">' . esc_html( self::time_text( self::hours( $r['need'][1], $trip ), $r['need'][1], $t, $loc ) ) . '</dd></div>'
			. '<div class="rbx-calc__out"><dt>' . esc_html__( 'Time for a 99% chance', 'rbx-tools' ) . '</dt><dd data-rbx-out="h99">' . esc_html( self::time_text( self::hours( $r['need'][2], $trip ), $r['need'][2], $t, $loc ) ) . '</dd></div>'
			. '</dl></div>';
		$out .= '<p class="rbx-calc__meta">' . esc_html( $data['community'] ? __( 'Spawn and mutation chances come from the community wiki, which read them from the game files. We have not tested them in the game ourselves. Luck boosts and events are not counted. Each egg is treated as an independent roll: earlier eggs do not change the next one.', 'rbx-tools' ) : __( 'Luck boosts and events are not counted. Each egg is treated as an independent roll: earlier eggs do not change the next one.', 'rbx-tools' ) ) . '</p>';
		$out .= '<p class="screen-reader-text" role="status" aria-live="polite" aria-atomic="true" data-rbx-live></p>';
		$config = array(
			'locale'  => $loc,
			'eggs'    => $data['eggs'],
			'muts'    => $data['muts'],
			'targets' => self::TARGETS,
			'i18n'    => $t,
		);
		$out .= '<script type="application/json" class="rbx-luck-config">' . wp_json_encode( $config, JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES ) . '</script></section>';
		$out .= self::tables( $data, $t, $loc );
		wp_enqueue_script_module( 'rbx-egg-luck' );
		wp_enqueue_style( 'rbx-calculator-style' );
		return $out;
	}

	/** Reference tables: every egg, then every rolled colour mutation (server-rendered, crawlable). */
	private static function tables( array $data, array $t, string $loc ): string {
		$rows = '';
		foreach ( $data['eggs'] as $e ) {
			$r    = self::compute( $e['chance'], null, 0 );
			$pet  = '' !== $e['url'] ? '<a href="' . esc_url( $e['url'] ) . '">' . esc_html( $e['pet'] ) . '</a>' : esc_html( $e['pet'] );
			$rows .= '<tr><th scope="row" class="rbx-cell-name">' . esc_html( $e['egg'] ) . '<span class="rbx-advisor__pet">' . esc_html( $t['hatches'] ) . ' ' . $pet . '</span></th>'
				. '<td data-label="' . esc_attr( $t['col_biome'] ) . '">' . esc_html( $data['zones'][ $e['zone'] ]['name'] ) . '</td>'
				. '<td data-label="' . esc_attr( $t['col_each'] ) . '">' . esc_html( Advisor::event_odds( self::one_in( $r['p'], $t, $loc ), $e['event'], $t ) ) . '</td>'
				. '<td data-label="' . esc_attr( $t['col_50'] ) . '">' . esc_html( self::count( $r['need'][0], $t, $loc ) ) . '</td>'
				. '<td data-label="' . esc_attr( $t['col_90'] ) . '">' . esc_html( self::count( $r['need'][1], $t, $loc ) ) . '</td></tr>';
		}
		$out = '<h2 class="wp-block-heading" id="every-egg">' . esc_html__( 'Eggs needed for every egg', 'rbx-tools' ) . '</h2>'
			. '<div class="rbx-table-wrap"><table class="rbx-table rbx-table--list"><caption>' . esc_html__( 'Biome eggs', 'rbx-tools' ) . '</caption><thead><tr>'
			. '<th scope="col">' . esc_html( $t['col_egg'] ) . '</th><th scope="col">' . esc_html( $t['col_biome'] ) . '</th><th scope="col">' . esc_html( $t['col_each'] ) . '</th><th scope="col">' . esc_html( $t['col_50'] ) . '</th><th scope="col">' . esc_html( $t['col_90'] ) . '</th>'
			. '</tr></thead><tbody>' . $rows . '</tbody></table></div>';
		if ( $data['muts'] ) {
			$mrows = '';
			foreach ( $data['muts'] as $m ) {
				$r      = self::compute( 1.0, $m, 0 );
				$mrows .= '<tr><th scope="row" class="rbx-cell-name">' . esc_html( $m['name'] ) . '</th>'
					. '<td data-label="' . esc_attr( $t['col_mult'] ) . '">' . esc_html( null === $m['mult'] ? '—' : '×' . Number::format( $m['mult'], 'decimal(2)', $loc ) ) . '</td>'
					. '<td data-label="' . esc_attr( $t['col_hatch'] ) . '">' . esc_html( self::one_in( $r['p'], $t, $loc ) ) . '</td>'
					. '<td data-label="' . esc_attr( $t['col_h50'] ) . '">' . esc_html( self::fill( $t['hatches_n'], Number::format( (float) $r['need'][0], 'int', $loc ) ) ) . '</td>'
					. '<td data-label="' . esc_attr( $t['col_h90'] ) . '">' . esc_html( self::fill( $t['hatches_n'], Number::format( (float) $r['need'][1], 'int', $loc ) ) ) . '</td></tr>';
			}
			$out .= '<h2 class="wp-block-heading" id="mutation-odds">' . esc_html__( 'Hatches needed for each colour mutation', 'rbx-tools' ) . '</h2>'
				. '<div class="rbx-table-wrap"><table class="rbx-table rbx-table--list"><caption>' . esc_html__( 'Colour mutations', 'rbx-tools' ) . '</caption><thead><tr>'
				. '<th scope="col">' . esc_html__( 'Mutation', 'rbx-tools' ) . '</th><th scope="col">' . esc_html( $t['col_mult'] ) . '</th><th scope="col">' . esc_html( $t['col_hatch'] ) . '</th><th scope="col">' . esc_html( $t['col_h50'] ) . '</th><th scope="col">' . esc_html( $t['col_h90'] ) . '</th>'
				. '</tr></thead><tbody>' . $mrows . '</tbody></table></div>';
		}
		return $out;
	}

	private static function fill( string $s, string ...$args ): string {
		if ( 1 === count( $args ) ) {
			$s = str_replace( '%s', $args[0], $s );
		}
		foreach ( $args as $i => $a ) {
			$s = str_replace( '%' . ( $i + 1 ) . '$s', $a, $s );
		}
		return $s;
	}

	/** @return array<string, string> */
	public static function strings(): array {
		return array(
			/* translators: 1: number of eggs, as in "1 in 450", 2: percent */
			'one_in_pct'     => __( '1 in %1$s (%2$s)', 'rbx-tools' ),
			/* translators: %s: number of eggs, as in "1 in 25" */
			'one_in'         => __( '1 in %s', 'rbx-tools' ),
			/* translators: 1: how often an egg spawns, like "1 in 20", 2: a biome event, like "Tidal Surge" */
			'odds_event'     => __( '%1$s, only during a %2$s', 'rbx-tools' ),
			/* translators: %s: number of hatches, as in "1 in 25 hatches" */
			'one_in_hatches' => __( '1 in %s hatches', 'rbx-tools' ),
			'egg_one'        => __( '1 egg', 'rbx-tools' ),
			/* translators: %s: number of eggs */
			'eggs_n'         => __( '%s eggs', 'rbx-tools' ),
			/* translators: %s: number of hatches */
			'hatches_n'      => __( '%s hatches', 'rbx-tools' ),
			/* translators: %s: number of eggs */
			'after_label'    => __( 'Your chance in %s eggs', 'rbx-tools' ),
			'never'          => __( 'Never', 'rbx-tools' ),
			/* translators: %s: number of minutes */
			'time_min'       => __( '%s min', 'rbx-tools' ),
			'time_hour_one'  => __( '1 hour', 'rbx-tools' ),
			/* translators: %s: number of hours, like 5.8 */
			'time_hours'     => __( '%s hours', 'rbx-tools' ),
			/* translators: %s: time, like 5.8 hours */
			'live_time'      => __( 'At your pace that is about %s.', 'rbx-tools' ),
			'unknown'        => __( 'Unknown', 'rbx-tools' ),
			'any_colour'     => __( 'Any colour (no mutation needed)', 'rbx-tools' ),
			'hatches'        => __( 'Hatches:', 'rbx-tools' ),
			/* translators: 1: chance, 2: eggs for 90% */
			'live'           => __( '%1$s for each egg. %2$s for a 90 percent chance.', 'rbx-tools' ),
			'col_egg'        => __( 'Egg', 'rbx-tools' ),
			'col_biome'      => __( 'Biome', 'rbx-tools' ),
			'col_each'       => __( 'Chance for each egg', 'rbx-tools' ),
			'col_50'         => __( 'Eggs for 50%', 'rbx-tools' ),
			'col_90'         => __( 'Eggs for 90%', 'rbx-tools' ),
			'col_mult'       => __( 'Income multiplier', 'rbx-tools' ),
			'col_hatch'      => __( 'Chance for each hatch', 'rbx-tools' ),
			'col_h50'        => __( 'Hatches for 50%', 'rbx-tools' ),
			'col_h90'        => __( 'Hatches for 90%', 'rbx-tools' ),
			'empty'          => __( 'Enter a number.', 'rbx-tools' ),
			'invalid'        => __( 'Use digits, like 100 or 1.5K.', 'rbx-tools' ),
			'negative'       => __( 'The number cannot be negative.', 'rbx-tools' ),
			'too_big'        => __( 'That number is too big.', 'rbx-tools' ),
			'too_small'      => __( 'Enter 1 or more.', 'rbx-tools' ),
			'ambiguous'      => __( 'Use a dot for decimals, like 1.5.', 'rbx-tools' ),
		);
	}
}
