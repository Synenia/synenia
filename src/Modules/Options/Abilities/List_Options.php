<?php

namespace Synenia\Modules\Options\Abilities;

use Synenia\Kernel\Ability;
use Synenia\Kernel\Call;
use Synenia\Kernel\Risk;
use Synenia\Kernel\Schema;
use Synenia\Modules\Options\Options;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

final class List_Options extends Ability {

	public $name        = 'list-options';
	public $label       = 'List options';
	public $description = 'Lists option names with size and autoload flag, filtered by a substring. order_by=size with autoload_only=true finds heavy autoloaded options.';
	public $category    = 'options';
	public $risk        = Risk::READ;

	public function schema(): array {
		return Schema::object(
			array(
				'search'             => array( 'type' => 'string', 'default' => '' ),
				'autoload_only'      => array( 'type' => 'boolean', 'default' => false ),
				'include_transients' => array( 'type' => 'boolean', 'default' => false ),
				'order_by'           => array( 'type' => 'string', 'enum' => array( 'name', 'size' ), 'default' => 'name' ),
				'limit'              => array( 'type' => 'integer', 'minimum' => 1, 'maximum' => 500, 'default' => 100 ),
			)
		);
	}

	public function run( Call $call ) {
		return Options::list_options( $call->input );
	}
}
