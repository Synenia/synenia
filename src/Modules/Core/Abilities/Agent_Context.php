<?php

namespace Synenia\Modules\Core\Abilities;

use Synenia\Kernel\Ability;
use Synenia\Kernel\Call;
use Synenia\Kernel\Risk;
use Synenia\Kernel\Schema;
use Synenia\Modules\Core\Context;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

final class Agent_Context extends Ability {

	public $name        = 'agent-context';
	public $label       = 'Agent context';
	public $description = 'Call this first. Returns the working rules for the agent, the writing switch (on or off), the level of the connection (base or pro), the WordPress and PHP environment, the active theme, detected builders, active plugins and caches.';
	public $category    = 'core';
	public $risk        = Risk::READ;
	public $capability  = 'read';

	public function schema(): array {
		return Schema::object( \Synenia\Connection\Adapter::request_property() );
	}

	public function run( Call $call ) {
		return Context::get();
	}
}
