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

final class List_Directory extends Ability {

	public $name        = 'list-directory';
	public $label       = 'List directory';
	public $description = 'Lists files and folders with size and modification time. Depth up to 4, max 1000 entries.';
	public $category    = 'files';
	public $risk        = Risk::READ;

	public function schema(): array {
		return Schema::object(
			array(
				'path'           => array_merge( File_Writer::path_property(), array( 'default' => '' ) ),
				'depth'          => array( 'type' => 'integer', 'minimum' => 1, 'maximum' => 4, 'default' => 1 ),
				'include_hidden' => array( 'type' => 'boolean', 'default' => false ),
			)
		);
	}

	public function run( Call $call ) {
		return Files::list_dir( $call->input );
	}
}
