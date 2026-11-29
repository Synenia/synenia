<?php
/**
 * The reading of the steps of a trace saved before 0.58, when the stages were the routines: a step
 * without "routines" stands for the routine of its stage (the stage map of 0.57). Routines::from_trace()
 * and the detail of a call (Admin\Pages\Journal_Detail) read those steps only through here, so that
 * an old entry of MCP Activity reads as it did. Pure.
 */

namespace Synenia\Kernel;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

final class Trace_Legacy {

	/** The routine each stage of a trace of 0.57 belongs to. */
	const STAGES = array(
		'policy'  => Routines::PERMISSIONS,
		'dry_run' => Routines::PERMISSIONS,
		'consent' => Routines::CONFIRMATION,
		'journal' => Routines::COPY,
		'verify'  => Routines::READ_BACK,
		'health'  => Routines::SITE_CHECK,
		'cache'   => Routines::CACHE,
		'scrub'   => Routines::RECORD,
		'log'     => Routines::RECORD,
	);

	/** The status of a step as the status of the routine of its stage. */
	const STATES = array(
		'pass'      => 'ran',
		'stop'      => 'stopped',
		'error'     => 'failed',
		'exception' => 'failed',
	);

	/** Whether a step carries no outcomes of routines: saved before 0.58, or a node no routine worked in (context, run). */
	public static function is_old_step( array $step ): bool {
		return ! isset( $step['routines'] ) || ! is_array( $step['routines'] );
	}

	/** Whether a whole trace was saved before 0.58: no step carries routines. */
	public static function is_old( array $trace ): bool {
		foreach ( $trace as $step ) {
			if ( is_array( $step ) && ! self::is_old_step( $step ) ) {
				return false;
			}
		}
		return true;
	}

	/** The routine of a stage in a trace of 0.57, '' for a stage that was no routine's (context, run). */
	public static function routine_of( string $stage ): string {
		return self::STAGES[ $stage ] ?? '';
	}

	/**
	 * What an old step says of the routine of its stage, for Routines::from_trace(): its id, the
	 * status of the step, and the notes of the step by the status they count under (the note keeps
	 * the status of its step; what a step saved or found counts as done). Null for a stage that was
	 * no routine's.
	 *
	 * @return array{id: string, status: string, notes: array<string, string[]>}|null
	 */
	public static function reading( array $step ): ?array {
		$id = self::routine_of( is_string( $step['stage'] ?? null ) ? $step['stage'] : '' );
		if ( '' === $id ) {
			return null;
		}
		$status = (string) ( $step['status'] ?? '' );
		$notes  = array();
		foreach ( Routines::step_notes( $step ) as $i => $text ) {
			$notes[ 0 === $i && '' !== trim( (string) ( $step['note'] ?? '' ) ) ? $status : 'pass' ][] = $text;
		}
		return array(
			'id'     => $id,
			'status' => $status,
			'notes'  => $notes,
		);
	}

	/**
	 * The routine of the stage of an old step in the format of the trace, for the detail: it worked
	 * (ran, stopped, failed) with the notes of the step as its summary and no facts; none when the
	 * step was skipped or its stage was no routine's.
	 *
	 * @return array<string, array{status: string, summary: string, facts: array}>
	 */
	public static function outcomes( array $step ): array {
		$id     = self::routine_of( is_string( $step['stage'] ?? null ) ? $step['stage'] : '' );
		$status = self::STATES[ (string) ( $step['status'] ?? '' ) ] ?? '';
		if ( '' === $id || '' === $status ) {
			return array();
		}
		return array(
			$id => array(
				'status'  => $status,
				'summary' => implode( ' · ', Routines::step_notes( $step ) ),
				'facts'   => array(),
			),
		);
	}
}
