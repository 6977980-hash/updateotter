<?php
/**
 * Treadmill and trail optimizer (SAE, Phase 4 T01, 2026-12-11). Speed per treadmill step = the
 * treadmill's Speed per step × the equipped trail's multiplier (wiki Trail page: a trail multiplies
 * what the treadmill gives). From the player's Cash, Speed, treadmill and trail it answers: the best
 * upgrade they can buy now, the next one to save for (with the time to afford it when they type
 * their income), the steps each upgrade needs to reach the target biome, and steps to every biome.
 * Time is only shown when the player types their own steps per minute: the game's step rate is not
 * documented. Data: TRD/TRL rows (wiki Module:Treadmills/Data, Module:Trails/Data) and the biomes
 * of SpeedCalculator::data(), so both Speed tools agree. Twin of compute() in speed-upgrades.js.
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
 * Shortcode [rbx_speed_upgrades game="sae" cash="2000000" speed="50000" treadmill="Flame Treadmill" trail="Blue Trail"].
 */
final class SpeedUpgrades {

	/** @param array<string, string>|string $atts Attributes. */
	public static function shortcode( $atts ): string {
		$a   = shortcode_atts(
			array(
				'game'      => '',
				'cash'      => '2000000',
				'speed'     => '50000',
				'treadmill' => '',
				'trail'     => '',
			),
			(array) $atts
		);
		$num = static fn( $v ): float => is_numeric( $v ) ? max( 0.0, (float) $v ) : 0.0;
		return self::render( (string) $a['game'], $num( $a['cash'] ), $num( $a['speed'] ), (string) $a['treadmill'], (string) $a['trail'] );
	}

	/**
	 * Treadmills (cheapest first), trails with a "No trail" ×1 row first, and the biomes.
	 *
	 * @return array{treadmills: array<int, array{name: string, slug: string, step: float, price: float, rarity: string}>, trails: array<int, array{name: string, slug: string, mult: float, price: float, rarity: string}>, zones: array<int, array{name: string, speed: float}>}
	 */
	public static function data( Dataset $ds ): array {
		$rar  = static function ( array $r ) use ( $ds ): string {
			$id = (string) ( $r['data']['rarity_id'] ?? '' );
			$x  = '' !== $id ? $ds->get( $id ) : null;
			return is_array( $x ) ? (string) $x['name'] : '';
		};
		$tm = array();
		foreach ( $ds->all( 'TRD', array( 'live' ) ) as $r ) {
			$s = $r['data']['speed_per_step'] ?? null;
			$p = $r['data']['price_cash'] ?? null;
			if ( is_numeric( $s ) && (float) $s > 0 && is_numeric( $p ) ) {
				$tm[] = array(
					'name'   => (string) $r['name'],
					'slug'   => (string) $r['slug'],
					'step'   => (float) $s,
					'price'  => (float) $p,
					'rarity' => $rar( $r ),
				);
			}
		}
		usort( $tm, static fn( $a, $b ) => ( $a['price'] <=> $b['price'] ) ?: ( $a['step'] <=> $b['step'] ) );
		$tr = array();
		foreach ( $ds->all( 'TRL', array( 'live' ) ) as $r ) {
			$m = $r['data']['speed_mult'] ?? null;
			$p = $r['data']['price_cash'] ?? null;
			if ( is_numeric( $m ) && (float) $m > 0 && is_numeric( $p ) ) {
				$tr[] = array(
					'name'   => (string) $r['name'],
					'slug'   => (string) $r['slug'],
					'mult'   => (float) $m,
					'price'  => (float) $p,
					'rarity' => $rar( $r ),
				);
			}
		}
		usort( $tr, static fn( $a, $b ) => ( $a['price'] <=> $b['price'] ) ?: ( $a['mult'] <=> $b['mult'] ) );
		array_unshift(
			$tr,
			array(
				'name'   => __( 'No trail', 'rbx-tools' ),
				'slug'   => 'none',
				'mult'   => 1.0,
				'price'  => 0.0,
				'rarity' => '',
			)
		);
		return array(
			'treadmills' => $tm,
			'trails'     => $tr,
			'zones'      => SpeedCalculator::data( $ds )['zones'],
		);
	}

	/** Treadmill steps to close `gap` Speed at `per` Speed per step. Twin of steps() in speed-upgrades.js. */
	public static function steps( float $gap, float $per ): int {
		if ( $gap <= 0 ) {
			return 0;
		}
		// The small epsilon keeps an exact answer (900 Speed at 2 per step = 450 steps) from rounding up.
		return (int) ceil( $gap / $per - 1e-9 );
	}

	/**
	 * Twin of compute() in speed-upgrades.js.
	 *
	 * @param array<string, mixed> $data   data().
	 * @param int                  $target Biome index, or -1 for the next permanent biome above the Speed.
	 * @param float|null           $income Cash per second, or null.
	 * @return array<string, mixed>
	 */
	public static function compute( array $data, float $cash, float $speed, int $tm, int $tr, int $target, ?float $income ): array {
		$t    = $data['treadmills'][ $tm ];
		$l    = $data['trails'][ $tr ];
		$per  = $t['step'] * $l['mult'];
		$zone = null;
		if ( $target >= 0 && isset( $data['zones'][ $target ] ) ) {
			$zone = $target;
		} else {
			foreach ( $data['zones'] as $i => $z ) {
				if ( empty( $z['event'] ) && $z['speed'] > $speed ) {
					$zone = $i;
					break;
				}
			}
		}
		$gap  = null === $zone ? 0.0 : max( 0.0, $data['zones'][ $zone ]['speed'] - $speed );
		$now  = self::steps( $gap, $per );
		$opts = array();
		foreach ( $data['treadmills'] as $i => $x ) {
			if ( $x['step'] > $t['step'] ) {
				$opts[] = array( 'kind' => 'tm', 'i' => $i, 'name' => $x['name'], 'price' => $x['price'], 'per' => $x['step'] * $l['mult'] );
			}
		}
		foreach ( $data['trails'] as $i => $x ) {
			if ( $x['mult'] > $l['mult'] ) {
				$opts[] = array( 'kind' => 'tr', 'i' => $i, 'name' => $x['name'], 'price' => $x['price'], 'per' => $t['step'] * $x['mult'] );
			}
		}
		foreach ( $opts as $k => $o ) {
			$s                    = self::steps( $gap, $o['per'] );
			$opts[ $k ]['steps']  = $s;
			$opts[ $k ]['saved']  = $now - $s;
			$opts[ $k ]['afford'] = $o['price'] <= $cash;
			$opts[ $k ]['wait']   = $o['price'] <= $cash ? 0.0 : ( null !== $income && $income > 0 ? ( $o['price'] - $cash ) / $income : null );
		}
		usort( $opts, static fn( $a, $b ) => ( $a['price'] <=> $b['price'] ) ?: ( $b['per'] <=> $a['per'] ) ?: strcmp( $a['kind'], $b['kind'] ) );
		$best = null;
		$save = null;
		foreach ( $opts as $k => $o ) {
			if ( $o['afford'] ) {
				if ( null === $best || $o['per'] > $opts[ $best ]['per'] ) {
					$best = $k;
				}
			} elseif ( null === $save ) {
				$save = $k;
			}
		}
		$zones = array();
		foreach ( $data['zones'] as $i => $z ) {
			if ( $z['speed'] > $speed ) {
				$g       = $z['speed'] - $speed;
				$zones[] = array(
					'i'    => $i,
					'now'  => self::steps( $g, $per ),
					'best' => null === $best ? null : self::steps( $g, $opts[ $best ]['per'] ),
				);
			}
		}
		return array(
			'per'   => $per,
			'zone'  => $zone,
			'gap'   => $gap,
			'now'   => $now,
			'opts'  => $opts,
			'best'  => $best,
			'save'  => $save,
			'zones' => $zones,
		);
	}

	public static function render( string $game_key, float $cash, float $speed, string $tm_name, string $tr_name ): string {
		$game = Api::game( $game_key );
		if ( ! $game || ! $game->entity( 'TRD' ) || ! $game->entity( 'TRL' ) || null === $game->field( 'BIO', 'unlock_speed_required' ) ) {
			return '';
		}
		$ds   = Api::dataset( $game );
		$data = self::data( $ds );
		if ( ! $data['treadmills'] || count( $data['trails'] ) < 2 || ! $data['zones'] ) {
			return '';
		}
		\RBX\Data\Cache\Purge::tag_game( $game );
		$ladder = $ds->meta( 'suffix_ladder' );
		$ladder = is_array( $ladder ) ? $ladder : null;
		$loc    = Lang::num();
		$id     = 'rbx-upg-' . wp_unique_id();
		$t      = self::strings();
		$pick   = static function ( array $rows, string $name ): int {
			foreach ( $rows as $i => $r ) {
				if ( 0 === strcasecmp( $r['name'], $name ) ) {
					return $i;
				}
			}
			return 0;
		};
		$tm   = $pick( $data['treadmills'], $tm_name );
		$tr   = $pick( $data['trails'], $tr_name );
		$r    = self::compute( $data, $cash, $speed, $tm, $tr, -1, null );
		$abbr = static fn( float $v ): string => Number::format( $v, 'abbr', $loc, $ladder );
		$fid  = static fn( string $k ): string => $id . '-' . $k;

		$field = static function ( string $key, string $label, string $hint, string $value ) use ( $fid ): string {
			return '<div class="rbx-calc__field"><label for="' . esc_attr( $fid( $key ) ) . '">' . esc_html( $label ) . '</label>'
				. ( '' !== $hint ? '<p class="rbx-advisor__hint" id="' . esc_attr( $fid( $key ) ) . '-h">' . esc_html( $hint ) . '</p>' : '' )
				. '<span class="rbx-calc__num"><input type="text" id="' . esc_attr( $fid( $key ) ) . '" name="' . esc_attr( $key ) . '" value="' . esc_attr( $value ) . '" inputmode="decimal" autocomplete="off" spellcheck="false" maxlength="24" enterkeyhint="done" data-rbx-upg="' . esc_attr( $key ) . '" aria-describedby="' . esc_attr( ( '' !== $hint ? $fid( $key ) . '-h ' : '' ) . $fid( $key ) . '-e' ) . '"></span>'
				. '<p class="rbx-calc__err" id="' . esc_attr( $fid( $key ) ) . '-e" hidden></p></div>';
		};
		$select = static function ( string $key, string $label, array $rows, int $sel, callable $text ) use ( $fid ): string {
			$o = '';
			foreach ( $rows as $i => $row ) {
				$o .= '<option value="' . esc_attr( (string) $i ) . '"' . selected( $i, $sel, false ) . '>' . esc_html( $text( $row ) ) . '</option>';
			}
			return '<div class="rbx-calc__field"><label for="' . esc_attr( $fid( $key ) ) . '">' . esc_html( $label ) . '</label><select id="' . esc_attr( $fid( $key ) ) . '" name="' . esc_attr( $key ) . '" data-rbx-upg="' . esc_attr( $key ) . '">' . $o . '</select></div>';
		};
		$zopts = '<option value="-1">' . esc_html( $t['next_biome'] ) . '</option>';
		foreach ( $data['zones'] as $i => $z ) {
			$zopts .= '<option value="' . esc_attr( (string) $i ) . '">' . esc_html( self::fill( $t['zone_opt'], $z['name'], $abbr( $z['speed'] ) ) ) . '</option>';
		}

		$out  = '<section class="rbx-calc rbx-advisor rbx-upg" id="' . esc_attr( $id ) . '" aria-label="' . esc_attr__( 'Treadmill and trail optimizer', 'rbx-tools' ) . '" data-rbx-upg-tool>';
		$out .= '<form class="rbx-calc__form" novalidate>';
		$out .= $field( 'cash', __( 'Cash you have now', 'rbx-tools' ), '', $abbr( $cash ) );
		$out .= $field( 'speed', __( 'Your Speed', 'rbx-tools' ), '', $abbr( $speed ) );
		$out .= $select( 'tm', __( 'Your treadmill', 'rbx-tools' ), $data['treadmills'], $tm, static fn( $x ) => self::fill( $t['tm_opt'], $x['name'], Number::format( $x['step'], 'decimal(1)', $loc ) ) );
		$out .= $select( 'tr', __( 'Your trail', 'rbx-tools' ), $data['trails'], $tr, static fn( $x ) => $x['name'] . ' (×' . Number::format( $x['mult'], 'decimal(2)', $loc ) . ')' );
		$out .= '<div class="rbx-calc__field"><label for="' . esc_attr( $fid( 'to' ) ) . '">' . esc_html__( 'Speed goal', 'rbx-tools' ) . '</label><select id="' . esc_attr( $fid( 'to' ) ) . '" name="to" data-rbx-upg="to">' . $zopts . '</select></div>';
		$out .= $field( 'income', __( 'Your total income per second (optional)', 'rbx-tools' ), __( 'All your pets together, as the game shows it. Used for "time to afford".', 'rbx-tools' ), '' );
		$out .= $field( 'spm', __( 'Your treadmill steps per minute (optional)', 'rbx-tools' ), __( 'Count your own steps for one minute. Only then do we show times, because the game does not publish a step rate.', 'rbx-tools' ), '' );
		$out .= '</form>';
		$out .= '<noscript><p class="rbx-note">' . esc_html__( 'Turn on JavaScript to use your own numbers; the example and the tables below are still accurate.', 'rbx-tools' ) . '</p></noscript>';

		$x    = self::texts( $data, $r, $t, $loc, $ladder, null );
		$out .= '<div class="rbx-calc__result"><dl class="rbx-calc__outs">';
		foreach ( array(
			'per'  => __( 'Speed per step now', 'rbx-tools' ),
			'goal' => __( 'Steps to your goal now', 'rbx-tools' ),
			'best' => __( 'Best buy with your Cash', 'rbx-tools' ),
			'save' => __( 'Next to save for', 'rbx-tools' ),
		) as $k => $label ) {
			$out .= '<div class="rbx-calc__out"><dt>' . esc_html( $label ) . '</dt><dd data-rbx-out="' . esc_attr( $k ) . '">' . esc_html( $x[ $k ] ) . '</dd></div>';
		}
		$out .= '</dl></div>';

		$out .= '<h3>' . esc_html__( 'Upgrades you could buy next', 'rbx-tools' ) . '</h3>';
		$out .= '<div class="rbx-table-wrap"><table class="rbx-table"><thead><tr><th scope="col">' . esc_html( $t['col_item'] ) . '</th><th scope="col">' . esc_html( $t['col_price'] ) . '</th><th scope="col">' . esc_html( $t['col_per'] ) . '</th><th scope="col">' . esc_html( $t['col_steps'] ) . '</th><th scope="col">' . esc_html( $t['col_saved'] ) . '</th><th scope="col">' . esc_html( $t['col_wait'] ) . '</th></tr></thead><tbody data-rbx-upg-opts>' . self::opt_rows( $x['opts'], $t ) . '</tbody></table></div>';
		$out .= '<h3>' . esc_html__( 'Steps to each biome', 'rbx-tools' ) . '</h3>';
		$out .= '<div class="rbx-table-wrap"><table class="rbx-table"><thead><tr><th scope="col">' . esc_html( $t['col_biome'] ) . '</th><th scope="col">' . esc_html( $t['col_need'] ) . '</th><th scope="col">' . esc_html( $t['col_now'] ) . '</th><th scope="col">' . esc_html( $t['col_after'] ) . '</th></tr></thead><tbody data-rbx-upg-zones>' . self::zone_rows( $x['zones'], $t ) . '</tbody></table></div>';
		$out .= '<p class="rbx-calc__meta">' . esc_html__( 'Treadmill Speed per step, trail multipliers, prices and biome Speed come from the community wiki. We have not tested them in the game ourselves. Event boosts and Robux Speed packs are not counted.', 'rbx-tools' ) . '</p>';
		$out .= '<p class="screen-reader-text" role="status" aria-live="polite" aria-atomic="true" data-rbx-live></p>';
		$config = array(
			'locale' => $loc,
			'ladder' => $ladder,
			'data'   => $data,
			'i18n'   => $t,
		);
		$out .= '<script type="application/json" class="rbx-upg-config">' . wp_json_encode( $config, JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES ) . '</script></section>';
		$out .= self::tables( $data, $t, $loc, $ladder );
		wp_enqueue_script_module( 'rbx-speed-upgrades' );
		wp_enqueue_style( 'rbx-calculator-style' );
		return $out;
	}

	/**
	 * Display strings for compute(). Twin of texts() in speed-upgrades.js.
	 *
	 * @param array<string, mixed> $r compute() result.
	 * @return array{per: string, goal: string, best: string, save: string, opts: array<int, array<string, string>>, zones: array<int, array<string, string>>}
	 */
	public static function texts( array $data, array $r, array $t, string $loc, ?array $ladder, ?float $spm ): array {
		$abbr  = static fn( float $v ): string => Number::format( $v, 'abbr', $loc, $ladder );
		// Speed per step stays exact (12,750, not 12.8K) below a million.
		$step  = static fn( float $v ): string => $v < 1e6 ? Number::format( $v, 'decimal(1)', $loc ) : $abbr( $v );
		$count = static function ( int $n ) use ( $t, $loc, $spm, $ladder ): string {
			$s = self::fill( 1 === $n ? $t['step_one'] : $t['steps_n'], Number::format( (float) $n, 'int', $loc ) );
			return null !== $spm && $spm > 0 && $n > 0 ? self::fill( $t['steps_time'], $s, Goal::span( $n / $spm * 60, $t, $loc, $ladder ) ) : $s;
		};
		$zname = null === $r['zone'] ? '' : $data['zones'][ $r['zone'] ]['name'];
		if ( null === $r['zone'] ) {
			$goal = $t['all'];
		} elseif ( $r['gap'] <= 0 ) {
			$goal = self::fill( $t['reached'], $zname );
		} else {
			$goal = self::fill( $t['goal'], $count( $r['now'] ), $zname, $abbr( $r['gap'] ) );
		}
		$wait = static fn( ?float $w ): string => null === $w ? $t['type_income'] : ( $w <= 0 ? $t['now'] : Goal::span( $w, $t, $loc, $ladder ) );
		$best = $r['opts'] ? $t['none_afford'] : $t['none_left'];
		if ( null !== $r['best'] ) {
			$o    = $r['opts'][ $r['best'] ];
			$best = null === $r['zone'] || $r['gap'] <= 0
				? self::fill( $t['best_nogoal'], $o['name'], $abbr( $o['price'] ), $step( $o['per'] ) )
				: self::fill( $t['best'], $o['name'], $abbr( $o['price'] ), $step( $o['per'] ), $count( $o['steps'] ) );
		}
		$save = $t['none_left'];
		if ( null !== $r['save'] ) {
			$o    = $r['opts'][ $r['save'] ];
			$save = self::fill( $t['save'], $o['name'], $abbr( $o['price'] ), $step( $o['per'] ), $wait( $o['wait'] ) );
		}
		$opts = array();
		foreach ( $r['opts'] as $k => $o ) {
			$opts[] = array(
				'name'  => $o['name'],
				'kind'  => 'tm' === $o['kind'] ? $t['kind_tm'] : $t['kind_tr'],
				'mark'  => $k === $r['best'] ? $t['mark_best'] : ( $k === $r['save'] ? $t['mark_save'] : '' ),
				'price' => $abbr( $o['price'] ),
				'per'   => $step( $o['per'] ),
				'steps' => null === $r['zone'] ? '—' : $count( $o['steps'] ),
				'saved' => null === $r['zone'] ? '—' : Number::format( (float) $o['saved'], 'int', $loc ),
				'wait'  => $wait( $o['wait'] ),
			);
		}
		$zones = array();
		foreach ( $r['zones'] as $z ) {
			$zones[] = array(
				'name'  => $data['zones'][ $z['i'] ]['name'],
				'need'  => $abbr( $data['zones'][ $z['i'] ]['speed'] ),
				'now'   => $count( $z['now'] ),
				'after' => null === $z['best'] ? '—' : $count( $z['best'] ),
			);
		}
		return array(
			'per'   => $step( $r['per'] ),
			'goal'  => $goal,
			'best'  => $best,
			'save'  => $save,
			'opts'  => $opts,
			'zones' => $zones,
		);
	}

	/** @param array<int, array<string, string>> $rows texts()['opts']. */
	private static function opt_rows( array $rows, array $t ): string {
		if ( ! $rows ) {
			return '<tr><td colspan="6">' . esc_html( $t['none_left'] ) . '</td></tr>';
		}
		$out = '';
		foreach ( $rows as $o ) {
			$out .= '<tr><th scope="row" class="rbx-cell-name">' . esc_html( $o['name'] ) . '<span class="rbx-advisor__pet">' . esc_html( $o['kind'] . ( '' !== $o['mark'] ? ' · ' . $o['mark'] : '' ) ) . '</span></th>'
				. '<td data-label="' . esc_attr( $t['col_price'] ) . '">' . esc_html( $o['price'] ) . '</td>'
				. '<td data-label="' . esc_attr( $t['col_per'] ) . '">' . esc_html( $o['per'] ) . '</td>'
				. '<td data-label="' . esc_attr( $t['col_steps'] ) . '">' . esc_html( $o['steps'] ) . '</td>'
				. '<td data-label="' . esc_attr( $t['col_saved'] ) . '">' . esc_html( $o['saved'] ) . '</td>'
				. '<td data-label="' . esc_attr( $t['col_wait'] ) . '">' . esc_html( $o['wait'] ) . '</td></tr>';
		}
		return $out;
	}

	/** @param array<int, array<string, string>> $rows texts()['zones']. */
	private static function zone_rows( array $rows, array $t ): string {
		if ( ! $rows ) {
			return '<tr><td colspan="4">' . esc_html( $t['all'] ) . '</td></tr>';
		}
		$out = '';
		foreach ( $rows as $z ) {
			$out .= '<tr><th scope="row">' . esc_html( $z['name'] ) . '</th>'
				. '<td data-label="' . esc_attr( $t['col_need'] ) . '">' . esc_html( $z['need'] ) . '</td>'
				. '<td data-label="' . esc_attr( $t['col_now'] ) . '">' . esc_html( $z['now'] ) . '</td>'
				. '<td data-label="' . esc_attr( $t['col_after'] ) . '">' . esc_html( $z['after'] ) . '</td></tr>';
		}
		return $out;
	}

	/** Reference tables: every treadmill and every trail (server-rendered, crawlable). */
	private static function tables( array $data, array $t, string $loc, ?array $ladder ): string {
		$abbr = static fn( float $v ): string => Number::format( $v, 'abbr', $loc, $ladder );
		$rows = '';
		foreach ( $data['treadmills'] as $x ) {
			$rows .= '<tr><th scope="row">' . esc_html( $x['name'] ) . '</th><td data-label="' . esc_attr( $t['col_rarity'] ) . '">' . esc_html( $x['rarity'] ) . '</td><td data-label="' . esc_attr( $t['col_step'] ) . '">' . esc_html( Number::format( $x['step'], 'decimal(1)', $loc ) ) . '</td><td data-label="' . esc_attr( $t['col_price'] ) . '">' . esc_html( $x['price'] > 0 ? $abbr( $x['price'] ) : $t['free'] ) . '</td></tr>';
		}
		$out  = '<h2 class="wp-block-heading" id="all-treadmills">' . esc_html__( 'Every treadmill: Speed per step and price', 'rbx-tools' ) . '</h2>';
		$out .= '<div class="rbx-table-wrap"><table class="rbx-table rbx-table--list"><caption>' . esc_html__( 'Treadmills (Source: community wiki)', 'rbx-tools' ) . '</caption><thead><tr><th scope="col">' . esc_html( $t['kind_tm'] ) . '</th><th scope="col">' . esc_html( $t['col_rarity'] ) . '</th><th scope="col">' . esc_html( $t['col_step'] ) . '</th><th scope="col">' . esc_html( $t['col_price'] ) . '</th></tr></thead><tbody>' . $rows . '</tbody></table></div>';
		$rows = '';
		foreach ( array_slice( $data['trails'], 1 ) as $x ) {
			$rows .= '<tr><th scope="row">' . esc_html( $x['name'] ) . '</th><td data-label="' . esc_attr( $t['col_rarity'] ) . '">' . esc_html( $x['rarity'] ) . '</td><td data-label="' . esc_attr( $t['col_mult'] ) . '">×' . esc_html( Number::format( $x['mult'], 'decimal(2)', $loc ) ) . '</td><td data-label="' . esc_attr( $t['col_price'] ) . '">' . esc_html( $abbr( $x['price'] ) ) . '</td></tr>';
		}
		$out .= '<h2 class="wp-block-heading" id="all-trails">' . esc_html__( 'Every trail: multiplier and price', 'rbx-tools' ) . '</h2>';
		$out .= '<div class="rbx-table-wrap"><table class="rbx-table rbx-table--list"><caption>' . esc_html__( 'Trails (Source: community wiki)', 'rbx-tools' ) . '</caption><thead><tr><th scope="col">' . esc_html( $t['kind_tr'] ) . '</th><th scope="col">' . esc_html( $t['col_rarity'] ) . '</th><th scope="col">' . esc_html( $t['col_mult'] ) . '</th><th scope="col">' . esc_html( $t['col_price'] ) . '</th></tr></thead><tbody>' . $rows . '</tbody></table></div>';
		return $out;
	}

	private static function fill( string $s, string ...$args ): string {
		foreach ( $args as $i => $a ) {
			$s = str_replace( '%' . ( $i + 1 ) . '$s', $a, $s );
		}
		return $s;
	}

	/** @return array<string, string> */
	public static function strings(): array {
		return array(
			'next_biome'  => __( 'The next permanent biome I cannot reach yet', 'rbx-tools' ),
			/* translators: 1: biome name, 2: Speed it needs */
			'zone_opt'    => __( '%1$s (%2$s Speed)', 'rbx-tools' ),
			/* translators: 1: treadmill name, 2: Speed per step */
			'tm_opt'      => __( '%1$s (%2$s per step)', 'rbx-tools' ),
			'step_one'    => __( '1 step', 'rbx-tools' ),
			/* translators: %1$s: number of steps */
			'steps_n'     => __( '%1$s steps', 'rbx-tools' ),
			/* translators: 1: "1,200 steps", 2: time such as "3h 05m" */
			'steps_time'  => __( '%1$s (about %2$s)', 'rbx-tools' ),
			/* translators: 1: "1,200 steps", 2: biome name, 3: Speed still missing */
			'goal'        => __( '%1$s to reach %2$s (%3$s Speed to go).', 'rbx-tools' ),
			/* translators: %1$s: biome name */
			'reached'     => __( 'You already have the Speed for %1$s.', 'rbx-tools' ),
			'all'         => __( 'You can reach every permanent biome.', 'rbx-tools' ),
			/* translators: 1: item name, 2: price, 3: Speed per step with it, 4: "1,200 steps" */
			'best'        => __( '%1$s for %2$s Cash: %3$s Speed per step, %4$s to your goal.', 'rbx-tools' ),
			/* translators: 1: item name, 2: price, 3: Speed per step with it */
			'best_nogoal' => __( '%1$s for %2$s Cash: %3$s Speed per step.', 'rbx-tools' ),
			'none_afford' => __( 'Nothing yet: every better treadmill and trail costs more than your Cash.', 'rbx-tools' ),
			/* translators: 1: item name, 2: price, 3: Speed per step with it, 4: time to afford */
			'save'        => __( '%1$s for %2$s Cash (%3$s Speed per step). Time to afford: %4$s.', 'rbx-tools' ),
			'none_left'   => __( 'You have the best treadmill and trail on the list.', 'rbx-tools' ),
			'type_income' => __( 'type your income', 'rbx-tools' ),
			'now'         => __( 'You can buy it now', 'rbx-tools' ),
			/* translators: %s: number of years */
			'years'       => __( '%s yr', 'rbx-tools' ),
			'kind_tm'     => __( 'Treadmill', 'rbx-tools' ),
			'kind_tr'     => __( 'Trail', 'rbx-tools' ),
			'mark_best'   => __( 'best buy now', 'rbx-tools' ),
			'mark_save'   => __( 'save for this', 'rbx-tools' ),
			'free'        => __( 'Free', 'rbx-tools' ),
			'col_item'    => __( 'Upgrade', 'rbx-tools' ),
			'col_price'   => __( 'Price (Cash)', 'rbx-tools' ),
			'col_per'     => __( 'Speed per step with it', 'rbx-tools' ),
			'col_steps'   => __( 'Steps to your goal', 'rbx-tools' ),
			'col_saved'   => __( 'Steps saved', 'rbx-tools' ),
			'col_wait'    => __( 'Time to afford', 'rbx-tools' ),
			'col_biome'   => __( 'Biome', 'rbx-tools' ),
			'col_need'    => __( 'Speed needed', 'rbx-tools' ),
			'col_now'     => __( 'Steps now', 'rbx-tools' ),
			'col_after'   => __( 'Steps after the best buy', 'rbx-tools' ),
			'col_rarity'  => __( 'Rarity', 'rbx-tools' ),
			'col_step'    => __( 'Speed per step', 'rbx-tools' ),
			'col_mult'    => __( 'Multiplier', 'rbx-tools' ),
			/* translators: 1: Speed per step, 2: goal sentence */
			'live'        => __( '%1$s Speed per step. %2$s', 'rbx-tools' ),
			'empty'       => __( 'Enter a number.', 'rbx-tools' ),
			'invalid'     => __( 'Use digits, like 1500 or 1.5K.', 'rbx-tools' ),
			'negative'    => __( 'The number cannot be negative.', 'rbx-tools' ),
			'too_big'     => __( 'That number is too big.', 'rbx-tools' ),
			'ambiguous'   => __( 'Use a dot for decimals, like 1.5.', 'rbx-tools' ),
		);
	}
}
