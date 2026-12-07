<?php
/**
 * The terms of one taxonomy of one post (#116: categories, tags): the ids, in the order WordPress
 * gives them. Id: "<post_id>|<taxonomy>".
 */

namespace Synenia\Journal\Targets;

use Synenia\Journal\Target_Type;
use WP_Error;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

final class Post_Terms_Target implements Target_Type {

	public function type(): string {
		return 'post_terms';
	}

	private static function split( string $id ): array {
		$parts = explode( '|', $id, 2 );
		return array( (int) $parts[0], (string) ( $parts[1] ?? '' ) );
	}

	public function snapshot( string $id ): ?array {
		list( $post_id, $taxonomy ) = self::split( $id );
		if ( ! get_post( $post_id ) || ! taxonomy_exists( $taxonomy ) ) {
			return null;
		}
		$ids = wp_get_object_terms( $post_id, $taxonomy, array( 'fields' => 'ids' ) );
		return array( 'ids' => is_wp_error( $ids ) ? array() : array_map( 'intval', $ids ) );
	}

	public function restore( string $id, ?array $state ) {
		list( $post_id, $taxonomy ) = self::split( $id );
		if ( ! get_post( $post_id ) ) {
			return new WP_Error( 'synenia_restore_failed', 'Post ' . $post_id . ' no longer exists.' );
		}
		$done = wp_set_object_terms( $post_id, null === $state ? array() : array_map( 'intval', (array) ( $state['ids'] ?? array() ) ), $taxonomy );
		return is_wp_error( $done ) ? $done : true;
	}

	public function runs_php( string $id ): bool {
		return false;
	}

	public function label( string $id ): string {
		list( $post_id, $taxonomy ) = self::split( $id );
		return '#' . $post_id . ' ' . $taxonomy;
	}
}
