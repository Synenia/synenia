<?php

namespace Synenia\Modules\Gutenberg\Abilities;

use Synenia\Journal\Target;
use Synenia\Kernel\Ability;
use Synenia\Kernel\Call;
use Synenia\Kernel\Risk;
use Synenia\Kernel\Schema;
use Synenia\Modules\Gutenberg\Content;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

final class Trash_Content extends Ability {

	public $name        = 'trash-content';
	public $label       = 'Move to trash';
	public $description = 'Moves a page or post to the trash (a draft or a published item). Never deletes for good: WordPress empties the trash by itself after some days, or the user does it in wp-admin. The home page and the posts page are refused. A published item stops being online and its address answers 404: tell the user, and check links to it. Requires confirm=true after the user approved. Undoable from the journal, which puts back the status it had.';
	public $category    = 'gutenberg';
	public $risk        = Risk::DESTRUCTIVE;
	public $capability  = 'edit_posts';
	public $post_field  = 'id';

	/** Meta WordPress keeps on a trashed post: the status to put back, and when it went to the trash. */
	const TRASH_META = array( '_wp_trash_meta_status', '_wp_trash_meta_time' );

	public function schema(): array {
		return Schema::object( array( 'id' => array( 'type' => 'integer', 'minimum' => 1, 'description' => 'Id of the page or post.' ) ), array( 'id' ) );
	}

	/**
	 * Why this item cannot go to the trash, or null: the same answer for the dry run and the real
	 * call (#79: the dry run said would_trash for a media file that the call then refused).
	 */
	private static function refusal( int $id, ?\WP_Post $post ): ?\WP_Error {
		if ( ! $post ) {
			return new \WP_Error( 'synenia_not_found', 'No page or post with id ' . $id . '.' );
		}
		$why = Content::trash_refusal( $id, $post->post_type, $post->post_status, (int) get_option( 'page_on_front' ), (int) get_option( 'page_for_posts' ), Content::draftable() );
		if ( null !== $why ) {
			return new \WP_Error( 'synenia_cannot_trash', $why );
		}
		if ( ! current_user_can( 'delete_post', $id ) ) {
			return new \WP_Error( 'synenia_role', 'The WordPress role of this user does not allow moving post ' . $id . ' to the trash. Tell the user; do not look for another way.' );
		}
		return null;
	}

	public function plan( Call $call ) {
		$id      = (int) ( $call->input['id'] ?? 0 );
		$post    = get_post( $id );
		$refused = self::refusal( $id, $post );
		if ( null !== $refused ) {
			return $refused;
		}
		return array(
			'would_trash' => array(
				'id'     => $id,
				'type'   => $post->post_type,
				'title'  => get_the_title( $post ),
				'status' => $post->post_status,
				'link'   => get_permalink( $post ),
			),
			'note'        => 'publish' === $post->post_status ? 'It is published: its address will answer 404.' : 'It is not published: nothing changes for visitors.',
		);
	}

	public function targets( Call $call ): array {
		$id      = (int) ( $call->input['id'] ?? 0 );
		$targets = array( Target::post( $id ) );
		foreach ( self::TRASH_META as $meta ) {
			$targets[] = Target::post_meta( $id, $meta );
		}
		return $targets;
	}

	public function run( Call $call ) {
		$id   = (int) $call->input['id'];
		$post    = get_post( $id );
		$refused = self::refusal( $id, $post );
		if ( null !== $refused ) {
			return $refused;
		}
		$was = $post->post_status;
		// Status set directly (not wp_trash_post): with EMPTY_TRASH_DAYS = 0 that would delete the
		// post for good and break the undo. The meta are the ones wp_trash_post writes, so the trash
		// of wp-admin restores it and empties it after EMPTY_TRASH_DAYS as usual.
		update_post_meta( $id, '_wp_trash_meta_status', $was );
		update_post_meta( $id, '_wp_trash_meta_time', time() );
		$done = wp_update_post(
			array(
				'ID'          => $id,
				'post_status' => 'trash',
			),
			true
		);
		if ( is_wp_error( $done ) ) {
			return $done;
		}
		return array(
			'message' => 'publish' === $was
				? 'Moved to the trash. It was published: its address now answers 404, check the links that point to it.'
				: 'Moved to the trash.',
			'trashed' => array(
				'id'         => $id,
				'type'       => $post->post_type,
				'title'      => get_the_title( $id ),
				'was_status' => $was,
			),
		);
	}
}
