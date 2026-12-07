<?php

namespace Synenia\Modules\Files\Abilities;

use Synenia\Kernel\Ability;
use Synenia\Kernel\Call;
use Synenia\Kernel\Risk;
use Synenia\Kernel\Schema;
use Synenia\Modules\Files\Files;
use Synenia\Modules\Files\File_Writer;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

final class Read_File extends Ability {

	public $name        = 'read-file';
	public $label       = 'Read file';
	public $description = 'Reads a text file under the WordPress root, by line range: offset is the first line (1-based), limit how many lines. wp-config.php is returned with secrets redacted.';
	public $category    = 'files';
	public $risk        = Risk::READ;
	public $aliases     = array( 'start' => 'offset', 'line' => 'offset', 'lines' => 'limit' );

	public function schema(): array {
		return Schema::object(
			array(
				'path'   => File_Writer::path_property(),
				'offset' => array( 'type' => 'integer', 'minimum' => 1, 'default' => 1, 'description' => 'First line (1-based).' ),
				'limit'  => array( 'type' => 'integer', 'minimum' => 1, 'maximum' => 5000, 'default' => 2000, 'description' => 'Number of lines.' ),
			),
			array( 'path' )
		);
	}

	public function run( Call $call ) {
		return Files::read( $call->input );
	}
}
