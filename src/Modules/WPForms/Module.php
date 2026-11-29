<?php

namespace Synenia\Modules\WPForms;

use Synenia\Modules\Base_Module;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

final class Module extends Base_Module {

	protected $id          = 'wpforms';
	protected $label       = 'WPForms';
	protected $description = 'WPForms through Synenia: the forms and their email notifications (recipients, sender, reply-to), with undo.';
	protected $abilities   = array(
		Abilities\List_Forms::class,
		Abilities\Get_Notifications::class,
		Abilities\Set_Notification::class,
	);

	public function kind(): string {
		return 'integration';
	}

	public function is_available(): bool {
		return Forms::available();
	}

	public function guide(): string {
		return <<<'MD'
# WPForms through Synenia

- A notification that does not arrive is rarely the recipient alone. Check, in this order: the
  notifications are enabled; the recipient; the sender address (it must belong to the site domain,
  see site_host: a sender taken from the form field is refused or ends in spam); how the site sends
  email (synenia/send-test-email shows the mailer and any error).
- {admin_email} is the site administrator address (smart_tags shows its value): if the client wants
  another recipient, write the address in full.
- Reply-to should be the smart tag of the email field of the form, so that answering the
  notification writes to the person who filled it.
- WPForms Lite does not keep the submissions: past ones cannot be recovered from the site.
- Synenia cannot fill a form as a visitor: after a change, a person sends a real test from the page.
MD;
	}
}
