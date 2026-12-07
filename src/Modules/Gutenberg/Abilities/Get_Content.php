<?php

namespace Synenia\Modules\Gutenberg\Abilities;

use Synenia\Kernel\Ability;
use Synenia\Kernel\Call;
use Synenia\Kernel\Schema;
use Synenia\Modules\Gutenberg\Content;
use Synenia\Modules\Gutenberg\Rest;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

final class Get_Content extends Ability {

	public $name        = 'get-content';
	public $label       = 'Get content';
	public $description = 'Returns a page, post, synced pattern or menu with its block markup (content), title, excerpt, preview link, categories and tags (terms), featured image (featured_media), modified (pass it as if_modified to update-content), and an outline of its blocks (path, name, anchor, first words): the path or the anchor names a piece for blocks_at of update-content. For a published page with a change of yours not published yet, title, content, excerpt and modified are those of your change, and autosave says so.';
	public $category    = 'gutenberg';
	public $capability  = 'edit_posts';
	public $post_field  = 'id';

	public function schema(): array {
		return Schema::object( array( 'id' => array( 'type' => 'integer', 'minimum' => 1 ) ), array( 'id' ) );
	}

	public function run( Call $call ) {
		$id    = (int) $call->input['id'];
		$route = Content::route( (string) get_post_type( $id ) );
		if ( is_wp_error( $route ) ) {
			return $route;
		}
		$item = Rest::request( 'GET', $route . '/' . $id, array( 'context' => 'edit' ) );
		if ( is_wp_error( $item ) ) {
			return $item;
		}
		$shaped  = Content::shape( $item, true );
		$pending = \Synenia\Modules\Gutenberg\Autosave::applies( $id ) ? \Synenia\Modules\Gutenberg\Autosave::pending( $id, (int) get_current_user_id() ) : null;
		if ( $pending ) {
			// #177: the change of the AI waiting in the autosave is what the next change builds on.
			$shaped['title']    = (string) $pending->post_title;
			$shaped['content']  = (string) $pending->post_content;
			$shaped['excerpt']  = (string) $pending->post_excerpt;
			$shaped['modified'] = (string) $pending->post_modified;
			$shaped['autosave'] = \Synenia\Modules\Gutenberg\Autosave::shape( $pending );
		}
		$shaped['outline'] = \Synenia\Modules\Gutenberg\Blocks\Locate::outline( (string) $shaped['content'] );
		if ( ! in_array( get_post_type( $id ), \Synenia\Modules\Gutenberg\Content::LIVE, true ) ) {
			$shaped += \Synenia\Modules\Gutenberg\Terms::of( $id ); // #116: categories, tags and featured image now.
		}
		return $shaped + \Synenia\Modules\Gutenberg\Editor_Watch::note( $id ); // #170: open in the block editor.
	}
}
