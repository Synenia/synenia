<?php

namespace Synenia\Modules\Database;

use Synenia\Modules\Base_Module;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

final class Module extends Base_Module {

	protected $id          = 'database';
	protected $label       = 'Synenia · Database';
	protected $description = 'Database schema and read-only SQL queries.';
	protected $abilities   = array(
		Abilities\Db_Schema::class,
		Abilities\Db_Query::class,
	);
}
