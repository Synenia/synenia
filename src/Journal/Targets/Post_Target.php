<?php
/**
 * Posts of any type: the main columns. Undoing a creation moves the post to the trash.
 */

namespace Synenia\Journal\Targets;

use Synenia\Journal\Target_Type;
use WP_Error;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

final class Post_Target implements Target_Type {

	const FIELDS = array( 'post_title', 'post_content', 'post_excerpt', 'post_status', 'post_name', 'post_parent', 'menu_order', 'post_author', 'post_date', 'post_date_gmt' );

	public function type(): string {
		return 'post';
	}

	public function snapshot( string $id ): ?array {
		$post = get_post( (int) $id, ARRAY_A );
		if ( ! $post ) {
			return null;
		}
		$state = array();
		foreach ( self::FIELDS as $field ) {
			$state[ $field ] = (string) $post[ $field ];
		}
		return $state;
	}

	public function restore( string $id, ?array $state ) {
		if ( null === $state ) {
			return wp_trash_post( (int) $id ) ? true : new WP_Error( 'synenia_restore_failed', 'Could not trash post ' . $id );
		}
		if ( ! get_post( (int) $id ) ) {
			return new WP_Error( 'synenia_restore_failed', 'Post ' . $id . ' no longer exists.' );
		}
		$result = wp_update_post( wp_slash( array_merge( array( 'ID' => (int) $id ), $state ) ), true );
		return is_wp_error( $result ) ? $result : true;
	}

	public function runs_php( string $id ): bool {
		return false;
	}

	public function label( string $id ): string {
		$title = get_the_title( (int) $id );
		return '#' . $id . ( '' !== $title ? ' ' . $title : '' );
	}
}
