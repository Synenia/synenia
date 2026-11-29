<?php
/**
 * How to read and put back one kind of target.
 */

namespace Synenia\Journal;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

interface Target_Type {

	public function type(): string;

	/** Current state, or null when the target does not exist. */
	public function snapshot( string $id ): ?array;

	/**
	 * Puts a state back (null = remove the target).
	 *
	 * @return true|\WP_Error
	 */
	public function restore( string $id, ?array $state );

	public function label( string $id ): string;

	/** Whether changing this target changes the PHP the site loads (so the site is checked after it). */
	public function runs_php( string $id ): bool;
}
