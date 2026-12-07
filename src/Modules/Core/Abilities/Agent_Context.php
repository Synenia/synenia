<?php

namespace Synenia\Modules\Core\Abilities;

use Synenia\Kernel\Ability;
use Synenia\Kernel\Call;
use Synenia\Kernel\Risk;
use Synenia\Kernel\Schema;
use Synenia\Modules\Core\Context;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

final class Agent_Context extends Ability {

	public $name        = 'agent-context';
	public $label       = 'Agent context';
	public $description = 'Call this first. Returns the working rules for the agent, the writing switch (on or off), the level of the connection (base or pro), the WordPress and PHP environment, the active theme, detected builders, active plugins and caches. With several sites connected and only the need to know which site this is: compact true, without user_request (site, writing, level, theme, plugins; a few hundred tokens).';
	public $category    = 'core';
	public $risk        = Risk::READ;
	public $capability  = 'read';

	public function schema(): array {
		return Schema::object(
			array(
				'compact' => array(
					'type'        => 'boolean',
					'default'     => false,
					'description' => 'Only which site this is: name, address, writing, level, theme and active plugins. Send no user_request with it (#117: the request of the user is not sent to sites that are not the one wanted).',
				),
			) + \Synenia\Connection\Adapter::request_property()
		);
	}

	public function run( Call $call ) {
		if ( ! empty( $call->input['compact'] ) ) {
			return Context::compact(); // #117 and #159: the compact call only finds the site, no suggestion.
		}
		$said = $call->input[ \Synenia\Kernel\Mcp_Request::REQUEST_FIELD ] ?? '';
		return Context::get( is_string( $said ) ? $said : '' );
	}
}
