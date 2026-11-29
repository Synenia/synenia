<?php

namespace Synenia\Modules\Core\Abilities;

use Synenia\Kernel\Ability;
use Synenia\Kernel\Call;
use Synenia\Kernel\Risk;
use Synenia\Kernel\Schema;
use Synenia\Plugin;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

final class Get_Guide extends Ability {

	public $name        = 'get-guide';
	public $label       = 'Get module guide';
	public $description = 'Returns the guide of a Synenia module (rules and pitfalls for the plugin it works on). agent-context lists the modules that have one in synenia.guides. Read it before working with that module.';
	public $category    = 'core';
	public $risk        = Risk::READ;
	public $capability  = 'read';

	public function schema(): array {
		return Schema::object( array( 'module' => array( 'type' => 'string' ) ), array( 'module' ) );
	}

	public function run( Call $call ) {
		$id      = (string) $call->input['module'];
		$modules = Plugin::registry()->guided_modules();
		$guide   = isset( $modules[ $id ] ) ? $modules[ $id ]->guide() : '';
		if ( '' === $guide ) {
			return new \WP_Error( 'synenia_no_guide', 'No guide for module "' . $id . '". See synenia.guides in agent-context.' );
		}
		return array(
			'module' => $id,
			'guide'  => $guide,
		);
	}
}
