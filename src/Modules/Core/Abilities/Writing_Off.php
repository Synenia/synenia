<?php

namespace Synenia\Modules\Core\Abilities;

use Synenia\Kernel\Ability;
use Synenia\Kernel\Call;
use Synenia\Kernel\Risk;
use Synenia\Kernel\Schema;
use Synenia\Policy\Mode;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/** Turns writing off, however it was turned on: off is always the safe direction. */
final class Writing_Off extends Ability {

	public $name          = 'writing-off';
	public $label         = 'Turn writing off';
	public $description   = 'Turns writing off for the whole site, whoever turned it on. Call it when the work that needed writing is done.';
	public $category      = 'core';
	public $risk          = Risk::WRITE;
	public $capability    = 'manage_options';
	public $while_reading = true;

	public function schema(): array {
		return Schema::object( array(), array() );
	}

	public function run( Call $call ) {
		if ( defined( 'SYNENIA_WRITE_MODE' ) ) {
			return new \WP_Error( 'synenia_writing_fixed', 'Writing is fixed by SYNENIA_WRITE_MODE in wp-config.php on this site: it cannot be changed from here. Tell the user.' );
		}
		$was = Mode::writing();
		Mode::set_writing( false );
		return array(
			'writing' => 'off',
			'note'    => $was ? 'Writing is off.' : 'Writing was already off.',
		);
	}
}
