<?php

namespace Synenia\Modules\Gutenberg\Abilities;

use Synenia\Journal\Target;
use Synenia\Kernel\Ability;
use Synenia\Kernel\Call;
use Synenia\Kernel\Risk;
use Synenia\Kernel\Schema;
use Synenia\Modules\Gutenberg\Content;
use Synenia\Modules\Gutenberg\Rest;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

final class Publish_Draft extends Ability {

	public $name        = 'publish-draft';
	public $label       = 'Publish draft';
	public $description = 'Publishes a draft. If it is a draft copy of a live item, its title, content, excerpt and template go to the original (which keeps a revision) and the copy goes to the trash; featured image, categories and SEO fields of the copy are not carried over. Requires confirm=true after the user approved. Undoable from the journal.';
	public $category    = 'gutenberg';
	public $risk        = Risk::DESTRUCTIVE;
	public $capability  = 'edit_posts';
	public $post_field  = 'id';

	public function schema(): array {
		return Schema::object( array( 'id' => array( 'type' => 'integer', 'minimum' => 1, 'description' => 'Id of the draft (or draft copy).' ) ), array( 'id' ) );
	}

	public function targets( Call $call ): array {
		$id       = (int) ( $call->input['id'] ?? 0 );
		$original = Content::original_of( $id );
		return $original
			? array( Target::post( $id ), Target::post( $original ), Target::post_meta( $original, '_wp_page_template' ) )
			: array( Target::post( $id ) );
	}

	public function run( Call $call ) {
		$id    = (int) $call->input['id'];
		$type  = (string) get_post_type( $id );
		$route = Content::route( $type );
		if ( is_wp_error( $route ) ) {
			return $route;
		}
		if ( ! in_array( $type, Content::draftable(), true ) ) {
			return new \WP_Error( 'synenia_bad_type', 'Only pages, posts and the content types turned on in Settings › Content types are published with publish-draft.' );
		}
		if ( ! in_array( get_post_status( $id ), array( 'draft', 'pending' ), true ) ) {
			return new \WP_Error( 'synenia_not_draft', 'This item is not a draft.' );
		}
		$original_id = Content::original_of( $id );
		if ( ! $original_id ) {
			$item = Rest::request( 'POST', $route . '/' . $id, array( 'status' => 'publish' ) );
			return is_wp_error( $item ) ? $item : Content::shape( $item );
		}
		$draft = Rest::request( 'GET', $route . '/' . $id, array( 'context' => 'edit' ) );
		if ( is_wp_error( $draft ) ) {
			return $draft;
		}
		$item = Rest::request(
			'POST',
			$route . '/' . $original_id,
			array(
				'title'    => $draft['title']['raw'] ?? '',
				'content'  => $draft['content']['raw'] ?? '',
				'excerpt'  => $draft['excerpt']['raw'] ?? '',
				'template' => $draft['template'] ?? '',
			)
		);
		if ( is_wp_error( $item ) ) {
			return $item;
		}
		// Status set directly (not wp_trash_post): with EMPTY_TRASH_DAYS = 0 that would delete the
		// copy for good and break the undo.
		wp_update_post(
			array(
				'ID'          => $id,
				'post_status' => 'trash',
			)
		);
		return array(
			'message'   => 'Published on the original; the copy is in the trash. The previous version stays in the revisions and in the change journal.',
			'published' => Content::shape( $item ),
		);
	}
}
