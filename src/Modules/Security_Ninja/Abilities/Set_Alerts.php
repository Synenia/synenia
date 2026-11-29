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

final class Set_Alerts extends Ability {

	public $name        = 'security-ninja-set-alerts';
	public $label       = 'Security Ninja: set email alerts';
	public $description = 'Sets who is warned by email and when: email_to (events), email_every_events (an email every N logged events; null turns them off), notify_new_admin with new_admin_notification_email (a new administrator appears), failed_login_email_warning (repeated failed logins). Only what you pass changes; to go back, call it again with the previous values. It sends nothing by itself: check delivery with synenia/send-test-email.';
	public $category    = 'security-ninja';
	public $risk        = Risk::WRITE;

	public function schema(): array {
		return Schema::object(
			array(
				'email_to'                     => array( 'type' => 'string' ),
				'email_every_events'           => array( 'type' => array( 'integer', 'null' ) ),
				'notify_new_admin'             => array( 'type' => 'boolean' ),
				'new_admin_notification_email' => array( 'type' => 'string' ),
				'failed_login_email_warning'   => array( 'type' => 'boolean' ),
			)
		);
	}

	public function targets( Call $call ): array {
		return array( Target::option( Ninja::EVENTS_OPTION ), Target::option( Ninja::FIREWALL_OPTION ) );
	}

	public function plan( Call $call ) {
		$changes = Ninja::alerts_changes( $call->input );
		return is_wp_error( $changes ) ? array( 'would_fail' => $changes->get_error_message() ) : array( 'would_set' => $changes, 'current' => Ninja::protection()['alerts'] );
	}

	public function run( Call $call ) {
		return Ninja::apply( Ninja::alerts_changes( $call->input ) );
	}
}
