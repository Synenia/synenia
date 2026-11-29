<?php

namespace Synenia\Modules\Security_Ninja\Abilities;

use Synenia\Journal\Target;
use Synenia\Kernel\Ability;
use Synenia\Kernel\Call;
use Synenia\Kernel\Risk;
use Synenia\Kernel\Schema;
use Synenia\Modules\Security_Ninja\Fixes;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

final class Set_Fixes extends Ability {

	public $name        = 'security-ninja-set-fixes';
	public $label       = 'Security Ninja: set fixes';
	public $description = 'Turns on or off the hardening switches of Security Ninja that are only a setting read at every request: hide_wp (WordPress version), hide_wlw, disable_username_enumeration, disable_xmlrpc (pingback only), hide_php_ver, enable_xcto, enable_xfo, enable_rp (security headers). Use these instead of writing code that does the same. "fixes" in synenia/security-ninja-get-protection says what each does and its side effects: tell them to the user first. The switches that write wp-config.php, delete files, send HSTS or a content policy, or turn off application passwords are left to the user in Security Ninja. To go back, call it again with the previous values. Requires confirm=true.';
	public $category    = 'security-ninja';
	public $risk        = Risk::DESTRUCTIVE;
	public $frontend    = true;

	public function schema(): array {
		// The switches left to the user are in the schema too, so that asking for one is answered with the reason.
		$properties = array();
		foreach ( Fixes::CATALOG as $key => $entry ) {
			$properties[ $key ] = array(
				'type'        => 'boolean',
				'description' => $entry['agent'] ? $entry['does'] : 'Not available here, left to the user in Security Ninja: ' . $entry['why'] . '.',
			);
		}
		return Schema::object( $properties );
	}

	public function targets( Call $call ): array {
		return array( Target::option( Fixes::OPTION ) );
	}

	public function plan( Call $call ) {
		$changes = Fixes::changes( $call->input );
		if ( is_wp_error( $changes ) ) {
			return array( 'would_fail' => $changes->get_error_message() );
		}
		return array(
			'would_set' => $changes,
			'current'   => array_values( array_filter( Fixes::state( ...Fixes::saved() ), static fn( $row ) => isset( $changes[ $row['key'] ] ) ) ),
		);
	}

	public function run( Call $call ) {
		$changes = Fixes::changes( $call->input );
		$state   = Fixes::apply( $changes );
		if ( is_wp_error( $state ) ) {
			return $state;
		}
		return array(
			'set'   => $changes,
			'fixes' => $state,
			'next'  => 'Check the result on the page (synenia/render-page) or run the test again (synenia/security-ninja-run-tests with its id).',
		);
	}
}
