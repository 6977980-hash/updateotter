<?php
/**
 * Speed calculator, server side: the same event-zone cases as speed.test.mjs, so the first HTML
 * and the JS output agree.
 * Run: php modules/rbx-tools/tests/speed.test.php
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
require dirname( __DIR__ ) . '/includes/SpeedCalculator.php';

use RBX\Tools\SpeedCalculator;

$t      = SpeedCalculator::strings();
$alien  = array( 'name' => 'Alien Planet', 'speed' => 150e9, 'event' => false );
$tundra = array( 'name' => 'Tundra (event)', 'speed' => 300e9, 'event' => true );
$data   = array(
	'zones' => array( array( 'name' => 'Forest', 'speed' => 0.0, 'event' => false ), $alien, $tundra ),
	'eggs'  => array(),
);
$cases  = array(
	array( $alien, 149.99e9, $t['no'] ),
	array( $alien, 150e9, $t['yes'] ),
);
foreach ( array( 0.0, 10000.0, 299.99e9, 300e9, 400e9 ) as $speed ) {
	$cases[] = array( $tundra, $speed, $t['event'] );
}
$fail = 0;
foreach ( $cases as list( $zone, $speed, $want ) ) {
	$got = SpeedCalculator::zone_reach( $zone, $speed, $t );
	if ( $got !== $want ) {
		++$fail;
		echo "FAIL {$zone['name']} at $speed: got '$got', want '$want'\n";
	}
}
$r = SpeedCalculator::compute( $data, 400e9 );
if ( 'Alien Planet' !== $r['far'] || null !== $r['next'] ) {
	++$fail;
	echo "FAIL compute(): an event zone is the farthest or the next biome\n";
}
echo $fail ? "$fail failed\n" : 'speed calculator (PHP): all ' . ( count( $cases ) + 1 ) . " checks pass\n";
exit( $fail ? 1 : 0 );
