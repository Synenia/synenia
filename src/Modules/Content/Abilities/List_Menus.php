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

final class List_Menus extends Ability {

	public $name        = 'list-menus';
	public $label       = 'List menus';
	public $description = 'Lists classic navigation menus with their items and theme locations.';
	public $category    = 'content';
	public $risk        = Risk::READ;
	public $capability  = 'edit_theme_options';

	public function schema(): array {
		return Schema::object( array() );
	}

	public function run( Call $call ) {
		return Content::list_menus();
	}
}
