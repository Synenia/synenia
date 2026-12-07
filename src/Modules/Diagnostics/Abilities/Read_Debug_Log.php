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

final class Read_Debug_Log extends Ability {

	public $name        = 'read-debug-log';
	public $label       = 'Read debug log';
	public $description = 'Returns the last lines of the PHP error log (debug.log or the server error_log), optionally only lines containing a text.';
	public $category    = 'diagnostics';
	public $aliases     = array( 'limit' => 'lines' );
	public $risk        = Risk::READ;

	public function schema(): array {
		return Schema::object(
			array(
				'lines'    => array( 'type' => 'integer', 'minimum' => 1, 'maximum' => 2000, 'default' => 100 ),
				'contains' => array( 'type' => 'string', 'default' => '', 'description' => 'Case-insensitive filter, e.g. "Fatal".' ),
			)
		);
	}

	public function run( Call $call ) {
		return Diagnostics::debug_log( $call->input );
	}
}
