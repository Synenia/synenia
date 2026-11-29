<?php

namespace Synenia\Modules\Site\Abilities;

use Synenia\Kernel\Ability;
use Synenia\Journal\Target;
use Synenia\Kernel\Call;
use Synenia\Kernel\Risk;
use Synenia\Kernel\Schema;
use Synenia\Modules\Site\Site;
use Synenia\Modules\Site\Maintenance;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

final class Set_Auto_Updates extends Ability {

	public $name        = 'set-auto-updates';
	public $label       = 'Set automatic updates';
	public $description = 'Turns automatic updates off (or the core ones on again): plugins and themes can only be turned "off" (clears the list of those that update by themselves); core_minor and core_major are booleans. synenia/list-updates shows the current state in auto_updates, including what wp-config.php forces. With core_minor false the site no longer gets security releases by itself: someone must update it by hand. The change can be undone from the journal.';
	public $category    = 'site';
	public $risk        = Risk::WRITE;

	public function schema(): array {
		return Schema::object(
			array(
				'plugins'    => array( 'type' => 'string', 'enum' => array( 'off' ) ),
				'themes'     => array( 'type' => 'string', 'enum' => array( 'off' ) ),
				'core_minor' => array( 'type' => 'boolean', 'description' => 'Security and maintenance releases of the same series.' ),
				'core_major' => array( 'type' => 'boolean', 'description' => 'New series.' ),
			)
		);
	}

	public function targets( Call $call ): array {
		return array_map( static fn( $name ) => Target::option( $name ), Maintenance::AUTO_OPTIONS );
	}

	public function run( Call $call ) {
		return Maintenance::set_auto_updates( $call->input );
	}
}
