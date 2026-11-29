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

final class Set_Notification extends Ability {

	public $name        = 'wpforms-set-notification';
	public $label       = 'WPForms: change a notification';
	public $description = 'Changes who receives the submissions of a form and from which sender: email (one or more addresses, or smart tags such as {admin_email}), subject, sender_name, sender_address, replyto, enabled. Only the fields you pass change. The change can be undone from the journal. It does not send anything: test with synenia/send-test-email and a real submission.';
	public $category    = 'wpforms';
	public $risk        = Risk::WRITE;

	public function schema(): array {
		return Schema::object(
			array(
				'form_id'         => array( 'type' => 'integer' ),
				'notification_id' => array( 'type' => 'string', 'description' => 'Which notification of the form. Omit for the first one.' ),
				'email'           => array( 'type' => 'string', 'description' => 'Recipients, separated by commas.' ),
				'subject'         => array( 'type' => 'string' ),
				'sender_name'     => array( 'type' => 'string' ),
				'sender_address'  => array( 'type' => 'string', 'description' => 'One address of the site domain: an address of the person who fills the form ends in spam.' ),
				'replyto'         => array( 'type' => 'string', 'description' => 'Usually the smart tag of the email field, e.g. {field_id="2"}.' ),
				'enabled'         => array( 'type' => 'boolean', 'description' => 'Turns the notifications of the form on or off.' ),
			),
			array( 'form_id' )
		);
	}

	public function targets( Call $call ): array {
		$id = (int) ( $call->input['form_id'] ?? 0 );
		return $id && 'wpforms' === get_post_type( $id ) ? array( Target::post( $id ) ) : array();
	}

	public function run( Call $call ) {
		return Forms::set_notification( $call->input );
	}
}
