<?php

namespace Synenia\Modules\Diagnostics\Abilities;

use Synenia\Kernel\Ability;
use Synenia\Kernel\Call;
use Synenia\Kernel\Risk;
use Synenia\Kernel\Schema;
use Synenia\Modules\Diagnostics\Diagnostics;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

final class List_Cron extends Ability {

	public $name        = 'list-cron';
	public $label       = 'List cron events';
	public $description = 'Lists scheduled WP-Cron events with next run, schedule and whether they are overdue.';
	public $category    = 'diagnostics';
	public $risk        = Risk::READ;

	public function schema(): array {
		return Schema::object( array() );
	}

	public function run( Call $call ) {
		return Diagnostics::cron();
	}
}
