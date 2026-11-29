<?php
/**
 * The nodes of the pipeline: the places of a call where routines hook in. A node does no work of
 * its own: it calls the routines added to it (Routine_Registry::at()). Their ids are the names the
 * stages had, and stay in the stored traces ("stage" of a step). Pure.
 *
 * Health and journal are in both rows: before the tool and after it.
 */

namespace Synenia\Kernel;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

final class Nodes {

	/** Before the tool, in order. */
	const BEFORE = array( 'context', 'policy', 'dry_run', 'consent', 'health', 'journal' );

	/** After the tool, in order. */
	const AFTER = array( 'verify', 'health', 'journal', 'cache', 'scrub', 'log' );

	/** The nodes that also run for a call made inside another (an ability calling another). */
	const CHILDREN = array( 'context', 'policy', 'dry_run', 'journal', 'verify' );

	/** The nodes that run after the tool also when the call was stopped before it. */
	const ALWAYS = array( 'scrub', 'log' );

	/** Whether $node is a node of the pipeline. */
	public static function exists( string $node ): bool {
		return in_array( $node, self::BEFORE, true ) || in_array( $node, self::AFTER, true );
	}

	/** Whether the node also runs for a child call. */
	public static function children( string $node ): bool {
		return in_array( $node, self::CHILDREN, true );
	}

	/** Whether the node runs after the tool even when the call was stopped before it. */
	public static function always( string $node ): bool {
		return in_array( $node, self::ALWAYS, true );
	}

	/**
	 * Whether a saved trace has a step for the node: not Log, whose routine writes the entry before
	 * that node's step is traced, so no trace has it (the detail of a call does not draw it as
	 * missing).
	 */
	public static function stored( string $node ): bool {
		return 'log' !== $node;
	}

	/**
	 * What a node does, for its step in the detail of a call when the step says nothing of itself
	 * (Who is calling always works and has nothing to report); '' for the others. For people only:
	 * never in a trace.
	 */
	public static function note( string $node ): string {
		return 'context' === $node ? __( 'reads who is calling and from where', 'synenia' ) : '';
	}

	/** The name of a node for people (the id for one that is not a node). */
	public static function label( string $node ): string {
		$labels = array(
			'context' => __( 'Who is calling', 'synenia' ),
			'policy'  => __( 'Rules', 'synenia' ),
			'dry_run' => __( 'Dry run', 'synenia' ),
			'consent' => __( 'Approval', 'synenia' ),
			'health'  => __( 'Site check', 'synenia' ),
			'journal' => __( 'Copy', 'synenia' ),
			'verify'  => __( 'Read-back', 'synenia' ),
			'cache'   => __( 'Caches', 'synenia' ),
			'scrub'   => __( 'Clean-up', 'synenia' ),
			'log'     => __( 'Log', 'synenia' ),
		);
		return $labels[ $node ] ?? $node;
	}
}
