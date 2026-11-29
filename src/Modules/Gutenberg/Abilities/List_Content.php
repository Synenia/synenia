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

final class List_Content extends Ability {

	public $name        = 'list-content';
	public $label       = 'List content';
	public $description = 'Lists pages, posts, the content types turned on in Settings (see post_type), synced patterns (wp_block) or navigation menus (wp_navigation) with status, links and any open draft copy.';
	public $category    = 'gutenberg';
	public $capability  = 'edit_posts';

	public function schema(): array {
		return Schema::object(
			array(
				'post_type' => array( 'type' => 'string', 'enum' => Content::types(), 'default' => 'page' ),
				'search'    => array( 'type' => 'string', 'default' => '' ),
				'status'    => array( 'type' => 'string', 'enum' => array( 'any', 'publish', 'draft', 'pending', 'private' ), 'default' => 'any' ),
				'per_page'  => array( 'type' => 'integer', 'minimum' => 1, 'maximum' => 50, 'default' => 20 ),
				'page'      => array( 'type' => 'integer', 'minimum' => 1, 'default' => 1 ),
			)
		);
	}

	public function run( Call $call ) {
		$input = $call->input;
		$route = Content::route( (string) ( $input['post_type'] ?? 'page' ) );
		if ( is_wp_error( $route ) ) {
			return $route;
		}
		$status = (string) ( $input['status'] ?? 'any' );
		$params = array(
			'context'  => 'edit',
			'per_page' => (int) ( $input['per_page'] ?? 20 ),
			'page'     => (int) ( $input['page'] ?? 1 ),
			'status'   => 'any' === $status ? array( 'publish', 'draft', 'pending', 'private', 'future' ) : $status,
		);
		if ( ! empty( $input['search'] ) ) {
			$params['search'] = (string) $input['search'];
		}
		$items = Rest::request( 'GET', $route, $params );
		return is_wp_error( $items ) ? $items : array( 'items' => array_map( array( Content::class, 'shape' ), $items ) );
	}
}
