<?php

namespace Synenia\Modules\Site\Abilities;

use Synenia\Kernel\Ability;
use Synenia\Kernel\Call;
use Synenia\Kernel\Risk;
use Synenia\Kernel\Schema;
use Synenia\Modules\Site\Site;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

final class List_Plugins extends Ability {

	public $name        = 'list-plugins';
	public $label       = 'List plugins';
	public $description = 'Lists installed plugins with version, active state and available updates.';
	public $category    = 'site';
	public $risk        = Risk::READ;

	public function schema(): array {
		return Schema::object( array() );
	}

	public function run( Call $call ) {
		return Site::list_plugins();
	}
}
