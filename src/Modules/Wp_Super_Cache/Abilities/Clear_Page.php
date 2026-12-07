<?php

namespace Synenia\Modules\Wp_Super_Cache\Abilities;

use Synenia\Kernel\Ability;
use Synenia\Kernel\Call;
use Synenia\Kernel\Risk;
use Synenia\Kernel\Schema;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

final class Clear_Page extends Ability {

	public $name        = 'wpsc-clear-page';
	public $label       = 'WP Super Cache: clear one page';
	public $description = 'Removes from the cache of WP Super Cache one post or page (by id): its next visit rebuilds it. For the whole site use synenia/flush-cache. Nothing to undo.';
	public $category    = 'wp-super-cache';
	public $risk        = Risk::WRITE;
	public $post_field  = 'id';

	public function schema(): array {
		return Schema::object( array( 'id' => array( 'type' => 'integer', 'minimum' => 1 ) ), array( 'id' ) );
	}

	public function run( Call $call ) {
		$id = (int) $call->input['id'];
		if ( ! get_post( $id ) ) {
			return new \WP_Error( 'synenia_not_found', 'No post or page with this id.' );
		}
		if ( ! function_exists( 'wpsc_delete_post_cache' ) ) {
			return new \WP_Error( 'synenia_not_available', 'This version of WP Super Cache cannot clear one page: use synenia/flush-cache.' );
		}
		wpsc_delete_post_cache( $id );
		return array(
			'id'      => $id,
			'cleared' => true,
			'url'     => (string) get_permalink( $id ),
		);
	}
}
