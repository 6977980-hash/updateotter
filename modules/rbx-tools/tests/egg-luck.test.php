<?php
/**
 * Egg luck PHP twin (Phase 6 trip time + the odds helpers): the same cases as egg-luck.test.mjs.
 * Run: php modules/rbx-tools/tests/egg-luck.test.php
 *
 * @package RBX\Tools
 */

declare( strict_types=1 );

define( 'ABSPATH', __DIR__ );
if ( ! function_exists( '__' ) ) {
	function __( string $s, string $d = '' ): string { // phpcs:ignore
		return $s;
	}
}
require dirname( __DIR__, 2 ) . '/rbx-data/includes/Format/Number.php';
require dirname( __DIR__ ) . '/includes/EggLuck.php';

use RBX\Tools\EggLuck as L;

$fail = 0;
$eq   = static function ( $got, $want, string $what ) use ( &$fail ): void {
	$ok = ( is_float( $got ) || is_int( $got ) ) && ( is_float( $want ) || is_int( $want ) ) ? abs( $got - $want ) < 1e-9 : $got === $want;
	if ( ! $ok ) {
		++$fail;
		echo "FAIL $what: got " . var_export( $got, true ) . ', want ' . var_export( $want, true ) . "\n";
	}
};
$t = array(
	'never'         => 'Never',
	'time_min'      => '%s min',
	'time_hour_one' => '1 hour',
	'time_hours'    => '%s hours',
);

$eq( L::spawns( 1 / 450, 0.5 ), 312, 'spawns 50' );
$eq( L::spawns( 1 / 450, 0.9 ), 1036, 'spawns 90' );
$eq( L::spawns( 1 / 450, 0.99 ), 2071, 'spawns 99' );
$eq( L::spawns( 0.0, 0.5 ), null, 'spawns never' );

$eq( L::trip_ok( '' ), null, 'trip empty' );
$eq( L::trip_ok( '20' ), 20.0, 'trip 20' );
$eq( L::trip_ok( '12.5' ), 12.5, 'trip 12.5' );
$eq( L::trip_ok( '0.5' ), null, 'trip too small' );
$eq( L::trip_ok( '4000' ), null, 'trip too big' );
$eq( L::trip_ok( 'abc' ), null, 'trip text' );

$eq( L::hours( 1036, 20.0 ), 1036 * 20 / 3600, 'hours' );
$eq( L::hours( null, 20.0 ), null, 'hours never' );
$eq( L::hours( 100, null ), null, 'hours no trip' );

$h = static fn( ?int $n, ?float $s ): string => L::time_text( L::hours( $n, $s ), $n, $t, 'en' );
$eq( $h( 1036, 20.0 ), '5.8 hours', 'text 1036x20' );
$eq( $h( 312, 20.0 ), '1.7 hours', 'text 312x20' );
$eq( $h( 100, 20.0 ), '33 min', 'text 100x20' );
$eq( $h( 1, 1.0 ), '1 min', 'text 1x1' );
$eq( $h( 180, 20.0 ), '1 hour', 'text 180x20' );
$eq( $h( 178, 20.0 ), '59 min', 'text 178x20' );
$eq( $h( 100000, 30.0 ), '833.3 hours', 'text big' );
$eq( L::time_text( null, 500, $t, 'en' ), '—', 'text no trip' );
$eq( L::time_text( null, null, $t, 'en' ), 'Never', 'text never' );

echo 0 === $fail ? "ok\n" : "$fail failed\n";
exit( $fail ? 1 : 0 );
