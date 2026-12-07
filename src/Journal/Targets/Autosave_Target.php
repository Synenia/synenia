<?php
/**
 * The autosave of one user for one post (#177), id "post|user": the change of the AI to a
 * published page. Undo writes back what it held before when that was the change of the AI still
 * waiting; otherwise (created by the call, behind the page, or a person's) it removes it.
 */

namespace Synenia\Journal\Targets;

use Synenia\Journal\Target_Type;
use WP_Error;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

final class Autosave_Target implements Target_Type {

	const FIELDS = array( 'post_title', 'post_content', 'post_excerpt' );

	public function type(): string {
		return 'autosave';
	}

	/** @return array{0: int, 1: int} Post and user of an id "post|user". Pure. */
	public static function parse( string $id ): array {
		$parts = explode( '|', $id );
		return array( (int) ( $parts[0] ?? 0 ), (int) ( $parts[1] ?? 0 ) );
	}

	private static function autosave( string $id ): ?\WP_Post {
		list( $post_id, $user_id ) = self::parse( $id );
		if ( $post_id <= 0 || $user_id <= 0 ) {
			return null;
		}
		$autosave = wp_get_post_autosave( $post_id, $user_id );
		return $autosave instanceof \WP_Post ? $autosave : null;
	}

	public function snapshot( string $id ): ?array {
		$autosave = self::autosave( $id );
		if ( ! $autosave ) {
			return null;
		}
		$state = array();
		foreach ( self::FIELDS as $field ) {
			$state[ $field ] = (string) $autosave->$field;
		}
		// Whether it was the change of the AI waiting on the page: only that comes back as waiting.
		list( $post_id, $user_id ) = self::parse( $id );
		$state['pending'] = null !== \Synenia\Modules\Gutenberg\Autosave::pending( $post_id, $user_id );
		return $state;
	}

	public function restore( string $id, ?array $state ) {
		$autosave = self::autosave( $id );
		if ( null === $state ) {
			if ( $autosave && ! wp_delete_post_revision( $autosave->ID ) ) {
				return new WP_Error( 'synenia_restore_failed', 'Could not remove the autosave ' . $autosave->ID . '.' );
			}
			return true;
		}
		if ( empty( $state['pending'] ) ) {
			// It was behind the page, or a person's: written back now it would look newer than
			// the page and waiting to be published. WordPress throws such an autosave away anyway
			// (edit-form-blocks.php), so undo removes it.
			return $this->restore( $id, null );
		}
		$fields = array_intersect_key( $state, array_flip( self::FIELDS ) );
		list( $post_id, $user_id ) = self::parse( $id );
		if ( $autosave ) {
			$done = wp_update_post( wp_slash( array( 'ID' => (int) $autosave->ID ) + $fields ), true );
			if ( is_wp_error( $done ) ) {
				return $done;
			}
			// What comes back is the change of the AI again: the mark names it with its new time.
			\Synenia\Modules\Gutenberg\Editor_Watch::record( $post_id, (int) $autosave->ID, $user_id, 'undo-change' );
			return true;
		}
		if ( ! get_post( $post_id ) ) {
			return new WP_Error( 'synenia_restore_failed', 'Post ' . $post_id . ' no longer exists.' );
		}
		// _wp_put_post_revision() adds the slashes itself.
		$revision = _wp_put_post_revision( array( 'ID' => $post_id ) + $fields, true );
		if ( is_wp_error( $revision ) || ! $revision ) {
			return is_wp_error( $revision ) ? $revision : new WP_Error( 'synenia_restore_failed', 'Could not write the autosave of post ' . $post_id . '.' );
		}
		// The autosave belongs to the user it was of, not to who undoes.
		wp_update_post(
			array(
				'ID'          => (int) $revision,
				'post_author' => $user_id,
			)
		);
		\Synenia\Modules\Gutenberg\Editor_Watch::record( $post_id, (int) $revision, $user_id, 'undo-change' );
		return true;
	}

	public function runs_php( string $id ): bool {
		return false;
	}

	public function label( string $id ): string {
		list( $post_id ) = self::parse( $id );
		$title = get_the_title( $post_id );
		return 'autosave of #' . $post_id . ( '' !== $title ? ' ' . $title : '' );
	}
}
