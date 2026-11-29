<?php

namespace Synenia\Modules\Site\Abilities;

use Synenia\Kernel\Ability;
use Synenia\Journal\Target;
use Synenia\Kernel\Call;
use Synenia\Kernel\Risk;
use Synenia\Kernel\Schema;
use Synenia\Modules\Site\Site;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

final class Deactivate_Plugin extends Ability {

	public $name        = 'deactivate-plugin';
	public $label       = 'Deactivate plugin';
	public $description = 'Deactivates a plugin (Synenia and MCP Adapter excluded). Requires confirm=true. Undo puts back the list of active plugins without running the plugin activation or deactivation hooks.';
	public $category    = 'site';
	public $risk        = Risk::DESTRUCTIVE;
	public $health      = 'php';
	public $frontend    = true;

	public function schema(): array {
		return Schema::object(
			array(
				'plugin'  => Site::plugin_property(),
				'network' => array( 'type' => 'boolean', 'default' => false ),
			),
			array( 'plugin' )
		);
	}

	/** The list of active plugins, so the change can be undone from the journal. */
	public function targets( Call $call ): array {
		return array( Target::option( 'active_plugins' ) );
	}

	public function plan( Call $call ) {
		return Site::plan( 'deactivate', $call->input );
	}

	public function run( Call $call ) {
		return Site::deactivate( $call->input );
	}
}
