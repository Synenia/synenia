<?php

namespace Synenia\Modules\Security_Ninja\Abilities;

use Synenia\Kernel\Ability;
use Synenia\Kernel\Call;
use Synenia\Kernel\Schema;
use Synenia\Modules\Security_Ninja\Ninja;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

final class Core_Scan extends Ability {

	public $name        = 'security-ninja-core-scan';
	public $label       = 'Security Ninja: core scan results';
	public $description = 'Results of the last Security Ninja scan of the WordPress core files (modified, missing or unknown files). Does not start a scan.';
	public $category    = 'security-ninja';

	public function schema(): array {
		return Schema::object( array() );
	}

	public function run( Call $call ) {
		return Ninja::core_scan();
	}
}
