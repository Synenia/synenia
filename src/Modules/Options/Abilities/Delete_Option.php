<?php

namespace Synenia\Modules\Options\Abilities;

use Synenia\Kernel\Ability;
use Synenia\Kernel\Call;
use Synenia\Journal\Target;
use Synenia\Kernel\Risk;
use Synenia\Kernel\Schema;
use Synenia\Modules\Options\Options;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

final class Delete_Option extends Ability {

	public $name        = 'delete-option';
	public $label       = 'Delete option';
	public $description = 'Deletes an option. The value is recorded in the change journal, so synenia/undo-change can bring it back. Requires confirm=true.';
	public $category    = 'options';
	public $risk        = Risk::DESTRUCTIVE;
	public $frontend    = true;

	public function schema(): array {
		return Schema::object(
			array(
				'name'    => Options::name_property(),
			),
			array( 'name' )
		);
	}

	public function plan( Call $call ) {
		return Options::plan( 'delete', $call->input );
	}

	public function targets( Call $call ): array {
		return array( Target::option( (string) ( $call->input['name'] ?? '' ) ) );
	}

	public function run( Call $call ) {
		return Options::delete( $call->input );
	}
}
