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

final class List_Forms extends Ability {

	public $name        = 'wpforms-list-forms';
	public $label       = 'WPForms: list forms';
	public $description = 'The WPForms forms of the site: id, title, status, number of fields, whether email notifications are on and how many there are.';
	public $category    = 'wpforms';

	public function schema(): array {
		return Schema::object( array() );
	}

	public function run( Call $call ) {
		return Forms::list_forms();
	}
}
