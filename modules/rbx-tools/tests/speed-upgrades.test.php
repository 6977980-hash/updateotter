<?php
/**
 * Treadmill and trail optimizer: SpeedUpgrades::compute() and texts() against the vectors that
 * speed-upgrades-make-vectors.mjs writes with the JS twin from the real CSVs.
 * Run: node modules/rbx-tools/tests/speed-upgrades-make-vectors.mjs /tmp/upg.json && php modules/rbx-tools/tests/speed-upgrades.test.php /tmp/upg.json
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
require dirname( __DIR__ ) . '/includes/Goal.php';
require dirname( __DIR__ ) . '/includes/SpeedUpgrades.php';

$v    = json_decode( (string) file_get_contents( $argv[1] ?? '' ), true );
$fail = 0;
// JSON turns whole floats into ints; compare numbers by value.
$same = static function ( $a, $b ) use ( &$same ): bool {
	if ( is_array( $a ) && is_array( $b ) ) {
		if ( array_keys( $a ) !== array_keys( $b ) ) {
			return false;
		}
		foreach ( $a as $k => $x ) {
			if ( ! $same( $x, $b[ $k ] ) ) {
				return false;
			}
		}
		return true;
	}
	if ( ( is_int( $a ) || is_float( $a ) ) && ( is_int( $b ) || is_float( $b ) ) ) {
		return abs( (float) $a - (float) $b ) <= 1e-9 * max( 1.0, abs( (float) $a ) );
	}
	return $a === $b;
};
$data = $v['data'];
foreach ( array( 'treadmills', 'trails', 'zones' ) as $k ) {
	foreach ( $data[ $k ] as $i => $row ) {
		foreach ( array( 'step', 'mult', 'price', 'speed' ) as $f ) {
			if ( isset( $row[ $f ] ) ) {
				$data[ $k ][ $i ][ $f ] = (float) $row[ $f ];
			}
		}
	}
}
foreach ( $v['cases'] as $c ) {
	$in = $c['in'];
	$r  = \RBX\Tools\SpeedUpgrades::compute( $data, (float) $in['cash'], (float) $in['speed'], (int) $in['tm'], (int) $in['tr'], (int) $in['target'], null === $in['income'] ? null : (float) $in['income'] );
	if ( ! $same( json_decode( (string) json_encode( $r ), true ), $c['expect'] ) ) {
		++$fail;
		echo 'FAIL compute ', json_encode( $in ), "\n", json_encode( $r ), "\n", json_encode( $c['expect'] ), "\n";
		continue;
	}
	$x = \RBX\Tools\SpeedUpgrades::texts( $data, $r, $v['t'], 'en', null, null === $in['spm'] ? null : (float) $in['spm'] );
	if ( $x !== $c['texts'] ) {
		++$fail;
		echo 'FAIL texts ', json_encode( $in ), "\n", json_encode( $x ), "\n", json_encode( $c['texts'] ), "\n";
	}
}
echo count( $v['cases'] ) - $fail, '/', count( $v['cases'] ), " treadmill and trail cases pass\n";
exit( $fail ? 1 : 0 );
