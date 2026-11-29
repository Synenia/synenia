<?php
/**
 * One meta key of one post: all its raw values, in order. Id: "<post_id>|<meta_key>".
 */

namespace Synenia\Journal\Targets;

use Synenia\Journal\Target_Type;
use WP_Error;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

final class Post_Meta_Target implements Target_Type {

	public function type(): string {
		return 'post_meta';
	}

	private static function split( string $id ): array {
		$parts = explode( '|', $id, 2 );
		return array( (int) $parts[0], (string) ( $parts[1] ?? '' ) );
	}

	public function snapshot( string $id ): ?array {
		global $wpdb;
		list( $post_id, $key ) = self::split( $id );
		$values                = $wpdb->get_col( $wpdb->prepare( "SELECT meta_value FROM {$wpdb->postmeta} WHERE post_id = %d AND meta_key = %s ORDER BY meta_id", $post_id, $key ) );
		return $values ? array( 'values' => array_map( 'strval', $values ) ) : null;
	}

	public function restore( string $id, ?array $state ) {
		global $wpdb;
		list( $post_id, $key ) = self::split( $id );
		$wpdb->delete( $wpdb->postmeta, array( 'post_id' => $post_id, 'meta_key' => $key ) ); // phpcs:ignore
		foreach ( null === $state ? array() : $state['values'] as $value ) {
			if ( false === $wpdb->insert( $wpdb->postmeta, array( 'post_id' => $post_id, 'meta_key' => $key, 'meta_value' => $value ) ) ) { // phpcs:ignore
				return new WP_Error( 'synenia_restore_failed', 'Could not restore meta ' . $key . ' of post ' . $post_id );
			}
		}
		wp_cache_delete( $post_id, 'post_meta' );
		return true;
	}

	public function runs_php( string $id ): bool {
		return false;
	}

	public function label( string $id ): string {
		list( $post_id, $key ) = self::split( $id );
		return '#' . $post_id . ' ' . $key;
	}
}
