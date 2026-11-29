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

final class List_Post_Types extends Ability {

	public $name        = 'list-post-types';
	public $label       = 'List post types';
	public $description = 'Lists registered post types with their taxonomies and post counts.';
	public $category    = 'content';
	public $risk        = Risk::READ;
	public $capability  = 'edit_posts';

	public function schema(): array {
		return Schema::object( array() );
	}

	public function run( Call $call ) {
		return Content::post_types();
	}
}
