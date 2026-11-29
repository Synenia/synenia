<?php

namespace Synenia\Modules\Core;

use Synenia\Modules\Base_Module;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

final class Module extends Base_Module {

	protected $id          = 'core';
	protected $label       = 'Synenia · Core';
	protected $description = 'Site context and agent instructions. Call synenia/agent-context first.';
	protected $abilities   = array(
		Abilities\Agent_Context::class,
		Abilities\Get_Guide::class,
		Abilities\Get_Procedure::class,
		Abilities\Writing_On::class,
		Abilities\Writing_Off::class,
	);

	public function locked(): bool {
		return true;
	}
}
