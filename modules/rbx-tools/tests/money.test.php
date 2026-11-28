<?php
/**
 * Fisch money spots: MoneySpots::compute() against the vectors written by money-make-vectors.py from
 * the real CSVs, the same vectors money-spots.js is tested with.
 * Run: python3 modules/rbx-tools/tests/money-make-vectors.py /tmp/money-vectors.json && php modules/rbx-tools/tests/money.test.php /tmp/money-vectors.json
 *
 * @package RBX\Tools
 */

declare( strict_types=1 );

define( 'ABSPATH', __DIR__ );
require dirname( __DIR__ ) . '/includes/CatchFinder.php';
require dirname( __DIR__ ) . '/includes/MoneySpots.php';

$v    = json_decode( (string) file_get_contents( $argv[1] ?? '' ), true );
$fail = 0;
foreach ( $v['cases'] as $c ) {
	$r    = \RBX\Tools\MoneySpots::compute( $v['data'], $c['pick'] );
	$rows = array_map(
		static fn( $x ) => array(
			'spot'    => $x['spot'],
			'n'       => $x['n'],
			'blocked' => $x['blocked'],
			'steady'  => null === $x['steady'] ? null : (float) $x['steady'],
			'top'     => $x['top'],
			'topv'    => null === $x['topv'] ? null : (float) $x['topv'],
		),
		$r['rows']
	);
	$got  = array(
		'spots'  => array_column( $r['rows'], 'spot' ),
		'rows'   => array_slice( $rows, 0, 12 ),
		'steady' => $r['steady'],
		'top'    => $r['top'],
	);
	$want = $c['expect'];
	foreach ( $want['rows'] as &$x ) {
		$x['steady'] = null === $x['steady'] ? null : (float) $x['steady'];
		$x['topv']   = null === $x['topv'] ? null : (float) $x['topv'];
	}
	unset( $x );
	if ( $got !== $want ) {
		++$fail;
		echo 'FAIL ', json_encode( $c['pick'] ), "\n", json_encode( array_slice( $got['rows'], 0, 3 ) ), "\n", json_encode( array_slice( $want['rows'], 0, 3 ) ), "\n";
	}
}
echo count( $v['cases'] ) - $fail, '/', count( $v['cases'] ), " money spot cases pass\n";
exit( $fail ? 1 : 0 );
