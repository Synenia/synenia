<?php
/**
 * A target type that can say what undo would delete besides the change itself (reopened #4: undoing
 * a theme switch puts back the settings of both themes, and so deletes what was set on the new
 * theme after the switch). Undo stops and names it, like a conflict; with force it goes on and
 * names it in the result.
 */

namespace Synenia\Journal;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

interface Undo_Losses {

	/**
	 * What undo would delete, in words the AI can repeat (names of settings), or nothing.
	 *
	 * @param array|null $before  The state before the change (what undo puts back).
	 * @param array|null $current The state now.
	 * @return string[]
	 */
	public function losses( string $id, ?array $before, ?array $current ): array;

	/**
	 * What undo also takes away without stopping, said in the result (#79: the menus WordPress put
	 * on the new theme by itself, which a person may have set the same way), or ''.
	 *
	 * @param array|null $before  The state before the change.
	 * @param array|null $current The state now.
	 */
	public function undo_note( string $id, ?array $before, ?array $current ): string;
}
