<?php

namespace Synenia\Modules\Security_Ninja\Abilities;

use Synenia\Journal\Target;
use Synenia\Kernel\Ability;
use Synenia\Kernel\Call;
use Synenia\Kernel\Risk;
use Synenia\Kernel\Schema;
use Synenia\Modules\Security_Ninja\Ninja;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

final class Set_Login_Protection extends Ability {

	public $name        = 'security-ninja-set-login-protection';
	public $label       = 'Security Ninja: set login protection';
	public $description = 'Sets the limits on failed logins: protect_login_form, hide_login_errors, max_login_attempts (3-20), within_minutes (1-60), ban_minutes (5-1440). A limit that is too strict locks out real users: say the new values to the user first. To go back, call it again with the previous values. Turning the firewall on or off, two-factor authentication, the login address and country blocking are left to the user in Security Ninja, because a mistake there locks everybody out. Requires confirm=true.';
	public $category    = 'security-ninja';
	public $risk        = Risk::DESTRUCTIVE;

	public function schema(): array {
		return Schema::object(
			array(
				'protect_login_form' => array( 'type' => 'boolean' ),
				'hide_login_errors'  => array( 'type' => 'boolean' ),
				'max_login_attempts' => array( 'type' => 'integer' ),
				'within_minutes'     => array( 'type' => 'integer' ),
				'ban_minutes'        => array( 'type' => 'integer' ),
			)
		);
	}

	public function targets( Call $call ): array {
		return array( Target::option( Ninja::FIREWALL_OPTION ) );
	}

	public function plan( Call $call ) {
		$changes = Ninja::login_changes( $call->input );
		return is_wp_error( $changes ) ? array( 'would_fail' => $changes->get_error_message() ) : array( 'would_set' => $changes, 'current' => Ninja::protection()['login_protection'] );
	}

	public function run( Call $call ) {
		return Ninja::apply( Ninja::login_changes( $call->input ) );
	}
}
