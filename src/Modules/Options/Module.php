<?php

namespace Synenia\Modules\Options;

use Synenia\Modules\Base_Module;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

final class Module extends Base_Module {

	protected $id          = 'options';
	protected $label       = 'Synenia · Options';
	protected $description = 'Read and change WordPress options. Secret values are never returned.';
	protected $abilities   = array(
		Abilities\Get_Option::class,
		Abilities\List_Options::class,
		Abilities\Set_Option::class,
		Abilities\Delete_Option::class,
	);
}
