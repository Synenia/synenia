<?php
/**
 * Type and outcome of a call, for the call log and the back end.
 *
 * Types: read, change, code, dry_run, undo, external (system events are written separately).
 * Outcomes: ok, blocked (stopped before running), error, restored (changes put back).
 */

namespace Synenia\Kernel;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

final class Call_Kind {

	public static function classify( Call $call, Result $result ): array {
		return array(
			'type'    => self::type( $call, $result ),
			'outcome' => self::outcome( $call, $result ),
		);
	}

	private static function type( Call $call, Result $result ): string {
		$ability = $call->definition;
		if ( ! empty( $result->dry_run ) ) {
			return 'dry_run';
		}
		if ( 'synenia/undo-change' === $call->ability ) {
			return 'undo';
		}
		if ( Risk::POWER === $ability->risk ) {
			return 'code';
		}
		if ( $ability->external ) {
			return 'external';
		}
		return Risk::READ === $ability->risk ? 'read' : 'change';
	}

	private static function outcome( Call $call, Result $result ): string {
		if ( ! $result->is_error() ) {
			return 'ok';
		}
		if ( ! $call->ran ) {
			return 'blocked';
		}
		return empty( $call->context['restored'] ) ? 'error' : 'restored';
	}
}
