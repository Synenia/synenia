<?php

namespace Synenia\Modules\Diagnostics\Abilities;

use Synenia\Kernel\Ability;
use Synenia\Kernel\Call;
use Synenia\Kernel\Risk;
use Synenia\Kernel\Schema;
use Synenia\Modules\Diagnostics\Hooks;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

final class List_Hooks extends Ability {

	public $name        = 'list-hooks';
	public $label       = 'List hooks';
	public $description = 'Lists the functions hooked to an action or a filter of WordPress, in the order they run: priority, the callback (function, Class::method, closure), the file and line where it is written and the plugin or theme it belongs to. Nothing runs. The hooks are the ones of this request (a REST call of the MCP server): a plugin that hooks only in wp-admin or on the front end may not be there, and the result says how many times the action already ran here. Use it to find who changes a value or why something does not happen.';
	public $category    = 'diagnostics';
	public $risk        = Risk::READ;
	public $capability  = 'manage_options';

	public function schema(): array {
		return Schema::object(
			array(
				'hook' => array(
					'type'        => 'string',
					'description' => 'Name of the action or the filter, e.g. "save_post" or "the_content".',
				),
			),
			array( 'hook' )
		);
	}

	public function run( Call $call ) {
		$result = Hooks::of( (string) ( $call->input['hook'] ?? '' ) );
		if ( isset( $result['error'] ) ) {
			return new \WP_Error( 'synenia_bad_input', $result['error'] );
		}
		if ( 0 === $result['count'] ) {
			$call->warnings[] = 'Nothing is hooked to ' . $result['hook'] . ' on this request. A plugin may hook it only in wp-admin, on the front end or in the cron: this is not proof that nothing hooks it there.';
		}
		return $result;
	}
}
