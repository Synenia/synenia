<?php
/**
 * A module that watches the abilities of another plugin instead of adding its own: Synenia keeps
 * their changes in the journal.
 */

namespace Synenia\Modules;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

interface Observing {

	/** @return array<string, array> Name of the original ability => what Synenia knows about it. */
	public function observed(): array;
}
