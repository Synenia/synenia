<?php
/**
 * A target type whose state holds parts that WordPress keeps moving on its own after the change
 * (a theme switch: widgets and theme settings rewritten on the next request). Undo compares only
 * the part named here to tell whether someone changed the target since: the rest moving is no
 * conflict. Change detection and the copy still use the whole state.
 */

namespace Synenia\Journal;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

interface Conflict_Scope {

	/** The part of a state that undo compares. */
	public function conflict_part( array $state ): array;
}
