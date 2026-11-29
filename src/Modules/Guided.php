<?php
/**
 * A module with a guide for the agent: the rules and pitfalls of its plugin, read with
 * synenia/get-guide. Base_Module implements it with an empty guide.
 */

namespace Synenia\Modules;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

interface Guided {

	/** Short markdown guide, or '' when the module has none. */
	public function guide(): string;
}
