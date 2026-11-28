<?php
/**
 * Fisch rod picker: RodPicker::build() and compute() against the vectors written by
 * rods-make-vectors.py from the real rods.csv, the same vectors rod-picker.js is tested with.
 * Run: python3 modules/rbx-tools/tests/rods-make-vectors.py /tmp/rods-vectors.json && php modules/rbx-tools/tests/rods.test.php /tmp/rods-vectors.json
 *
 * @package RBX\Tools
 */

declare( strict_types=1 );

define( 'ABSPATH', __DIR__ );
require dirname( __DIR__ ) . '/includes/RodPicker.php';

$v    = json_decode( (string) file_get_contents( $argv[1] ?? '' ), true );
$fail = 0;
$data = \RBX\Tools\RodPicker::build( $v['raw'] );
if ( $data['pool'] !== $v['data']['pool'] || count( $data['rods'] ) !== count( $v['data']['rods'] ) ) {
	++$fail;
	echo "FAIL build: pool or rod count differs\n";
}
foreach ( $v['data']['rods'] as $i => $want ) {
	foreach ( $want['g'] as $goal => $score ) {
		$got = array_key_exists( $goal, $data['rods'][ $i ]['g'] ?? array() ) ? $data['rods'][ $i ]['g'][ $goal ] : 'missing';
		if ( 'missing' === $got || ( null === $score ) !== ( null === $got ) || ( null !== $score && abs( $got - $score ) > 1e-12 ) ) {
			++$fail;
			echo 'FAIL build ', $want['name'], ' ', $goal, ': ', json_encode( $got ), ' vs ', json_encode( $score ), "\n";
		}
	}
}
foreach ( $v['cases'] as $c ) {
	$r   = \RBX\Tools\RodPicker::compute( $v['data'], $c['pick'] );
	$got = array(
		'best' => $r['best'],
		'top'  => $r['top'],
		'next' => $r['next'],
		'need' => $r['need'],
		'keep' => $r['keep'],
		'left' => $r['left'],
	);
	$want = $c['expect'];
	$want['need'] = (float) $want['need'];
	if ( $got !== $want ) {
		++$fail;
		echo 'FAIL ', json_encode( $c['pick'] ), "\n", json_encode( $got ), "\n", json_encode( $want ), "\n";
	}
}
echo count( $v['cases'] ) - $fail, '/', count( $v['cases'] ), " rod picker cases pass\n";
exit( $fail ? 1 : 0 );
