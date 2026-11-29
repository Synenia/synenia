<?php

namespace Synenia\Modules\Options\Abilities;

use Synenia\Kernel\Ability;
use Synenia\Kernel\Call;
use Synenia\Kernel\Risk;
use Synenia\Kernel\Schema;
use Synenia\Modules\Options\Options;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

final class Get_Option extends Ability {

	public $name        = 'get-option';
	public $label       = 'Get option';
	public $description = 'Reads an option value (unserialized). Use "key" to read one entry of an array option. Secret values are redacted.';
	public $category    = 'options';
	public $risk        = Risk::READ;

	public function schema(): array {
		return Schema::object(
			array(
				'name' => Options::name_property(),
				'key'  => Options::key_property(),
			),
			array( 'name' )
		);
	}

	public function run( Call $call ) {
		return Options::get( $call->input );
	}
}
