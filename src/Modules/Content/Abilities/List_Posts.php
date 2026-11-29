<?php

namespace Synenia\Modules\Content\Abilities;

use Synenia\Kernel\Ability;
use Synenia\Kernel\Call;
use Synenia\Kernel\Risk;
use Synenia\Kernel\Schema;
use Synenia\Modules\Content\Content;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

final class List_Posts extends Ability {

	public $name        = 'list-posts';
	public $label       = 'List posts';
	public $description = 'Lists posts of any type (pages, posts, products, templates...) with status, link and the builder that stores the layout.';
	public $category    = 'content';
	public $risk        = Risk::READ;
	public $capability  = 'edit_posts';

	public function schema(): array {
		return Schema::object(
			array(
				'post_type' => array( 'type' => 'string', 'default' => 'page' ),
				'status'    => array( 'type' => 'string', 'default' => 'any', 'description' => 'any, publish, draft, pending, private, future, trash.' ),
				'search'    => array( 'type' => 'string', 'default' => '' ),
				'parent'    => array( 'type' => 'integer', 'minimum' => 0 ),
				'meta_key'  => array( 'type' => 'string', 'default' => '', 'description' => 'Only posts that have this meta key.' ),
				'orderby'   => array( 'type' => 'string', 'enum' => array( 'modified', 'date', 'title', 'menu_order', 'ID' ), 'default' => 'modified' ),
				'order'     => array( 'type' => 'string', 'enum' => array( 'ASC', 'DESC' ), 'default' => 'DESC' ),
				'per_page'  => array( 'type' => 'integer', 'minimum' => 1, 'maximum' => 100, 'default' => 20 ),
				'page'      => array( 'type' => 'integer', 'minimum' => 1, 'default' => 1 ),
			)
		);
	}

	public function run( Call $call ) {
		return Content::list_posts( $call->input );
	}
}
