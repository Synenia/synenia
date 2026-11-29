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
	public $description = 'Returns a page, post, synced pattern or menu with its block markup (content), title, excerpt and preview link, and an outline of its blocks (path, name, anchor, first words): the path or the anchor names a piece for blocks_at of update-content.';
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
		$shaped            = Content::shape( $item, true );
		$shaped['outline'] = \Synenia\Modules\Gutenberg\Blocks\Locate::outline( (string) ( $item['content']['raw'] ?? '' ) );
		return $shaped;
	}
}
