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

final class Delete_Transients extends Ability {

	public $name        = 'delete-transients';
	public $label       = 'Delete transients';
	public $description = 'Deletes expired transients (default), one transient by name, or all transients (scope=all, requires confirm=true).';
	public $category    = 'site';
	public $risk        = Risk::WRITE;

	public function schema(): array {
		return Schema::object(
			array(
				'scope'   => array( 'type' => 'string', 'enum' => array( 'expired', 'name', 'all' ), 'default' => 'expired' ),
				'name'    => array( 'type' => 'string', 'default' => '', 'description' => 'Transient name without the _transient_ prefix.' ),
				'confirm' => Schema::confirm(),
			)
		);
	}

	public function run( Call $call ) {
		return Site::delete_transients( $call->input + array( 'confirm' => $call->confirm ) );
	}
}
