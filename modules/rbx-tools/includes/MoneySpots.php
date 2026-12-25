<?php
/**
 * Fisch "Where to earn money with your rod" (Batch C, 2026-11-28). The player picks the rod they
 * use (and, if they like, the time of day, weather and season); the tool ranks every fishing spot
 * by what the fish there sell for, counting only the fish that rod can catch.
 *
 * Rules (ours): a fish counts at a spot when it lives there, its time/weather/season fit the picks
 * (same rules as What can I catch), and the rod can hold it: the wiki says a rod catches a fish only
 * when the rod's max kg is at least the fish's lightest weight. "Everyday catch" is the average sell
 * value at average weight of the Trash to Unusual fish there that need no special bait (the fish you
 * land most of the time; needs 2+ such fish with a value); "Best catch" is the most valuable fish
 * there. We do not know the game's catch odds, so we never show C$ per hour.
 * The server renders the example; money-spots.js recomputes (twin of compute()).
 *
 * @package RBX\Tools
 */

declare( strict_types=1 );

namespace RBX\Tools;

use RBX\Data\Api;
use RBX\Data\Data\Dataset;
use RBX\Data\Format\Number;
use RBX\Data\Render\FishValue;

defined( 'ABSPATH' ) || exit;

/**
 * Shortcode [rbx_money_spots game="fsch" rod="flimsy-rod"].
 */
final class MoneySpots {

	/** Highest rarity sort order that counts as an everyday catch (Trash 1 .. Unusual 4). */
	public const EVERYDAY = 4;

	/** Spots shown in the table. */
	public const SHOW = 10;

	/** Wiki luck bands: under 50 low, 50-85 medium, 85-145 decent, above high. */
	public const LUCK_BANDS = array( 50, 85, 145 );

	/** @param array<string, string>|string $atts Attributes. */
	public static function shortcode( $atts ): string {
		$a = shortcode_atts(
			array(
				'game' => '',
				'rod'  => 'flimsy-rod',
			),
			(array) $atts
		);
		return self::render( (string) $a['game'], (string) $a['rod'] );
	}

	public static function render( string $game_key, string $rod_name ): string {
		$game = Api::game( $game_key );
		if ( ! $game || ! $game->entity( 'ROD' ) || null === $game->field( 'FSH', 'weight_min_kg' ) ) {
			return '';
		}
		$ds   = Api::dataset( $game );
		$data = self::data( $game, $ds );
		if ( ! $data['spots'] || ! $data['fish'] || ! $data['rods'] ) {
			return '';
		}
		\RBX\Data\Cache\Purge::tag_game( $game );
		$ladder = $ds->meta( 'suffix_ladder' );
		$ladder = is_array( $ladder ) ? $ladder : null;
		$loc    = \RBX\Data\Content\Lang::num();
		$id     = 'rbx-money-' . wp_unique_id();
		$rod    = -1;
		foreach ( $data['rods'] as $i => $r ) {
			if ( sanitize_title( $r['name'] ) === $rod_name ) {
				$rod = $i;
			}
		}
		$pick = array(
			'rod'     => $rod,
			'time'    => '',
			'weather' => '',
			'season'  => '',
			'mode'    => 'steady',
		);
		$t    = self::strings();
		$x    = self::texts( self::compute( $data, $pick ), $data, $t, $loc, $ladder );

		$select = static function ( string $key, string $label, array $options, ?string $any, string $sel = '', string $hint = '' ) use ( $id ): string {
			$fid  = $id . '-' . $key;
			$html = '<div class="rbx-calc__field"><label for="' . esc_attr( $fid ) . '">' . esc_html( $label ) . '</label>'
				. ( '' !== $hint ? '<p class="rbx-advisor__hint" id="' . esc_attr( $fid ) . '-h">' . esc_html( $hint ) . '</p>' : '' )
				. '<select id="' . esc_attr( $fid ) . '" name="' . esc_attr( $key ) . '" data-rbx-money="' . esc_attr( $key ) . '"' . ( '' !== $hint ? ' aria-describedby="' . esc_attr( $fid ) . '-h"' : '' ) . '>';
			if ( null !== $any ) {
				$html .= '<option value="">' . esc_html( $any ) . '</option>';
			}
			foreach ( $options as $v => $text ) {
				$html .= '<option value="' . esc_attr( (string) $v ) . '"' . selected( (string) $v, $sel, false ) . '>' . esc_html( (string) $text ) . '</option>';
			}
			return $html . '</select></div>';
		};
		$rods = array( '-1' => __( 'Any rod (no max kg limit)', 'rbx-tools' ) );
		foreach ( $data['rods'] as $i => $r ) {
			$rods[ (string) $i ] = $r['name'];
		}
		$opts = static fn( array $vals ): array => array_combine( $vals, array_map( static fn( $v ) => \RBX\Data\Content\Lang::t( $v ), $vals ) );

		$out  = '<section class="rbx-calc rbx-advisor rbx-money" id="' . esc_attr( $id ) . '" aria-label="' . esc_attr__( 'Where to earn money with your rod', 'rbx-tools' ) . '" data-rbx-money-spots>';
		$out .= '<form class="rbx-calc__form" novalidate>';
		$out .= $select( 'rod', __( 'Your rod', 'rbx-tools' ), $rods, null, (string) $rod, __( 'Event and quest rods are in the list too.', 'rbx-tools' ) );
		$out .= $select(
			'mode',
			__( 'Rank spots by', 'rbx-tools' ),
			array(
				'steady' => __( 'Everyday catch (steady money)', 'rbx-tools' ),
				'top'    => __( 'Best catch (big wins)', 'rbx-tools' ),
			),
			null,
			'steady'
		);
		$out .= $select( 'time', __( 'Time of day', 'rbx-tools' ), $opts( $data['values']['time'] ), __( 'Any time', 'rbx-tools' ) );
		$out .= $select( 'weather', __( 'Weather', 'rbx-tools' ), $opts( $data['values']['weather'] ), __( 'Any weather', 'rbx-tools' ) );
		$out .= $select( 'season', __( 'Season', 'rbx-tools' ), $opts( $data['values']['season'] ), __( 'Any season', 'rbx-tools' ) );
		$out .= '</form>';
		$out .= '<noscript><p class="rbx-note">' . esc_html__( 'Turn on JavaScript to change the picks; the example below is still accurate.', 'rbx-tools' ) . '</p></noscript>';
		$out .= '<div class="rbx-calc__result"><dl class="rbx-calc__outs">'
			. '<div class="rbx-calc__out"><dt>' . esc_html__( 'Best spot for steady money', 'rbx-tools' ) . '</dt><dd data-rbx-out="steady">' . esc_html( $x['steady'] ) . '</dd></div>'
			. '<div class="rbx-calc__out"><dt>' . esc_html__( 'Best spot for a big win', 'rbx-tools' ) . '</dt><dd data-rbx-out="top">' . esc_html( $x['top'] ) . '</dd></div>'
			. '<div class="rbx-calc__out"><dt>' . esc_html__( 'Your rod', 'rbx-tools' ) . '</dt><dd data-rbx-out="rod">' . esc_html( $x['rod'] ) . '</dd></div>'
			. '</dl></div>';
		$out .= '<h3>' . esc_html__( 'Top fishing spots for your rod', 'rbx-tools' ) . '</h3>';
		$out .= '<p class="rbx-advisor__empty" data-rbx-empty' . ( $x['rows'] ? ' hidden' : '' ) . '>' . esc_html( $t['none'] ) . '</p>';
		$out .= '<div class="rbx-table-wrap"><table class="rbx-table rbx-table--list"><thead><tr>'
			. '<th scope="col">' . esc_html__( 'Spot', 'rbx-tools' ) . '</th>';
		foreach ( self::cols( $t ) as $label ) {
			$out .= '<th scope="col">' . esc_html( $label ) . '</th>';
		}
		$out .= '</tr></thead><tbody data-rbx-rows>' . self::rows_html( $x['rows'], $t ) . '</tbody></table></div>';
		$out .= '<p class="rbx-calc__meta">' . esc_html__( 'Spots, fish, weights, baits and conditions come from the community wiki, and we have not tested them in the game ourselves. Sell values are worked out by us with our calculator formula at each fish\'s average weight, with no mutation. "Everyday catch" is the simple average value of the Trash, Common, Uncommon and Unusual fish at the spot that need no special bait. Every fish counts the same: it is not weighted by how often each one bites, because we do not have those chances. Fish with no known value are left out, so only a few spots have enough values to rank, and a fish whose weight is not known counts as one you can catch. This ranks spots; it does not promise C$ per hour.', 'rbx-tools' ) . '</p>';
		$out .= '<p class="screen-reader-text" role="status" aria-live="polite" aria-atomic="true" data-rbx-live></p>';
		$config = array(
			'locale' => $loc,
			'ladder' => $ladder,
			'spots'  => $data['spots'],
			'fish'   => $data['fish'],
			'rods'   => $data['rods'],
			'i18n'   => $t,
		);
		$out .= '<script type="application/json" class="rbx-money-config">' . wp_json_encode( $config, JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES ) . '</script></section>';
		wp_enqueue_script_module( 'rbx-money-spots' );
		wp_enqueue_style( 'rbx-calculator-style' );
		return $out;
	}

	/**
	 * Spots and condition values as What can I catch builds them, one compact row per live fish with
	 * a spot (name, rarity order, spots, conditions, lightest kg, needs a special bait, value), and
	 * the rods (A-Z) with luck, lure speed and max kg.
	 *
	 * @return array{spots: array<int, array<string, mixed>>, values: array<string, array<int, string>>, fish: array<int, array<string, mixed>>, rods: array<int, array<string, mixed>>}
	 */
	public static function data( \RBX\Data\Config\Game $game, Dataset $ds ): array {
		$base = CatchFinder::data( $game, $ds );
		$ix   = array();
		foreach ( $base['spots'] as $i => $s ) {
			$ix[ $s['slug'] ] = $i;
		}
		$fish = array();
		$k    = 0;
		foreach ( $ds->all( 'FSH', array( 'live' ) ) as $f ) {
			if ( '' !== FishValue::event_label( $game, $f ) ) {
				continue;
			}
			$l = array();
			foreach ( (array) ( $f['data']['location_ids'] ?? array() ) as $lid ) {
				$loc = $ds->get( (string) $lid );
				if ( $loc && isset( $ix[ (string) $loc['slug'] ] ) ) {
					$l[] = $ix[ (string) $loc['slug'] ];
				}
			}
			if ( ! $l ) {
				continue;
			}
			$row = $base['fish'][ $k++ ];
			$mn  = $f['data']['weight_min_kg'] ?? null;
			// Same fish, same order as CatchFinder::data(); keep only what this tool needs.
			$fish[] = array(
				'name'    => $row['name'],
				'url'     => $row['url'],
				'ro'      => $row['ro'],
				'l'       => $row['l'],
				'time'    => $row['time'],
				'weather' => $row['weather'],
				'season'  => $row['season'],
				'mn'      => null === $mn || '' === $mn ? null : (float) $mn,
				'bs'      => 'specific' === (string) ( $f['data']['bait_rule'] ?? '' ),
				'v'       => $row['v'],
			);
		}
		$rods = array();
		foreach ( RodPicker::raw( $ds ) as $r ) {
			$rods[] = array(
				'name' => $r['name'],
				'luck' => $r['luck'],
				'lure' => $r['lure'],
				'kg'   => $r['kg'],
				'inf'  => $r['inf'],
			);
		}
		return array(
			'spots'  => array_map( static fn( $s ) => array( 'name' => $s['name'] ), $base['spots'] ),
			'values' => $base['values'],
			'fish'   => $fish,
			'rods'   => $rods,
		);
	}

	/**
	 * Pure rules (twin of compute() in money-spots.js).
	 *
	 * @param array{spots: array<int, array<string, mixed>>, fish: array<int, array<string, mixed>>, rods: array<int, array<string, mixed>>} $data Data.
	 * @param array{rod: int, time: string, weather: string, season: string, mode: string}                                                     $pick Picks.
	 * @return array{rows: array<int, array<string, mixed>>, steady: ?int, top: ?int, rod: ?int, kg_unknown: bool, mode: string}
	 */
	public static function compute( array $data, array $pick ): array {
		$mode = 'top' === $pick['mode'] ? 'top' : 'steady';
		$rod  = isset( $data['rods'][ (int) $pick['rod'] ] ) ? (int) $pick['rod'] : null;
		$r    = null === $rod ? null : $data['rods'][ $rod ];
		// No max kg limit when no rod is picked, the rod has none, or the wiki pages disagree on it.
		$limit = null === $r || $r['inf'] || null === $r['kg'] ? null : (float) $r['kg'];
		$spots = array();
		foreach ( $data['spots'] as $i => $s ) {
			$spots[ $i ] = array(
				'spot'    => $i,
				'n'       => 0,
				'blocked' => 0,
				'sum'     => 0.0,
				'cnt'     => 0,
				'top'     => null,
			);
		}
		foreach ( $data['fish'] as $fi => $f ) {
			$ok = true;
			foreach ( CatchFinder::DIMS as $key ) {
				$want = (string) ( $pick[ $key ] ?? '' );
				$has  = $f[ $key ];
				if ( null !== $has && '' !== $want && $has && ! in_array( $want, $has, true ) ) {
					$ok = false;
				}
			}
			if ( ! $ok ) {
				continue;
			}
			$can = null === $limit || null === $f['mn'] || $f['mn'] <= $limit;
			foreach ( $f['l'] as $i ) {
				if ( ! $can ) {
					++$spots[ $i ]['blocked'];
					continue;
				}
				++$spots[ $i ]['n'];
				if ( null === $f['v'] ) {
					continue;
				}
				$t = $spots[ $i ]['top'];
				if ( null === $t || $f['v'] > $data['fish'][ $t ]['v'] || ( $f['v'] === $data['fish'][ $t ]['v'] && strcmp( $f['name'], $data['fish'][ $t ]['name'] ) < 0 ) ) {
					$spots[ $i ]['top'] = $fi;
				}
				if ( $f['ro'] >= 1 && $f['ro'] <= self::EVERYDAY && ! $f['bs'] ) {
					$spots[ $i ]['sum'] += $f['v'];
					++$spots[ $i ]['cnt'];
				}
			}
		}
		$rows = array();
		foreach ( $spots as $s ) {
			if ( 0 === $s['n'] && 0 === $s['blocked'] ) {
				continue;
			}
			$rows[] = array(
				'spot'    => $s['spot'],
				'n'       => $s['n'],
				'blocked' => $s['blocked'],
				'steady'  => $s['cnt'] >= 2 ? $s['sum'] / $s['cnt'] : null,
				'top'     => $s['top'],
				'topv'    => null === $s['top'] ? null : $data['fish'][ $s['top'] ]['v'],
			);
		}
		$order = static function ( string $k ) use ( $data ): callable {
			return static function ( array $a, array $b ) use ( $k, $data ): int {
				if ( ( null === $a[ $k ] ) !== ( null === $b[ $k ] ) ) {
					return null === $a[ $k ] ? 1 : -1;
				}
				$c = ( $b[ $k ] ?? 0 ) <=> ( $a[ $k ] ?? 0 );
				if ( 0 !== $c ) {
					return $c;
				}
				$c = $b['n'] <=> $a['n'];
				return 0 !== $c ? $c : strcmp( $data['spots'][ $a['spot'] ]['name'], $data['spots'][ $b['spot'] ]['name'] );
			};
		};
		$by_steady = $rows;
		usort( $by_steady, $order( 'steady' ) );
		$by_top = $rows;
		usort( $by_top, $order( 'topv' ) );
		$steady = null !== ( $by_steady[0]['steady'] ?? null ) ? $by_steady[0]['spot'] : null;
		$top    = null !== ( $by_top[0]['topv'] ?? null ) ? $by_top[0]['spot'] : null;
		return array(
			'rows'       => 'top' === $mode ? $by_top : $by_steady,
			'steady'     => $steady,
			'top'        => $top,
			'rod'        => $rod,
			'kg_unknown' => null !== $r && ! $r['inf'] && null === $r['kg'],
			'mode'       => $mode,
		);
	}

	private static function fill( string $s, string ...$args ): string {
		if ( 1 === count( $args ) ) {
			return str_replace( '%s', $args[0], $s );
		}
		foreach ( $args as $i => $a ) {
			$s = str_replace( '%' . ( $i + 1 ) . '$s', $a, $s );
		}
		return $s;
	}

	/** low / medium / decent / high (wiki bands), or '' when the luck is not known. */
	public static function band( ?float $luck ): string {
		if ( null === $luck ) {
			return '';
		}
		if ( $luck < self::LUCK_BANDS[0] ) {
			return 'low';
		}
		if ( $luck < self::LUCK_BANDS[1] ) {
			return 'medium';
		}
		return $luck <= self::LUCK_BANDS[2] ? 'decent' : 'high';
	}

	/**
	 * Display texts (twin of texts() in money-spots.js).
	 *
	 * @return array{steady: string, top: string, rod: string, rows: array<int, array<string, string>>}
	 */
	public static function texts( array $r, array $data, array $t, string $loc, ?array $ladder ): array {
		$fmt   = static fn( float $v ): string => Number::format( $v, 'abbr', $loc, $ladder );
		$int   = static fn( int $n ): string => Number::format( $n, 'int', $loc );
		$find  = static function ( ?int $spot ) use ( $r ): ?array {
			foreach ( $r['rows'] as $row ) {
				if ( $row['spot'] === $spot ) {
					return $row;
				}
			}
			return null;
		};
		$s      = $find( $r['steady'] );
		$steady = null === $s ? $t['no_steady'] : self::fill( $t['steady'], $data['spots'][ $s['spot'] ]['name'], $fmt( (float) $s['steady'] ) );
		$b      = $find( $r['top'] );
		$top    = null === $b ? $t['no_top'] : self::fill( $t['top'], $data['spots'][ $b['spot'] ]['name'], $data['fish'][ $b['top'] ]['name'], $fmt( (float) $b['topv'] ) );
		if ( null !== $b && $data['fish'][ $b['top'] ]['bs'] ) {
			$top .= ' ' . $t['top_bait'];
		}
		$rod = $t['no_rod'];
		if ( null !== $r['rod'] ) {
			$x    = $data['rods'][ $r['rod'] ];
			$band = self::band( $x['luck'] );
			$rod  = '' === $band ? self::fill( $t['rod_tba'], $x['name'] ) : self::fill( $t[ 'luck_' . $band ], $x['name'], Number::format( (float) $x['luck'], 'decimal(3)', $loc ) . '%' );
			if ( $r['kg_unknown'] ) {
				$rod .= ' ' . $t['kg_tba'];
			} else {
				$blocked = 0;
				foreach ( $r['rows'] as $row ) {
					$blocked += $row['blocked'];
				}
				if ( $blocked > 0 ) {
					$rod .= ' ' . self::fill( $t['blocked'], $x['inf'] || null === $x['kg'] ? '' : $fmt( (float) $x['kg'] ) . ' kg' );
				}
			}
		}
		$rows = array();
		foreach ( array_slice( $r['rows'], 0, self::SHOW ) as $row ) {
			$f      = null === $row['top'] ? null : $data['fish'][ $row['top'] ];
			$rows[] = array(
				'name'    => (string) $data['spots'][ $row['spot'] ]['name'],
				'steady'  => null === $row['steady'] ? $t['few'] : $fmt( (float) $row['steady'] ) . ' C$',
				'top'     => null === $f ? $t['tba'] : $f['name'] . ' (' . $fmt( (float) $f['v'] ) . ' C$)',
				'url'     => null === $f ? '' : (string) $f['url'],
				'n'       => $int( $row['n'] ),
				'blocked' => $int( $row['blocked'] ),
			);
		}
		return array(
			'steady' => $steady,
			'top'    => $top,
			'rod'    => $rod,
			'rows'   => $rows,
		);
	}

	/** @return array<string, string> Column key => label (after the spot name). */
	private static function cols( array $t ): array {
		return array(
			'steady'  => $t['col_steady'],
			'top'     => $t['col_top'],
			'n'       => $t['col_n'],
			'blocked' => $t['col_blocked'],
		);
	}

	/** @param array<int, array<string, string>> $rows Rows from texts(). */
	private static function rows_html( array $rows, array $t ): string {
		$out = '';
		foreach ( $rows as $e ) {
			$out .= '<tr><th scope="row" class="rbx-cell-name">' . esc_html( $e['name'] ) . '</th>';
			foreach ( self::cols( $t ) as $k => $label ) {
				$cell = esc_html( $e[ $k ] );
				if ( 'top' === $k && '' !== $e['url'] ) {
					$cell = '<a href="' . esc_url( $e['url'] ) . '">' . $cell . '</a>';
				}
				$out .= '<td data-label="' . esc_attr( $label ) . '">' . $cell . '</td>';
			}
			$out .= '</tr>';
		}
		return $out;
	}

	/** @return array<string, string> Texts shared with money-spots.js. */
	public static function strings(): array {
		return array(
			/* translators: 1: spot, 2: average value in C$ */
			'steady'        => __( '%1$s: the common fish there with a known value average about %2$s C$ each.', 'rbx-tools' ),
			'no_steady'     => __( 'No spot has enough everyday fish with a value for these picks.', 'rbx-tools' ),
			/* translators: 1: spot, 2: fish, 3: value in C$ */
			'top'           => __( '%1$s: %2$s, about %3$s C$ at its average weight.', 'rbx-tools' ),
			'top_bait'      => __( 'It needs a special bait.', 'rbx-tools' ),
			'no_top'        => __( 'None of the fish for these picks has a value we trust yet.', 'rbx-tools' ),
			'no_rod'        => __( 'Pick your rod: heavy fish your rod cannot hold are then left out.', 'rbx-tools' ),
			/* translators: 1: rod, 2: luck in % */
			'luck_low'      => __( '%1$s has low luck (%2$s), so most of your money comes from everyday fish. Rank by everyday catch.', 'rbx-tools' ),
			/* translators: 1: rod, 2: luck in % */
			'luck_medium'   => __( '%1$s has medium luck (%2$s): everyday fish pay most of the bills, with a rare catch now and then.', 'rbx-tools' ),
			/* translators: 1: rod, 2: luck in % */
			'luck_decent'   => __( '%1$s has decent luck (%2$s): rare fish bite often enough that the big-win spots start to pay.', 'rbx-tools' ),
			/* translators: 1: rod, 2: luck in % */
			'luck_high'     => __( '%1$s has high luck (%2$s): rare fish bite often, so try ranking by best catch.', 'rbx-tools' ),
			/* translators: %s: rod */
			'rod_tba'       => __( 'The wiki pages disagree on the luck of your %s, so we cannot say how often rare fish bite.', 'rbx-tools' ),
			'kg_tba'        => __( 'They also disagree on its max kg, so no fish is left out for being too heavy.', 'rbx-tools' ),
			/* translators: %s: max kg */
			'blocked'       => __( 'Its max kg is %s, so fish whose lightest weight is above that cannot bite and are left out.', 'rbx-tools' ),
			'none'          => __( 'No fish bite anywhere with these picks. Try "Any" for one of them.', 'rbx-tools' ),
			'few'           => __( 'Too few to say', 'rbx-tools' ),
			'tba'           => __( 'TBA', 'rbx-tools' ),
			'col_steady'    => __( 'Everyday catch (simple average)', 'rbx-tools' ),
			'col_top'       => __( 'Best catch', 'rbx-tools' ),
			'col_n'         => __( 'Fish you can catch', 'rbx-tools' ),
			'col_blocked'   => __( 'Too heavy for your rod', 'rbx-tools' ),
		);
	}
}
