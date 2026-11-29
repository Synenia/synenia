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

final class Search_Files extends Ability {

	public $name        = 'search-files';
	public $label       = 'Search files';
	public $description = 'Searches file contents (like grep) and returns matching lines. Defaults to wp-content. Literal text unless regex=true.';
	public $category    = 'files';
	public $risk        = Risk::READ;

	public function schema(): array {
		return Schema::object(
			array(
				'pattern'        => array( 'type' => 'string', 'description' => 'Text or regular expression (PCRE, without delimiters).' ),
				'path'           => array_merge( File_Writer::path_property(), array( 'default' => 'wp-content' ) ),
				'include'        => array( 'type' => 'string', 'default' => '', 'description' => 'File name glob, e.g. "*.php".' ),
				'regex'          => array( 'type' => 'boolean', 'default' => false ),
				'case_sensitive' => array( 'type' => 'boolean', 'default' => false ),
				'max_results'    => array( 'type' => 'integer', 'minimum' => 1, 'maximum' => 500, 'default' => 50 ),
			),
			array( 'pattern' )
		);
	}

	public function run( Call $call ) {
		return Files::search( $call->input );
	}
}
