<?php
/**
 * Thin update rule (audit 2026-12-08 UO2-21): PageState::thin_update() with the SAE config.
 * Run: php modules/rbx-data/tests/thin-update.test.php
 *
 * @package RBX\Data
 */

declare( strict_types=1 );

define( 'ABSPATH', __DIR__ );
require dirname( __DIR__ ) . '/includes/Data/Dataset.php';
require dirname( __DIR__ ) . '/includes/Gate/PageState.php';

use RBX\Data\Gate\PageState;

$cfg = json_decode( (string) file_get_contents( dirname( __DIR__ ) . '/games/sae.json' ), true );
$def = $cfg['entities']['UPD'];
$fsh = json_decode( (string) file_get_contents( dirname( __DIR__ ) . '/games/fisch.json' ), true )['entities']['UPD'];

$fail  = 0;
$check = static function ( string $name, bool $got, bool $want ) use ( &$fail ): void {
	if ( $got !== $want ) {
		++$fail;
		echo "FAIL: $name (got " . var_export( $got, true ) . ")\n";
	}
};
$words = static fn( int $n ): string => trim( str_repeat( 'word ', $n ) );

$check( 'SAE config has the rule', ! empty( $def['thin_update']['min_items'] ) && ! empty( $def['thin_update']['min_summary_words'] ), true );
$check( '1 item, short summary (Update 5)', PageState::thin_update( $def, 1, $words( 52 ) ), true );
$check( '8 items, short summary (Halloween Part 2)', PageState::thin_update( $def, 8, $words( 87 ) ), true );
$check( '9 items, short summary', PageState::thin_update( $def, 9, $words( 60 ) ), true );
$check( '10 items is enough', PageState::thin_update( $def, 10, $words( 40 ) ), false );
$check( '20 items (Update 7)', PageState::thin_update( $def, 20, $words( 59 ) ), false );
$check( 'long summary is enough', PageState::thin_update( $def, 1, $words( 150 ) ), false );
$check( 'HTML tags are not words', PageState::thin_update( $def, 1, '<p>' . $words( 149 ) . '</p>' ), true );
$check( 'no rule, never thin', PageState::thin_update( array(), 0, '' ), false );
$check( 'Fisch updates are out of search by scope (index false)', false === ( $fsh['index'] ?? true ), true );

echo $fail ? "$fail thin-update checks failed\n" : "thin-update rule: all checks pass\n";
exit( $fail ? 1 : 0 );
