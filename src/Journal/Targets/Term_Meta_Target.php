<?php
/**
 * One meta key of one term: all its raw values, in order (#119: the translations of the strings of
 * Polylang live in a meta of the term of each language). Id: "<term_id>|<meta_key>".
 */

namespace Synenia\Journal\Targets;

use Synenia\Journal\Target_Type;
use WP_Error;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

final class Term_Meta_Target implements Target_Type {

	public function type(): string {
		return 'term_meta';
	}

	private static function split( string $id ): array {
		$parts = explode( '|', $id, 2 );
		return array( (int) $parts[0], (string) ( $parts[1] ?? '' ) );
	}

	public function snapshot( string $id ): ?array {
		global $wpdb;
		list( $term_id, $key ) = self::split( $id );
		$values                = $wpdb->get_col( $wpdb->prepare( "SELECT meta_value FROM {$wpdb->termmeta} WHERE term_id = %d AND meta_key = %s ORDER BY meta_id", $term_id, $key ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery
		return $values ? array( 'values' => array_map( 'strval', $values ) ) : null;
	}

	public function restore( string $id, ?array $state ) {
		global $wpdb;
		list( $term_id, $key ) = self::split( $id );
		$wpdb->delete( $wpdb->termmeta, array( 'term_id' => $term_id, 'meta_key' => $key ) ); // phpcs:ignore
		foreach ( null === $state ? array() : $state['values'] as $value ) {
			if ( false === $wpdb->insert( $wpdb->termmeta, array( 'term_id' => $term_id, 'meta_key' => $key, 'meta_value' => $value ) ) ) { // phpcs:ignore
				return new WP_Error( 'synenia_restore_failed', 'Could not restore meta ' . $key . ' of term ' . $term_id );
			}
		}
		wp_cache_delete( $term_id, 'term_meta' );
		return true;
	}

	public function runs_php( string $id ): bool {
		return false;
	}

	public function label( string $id ): string {
		list( $term_id, $key ) = self::split( $id );
		$term = get_term( $term_id );
		return ( $term && ! is_wp_error( $term ) ? $term->name : '#' . $term_id ) . ' ' . $key;
	}
}
