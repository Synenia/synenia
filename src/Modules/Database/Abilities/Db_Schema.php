<?php

namespace Synenia\Modules\Database\Abilities;

use Synenia\Kernel\Ability;
use Synenia\Kernel\Call;
use Synenia\Kernel\Risk;
use Synenia\Kernel\Schema;
use Synenia\Modules\Database\Database;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

final class Db_Schema extends Ability {

	public $name        = 'db-schema';
	public $label       = 'Database schema';
	public $description = 'Without "table": lists all tables with engine, row count and size, plus the table prefix. With "table": columns and indexes. "{prefix}" is replaced with the table prefix.';
	public $category    = 'database';
	public $risk        = Risk::READ;

	public function schema(): array {
		return Schema::object(
			array(
				'table' => array( 'type' => 'string', 'default' => '', 'description' => 'e.g. "{prefix}posts".' ),
			)
		);
	}

	public function run( Call $call ) {
		return Database::schema( $call->input );
	}
}
