<?php
/**
 * One ability call going through the pipeline.
 */

namespace Synenia\Kernel;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

final class Call {

	/** @var string */
	public $id;

	/** @var string Full ability name. */
	public $ability;

	/** @var array Input without dry_run and confirm. */
	public $input;

	/** @var int */
	public $user_id;

	/** @var string */
	public $session_id = 'none';

	/** @var Call|null */
	public $parent;

	/** @var bool */
	public $dry_run;

	/** @var bool */
	public $confirm;

	/** @var array Scratch space for the routines. */
	public $context = array();

	/** @var string[] Warnings the ability itself adds to the result envelope. */
	public $warnings = array();

	/** @var string[] Full names of child calls. */
	public $children = array();

	/** @var Ability */
	public $definition;

	/** @var float */
	public $started;

	/**
	 * @var array[] Path through the pipeline, one step per node: stage (the node; the key keeps the
	 *      name it had in the traces stored before the nodes, as the error code synenia_stage_error
	 *      does), phase, status, ms, code, note, detail, routines.
	 */
	public $trace = array();

	/** @var string|null Note of the step that is running now (the pipeline resets it before each step). */
	public $step_note = null;

	/** @var bool Whether the routine that is running now said it had nothing to do for this call. */
	public $step_skipped = false;

	/** @var array<string, array{status: string, summary: string, facts: array}> Outcomes of the routines that worked in the step that is running now. */
	public $step_routines = array();

	/**
	 * A routine records what it did and leaves it as the note of the step (the
	 * trace keeps it; "applied:" stays in the note and leaves the summary).
	 */
	public function noted( string $id, string $note, array $facts = array() ): void {
		$this->step_note = $note;
		$this->routine( $id, 'ran', trim( (string) preg_replace( '/^applied:\s*/', '', $note ) ), $facts );
	}

	/**
	 * A routine says it does not apply to this call, and why: recorded as skipped and left as the
	 * note of the step. The step is skipped when every critical routine in it skipped itself.
	 */
	public function skipped( string $id, string $why ): void {
		$this->step_note    = $why;
		$this->step_skipped = true;
		$this->routine( $id, 'skipped', $why );
	}

	/**
	 * A routine records its outcome in the step that is running now. A second call for the same
	 * routine in the same step merges the facts and replaces the status; it replaces the summary
	 * too, unless it gives none (its facts join the note it already left in the step).
	 * Summary and facts go to the trace and MCP Activity: they pass through the Scrubber first (a
	 * fact's label counts as its key, so array( 'Password', … ) is redacted by name; each item of a
	 * list, the URL and the text of a link too), then Fact::clean() (types, cuts). A fact that is not
	 * one is dropped; text is kept as the plain pair (Fact::stored()). At most Fact::FACTS_MAX facts
	 * per outcome, after merging (Fact::cap()).
	 */
	public function routine( string $id, string $status, string $summary = '', array $facts = array() ): void {
		$summary = (string) \Synenia\Output\Scrubber::message( $summary );
		$kept    = array();
		foreach ( $facts as $fact ) {
			$fact = Fact::clean( self::scrubbed( $fact ) );
			if ( null !== $fact ) {
				$kept[] = Fact::stored( $fact );
			}
		}
		$facts                      = $kept;
		$previous                   = $this->step_routines[ $id ]['facts'] ?? array();
		if ( '' === $summary ) {
			$summary = (string) ( $this->step_routines[ $id ]['summary'] ?? '' );
		}
		$this->step_routines[ $id ] = array(
			'status'  => $status,
			'summary' => $summary,
			'facts'   => Fact::cap( array_merge( $previous, $facts ) ),
		);
	}

	/**
	 * A fact as given, with its values scrubbed before it is cut (a cut could leave half a secret
	 * the Scrubber no longer recognises): the value, each item of a list, the text of a link.
	 *
	 * @param mixed $fact
	 * @return mixed
	 */
	private static function scrubbed( $fact ) {
		if ( ! is_array( $fact ) || ! isset( $fact[0] ) || ! is_scalar( $fact[0] ) || ! array_key_exists( 1, $fact ) ) {
			return $fact;
		}
		$key = (string) $fact[0];
		if ( is_array( $fact[1] ) ) {
			foreach ( $fact[1] as $i => $item ) {
				if ( is_scalar( $item ) ) {
					$fact[1][ $i ] = \Synenia\Output\Scrubber::message( $item, $key );
				}
			}
		} elseif ( is_scalar( $fact[1] ) ) {
			$fact[1] = \Synenia\Output\Scrubber::message( $fact[1], $key );
		}
		if ( isset( $fact[3] ) && is_scalar( $fact[3] ) ) {
			$fact[3] = \Synenia\Output\Scrubber::message( $fact[3], $key );
		}
		return $fact;
	}

	/** @var bool Whether the ability itself ran (false when a routine stopped the call first). */
	public $ran = false;

	public static function make( Ability $ability, array $input, ?Call $parent ): Call {
		$call             = new self();
		$call->id         = wp_generate_uuid4();
		$call->ability    = $ability->full_name();
		$call->definition = $ability;
		$call->dry_run    = ! empty( $input['dry_run'] );
		$call->confirm    = ! empty( $input['confirm'] );
		unset( $input['dry_run'], $input['confirm'] );
		$call->input   = $input;
		$call->user_id = (int) get_current_user_id();
		$call->parent  = $parent;
		$call->started = microtime( true );
		return $call;
	}

	public function is_child(): bool {
		return null !== $this->parent;
	}

	/** The outermost call. */
	public function root(): Call {
		return $this->parent ? $this->parent->root() : $this;
	}
}
