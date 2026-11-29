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

final class Send_Test_Email extends Ability {

	public $name        = 'send-test-email';
	public $label       = 'Send test email';
	public $description = 'Sends one fixed test email from the site, to see how the site sends mail: returns whether WordPress handed it over, the mailer (mail or smtp), the SMTP host, the From address and whether it belongs to the site domain, and the error if it failed. The recipient must be an address of this site (administrator email, an administrator, a form notification recipient, or the site domain). The text cannot be chosen. A sent email cannot be taken back.';
	public $category    = 'diagnostics';
	public $risk        = Risk::WRITE;
	public $external    = true;

	public function schema(): array {
		return Schema::object( array( 'to' => array( 'type' => 'string', 'description' => 'Recipient address.' ) ), array( 'to' ) );
	}

	public function plan( Call $call ) {
		return array( 'would_send' => 'one fixed test email', 'to' => (string) ( $call->input['to'] ?? '' ) );
	}

	public function run( Call $call ) {
		return Mail::send_test( $call->input );
	}
}
