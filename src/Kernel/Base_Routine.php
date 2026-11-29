<?php
/**
 * A routine with the defaults of the interface: Base only (feature ''), not critical, without
 * options, actions or a state to show, for every tool (with no reason of its own when it is not
 * needed), doing nothing until it says otherwise. It says where it hooks in (points()). A routine
 * of an add-on extends this class rather than implementing Routine: a method added to the
 * interface later gets its default here, and the add-on keeps loading.
 */

namespace Synenia\Kernel;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

abstract class Base_Routine implements Routine {

	public function feature(): string {
		return '';
	}

	public function critical(): bool {
		return false;
	}

	public function options(): array {
		return array();
	}

	/** The value of one of its declared options (saved or default), null for a key it does not declare. */
	public function option( string $key ) {
		return Routine_Options::get( $this, $key );
	}

	public function actions(): array {
		return array();
	}

	public function state(): ?array {
		return null;
	}

	public function runs_for( Ability $ability ): string {
		return 'always';
	}

	public function not_needed( Call $call ): string {
		return '';
	}

	public function before( Call $call, string $node ): ?Result {
		return null;
	}

	public function after( Call $call, Result $result, string $node ): Result {
		return $result;
	}
}
