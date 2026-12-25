<?php
/**
 * Collection tracker (Batch B, 2026-11-28): tick the SAE pets or Fisch fish you own and see what
 * is left, place by place, with where to get each one. One component for both games: data()
 * turns a game into groups (SAE biomes / Fisch spots) and items; collection.js does the ticking.
 * Ticks are saved only in the visitor's browser (localStorage key `uo-collection-<game>`): no
 * login, no account, nothing sent to the server (child-directed site).
 *
 * Items are keyed by slug, so a tick survives a data import; a renamed record carries its old
 * slugs (`o`) and collection.js moves an old tick to the new slug.
 *
 * @package RBX\Tools
 */

declare( strict_types=1 );

namespace RBX\Tools;

use RBX\Data\Api;
use RBX\Data\Config\Game;
use RBX\Data\Content\Lang;
use RBX\Data\Data\Dataset;
use RBX\Data\Format\Number;
use RBX\Data\Render\FishValue;
use RBX\Data\Render\Insights;

defined( 'ABSPATH' ) || exit;

/**
 * Shortcode [rbx_collection game="sae"] or [rbx_collection game="fsch"].
 */
final class Collection {

	/** @param array<string, string>|string $atts Attributes. */
	public static function shortcode( $atts ): string {
		$a = shortcode_atts( array( 'game' => '' ), (array) $atts );
		return self::render( (string) $a['game'] );
	}

	/**
	 * Groups and items for a game, or null when the game has neither pets nor fish.
	 *
	 * Item keys: k slug, n name, g group indexes, r rarity, h where to get it (plain text),
	 * u link ('' when none), x 1 when it cannot be got now (limited / event only), e ease rank
	 * (lower = easier to get next, null = unknown), o old slugs.
	 *
	 * @return array{kind: string, groups: array<int, array{n: string, s: string}>, items: array<int, array<string, mixed>>, community: bool}|null
	 */
	public static function data( Game $game, Dataset $ds ): ?array {
		if ( null !== $game->entity( 'PET' ) && null !== $game->field( 'BIO', 'unlock_speed_required' ) ) {
			return self::pets( $ds );
		}
		if ( null !== $game->entity( 'FSH' ) && null !== $game->entity( 'LOC' ) ) {
			return self::fish( $game, $ds );
		}
		return null;
	}

	/** SAE: every live and limited pet, grouped by the biome its egg spawns in (Speed order). */
	private static function pets( Dataset $ds ): array {
		$t      = self::strings();
		$loc    = Lang::num();
		$groups = array();
		$gix    = array();
		$biomes = array();
		foreach ( $ds->all( 'BIO', array( 'live', 'limited' ) ) as $bid => $b ) {
			$biomes[] = array(
				'id'    => (string) $bid,
				'name'  => (string) $b['name'],
				'speed' => is_numeric( $b['data']['unlock_speed_required'] ?? null ) ? (float) $b['data']['unlock_speed_required'] : INF,
				'lim'   => 'limited' === $b['status'],
			);
		}
		// Live biomes by Speed, then limited (event) biomes.
		usort( $biomes, static fn( $a, $b ) => array( $a['lim'], $a['speed'], $a['name'] ) <=> array( $b['lim'], $b['speed'], $b['name'] ) );
		foreach ( $biomes as $b ) {
			$gix[ $b['id'] ] = count( $groups );
			$sub             = $b['lim'] ? $t['g_event_biome'] : ( is_finite( $b['speed'] ) && $b['speed'] > 0 ? self::fill( $t['g_speed'], Number::format( $b['speed'], 'abbr', $loc ) ) : $t['g_start'] );
			$groups[]        = array(
				'n' => $b['name'],
				's' => $sub,
			);
		}
		$extra = array(
			'lab'    => array( 'n' => $t['g_lab'], 's' => $t['g_lab_s'] ),
			'fusion' => array( 'n' => $t['g_fusion'], 's' => $t['g_fusion_s'] ),
			'event'  => array( 'n' => $t['g_event'], 's' => $t['g_event_s'] ),
			'other'  => array( 'n' => $t['g_other'], 's' => $t['g_other_s'] ),
		);
		$used      = array();
		$items     = array();
		$community = false;
		foreach ( $ds->all( 'PET', array( 'live', 'limited' ) ) as $pid => $p ) {
			$pid  = (string) $pid;
			$rar  = $ds->get( is_string( $p['data']['rarity_id'] ?? null ) ? $p['data']['rarity_id'] : null );
			$lim  = 'limited' === $p['status'];
			$zone = Insights::zone_of( $ds, $pid );
			$g    = null;
			$how  = '';
			$ease = null;
			if ( null !== $zone && isset( $gix[ (string) $zone[0]['id'] ] ) ) {
				[ $bio, $egg ] = $zone;
				$g             = $gix[ (string) $bio['id'] ];
				$c             = $egg['data']['spawn_chance_prob'] ?? null;
				$how           = is_numeric( $c ) && (float) $c > 0
					? ( (float) $c >= Number::PCT_ODDS
						? self::fill( $t['how_egg_pct'], (string) $egg['name'], Number::format( (float) $c, 'prob', $loc ) )
						: self::fill( $t['how_egg_odds'], (string) $egg['name'], Number::format( max( 1.0, floor( 1 / (float) $c + 0.5 ) ), 'int', $loc ) ) )
					: self::fill( $t['how_egg'], (string) $egg['name'] );
				$how           = Advisor::event_odds( $how, (string) ( $egg['data']['spawn_event'] ?? '' ), $t );
				$lim = $lim || 'limited' === $bio['status'];
				if ( ! $lim && 'biome_spawn' === ( $egg['data']['obtain_method'] ?? '' ) && '' === (string) ( $egg['data']['spawn_event'] ?? '' ) ) {
					// Easier = a biome you reach with less Speed, then the egg that spawns more often.
					$sp   = is_numeric( $bio['data']['unlock_speed_required'] ?? null ) ? (float) $bio['data']['unlock_speed_required'] : 0.0;
					$ease = array( $sp, is_numeric( $c ) && (float) $c > 0 ? -(float) $c : 0.0 );
				}
			} else {
				$kind = 'other';
				foreach ( $ds->children( 'SRC', 'pet_id', $pid ) as $s ) {
					$k   = (string) ( $s['data']['source_kind'] ?? '' );
					$ref = $ds->get( (string) ( $s['data']['source_ref_id'] ?? '' ) );
					if ( 'lab' === $k ) {
						$kind = 'lab';
						$how  = $ref ? self::fill( $t['how_lab'], (string) $ref['name'] ) : $t['g_lab'];
					} elseif ( 'fusion' === $k ) {
						$kind = 'fusion';
						$how  = $t['how_fusion'] . ( ! empty( $s['data']['note__en'] ) && ! Lang::is_id() ? ': ' . rtrim( (string) $s['data']['note__en'], '. ' ) : '' );
					} elseif ( 'event' === $k ) {
						$kind = 'event';
						$how  = $ref ? self::fill( $t['how_event'], (string) $ref['name'] ) : ( ! empty( $s['data']['note__en'] ) && ! Lang::is_id() ? rtrim( (string) $s['data']['note__en'], '. ' ) : $t['g_event'] );
					} elseif ( ! empty( $s['data']['note__en'] ) && ! Lang::is_id() ) {
						$how = rtrim( (string) $s['data']['note__en'], '. ' );
					}
					break;
				}
				if ( 'other' === $kind && $ds->children( 'FUS', 'output_pet_id', $pid ) ) {
					$kind = 'fusion';
					$how  = $t['how_fusion'];
				}
				if ( 'event' === $kind ) {
					$lim = true;
				}
				if ( ! isset( $used[ $kind ] ) ) {
					$used[ $kind ] = true;
				}
				$g = $kind;
			}
			if ( 'in_game' !== ( $p['source_type'] ?? $p['data']['source_type'] ?? '' ) ) {
				$community = true;
			}
			$items[] = array(
				'k'  => (string) $p['slug'],
				'n'  => (string) $p['name'],
				'g'  => $g,
				'r'  => $rar ? (string) $rar['name'] : '',
				'ro' => $rar ? $ds->rarity_order( $p ) : 0,
				'h'  => '' !== $how ? $how : $t['how_unknown'],
				'u'  => self::pet_url( $p ),
				'x'  => $lim ? 1 : 0,
				'e'  => $ease,
				'o'  => array_values( array_map( 'strval', (array) ( $p['data']['slug_history'] ?? array() ) ) ),
			);
		}
		foreach ( array_keys( $extra ) as $kind ) {
			if ( isset( $used[ $kind ] ) ) {
				$gix[ $kind ] = count( $groups );
				$groups[]     = $extra[ $kind ];
			}
		}
		return self::finish( 'pets', $groups, $items, $gix, $community );
	}

	/** Fisch: every live fish, grouped by its fishing spots (a fish at two spots is in both). */
	private static function fish( Game $game, Dataset $ds ): array {
		$t      = self::strings();
		$spots  = array();
		$fishes = $ds->all( 'FSH', array( 'live' ) );
		foreach ( $fishes as $f ) {
			foreach ( (array) ( $f['data']['location_ids'] ?? array() ) as $lid ) {
				$l = $ds->get( (string) $lid );
				if ( $l && 'live' === $l['status'] ) {
					$spots[ (string) $lid ] = (string) $l['name'];
				}
			}
		}
		// Spots A to Z (the in-game bestiary is split by place, so players look a place up by name).
		asort( $spots, SORT_NATURAL | SORT_FLAG_CASE );
		$groups = array();
		$gix    = array();
		foreach ( $spots as $lid => $name ) {
			$gix[ $lid ] = count( $groups );
			$groups[]    = array(
				'n' => $name,
				's' => '',
			);
		}
		$items     = array();
		$other     = false;
		$community = false;
		foreach ( $fishes as $f ) {
			$g = array();
			foreach ( (array) ( $f['data']['location_ids'] ?? array() ) as $lid ) {
				if ( isset( $gix[ (string) $lid ] ) ) {
					$g[] = $gix[ (string) $lid ];
				}
			}
			$rar   = $ds->get( is_string( $f['data']['rarity_id'] ?? null ) ? $f['data']['rarity_id'] : null );
			$ro    = $rar ? (int) ( $rar['data']['sort_order'] ?? 0 ) : 0;
			$where = (string) ( $f['data']['location_text__en'] ?? '' );
			$event = ( $rar && 'limited' === (string) $rar['slug'] ) || false !== stripos( $where, 'admin' ) || '' !== FishValue::event_label( $game, $f );
			$parts = array();
			if ( $g ) {
				$names = array_map( static fn( $i ) => $groups[ $i ]['n'], $g );
				$parts[] = self::fill( $t['how_spot'], implode( ', ', $names ) );
			} elseif ( '' !== $where && ! Lang::is_id() && preg_match( '/[A-Z ]/', $where ) && 'Any' !== $where ) {
				$parts[] = $where;
			}
			$bait = (string) ( $f['data']['bait_rule'] ?? 'unknown' );
			if ( 'specific' === $bait ) {
				$bn = array();
				foreach ( (array) ( $f['data']['bait_ids'] ?? array() ) as $bid ) {
					$b = $ds->get( (string) $bid );
					if ( $b ) {
						$bn[] = (string) $b['name'];
					}
				}
				if ( $bn ) {
					$parts[] = self::fill( $t['how_bait'], implode( ', ', $bn ) );
				}
			}
			$needs = 0;
			foreach ( array( 'time_of_day', 'weather', 'season' ) as $dim ) {
				$vals = array_values( array_filter( array_map( 'strval', (array) ( $f['data'][ $dim ] ?? array() ) ), static fn( $v ) => '' !== $v && 'Any' !== $v ) );
				if ( $vals && ! in_array( 'Any', (array) ( $f['data'][ $dim ] ?? array() ), true ) ) {
					$parts[] = implode( ' / ', $vals );
					++$needs;
				}
			}
			if ( ! $g ) {
				$other = true;
				$g     = 'other';
			}
			if ( 'in_game' !== ( $f['source_type'] ?? $f['data']['source_type'] ?? '' ) ) {
				$community = true;
			}
			$items[] = array(
				'k'  => (string) $f['slug'],
				'n'  => (string) $f['name'],
				'g'  => $g,
				'r'  => $rar ? (string) $rar['name'] : '',
				'ro' => $ro,
				'h'  => $parts ? implode( '. ', $parts ) : $t['how_unknown'],
				'u'  => self::fish_url( $game, $f ),
				'x'  => $event ? 1 : 0,
				// Easier = a more common rarity at a known spot (the ladder ends at Apex; later tiers are
				// special), then fewer time, weather and season conditions.
				'e'  => ( ! $event && is_array( $g ) && $ro > 0 && $ro <= 11 ) ? array( (float) $ro, (float) $needs ) : null,
				'o'  => array_values( array_map( 'strval', (array) ( $f['data']['slug_history'] ?? array() ) ) ),
			);
		}
		if ( $other ) {
			$gix['other'] = count( $groups );
			$groups[]     = array(
				'n' => $t['g_fish_other'],
				's' => $t['g_fish_other_s'],
			);
		}
		return self::finish( 'fish', $groups, $items, $gix, $community );
	}

	/**
	 * Group keys to indexes, items sorted within the list (group, then rarity, then name), and the
	 * ease rank turned into a plain integer order.
	 */
	private static function finish( string $kind, array $groups, array $items, array $gix, bool $community ): array {
		foreach ( $items as &$it ) {
			$it['g'] = is_array( $it['g'] ) ? $it['g'] : array( $gix[ $it['g'] ] ?? $gix[ (string) $it['g'] ] ?? $it['g'] );
			$it['g'] = array_values( array_map( 'intval', $it['g'] ) );
		}
		unset( $it );
		usort( $items, static fn( $a, $b ) => array( $a['g'][0], $a['ro'], $a['n'] ) <=> array( $b['g'][0], $b['ro'], $b['n'] ) );
		$ranked = array_keys( array_filter( $items, static fn( $it ) => null !== $it['e'] ) );
		usort( $ranked, static fn( $a, $b ) => array( $items[ $a ]['e'], $items[ $a ]['n'] ) <=> array( $items[ $b ]['e'], $items[ $b ]['n'] ) );
		foreach ( $items as &$it ) {
			$it['e'] = null;
		}
		unset( $it );
		foreach ( $ranked as $rank => $i ) {
			$items[ $i ]['e'] = $rank;
		}
		foreach ( $items as &$it ) {
			unset( $it['ro'] );
			if ( ! $it['o'] ) {
				unset( $it['o'] );
			}
		}
		unset( $it );
		return array(
			'kind'      => $kind,
			'groups'    => $groups,
			'items'     => $items,
			'community' => $community,
		);
	}

	/** Pet page link, only for a page that is in search (same rule as the other SAE tools). */
	private static function pet_url( array $pet ): string {
		$pid = (int) ( $pet['post_id'] ?? 0 );
		if ( $pid && 'publish' === get_post_status( $pid ) && \RBX\Data\Render\Ui::indexable( $pid ) ) {
			return (string) get_permalink( $pid );
		}
		return '';
	}

	/** Fish page when it has one, else the calculator with the fish filled in (FishValue::fish_link). */
	private static function fish_url( Game $game, array $fish ): string {
		if ( ! empty( $fish['post_id'] ) && 'publish' === get_post_status( (int) $fish['post_id'] ) ) {
			return (string) get_permalink( (int) $fish['post_id'] );
		}
		return FishValue::calc_url( $game, $fish );
	}

	/** Items in each group: [count, how many can still be got]. */
	public static function counts( array $data ): array {
		$out = array_fill( 0, count( $data['groups'] ), array( 0, 0 ) );
		foreach ( $data['items'] as $it ) {
			foreach ( $it['g'] as $g ) {
				++$out[ $g ][0];
				if ( ! $it['x'] ) {
					++$out[ $g ][1];
				}
			}
		}
		return $out;
	}

	public static function render( string $game_key ): string {
		$game = Api::game( $game_key );
		if ( ! $game ) {
			return '';
		}
		$ds   = Api::dataset( $game );
		$data = self::data( $game, $ds );
		if ( ! $data || ! $data['items'] ) {
			return '';
		}
		\RBX\Data\Cache\Purge::tag_game( $game );
		$loc    = Lang::num();
		$id     = 'rbx-collect-' . wp_unique_id();
		$t      = self::strings();
		$pets   = 'pets' === $data['kind'];
		$total  = count( $data['items'] );
		$counts = self::counts( $data );
		$fid    = static fn( string $k ): string => $id . '-' . $k;
		$int    = static fn( int $n ): string => Number::format( (float) $n, 'int', $loc );

		$gopts = '<option value="">' . esc_html( $pets ? $t['all_pets'] : $t['all_fish'] ) . '</option>';
		foreach ( $data['groups'] as $i => $g ) {
			$gopts .= '<option value="' . esc_attr( (string) $i ) . '">' . esc_html( $g['n'] . ' (' . $int( $counts[ $i ][0] ) . ')' ) . '</option>';
		}
		$show = '';
		foreach ( array( 'missing' => $t['show_missing'], 'all' => $t['show_all'], 'owned' => $t['show_owned'] ) as $v => $label ) {
			$show .= '<option value="' . esc_attr( $v ) . '">' . esc_html( $label ) . '</option>';
		}

		$out  = '<section class="rbx-calc rbx-advisor rbx-collect" id="' . esc_attr( $id ) . '" aria-label="' . esc_attr( $pets ? $t['label_pets'] : $t['label_fish'] ) . '" data-rbx-collect-tool>';
		$out .= '<div class="rbx-calc__result rbx-collect__sum"><dl class="rbx-calc__outs">'
			. '<div class="rbx-calc__out"><dt>' . esc_html( $pets ? $t['have_pets'] : $t['have_fish'] ) . '</dt><dd data-rbx-out="have">' . esc_html( self::fill( $t['n_of_n'], $int( 0 ), $int( $total ) ) ) . '</dd></div>'
			. '<div class="rbx-calc__out"><dt>' . esc_html__( 'Done', 'rbx-tools' ) . '</dt><dd data-rbx-out="pct">' . esc_html( Number::format( 0.0, 'prob', $loc ) ) . '</dd></div>'
			. '<div class="rbx-calc__out"><dt>' . esc_html__( 'Still to find that you can get now', 'rbx-tools' ) . '</dt><dd data-rbx-out="left">' . esc_html( $int( count( array_filter( $data['items'], static fn( $it ) => ! $it['x'] ) ) ) ) . '</dd></div>'
			. '</dl><progress class="rbx-collect__bar" max="' . esc_attr( (string) $total ) . '" value="0" data-rbx-out="bar" aria-label="' . esc_attr__( 'Collection progress', 'rbx-tools' ) . '"></progress></div>';
		$out .= '<form class="rbx-calc__form rbx-collect__form" novalidate>';
		$out .= '<div class="rbx-calc__field"><label for="' . esc_attr( $fid( 'g' ) ) . '">' . esc_html( $pets ? $t['pick_biome'] : $t['pick_spot'] ) . '</label><select id="' . esc_attr( $fid( 'g' ) ) . '" name="g" data-rbx-collect="g">' . $gopts . '</select></div>';
		$out .= '<div class="rbx-calc__field"><label for="' . esc_attr( $fid( 'show' ) ) . '">' . esc_html__( 'Show', 'rbx-tools' ) . '</label><select id="' . esc_attr( $fid( 'show' ) ) . '" name="show" data-rbx-collect="show">' . $show . '</select></div>';
		$out .= '<div class="rbx-calc__field"><label for="' . esc_attr( $fid( 'q' ) ) . '">' . esc_html( $pets ? $t['find_pet'] : $t['find_fish'] ) . '</label><input type="text" id="' . esc_attr( $fid( 'q' ) ) . '" name="q" autocomplete="off" spellcheck="false" maxlength="40" enterkeyhint="search" data-rbx-collect="q"></div>';
		$out .= '</form>';
		$out .= '<noscript><p class="rbx-note">' . esc_html__( 'Turn on JavaScript to tick what you own. The table below lists how many there are in each place.', 'rbx-tools' ) . '</p></noscript>';
		$out .= '<p class="rbx-collect__count" data-rbx-out="shown" aria-live="polite"></p>';
		$out .= '<ul class="rbx-collect__list" data-rbx-out="list"></ul>';
		$out .= '<div class="rbx-collect__next" data-rbx-out="next_box" hidden><h3>' . esc_html( $pets ? $t['next_pets'] : $t['next_fish'] ) . '</h3><p class="rbx-advisor__hint">' . esc_html( $pets ? $t['next_pets_hint'] : $t['next_fish_hint'] ) . '</p><ol data-rbx-out="next"></ol></div>';
		$out .= '<details class="rbx-collect__move"><summary>' . esc_html__( 'Move your list to another device', 'rbx-tools' ) . '</summary>'
			. '<p class="rbx-advisor__hint">' . esc_html__( 'Your ticks are saved only in this browser. Copy this code, then paste it on the other device and press Load. The code holds only the names you ticked.', 'rbx-tools' ) . '</p>'
			. '<label for="' . esc_attr( $fid( 'code' ) ) . '">' . esc_html__( 'Your code', 'rbx-tools' ) . '</label><textarea id="' . esc_attr( $fid( 'code' ) ) . '" rows="3" readonly data-rbx-collect="code"></textarea>'
			. '<label for="' . esc_attr( $fid( 'load' ) ) . '">' . esc_html__( 'Paste a code', 'rbx-tools' ) . '</label><textarea id="' . esc_attr( $fid( 'load' ) ) . '" rows="3" data-rbx-collect="load"></textarea>'
			. '<p class="rbx-collect__buttons"><button type="button" class="button" data-rbx-collect="load_btn">' . esc_html__( 'Load', 'rbx-tools' ) . '</button> <button type="button" class="button button-secondary" data-rbx-collect="clear">' . esc_html__( 'Clear all ticks', 'rbx-tools' ) . '</button></p>'
			. '<p class="rbx-advisor__hint" data-rbx-out="msg" role="status"></p></details>';
		$out .= '<p class="rbx-calc__meta" data-rbx-out="store">' . esc_html( $data['community'] ? ( $pets ? $t['meta_pets'] : $t['meta_fish'] ) : $t['meta_plain'] ) . '</p>';
		$config = array(
			'game'   => $game->key(),
			'locale' => $loc,
			'kind'   => $data['kind'],
			'groups' => $data['groups'],
			'items'  => $data['items'],
			'i18n'   => $t,
		);
		$out .= '<script type="application/json" class="rbx-collect-config">' . wp_json_encode( $config, JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES ) . '</script></section>';
		$out .= self::table( $data, $counts, $t, $int );
		wp_enqueue_script_module( 'rbx-collection' );
		wp_enqueue_style( 'rbx-calculator-style' );
		return $out;
	}

	/** Server-rendered table: every place, how many there are, how many can still be got. */
	private static function table( array $data, array $counts, array $t, callable $int ): string {
		$pets = 'pets' === $data['kind'];
		$rows = '';
		foreach ( $data['groups'] as $i => $g ) {
			$rows .= '<tr data-g="' . esc_attr( (string) $i ) . '"><th scope="row" class="rbx-cell-name">' . esc_html( $g['n'] ) . ( '' !== $g['s'] ? '<span class="rbx-advisor__pet">' . esc_html( $g['s'] ) . '</span>' : '' ) . '</th>'
				. '<td data-label="' . esc_attr( $pets ? $t['col_pets'] : $t['col_fish'] ) . '">' . esc_html( $int( $counts[ $i ][0] ) ) . '</td>'
				. '<td data-label="' . esc_attr( $t['col_now'] ) . '">' . esc_html( $int( $counts[ $i ][1] ) ) . '</td>'
				. '<td data-label="' . esc_attr( $t['col_yours'] ) . '" data-rbx-yours>—</td></tr>';
		}
		return '<h2 class="wp-block-heading" id="by-place">' . esc_html( $pets ? $t['h_pets'] : $t['h_fish'] ) . '</h2>'
			. '<div class="rbx-table-wrap"><table class="rbx-table rbx-table--list rbx-collect__table"><caption>' . esc_html( $pets ? $t['cap_pets'] : $t['cap_fish'] ) . '</caption><thead><tr>'
			. '<th scope="col">' . esc_html( $pets ? $t['col_biome'] : $t['col_spot'] ) . '</th><th scope="col">' . esc_html( $pets ? $t['col_pets'] : $t['col_fish'] ) . '</th><th scope="col">' . esc_html( $t['col_now'] ) . '</th><th scope="col">' . esc_html( $t['col_yours'] ) . '</th>'
			. '</tr></thead><tbody>' . $rows . '</tbody></table></div>';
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
			'label_pets'     => __( 'Pet collection tracker', 'rbx-tools' ),
			'label_fish'     => __( 'Bestiary tracker', 'rbx-tools' ),
			'have_pets'      => __( 'Pets you have', 'rbx-tools' ),
			'have_fish'      => __( 'Fish you have caught', 'rbx-tools' ),
			/* translators: 1: owned count, 2: total */
			'n_of_n'         => __( '%1$s of %2$s', 'rbx-tools' ),
			'all_pets'       => __( 'All biomes and other ways', 'rbx-tools' ),
			'all_fish'       => __( 'All spots', 'rbx-tools' ),
			'pick_biome'     => __( 'Biome', 'rbx-tools' ),
			'pick_spot'      => __( 'Fishing spot', 'rbx-tools' ),
			'show_missing'   => __( 'Ones I still need', 'rbx-tools' ),
			'show_all'       => __( 'Everything', 'rbx-tools' ),
			'show_owned'     => __( 'Ones I have', 'rbx-tools' ),
			'find_pet'       => __( 'Find a pet', 'rbx-tools' ),
			'find_fish'      => __( 'Find a fish', 'rbx-tools' ),
			'next_pets'      => __( 'Easiest pets to get next', 'rbx-tools' ),
			'next_pets_hint' => __( 'Pets you still need from the biome eggs, the biome that needs the least Speed first, then the egg that spawns most often.', 'rbx-tools' ),
			'next_fish'      => __( 'Easiest fish to catch next', 'rbx-tools' ),
			'next_fish_hint' => __( 'Fish you still need at a known spot, the most common rarity first.', 'rbx-tools' ),
			/* translators: 1: shown count, 2: count in this view */
			'shown'          => __( 'Showing %1$s of %2$s.', 'rbx-tools' ),
			'none_left'      => __( 'Nothing left here. Well done!', 'rbx-tools' ),
			'none_owned'     => __( 'You have not ticked any here yet.', 'rbx-tools' ),
			'none_found'     => __( 'No match. Check the spelling or pick another place.', 'rbx-tools' ),
			'limited'        => __( 'Cannot be got now', 'rbx-tools' ),
			'event_only'     => __( 'Event only', 'rbx-tools' ),
			'details'        => __( 'Details', 'rbx-tools' ),
			'open_calc'      => __( 'Value', 'rbx-tools' ),
			/* translators: 1: egg name, 2: number, as in "1 in 25" */
			'how_egg_odds'   => __( 'Egg: %1$s (1 in %2$s eggs)', 'rbx-tools' ),
			/* translators: 1: egg name, 2: percent, as in "73%" */
			'how_egg_pct'    => __( 'Egg: %1$s (%2$s of eggs)', 'rbx-tools' ),
			/* translators: 1: how often an egg spawns, like "1 in 20", 2: a biome event, like "Tidal Surge" */
			'odds_event'     => __( '%1$s, only during a %2$s', 'rbx-tools' ),
			/* translators: %s: egg name */
			'how_egg'        => __( 'Egg: %s', 'rbx-tools' ),
			/* translators: %s: lab egg name */
			'how_lab'        => __( 'Lab egg: %s', 'rbx-tools' ),
			'how_fusion'     => __( 'Fusion', 'rbx-tools' ),
			/* translators: %s: event egg name */
			'how_event'      => __( 'Event: %s', 'rbx-tools' ),
			'how_unknown'    => __( 'The wiki does not say yet', 'rbx-tools' ),
			/* translators: %s: spot names */
			'how_spot'       => __( 'Spot: %s', 'rbx-tools' ),
			/* translators: %s: bait names */
			'how_bait'       => __( 'Bait: %s', 'rbx-tools' ),
			/* translators: %s: Speed */
			'g_speed'        => __( 'Needs %s Speed', 'rbx-tools' ),
			'g_start'        => __( 'Open from the start', 'rbx-tools' ),
			'g_event_biome'  => __( 'Event biome, not open now', 'rbx-tools' ),
			'g_lab'          => __( 'Lab eggs', 'rbx-tools' ),
			'g_lab_s'        => __( 'Made in the Lab', 'rbx-tools' ),
			'g_fusion'       => __( 'Fusion', 'rbx-tools' ),
			'g_fusion_s'     => __( 'Made by fusing pets', 'rbx-tools' ),
			'g_event'        => __( 'Event pets', 'rbx-tools' ),
			'g_event_s'      => __( 'From past events', 'rbx-tools' ),
			'g_other'        => __( 'Other or not known yet', 'rbx-tools' ),
			'g_other_s'      => __( 'Shop pets, rerolls and pets the wiki has no source for yet', 'rbx-tools' ),
			'g_fish_other'   => __( 'Events and other places', 'rbx-tools' ),
			'g_fish_other_s' => __( 'No fixed spot on the wiki', 'rbx-tools' ),
			'h_pets'         => __( 'Pets in every biome', 'rbx-tools' ),
			'h_fish'         => __( 'Fish at every spot', 'rbx-tools' ),
			'cap_pets'       => __( 'Pets by biome', 'rbx-tools' ),
			'cap_fish'       => __( 'Fish by spot', 'rbx-tools' ),
			'col_biome'      => __( 'Biome or way', 'rbx-tools' ),
			'col_spot'       => __( 'Spot', 'rbx-tools' ),
			'col_pets'       => __( 'Pets', 'rbx-tools' ),
			'col_fish'       => __( 'Fish', 'rbx-tools' ),
			'col_now'        => __( 'You can get now', 'rbx-tools' ),
			'col_yours'      => __( 'You have', 'rbx-tools' ),
			'meta_pets'      => __( 'Pets and where to get them come from the community wiki. We have not checked every one in the game ourselves.', 'rbx-tools' ),
			'meta_fish'      => __( 'Fish and their spots come from the community wiki. We have not checked every one in the game ourselves.', 'rbx-tools' ),
			'meta_plain'     => __( 'Your ticks stay in this browser.', 'rbx-tools' ),
			'no_store'       => __( 'This browser is not saving your ticks (a private window, or storage is blocked), so they last only until you close the page.', 'rbx-tools' ),
			'code_bad'       => __( 'That code is not from this tracker. Copy the whole code and try again.', 'rbx-tools' ),
			/* translators: %s: count */
			'code_ok'        => __( 'Loaded %s ticks.', 'rbx-tools' ),
			'clear_again'    => __( 'Press again to clear every tick', 'rbx-tools' ),
			'cleared'        => __( 'All ticks cleared.', 'rbx-tools' ),
			'clear'          => __( 'Clear all ticks', 'rbx-tools' ),
			/* translators: 1: name, 2: owned count, 3: total */
			'live'           => __( '%1$s ticked. You have %2$s of %3$s.', 'rbx-tools' ),
			/* translators: 1: name, 2: owned count, 3: total */
			'live_off'       => __( '%1$s unticked. You have %2$s of %3$s.', 'rbx-tools' ),
		);
	}
}
