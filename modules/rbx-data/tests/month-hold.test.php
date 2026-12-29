<?php
/**
 * Codes title month hold (Ali 2026-12-29): Seo::held_month() with the entries in content/seo.json.
 * Run: php modules/rbx-data/tests/month-hold.test.php
 *
 * @package RBX\Data
 */

declare( strict_types=1 );

define( 'ABSPATH', __DIR__ );
require dirname( __DIR__ ) . '/includes/Render/Seo.php';

use RBX\Data\Render\Seo;

$fail  = 0;
$check = static function ( string $name, string $got, string $want ) use ( &$fail ): void {
	if ( $got !== $want ) {
		++$fail;
		echo "FAIL: $name (got $got, want $want)\n";
	}
};
$t    = static fn( string $d ): int => (int) strtotime( $d . ' UTC' );
$run  = static fn( string $check, $hold, string $now ): string => gmdate( 'Y-m', Seo::held_month( $t( $check ), $hold, $t( $now ) ) );
$hold = array( 'month' => '2026-12', 'until' => '2027-01-15' );

$check( 'December check, December', $run( '2026-12-29 12:00', $hold, '2026-12-29 20:00' ), '2026-12' );
$check( 'January check is held', $run( '2027-01-01 12:00', $hold, '2027-01-01 13:00' ), '2026-12' );
$check( 'held until the last second', $run( '2027-01-14 12:00', $hold, '2027-01-14 23:59:59' ), '2026-12' );
$check( 'released on the until date', $run( '2027-01-15 12:00', $hold, '2027-01-15 00:00' ), '2027-01' );
$check( 'an older check is never moved forward', $run( '2026-11-20 12:00', $hold, '2026-12-29 20:00' ), '2026-11' );
$check( 'no hold', $run( '2027-01-01 12:00', null, '2027-01-01 13:00' ), '2027-01' );
$check( 'broken hold is ignored', $run( '2027-01-01 12:00', array( 'month' => 'soon' ), '2027-01-01 13:00' ), '2027-01' );

// Every hold in seo.json must be well formed and sit on a {month} title.
foreach ( json_decode( (string) file_get_contents( dirname( __DIR__, 3 ) . '/content/seo.json' ), true ) as $key => $e ) {
	if ( isset( $e['month_hold'] ) ) {
		$ok = preg_match( '/^\d{4}-\d{2}$/', $e['month_hold']['month'] ?? '' ) && preg_match( '/^\d{4}-\d{2}-\d{2}$/', $e['month_hold']['until'] ?? '' ) && str_contains( $e['title'], '{month}' );
		$check( "seo.json $key month_hold", $ok ? 'ok' : 'bad', 'ok' );
	}
}

echo $fail ? "$fail failed\n" : "month hold: all passed\n";
exit( $fail ? 1 : 0 );
