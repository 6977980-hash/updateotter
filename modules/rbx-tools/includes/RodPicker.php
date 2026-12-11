<?php
/**
 * Fisch rod picker (Batch C, 2026-11-28). The player types how many C$ they can spend and what they
 * want from a rod (more luck, faster bites, heavier fish, easier reeling, or a bit of everything);
 * the tool names the best rod they can buy with that money, the next five, and the cheapest rod
 * that would be better once they save more. With "Your rod now" it says whether buying is worth it.
 *
 * Data: ROD rows (wiki rod tables + each rod page; a stat the two disagree on is empty, see
 * gag-seo/fisch-rods-build.py). Only rods sold for C$ (shop, starter rod or the travelling merchant)
 * with a known price are picked. Scores are ours: for each stat, the share of those rods that the
 * rod beats (ties count half); "easier reeling" averages control and resilience, "all-round" averages
 * all five stats. The server renders the example; rod-picker.js recomputes (twin of compute()).
 *
 * @package RBX\Tools
 */

declare( strict_types=1 );

namespace RBX\Tools;

use RBX\Data\Api;
use RBX\Data\Data\Dataset;
use RBX\Data\Format\Number;

defined( 'ABSPATH' ) || exit;

/**
 * Shortcode [rbx_rod_picker game="fsch" budget="50000" goal="luck"].
 */
final class RodPicker {

	/** Stat keys in the order they show. kg = max kg (inf = no limit). */
	public const STATS = array( 'luck', 'lure', 'control', 'res', 'kg' );

	/** Goal => stats it averages. */
	public const GOALS = array(
		'luck'     => array( 'luck' ),
		'speed'    => array( 'lure' ),
		'heavy'    => array( 'kg' ),
		'easy'     => array( 'control', 'res' ),
		'balanced' => array( 'luck', 'lure', 'control', 'res', 'kg' ),
	);

	/** How a rod is got => it can be bought with C$. */
	public const BUY = array( 'free', 'buy', 'merchant' );

	public const TOP = 5;

	/** @param array<string, string>|string $atts Attributes. */
	public static function shortcode( $atts ): string {
		$a = shortcode_atts(
			array(
				'game'   => '',
				'budget' => '50000',
				'goal'   => 'luck',
			),
			(array) $atts
		);
		$goal = isset( self::GOALS[ (string) $a['goal'] ] ) ? (string) $a['goal'] : 'luck';
		return self::render( (string) $a['game'], max( 0.0, (float) $a['budget'] ), $goal );
	}

	public static function render( string $game_key, float $budget, string $goal ): string {
		$game = Api::game( $game_key );
		if ( ! $game || ! $game->entity( 'ROD' ) ) {
			return '';
		}
		$ds   = Api::dataset( $game );
		$data = self::build( self::raw( $ds ) );
		if ( ! $data['pool'] ) {
			return '';
		}
		\RBX\Data\Cache\Purge::tag_game( $game );
		$ladder = $ds->meta( 'suffix_ladder' );
		$ladder = is_array( $ladder ) ? $ladder : null;
		$loc    = \RBX\Data\Content\Lang::num();
		$id     = 'rbx-rods-' . wp_unique_id();
		$t      = self::strings();
		$r      = self::compute(
			$data,
			array(
				'budget' => $budget,
				'goal'   => $goal,
				'have'   => -1,
			)
		);
		$x      = self::texts( $r, $data, $t, $loc, $ladder );
		$abbr   = static fn( float $v ): string => Number::format( $v, 'abbr', $loc, $ladder );

		$out  = '<section class="rbx-calc rbx-advisor rbx-rods" id="' . esc_attr( $id ) . '" aria-label="' . esc_attr__( 'Fisch rod picker', 'rbx-tools' ) . '" data-rbx-rod-picker>';
		$out .= '<form class="rbx-calc__form" novalidate>';
		$fid  = $id . '-budget';
		$out .= '<div class="rbx-calc__field"><label for="' . esc_attr( $fid ) . '">' . esc_html__( 'C$ you can spend', 'rbx-tools' ) . '</label>'
			. '<p class="rbx-advisor__hint" id="' . esc_attr( $fid ) . '-h">' . esc_html__( 'Like 25000 or 1.5M.', 'rbx-tools' ) . '</p>'
			. '<span class="rbx-calc__num"><input type="text" id="' . esc_attr( $fid ) . '" name="budget" value="' . esc_attr( $abbr( $budget ) ) . '" inputmode="decimal" autocomplete="off" spellcheck="false" maxlength="24" enterkeyhint="done" data-rbx-rods="budget" aria-describedby="' . esc_attr( $fid . '-h ' . $fid . '-e' ) . '"></span>'
			. '<p class="rbx-calc__err" id="' . esc_attr( $fid ) . '-e" hidden></p></div>';
		$out .= '<div class="rbx-calc__field"><label for="' . esc_attr( $id ) . '-goal">' . esc_html__( 'What you want most', 'rbx-tools' ) . '</label><select id="' . esc_attr( $id ) . '-goal" name="goal" data-rbx-rods="goal">';
		foreach ( self::goal_labels() as $k => $label ) {
			$out .= '<option value="' . esc_attr( $k ) . '"' . selected( $k, $goal, false ) . '>' . esc_html( $label ) . '</option>';
		}
		$out .= '</select></div>';
		$out .= '<div class="rbx-calc__field"><label for="' . esc_attr( $id ) . '-have">' . esc_html__( 'Your rod now (optional)', 'rbx-tools' ) . '</label><p class="rbx-advisor__hint" id="' . esc_attr( $id ) . '-have-h">' . esc_html__( 'To see if buying is worth it.', 'rbx-tools' ) . '</p><select id="' . esc_attr( $id ) . '-have" name="have" data-rbx-rods="have" aria-describedby="' . esc_attr( $id ) . '-have-h"><option value="-1">' . esc_html__( 'Not picked', 'rbx-tools' ) . '</option>';
		foreach ( $data['rods'] as $i => $rod ) {
			$out .= '<option value="' . esc_attr( (string) $i ) . '">' . esc_html( $rod['name'] ) . '</option>';
		}
		$out .= '</select></div>';
		// Phase 5 T04: the player's own numbers, for "hours of fishing". We do not know catch rates.
		$out .= '<fieldset class="rbx-rods__own"><legend>' . esc_html__( 'Your own numbers (optional)', 'rbx-tools' ) . '</legend>'
			. '<p class="rbx-advisor__hint" id="' . esc_attr( $id ) . '-own-h">' . esc_html__( 'From your own fishing. We do not know catch rates, so the hours below use only what you type here.', 'rbx-tools' ) . '</p>';
		foreach ( array(
			'cph' => array( __( 'Fish you catch per hour', 'rbx-tools' ), __( 'Like 40.', 'rbx-tools' ) ),
			'avg' => array( __( 'Average C$ you sell one fish for', 'rbx-tools' ), __( 'Like 120 or 1.5K.', 'rbx-tools' ) ),
		) as $k => $l ) {
			$oid  = $id . '-' . $k;
			$out .= '<div class="rbx-calc__field"><label for="' . esc_attr( $oid ) . '">' . esc_html( $l[0] ) . '</label>'
				. '<p class="rbx-advisor__hint" id="' . esc_attr( $oid ) . '-h">' . esc_html( $l[1] ) . '</p>'
				. '<span class="rbx-calc__num"><input type="text" id="' . esc_attr( $oid ) . '" name="' . esc_attr( $k ) . '" value="" inputmode="decimal" autocomplete="off" spellcheck="false" maxlength="24" enterkeyhint="done" data-rbx-rods="' . esc_attr( $k ) . '" aria-describedby="' . esc_attr( $id . '-own-h ' . $oid . '-h ' . $oid . '-e' ) . '"></span>'
				. '<p class="rbx-calc__err" id="' . esc_attr( $oid ) . '-e" hidden></p></div>';
		}
		$out .= '</fieldset>';
		$out .= '</form>';
		$out .= '<noscript><p class="rbx-note">' . esc_html__( 'Turn on JavaScript to change the picks; the example below is still accurate.', 'rbx-tools' ) . '</p></noscript>';
		$out .= '<div class="rbx-calc__result"><dl class="rbx-calc__outs">'
			. '<div class="rbx-calc__out"><dt>' . esc_html__( 'Best rod for your C$', 'rbx-tools' ) . '</dt><dd data-rbx-out="best">' . esc_html( $x['best'] ) . '</dd></div>'
			. '<div class="rbx-calc__out"><dt>' . esc_html__( 'Save up for', 'rbx-tools' ) . '</dt><dd data-rbx-out="next">' . esc_html( $x['next'] ) . '</dd></div>'
			. '<div class="rbx-calc__out"><dt>' . esc_html__( 'Your rod now', 'rbx-tools' ) . '</dt><dd data-rbx-out="have">' . esc_html( $x['have'] ) . '</dd></div>'
			. '<div class="rbx-calc__out"><dt>' . esc_html__( 'Hours of fishing (your numbers)', 'rbx-tools' ) . '</dt><dd data-rbx-out="pay">' . esc_html( $t['pay_none'] ) . '</dd></div>'
			. '</dl></div>';
		$out .= '<h3>' . esc_html__( 'Best rods you can buy now', 'rbx-tools' ) . '</h3>';
		$out .= '<p class="rbx-advisor__empty" data-rbx-empty' . ( $x['rows'] ? ' hidden' : '' ) . '>' . esc_html( $t['none'] ) . '</p>';
		$out .= '<div class="rbx-table-wrap"><table class="rbx-table rbx-table--list"><thead><tr>'
			. '<th scope="col">' . esc_html__( 'Rod', 'rbx-tools' ) . '</th>';
		foreach ( self::cols( $t ) as $label ) {
			$out .= '<th scope="col">' . esc_html( $label ) . '</th>';
		}
		$out .= '</tr></thead><tbody data-rbx-rows>' . self::rows_html( $x['rows'], $t ) . '</tbody></table></div>';
		$out .= '<p class="rbx-calc__meta" data-rbx-out="left">' . esc_html( $x['left'] ) . '</p>';
		$out .= '<p class="rbx-calc__meta">' . esc_html__( 'Prices, stats and where to buy each rod come from the community wiki, and we have not tested them in the game ourselves. We only use a number when the wiki\'s rod table and the rod\'s own page agree; when they disagree we show TBA. The ranking is ours: for each stat we count how many of the rods you can buy with C$ a rod beats, so "easier reeling" and "all-round" weigh every stat the same. Rods you get from quests, crafting, events, codes or Robux are in the full table below but are never picked here.', 'rbx-tools' ) . '</p>';
		$out .= '<p class="screen-reader-text" role="status" aria-live="polite" aria-atomic="true" data-rbx-live></p>';
		$config = array(
			'locale' => $loc,
			'ladder' => $ladder,
			'rods'   => $data['rods'],
			'pool'   => $data['pool'],
			'i18n'   => $t,
		);
		$out .= '<script type="application/json" class="rbx-rods-config">' . wp_json_encode( $config, JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES ) . '</script></section>';
		wp_enqueue_script_module( 'rbx-rod-picker' );
		wp_enqueue_style( 'rbx-calculator-style' );
		return $out;
	}

	/**
	 * Plain rows from the dataset: every live or limited rod (A-Z) with its stats.
	 *
	 * @return array<int, array<string, mixed>>
	 */
	public static function raw( Dataset $ds ): array {
		$out = array();
		foreach ( $ds->all( 'ROD', array( 'live', 'limited' ) ) as $r ) {
			$d     = $r['data'];
			$where = array();
			foreach ( (array) ( $d['location_ids'] ?? array() ) as $lid ) {
				$l = $ds->get( (string) $lid );
				if ( $l ) {
					$where[] = (string) $l['name'];
				}
			}
			$n     = static fn( $v ): ?float => null === $v || '' === $v ? null : (float) $v;
			$out[] = array(
				'name'    => (string) $r['name'],
				'status'  => (string) $r['status'],
				'o'       => (string) ( $d['obtain'] ?? '' ),
				'c'       => $n( $d['cost_cs'] ?? null ),
				'w'       => implode( ', ', $where ),
				'luck'    => $n( $d['luck_pct'] ?? null ),
				'lure'    => $n( $d['lure_speed_pct'] ?? null ),
				'control' => $n( $d['control'] ?? null ),
				'res'     => $n( $d['resilience_pct'] ?? null ),
				'kg'      => $n( $d['max_kg'] ?? null ),
				'inf'     => ! empty( $d['max_kg_unlimited'] ),
			);
		}
		usort( $out, static fn( $a, $b ) => strcmp( $a['name'], $b['name'] ) );
		return $out;
	}

	/** Comparable number for a stat (no max kg limit = above every number), or null. */
	private static function stat( array $r, string $k ): ?float {
		if ( 'kg' === $k && ! empty( $r['inf'] ) ) {
			return INF;
		}
		return null === $r[ $k ] ? null : (float) $r[ $k ];
	}

	/**
	 * Pure: the rods with their goal scores, and the indexes of the rods the picker may choose
	 * (live, sold for C$, price known). Each score is relative to that pool.
	 *
	 * @param array<int, array<string, mixed>> $raw Rows from raw().
	 * @return array{rods: array<int, array<string, mixed>>, pool: array<int, int>}
	 */
	public static function build( array $raw ): array {
		$pool = array();
		foreach ( $raw as $i => $r ) {
			if ( 'live' === $r['status'] && in_array( $r['o'], self::BUY, true ) && null !== $r['c'] ) {
				$pool[] = $i;
			}
		}
		$vals = array();
		foreach ( self::STATS as $k ) {
			$vals[ $k ] = array();
			foreach ( $pool as $i ) {
				$v = self::stat( $raw[ $i ], $k );
				if ( null !== $v ) {
					$vals[ $k ][] = $v;
				}
			}
		}
		$rods = array();
		foreach ( $raw as $i => $r ) {
			$pct = array();
			foreach ( self::STATS as $k ) {
				$v = self::stat( $r, $k );
				if ( null === $v || ! $vals[ $k ] ) {
					$pct[ $k ] = null;
					continue;
				}
				$below = 0;
				$same  = 0;
				foreach ( $vals[ $k ] as $o ) {
					if ( $o < $v ) {
						++$below;
					} elseif ( $o === $v ) {
						++$same;
					}
				}
				$pct[ $k ] = ( $below + $same / 2 ) / count( $vals[ $k ] );
			}
			$g = array();
			foreach ( self::GOALS as $goal => $keys ) {
				$sum = 0.0;
				foreach ( $keys as $k ) {
					if ( null === $pct[ $k ] ) {
						$sum = null;
						break;
					}
					$sum += $pct[ $k ];
				}
				$g[ $goal ] = null === $sum ? null : $sum / count( $keys );
			}
			$rods[] = array(
				'name'    => $r['name'],
				'o'       => $r['o'],
				'c'       => $r['c'],
				'w'       => $r['w'],
				'luck'    => $r['luck'],
				'lure'    => $r['lure'],
				'control' => $r['control'],
				'res'     => $r['res'],
				'kg'      => $r['kg'],
				'inf'     => (bool) $r['inf'],
				'g'       => $g,
			);
		}
		return array(
			'rods' => $rods,
			'pool' => $pool,
		);
	}

	/** Higher score first, then cheaper, then name (twin of rank() in rod-picker.js). */
	private static function rank( array $rods, string $goal ): callable {
		return static function ( int $a, int $b ) use ( $rods, $goal ): int {
			$c = $rods[ $b ]['g'][ $goal ] <=> $rods[ $a ]['g'][ $goal ];
			if ( 0 !== $c ) {
				return $c;
			}
			$c = $rods[ $a ]['c'] <=> $rods[ $b ]['c'];
			return 0 !== $c ? $c : strcmp( $rods[ $a ]['name'], $rods[ $b ]['name'] );
		};
	}

	/**
	 * Pure rules (twin of compute() in rod-picker.js).
	 * best = highest score among pool rods with price <= budget; top = the first TOP of those;
	 * next = the cheapest pool rod above the budget that scores higher than both best and the
	 * player's rod; keep = the player's rod already scores at least as high as best.
	 *
	 * @param array{rods: array<int, array<string, mixed>>, pool: array<int, int>} $data Data from build().
	 * @param array{budget: float, goal: string, have: int}                         $pick Picks.
	 * @return array{best: ?int, top: array<int, int>, next: ?int, need: float, keep: bool, left: int, have: ?int, goal: string}
	 */
	public static function compute( array $data, array $pick ): array {
		$rods   = $data['rods'];
		$goal   = isset( self::GOALS[ $pick['goal'] ] ) ? $pick['goal'] : 'luck';
		$budget = (float) $pick['budget'];
		$have   = isset( $rods[ (int) $pick['have'] ] ) ? (int) $pick['have'] : null;
		$cand   = array();
		$left   = 0;
		foreach ( $data['pool'] as $i ) {
			if ( null === $rods[ $i ]['g'][ $goal ] ) {
				++$left;
			} else {
				$cand[] = $i;
			}
		}
		$afford = array_values( array_filter( $cand, static fn( $i ) => $rods[ $i ]['c'] <= $budget ) );
		usort( $afford, self::rank( $rods, $goal ) );
		$best  = $afford[0] ?? null;
		$floor = null === $best ? -1.0 : $rods[ $best ]['g'][ $goal ];
		$hs    = null === $have ? null : $rods[ $have ]['g'][ $goal ];
		$keep  = null !== $hs && ( null === $best || $hs >= $floor );
		if ( null !== $hs && $hs > $floor ) {
			$floor = $hs;
		}
		$next = null;
		foreach ( $cand as $i ) {
			if ( $rods[ $i ]['c'] <= $budget || $rods[ $i ]['g'][ $goal ] <= $floor ) {
				continue;
			}
			if ( null === $next || array( $rods[ $i ]['c'], -$rods[ $i ]['g'][ $goal ], $rods[ $i ]['name'] ) < array( $rods[ $next ]['c'], -$rods[ $next ]['g'][ $goal ], $rods[ $next ]['name'] ) ) {
				$next = $i;
			}
		}
		return array(
			'best' => $best,
			'top'  => array_slice( $afford, 0, self::TOP ),
			'next' => $next,
			'need' => null === $next ? 0.0 : $rods[ $next ]['c'] - $budget,
			'keep' => $keep,
			'left' => $left,
			'have' => $have,
			'goal' => $goal,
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

	/** Shown stat for a goal: "luck 177%" (twin of statText() in rod-picker.js). */
	private static function stat_text( array $rod, string $goal, array $t, string $loc, ?array $ladder ): string {
		$p = static fn( ?float $v ): string => null === $v ? $t['tba'] : Number::format( $v, 'decimal(3)', $loc ) . '%';
		switch ( $goal ) {
			case 'luck':
				return self::fill( $t['s_luck'], $p( $rod['luck'] ) );
			case 'speed':
				return self::fill( $t['s_lure'], $p( $rod['lure'] ) );
			case 'heavy':
				return self::fill( $t['s_kg'], self::kg( $rod, $t, $loc, $ladder ) );
			default:
				return $t[ 's_' . $goal ];
		}
	}

	private static function kg( array $rod, array $t, string $loc, ?array $ladder ): string {
		if ( $rod['inf'] ) {
			return $t['no_limit'];
		}
		return null === $rod['kg'] ? $t['tba'] : Number::format( (float) $rod['kg'], 'abbr', $loc, $ladder ) . ' kg';
	}

	private static function price( array $rod, array $t, string $loc, ?array $ladder ): string {
		if ( null === $rod['c'] ) {
			return $t['no_price'];
		}
		return 0.0 === (float) $rod['c'] ? $t['free'] : Number::format( (float) $rod['c'], 'abbr', $loc, $ladder ) . ' C$';
	}

	/**
	 * Display texts (twin of texts() in rod-picker.js).
	 *
	 * @return array{best: string, next: string, have: string, left: string, rows: array<int, array<string, string>>}
	 */
	public static function texts( array $r, array $data, array $t, string $loc, ?array $ladder ): array {
		$rods = $data['rods'];
		$goal = $r['goal'];
		$best = $t['no_best'];
		if ( null !== $r['best'] ) {
			$b    = $rods[ $r['best'] ];
			$where = 'merchant' === $b['o'] ? $t['merchant'] : $b['w'];
			$best  = self::fill( '' === $where ? $t['best_nowhere'] : $t['best'], $b['name'], self::stat_text( $b, $goal, $t, $loc, $ladder ), self::price( $b, $t, $loc, $ladder ), $where );
			if ( 'merchant' === $b['o'] ) {
				$best .= ' ' . $t['merchant_note'];
			}
		}
		$next = $t['no_next'];
		if ( null !== $r['next'] ) {
			$n    = $rods[ $r['next'] ];
			$next = self::fill( $t['next'], $n['name'], self::price( $n, $t, $loc, $ladder ), Number::format( $r['need'], 'abbr', $loc, $ladder ), self::stat_text( $n, $goal, $t, $loc, $ladder ) );
		}
		$have = $t['no_have'];
		if ( null !== $r['have'] ) {
			$h = $rods[ $r['have'] ];
			if ( null === $h['g'][ $goal ] ) {
				$have = self::fill( $t['have_tba'], $h['name'] );
			} elseif ( $r['keep'] ) {
				$have = self::fill( $t['keep'], $h['name'] );
			} elseif ( null !== $r['best'] ) {
				$have = self::fill( $t['upgrade'], $h['name'], $rods[ $r['best'] ]['name'] );
			}
		}
		$left = 0 === $r['left'] ? '' : self::fill( 1 === $r['left'] ? $t['left_one'] : $t['left'], (string) $r['left'] );
		$p    = static fn( ?float $v, string $f ): string => null === $v ? $t['tba'] : Number::format( $v, $f, $loc );
		$rows = array();
		foreach ( $r['top'] as $i ) {
			$x      = $rods[ $i ];
			$rows[] = array(
				'name'    => $x['name'],
				'price'   => self::price( $x, $t, $loc, $ladder ),
				'where'   => 'merchant' === $x['o'] ? $t['merchant'] : ( '' === $x['w'] ? '—' : $x['w'] ),
				'luck'    => $p( $x['luck'], 'decimal(3)' ),
				'lure'    => $p( $x['lure'], 'decimal(3)' ),
				'control' => $p( $x['control'], 'decimal(3)' ),
				'res'     => $p( $x['res'], 'decimal(3)' ),
				'kg'      => self::kg( $x, $t, $loc, $ladder ),
			);
		}
		return array(
			'best' => $best,
			'next' => $next,
			'have' => $have,
			'left' => $left,
			'rows' => $rows,
		);
	}

	/** @return array<string, string> Column key => label (after the rod name). */
	private static function cols( array $t ): array {
		return array(
			'price'   => $t['col_price'],
			'where'   => $t['col_where'],
			'luck'    => $t['col_luck'],
			'lure'    => $t['col_lure'],
			'control' => $t['col_control'],
			'res'     => $t['col_res'],
			'kg'      => $t['col_kg'],
		);
	}

	/** @param array<int, array<string, string>> $rows Rows from texts(). */
	private static function rows_html( array $rows, array $t ): string {
		$out = '';
		foreach ( $rows as $e ) {
			$out .= '<tr><th scope="row" class="rbx-cell-name">' . esc_html( $e['name'] ) . '</th>';
			foreach ( self::cols( $t ) as $k => $label ) {
				$out .= '<td data-label="' . esc_attr( $label ) . '">' . esc_html( $e[ $k ] ) . '</td>';
			}
			$out .= '</tr>';
		}
		return $out;
	}

	/** @return array<string, string> */
	public static function goal_labels(): array {
		return array(
			'luck'     => __( 'More luck (rarer fish)', 'rbx-tools' ),
			'speed'    => __( 'Faster bites (lure speed)', 'rbx-tools' ),
			'heavy'    => __( 'Heavier fish (max kg)', 'rbx-tools' ),
			'easy'     => __( 'Easier reeling (control and resilience)', 'rbx-tools' ),
			'balanced' => __( 'A bit of everything', 'rbx-tools' ),
		);
	}

	/** @return array<string, string> Texts shared with rod-picker.js. */
	public static function strings(): array {
		return array(
			/* translators: 1: rod name, 2: its stat for the goal, 3: price, 4: where to buy it */
			'best'          => __( '%1$s: %2$s, costs %3$s at %4$s.', 'rbx-tools' ),
			/* translators: 1: rod name, 2: its stat for the goal, 3: price */
			'best_nowhere'  => __( '%1$s: %2$s, costs %3$s.', 'rbx-tools' ),
			'no_best'       => __( 'No rod we know of costs this little. The Flimsy Rod you start with is free.', 'rbx-tools' ),
			/* translators: 1: rod name, 2: price, 3: C$ still needed, 4: its stat for the goal */
			'next'          => __( '%1$s for %2$s, %3$s C$ more than you have (%4$s).', 'rbx-tools' ),
			'no_next'       => __( 'No rod sold for C$ beats it for this goal.', 'rbx-tools' ),
			'no_have'       => __( 'Pick your rod to see if buying is worth it.', 'rbx-tools' ),
			/* translators: %s: rod name */
			'keep'          => __( 'Keep your %s: nothing you can buy now is better for this goal. Save up for the rod on the left.', 'rbx-tools' ),
			/* translators: 1: player's rod, 2: better rod */
			'upgrade'       => __( '%2$s is better than your %1$s for this goal.', 'rbx-tools' ),
			/* translators: %s: rod name */
			'have_tba'      => __( 'The wiki pages disagree on a stat of your %s that this goal needs, so we cannot compare it.', 'rbx-tools' ),
			/* translators: %s: number of rods */
			'left'          => __( '%s rods sold for C$ are left out for this goal because the wiki pages disagree on a stat it needs.', 'rbx-tools' ),
			/* translators: %s: number of rods (one) */
			'left_one'      => __( '%s rod sold for C$ is left out for this goal because the wiki pages disagree on a stat it needs.', 'rbx-tools' ),
			'none'          => __( 'No rod fits this budget yet. Try a bigger number.', 'rbx-tools' ),
			/* translators: %s: luck in % */
			's_luck'        => __( 'luck %s', 'rbx-tools' ),
			/* translators: %s: lure speed in % */
			's_lure'        => __( 'lure speed %s', 'rbx-tools' ),
			/* translators: %s: max kg */
			's_kg'          => __( 'max kg %s', 'rbx-tools' ),
			's_easy'        => __( 'the easiest to reel for its price', 'rbx-tools' ),
			's_balanced'    => __( 'the best all-round stats for its price', 'rbx-tools' ),
			'no_limit'      => __( 'no limit', 'rbx-tools' ),
			'tba'           => __( 'TBA', 'rbx-tools' ),
			'free'          => __( 'free', 'rbx-tools' ),
			'no_price'      => __( 'not sold for C$', 'rbx-tools' ),
			'merchant'      => __( 'the travelling merchant', 'rbx-tools' ),
			'merchant_note' => __( 'He only sells it on some of his visits.', 'rbx-tools' ),
			'col_price'     => __( 'Price', 'rbx-tools' ),
			'col_where'     => __( 'Where', 'rbx-tools' ),
			'col_luck'      => __( 'Luck (%)', 'rbx-tools' ),
			'col_lure'      => __( 'Lure speed (%)', 'rbx-tools' ),
			'col_control'   => __( 'Control', 'rbx-tools' ),
			'col_res'       => __( 'Resilience (%)', 'rbx-tools' ),
			'col_kg'        => __( 'Max kg', 'rbx-tools' ),
			'empty'         => __( 'Enter a number.', 'rbx-tools' ),
			'invalid'       => __( 'Use digits, like 25000 or 1.5M.', 'rbx-tools' ),
			'negative'      => __( 'The number cannot be negative.', 'rbx-tools' ),
			'too_big'       => __( 'That number is too big.', 'rbx-tools' ),
			'ambiguous'     => __( 'Use a dot for decimals, like 1.5.', 'rbx-tools' ),
			'pay_none'      => __( 'Type your fish per hour and C$ per fish to see how long each rod takes to pay for.', 'rbx-tools' ),
			/* translators: %s: C$ per hour */
			'pay_rate'      => __( 'With your numbers you make about %s C$ an hour.', 'rbx-tools' ),
			/* translators: 1: rod name, 2: time, like 3.5 hours */
			'pay_best'      => __( 'The %1$s costs about %2$s of fishing.', 'rbx-tools' ),
			/* translators: %s: rod name */
			'pay_free'      => __( 'The %s is free.', 'rbx-tools' ),
			/* translators: 1: C$ still needed, 2: rod name, 3: time */
			'pay_next'      => __( 'Saving the %1$s C$ more for the %2$s takes about %3$s.', 'rbx-tools' ),
			/* translators: %s: number of hours */
			'pay_hours'     => __( '%s hours', 'rbx-tools' ),
			/* translators: %s: number of minutes */
			'pay_min'       => __( '%s minutes', 'rbx-tools' ),
		);
	}
}
