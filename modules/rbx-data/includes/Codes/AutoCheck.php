<?php
/**
 * Daily automatic codes check (audit 2026-12-08 UO2-07).
 *
 * The Roblox notifier polls the official games API every 15 minutes. Once a day, for a game whose
 * config has `codes_auto_check: true`, this reads the official game description from that same
 * response. When it mentions no codes, a row goes into the codes check log, so the codes page
 * says when we last looked. When it does mention codes, nothing is logged (the date stays honest)
 * and the site owner gets an alert to look at it; new codes are added through the data files.
 *
 * @package RBX\Data
 */

declare( strict_types=1 );

namespace RBX\Data\Codes;

use RBX\Data\Config\Game;

defined( 'ABSPATH' ) || exit;

final class AutoCheck {

	public const OPTION = 'rbx_codes_auto_check';

	/** Words that mean the description talks about codes. */
	public const PATTERN = '/\b(codes?|redeem)\b/i';

	/**
	 * @param mixed                $game Game from the notifier (RBX\Data\Config\Game).
	 * @param array<string, mixed> $g    One parsed game from the Roblox games API.
	 */
	public static function polled( $game, $g ): void {
		if ( ! $game instanceof Game || ! is_array( $g ) || empty( $game->raw()['codes_auto_check'] ) || ! array_key_exists( 'description', $g ) ) {
			return;
		}
		$today = gmdate( 'Y-m-d' );
		$done  = (array) get_option( self::OPTION, array() );
		if ( ( $done[ $game->key() ] ?? '' ) === $today ) {
			return;
		}
		$done[ $game->key() ] = $today;
		update_option( self::OPTION, $done, false );

		$verdict = self::verdict( (string) $g['description'] );
		if ( 'mentions_codes' === $verdict ) {
			if ( class_exists( '\RBX\Notifier\Alerts\Dispatcher' ) ) {
				\RBX\Notifier\Alerts\Dispatcher::system(
					'codes_mention_' . $game->key(),
					/* translators: %s: game name */
					sprintf( __( '%s: the Roblox game description mentions codes', 'rbx-data' ), $game->name() ),
					__( 'Check the game page for new codes and add them to the codes data. The codes page keeps its last check date until then.', 'rbx-data' )
				);
			}
			return;
		}
		$active = 0;
		if ( $game->entity( 'COD' ) ) {
			foreach ( \RBX\Data\Data\Repository::dataset( $game )->all( 'COD', array( 'live' ) ) as $c ) {
				$active += 'active' === ( $c['data']['code_status'] ?? '' ) ? 1 : 0;
			}
		}
		CheckLog::add(
			$game,
			array(
				'checked_on'       => gmdate( 'Y-m-d H:i:s' ),
				'checked_by'       => 'UpdateOtter auto check',
				'channels_checked' => 'Roblox game page description (games API)',
				'result'           => $active ? 'no_change' : 'no_codes',
				'note'             => 'The official game description mentions no codes.',
			),
			false // A date-only change is not worth an IndexNow ping every day.
		);
		\RBX\Data\Cache\Purge::game( $game );
	}

	/** 'no_codes' or 'mentions_codes'. Pure, for the test. */
	public static function verdict( string $description ): string {
		return preg_match( self::PATTERN, $description ) ? 'mentions_codes' : 'no_codes';
	}
}
