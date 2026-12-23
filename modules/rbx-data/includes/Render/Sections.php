<?php
/**
 * Data sections placed on WP Pages with the `rbx/data-section` block or `[rbx_section]`:
 * hub parts, lists (UX-08, DATA-23b), mutations + sizes (CONT-24), codes (CONT-25, POL-51),
 * updates hub (CONT-26), tier list (CONT-27), corrections log (CONT-45), report form (CONT-46).
 *
 * @package RBX\Data
 */

declare( strict_types=1 );

namespace RBX\Data\Render;

use RBX\Data\Codes\CheckLog;
use RBX\Data\Content\Lang;
use RBX\Data\Config\Game;
use RBX\Data\Config\Loader;
use RBX\Data\Data\Dataset;
use RBX\Data\Data\Repository;
use RBX\Data\Db\Changelog;
use RBX\Data\Gate\PageState;
use RBX\Data\Import\Normalizer;

defined( 'ABSPATH' ) || exit;

/**
 * Section name => renderer. Each renderer returns HTML and the record IDs it displayed.
 */
final class Sections {

	/** Rows a list renders in the page; the rest load on demand (GR-24). */
	public const LIST_ROWS = 100;

	/** Bytes of template rows a page may carry inline; larger rests load from a static file (UO2-26). */
	public const REST_INLINE_MAX = 300000;

	public const NAMES = array( 'count', 'list', 'mutations', 'sizes', 'stacking', 'codes', 'updates', 'update_history', 'tier_list', 'tier_stages', 'reference_note', 'hub_tiles', 'hub_glance', 'glossary', 'biomes', 'mounts', 'game_passes', 'fusions', 'latest_update', 'top_tier', 'best_divine', 'corrections', 'image_credits', 'report_form', 'changes', 'home_games', 'home_latest', 'home_guides', 'value_leaders', 'mutation_values', 'appraise_odds', 'checked_numbers', 'claims_checked' );

	/** @var array<int, string> Record IDs displayed during this request (for trust strip and last_changed). */
	private static array $shown = array();

	/** @return array<int, string> */
	public static function shown(): array {
		return array_values( array_unique( self::$shown ) );
	}

	public static function remember( string $id ): void {
		self::$shown[] = $id;
	}

	public static function reset(): void {
		self::$shown = array();
	}

	/** @param array<int, string> $ids IDs. */
	private static function show( array $ids ): void {
		self::$shown = array_merge( self::$shown, array_map( 'strval', $ids ) );
	}

	/**
	 * @param array<string, mixed> $a Attributes: game, section, entity, limit.
	 */
	public static function render( array $a ): string {
		$section = (string) ( $a['section'] ?? '' );
		if ( 'home_games' === $section || 'home_latest' === $section || 'home_guides' === $section || 'corrections' === $section || 'image_credits' === $section || 'report_form' === $section ) {
			$game = null;
		} else {
			$game = Loader::game( (string) ( $a['game'] ?? '' ) );
			if ( null === $game ) {
				return '';
			}
			\RBX\Data\Cache\Purge::tag_game( $game );
		}
		return Ui::no_double_the( self::table_roles( self::dispatch( $section, $game, $a ) ) );
	}

	/** The HTML of one section; '' when it is unknown or fails. */
	private static function dispatch( string $section, ?Game $game, array $a ): string {
		try {
			switch ( $section ) {
				case 'count':
					return self::count( $game, (string) ( $a['entity'] ?? '' ) );
				case 'list':
					$list = self::list( $game, (string) ( $a['entity'] ?? '' ) );
					return '' === $list ? '' : self::full_guides( $game, (string) ( $a['entity'] ?? '' ) ) . self::licensed( $game, $list );
				case 'mutations':
					return self::licensed( $game, self::mutations( $game ) );
				case 'sizes':
					return self::licensed( $game, self::sizes( $game ) );
				case 'stacking':
					return self::mechanic_text( $game, 'mutation_stacking' );
				case 'codes':
					return self::codes( $game );
				case 'updates':
					return self::updates( $game );
				case 'update_history':
					return self::licensed( $game, self::update_history( $game ) );
				case 'tier_list':
					return self::licensed( $game, self::tier_list( $game ) );
				case 'tier_stages':
					return self::licensed( $game, self::tier_stages( $game ) );
				case 'hub_tiles':
					return self::hub_tiles( $game );
				case 'hub_glance':
					return self::hub_glance( $game );
				case 'reference_note':
					return self::reference_note( $game );
				case 'glossary':
					return self::glossary( $game );
				case 'biomes':
					return self::licensed( $game, self::biomes( $game ) );
				case 'mounts':
					return self::licensed( $game, self::mounts( $game ) );
				case 'game_passes':
					return self::game_passes( $game );
				case 'fusions':
					return self::licensed( $game, self::fusions( $game ) );
				case 'latest_update':
					return self::latest_update( $game );
				case 'top_tier':
					return self::top_tier( $game, (int) ( $a['limit'] ?? 5 ) );
				case 'best_divine':
					return self::best_divine( $game );
				case 'income_leaders':
					return self::licensed( $game, self::income_leaders( $game, (int) ( $a['limit'] ?? 10 ) ) );
				case 'checked_numbers':
					return self::checked_numbers( $game );
				case 'claims_checked':
					return self::claims_checked( $game );
				case 'head_to_head':
					return self::head_to_head( $game, (string) ( $a['pairs'] ?? '' ) );
				case 'value_leaders':
					return self::licensed( $game, FishValue::leaders( $game, (int) ( $a['limit'] ?? 10 ), (string) ( $a['pairs'] ?? '' ) ) );
				case 'mutation_values':
					return self::licensed( $game, FishValue::mutation_values( $game, (string) ( $a['pairs'] ?? '' ), (int) ( $a['limit'] ?? 10 ) ) );
				case 'appraise_odds':
					return self::licensed( $game, FishValue::appraise_odds( $game ) );
				case 'changes':
					return self::page_changes( $game );
				case 'corrections':
					return self::corrections();
				case 'image_credits':
					return self::image_credits();
				case 'report_form':
					return Report::form();
				case 'home_games':
					return self::home_games();
				case 'home_latest':
					return self::home_latest();
				case 'home_guides':
					return self::home_guides();
			}
		} catch ( \Throwable $e ) {
			\RBX\Data\Log\ErrorLog::add( 'render', $section . ': ' . $e->getMessage() );
		}
		return '';
	}

	/**
	 * UO-51: list tables are restyled as cards below 600 px (display:block/flex), which makes
	 * Safari/VoiceOver drop the table semantics. Explicit ARIA roles keep them.
	 */
	private static function table_roles( string $html ): string {
		if ( false === strpos( $html, 'rbx-table--list' ) ) {
			return $html;
		}
		// A plain scan, not a regex: a 1,000-row list (Fisch fish, ~1.4 MB) exhausts PCRE's
		// backtrack limit and preg_replace_callback() returned null, which emptied the section.
		$open = '<table class="rbx-table rbx-table--list">';
		$out  = '';
		$pos  = 0;
		while ( false !== ( $start = strpos( $html, $open, $pos ) ) ) {
			$end = strpos( $html, '</table>', $start );
			$end = false === $end ? strlen( $html ) : $end + 8;
			$out .= substr( $html, $pos, $start - $pos ) . self::roles( substr( $html, $start, $end - $start ) );
			$pos  = $end;
		}
		return $out . substr( $html, $pos );
	}

	/** ARIA roles for one list table (see table_roles()). */
	private static function roles( string $table ): string {
		return strtr(
			$table,
			array(
				'<table class="rbx-table rbx-table--list">' => '<table class="rbx-table rbx-table--list" role="table">',
				'<thead>'                                  => '<thead role="rowgroup">',
				'<tbody>'                                  => '<tbody role="rowgroup">',
				'<tr>'                                     => '<tr role="row">',
				'<tr '                                     => '<tr role="row" ',
				'<th scope="col"'                          => '<th role="columnheader" scope="col"',
				'<th scope="row"'                          => '<th role="rowheader" scope="row"',
				'<td>'                                     => '<td role="cell">',
				'<td '                                     => '<td role="cell" ',
			)
		);
	}

	/** Data table plus its CC BY-SA credit (UO-04); nothing when the table is empty. */
	private static function licensed( Game $game, string $html ): string {
		return '' === $html ? '' : $html . Ui::license_line( $game );
	}

		private static function ds( Game $game ): Dataset {
		return Repository::dataset( $game );
	}

	/**
	 * Oldest last_verified among records (for count lines): the same date the page's trust strip
	 * shows as "Wiki data as of", so the header and the list caption agree (GR-14).
	 */
	private static function oldest_verified( array $recs ): string {
		$min = '';
		foreach ( $recs as $r ) {
			$lv = (string) ( $r['data']['last_verified'] ?? '' );
			if ( '' !== $lv && ( '' === $min || $lv < $min ) ) {
				$min = $lv;
			}
		}
		return $min;
	}

	/**
	 * "Checked numbers" (SAE): the key numbers other sites disagree on, each with the value we use,
	 * where it comes from and when we last copied or checked it. Everything is read from the dataset,
	 * so the table moves with every data change; the page text explains why other sites differ.
	 */
	private static function checked_numbers( Game $game ): string {
		$ds   = self::ds( $game );
		$wiki = rtrim( $game->wiki_url(), '/' );
		$rows = array();
		$src  = static function ( ?string $type, ?string $url ) use ( $game ): string {
			if ( 'in_game' === $type ) {
				return esc_html__( 'Our own in-game check', 'rbx-data' );
			}
			if ( null === $url || ! str_starts_with( $url, 'https://' ) ) {
				return Ui::dash();
			}
			$page = str_replace( '_', ' ', rawurldecode( basename( (string) wp_parse_url( $url, PHP_URL_PATH ) ) ) );
			$host = (string) wp_parse_url( $url, PHP_URL_HOST );
			$name = str_ends_with( $host, 'fandom.com' ) ? __( 'Community wiki', 'rbx-data' ) : $host;
			return '<a href="' . esc_url( $url ) . '" rel="noopener nofollow" target="_blank">' . esc_html( $name . ': ' . $page ) . '</a>';
		};
		$add = static function ( string $what, string $value, string $source, string $date, string $link = '' ) use ( &$rows ): void {
			$rows[] = array( $what, $value, $source, $date, $link );
		};
		$ladder = $ds->meta( 'suffix_ladder' );
		$ladder = is_array( $ladder ) ? $ladder : null;
		$fmt    = static fn( float $v, string $f = 'abbr' ): string => \RBX\Data\Format\Number::format( $v, $f, Lang::num(), $ladder );
		$mpage  = Breadcrumbs::page_url( $game->folder() . '/mutations' );

		// Counts: live + limited, like the list pages.
		foreach ( array(
			'PET' => array( __( 'Pets in the game (limited pets included)', 'rbx-data' ), 'Pets', 'pets' ),
			'EGG' => array( __( 'Eggs in the game (limited eggs included)', 'rbx-data' ), 'Eggs', 'eggs' ),
			'BIO' => array( __( 'Biomes (event zones included)', 'rbx-data' ), 'Biomes', '' ),
			'MUT' => array( __( 'Mutations (limited ones included)', 'rbx-data' ), 'Mutations', 'mutations' ),
		) as $ent => $c ) {
			if ( null === $game->entity( $ent ) ) {
				continue;
			}
			$recs = $ds->all( $ent, array( 'live', 'limited' ) );
			if ( 'MUT' === $ent ) {
				// UO2-06: a mutation with no multiplier is a report, not a mutation we can count.
				$recs = array_filter( $recs, static fn( $r ) => is_numeric( $r['data']['income_mult'] ?? null ) );
			}
			if ( ! $recs ) {
				continue;
			}
			// Not added to the page's trust strip: each count row shows its own oldest check date.
			$live = count( array_filter( $recs, static fn( $r ) => 'live' === ( $r['status'] ?? '' ) ) );
			$val  = number_format_i18n( count( $recs ) ) . ' ' . sprintf(
				/* translators: %s: number you can still get */
				__( '(%s you can still get)', 'rbx-data' ),
				number_format_i18n( $live )
			);
			$add( $c[0], $val, $src( 'community', '' !== $wiki ? $wiki . '/wiki/' . $c[1] : null ), self::oldest_verified( $recs ), '' !== $c[2] ? Breadcrumbs::page_url( $game->folder() . '/' . $c[2] ) : '' );
		}

		// Colour mutations rolled at the hatch: multiplier and roll chance.
		if ( null !== $game->entity( 'MUT' ) ) {
			foreach ( $ds->all( 'MUT', array( 'live' ) ) as $id => $m ) {
				$c = $m['data']['chance_prob'] ?? null;
				$x = $m['data']['income_mult'] ?? null;
				if ( ! is_numeric( $c ) || ! is_numeric( $x ) ) {
					continue;
				}
				self::show( array( (string) $id ) );
				$st = $ds->field_state( $m, 'income_mult' );
				$add(
					sprintf(
						/* translators: %s: mutation name */
						__( '%s mutation: income multiplier and roll chance', 'rbx-data' ),
						(string) $m['name']
					),
					'×' . $fmt( (float) $x, 'decimal(2)' ) . ' · ' . sprintf(
						/* translators: %s: number of hatches */
						__( '1 in %s hatches', 'rbx-data' ),
						number_format_i18n( max( 1.0, floor( 1 / (float) $c + 0.5 ) ) )
					),
					$src( $st['source_type'] ?? ( $m['source_type'] ?? 'community' ), $st['source_url'] ?? ( $m['data']['source_url'] ?? null ) ),
					(string) ( $m['data']['last_verified'] ?? '' ),
					'' !== $mpage ? $mpage . '#' . (string) $m['slug'] : ''
				);
			}
		}

		// Top earner you can still get, rarest biome egg, Speed for the newest biome.
		if ( null !== $game->field( 'PET', 'base_income_per_s' ) ) {
			$top = null;
			foreach ( $ds->all( 'PET', array( 'live' ) ) as $p ) {
				$v = $p['data']['base_income_per_s'] ?? null;
				if ( is_numeric( $v ) && ( null === $top || (float) $v > (float) $top['data']['base_income_per_s'] ) ) {
					$top = $p;
				}
			}
			if ( $top ) {
				self::show( array( (string) $top['id'] ) );
				$add( __( 'Highest base income of a pet you can still get', 'rbx-data' ), sprintf( '%s: %s/s', (string) $top['name'], $fmt( (float) $top['data']['base_income_per_s'] ) ), $src( $top['source_type'] ?? 'community', $top['data']['source_url'] ?? null ), (string) ( $top['data']['last_verified'] ?? '' ) );
			}
		}
		if ( null !== $game->field( 'EGG', 'spawn_chance_prob' ) ) {
			// Every egg that ties for the lowest chance is named (UO2-06).
			$rare = array();
			$p    = null;
			foreach ( $ds->all( 'EGG', array( 'live' ) ) as $id => $e ) {
				$v = $e['data']['spawn_chance_prob'] ?? null;
				if ( 'biome_spawn' !== ( $e['data']['obtain_method'] ?? '' ) || ! is_numeric( $v ) || (float) $v <= 0 ) {
					continue;
				}
				if ( null === $p || (float) $v < $p - 1e-12 ) {
					$p    = (float) $v;
					$rare = array();
				}
				if ( abs( (float) $v - $p ) <= 1e-12 ) {
					$rare[ (string) $id ] = $e;
				}
			}
			if ( $rare ) {
				self::show( array_keys( $rare ) );
				$names = implode( ', ', array_map( static fn( $e ) => (string) $e['name'], $rare ) );
				$add(
					1 === count( $rare ) ? __( 'Rarest biome egg (lowest spawn chance)', 'rbx-data' ) : __( 'Rarest biome eggs (lowest spawn chance, tied)', 'rbx-data' ),
					1 === count( $rare )
						/* translators: 1: egg name, 2: number of eggs */
						? sprintf( __( '%1$s: 1 in %2$s eggs', 'rbx-data' ), $names, number_format_i18n( floor( 1 / $p + 0.5 ) ) )
						/* translators: 1: number of eggs, 2: number of eggs, 3: egg names */
						: sprintf( __( '%1$s eggs at 1 in %2$s each: %3$s', 'rbx-data' ), number_format_i18n( count( $rare ) ), number_format_i18n( floor( 1 / $p + 0.5 ) ), $names ),
					$src( 'community', '' !== $wiki ? $wiki . '/wiki/Drop_Rates' : null ),
					self::oldest_verified( $rare ),
					Breadcrumbs::page_url( $game->folder() . '/egg-luck' )
				);
			}
		}
		if ( null !== $game->field( 'BIO', 'unlock_speed_required' ) ) {
			// UO2-06: the farthest permanent biome, the newest one by its update's release date, and
			// any event biome you can reach now (limited, with a Speed), each on its own row.
			$far    = null;
			$new    = null;
			$newd   = '';
			$events = array();
			foreach ( $ds->all( 'BIO', array( 'live', 'limited' ) ) as $b ) {
				$v = $b['data']['unlock_speed_required'] ?? null;
				if ( ! is_numeric( $v ) ) {
					continue;
				}
				if ( 'limited' === $b['status'] ) {
					$events[] = $b;
					continue;
				}
				if ( null === $far || (float) $v > (float) $far['data']['unlock_speed_required'] ) {
					$far = $b;
				}
				$u = $ds->get( (string) ( $b['data']['added_in_update'] ?? '' ) );
				$d = $u ? (string) ( $u['data']['release_date'] ?? '' ) : '';
				if ( '' !== $d && $d > $newd ) {
					$newd = $d;
					$new  = $b;
				}
			}
			$speed_url = Breadcrumbs::page_url( $game->folder() . '/speed-calculator' );
			$row       = static function ( string $label, array $b ) use ( $add, $fmt, $src, $speed_url ): void {
				self::show( array( (string) $b['id'] ) );
				$add( $label, sprintf( '%s: %s', (string) $b['name'], $fmt( (float) $b['data']['unlock_speed_required'] ) ), $src( $b['source_type'] ?? 'community', $b['data']['source_url'] ?? null ), (string) ( $b['data']['last_verified'] ?? '' ), $speed_url );
			};
			if ( $far ) {
				$row( __( 'Speed needed for the farthest biome', 'rbx-data' ), $far );
			}
			if ( $new && $new !== $far ) {
				$row( __( 'Speed needed for the newest biome', 'rbx-data' ), $new );
			}
			foreach ( $events as $b ) {
				$row( __( 'Speed needed for the event biome', 'rbx-data' ), $b );
			}
		}
		if ( ! $rows ) {
			return '';
		}
		$h    = array( __( 'Number', 'rbx-data' ), __( 'What we use', 'rbx-data' ), __( 'Source', 'rbx-data' ), __( 'Last checked', 'rbx-data' ) );
		$body = '';
		foreach ( $rows as $r ) {
			$what  = '' !== $r[4] ? '<a href="' . esc_url( $r[4] ) . '">' . esc_html( $r[0] ) . '</a>' : esc_html( $r[0] );
			$body .= '<tr><th scope="row">' . $what . '</th>'
				. '<td data-label="' . esc_attr( $h[1] ) . '">' . esc_html( $r[1] ) . '</td>'
				. '<td data-label="' . esc_attr( $h[2] ) . '">' . $r[2] . '</td>'
				. '<td data-label="' . esc_attr( $h[3] ) . '">' . ( '' !== $r[3] ? Ui::date( $r[3] ) : Ui::dash() ) . '</td></tr>';
		}
		return '<div class="rbx-table-wrap"><table class="rbx-table rbx-table--list"><caption>' . esc_html__( 'Checked numbers', 'rbx-data' ) . '</caption><thead><tr>'
			. '<th scope="col">' . esc_html( $h[0] ) . '</th><th scope="col">' . esc_html( $h[1] ) . '</th><th scope="col">' . esc_html( $h[2] ) . '</th><th scope="col">' . esc_html( $h[3] ) . '</th>'
			. '</tr></thead><tbody>' . $body . '</tbody></table></div>';
	}

	/**
	 * "Claims checked" (SAE, Phase 6): common player claims about egg predictors, "due" eggs,
	 * Rainbow vs Golden, stacked mutations and "the rarest egg is the best pet", each with a verdict,
	 * our maths from the dataset and what we cannot verify. Every number is read from the data, so a
	 * new biome or a changed multiplier changes the maths (and, for the last claim, the verdict).
	 * A claim whose data is missing is left out. No quotes from videos or other sites.
	 */
	private static function claims_checked( Game $game ): string {
		$ds     = self::ds( $game );
		$wiki   = rtrim( $game->wiki_url(), '/' );
		$ladder = $ds->meta( 'suffix_ladder' );
		$ladder = is_array( $ladder ) ? $ladder : null;
		$fmt    = static fn( float $v, string $f = 'abbr' ): string => \RBX\Data\Format\Number::format( $v, $f, Lang::num(), $ladder );
		$int    = static fn( float $v ): string => number_format_i18n( $v );
		$link   = static fn( string $page, string $label ): string => '' !== $wiki ? '<a href="' . esc_url( $wiki . '/wiki/' . $page ) . '" rel="noopener nofollow" target="_blank">' . esc_html( $label ) . '</a>' : esc_html( $label );
		$claims = array();
		$add    = static function ( string $claim, string $verdict, string $maths, string $unknown, string $checked ) use ( &$claims ): void {
			$claims[] = array( $claim, $verdict, $maths, $unknown, $checked );
		};

		// Rarest biome eggs (ties kept) and the pet each one hatches.
		$rare = array();
		$p    = null;
		if ( null !== $game->field( 'EGG', 'spawn_chance_prob' ) ) {
			foreach ( $ds->all( 'EGG', array( 'live' ) ) as $id => $e ) {
				$v = $e['data']['spawn_chance_prob'] ?? null;
				if ( 'biome_spawn' !== ( $e['data']['obtain_method'] ?? '' ) || ! is_numeric( $v ) || (float) $v <= 0 || (float) $v >= 1 ) {
					continue;
				}
				if ( null === $p || (float) $v < $p - 1e-12 ) {
					$p    = (float) $v;
					$rare = array();
				}
				if ( abs( (float) $v - $p ) <= 1e-12 ) {
					$rare[ (string) $id ] = $e;
				}
			}
		}
		$drop = static fn( float $q, float $target ): int => max( 1, (int) ceil( log1p( -$target ) / log1p( -$q ) - 1e-9 ) );

		if ( $rare && null !== $p ) {
			self::show( array_keys( $rare ) );
			$one  = $int( floor( 1 / $p + 0.5 ) );
			$n90  = $drop( $p, 0.9 );
			$date = self::oldest_verified( $rare );

			// 1. Egg predictors and detectors.
			$add(
				__( '"An egg predictor or detector can tell you which egg spawns next."', 'rbx-data' ),
				__( 'False for future eggs.', 'rbx-data' ),
				sprintf(
					/* translators: 1: link to the wiki Drop Rates page, 2: number of eggs, as in "1 in 5,000" */
					__( 'The community wiki\'s %1$s page lists the spawn chances it read from the game files. Each egg is a new random roll when it appears, so the rarest biome eggs stay at 1 in %2$s on every single spawn. Nothing outside the game can see a roll before it happens, and no pattern in earlier eggs changes the next one.', 'rbx-data' ),
					$link( 'Drop_Rates', __( 'Drop Rates', 'rbx-data' ) ),
					$one
				),
				__( 'A tool can only show an egg that has already spawned somewhere on the map; we cannot test such tools, and we do not link to them. Programs that read or change the game break Roblox\'s rules and can get an account banned.', 'rbx-data' ),
				$date
			);

			// 2. "It is due" after a long dry run.
			$add(
				__( '"After a long run without it, the rare egg is due."', 'rbx-data' ),
				__( 'No, not for biome eggs.', 'rbx-data' ),
				sprintf(
					/* translators: 1: number of eggs for a 90% chance, 2: number of eggs, as in "1 in 5,000" */
					__( 'For a 1 in %2$s egg you need %1$s eggs for a 90%% chance to see it once. That still leaves 1 player in 10 who has not seen it by then, and their next egg is again 1 in %2$s, not more. The wiki describes a pity counter only for the Rift event banners, not for eggs that spawn in a biome.', 'rbx-data' ),
					$int( (float) $n90 ),
					$one
				),
				__( 'The game\'s code is not public. If a hidden pity rule for biome eggs existed, the wiki\'s spawn chances would not show it.', 'rbx-data' ),
				$date
			);
		}

		// 3 + 4. Mutation claims, from the live Golden and Rainbow records.
		$mut = array();
		if ( null !== $game->entity( 'MUT' ) ) {
			foreach ( $ds->all( 'MUT', array( 'live' ) ) as $id => $m ) {
				if ( in_array( (string) $m['slug'], array( 'golden', 'rainbow' ), true ) && is_numeric( $m['data']['income_mult'] ?? null ) ) {
					$mut[ (string) $m['slug'] ] = $m;
				}
			}
		}
		if ( isset( $mut['golden'], $mut['rainbow'] ) ) {
			self::show( array( (string) $mut['golden']['id'], (string) $mut['rainbow']['id'] ) );
			$g     = (float) $mut['golden']['data']['income_mult'];
			$r     = (float) $mut['rainbow']['data']['income_mult'];
			$date  = self::oldest_verified( $mut );
			$calc  = Breadcrumbs::page_url( $game->folder() . '/calculator' );
			$calcl = '' !== $calc ? '<a href="' . esc_url( $calc ) . '">' . esc_html__( 'income calculator', 'rbx-data' ) . '</a>' : esc_html__( 'income calculator', 'rbx-data' );
			if ( $r > $g ) {
				$add(
					__( '"A Rainbow pet always earns more than a Golden one."', 'rbx-data' ),
					__( 'Only for the same pet at the same weight.', 'rbx-data' ),
					sprintf(
						/* translators: 1: Rainbow multiplier, 2: Golden multiplier, 3: ratio, 4: link to the income calculator */
						__( 'Income is base income × colour multiplier × a weight factor. Rainbow is ×%1$s and Golden ×%2$s, so Rainbow is only %3$s times Golden. A Golden pet whose base income is more than %3$s times higher earns more than the Rainbow one, and a heavy pet can beat a light one with a better colour. Try both in the %4$s.', 'rbx-data' ),
						$fmt( $r, 'decimal(2)' ),
						$fmt( $g, 'decimal(2)' ),
						$fmt( $r / $g, 'decimal(2)' ),
						$calcl
					),
					__( 'The weight rule is the wiki\'s, and only partly confirmed by our own in-game reading.', 'rbx-data' ),
					$date
				);
			}
			if ( 'confirmed' !== $ds->mechanic_status( 'mutation_stacking' ) ) {
				$add(
					__( '"You can stack Golden and Rainbow on one pet."', 'rbx-data' ),
					__( 'Not confirmed.', 'rbx-data' ),
					sprintf(
						/* translators: 1: link to the wiki Mutations page, 2: Golden x Rainbow multiplier, 3: Rainbow multiplier */
						__( 'The wiki\'s %1$s and Pets pages say a colour mutation and a size stack by multiplying. They do not say that one pet can carry two colour mutations. A tool that multiplies Golden and Rainbow together would show ×%2$s, while the wiki\'s strongest hatch roll is Rainbow at ×%3$s. Our calculator applies one colour mutation until the wiki documents more.', 'rbx-data' ),
						$link( 'Mutations', __( 'Mutations', 'rbx-data' ) ),
						$fmt( $g * $r, 'decimal(2)' ),
						$fmt( $r, 'decimal(2)' )
					),
					__( 'We have not seen a pet with two colour mutations in the game ourselves, so we cannot rule it out either.', 'rbx-data' ),
					$date
				);
			}
		}

		// 5. "The rarest egg hatches the best pet": verdict follows the data.
		if ( $rare && null !== $game->field( 'PET', 'base_income_per_s' ) ) {
			$hatch = array();
			foreach ( $rare as $eid => $e ) {
				foreach ( $ds->children( 'DRP', 'egg_id', (string) $eid ) as $d ) {
					$pet = $ds->get( (string) ( $d['data']['pet_id'] ?? '' ) );
					if ( $pet && 'live' === ( $pet['status'] ?? '' ) && is_numeric( $pet['data']['base_income_per_s'] ?? null ) ) {
						$hatch[ (string) $pet['id'] ] = $pet;
					}
				}
			}
			$top = null;
			foreach ( $ds->all( 'PET', array( 'live' ) ) as $pet ) {
				$v = $pet['data']['base_income_per_s'] ?? null;
				if ( is_numeric( $v ) && ( null === $top || (float) $v > (float) $top['data']['base_income_per_s'] ) ) {
					$top = $pet;
				}
			}
			if ( $hatch && $top ) {
				$inc = array_map( static fn( $x ) => (float) $x['data']['base_income_per_s'], $hatch );
				$lo  = min( $inc );
				$hi  = max( $inc );
				$tv  = (float) $top['data']['base_income_per_s'];
				self::show( array_merge( array_keys( $hatch ), array( (string) $top['id'] ) ) );
				$from_rare = isset( $hatch[ (string) $top['id'] ] );
				$maths     = 1 === count( $hatch )
					? sprintf(
						/* translators: 1: pet name, 2: income, 3: number of eggs, as in "1 in 5,000" */
						__( 'The rarest biome egg (1 in %3$s) hatches %1$s, which earns %2$s/s.', 'rbx-data' ),
						(string) reset( $hatch )['name'],
						$fmt( $lo ),
						$int( floor( 1 / $p + 0.5 ) )
					)
					: sprintf(
						/* translators: 1: number of pets, 2: number of eggs, as in "1 in 5,000", 3: lowest income, 4: highest income */
						__( '%1$s pets hatch from the rarest biome eggs (1 in %2$s each), and they earn from %3$s/s to %4$s/s, so being equally rare does not make them equally strong.', 'rbx-data' ),
						$int( (float) count( $hatch ) ),
						$int( floor( 1 / $p + 0.5 ) ),
						$fmt( $lo ),
						$fmt( $hi )
					);
				$maths .= ' ' . sprintf(
					/* translators: 1: pet name, 2: income */
					$from_rare ? __( 'The highest base income of any pet you can still get, %1$s at %2$s/s, does come from one of them.', 'rbx-data' ) : __( 'The highest base income of any pet you can still get, %1$s at %2$s/s, does not come from one of them.', 'rbx-data' ),
					(string) $top['name'],
					$fmt( $tv )
				);
				$tier   = Breadcrumbs::page_url( $game->folder() . '/tier-list' );
				$maths .= '' !== $tier ? ' ' . sprintf(
					/* translators: %s: link to the tier list */
					__( 'Our %s ranks every pet by income.', 'rbx-data' ),
					'<a href="' . esc_url( $tier ) . '">' . esc_html__( 'tier list', 'rbx-data' ) . '</a>'
				) : '';
				$add(
					__( '"The rarest egg always hatches the best pet."', 'rbx-data' ),
					$from_rare && 1 === count( $hatch ) ? __( 'True right now, by base income.', 'rbx-data' ) : __( 'Not always.', 'rbx-data' ),
					$maths,
					__( '"Best" here means base income. Trading value, looks and event-only pets are a different question, and we do not publish trading values.', 'rbx-data' ),
					self::oldest_verified( array_merge( array_values( $rare ), array_values( $hatch ), array( $top ) ) )
				);
			}
		}

		if ( ! $claims ) {
			return '';
		}
		$out = '<div class="rbx-claims">';
		foreach ( $claims as $c ) {
			$out .= '<h3 class="wp-block-heading">' . esc_html( $c[0] ) . '</h3>'
				. '<p><strong>' . esc_html__( 'Verdict:', 'rbx-data' ) . '</strong> ' . esc_html( $c[1] ) . '</p>'
				. '<p><strong>' . esc_html__( 'Our maths:', 'rbx-data' ) . '</strong> ' . wp_kses( $c[2], array( 'a' => array( 'href' => true, 'rel' => true, 'target' => true ) ) ) . '</p>'
				. '<p><strong>' . esc_html__( 'What we cannot check:', 'rbx-data' ) . '</strong> ' . esc_html( $c[3] ) . '</p>'
				. ( '' !== $c[4] ? '<p class="rbx-note">' . esc_html__( 'Data behind this claim last checked:', 'rbx-data' ) . ' ' . Ui::date( $c[4] ) . '</p>' : '' );
		}
		return $out . '</div>';
	}

	/** "{n} pets, wiki data as of {date}" (UX-08, UO-01). */
	private static function count( Game $game, string $entity ): string {
		if ( null === $game->entity( $entity ) ) {
			return '';
		}
		$recs = self::ds( $game )->all( $entity, array( 'live', 'limited' ) );
		$n    = count( $recs );
		$lv   = self::oldest_verified( $recs );
		$txt  = sprintf( '%s %s', number_format_i18n( $n ), strtolower( $game->entity_label( $entity, 1 !== $n ) ) );
		return '<p class="rbx-count">' . esc_html( $txt ) . ( '' !== $lv ? ', ' . esc_html__( 'wiki data as of', 'rbx-data' ) . ' ' . Ui::date( $lv ) : '' ) . '</p>';
	}

	/**
	 * Full list in the default sort, server-rendered; filters/sort in the URL fragment (DATA-23b).
	 */
	private static function list( Game $game, string $entity ): string {
		$def = $game->entity( $entity );
		if ( null === $def ) {
			return '';
		}
		$ds     = self::ds( $game );
		$recs   = $ds->all( $entity, array( 'live', 'limited', 'removed_from_game' ) );
		$fields = array();
		$facets = array();
		foreach ( (array) $def['fields'] as $f => $fd ) {
			// A column no item has a value for is left out (GR-11).
			if ( ! empty( $fd['list'] ) && self::ds( $game )->field_has_values( $entity, $f ) ) {
				$fields[ $f ] = $fd;
			}
			if ( ! empty( $fd['facet'] ) ) {
				$facets[ $f ] = $fd;
			}
		}
		if ( ! $recs ) {
			return '<p class="rbx-empty">' . esc_html__( 'Nothing here yet. We add items only after checking them in the game.', 'rbx-data' ) . '</p>';
		}
		self::show( array_keys( $recs ) );

		$head = '<th scope="col" data-sort-key="name">' . esc_html__( 'Name', 'rbx-data' ) . '</th>';
		foreach ( $fields as $f => $fd ) {
			$numeric = $ds->is_numeric_field( $entity, $f );
			$head   .= '<th scope="col"' . ( $numeric ? ' data-sort-key="' . esc_attr( $f ) . '"' : '' ) . '>' . esc_html( Lang::t( (string) ( $fd['label__en'] ?? $f ) ) ) . '</th>';
		}
		// Hunt value (our own number): base income × the spawn chance of the pet's biome egg.
		$hunt_col = 'PET' === $entity && (bool) array_filter( array_keys( $recs ), static fn( $rid ) => null !== Insights::hunt( $ds, (string) $rid ) );
		if ( $hunt_col ) {
			$head .= '<th scope="col" data-sort-key="hunt_value">' . esc_html__( 'Hunt value', 'rbx-data' ) . '</th>';
		}
		if ( 'PET' === $entity ) {
			$head .= '<th scope="col">' . esc_html__( 'Source egg', 'rbx-data' ) . '</th>';
		}
		if ( 'EGG' === $entity ) {
			$head .= '<th scope="col">' . esc_html__( 'Pets', 'rbx-data' ) . '</th>';
		}
		// UO-30: when every row has the same confidence, one legend above the table replaces the
		// column (two chips per row made each phone card about 240 px tall).
		$conf     = array_map( static fn( $r ) => self::confidence( $r ), $recs );
		$one_conf = 1 === count( array_unique( $conf ) );
		if ( ! $one_conf ) {
			$head .= '<th scope="col">' . esc_html__( 'Confidence', 'rbx-data' ) . '</th>';
		}

		$body       = '';
		$rest       = '';
		$n_rows     = 0;
		$dash       = false;
		$facet_vals = array();
		foreach ( $recs as $id => $r ) {
			$attrs = ' data-name="' . esc_attr( strtolower( $r['name'] . ' ' . ( $r['data']['aliases'] ?? '' ) ) ) . '"';
			foreach ( $facets as $f => $fd ) {
				$v = $r['data'][ $f ] ?? null;
				$vals = array_map( static fn( $x ) => is_bool( $x ) ? ( $x ? 'yes' : 'no' ) : (string) $x, is_array( $v ) ? $v : ( null === $v ? array() : array( $v ) ) );
				foreach ( $vals as $x ) {
					$facet_vals[ $f ][ $x ] = true;
				}
				$attrs .= ' data-f-' . esc_attr( str_replace( '_', '-', $f ) ) . '="' . esc_attr( implode( ' ', array_map( 'sanitize_title', $vals ) ) ) . '"';
			}
			if ( 'removed_from_game' === $r['status'] ) {
				$attrs .= ' data-removed hidden';
			}
			$row = '<tr id="' . esc_attr( (string) $r['slug'] ) . '"' . $attrs . '><th scope="row" class="rbx-cell-name">' . Ui::icon( $ds, $r, 48 ) . Ui::link( $r ) . '</th>';
			foreach ( $fields as $f => $fd ) {
				$st   = $ds->field_state( $r, $f );
				// Every known number sorts; only conflicting reports are left out (UO-27: all data is wiki data).
				$sort = is_numeric( $st['value'] ) && 'disputed' !== $st['state'] ? ' data-sort="' . esc_attr( (string) $st['value'] ) . '"' : '';
				$cell = Ui::cell( $ds, $r, $f );
				$dash = $dash || str_contains( $cell, '—' );
				$row .= '<td data-label="' . esc_attr( Lang::t( (string) ( $fd['label__en'] ?? $f ) ) ) . '"' . $sort . '>' . $cell . '</td>';
			}
			if ( $hunt_col ) {
				$hv   = Insights::hunt( $ds, (string) $id );
				$row .= '<td data-label="' . esc_attr__( 'Hunt value', 'rbx-data' ) . '"' . ( null !== $hv ? ' data-sort="' . esc_attr( (string) $hv['value'] ) . '">' . Insights::hunt_text( $ds, $hv['value'] ) : '>' . Ui::dash() ) . '</td>';
			}
			if ( 'PET' === $entity ) {
				$eggs = array();
				foreach ( $ds->children( 'DRP', 'pet_id', (string) $id ) as $d ) {
					$eggs[] = Ui::link( $ds->get( (string) $d['data']['egg_id'] ) );
				}
				$dash = $dash || ! $eggs;
				$row .= '<td data-label="' . esc_attr__( 'Source egg', 'rbx-data' ) . '">' . ( $eggs ? implode( ', ', array_unique( $eggs ) ) : Ui::dash() ) . '</td>';
			}
			if ( 'EGG' === $entity ) {
				$row .= '<td data-label="' . esc_attr__( 'Pets', 'rbx-data' ) . '">' . esc_html( number_format_i18n( count( $ds->children( 'DRP', 'egg_id', (string) $id ) ) ) ) . '</td>';
			}
			$row .= ( $one_conf ? '' : '<td data-label="' . esc_attr__( 'Confidence', 'rbx-data' ) . '">' . $conf[ $id ] . '</td>' ) . '</tr>';
			// GR-24: the first rows are in the page; the rest wait in a <template> (not part of the
			// page's DOM) until a search, filter, sort or "Show all" needs them.
			if ( ++$n_rows <= self::LIST_ROWS ) {
				$body .= $row;
			} else {
				$rest .= $row;
			}
		}
		if ( '' !== $rest ) {
			// UO2-26: a very long rest (Fisch fish, 1,000+ rows) goes to a static file that list.js
			// fetches on first use, so the page HTML stays small. Inline template if the write fails.
			$src   = strlen( $rest ) > self::REST_INLINE_MAX ? self::rest_file( $game, $entity, $rest ) : '';
			$body .= '' !== $src ? '<template data-rbx-rest data-src="' . esc_url( $src ) . '"></template>' : '<template data-rbx-rest>' . $rest . '</template>';
		}

		$chips = '';
		foreach ( $facets as $f => $fd ) {
			$vals = array_keys( $facet_vals[ $f ] ?? array() );
			if ( count( $vals ) < 2 ) {
				continue;
			}
			$chips .= '<fieldset class="rbx-facet"><legend>' . esc_html( Lang::t( (string) ( $fd['label__en'] ?? $f ) ) ) . '</legend>';
			foreach ( $vals as $v ) {
				$label = 'ref' === ( $fd['type'] ?? '' ) || 'ref_list' === ( $fd['type'] ?? '' ) ? (string) ( $ds->get( $v )['name'] ?? $v ) : ( 'bool' === ( $fd['type'] ?? '' ) ? ( 'yes' === $v ? __( 'Yes', 'rbx-data' ) : __( 'No', 'rbx-data' ) ) : Ui::enum_label( $v ) );
				$chips .= '<button type="button" class="rbx-chip-btn" aria-pressed="false" data-facet="' . esc_attr( str_replace( '_', '-', $f ) ) . '" data-value="' . esc_attr( sanitize_title( $v ) ) . '">' . esc_html( $label ) . '</button>';
			}
			$chips .= '</fieldset>';
		}
		$has_removed = (bool) array_filter( $recs, static fn( $r ) => 'removed_from_game' === $r['status'] );
		$label       = $game->entity_label( $entity, true );
		// Search and sort stay in view; the facet chips fold into "Filters" on phones (UO-30).
		$controls    = '<div class="rbx-list__controls" hidden data-rbx-controls>'
			. '<label class="rbx-search"><span>' . esc_html__( 'Search this list', 'rbx-data' ) . '</span><input type="search" data-rbx-q autocomplete="off"></label>'
			. ( '' !== $chips ? '<details class="rbx-filters" data-rbx-filters><summary>' . esc_html__( 'Filters', 'rbx-data' ) . ' <span data-rbx-filter-count></span></summary><div class="rbx-filters__body">' . $chips . '</div></details>' : '' )
			. '<label class="rbx-sort"><span>' . esc_html__( 'Sort', 'rbx-data' ) . '</span><select data-rbx-sort><option value="">' . esc_html__( 'Default order', 'rbx-data' ) . '</option><option value="name-asc">' . esc_html__( 'Name A to Z', 'rbx-data' ) . '</option>';
		foreach ( $fields as $f => $fd ) {
			if ( $ds->is_numeric_field( $entity, $f ) ) {
				/* translators: %s: field label */
				$controls .= '<option value="' . esc_attr( $f ) . '-desc">' . esc_html( sprintf( __( '%s, highest first', 'rbx-data' ), Lang::t( (string) ( $fd['label__en'] ?? $f ) ) ) ) . '</option>';
			}
		}
		if ( $hunt_col ) {
			$controls .= '<option value="hunt_value-desc">' . esc_html__( 'Hunt value, highest first', 'rbx-data' ) . '</option>';
		}
		$controls .= '</select></label>'
			. ( $has_removed ? '<button type="button" class="rbx-chip-btn" aria-pressed="false" data-rbx-removed>' . esc_html__( 'Show removed', 'rbx-data' ) . '</button>' : '' )
			. '<button type="button" class="rbx-link-btn" data-rbx-clear hidden>' . esc_html__( 'Clear filters', 'rbx-data' ) . '</button>'
			/* translators: 1: rows shown, 2: rows in the list, 3: plural item label, e.g. pets */
			. '<p class="rbx-live" role="status" data-rbx-status data-template="' . esc_attr( sprintf( __( 'Showing %1$s of %2$s %3$s', 'rbx-data' ), '{shown}', '{total}', strtolower( Lang::t( $label ) ) ) ) . '"></p></div>';

		$legend = $one_conf ? '<p class="rbx-legend">' . esc_html__( 'Confidence for every row:', 'rbx-data' ) . ' ' . reset( $conf ) . '</p>' : '';
		$table  = $legend . '<div class="rbx-table-wrap"><table class="rbx-table rbx-table--list"><caption>' . esc_html( Lang::t( $label ) ) . '</caption><thead><tr>' . $head . '</tr></thead><tbody>' . $body . '</tbody></table></div>';
		$empty = '<p class="rbx-empty" hidden data-rbx-empty>' . esc_html__( 'No results. Try fewer filters.', 'rbx-data' ) . ' <a href="' . esc_url( home_url( '/report/' ) ) . '">' . esc_html__( 'Report a missing item', 'rbx-data' ) . '</a></p>';
		// UO-55: after a filter or sort, long lists show the first 100 matches and this button.
		if ( count( $recs ) > 100 ) {
			$live = count( array_filter( $recs, static fn( $r ) => 'removed_from_game' !== $r['status'] ) );
			/* translators: {n}: number of matching rows, filled in by list.js */
			$empty .= '<p class="rbx-more" hidden><button type="button" class="button-secondary" data-rbx-more data-total="' . esc_attr( (string) $live ) . '" data-template="' . esc_attr__( 'Show all {n}', 'rbx-data' ) . '"></button></p>';
		}
		if ( '' !== $rest ) {
			/* translators: 1: rows shown, 2: rows in the list */
			$empty .= '<noscript><p class="rbx-note">' . esc_html( sprintf( __( 'Showing the first %1$s of %2$s. Turn on JavaScript to see the full list, or use the search at the top of the site.', 'rbx-data' ), number_format_i18n( self::LIST_ROWS ), number_format_i18n( count( $recs ) ) ) ) . '</p></noscript>';
		}
		self::enqueue_list_js();
		$top = '<a class="rbx-backtop" href="#top" hidden data-rbx-backtop>' . esc_html__( 'Back to top', 'rbx-data' ) . '</a>';
		$note = $dash ? '<p class="rbx-note">' . esc_html__( 'A dash means the community wiki does not list that value yet.', 'rbx-data' ) . '</p>' : '';
		return '<div class="rbx-list" data-rbx-list data-entity="' . esc_attr( strtolower( $entity ) ) . '">' . $controls . $table . $empty . $top . '</div>' . $note . self::sources_line( $game, $recs );
	}

	/**
	 * Writes the deferred rows of a long list to uploads/rbx-rows/ (named by content hash, so a
	 * cached page always points at rows that match it) and returns the file's URL, or '' on failure.
	 * Files of the same list older than 14 days are removed.
	 */
	private static function rest_file( Game $game, string $entity, string $rows ): string {
		$u = wp_upload_dir( null, false );
		if ( ! empty( $u['error'] ) ) {
			return '';
		}
		$dir    = trailingslashit( (string) $u['basedir'] ) . 'rbx-rows';
		$prefix = sanitize_key( $game->key() . '-' . strtolower( $entity ) . '-' . ( Lang::is_id() ? 'id' : 'en' ) ) . '-';
		$name   = $prefix . substr( md5( $rows ), 0, 12 ) . '.html';
		$path   = $dir . '/' . $name;
		if ( ! is_file( $path ) ) {
			if ( ! wp_mkdir_p( $dir ) ) {
				return '';
			}
			$tmp = $path . '.' . wp_generate_password( 6, false ) . '.tmp';
			// phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_file_put_contents
			if ( false === file_put_contents( $tmp, $rows ) || ! rename( $tmp, $path ) ) {
				wp_delete_file( $tmp );
				return '';
			}
			foreach ( (array) glob( $dir . '/' . $prefix . '*.html' ) as $old ) {
				if ( is_string( $old ) && $old !== $path && filemtime( $old ) < time() - 14 * DAY_IN_SECONDS ) {
					wp_delete_file( $old );
				}
			}
		}
		return trailingslashit( (string) $u['baseurl'] ) . 'rbx-rows/' . $name;
	}

	/**
	 * Links to the items of a list that have a full page in search (UO-25), above the table, so
	 * the pages that can rank get links from the list page that is about them.
	 */
	public static function full_guides( Game $game, string $entity ): string {
		$links = array();
		foreach ( self::ds( $game )->all( $entity, array( 'live', 'limited' ) ) as $r ) {
			$pid = (int) ( $r['post_id'] ?? 0 );
			if ( $pid && 'publish' === get_post_status( $pid ) && PageState::INDEX === get_post_meta( $pid, '_rbx_page_state', true ) ) {
				$links[ (string) $r['name'] ] = '<a href="' . esc_url( (string) get_permalink( $pid ) ) . '">' . esc_html( (string) $r['name'] ) . '</a>';
			}
		}
		if ( ! $links ) {
			return '';
		}
		ksort( $links, SORT_NATURAL | SORT_FLAG_CASE );
		/* translators: %s: plural entity label, e.g. pets */
		$label = sprintf( __( 'Full guides to %s', 'rbx-data' ), strtolower( Lang::t( $game->entity_label( $entity, true ) ) ) );
		return '<nav class="rbx-full-guides" aria-label="' . esc_attr( $label ) . '"><p><strong>' . esc_html( $label ) . ':</strong> ' . implode( ' <span aria-hidden="true">·</span> ', $links ) . '</p></nav>';
	}

	/**
	 * One "Sources" line under a list table (UO-24): the wiki pages its rows come from, linked.
	 *
	 * @param array<string, array<string, mixed>> $recs Records in the table.
	 */
	private static function sources_line( Game $game, array $recs ): string {
		$urls = array();
		foreach ( $recs as $r ) {
			$u = (string) ( $r['data']['source_url'] ?? '' );
			if ( str_starts_with( $u, 'https://' ) ) {
				$urls[ $u ] = ( $urls[ $u ] ?? 0 ) + 1;
			}
		}
		if ( ! $urls ) {
			return '';
		}
		if ( count( $urls ) > 5 && '' !== $game->wiki_url() ) {
			// One wiki page per row: link the wiki itself; each item page links its own source.
			return '<p class="rbx-sources">' . esc_html__( 'Sources:', 'rbx-data' ) . ' ' . sprintf(
				/* translators: %s: linked wiki name */
				esc_html__( 'each item\'s page on the %s', 'rbx-data' ),
				'<a href="' . esc_url( $game->wiki_url() ) . '" rel="noopener">' . esc_html( $game->wiki_name() ) . '</a>'
			) . '</p>';
		}
		arsort( $urls );
		$links = array();
		foreach ( array_slice( array_keys( $urls ), 0, 5 ) as $u ) {
			$page    = str_replace( '_', ' ', rawurldecode( basename( (string) wp_parse_url( $u, PHP_URL_PATH ) ) ) );
			$host    = (string) wp_parse_url( $u, PHP_URL_HOST );
			$links[] = '<a href="' . esc_url( $u ) . '" rel="noopener">' . esc_html( ( str_ends_with( $host, 'fandom.com' ) && '' !== $game->wiki_name() ? $game->wiki_name() : $host ) . ': ' . $page ) . '</a>';
		}
		$more = '';
		return '<p class="rbx-sources">' . esc_html__( 'Sources:', 'rbx-data' ) . ' ' . implode( ', ', $links ) . $more . '</p>';
	}

	/** Record-level confidence chip. */
	private static function confidence( array $r ): string {
		$st = array(
			'state'             => null === ( $r['data']['source_type'] ?? null ) ? 'unknown' : ( 'community' === $r['data']['source_type'] ? 'community' : 'verified' ),
			'mechanic_ok'       => true,
			'source_type'       => null, // One "Sources" line per table instead (UO-24, GR-26), see sources_line().
			'source_url'        => null,
			'evidence_media_id' => null,
		);
		$st['label'] = Dataset::state_label( $st['state'] );
		return Ui::chip( $st );
	}

	/** Copy button for a code, named after it for screen readers (UO-46). */
	private static function copy_button( string $code ): string {
		/* translators: %s: game code */
		$label = sprintf( __( 'Copy code %s', 'rbx-data' ), $code );
		/* translators: %s: game code */
		$done = sprintf( __( 'Copied %s', 'rbx-data' ), $code );
		return '<button type="button" class="rbx-copy" data-copy="' . esc_attr( $code ) . '" data-copied="' . esc_attr( $done ) . '" aria-label="' . esc_attr( $label ) . '" hidden>' . esc_html__( 'Copy', 'rbx-data' ) . '</button>';
	}

	public static function enqueue_list_js(): void {
		wp_enqueue_script_module( 'rbx-data-list', RBX_DATA_URL . 'assets/front/list.js', array(), Ui::asset_ver( 'assets/front/list.js' ) );
	}

	/** Mechanic text by token (CONT-24 item 2, ED-11). */
	private static function mechanic_text( Game $game, string $key ): string {
		$ds = self::ds( $game );
		$m  = $ds->mechanic( $key );
		if ( null === $m ) {
			return '';
		}
		$txt = Lang::t( (string) ( $m['data']['definition__en'] ?? $m['data']['description__en'] ?? '' ) ); // GR-18.
		$out = '' !== $txt ? wpautop( Ui::text( $txt ) ) : '';
		if ( 'confirmed' !== ( $m['data']['status'] ?? '' ) ) {
			$out .= '<p class="rbx-note">' . self::mechanic_chip( $m ) . ' ' . ( self::mechanic_tested( $m ) || 'partially_confirmed' !== ( $m['data']['status'] ?? '' )
				? esc_html__( 'This is not confirmed yet. We will update it once we test it in the game.', 'rbx-data' )
				: esc_html__( 'The community wiki gives this rule. We have not tested it in the game ourselves.', 'rbx-data' ) ) . '</p>';
		}
		self::show( array( (string) $m['id'] ) );
		return $out;
	}

	/** A mechanic has an in-game test when it has a screenshot of a reading (GR-03). */
	private static function mechanic_tested( array $m ): bool {
		return 'in_game' === ( $m['data']['source_type'] ?? '' ) && ! empty( $m['data']['evidence_media_id'] );
	}

	/**
	 * Badge for a mechanic that is not fully confirmed (UO-07). "Partly tested" only with an
	 * in-game reading behind it (GR-03); a rule taken from the wiki says so.
	 */
	private static function mechanic_chip( array $m ): string {
		if ( 'partially_confirmed' !== ( $m['data']['status'] ?? '' ) ) {
			return '<span class="rbx-chip rbx-chip--warning">' . esc_html__( 'Not tested in game yet', 'rbx-data' ) . '</span>';
		}
		return '<span class="rbx-chip rbx-chip--warning">' . esc_html( self::mechanic_tested( $m ) ? __( 'Partly tested in game', 'rbx-data' ) : __( 'Wiki rule, not tested by us', 'rbx-data' ) ) . '</span>';
	}

	/** Mutation table with an id anchor per row (CONT-24, REV C-39). */
	private static function mutations( Game $game ): string {
		if ( null === $game->entity( 'MUT' ) ) {
			return '';
		}
		$ds   = self::ds( $game );
		$recs = $ds->all( 'MUT', array( 'live', 'limited', 'removed_from_game' ) );
		if ( ! $recs ) {
			return '<p class="rbx-empty">' . esc_html__( 'No mutations are listed yet. We add them only after checking them in the game.', 'rbx-data' ) . '</p>';
		}
		self::show( array_keys( $recs ) );
		// "Added in" column only for games that track it (GR-05).
		$added = null !== $game->field( 'MUT', 'added_in' );
		// GR-26: when every row has the same confidence and date, one line above the table says so
		// instead of a chip and a wiki link on every row (196 chips on the GAG mutations page).
		$conf = array();
		$asof = array();
		foreach ( $recs as $id => $r ) {
			$st          = $ds->field_state( $r, 'income_mult' );
			$conf[ $id ] = Ui::chip( array( 'source_type' => null, 'source_url' => null ) + $st );
			$asof[ $id ] = (string) ( $r['data']['last_verified'] ?? '' );
		}
		$one  = 1 === count( array_unique( $conf ) ) && 1 === count( array_unique( $asof ) );
		$dash = false;
		$rows = '';
		foreach ( $recs as $id => $r ) {
			// CR-14: /id/ pages translate the texts and the update names through content/i18n/id.json.
			$how   = empty( $r['data']['obtain_method_text__en'] ) ? Ui::dash() : Ui::text( Lang::t( (string) $r['data']['obtain_method_text__en'] ) );
			$mult  = Ui::cell( $ds, $r, 'income_mult' );
			$dash  = $dash || empty( $r['data']['obtain_method_text__en'] ) || str_contains( $mult, '—' );
			$rows .= '<tr id="' . esc_attr( (string) $r['slug'] ) . '"><th scope="row">' . Ui::link( $r ) . '</th>'
				. '<td data-label="' . esc_attr( Lang::t( $game->label( 'MUT', 'income_mult' ) ) ) . '">' . $mult . '</td>'
				. '<td data-label="' . esc_attr( Lang::t( $game->label( 'MUT', 'obtain_method_text__en' ) ) ) . '">' . $how . '</td>'
				. ( $added ? '<td data-label="' . esc_attr( Lang::t( $game->label( 'MUT', 'added_in' ) ) ) . '">' . ( empty( $r['data']['added_in'] ) ? Ui::dash() : esc_html( Lang::t( (string) $r['data']['added_in'] ) ) ) . '</td>' : '' )
				. ( $one ? '' : '<td data-label="' . esc_attr__( 'Confidence', 'rbx-data' ) . '">' . $conf[ $id ] . '</td><td data-label="' . esc_attr__( 'Data as of', 'rbx-data' ) . '">' . Ui::date( $asof[ $id ] ) . '</td>' ) . '</tr>';
		}
		$legend = $one ? '<p class="rbx-legend">' . esc_html__( 'Confidence for every row:', 'rbx-data' ) . ' ' . reset( $conf ) . ( '' !== reset( $asof ) ? ' <span class="rbx-lv">' . esc_html__( 'Wiki data as of', 'rbx-data' ) . ' ' . Ui::date( reset( $asof ) ) . '</span>' : '' ) . '</p>' : '';
		$note   = $dash ? '<p class="rbx-note">' . esc_html__( 'A dash means the community wiki does not list that value yet.', 'rbx-data' ) . '</p>' : '';
		return $legend . '<div class="rbx-table-wrap"><table class="rbx-table rbx-table--list"><caption>' . esc_html( $game->entity_label( 'MUT', true ) ) . '</caption><thead><tr><th scope="col">' . esc_html__( 'Mutation', 'rbx-data' ) . '</th><th scope="col">' . esc_html( Lang::t( $game->label( 'MUT', 'income_mult' ) ) ) . '</th><th scope="col">' . esc_html( Lang::t( $game->label( 'MUT', 'obtain_method_text__en' ) ) ) . '</th>' . ( $added ? '<th scope="col">' . esc_html( Lang::t( $game->label( 'MUT', 'added_in' ) ) ) . '</th>' : '' ) . ( $one ? '' : '<th scope="col">' . esc_html__( 'Confidence', 'rbx-data' ) . '</th><th scope="col">' . esc_html__( 'Data as of', 'rbx-data' ) . '</th>' ) . '</tr></thead><tbody>' . $rows . '</tbody></table></div>' . $note . self::sources_line( $game, $recs );
	}

	private static function sizes( Game $game ): string {
		if ( null === $game->entity( 'SIZ' ) ) {
			return '';
		}
		$ds   = self::ds( $game );
		$recs = $ds->all( 'SIZ', array( 'live', 'limited' ) );
		if ( ! $recs ) {
			return '<p class="rbx-empty">' . esc_html__( 'No sizes are listed yet.', 'rbx-data' ) . '</p>';
		}
		self::show( array_keys( $recs ) );
		$rows = '';
		foreach ( $recs as $r ) {
			$rows .= '<tr id="size-' . esc_attr( (string) ( $r['slug'] ?? sanitize_title( (string) $r['name'] ) ) ) . '"><th scope="row">' . esc_html( (string) $r['name'] ) . '</th><td data-label="' . esc_attr( $game->label( 'SIZ', 'income_mult' ) ) . '">' . Ui::value( $ds, $r, 'income_mult', false ) . '</td><td data-label="' . esc_attr__( 'Confidence', 'rbx-data' ) . '">' . Ui::chip( $ds->field_state( $r, 'income_mult' ), $ds ) . '</td></tr>';
		}
		return '<div class="rbx-table-wrap"><table class="rbx-table"><caption>' . esc_html( $game->entity_label( 'SIZ', true ) ) . '</caption><thead><tr><th scope="col">' . esc_html__( 'Size', 'rbx-data' ) . '</th><th scope="col">' . esc_html( $game->label( 'SIZ', 'income_mult' ) ) . '</th><th scope="col">' . esc_html__( 'Confidence', 'rbx-data' ) . '</th></tr></thead><tbody>' . $rows . '</tbody></table></div>';
	}

	/** Codes page body (CONT-25, POL-51, UX-09). */
	private static function codes( Game $game ): string {
		$ds      = self::ds( $game );
		$codes   = $game->entity( 'COD' ) ? $ds->all( 'COD', null ) : array();
		$active  = array_filter( $codes, static fn( $c ) => 'active' === ( $c['data']['code_status'] ?? '' ) && 'live' === $c['status'] );
		$expired = array_filter( $codes, static fn( $c ) => 'expired' === ( $c['data']['code_status'] ?? '' ) && in_array( $c['status'], array( 'live', 'removed_from_game' ), true ) );
		$reported = array_filter( $codes, static fn( $c ) => 'unverified' === ( $c['data']['code_status'] ?? '' ) && 'live' === $c['status'] );
		$last     = CheckLog::last_checked( $game );
		$checked  = self::codes_checked_line( $ds, $last );
		// Say "community wiki" only when every reported code comes from it (GR-07).
		$wiki = ! array_filter( $reported, static fn( $c ) => ! str_contains( (string) ( $c['data']['source_url'] ?? '' ), 'fandom.com' ) );
		self::show( array_keys( $active + $expired + $reported ) );
		$out = '<div class="rbx-codes-status" role="region" aria-label="' . esc_attr__( 'Code status', 'rbx-data' ) . '">';
		if ( ! $active && $reported ) {
			$out .= '<p class="rbx-codes-status__head"><strong>' . esc_html__( 'No codes tested by us yet', 'rbx-data' ) . '</strong></p><p>' . esc_html(
				$wiki
					/* translators: %s: number */
					? sprintf( _n( '%s code is reported as working on the community wiki. We have not redeemed it ourselves, so it may not work.', '%s codes are reported as working on the community wiki. We have not redeemed them ourselves, so some may not work.', count( $reported ), 'rbx-data' ), number_format_i18n( count( $reported ) ) )
					/* translators: %s: number */
					: sprintf( _n( '%s code is reported as working by community code lists. We have not redeemed it ourselves, so it may not work.', '%s codes are reported as working by community code lists. We have not redeemed them ourselves, so some may not work.', count( $reported ), 'rbx-data' ), number_format_i18n( count( $reported ) ) )
			) . '</p>';
		} elseif ( ! $active ) {
			/* translators: %s: game name */
			$out .= '<p class="rbx-codes-status__head"><strong>' . esc_html__( 'No confirmed codes right now', 'rbx-data' ) . '</strong></p><p>' . sprintf( esc_html__( 'We have not confirmed any working %s codes.', 'rbx-data' ), esc_html( $game->name() ) ) . '</p>';
		} else {
			$out .= '<p class="rbx-codes-status__head"><strong>' . esc_html( sprintf( /* translators: %s: number */ _n( 'Working codes: %s', 'Working codes: %s', count( $active ), 'rbx-data' ), number_format_i18n( count( $active ) ) ) ) . '</strong>' . ( '' !== $last ? ' ' . esc_html__( 'We tested them on', 'rbx-data' ) . ' ' . Ui::date( $last ) . '.' : '' ) . '</p>';
		}
		if ( $reported && ! empty( $game->raw()['code_votes'] ) ) {
			$ok = 0;
			foreach ( $reported as $c ) {
				$t   = \RBX\Data\Reports\Votes::code_counts( $game->key(), (string) $c['id'] );
				$ok += 'verified' === \RBX\Data\Reports\Votes::code_label( $t['y'], $t['n'] ) ? 1 : 0;
			}
			$out .= '<p>' . esc_html(
				$ok
					/* translators: 1: number of codes, 2: hours */
					? sprintf( _n( '%1$s of them is verified by players in the last %2$s hours.', '%1$s of them are verified by players in the last %2$s hours.', $ok, 'rbx-data' ), number_format_i18n( $ok ), number_format_i18n( \RBX\Data\Reports\Votes::CODE_WINDOW / 3600 ) )
					: __( 'No code is verified by players yet. Tried one? Answer below the code.', 'rbx-data' )
			) . '</p>';
		}
		$out .= $checked . '</div>';
		if ( $active ) {
			$rows = '';
			foreach ( $active as $c ) {
				$d     = $c['data'];
				$t     = (string) ( $d['last_tested_at'] ?? '' );
				$fresh = '' !== $t && strtotime( $t . ' UTC' ) >= time() - 72 * HOUR_IN_SECONDS;
				$state = $fresh
					? esc_html__( 'Last tested', 'rbx-data' ) . ' ' . Ui::date( $t )
					/* translators: %s: date */
					: '<span class="rbx-chip rbx-chip--warning">' . sprintf( esc_html__( 'Not re-checked since %s', 'rbx-data' ), Ui::date( '' !== $t ? $t : (string) ( $d['first_seen'] ?? '' ) ) ) . '</span>';
				$rows .= '<tr><th scope="row"><code class="rbx-code">' . esc_html( (string) $d['code'] ) . '</code> ' . self::copy_button( (string) $d['code'] ) . '</th><td data-label="' . esc_attr__( 'Reward', 'rbx-data' ) . '">' . Ui::text( (string) ( $d['reward_text__en'] ?? '' ) ) . '</td><td data-label="' . esc_attr__( 'First seen', 'rbx-data' ) . '">' . Ui::date( (string) ( $d['first_seen'] ?? '' ) ) . '</td><td data-label="' . esc_attr__( 'Tested', 'rbx-data' ) . '">' . $state . ( ! empty( $d['tested_by'] ) ? ' ' . esc_html__( 'by', 'rbx-data' ) . ' ' . esc_html( (string) $d['tested_by'] ) : '' ) . '</td><td data-label="' . esc_attr__( 'Source', 'rbx-data' ) . '">' . Ui::source_link( $d['source_type'] ?? null, $d['source_url'] ?? null, null ) . '</td></tr>';
			}
			$out .= Ui::h2( __( 'Active codes', 'rbx-data' ), 'active-codes' ) . '<div class="rbx-table-wrap"><table class="rbx-table rbx-table--list"><thead><tr><th scope="col">' . esc_html__( 'Code', 'rbx-data' ) . '</th><th scope="col">' . esc_html__( 'Reward', 'rbx-data' ) . '</th><th scope="col">' . esc_html__( 'First seen', 'rbx-data' ) . '</th><th scope="col">' . esc_html__( 'Tested', 'rbx-data' ) . '</th><th scope="col">' . esc_html__( 'Source', 'rbx-data' ) . '</th></tr></thead><tbody>' . $rows . '</tbody></table></div><p class="rbx-live" role="status" data-rbx-copy-status></p>';
			wp_enqueue_script_module( 'rbx-data-copy', RBX_DATA_URL . 'assets/front/copy.js', array(), Ui::asset_ver( 'assets/front/copy.js' ) );
		}
		if ( $reported ) {
			$rows  = '';
			$votes = ! empty( $game->raw()['code_votes'] );
			foreach ( $reported as $c ) {
				$d     = $c['data'];
				$rows .= '<tr><th scope="row"><code class="rbx-code">' . esc_html( (string) $d['code'] ) . '</code> ' . self::copy_button( (string) $d['code'] ) . '</th><td data-label="' . esc_attr__( 'Reward', 'rbx-data' ) . '">' . Ui::text( (string) ( $d['reward_text__en'] ?? '' ) ) . '</td><td data-label="' . esc_attr__( 'Status', 'rbx-data' ) . '">' . ( $votes ? self::code_players( $game, $c ) : '<span class="rbx-chip rbx-chip--warning">' . esc_html__( 'Not tested by us', 'rbx-data' ) . '</span>' ) . '</td><td data-label="' . esc_attr__( 'Source', 'rbx-data' ) . '">' . Ui::source_link( $d['source_type'] ?? null, $d['source_url'] ?? null, null ) . '</td></tr>';
			}
			$out .= Ui::h2( __( 'Reported codes', 'rbx-data' ), 'reported-codes' )
				. ( $votes ? '<p>' . esc_html( sprintf( /* translators: 1: hours, 2: number of answers */ __( 'Tried a code? Tell other players if it worked. We count only answers from the last %1$s hours, because codes expire. A code shows "Verified by players" after %2$s players say it worked and few say it did not. We have not redeemed these codes ourselves.', 'rbx-data' ), number_format_i18n( \RBX\Data\Reports\Votes::CODE_WINDOW / 3600 ), number_format_i18n( \RBX\Data\Reports\Votes::CODE_MIN ) ) ) . '</p>' : '' )
				. '<div class="rbx-table-wrap"><table class="rbx-table rbx-table--list"><thead><tr><th scope="col">' . esc_html__( 'Code', 'rbx-data' ) . '</th><th scope="col">' . esc_html__( 'Reward', 'rbx-data' ) . '</th><th scope="col">' . esc_html__( 'Status', 'rbx-data' ) . '</th><th scope="col">' . esc_html__( 'Source', 'rbx-data' ) . '</th></tr></thead><tbody>' . $rows . '</tbody></table></div><p class="rbx-live" role="status" data-rbx-copy-status></p>';
			wp_enqueue_script_module( 'rbx-data-copy', RBX_DATA_URL . 'assets/front/copy.js', array(), Ui::asset_ver( 'assets/front/copy.js' ) );
		}
		if ( $expired ) {
			$li = '';
			foreach ( $expired as $c ) {
				$li .= '<li><code>' . esc_html( (string) $c['data']['code'] ) . '</code>' . ( ! empty( $c['data']['expires_at'] ) ? ', ' . esc_html__( 'expired', 'rbx-data' ) . ' ' . Ui::date( (string) $c['data']['expires_at'] ) : '' ) . '</li>';
			}
			$out .= '<details class="rbx-expired"><summary>' . esc_html__( 'Expired codes', 'rbx-data' ) . '</summary><ul>' . $li . '</ul></details>';
		}
		$redeem = (string) ( $ds->meta( 'redeem_ui_exists' ) ?? 'unknown' );
		/* translators: %s: game name */
		$out .= Ui::h2( sprintf( __( 'Does %s have a code redeem button?', 'rbx-data' ), $game->name() ), 'redeem-button' );
		$out .= '<p>' . ( 'yes' === $redeem
			? esc_html__( 'Yes. The game has a place to type codes.', 'rbx-data' )
			: ( 'no' === $redeem ? esc_html__( 'Community reports and the game page show no code box right now.', 'rbx-data' ) : esc_html__( 'We have not confirmed this yet.', 'rbx-data' ) ) ) . '</p>';
		$channels = (array) ( $ds->meta( 'official_channels' ) ?? array() );
		$out     .= Ui::h2( __( 'How we check for codes', 'rbx-data' ), 'how-we-check' ) . '<p>' . esc_html__( 'We look at the channels below and the community wiki for new codes. We mark a code as working only after we redeem it in the game or the developer posts it. Codes that other players report, but we have not tested, are listed separately as reported codes.', 'rbx-data' ) . '</p>';
		if ( $channels ) {
			$out .= '<ul>';
			foreach ( $channels as $u ) {
				$path = (string) wp_parse_url( (string) $u, PHP_URL_PATH );
				$name = str_contains( $path, '/games/' ) ? __( 'Game page on Roblox', 'rbx-data' ) : ( str_contains( $path, '/communities/' ) || str_contains( $path, '/groups/' ) ? __( 'Developer group on Roblox', 'rbx-data' ) : (string) wp_parse_url( (string) $u, PHP_URL_HOST ) );
				$out .= '<li><a href="' . esc_url( (string) $u ) . '" rel="noopener nofollow">' . esc_html( $name ) . '</a></li>';
			}
			$out .= '</ul>';
		}
		$out .= '<aside class="rbx-scam" role="note"><h2 id="fake-code-scams">' . esc_html__( 'Stay safe: fake code scams', 'rbx-data' ) . '</h2><p>' . esc_html__( 'No code, website, or video can give free Robux. Never enter your password or run scripts from “code” sites.', 'rbx-data' ) . '</p><ul><li>' . esc_html__( 'Codes are only typed inside the game.', 'rbx-data' ) . '</li><li>' . esc_html__( 'Never share your password with anyone.', 'rbx-data' ) . '</li><li>' . esc_html__( 'Do not download anything to get codes or pets.', 'rbx-data' ) . '</li></ul></aside>';
		return $out;
	}

	/**
	 * Status cell of a reported code with player answers (game config `code_votes`): the players'
	 * verdict and counts from the last CODE_WINDOW hours, and "Did it work for you? Yes / No".
	 * Never says "tested by us": these are other players' answers.
	 *
	 * @param array<string, mixed> $c Code record.
	 */
	private static function code_players( Game $game, array $c ): string {
		$id = (string) $c['id'];
		\RBX\Data\Cache\Purge::tag_record( strtolower( $id ) );
		$t     = \RBX\Data\Reports\Votes::code_counts( $game->key(), $id );
		$label = \RBX\Data\Reports\Votes::code_label( $t['y'], $t['n'] );
		$hours = number_format_i18n( \RBX\Data\Reports\Votes::CODE_WINDOW / 3600 );
		if ( 'verified' === $label ) {
			$chip = '<span class="rbx-chip rbx-chip--success">' . esc_html__( 'Verified by players', 'rbx-data' ) . '</span>';
		} elseif ( 'not_working' === $label ) {
			$chip = '<span class="rbx-chip rbx-chip--danger">' . esc_html__( 'Players say it does not work', 'rbx-data' ) . '</span>';
		} else {
			$chip = '<span class="rbx-chip rbx-chip--warning">' . esc_html__( 'Not verified yet', 'rbx-data' ) . '</span>';
		}
		$total = $t['y'] + $t['n'];
		$line  = $total >= \RBX\Data\Reports\Votes::CODE_SHOW
			/* translators: 1: players it worked for, 2: players who answered, 3: hours */
			? sprintf( __( 'Worked for %1$s of %2$s players in the last %3$s hours.', 'rbx-data' ), number_format_i18n( $t['y'] ), number_format_i18n( $total ), $hours )
			/* translators: %s: hours */
			: sprintf( __( 'Too few answers in the last %s hours.', 'rbx-data' ), $hours );
		return $chip . '<span class="rbx-meta">' . esc_html( $line ) . '</span>' . Ui::vote_box( $game, $c, array(), __( 'Did this code work for you?', 'rbx-data' ) );
	}

	/**
	 * "Last checked: 24 Oct 2026, 19:00 UTC" (GR-22): the newer of the codes check log (manual
	 * checks and the daily auto check of the official game page, UO2-07) and `_meta.codes_checked_at`.
	 */
	private static function codes_checked_line( Dataset $ds, string $log_date ): string {
		unset( $log_date );
		$log = CheckLog::last_checked_at( $ds->game() );
		$at  = (string) ( $ds->meta( 'codes_checked_at' ) ?? '' );
		$t   = max( '' !== $log ? (int) strtotime( $log . ' UTC' ) : 0, '' !== $at ? (int) strtotime( $at . ' UTC' ) : 0 );
		if ( ! $t ) {
			return '';
		}
		return '<p class="rbx-meta">' . esc_html__( 'Last checked:', 'rbx-data' ) . ' <time datetime="' . esc_attr( gmdate( 'c', $t ) ) . '">' . esc_html( wp_date( 'j M Y, H:i', $t, new \DateTimeZone( 'UTC' ) ) ) . ' UTC</time></p>';
	}

	/** Updates hub list, newest first (CONT-26). */
	private static function updates( Game $game ): string {
		$ds   = self::ds( $game );
		$upds = $ds->all( 'UPD', array( 'live', 'limited' ) );
		uasort( $upds, static fn( $a, $b ) => strcmp( (string) ( $b['data']['release_date'] ?? '' ), (string) ( $a['data']['release_date'] ?? '' ) ) ?: strcmp( (string) $b['id'], (string) $a['id'] ) );
		$pub     = Ui::last_publish( $game );
		/* translators: %s: date and time in UTC */
		$out     = '' !== $pub ? '<p class="rbx-live-now"><strong>' . esc_html__( 'Live now:', 'rbx-data' ) . '</strong> ' . sprintf( esc_html__( 'Roblox shows the newest version of the game was published on %s.', 'rbx-data' ), $pub ) . '</p>' : '';
		$first   = reset( $upds );
		if ( $first ) {
			/* translators: 1: update name, 2: date */
			// GR-21: the page intro already gives the cadence, so it is not repeated here.
			$out .= '<p class="rbx-summary">' . sprintf( esc_html__( 'The latest update is %1$s, released on %2$s.', 'rbx-data' ), Ui::link( $first ), Ui::date( (string) ( $first['data']['release_date'] ?? '' ) ) ) . '</p>';
		} else {
			$out .= '<p class="rbx-empty">' . esc_html__( 'No updates are listed yet.', 'rbx-data' ) . '</p>';
			return $out;
		}
		self::show( array_keys( $upds ) );
		$out .= '<ol class="rbx-updates" reversed>';
		foreach ( $upds as $u ) {
			$guide = trim( (string) ( $u['data']['guide_path'] ?? '' ) );
			$out  .= '<li class="rbx-update-card"><h3>' . Ui::link( $u, '', false ) . '</h3><p class="rbx-meta">' . Ui::date( (string) ( $u['data']['release_date'] ?? '' ) ) . ( '' !== $guide ? ' · <a href="' . esc_url( home_url( $guide ) ) . '">' . esc_html__( 'Event guide', 'rbx-data' ) . '</a>' : '' ) . '</p>' . ( ! empty( $u['data']['summary__en'] ) ? '<p>' . esc_html( wp_trim_words( wp_strip_all_tags( (string) $u['data']['summary__en'] ), 40 ) ) . '</p>' : '' ) . '</li>';
		}
		return $out . '</ol>';
	}

	/**
	 * Update history (our own table, not on the wiki): every update in release order with what it
	 * added to our lists, its strongest new pet and how that pet compares with the best base income
	 * in the game before it ("power creep"), and the days since the update before. Built from the
	 * records' `added_in_update` links, so it follows every import. Records with no update link are
	 * counted as the game as it was before the first listed update.
	 */
	private static function update_history( Game $game ): string {
		$ds   = self::ds( $game );
		$upds = $ds->all( 'UPD', array( 'live', 'limited' ) );
		$upds = array_filter( $upds, static fn( $u ) => '' !== (string) ( $u['data']['release_date'] ?? '' ) );
		if ( count( $upds ) < 2 ) {
			return '';
		}
		uasort( $upds, static fn( $a, $b ) => strcmp( (string) $a['data']['release_date'], (string) $b['data']['release_date'] ) ?: strcmp( (string) $a['id'], (string) $b['id'] ) );
		$has_income = null !== $game->field( 'PET', 'base_income_per_s' );
		$added      = array();
		$best_pet   = array();
		$base_top   = 0.0;
		$base_pets  = 0;
		foreach ( array( 'PET', 'EGG', 'BIO', 'MUT' ) as $ent ) {
			if ( null === $game->entity( $ent ) ) {
				continue;
			}
			foreach ( $ds->all( $ent, array( 'live', 'limited', 'removed_from_game' ) ) as $rid => $r ) {
				$u = (string) ( $r['data']['added_in_update'] ?? '' );
				$v = null;
				if ( 'PET' === $ent && $has_income ) {
					$st = $ds->field_state( $r, 'base_income_per_s' );
					$v  = is_numeric( $st['value'] ) && 'disputed' !== $st['state'] ? (float) $st['value'] : null;
				}
				if ( '' === $u || ! isset( $upds[ $u ] ) ) {
					// Base game: an unlinked pet whose egg spawns in a biome no update added. Other
					// unlinked pets (no zone egg) have no known date and stay out of the history.
					$z = 'PET' === $ent ? Insights::zone_of( $ds, (string) $rid ) : null;
					if ( null !== $z && 'biome_spawn' === ( $z[1]['data']['obtain_method'] ?? '' ) && '' === (string) ( $z[0]['data']['added_in_update'] ?? '' ) ) {
						++$base_pets;
						$base_top = max( $base_top, (float) $v );
					}
					continue;
				}
				$added[ $u ][ $ent ] = ( $added[ $u ][ $ent ] ?? 0 ) + 1;
				if ( null !== $v && ( ! isset( $best_pet[ $u ] ) || $v > $best_pet[ $u ][1] ) ) {
					$best_pet[ $u ] = array( $r, $v );
				}
			}
		}
		self::show( array_keys( $upds ) );
		$rows  = '';
		$prev  = null;
		$top   = $base_top;
		$gaps  = array();
		$first = null;
		$jumps = 0;
		$total = 0;
		$max_v = 0.0;
		foreach ( $best_pet as $bp ) {
			$max_v = max( $max_v, $bp[1] );
		}
		foreach ( $upds as $uid => $u ) {
			$date = (string) $u['data']['release_date'];
			$t    = (int) strtotime( $date . ' 12:00:00 UTC' );
			$gap  = null === $prev ? null : (int) round( ( $t - $prev ) / DAY_IN_SECONDS );
			if ( null !== $gap ) {
				$gaps[] = $gap;
			}
			$prev  = $t;
			$first = $first ?? $date;
			$n     = $added[ $uid ] ?? array();
			$total += (int) ( $n['PET'] ?? 0 );
			$parts = array();
			foreach ( array( 'BIO', 'EGG', 'MUT' ) as $ent ) {
				if ( ! empty( $n[ $ent ] ) ) {
					$parts[] = number_format_i18n( (int) $n[ $ent ] ) . ' ' . strtolower( $game->entity_label( $ent, $n[ $ent ] > 1 ) );
				}
			}
			$best = Ui::dash();
			$vs   = Ui::dash();
			if ( isset( $best_pet[ $uid ] ) ) {
				[ $br, $bv ] = $best_pet[ $uid ];
				$w           = $max_v > 1 && $bv > 1 ? max( 4, (int) round( 100 * log10( $bv ) / log10( $max_v ) ) ) : 4;
				$best        = Ui::link( $br ) . ' <span class="rbx-num-cell">' . Ui::number( $ds, $bv, 'abbr' ) . '</span><span class="rbx-hist-bar" style="--w:' . $w . '%" aria-hidden="true"></span>';
				if ( $top > 0 ) {
					$r  = $bv / $top;
					$vs = $r > 1 && ! Insights::same( $r )
						/* translators: %s: multiplier such as ×3.5 */
						? sprintf( esc_html__( 'New best: %s the old top', 'rbx-data' ), Insights::times( $ds, $r ) )
						: ( Insights::same( $r ) ? esc_html__( 'Same as the old top', 'rbx-data' ) : sprintf( /* translators: %s: multiplier */ esc_html__( '%s of the top pet', 'rbx-data' ), Insights::times( $ds, $r ) ) );
					if ( $r > 1 && ! Insights::same( $r ) ) {
						++$jumps;
					}
				}
				$top = max( $top, $bv );
			}
			$rows .= '<tr><th scope="row">' . Ui::link( $u, '', false ) . '</th>'
				. '<td data-label="' . esc_attr__( 'Date', 'rbx-data' ) . '">' . Ui::date( $date ) . ( null !== $gap ? '<br><span class="rbx-meta">' . esc_html( sprintf( /* translators: %s: number of days */ _n( '%s day after the last one', '%s days after the last one', $gap, 'rbx-data' ), number_format_i18n( $gap ) ) ) . '</span>' : '' ) . '</td>'
				. '<td data-label="' . esc_attr__( 'New pets', 'rbx-data' ) . '" class="rbx-num-cell">' . esc_html( number_format_i18n( (int) ( $n['PET'] ?? 0 ) ) ) . '</td>'
				. '<td data-label="' . esc_attr__( 'Also added', 'rbx-data' ) . '">' . ( $parts ? esc_html( implode( ', ', $parts ) ) : Ui::dash() ) . '</td>'
				. '<td data-label="' . esc_attr__( 'Strongest new pet', 'rbx-data' ) . '">' . $best . '</td>'
				. '<td data-label="' . esc_attr__( 'Against the best pet before it', 'rbx-data' ) . '">' . $vs . '</td></tr>';
		}
		$lead = sprintf(
			/* translators: 1: number of updates, 2: date, 3: number of pets */
			esc_html__( 'We track %1$s updates since %2$s. Together they added %3$s pets to our lists.', 'rbx-data' ),
			esc_html( number_format_i18n( count( $upds ) ) ),
			Ui::date( (string) $first ),
			esc_html( number_format_i18n( $total ) )
		);
		if ( $gaps ) {
			$lead .= ' ' . sprintf(
				/* translators: %s: number of days */
				esc_html__( 'On average a new update came every %s days.', 'rbx-data' ),
				esc_html( number_format_i18n( array_sum( $gaps ) / count( $gaps ), 1 ) )
			);
		}
		if ( $base_top > 0 && $top > $base_top ) {
			$lead .= ' ' . sprintf(
				/* translators: 1: income, 2: income, 3: ratio, 4: number of updates */
				esc_html__( 'The best base income went from %1$s Cash per second in the original biomes to %2$s now, about %3$s times as much; %4$s of the updates brought a new top pet.', 'rbx-data' ),
				Ui::number( $ds, $base_top, 'abbr' ),
				Ui::number( $ds, $top, 'abbr' ),
				esc_html( Insights::ratio( $top / $base_top ) ),
				esc_html( number_format_i18n( $jumps ) )
			);
		}
		$cap   = __( 'Update history', 'rbx-data' );
		$table = '<div class="rbx-table-wrap"><table class="rbx-table rbx-table--list rbx-hist"><caption>' . esc_html( $cap ) . '</caption><thead><tr><th scope="col">' . esc_html__( 'Update', 'rbx-data' ) . '</th><th scope="col">' . esc_html__( 'Date', 'rbx-data' ) . '</th><th scope="col">' . esc_html__( 'New pets', 'rbx-data' ) . '</th><th scope="col">' . esc_html__( 'Also added', 'rbx-data' ) . '</th><th scope="col">' . esc_html__( 'Strongest new pet', 'rbx-data' ) . '</th><th scope="col">' . esc_html__( 'Against the best pet before it', 'rbx-data' ) . '</th></tr></thead><tbody>' . $rows . '</tbody></table></div>';
		/* translators: %s: number of pets */
		$note = '<p class="rbx-note">' . esc_html( sprintf( __( 'Counts are the items in our lists that name the update they came with. The first comparison starts from the %s pets of the original biomes, which came before Update 1. Pets the wiki gives no date or zone egg for are left out. Incomes are base incomes from the community wiki; the bar is on a log scale, so each step is a multiple.', 'rbx-data' ), number_format_i18n( $base_pets ) ) ) . '</p>';
		return '<p>' . $lead . '</p>' . $table . $note;
	}

	/** Tier list S..D with one-line reasons (CONT-27, UX-12). */
	private static function tier_list( Game $game ): string {
		if ( null === $game->field( 'PET', 'tier_list_rank' ) ) {
			return '';
		}
		$ds    = self::ds( $game );
		$tiers = array();
		foreach ( $ds->all( 'PET', array( 'live', 'limited' ) ) as $id => $r ) {
			$t = Insights::tier( $ds, $r );
			if ( '' !== $t ) {
				$tiers[ $t ][ $id ] = $r;
			}
		}
		if ( ! $tiers ) {
			return '<p class="rbx-empty">' . esc_html__( 'The tier list is not ready yet. We rank pets only after testing them.', 'rbx-data' ) . '</p>';
		}
		$out = '';
		foreach ( array( 'S', 'A', 'B', 'C', 'D' ) as $t ) {
			if ( empty( $tiers[ $t ] ) ) {
				continue;
			}
			// Highest base income first inside each tier, so the order matches "ranked by base income".
			uasort( $tiers[ $t ], static fn( $a, $b ) => ( is_numeric( $b['data']['base_income_per_s'] ?? null ) ? (float) $b['data']['base_income_per_s'] : 0.0 ) <=> ( is_numeric( $a['data']['base_income_per_s'] ?? null ) ? (float) $a['data']['base_income_per_s'] : 0.0 ) ?: $ds->compare_records( $a, $b ) );
			self::show( array_keys( $tiers[ $t ] ) );
			$out .= '<section class="rbx-tier rbx-tier--' . esc_attr( strtolower( $t ) ) . '" aria-labelledby="tier-' . esc_attr( strtolower( $t ) ) . '"><h2 id="tier-' . esc_attr( strtolower( $t ) ) . '"><span class="rbx-tier__badge" aria-hidden="true">' . esc_html( $t ) . '</span> ' . esc_html( sprintf( /* translators: %s: tier letter */ __( '%s tier', 'rbx-data' ), $t ) ) . '</h2><ul class="rbx-tier__list">';
			foreach ( $tiers[ $t ] as $r ) {
				$why  = (string) ( ( Lang::is_id() ? ( $r['data']['tier_rationale__id'] ?? '' ) : '' ) ?: ( $r['data']['tier_rationale__en'] ?? '' ) ); // Indonesian reason on /id/ when written.
				$inc  = $r['data']['base_income_per_s'] ?? null;
				$cur  = $ds->get( (string) ( $r['data']['currency_id'] ?? '' ) );
				/* translators: 1: income such as 3B, 2: currency such as Cash */
				$inc  = is_numeric( $inc ) ? ' <span class="rbx-meta">' . esc_html( sprintf( __( '%1$s %2$s/s', 'rbx-data' ), \RBX\Data\Format\Number::format( 0 + $inc, 'abbr', Lang::num(), is_array( $ds->meta( 'suffix_ladder' ) ) ? $ds->meta( 'suffix_ladder' ) : null ), $cur ? (string) $cur['name'] : '' ) ) . '</span>' : '';
				$out .= '<li>' . Ui::icon( $ds, $r, 48 ) . '<span class="rbx-tier__name">' . Ui::link( $r ) . $inc . '</span>' . ( '' !== $why ? '<span class="rbx-tier__why">' . esc_html( wp_strip_all_tags( $why ) ) . '</span>' : '' ) . '</li>';
			}
			$out .= '</ul></section>';
		}
		return $out . '<p class="rbx-note">' . esc_html__( 'Ranked by base income from the community wiki; your best pet depends on your goal.', 'rbx-data' ) . '</p>';
	}

	/**
	 * Tier list by stage (UO-70): the zones grouped by the Speed they need (stages from the game
	 * config's tier_stages), the best pet of each zone, and a faster pick whose egg hatches in half
	 * the time or less and that still earns at least a twentieth as much. Then the event zones. All from the dataset, so it follows every import.
	 */
	private static function tier_stages( Game $game ): string {
		$stages = (array) ( $game->raw()['tier_stages'] ?? array() );
		if ( ! $stages || null === $game->entity( 'BIO' ) ) {
			return '';
		}
		$ds     = self::ds( $game );
		$hatch  = static fn( array $e ): ?float => is_numeric( $e['data']['hatch_time_s'] ?? null ) && (float) $e['data']['hatch_time_s'] > 0 ? (float) $e['data']['hatch_time_s'] : null;
		$groups = array();
		foreach ( $ds->all( 'BIO', array( 'live' ) ) as $bio ) {
			$speed = $bio['data']['unlock_speed_required'] ?? null;
			if ( ! is_numeric( $speed ) ) {
				continue;
			}
			foreach ( $stages as $i => $st ) {
				if ( ! isset( $st['max_speed'] ) || (float) $speed < (float) $st['max_speed'] ) {
					$groups[ $i ][] = $bio;
					break;
				}
			}
		}
		$out = '';
		foreach ( $stages as $i => $st ) {
			if ( empty( $groups[ $i ] ) ) {
				continue;
			}
			$rows = '';
			$top  = null;
			$none = false;
			foreach ( $groups[ $i ] as $bio ) {
				$pets = Insights::zone_pets( $ds, (string) $bio['id'] );
				if ( ! $pets ) {
					continue;
				}
				$best = reset( $pets );
				$bh   = $hatch( $best['egg'] );
				$fast = null;
				foreach ( array_slice( $pets, 1, null, true ) as $p ) {
					$h = $hatch( $p['egg'] );
					if ( null !== $bh && null !== $h && $h * 2 <= $bh && $p['income'] * 20 >= $best['income'] ) {
						$fast = $p;
						break;
					}
				}
				$top   = null === $top || $best['income'] > $top['income'] ? $best : $top;
				$ids   = array( (string) $best['record']['id'] );
				$cell  = static fn( array $p ) => Ui::link( $p['record'] ) . ' <span class="rbx-meta">' . Ui::number( $ds, $p['income'], 'abbr' ) . ( null !== $hatch( $p['egg'] ) ? ', ' . Ui::raw( $ds, array( 'type' => 'duration_s' ), $hatch( $p['egg'] ) ) : '' ) . '</span>';
				if ( $fast ) {
					$ids[] = (string) $fast['record']['id'];
				}
				self::show( $ids );
				$speed = (float) $bio['data']['unlock_speed_required'];
				$rows .= '<tr><th scope="row">' . esc_html( (string) $bio['name'] ) . '</th><td class="rbx-num-cell">' . ( $speed > 0 ? Ui::number( $ds, $speed, 'abbr' ) : esc_html__( 'Open from the start', 'rbx-data' ) ) . '</td><td>' . $cell( $best ) . '</td><td>' . ( $fast ? $cell( $fast ) : ( null !== $bh ? esc_html__( 'None worth it', 'rbx-data' ) : Ui::dash() ) ) . '</td></tr>';
				// CR-08: say why a zone has no faster pick instead of leaving the cell blank.
				$none = $none || ( ! $fast && null !== $bh );
			}
			if ( '' === $rows ) {
				continue;
			}
			$label = Lang::t( (string) ( $st['label__en'] ?? '' ) );
			$slug  = sanitize_title( (string) ( $st['label__en'] ?? 'stage-' . $i ) );
			$lead  = sprintf(
				/* translators: 1: stage such as "Early game", 2: pet link */
				esc_html__( 'Best pet you can hatch in the %1$s zones: %2$s.', 'rbx-data' ),
				esc_html( function_exists( 'mb_strtolower' ) ? mb_strtolower( $label ) : strtolower( $label ) ),
				Ui::link( $top['record'] )
			);
			$out .= '<section class="rbx-stage" aria-labelledby="stage-' . esc_attr( $slug ) . '"><h3 id="stage-' . esc_attr( $slug ) . '">' . esc_html( $label ) . '</h3><p>' . $lead . '</p>';
			$out .= '<div class="rbx-table-wrap"><table class="rbx-table"><caption>' . esc_html( sprintf( /* translators: %s: stage */ __( 'Best pet of each %s zone', 'rbx-data' ), $label ) ) . '</caption><thead><tr><th scope="col">' . esc_html__( 'Zone', 'rbx-data' ) . '</th><th scope="col">' . esc_html__( 'Speed needed', 'rbx-data' ) . '</th><th scope="col">' . esc_html__( 'Best pet (income, hatch time)', 'rbx-data' ) . '</th><th scope="col">' . esc_html__( 'Faster pick (half the hatch time or less)', 'rbx-data' ) . '</th></tr></thead><tbody>' . $rows . '</tbody></table></div>'
				. ( $none ? '<p class="rbx-note">' . esc_html__( 'A faster pick has to hatch in half the time or less and still earn at least a twentieth as much as the best pet. "None worth it" means no other pet in that zone passes both.', 'rbx-data' ) . '</p>' : '' )
				. '</section>';
		}
		// Event zones: the strongest pets whose eggs come from a limited zone.
		foreach ( $ds->all( 'BIO', array( 'limited' ) ) as $bio ) {
			$pets = array();
			foreach ( $ds->all( 'EGG', array( 'live', 'limited' ) ) as $egg ) {
				if ( ! in_array( (string) $bio['id'], (array) ( $egg['data']['biome_ids'] ?? array() ), true ) ) {
					continue;
				}
				foreach ( $ds->children( 'DRP', 'egg_id', (string) $egg['id'] ) as $d ) {
					$pet = $ds->get( (string) $d['data']['pet_id'] );
					$st  = $pet ? $ds->field_state( $pet, 'base_income_per_s' ) : null;
					if ( $pet && $st['calc_usable'] && is_numeric( $st['value'] ) ) {
						$pets[ (string) $pet['id'] ] = array( 'record' => $pet, 'income' => (float) $st['value'] );
					}
				}
			}
			if ( count( $pets ) < 3 ) {
				continue;
			}
			uasort( $pets, static fn( $a, $b ) => $b['income'] <=> $a['income'] );
			$pets = array_slice( $pets, 0, 3, true );
			self::show( array_keys( $pets ) );
			$li = '';
			foreach ( $pets as $p ) {
				$li .= '<li>' . Ui::icon( $ds, $p['record'], 48 ) . Ui::link( $p['record'] ) . ' <span class="rbx-meta">' . Ui::number( $ds, $p['income'], 'abbr' ) . '</span></li>';
			}
			$slug = 'stage-' . sanitize_title( (string) $bio['slug'] );
			/* translators: %s: event zone */
			$out .= '<section class="rbx-stage" aria-labelledby="' . esc_attr( $slug ) . '"><h3 id="' . esc_attr( $slug ) . '">' . esc_html( sprintf( __( 'Event: %s', 'rbx-data' ), (string) $bio['name'] ) ) . '</h3><p>' . esc_html__( 'The strongest pets of this event zone. It is only open during its event, so its eggs may not be available now.', 'rbx-data' ) . ( '' !== trim( (string) ( $bio['data']['guide_path'] ?? '' ) ) ? ' <a href="' . esc_url( home_url( (string) $bio['data']['guide_path'] ) ) . '">' . esc_html__( 'Read the event guide', 'rbx-data' ) . '</a>.' : '' ) . '</p><ol class="rbx-top">' . $li . '</ol></section>';
		}
		return '' === $out ? '' : $out . '<p class="rbx-note">' . esc_html__( 'Best pet means the highest base income from the community wiki. Hatch times are from the wiki too; the 2x Growth Speed pass halves them.', 'rbx-data' ) . '</p>';
	}

	/**
	 * "Reference" note for games that get no weekly checks (UO-71, Ali 2026-10-24): the game config
	 * sets "reference": true, and the date is the newest wiki date in the dataset.
	 */
	private static function reference_note( Game $game ): string {
		if ( empty( $game->raw()['reference'] ) ) {
			return '';
		}
		$newest = '';
		foreach ( self::ds( $game )->records() as $r ) {
			$d = (string) ( $r['data']['last_verified'] ?? '' );
			$newest = $d > $newest ? $d : $newest;
		}
		/* translators: %s: date */
		$when = '' !== $newest ? ' ' . sprintf( esc_html__( 'Data last refreshed %s.', 'rbx-data' ), Ui::date( substr( $newest, 0, 10 ) ) ) : '';
		return '<p class="rbx-note rbx-note--reference" role="note"><span class="rbx-chip rbx-chip--warning">' . esc_html__( 'Reference', 'rbx-data' ) . '</span> ' . esc_html__( 'We keep this game as a reference and do not re-check it after every update.', 'rbx-data' ) . $when . '</p>';
	}

	/** Hub tiles (UX-10): tools first, then sections, from menu_order; only existing Pages link. */
	private static function hub_tiles( Game $game ): string {
		$items = '';
		foreach ( $game->menu_order() as $slug ) {
			$s   = $game->section( $slug );
			$url = 'updates' === ( $s['type'] ?? '' ) ? Ui::updates_url( $game ) : Breadcrumbs::page_url( $game->folder() . '/' . $slug );
			if ( null === $s || '' === $url ) {
				continue;
			}
			$items .= '<li><a class="rbx-tile' . ( 'tool' === ( $s['type'] ?? '' ) ? ' rbx-tile--tool' : '' ) . '" href="' . esc_url( $url ) . '">' . esc_html( (string) $s['label__en'] ) . '</a></li>';
		}
		return '' === $items ? '' : '<nav class="rbx-tiles" aria-label="' . esc_attr( $game->name() ) . '"><ul>' . $items . '</ul></nav>';
	}

	/** "Game at a glance" table (CONT-20 item 4). */
	private static function hub_glance( Game $game ): string {
		$ds   = self::ds( $game );
		$rows = '';
		$dev  = (string) ( $ds->meta( 'developer_name' ) ?? '' );
		if ( '' !== $dev ) {
			// CR-16: quoted and marked as a Roblox group, so a name like "and Collect Rare Pets" reads as a name.
			/* translators: %s: Roblox group name */
			$rows .= '<tr><th scope="row">' . esc_html__( 'Developer', 'rbx-data' ) . '</th><td>' . esc_html( sprintf( __( '“%s” (Roblox group)', 'rbx-data' ), $dev ) ) . '</td></tr>';
		}
		if ( $ds->meta( 'release_date' ) ) {
			$rows .= '<tr><th scope="row">' . esc_html__( 'Release date', 'rbx-data' ) . '</th><td>' . Ui::date( (string) $ds->meta( 'release_date' ) ) . '</td></tr>';
		}
		$place = $game->place_id() ?? (string) ( $ds->meta( 'roblox_place_id' ) ?? '' );
		if ( $place ) {
			$rows .= '<tr><th scope="row">' . esc_html__( 'Play on Roblox', 'rbx-data' ) . '</th><td><a href="' . esc_url( 'https://www.roblox.com/games/' . rawurlencode( (string) $place ) ) . '" rel="noopener nofollow">roblox.com</a></td></tr>';
		}
		$pub = Ui::last_publish( $game );
		if ( '' !== $pub ) {
			$upd   = Ui::updates_url( $game );
			$rows .= '<tr><th scope="row">' . esc_html__( 'Latest publish on Roblox', 'rbx-data' ) . '</th><td>' . $pub . ( '' !== $upd ? ' <a href="' . esc_url( $upd ) . '">' . esc_html__( 'Updates', 'rbx-data' ) . '</a>' : '' ) . '</td></tr>';
		}
		$cad = Lang::t( (string) ( $ds->meta( 'update_cadence_text' ) ?? '' ) ); // UO-43: /id/ wording from content/i18n/id.json.
		if ( '' !== $cad ) {
			$rows .= '<tr><th scope="row">' . esc_html__( 'Updates', 'rbx-data' ) . '</th><td>' . esc_html__( 'Usually', 'rbx-data' ) . ' ' . esc_html( wp_strip_all_tags( $cad ) ) . '</td></tr>';
		}
		foreach ( array( 'PET', 'EGG', 'BIO', 'PLT', 'MUT' ) as $e ) {
			if ( $game->entity( $e ) ) {
				$n = $ds->count( $e );
				if ( $n > 0 ) {
					$rows .= '<tr><th scope="row">' . esc_html( $game->entity_label( $e, true ) ) . '</th><td>' . esc_html( number_format_i18n( $n ) ) . '</td></tr>';
				}
			}
		}
		return '' === $rows ? '' : '<div class="rbx-table-wrap"><table class="rbx-table rbx-table--kv"><caption class="screen-reader-text">' . esc_html__( 'Game at a glance', 'rbx-data' ) . '</caption><tbody>' . $rows . '</tbody></table></div>';
	}

	/** Key terms from MEC rows with in_glossary (CONT-15). */
	private static function glossary( Game $game ): string {
		$ds = self::ds( $game );
		$dl = '';
		foreach ( $ds->all( 'MEC', null ) as $m ) {
			if ( empty( $m['data']['in_glossary'] ) || empty( $m['data']['definition__en'] ) ) {
				continue;
			}
			$term = (string) ( $m['data']['term__en'] ?? Ui::enum_label( (string) $m['data']['mechanic_key'] ) );
			$dl  .= '<div id="term-' . esc_attr( sanitize_title( $term ) ) . '"><dt>' . esc_html( $term ) . '</dt><dd>' . Ui::text( (string) $m['data']['definition__en'] ) . ( 'confirmed' !== ( $m['data']['status'] ?? '' ) ? ' ' . self::mechanic_chip( $m ) : '' ) . '</dd></div>';
		}
		return '' === $dl ? '' : '<dl class="rbx-glossary">' . $dl . '</dl>';
	}

	/** Biomes table (no biome URLs, REV C-27). */
	private static function biomes( Game $game ): string {
		if ( null === $game->entity( 'BIO' ) ) {
			return '';
		}
		$ds   = self::ds( $game );
		$recs = $ds->all( 'BIO', array( 'live', 'limited' ) );
		if ( ! $recs ) {
			return '';
		}
		self::show( array_keys( $recs ) );
		$common = self::shared_chip( $ds, $recs, 'unlock_speed_required' );
		$rows   = '';
		foreach ( $recs as $r ) {
			$rows .= '<tr id="biome-' . esc_attr( (string) $r['slug'] ) . '"><th scope="row">' . esc_html( (string) $r['name'] ) . '</th><td data-label="' . esc_attr( $game->label( 'BIO', 'unlock_requirement_text__en' ) ) . '">' . ( empty( $r['data']['unlock_requirement_text__en'] ) ? '' : Ui::text( Lang::t( (string) $r['data']['unlock_requirement_text__en'] ) ) ) . '</td><td data-label="' . esc_attr( $game->label( 'BIO', 'unlock_speed_required' ) ) . '">' . ( '' !== $common ? Ui::cell( $ds, $r, 'unlock_speed_required' ) : Ui::value( $ds, $r, 'unlock_speed_required' ) ) . '</td></tr>';
		}
		$list = array_values( $recs );
		return '<div class="rbx-table-wrap"><table class="rbx-table"><caption>' . esc_html( $game->entity_label( 'BIO', true ) ) . '</caption><thead><tr><th scope="col">' . esc_html__( 'Biome', 'rbx-data' ) . '</th><th scope="col">' . esc_html( $game->label( 'BIO', 'unlock_requirement_text__en' ) ) . '</th><th scope="col">' . esc_html( $game->label( 'BIO', 'unlock_speed_required' ) ) . '</th></tr></thead><tbody>' . $rows . '</tbody></table></div>'
			. ( '' !== $common ? '<p class="rbx-stats__src">' . esc_html__( 'All values in this table:', 'rbx-data' ) . ' ' . $common . '</p>' : '' )
			. '<div class="rbx-table-check">' . Ui::vote_box( $game, $list[0], array_slice( $list, 1 ) ) . '<div class="rbx-card__actions">' . Ui::report_button( $game ) . '</div></div>';
	}

	/**
	 * One label for a table column when every row with a value has the same one (UO-69 for
	 * tables): the table says it once below, with the pages the rows come from, instead of on
	 * every row. '' when the rows differ, so each row keeps its own chips.
	 *
	 * @param array<string, array<string, mixed>> $recs Rows.
	 */
	private static function shared_chip( Dataset $ds, array $recs, string $field ): string {
		$chips = array();
		foreach ( $recs as $r ) {
			$st = $ds->field_state( $r, $field );
			if ( 'disputed' === $st['state'] ) {
				return '';
			}
			if ( 'unknown' !== $st['state'] && null !== $st['value'] ) {
				$chips[ Ui::chip( array_merge( $st, array( 'source_type' => null, 'source_url' => null, 'evidence_media_id' => null, 'sources' => array() ) ), $ds ) ] = true;
			}
		}
		if ( count( $recs ) < 2 || 1 !== count( $chips ) ) {
			return '';
		}
		$src = self::sources_line( $ds->game(), $recs );
		return (string) array_key_first( $chips ) . ( '' !== $src ? ' ' . preg_replace( '#^<p class="rbx-sources">(.*)</p>$#s', '$1', $src ) : '' );
	}

	private static function mounts( Game $game ): string {
		if ( null === $game->entity( 'MNT' ) ) {
			return '';
		}
		$ds   = self::ds( $game );
		$recs = $ds->all( 'MNT', array( 'live', 'limited' ) );
		if ( ! $recs ) {
			return '<p class="rbx-note">' . esc_html__( 'No mounts are listed yet.', 'rbx-data' ) . '</p>';
		}
		self::show( array_keys( $recs ) );
		$rows = '';
		foreach ( $recs as $r ) {
			$field = null !== ( $r['data']['speed_mult'] ?? null ) ? 'speed_mult' : 'speed_bonus';
			$upd   = $ds->get( (string) ( $r['data']['added_in_update'] ?? '' ) );
			$rows .= '<tr><th scope="row">' . esc_html( (string) $r['name'] ) . '</th><td data-label="' . esc_attr( $game->label( 'MNT', $field ) ) . '">' . Ui::value( $ds, $r, $field ) . '</td><td data-label="' . esc_attr( $game->label( 'MNT', 'obtain_method_text__en' ) ) . '">' . ( empty( $r['data']['obtain_method_text__en'] ) ? '' : Ui::text( (string) $r['data']['obtain_method_text__en'] ) ) . ( $upd ? ' (' . Ui::link( $upd ) . ')' : '' ) . '</td></tr>';
		}
		return '<div class="rbx-table-wrap"><table class="rbx-table"><caption>' . esc_html( $game->entity_label( 'MNT', true ) ) . '</caption><thead><tr><th scope="col">' . esc_html__( 'Mount', 'rbx-data' ) . '</th><th scope="col">' . esc_html__( 'Speed', 'rbx-data' ) . '</th><th scope="col">' . esc_html__( 'How to get', 'rbx-data' ) . '</th></tr></thead><tbody>' . $rows . '</tbody></table></div>';
	}

	private static function fusions( Game $game ): string {
		if ( null === $game->entity( 'FUS' ) ) {
			return '';
		}
		$ds   = self::ds( $game );
		$recs = $ds->all( 'FUS', array( 'live', 'limited' ) );
		if ( ! $recs ) {
			return '<p class="rbx-note">' . esc_html__( 'No fusion recipes are listed yet.', 'rbx-data' ) . '</p>';
		}
		self::show( array_keys( $recs ) );
		$rows = '';
		foreach ( $recs as $r ) {
			$out  = $ds->get( (string) ( $r['data']['output_pet_id'] ?? '' ) );
			$ins  = array();
			foreach ( (array) ( $r['data']['inputs'] ?? array() ) as $in ) {
				$pet   = $ds->get( (string) ( $in['pet_id'] ?? '' ) );
				$ins[] = ( (int) ( $in['qty'] ?? 1 ) > 1 ? esc_html( number_format_i18n( (int) $in['qty'] ) ) . ' × ' : '' ) . ( $pet ? Ui::link( $pet ) : Ui::dash() );
			}
			$rows .= '<tr><th scope="row">' . ( $out ? Ui::link( $out ) : esc_html( (string) $r['name'] ) ) . '</th><td data-label="' . esc_attr( $game->label( 'FUS', 'inputs' ) ) . '">' . implode( ' + ', $ins ) . '</td><td data-label="' . esc_attr( $game->label( 'FUS', 'station_text__en' ) ) . '">' . ( empty( $r['data']['station_text__en'] ) ? Ui::dash() : Ui::text( Lang::t( html_entity_decode( (string) $r['data']['station_text__en'], ENT_QUOTES ) ) ) ) . '</td></tr>';
		}
		return '<div class="rbx-table-wrap"><table class="rbx-table"><caption>' . esc_html( $game->entity_label( 'FUS', true ) ) . '</caption><thead><tr><th scope="col">' . esc_html( $game->label( 'FUS', 'output_pet_id' ) ) . '</th><th scope="col">' . esc_html( $game->label( 'FUS', 'inputs' ) ) . '</th><th scope="col">' . esc_html( $game->label( 'FUS', 'station_text__en' ) ) . '</th></tr></thead><tbody>' . $rows . '</tbody></table></div>';
	}

	private static function game_passes( Game $game ): string {
		if ( null === $game->entity( 'GPS' ) ) {
			return '';
		}
		$ds   = self::ds( $game );
		$recs = $ds->all( 'GPS', array( 'live', 'limited' ) );
		if ( ! $recs ) {
			return '<p class="rbx-note">' . esc_html__( 'No game passes are listed yet.', 'rbx-data' ) . '</p>';
		}
		self::show( array_keys( $recs ) );
		$common = self::shared_chip( $ds, $recs, 'price_robux' );
		$rows   = '';
		foreach ( $recs as $r ) {
			$rows .= '<tr><th scope="row">' . esc_html( (string) $r['name'] ) . '</th><td data-label="' . esc_attr( $game->label( 'GPS', 'price_robux' ) ) . '">' . ( '' !== $common ? Ui::cell( $ds, $r, 'price_robux' ) : Ui::value( $ds, $r, 'price_robux' ) ) . '</td><td data-label="' . esc_attr( $game->label( 'GPS', 'effect_text__en' ) ) . '">' . ( empty( $r['data']['effect_text__en'] ) ? Ui::dash() : Ui::text( Lang::t( (string) $r['data']['effect_text__en'] ) ) ) . '</td></tr>';
		}
		return '<div class="rbx-table-wrap"><table class="rbx-table"><caption>' . esc_html( $game->entity_label( 'GPS', true ) ) . '</caption><thead><tr><th scope="col">' . esc_html__( 'Game pass', 'rbx-data' ) . '</th><th scope="col">' . esc_html( $game->label( 'GPS', 'price_robux' ) ) . '</th><th scope="col">' . esc_html( $game->label( 'GPS', 'effect_text__en' ) ) . '</th></tr></thead><tbody>' . $rows . '</tbody></table></div>'
			. ( '' !== $common ? '<p class="rbx-stats__src">' . esc_html__( 'All values in this table:', 'rbx-data' ) . ' ' . $common . '</p>' : '' );
	}

	private static function latest_update( Game $game ): string {
		$ds   = self::ds( $game );
		$upds = $ds->all( 'UPD', array( 'live', 'limited' ) );
		uasort( $upds, static fn( $a, $b ) => strcmp( (string) ( $b['data']['release_date'] ?? '' ), (string) ( $a['data']['release_date'] ?? '' ) ) );
		$u = reset( $upds );
		if ( ! $u ) {
			return '';
		}
		self::show( array( (string) $u['id'] ) );
		return '<div class="rbx-update-card rbx-update-card--latest"><p class="rbx-eyebrow">' . esc_html__( 'Latest update', 'rbx-data' ) . '</p><h3>' . Ui::link( $u ) . '</h3><p class="rbx-meta">' . Ui::date( (string) ( $u['data']['release_date'] ?? '' ) ) . '</p>' . ( ! empty( $u['data']['summary__en'] ) && ! Lang::is_id() ? '<p>' . esc_html( wp_trim_words( wp_strip_all_tags( (string) $u['data']['summary__en'] ), 30 ) ) . '</p>' : '' ) . '</div>';
	}

	private static function top_tier( Game $game, int $limit ): string {
		if ( null === $game->field( 'PET', 'tier_list_rank' ) ) {
			return '';
		}
		$ds    = self::ds( $game );
		$order = array_flip( array( 'S', 'A', 'B', 'C', 'D' ) );
		$pets  = array_filter( $ds->all( 'PET', array( 'live', 'limited' ) ), static fn( $r ) => isset( $order[ Insights::tier( $ds, $r ) ] ) );
		$inc   = static fn( $r ) => is_numeric( $r['data']['base_income_per_s'] ?? null ) ? (float) $r['data']['base_income_per_s'] : 0.0;
		// Best tier first, then highest base income, as on the tier list.
		uasort( $pets, static fn( $a, $b ) => ( $order[ Insights::tier( $ds, $a ) ] <=> $order[ Insights::tier( $ds, $b ) ] ) ?: ( $inc( $b ) <=> $inc( $a ) ) ?: $ds->compare_records( $a, $b ) );
		$pets = array_slice( $pets, 0, max( 1, $limit ), true );
		if ( ! $pets ) {
			return '';
		}
		$li = '';
		foreach ( $pets as $r ) {
			$li .= '<li>' . Ui::icon( $ds, $r, 48 ) . Ui::link( $r ) . ' <span class="rbx-chip rbx-chip--tier">' . esc_html( Insights::tier( $ds, $r ) ) . '</span></li>';
		}
		return '<ol class="rbx-top">' . $li . '</ol><p><a href="' . esc_url( home_url( '/' . $game->folder() . '/tier-list/' ) ) . '">' . esc_html__( 'See the full tier list', 'rbx-data' ) . '</a></p>';
	}

	/**
	 * "Best Divine pet right now: X" and "Best Eternal pet right now: Y" (GSC review 3 Nov, E and
	 * add-on 2): the ranked permanent pet of that rarity with the highest base income, from the
	 * same data as the tier list, so the lines follow every data change.
	 */
	private static function best_divine( Game $game ): string {
		if ( null === $game->field( 'PET', 'tier_list_rank' ) ) {
			return '';
		}
		$ds    = self::ds( $game );
		$lines = array(
			'divine'  => __( 'Best Divine pet right now:', 'rbx-data' ),
			'eternal' => __( 'Best Eternal pet right now:', 'rbx-data' ),
			'secret'  => __( 'Best Secret pet right now:', 'rbx-data' ),
		);
		$best  = array();
		$top   = array();
		foreach ( $ds->all( 'PET', array( 'live' ) ) as $r ) {
			$rar  = $ds->get( (string) ( $r['data']['rarity_id'] ?? '' ) );
			$slug = (string) ( $rar['slug'] ?? '' );
			if ( ! isset( $lines[ $slug ] ) || '' === Insights::tier( $ds, $r ) ) {
				continue;
			}
			$st = $ds->field_state( $r, 'base_income_per_s' );
			if ( in_array( $st['state'], array( 'verified', 'community' ), true ) && is_numeric( $st['value'] ) && (float) $st['value'] > ( $top[ $slug ] ?? 0.0 ) ) {
				$top[ $slug ]  = (float) $st['value'];
				$best[ $slug ] = $r;
			}
		}
		$out = '';
		foreach ( $lines as $slug => $label ) {
			if ( ! isset( $best[ $slug ] ) ) {
				continue;
			}
			$r = $best[ $slug ];
			self::show( array( (string) $r['id'] ) );
			$cur  = $ds->get( (string) ( $r['data']['currency_id'] ?? '' ) );
			/* translators: 1: pet with link, 2: income number, 3: currency */
			$out .= '<p><strong>' . esc_html( $label ) . '</strong> ' . sprintf( esc_html__( '%1$s, with %2$s %3$s/s base income.', 'rbx-data' ), Ui::link( $r ), Ui::number( $ds, $top[ $slug ] + 0, 'abbr' ), esc_html( $cur ? (string) $cur['name'] : __( 'Cash', 'rbx-data' ) ) ) . '</p>';
		}
		return $out;
	}

	/**
	 * "Top earners" table (F4, 2026-11-20; plan C4): the permanent pets with the highest base
	 * income, how you get each one, Cash per hour and the step to the next pet down. Links every
	 * top pet from the calculator, hub and tier list (audit #5). All from the dataset.
	 */
	private static function income_leaders( Game $game, int $limit ): string {
		$ds   = self::ds( $game );
		// Same pool as the tier list: ranked permanent pets, so the two pages never disagree.
		$pets = array_filter( Insights::ranked_pets( $ds, null ), static fn( $p ) => 'live' === ( $p['record']['status'] ?? '' ) && '' !== Insights::tier( $ds, $p['record'] ) );
		$all  = array_values( $pets );
		$cut  = max( 3, $limit );
		// Pets that tie with the last place stay in, so a tie never hides one of them (UO2-02).
		while ( isset( $all[ $cut ], $all[ $cut - 1 ] ) && $all[ $cut ]['income'] === $all[ $cut - 1 ]['income'] ) {
			++$cut;
		}
		$pets = array_slice( $all, 0, $cut );
		if ( count( $pets ) < 3 ) {
			return '';
		}
		self::show( array_map( static fn( $p ) => (string) $p['record']['id'], $pets ) );
		$rows  = '';
		$other = 0;
		foreach ( $pets as $i => $p ) {
			$next = $all[ $i + 1 ] ?? null;
			$how  = self::how_to_get( $ds, $p['record'] );
			$other += $how['egg'] ? 0 : 1;
			$step = $next && $next['income'] > 0
				? ( Insights::same( $p['income'] / $next['income'] ) ? esc_html__( 'same as the next pet', 'rbx-data' ) : Insights::times( $ds, $p['income'] / $next['income'] ) )
				: Ui::dash();
			$rows .= '<tr><td class="rbx-num-cell">' . esc_html( number_format_i18n( $i + 1 ) ) . '</td><th scope="row">' . Ui::link( $p['record'] ) . '</th><td>' . $how['html'] . '</td><td class="rbx-num-cell">' . Ui::number( $ds, $p['income'], 'abbr' ) . '</td><td class="rbx-num-cell">' . Ui::number( $ds, $p['income'] * 3600, 'abbr' ) . '</td><td class="rbx-num-cell">' . $step . '</td></tr>';
		}
		$first = $pets[0];
		$last  = end( $pets );
		$lead  = sprintf(
			/* translators: 1: pet link, 2: number of pets, 3: ratio such as 5, 4: pet link */
			esc_html__( 'The top earner, %1$s, makes about %3$s times as much as the pet in place %2$s, %4$s.', 'rbx-data' ),
			Ui::link( $first['record'] ),
			esc_html( number_format_i18n( count( $pets ) ) ),
			esc_html( Insights::ratio( $first['income'] / max( $last['income'], 1e-9 ) ) ),
			Ui::link( $last['record'] )
		);
		if ( $other > 0 ) {
			$lead .= ' ' . sprintf(
				/* translators: 1: count, 2: count */
				esc_html( _n( '%1$s of these %2$s pets does not hatch from a zone egg, so check how you get it before you plan for it.', '%1$s of these %2$s pets do not hatch from a zone egg, so check how you get them before you plan for them.', $other, 'rbx-data' ) ),
				esc_html( number_format_i18n( $other ) ),
				esc_html( number_format_i18n( count( $pets ) ) )
			);
		}
		$cap   = sprintf( /* translators: %s: count */ __( 'The %s permanent pets with the highest base income', 'rbx-data' ), number_format_i18n( count( $pets ) ) );
		$table = '<div class="rbx-table-wrap"><table class="rbx-table"><caption>' . esc_html( $cap ) . '</caption><thead><tr><th scope="col">#</th><th scope="col">' . esc_html__( 'Pet', 'rbx-data' ) . '</th><th scope="col">' . esc_html__( 'How you get it', 'rbx-data' ) . '</th><th scope="col">' . esc_html__( 'Cash per second', 'rbx-data' ) . '</th><th scope="col">' . esc_html__( 'Cash per hour', 'rbx-data' ) . '</th><th scope="col">' . esc_html__( 'Compared with the next pet down', 'rbx-data' ) . '</th></tr></thead><tbody>' . $rows . '</tbody></table></div>';
		return '<p>' . $lead . '</p>' . $table . '<p class="rbx-note">' . esc_html__( 'Base income at base weight with no mutation, from the community wiki. Same pets as our tier list: limited event pets, and pets the wiki does not yet say how to get, are left out.', 'rbx-data' ) . '</p>';
	}

	/**
	 * How a pet is obtained, for comparisons: its zone egg (and the Speed that zone needs), a lab
	 * egg, a fusion, or the source note.
	 *
	 * @return array{html: string, egg: bool, speed: ?float, hatch: ?float}
	 */
	private static function how_to_get( Dataset $ds, array $rec ): array {
		$id    = (string) $rec['id'];
		$z     = Insights::zone_of( $ds, $id );
		$fused = $ds->children( 'FUS', 'output_pet_id', $id );
		if ( null !== $z ) {
			[ $bio, $egg ] = $z;
			$speed = is_numeric( $bio['data']['unlock_speed_required'] ?? null ) ? (float) $bio['data']['unlock_speed_required'] : null;
			$hatch = is_numeric( $egg['data']['hatch_time_s'] ?? null ) && (float) $egg['data']['hatch_time_s'] > 0 ? (float) $egg['data']['hatch_time_s'] : null;
			/* translators: %s: biome link */
			$html = sprintf( esc_html__( 'Egg in %s', 'rbx-data' ), Ui::link( $bio ) );
			if ( null !== $speed && $speed > 0 ) {
				/* translators: %s: speed */
				$html .= ' (' . sprintf( esc_html__( 'needs %s Speed', 'rbx-data' ), Ui::number( $ds, $speed, 'abbr' ) ) . ')';
			}
			if ( $fused ) {
				$html .= ', ' . esc_html__( 'or by fusion', 'rbx-data' );
			}
			return array( 'html' => $html, 'egg' => true, 'speed' => $speed, 'hatch' => $hatch );
		}
		foreach ( $ds->children( 'SRC', 'pet_id', $id ) as $s ) {
			$kind = (string) ( $s['data']['source_kind'] ?? '' );
			$ref  = $ds->get( (string) ( $s['data']['source_ref_id'] ?? '' ) );
			if ( 'lab' === $kind && $ref ) {
				/* translators: %s: egg link */
				return array( 'html' => sprintf( esc_html__( 'Lab egg: %s', 'rbx-data' ), Ui::link( $ref ) ), 'egg' => false, 'speed' => null, 'hatch' => null );
			}
			if ( 'fusion' === $kind ) {
				return array( 'html' => esc_html__( 'Fusion', 'rbx-data' ) . ( ! empty( $s['data']['note__en'] ) && ! Lang::is_id() ? ': ' . Ui::text( rtrim( (string) $s['data']['note__en'], '. ' ) ) : '' ), 'egg' => false, 'speed' => null, 'hatch' => null );
			}
			if ( ! empty( $s['data']['note__en'] ) && ! Lang::is_id() ) {
				return array( 'html' => Ui::text( rtrim( (string) $s['data']['note__en'], '. ' ) ), 'egg' => false, 'speed' => null, 'hatch' => null );
			}
		}
		if ( $fused ) {
			return array( 'html' => esc_html__( 'Fusion', 'rbx-data' ), 'egg' => false, 'speed' => null, 'hatch' => null );
		}
		return array( 'html' => Ui::dash(), 'egg' => false, 'speed' => null, 'hatch' => null );
	}

	/**
	 * Head-to-head comparison of two pets (F4, 2026-11-20): income ratio, how many plain copies of
	 * the weaker pet match one of the stronger, Speed and hatch time of their zones, and the
	 * weakest mutation that lifts the weaker pet above a plain stronger one. Every claim is worked
	 * out from the dataset, so the wording follows each import. $pairs: "PET-ID:PET-ID,...".
	 */
	private static function head_to_head( Game $game, string $pairs ): string {
		$ds  = self::ds( $game );
		$out = '';
		foreach ( array_filter( array_map( 'trim', explode( ',', $pairs ) ) ) as $pair ) {
			[ $ia, $ib ] = array_map( 'trim', explode( ':', $pair ) + array( '', '' ) );
			$a           = $ds->get( $ia );
			$b           = $ds->get( $ib );
			if ( ! $a || ! $b || 'PET' !== ( $a['entity'] ?? '' ) || 'PET' !== ( $b['entity'] ?? '' ) ) {
				continue;
			}
			$va = Insights::income( $ds, (string) $a['id'], null, null );
			$vb = Insights::income( $ds, (string) $b['id'], null, null );
			if ( null === $va || null === $vb || $va <= 0 || $vb <= 0 ) {
				continue;
			}
			if ( $vb > $va ) { // Stronger pet first.
				[ $a, $b, $va, $vb ] = array( $b, $a, $vb, $va );
			}
			self::show( array( (string) $a['id'], (string) $b['id'] ) );
			$na  = (string) $a['name'];
			$nb  = (string) $b['name'];
			$la  = Ui::link( $a );
			$lb  = Ui::link( $b );
			$li  = array();
			$tie = Insights::same( $va / $vb );
			$li[] = $tie
				/* translators: 1: pet, 2: pet, 3: income */
				? sprintf( esc_html__( '%1$s and %2$s earn the same base income, %3$s Cash per second.', 'rbx-data' ), $la, $lb, Ui::number( $ds, $va, 'abbr' ) )
				/* translators: 1: pet, 2: income, 3: pet, 4: income, 5: ratio */
				: sprintf( esc_html__( '%1$s earns %2$s Cash per second and %3$s earns %4$s, so %1$s makes about %5$s times as much.', 'rbx-data' ), $la, Ui::number( $ds, $va, 'abbr' ), $lb, Ui::number( $ds, $vb, 'abbr' ), esc_html( Insights::ratio( $va / $vb ) ) );
			if ( ! $tie ) {
				$n = (int) ceil( $va / $vb - 1e-9 );
				// UO2-02: say "as much as" only when n pets match exactly; otherwise n of them earn more.
				$li[] = Insights::same( $va / ( $vb * $n ) )
					/* translators: 1: number, 2: pet, 3: pet */
					? sprintf( esc_html__( 'In pen slots: it takes %1$s plain %2$s to earn as much as one plain %3$s.', 'rbx-data' ), esc_html( number_format_i18n( $n ) ), esc_html( $nb ), esc_html( $na ) )
					/* translators: 1: number, 2: pet, 3: pet, 4: number */
					: sprintf( esc_html__( 'In pen slots: one plain %3$s earns more than %4$s plain %2$s, so you need %1$s plain %2$s to beat it.', 'rbx-data' ), esc_html( number_format_i18n( $n ) ), esc_html( $nb ), esc_html( $na ), esc_html( number_format_i18n( $n - 1 ) ) );
			}
			$ha = self::how_to_get( $ds, $a );
			$hb = self::how_to_get( $ds, $b );
			/* translators: 1: pet, 2: how, 3: pet, 4: how */
			$li[] = sprintf( esc_html__( 'How you get them: %1$s: %2$s. %3$s: %4$s.', 'rbx-data' ), esc_html( $na ), $ha['html'], esc_html( $nb ), $hb['html'] );
			if ( null !== $ha['speed'] && null !== $hb['speed'] && abs( $ha['speed'] - $hb['speed'] ) > 0.5 ) {
				$li[] = $hb['speed'] < $ha['speed']
					/* translators: 1: pet, 2: pet */
					? sprintf( esc_html__( 'The %1$s zone needs less Speed than the %2$s zone, so most players can farm %1$s first.', 'rbx-data' ), esc_html( $nb ), esc_html( $na ) )
					: sprintf( esc_html__( 'The %1$s zone needs less Speed than the %2$s zone, so the stronger pet is also the easier one to reach.', 'rbx-data' ), esc_html( $na ), esc_html( $nb ) );
			}
			if ( null !== $ha['hatch'] && null !== $hb['hatch'] ) {
				$li[] = abs( $ha['hatch'] - $hb['hatch'] ) < 0.5
					/* translators: %s: duration */
					? sprintf( esc_html__( 'Both eggs take %s to hatch.', 'rbx-data' ), Ui::raw( $ds, array( 'type' => 'duration_s' ), $ha['hatch'] ) )
					/* translators: 1: pet, 2: duration, 3: pet, 4: duration */
					: sprintf( esc_html__( 'Hatch time: %1$s %2$s, %3$s %4$s.', 'rbx-data' ), esc_html( $na ), Ui::raw( $ds, array( 'type' => 'duration_s' ), $ha['hatch'] ), esc_html( $nb ), Ui::raw( $ds, array( 'type' => 'duration_s' ), $hb['hatch'] ) );
			}
			if ( ! $tie ) {
				// Only the colour mutations a pet can roll when its egg hatches (they have a roll chance),
				// so the check answers "what if my hatch is lucky", not event or consumable mutations.
				$flip = null;
				$best = null;
				foreach ( Insights::mutations( $ds ) as $mid => $m ) {
					if ( ! is_numeric( $m['record']['data']['chance_prob'] ?? null ) ) {
						continue;
					}
					$v = Insights::income( $ds, (string) $b['id'], (string) $mid, null );
					if ( null === $v ) {
						continue;
					}
					$best = array( $m['record'], $v );
					if ( null === $flip && $v > $va ) {
						$flip = array( $m['record'], $v );
					}
				}
				if ( $flip ) {
					/* translators: 1: mutation and pet such as "a Golden Prismare", 2: income, 3: pet, 4: income, 5: mutation */
					$li[] = sprintf( esc_html__( 'Lucky hatch check: %1$s earns %2$s Cash per second, more than a plain %3$s (%4$s). %5$s is the weakest hatch mutation that is enough.', 'rbx-data' ), esc_html( Insights::a( (string) $flip[0]['name'] . ' ' . $nb, true ) ), Ui::number( $ds, $flip[1], 'abbr' ), esc_html( $na ), Ui::number( $ds, $va, 'abbr' ), Ui::link( $flip[0] ) );
				} elseif ( $best ) {
					/* translators: 1: mutation and pet, 2: income, 3: pet */
					$li[] = sprintf( esc_html__( 'Lucky hatch check: even %1$s earns only %2$s Cash per second, still less than a plain %3$s.', 'rbx-data' ), esc_html( Insights::a( (string) $best[0]['name'] . ' ' . $nb ) ), Ui::number( $ds, $best[1], 'abbr' ), esc_html( $na ) );
				}
			}
			$items = '';
			foreach ( $li as $l ) {
				$items .= '<li>' . $l . '</li>';
			}
			$out .= '<ul class="rbx-h2h">' . $items . '</ul>';
		}
		return $out;
	}

	/** "What changed" for the records this page displayed (rendered after the other sections). */
	private static function page_changes( Game $game ): string {
		return Ui::changes( self::ds( $game ), self::shown(), 5 );
	}

	/** Public corrections log from changelog rows with is_correction = 1 (CONT-45). */
	private static function corrections(): string {
		$rows = Changelog::search( array( 'corrections' => true ), 200 );
		if ( ! $rows ) {
			return '<p class="rbx-empty">' . esc_html__( 'No corrections so far.', 'rbx-data' ) . '</p>';
		}
		$tr     = '';
		$newest = '';
		foreach ( $rows as $r ) {
			$newest = max( $newest, substr( (string) $r['changed_at'], 0, 10 ) );
			$game   = Loader::by_code( (string) $r['game'] );
			if ( ! $game ) {
				continue;
			}
			$ds  = self::ds( $game );
			$rec = $ds->get( (string) $r['record_id'] );
			$def = $rec ? ( $game->field( (string) $rec['entity'], (string) $r['field'] ) ?? array() ) : array();
			$tr .= '<tr><td>' . Ui::date( substr( (string) $r['changed_at'], 0, 10 ) ) . '</td><th scope="row">' . ( $rec ? Ui::link( $rec ) : esc_html( (string) $r['record_id'] ) ) . '</th><td>' . esc_html( $rec ? $game->label( (string) $rec['entity'], (string) $r['field'] ) : (string) $r['field'] ) . '</td><td>' . Ui::raw( $ds, $def, self::decode( $r['old_value'] ), false ) . '</td><td>' . Ui::raw( $ds, $def, self::decode( $r['new_value'] ), false ) . '</td><td>' . esc_html( $game->name() ) . '</td></tr>';
		}
		return '<div class="rbx-table-wrap"><table class="rbx-table rbx-table--list"><caption>' . esc_html__( 'Corrections', 'rbx-data' ) . '</caption><thead><tr><th scope="col">' . esc_html__( 'Date', 'rbx-data' ) . '</th><th scope="col">' . esc_html__( 'Item', 'rbx-data' ) . '</th><th scope="col">' . esc_html__( 'Field', 'rbx-data' ) . '</th><th scope="col">' . esc_html__( 'Old', 'rbx-data' ) . '</th><th scope="col">' . esc_html__( 'New', 'rbx-data' ) . '</th><th scope="col">' . esc_html__( 'Game', 'rbx-data' ) . '</th></tr></thead><tbody>' . $tr . '</tbody></table></div>'
			/* translators: %s: date */
			. ( '' !== $newest ? '<p><em>' . sprintf( esc_html__( 'Last updated %s (newest entry).', 'rbx-data' ), Ui::date( $newest ) ) . '</em></p>' : '' );
	}

	/**
	 * Every wiki image the site shows, with its credit (Phase E, owner decision 2026-10-24). List
	 * icons are too small for a caption, so this page carries their CC BY-SA attribution.
	 */
	private static function image_credits(): string {
		$li = '';
		foreach ( Loader::games() as $game ) {
			$ds = self::ds( $game );
			foreach ( $ds->all( 'MED', array( 'live' ) ) as $m ) {
				$d = $m['data'];
				if ( 'wiki_cc' !== ( $d['image_source'] ?? '' ) ) {
					continue;
				}
				$what = array();
				foreach ( (array) ( $d['depicts_record_ids'] ?? array() ) as $rid ) {
					$rec = $ds->get( (string) $rid );
					if ( $rec ) {
						$what[] = Ui::link( $rec );
					}
				}
				$img = Media::img( (string) $d['file_name'], (string) $d['alt__en'], 48, 'rbx-icon-img', true );
				$li .= '<li>' . $img . '<span><strong>' . ( $what ? implode( ', ', $what ) : esc_html( (string) $d['file_name'] ) ) . '</strong> (' . esc_html( $game->name() ) . '). ' . Item::wiki_credit( $d ) . '</span></li>';
			}
		}
		if ( '' === $li ) {
			return '<p class="rbx-empty">' . esc_html__( 'No wiki images are in use.', 'rbx-data' ) . '</p>';
		}
		return '<ul class="rbx-credits">' . $li . '</ul>';
	}

	private static function decode( mixed $stored ): mixed {
		if ( null === $stored ) {
			return null;
		}
		if ( 'TRUE' === $stored || 'FALSE' === $stored ) {
			return 'TRUE' === $stored;
		}
		$v = json_decode( (string) $stored, true );
		return null === $v ? (string) $stored : $v;
	}

	/**
	 * Section slugs of a game, most used first: the tool, codes, the tier list, then the lists in
	 * menu order (UO-38, UO-42). Phones show the first few without a sideways swipe.
	 *
	 * @return array<int, string>
	 */
	public static function priority_sections( Game $game ): array {
		$rank  = static function ( string $slug ) use ( $game ): int {
			$s = $game->section( $slug );
			return 'tool' === ( $s['type'] ?? '' ) ? 0 : ( 'codes' === $slug ? 1 : ( 'tier-list' === $slug ? 2 : 3 ) );
		};
		$order = array_values( $game->menu_order() );
		$pos   = array_flip( $order );
		usort( $order, static fn( $a, $b ) => ( $rank( $a ) <=> $rank( $b ) ) ?: ( $pos[ $a ] <=> $pos[ $b ] ) );
		return $order;
	}

	/** Home game cards (UX-11) with a search box and a "Popular now" row on top (UO-38). */
	private static function home_games(): string {
		$out     = '';
		$popular = array();
		foreach ( Loader::games() as $game ) {
			$hub = Breadcrumbs::page_url( $game->folder() );
			if ( '' === $hub ) {
				continue;
			}
			$links = '';
			// Every section page of the game, so GAG2 and Fish It list pages get a home link too (UO-25).
			foreach ( array_slice( self::priority_sections( $game ), 0, 6 ) as $s ) {
				$sec = $game->section( $s );
				$u   = $sec && 'updates' === ( $sec['type'] ?? '' ) ? Ui::updates_url( $game ) : Breadcrumbs::page_url( $game->folder() . '/' . $s );
				if ( '' !== $u && $sec ) {
					$links .= '<li><a href="' . esc_url( $u ) . '">' . esc_html( Lang::t( (string) $sec['label__en'] ) ) . '</a></li>';
					// UO2-22: "Popular now" links only games we keep in search (reference games are noindex).
					$ref = ! empty( $game->raw()['reference'] );
					if ( ! $ref && 'tool' === ( $sec['type'] ?? '' ) && count( $popular ) < 3 ) {
						/* translators: %s: short game name */
						$popular[] = '<a href="' . esc_url( $u ) . '">' . esc_html( sprintf( __( '%s calculator', 'rbx-data' ), $game->short_name() ) ) . '</a>';
					}
					if ( ! $ref && 'tier-list' === $s && count( $popular ) < 3 ) {
						/* translators: %s: short game name */
						$popular[] = '<a href="' . esc_url( $u ) . '">' . esc_html( sprintf( __( '%s tier list', 'rbx-data' ), $game->short_name() ) ) . '</a>';
					}
				}
			}
			$gu = Breadcrumbs::page_url( $game->folder() . '/guides' );
			if ( '' !== $gu ) {
				$links .= '<li><a href="' . esc_url( $gu ) . '">' . esc_html__( 'Guides', 'rbx-data' ) . '</a></li>';
			}
			$lc   = Ui::game_updated( $game );
			$mono = mb_strtoupper( mb_substr( $game->short_name(), 0, 1 ) );
			$out .= '<li class="rbx-game-card" style="--game-accent:' . esc_attr( $game->accent() ) . '"><span class="rbx-game-card__mono" aria-hidden="true">' . esc_html( $mono ) . '</span><h3><a href="' . esc_url( $hub ) . '">' . esc_html( $game->name() ) . '</a></h3>' . ( $lc ? '<p class="rbx-meta">' . esc_html__( 'Updated', 'rbx-data' ) . ' ' . Ui::date( substr( (string) $lc, 0, 10 ) ) . '</p>' : '' ) . ( '' !== $links ? '<ul class="rbx-game-card__links">' . $links . '</ul>' : '' ) . '</li>';
		}
		if ( '' === $out ) {
			return '';
		}
		$search = '<form class="rbx-home-search" role="search" action="' . esc_url( home_url( '/' ) ) . '" method="get"><label for="rbx-home-q">' . esc_html__( 'Search pets, crops and pages', 'rbx-data' ) . '</label><span class="rbx-home-search__row"><input type="search" id="rbx-home-q" name="s" autocomplete="off"><button type="submit" class="button">' . esc_html__( 'Search', 'rbx-data' ) . '</button></span></form>';
		$pop    = $popular ? '<p class="rbx-popular"><strong>' . esc_html__( 'Popular now:', 'rbx-data' ) . '</strong> ' . implode( ' ', $popular ) . '</p>' : '';
		// UO-49: an H2 between the page H1 and the H3 card titles.
		return $search . $pop . '<h2 class="wp-block-heading" id="games">' . esc_html__( 'Games', 'rbx-data' ) . '</h2><ul class="rbx-game-cards">' . $out . '</ul>';
	}

	/** Newest published guides across games: the children of each game's guides page. */
	private static function home_guides(): string {
		$all = array();
		foreach ( Loader::games() as $game ) {
			$idx = get_page_by_path( \RBX\Data\Content\Lang::path( $game->folder() . '/guides' ) );
			if ( ! $idx || 'publish' !== $idx->post_status ) {
				continue;
			}
			foreach ( get_pages( array( 'parent' => $idx->ID, 'post_status' => 'publish', 'sort_column' => 'post_date', 'sort_order' => 'DESC' ) ) as $p ) {
				$all[] = array( $game, $p );
			}
		}
		usort( $all, static fn( $a, $b ) => strcmp( (string) $b[1]->post_date_gmt, (string) $a[1]->post_date_gmt ) );
		$li = '';
		foreach ( array_slice( $all, 0, 6 ) as [ $game, $p ] ) {
			$li .= '<li><a href="' . esc_url( (string) get_permalink( $p ) ) . '">' . esc_html( html_entity_decode( wp_strip_all_tags( get_the_title( $p ) ), ENT_QUOTES, 'UTF-8' ) ) . '</a> <span class="rbx-meta">' . esc_html( $game->short_name() ) . '</span></li>';
		}
		// The heading comes with the list so an empty list leaves no empty section.
		return '' === $li ? '' : '<h2 class="wp-block-heading" id="guides">' . esc_html__( 'Guides', 'rbx-data' ) . '</h2><ul class="rbx-latest">' . $li . '</ul>';
	}

	/** Latest updates across games (CONT-19 item 4). */
	private static function home_latest(): string {
		$all = array();
		foreach ( Loader::games() as $game ) {
			// UO2-05: updates kept out of search (Fisch wiki-import logs, `"index": false`) are not "latest updates".
			if ( false === ( $game->entity( 'UPD' )['index'] ?? true ) ) {
				continue;
			}
			foreach ( self::ds( $game )->all( 'UPD', array( 'live', 'limited' ) ) as $u ) {
				if ( ! empty( $u['post_id'] ) && 'publish' === get_post_status( (int) $u['post_id'] ) ) {
					$all[] = array( $game, $u );
				}
			}
		}
		usort( $all, static fn( $a, $b ) => strcmp( (string) ( $b[1]['data']['release_date'] ?? '' ), (string) ( $a[1]['data']['release_date'] ?? '' ) ) );
		$li = '';
		foreach ( array_slice( $all, 0, 5 ) as [ $game, $u ] ) {
			$li .= '<li>' . Ui::link( $u ) . ' <span class="rbx-meta">' . esc_html( $game->short_name() ) . ', ' . Ui::date( (string) ( $u['data']['release_date'] ?? '' ) ) . '</span></li>';
		}
		// The heading comes with the list so an empty list leaves no empty section.
		return '' === $li ? '' : '<h2 class="wp-block-heading" id="latest-updates">' . esc_html__( 'Latest updates', 'rbx-data' ) . '</h2><ul class="rbx-latest">' . $li . '</ul>';
	}
}
