<?php
/**
 * Routine Read-back (Base, critical: only a critical routine turns a success into an error that is
 * the status of its step, as the stage did), in the verify node after the tool: a tool that declares its
 * read-back check (Ability::verify()) reads back what it wrote; when it is not there the AI gets
 * that error instead of "done", and Copy puts the copy back. A tool without the check does not
 * need it (runs_for() is ''). A call that ended in an error is not read back.
 *
 * It replaces the verify stage with the same errors and notes.
 */

namespace Synenia\Kernel\Routines;

use Synenia\Kernel\Ability;
use Synenia\Kernel\Base_Routine;
use Synenia\Kernel\Call;
use Synenia\Kernel\Result;
use Synenia\Kernel\Routines;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

final class Read_Back extends Base_Routine {

	const ID = Routines::READ_BACK;

	const ENDED_IN_ERROR = Routines::ENDED_IN_ERROR;

	public function id(): string {
		return self::ID;
	}

	public function critical(): bool {
		return true;
	}

	public function info(): array {
		return array(
			'label' => __( 'Read-back', 'synenia' ),
			'icon'  => 'visibility',
			'what'  => __( 'Reads what was written, to be sure it arrived.', 'synenia' ),
			'limit' => __( 'It proves the value was saved, not that the site shows it as expected.', 'synenia' ),
		);
	}

	public function points(): array {
		return array(
			array(
				'node'    => 'verify',
				'phase'   => 'after',
				'does'    => array(
					__( 'Synenia reads back what the tool wrote.', 'synenia' ),
					__( 'If it is not what was written (another plugin, a filter or the disk changed it), the AI gets an error instead of "done".', 'synenia' ),
				),
				'effect'  => 'can-stop',
				'options' => array(),
			),
		);
	}

	/** Only for the tools that declare their read-back check. */
	public function runs_for( Ability $ability ): string {
		return $ability->declares_verify() ? 'always' : '';
	}

	/**
	 * Why a tool without the check is not read back, as the stage wrote it: first whether the call
	 * ended in an error (the step of the tool, the last one of the trace before this node).
	 */
	public function not_needed( Call $call ): string {
		return self::tool_failed( $call ) ? self::ENDED_IN_ERROR : 'the interface has no read-back check';
	}

	/** Whether the tool of this call ran and ended in an error. */
	private static function tool_failed( Call $call ): bool {
		foreach ( array_reverse( $call->trace ) as $step ) {
			if ( 'run' === ( $step['stage'] ?? '' ) ) {
				return 'error' === ( $step['status'] ?? '' );
			}
		}
		return false;
	}

	public function after( Call $call, Result $result, string $node ): Result {
		if ( $result->is_error() ) {
			$call->skipped( self::ID, self::ENDED_IN_ERROR );
			return $result;
		}
		if ( ! $call->definition->declares_verify() ) {
			$call->skipped( self::ID, 'the interface has no read-back check' );
			return $result;
		}
		$call->noted( self::ID, 'applied: the interface reads back what it wrote' );
		$error = $call->definition->verify( $call, $result );
		return $error ? Result::fail( $error ) : $result;
	}
}
