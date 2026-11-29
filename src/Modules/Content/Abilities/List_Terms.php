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

final class List_Terms extends Ability {

	public $name        = 'list-terms';
	public $label       = 'List terms';
	public $description = 'Lists the terms of a taxonomy (categories, tags, product categories...).';
	public $category    = 'content';
	public $risk        = Risk::READ;
	public $capability  = 'edit_posts';

	public function schema(): array {
		return Schema::object(
			array(
				'taxonomy' => array( 'type' => 'string', 'default' => 'category' ),
				'search'   => array( 'type' => 'string', 'default' => '' ),
				'limit'    => array( 'type' => 'integer', 'minimum' => 1, 'maximum' => 500, 'default' => 100 ),
			)
		);
	}

	public function run( Call $call ) {
		return Content::list_terms( $call->input );
	}
}
