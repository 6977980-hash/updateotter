<?php
/**
 * Day-one index rule (Ali 2026-12-07): PageState::day_one_ok() against the real SAE CSVs and a few
 * made-up records. Run: php modules/rbx-data/tests/day-one.test.php
 *
 * @package RBX\Data
 */

declare( strict_types=1 );

define( 'ABSPATH', __DIR__ );
require dirname( __DIR__ ) . '/includes/Data/Dataset.php';
require dirname( __DIR__ ) . '/includes/Gate/PageState.php';

use RBX\Data\Gate\PageState;

$root = dirname( __DIR__, 3 );
$cfg  = json_decode( (string) file_get_contents( dirname( __DIR__ ) . '/games/sae.json' ), true );
$def  = $cfg['entities']['PET'];

/** @return array<string, array<string, mixed>> id => record shaped like Dataset records. */
$load = static function ( string $file, string $entity ): array {
	$fh   = fopen( $file, 'r' );
	$head = fgetcsv( $fh, null, ',', '"', '' );
	$out  = array();
	while ( ( $row = fgetcsv( $fh, null, ',', '"', '' ) ) !== false ) {
		$r                = array_combine( $head, $row );
		$out[ $r['id'] ] = array(
			'id'     => $r['id'],
			'entity' => $entity,
			'status' => $r['status'],
			'data'   => $r,
		);
	}
	return $out;
};
$pets = $load( $root . '/data/sae/pets.csv', 'PET' );
$upds = $load( $root . '/data/sae/updates.csv', 'UPD' );

$fail  = 0;
$check = static function ( string $name, bool $got, bool $want ) use ( &$fail ): void {
	if ( $got !== $want ) {
		++$fail;
		echo "FAIL: $name (got " . var_export( $got, true ) . ")\n";
	}
};

// Real data: the Alien Planet, Stormlands and Tundra pets qualify; nothing older does.
$yes = array();
foreach ( $pets as $id => $p ) {
	if ( '' !== trim( (string) $p['data']['notes__en'] ) ) {
		continue;
	}
	if ( PageState::day_one_ok( $def, $p, $upds[ $p['data']['added_in_update'] ] ?? null ) ) {
		$yes[] = $id;
	}
}
foreach ( array( 'SAE-PET-0266', 'SAE-PET-0273', 'SAE-PET-0274', 'SAE-PET-0282', 'SAE-PET-0288', 'SAE-PET-0289' ) as $id ) {
	$check( "real $id qualifies", in_array( $id, $yes, true ), true );
}
foreach ( $yes as $id ) {
	$rel = (string) $upds[ $pets[ $id ]['data']['added_in_update'] ]['data']['release_date'];
	$check( "real $id update is new enough ($rel)", $rel >= $def['day_one_index']['from'], true );
}
$check( 'real Voidseer-era pet (UPD-0002) does not qualify', in_array( 'SAE-PET-0232', $yes, true ), false );

// Made-up records.
$upd = array( 'entity' => 'UPD', 'status' => 'live', 'data' => array( 'release_date' => '2026-12-12' ) );
$pet = array( 'entity' => 'PET', 'status' => 'live', 'data' => array( 'rarity_id' => 'SAE-RAR-0010', 'base_income_per_s' => '30000000000' ) );
$with = static function ( array $rec, string $f, $v ): array {
	$rec['data'][ $f ] = $v;
	return $rec;
};
$check( 'complete new pet', PageState::day_one_ok( $def, $pet, $upd ), true );
$check( 'limited new pet', PageState::day_one_ok( $def, array( 'status' => 'limited' ) + $pet, $upd ), true );
$check( 'no rarity', PageState::day_one_ok( $def, $with( $pet, 'rarity_id', '' ), $upd ), false );
$check( 'no income', PageState::day_one_ok( $def, $with( $pet, 'base_income_per_s', '' ), $upd ), false );
$check( 'income 0', PageState::day_one_ok( $def, $with( $pet, 'base_income_per_s', '0' ), $upd ), false );
$check( 'no update', PageState::day_one_ok( $def, $pet, null ), false );
$check( 'old update', PageState::day_one_ok( $def, $pet, array( 'data' => array( 'release_date' => '2026-10-25' ) ) + $upd ), false );
$check( 'draft update', PageState::day_one_ok( $def, $pet, array( 'status' => 'draft' ) + $upd ), false );
$check( 'removed pet', PageState::day_one_ok( $def, array( 'status' => 'removed_from_game' ) + $pet, $upd ), false );
$check( 'entity without the rule', PageState::day_one_ok( array(), $pet, $upd ), false );

echo $fail ? "$fail day-one checks failed\n" : "day-one rule: all checks pass (" . count( $yes ) . " SAE pets qualify)\n";
exit( $fail ? 1 : 0 );
