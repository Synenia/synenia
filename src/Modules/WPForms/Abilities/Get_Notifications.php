<?php

namespace Synenia\Modules\WPForms\Abilities;

use Synenia\Journal\Target;
use Synenia\Kernel\Ability;
use Synenia\Kernel\Call;
use Synenia\Kernel\Risk;
use Synenia\Kernel\Schema;
use Synenia\Modules\WPForms\Forms;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

final class Get_Notifications extends Ability {

	public $name        = 'wpforms-get-notifications';
	public $label       = 'WPForms: get notifications';
	public $description = 'The email notifications of one form: recipients, subject, sender name and address, reply-to, and whether notifications are on. smart_tags shows what {admin_email} is on this site; site_host is the domain the sender address should belong to.';
	public $category    = 'wpforms';

	public function schema(): array {
		return Schema::object( array( 'form_id' => array( 'type' => 'integer' ) ), array( 'form_id' ) );
	}

	public function run( Call $call ) {
		return Forms::notifications( $call->input );
	}
}
