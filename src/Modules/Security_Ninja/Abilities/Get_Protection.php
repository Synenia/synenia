<?php

namespace Synenia\Modules\Security_Ninja\Abilities;

use Synenia\Journal\Target;
use Synenia\Kernel\Ability;
use Synenia\Kernel\Call;
use Synenia\Kernel\Risk;
use Synenia\Kernel\Schema;
use Synenia\Modules\Security_Ninja\Fixes;
use Synenia\Modules\Security_Ninja\Ninja;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

final class Get_Protection extends Ability {

	public $name        = 'security-ninja-get-protection';
	public $label       = 'Security Ninja: protection settings';
	public $description = 'What is switched on in Security Ninja: firewall, login protection (attempts allowed, ban time), two-factor authentication, WooCommerce protections, and the alerts by email (who receives them, on which events). "fixes" lists the hardening switches of Security Ninja (hide the WordPress version, security headers, username enumeration and others): which are on, what each does and who may change it.';
	public $category    = 'security-ninja';

	public function schema(): array {
		return Schema::object( array() );
	}

	public function run( Call $call ) {
		return Ninja::protection() + array( 'fixes' => Fixes::state( ...Fixes::saved() ) );
	}
}
