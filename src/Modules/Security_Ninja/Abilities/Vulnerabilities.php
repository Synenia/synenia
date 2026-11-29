<?php

namespace Synenia\Modules\Security_Ninja\Abilities;

use Synenia\Kernel\Ability;
use Synenia\Kernel\Call;
use Synenia\Kernel\Schema;
use Synenia\Modules\Security_Ninja\Ninja;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

final class Vulnerabilities extends Ability {

	public $name        = 'security-ninja-vulnerabilities';
	public $label       = 'Security Ninja: vulnerabilities';
	public $description = 'Known vulnerabilities of the installed plugins, themes and WordPress, from the Security Ninja cache (does not start a new scan).';
	public $category    = 'security-ninja';

	public function schema(): array {
		return Schema::object( array() );
	}

	public function run( Call $call ) {
		$list = Ninja::vulnerabilities();
		return is_wp_error( $list ) ? $list : array( 'vulnerabilities' => $list );
	}
}
