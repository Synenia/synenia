<?php

namespace Synenia\Modules\Diagnostics\Abilities;

use Synenia\Kernel\Ability;
use Synenia\Kernel\Call;
use Synenia\Kernel\Risk;
use Synenia\Kernel\Schema;
use Synenia\Modules\Diagnostics\Mail;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

final class Read_Email_Log extends Ability {

	public $name        = 'read-email-log';
	public $label       = 'Read email log';
	public $description = 'The last emails WordPress tried to send (form notifications, orders, password resets): time, whether the site handed them to the mailer, recipients reduced to first letter and domain, subject, mailer, From address, error. No message content. Use it to see whether a notification left the site.';
	public $category    = 'diagnostics';

	public function schema(): array {
		return Schema::object(
			array(
				'failed_only' => array( 'type' => 'boolean', 'default' => false ),
				'limit'       => array( 'type' => 'integer', 'default' => 20 ),
			)
		);
	}

	public function run( Call $call ) {
		return Mail::log( $call->input );
	}
}
