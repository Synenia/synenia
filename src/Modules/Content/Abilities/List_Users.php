<?php

namespace Synenia\Modules\Content\Abilities;

use Synenia\Kernel\Ability;
use Synenia\Kernel\Call;
use Synenia\Kernel\Risk;
use Synenia\Kernel\Schema;
use Synenia\Modules\Content\Content;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

final class List_Users extends Ability {

	public $name        = 'list-users';
	public $label       = 'List users';
	public $description = 'Lists users with login, email, roles and registration date. Password hashes are never returned.';
	public $category    = 'content';
	public $risk        = Risk::READ;
	public $capability  = 'list_users';

	public function schema(): array {
		return Schema::object(
			array(
				'role'   => array( 'type' => 'string', 'default' => '' ),
				'search' => array( 'type' => 'string', 'default' => '' ),
				'limit'  => array( 'type' => 'integer', 'minimum' => 1, 'maximum' => 200, 'default' => 50 ),
			)
		);
	}

	public function run( Call $call ) {
		return Content::list_users( $call->input );
	}
}
