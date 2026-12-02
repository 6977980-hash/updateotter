<?php
/**
 * CPT page shells for page-bearing records (DATA-01, DATA-21, ENG-21).
 * Shells hold editorial blocks only; the importer never writes post_content.
 *
 * @package RBX\Data
 */

declare( strict_types=1 );

namespace RBX\Data\Data;

use RBX\Data\Config\Game;
use RBX\Data\Db\Records;
use RBX\Data\Gate\PageState;

defined( 'ABSPATH' ) || exit;

/**
 * Creates and updates shells; publish state follows the G-rules (DATA-20).
 */
final class Shells {

	/**
	 * @param array<string, array<string, mixed>> $states record_id => gate result.
	 * @return array<string, int> record_id => post_id for generated pages.
	 */
	public static function sync( Dataset $ds, array $states ): array {
		$game = $ds->game();
		$out  = array();
		$heal = self::dedupe( $game );
		$new  = false;
		foreach ( $game->page_entities() as $entity ) {
			$pt = (string) $game->post_type( $entity );
			foreach ( $ds->all( $entity, null ) as $id => $rec ) {
				$state   = $states[ $id ]['state'] ?? PageState::NOT_GENERATED;
				$post_id = (int) ( $heal[ $id ] ?? $rec['post_id'] ?? 0 );
				if ( ! $post_id ) {
					// The dataset may come from the object cache: ask the table, then look for a
					// shell that already carries this record, before making a new one.
					$post_id = (int) ( Records::get( (string) $id )['post_id'] ?? 0 ) ?: self::find( $pt, (string) $id );
					if ( $post_id ) {
						Records::set_post_id( (string) $id, $post_id );
						$new = true;
					}
				}
				if ( $post_id && ! get_post( $post_id ) ) {
					$post_id = 0;
				}
				if ( PageState::NOT_GENERATED === $state ) {
					if ( $post_id && 'publish' === get_post_status( $post_id ) ) {
						wp_update_post(
							array(
								'ID'          => $post_id,
								'post_status' => 'draft',
							)
						);
					}
					continue;
				}
				$title = 'UPD' === $entity ? (string) ( $rec['data']['title__en'] ?? $rec['name'] ) : (string) $rec['name'];
				$name  = $game->key() . '-' . (string) $rec['slug'];
				if ( ! $post_id ) {
					$post_id = (int) wp_insert_post(
						array(
							'post_type'      => $pt,
							'post_status'    => 'publish',
							'post_title'     => $title,
							'post_name'      => $name,
							'post_content'   => '',
							'comment_status' => 'closed',
							'ping_status'    => 'closed',
							'post_author'    => self::author_id(),
							'meta_input'     => array(
								'_rbx_record_id' => $id,
								'_rbx_game'      => $game->key(),
								'_rbx_entity'    => $entity,
							),
						),
						true
					);
					if ( $post_id ) {
						Records::set_post_id( (string) $id, $post_id );
						$new = true;
					}
				} else {
					$p = get_post( $post_id );
					if ( $p && ( $p->post_title !== $title || $p->post_name !== $name || 'publish' !== $p->post_status ) ) {
						wp_update_post(
							array(
								'ID'          => $post_id,
								'post_title'  => $title,
								'post_name'   => $name,
								'post_status' => 'publish',
							)
						);
					}
				}
				if ( $post_id ) {
					$out[ $id ] = $post_id;
				}
			}
		}
		if ( $new || $heal ) {
			Repository::forget( $game );
		}
		return $out;
	}

	/** A shell (not in the trash) that already carries this record ID, oldest first. */
	private static function find( string $pt, string $record_id ): int {
		global $wpdb;
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery
		return (int) $wpdb->get_var( $wpdb->prepare( "SELECT p.ID FROM {$wpdb->posts} p JOIN {$wpdb->postmeta} m ON m.post_id = p.ID AND m.meta_key = '_rbx_record_id' WHERE p.post_type = %s AND p.post_status <> 'trash' AND m.meta_value = %s ORDER BY p.ID LIMIT 1", $pt, $record_id ) );
	}

	/**
	 * Two shells for one record (the second gets "{name}-2" from WordPress, so the record's links
	 * 404): keeps the shell with the clean name, points the record at it with the gate meta of
	 * the shell it used, and moves the others to the trash. Safe to run every time.
	 *
	 * @return array<string, int> record_id => kept post_id, for records that changed.
	 */
	public static function dedupe( Game $game ): array {
		global $wpdb;
		$out = array();
		foreach ( $game->page_entities() as $entity ) {
			$pt = (string) $game->post_type( $entity );
			// phpcs:ignore WordPress.DB.DirectDatabaseQuery
			$rows = $wpdb->get_results( $wpdb->prepare( "SELECT m.meta_value AS rid, GROUP_CONCAT(p.ID ORDER BY p.ID) AS ids FROM {$wpdb->posts} p JOIN {$wpdb->postmeta} m ON m.post_id = p.ID AND m.meta_key = '_rbx_record_id' WHERE p.post_type = %s AND p.post_status <> 'trash' GROUP BY m.meta_value HAVING COUNT(*) > 1", $pt ), ARRAY_A );
			foreach ( (array) $rows as $row ) {
				$rid = (string) $row['rid'];
				$rec = Records::get( $rid );
				if ( null === $rec || empty( $rec['slug'] ) ) {
					continue;
				}
				$ids  = array_map( 'intval', explode( ',', (string) $row['ids'] ) );
				$name = $game->key() . '-' . (string) $rec['slug'];
				$keep = 0;
				foreach ( $ids as $pid ) {
					if ( get_post_field( 'post_name', $pid ) === $name ) {
						$keep = $pid;
						break;
					}
				}
				$cur  = (int) $rec['post_id'];
				$keep = $keep ?: ( in_array( $cur, $ids, true ) ? $cur : $ids[0] );
				if ( $cur !== $keep ) {
					if ( $cur && get_post( $cur ) ) {
						foreach ( array( '_rbx_page_state', '_rbx_gate_reasons', '_rbx_page_last_verified', '_rbx_gate_notes', '_rbx_last_changed', '_rbx_was_indexed' ) as $k ) {
							$v = get_post_meta( $cur, $k, true );
							if ( '' !== $v ) {
								update_post_meta( $keep, $k, $v );
							}
						}
					}
					Records::set_post_id( $rid, $keep );
				}
				foreach ( $ids as $pid ) {
					if ( $pid !== $keep ) {
						wp_trash_post( $pid );
					}
				}
				$out[ $rid ] = $keep;
				\RBX\Data\Log\ErrorLog::add( 'gate', 'Duplicate shells for ' . $rid . ': kept ' . $keep . ', trashed ' . implode( ', ', array_diff( $ids, array( $keep ) ) ) );
			}
		}
		return $out;
	}

	/** Shells are bylined to the site's default author (CONT-41): the first administrator. */
	private static function author_id(): int {
		$id = (int) get_option( 'rbx_default_author', 0 );
		if ( $id && get_userdata( $id ) ) {
			return $id;
		}
		$admins = get_users(
			array(
				'role'    => 'administrator',
				'number'  => 1,
				'orderby' => 'ID',
				'fields'  => 'ID',
			)
		);
		return (int) ( $admins[0] ?? get_current_user_id() );
	}
}
