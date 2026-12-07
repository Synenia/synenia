<?php

namespace Synenia\Modules\Gutenberg\Abilities;

use Synenia\Journal\Target;
use Synenia\Kernel\Ability;
use Synenia\Kernel\Call;
use Synenia\Kernel\Risk;
use Synenia\Kernel\Schema;
use Synenia\Modules\Gutenberg\Autosave;
use Synenia\Modules\Gutenberg\Content;
use Synenia\Modules\Gutenberg\Editor_Watch;
use Synenia\Modules\Gutenberg\Rest;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

final class Publish_Draft extends Ability {

	public $name        = 'publish-draft';
	public $label       = 'Publish draft';
	public $description = 'Publishes a draft, or puts online the change you saved on a published page with update-content (its autosave: title, content and excerpt; pass the id of the page). The page keeps a revision of what it was. Refused when someone saved the page after your change: read it again and redo the change. An old draft copy (made before Synenia 1.2) is still published onto its original. Requires confirm=true after the user approved. Undoable from the journal.';
	public $category    = 'gutenberg';
	public $risk        = Risk::DESTRUCTIVE;
	public $capability  = 'edit_posts';
	public $post_field  = 'id';

	public function schema(): array {
		return Schema::object( array( 'id' => array( 'type' => 'integer', 'minimum' => 1, 'description' => 'Id of the draft, or of the published page with your change.' ) ), array( 'id' ) );
	}

	public function targets( Call $call ): array {
		$id = (int) ( $call->input['id'] ?? 0 );
		if ( Autosave::applies( $id ) ) {
			// #177: the page and the autosave it takes: undo puts both back.
			return array( Target::post( $id ), Target::autosave( $id, (int) get_current_user_id() ) );
		}
		$original = Content::original_of( $id );
		if ( ! $original ) {
			return array( Target::post( $id ) );
		}
		$targets = array( Target::post( $id ), Target::post( $original ), Target::post_meta( $original, '_wp_page_template' ) );
		return \Synenia\Modules\Gutenberg\Terms::carried( $id ) ? array_merge( $targets, \Synenia\Modules\Gutenberg\Terms::all_targets( $original ) ) : $targets;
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
		if ( Autosave::applies( $id ) ) {
			return self::publish_autosave( $id, $route );
		}
		if ( ! in_array( get_post_status( $id ), array( 'draft', 'pending' ), true ) ) {
			return new \WP_Error( 'synenia_not_draft', 'This item is not a draft.' );
		}
		$original_id = Content::original_of( $id );
		if ( ! $original_id ) {
			$item = Rest::request( 'POST', $route . '/' . $id, array( 'status' => 'publish' ) );
			return is_wp_error( $item ) ? $item : Content::shape( $item ) + \Synenia\Modules\Gutenberg\Editor_Watch::note( $id ); // #170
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
		if ( \Synenia\Modules\Gutenberg\Terms::carried( $id ) ) {
			// #116: the categories, tags and featured image of the copy go to the original too.
			\Synenia\Modules\Gutenberg\Terms::copy( $id, $original_id, false );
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
		) + \Synenia\Modules\Gutenberg\Editor_Watch::note( $original_id ); // #170: the original open in the editor.
	}

	/**
	 * The change of the AI saved on a published page (#177): its autosave goes on the page, like
	 * "Restore" of the revisions of WordPress, and the autosave is removed. Only an autosave newer
	 * than the page: a save made after it is never overwritten.
	 */
	private static function publish_autosave( int $id, string $route ) {
		$user     = (int) get_current_user_id();
		$autosave = Autosave::fresh( $id, $user );
		if ( ! $autosave ) {
			$old  = Autosave::of( $id, $user );
			$page = get_post( $id );
			return $old && $page
				? new \WP_Error( 'synenia_autosave_behind', 'The page was saved after your change (page ' . $page->post_modified . ', your change ' . $old->post_modified . '): your change was not published, so that save is not lost. Read the page again with get-content and redo the change with update-content.' )
				: new \WP_Error( 'synenia_nothing_to_publish', 'Page ' . $id . ' is published and has no change of yours waiting: change it with update-content first.' );
		}
		if ( ! Autosave::by_ai( get_post_meta( $id, Editor_Watch::META, true ), (int) $autosave->ID, (string) $autosave->post_modified_gmt ) ) {
			return new \WP_Error( 'synenia_user_autosave', 'The autosave of page ' . $id . ' was written in the editor by a person, not by you: it is not published from here. The user can restore it in the editor.' );
		}
		$item = Rest::request(
			'POST',
			$route . '/' . $id,
			array(
				'title'   => (string) $autosave->post_title,
				'content' => (string) $autosave->post_content,
				'excerpt' => (string) $autosave->post_excerpt,
			)
		);
		if ( is_wp_error( $item ) ) {
			return $item;
		}
		wp_delete_post_revision( (int) $autosave->ID );
		return array(
			'message'   => 'Your change is on the live page. The previous version stays in the revisions and in the change journal.',
			'published' => Content::shape( $item ),
		) + Editor_Watch::note( $id );
	}
}
