<?php
/**
 * The single path of every ability call: the nodes before, the ability, the nodes after
 * (Kernel\Nodes). A node does no work of its own: it calls the routines hooked to it
 * (Routine_Registry::at()), in the order they were registered, in one step of the trace. A node
 * with no routine hooked to it has no step.
 *
 * Nested calls (an ability calling another) run as children of the outermost call: only the nodes
 * with Nodes::children() apply. After a call stopped before the tool only the nodes with
 * Nodes::always() run.
 *
 * In a step the critical routines make the status (pass, skip when every one skipped itself, stop,
 * error when one turned a success into an error, exception when one broke) and each is reported in
 * the step under its id; the others run after them and only add to it. A critical routine that does
 * not run for the tool is in the step as skipped. Before the tool a
 * routine that stops the call ends the step and the row of nodes: the following routines of the
 * node do not run; one that is critical and breaks does the same, with synenia_stage_error. After
 * the tool every routine runs, with the result the previous one left, an error included. One that
 * is not critical and breaks is recorded as failed and the call goes on. A routine decides for
 * itself whether there is anything to do (Error log skips a call without a site check).
 *
 * A routine with a before phase on a node that runs only after the tool (Cache) gets that phase
 * right before the tool, after the before nodes, in a step of that node with phase "before". The
 * step exists only when such a routine runs for the tool (the trace is otherwise unchanged); it is
 * the routines' own: no critical routine works there, and it is "pass" only when a routine in it
 * ran or failed (one that throws is failed): "skip" when every routine skipped (it only noted
 * something) or none recorded anything, so it is not counted as work. The children() rule of the
 * node applies; a routine that stops the call there stops it as anywhere else.
 */

namespace Synenia\Kernel;

use Synenia\Output\Scrubber;
use Synenia\Safety\Fatal_Guard;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

final class Pipeline {

	/** @var Routine_Registry|null The routines hooked to the nodes, once read. */
	private $routines = null;

	/** @var callable|null What gives them, until the first call reads them. */
	private $make = null;

	/** @var Call[] Calls in progress, outermost first. */
	private static $stack = array();

	/**
	 * @param Routine_Registry|callable $routines The routines hooked to the nodes, or what gives them
	 *                                            (a callable returning a Routine_Registry), asked at the
	 *                                            first call: the plugin builds its pipeline while it
	 *                                            boots and reads the routines only when a tool is called.
	 */
	public function __construct( $routines ) {
		if ( $routines instanceof Routine_Registry ) {
			$this->routines = $routines;
		} elseif ( is_callable( $routines ) ) {
			$this->make = $routines;
		} else {
			throw new \InvalidArgumentException( 'Synenia: a pipeline needs a Routine_Registry or a callable that gives one.' );
		}
	}

	/** The routines of the nodes, read at the first call. */
	private function routines(): Routine_Registry {
		if ( null === $this->routines ) {
			$made = call_user_func( $this->make );
			if ( ! $made instanceof Routine_Registry ) {
				throw new \LogicException( 'Synenia: the routines of the pipeline are not a Routine_Registry.' );
			}
			$this->routines = $made;
		}
		return $this->routines;
	}

	/** A routine hooked to the nodes of this pipeline, by id (null when it has none with that id). */
	public function routine( string $id ): ?Routine {
		return $this->routines()->get( $id );
	}

	public static function current(): ?Call {
		return self::$stack ? self::$stack[ count( self::$stack ) - 1 ] : null;
	}

	public function run( Ability $ability, array $input ): Result {
		$call          = Call::make( $ability, $input, self::current() );
		self::$stack[] = $call;
		if ( ! $call->is_child() ) {
			Fatal_Guard::arm( $call );
		}

		try {
			$result  = null;
			$stopped = false;
			foreach ( Nodes::BEFORE as $node ) {
				$routines = $call->is_child() && ! Nodes::children( $node ) ? array() : $this->routines()->at( $node, 'before' );
				if ( ! $routines ) {
					continue;
				}
				$result = $this->before( $node, $routines, $ability, $call );
				if ( $result ) {
					$stopped = true;
					break;
				}
			}

			if ( ! $stopped ) {
				$result  = $this->run_early( $ability, $call );
				$stopped = null !== $result;
			}

			if ( ! $stopped ) {
				$call->ran = true;
				$start     = microtime( true );
				self::open_step( $call );
				try {
					$data   = $ability->run( $call );
					$result = $data instanceof \WP_Error ? Result::fail( $data ) : Result::ok( $data );
					if ( $call->warnings ) {
						$result->warnings = array_merge( $result->warnings, $call->warnings );
					}
					// #108 (17): the job Confirmation opened or continued for this batch.
					if ( ! $result->is_error() && isset( $call->context['job'] ) ) {
						$job         = $call->context['job'];
						$result->job = $job instanceof \Closure ? $job( $data ) : $job; // #183: the budget less the rows of this batch.
					}
				} catch ( \Throwable $e ) {
					$result = Result::fail( new \WP_Error( 'synenia_exception', get_class( $e ) . ': ' . $e->getMessage() ) );
				}
				self::trace( $call, 'run', 'run', $result->is_error() ? 'error' : 'ok', $start, $result );
			}

			foreach ( Nodes::AFTER as $node ) {
				$skipped  = ( $call->is_child() && ! Nodes::children( $node ) ) || ( $stopped && ! Nodes::always( $node ) );
				$routines = $skipped ? array() : $this->routines()->at( $node, 'after' );
				if ( ! $routines ) {
					continue;
				}
				$result = $this->after( $node, $routines, $ability, $call, $result );
			}
		} finally {
			if ( ! $call->is_child() ) {
				Fatal_Guard::disarm();
			}
			array_pop( self::$stack );
		}

		if ( $call->parent ) {
			$call->parent->children[] = $call->ability;
		}
		return $result;
	}

	/**
	 * The step of a node before the tool: its routines, in order, until one stops the call.
	 *
	 * @param Routine[] $routines The routines of the node for this phase (Routine_Registry::at()).
	 * @return Result|null The Result that stops the call, or null.
	 */
	private function before( string $node, array $routines, Ability $ability, Call $call ): ?Result {
		$start  = microtime( true );
		$result = null;
		$owners = array();
		$made   = array();
		self::open_step( $call );
		foreach ( $routines as $routine ) {
			$id       = $this->routines()->id_of( $routine );
			$critical = $this->routines()->is_critical( $routine );
			try {
				if ( '' === $routine->runs_for( $ability ) ) {
					if ( $critical ) {
						$owners[ $id ] = self::not_needed( $call, $id, $routine );
					}
					continue;
				}
				$stop               = $routine->before( $call, $node );
				$skipped            = $call->step_skipped;
				$call->step_skipped = false; // Its own skip: the next routine of the node starts without it.
				if ( $critical ) {
					$owners[ $id ] = $stop ? 'stop' : ( $skipped ? 'skip' : 'pass' );
					$made[]        = $owners[ $id ];
				} elseif ( $stop ) {
					$call->routine( $id, 'stopped' );
				} elseif ( ! isset( $call->step_routines[ $id ] ) ) {
					$call->routine( $id, 'ran' );
				}
				if ( $stop ) {
					$result = $stop;
					break;
				}
			} catch ( \Throwable $e ) {
				$call->step_skipped = false;
				if ( ! $critical ) {
					$call->routine( $id, 'failed', get_class( $e ) . ': ' . $e->getMessage() );
					continue;
				}
				// A critical routine that breaks closes safely: the ability does not run.
				$result        = self::routine_error( $node, $e );
				$owners[ $id ] = 'exception';
				$made[]        = 'exception';
				break;
			}
		}
		if ( $result ) {
			$status = in_array( 'exception', $made, true ) ? 'exception' : 'stop';
		} else {
			$status = self::status( $made, $call );
		}
		self::trace( $call, $node, 'before', $status, $start, $result, array(), $owners );
		return $result;
	}

	/**
	 * The step of a node after the tool: every routine, each with the result the previous one left.
	 *
	 * @param Routine[] $routines The routines of the node for this phase (Routine_Registry::at()).
	 */
	private function after( string $node, array $routines, Ability $ability, Call $call, Result $result ): Result {
		$start      = microtime( true );
		$owners     = array();
		$made       = array();
		$had_change = null !== $result->change;
		$had_health = null !== $result->health;
		self::open_step( $call );
		foreach ( $routines as $routine ) {
			$id       = $this->routines()->id_of( $routine );
			$critical = $this->routines()->is_critical( $routine );
			try {
				if ( '' === $routine->runs_for( $ability ) ) {
					if ( $critical ) {
						$owners[ $id ] = self::not_needed( $call, $id, $routine );
					}
					continue;
				}
				$was_error          = $result->is_error();
				$result             = $routine->after( $call, $result, $node );
				$skipped            = $call->step_skipped;
				$call->step_skipped = false; // Its own skip: the next routine of the node starts without it.
				if ( $critical ) {
					$owners[ $id ] = ( ! $was_error && $result->is_error() ) ? 'error' : ( $skipped ? 'skip' : 'pass' );
					$made[]        = $owners[ $id ];
				} elseif ( ! isset( $call->step_routines[ $id ] ) ) {
					$call->routine( $id, 'ran' );
				}
			} catch ( \Throwable $e ) {
				$call->step_skipped = false;
				if ( ! $critical ) {
					$call->routine( $id, 'failed', get_class( $e ) . ': ' . $e->getMessage() );
					continue;
				}
				// The call becomes an error; the following routines and nodes still run, so the
				// journal puts back what changed and the result is scrubbed and logged.
				$result        = self::routine_error( $node, $e );
				$owners[ $id ] = 'exception';
				$made[]        = 'exception';
			}
		}
		$status = self::status( $made, $call );
		$detail = array();
		if ( ! $had_health && null !== $result->health ) {
			$detail['health'] = $result->health['ok'] ?? null;
		}
		if ( ! $had_change && null !== $result->change ) {
			$detail['change'] = $result->change['ids'] ?? array();
		}
		self::trace( $call, $node, 'after', $status, $start, in_array( $status, array( 'pass', 'skip' ), true ) ? null : $result, $detail, $owners );
		return $result;
	}

	/**
	 * A critical routine that does not run for this tool is in the step all the same, skipped: with
	 * the reason it gives (Routine::not_needed(), also the note of the step when it has none yet, as
	 * the stages wrote it),
	 * or "not needed for this tool". The reason only describes: one that breaks gives the generic one.
	 * It is not a skip of the routine that runs next, so the step's own skip flag is left alone.
	 *
	 * @return string The status it made of the step: skip.
	 */
	private static function not_needed( Call $call, string $id, Routine $routine ): string {
		if ( '' === $id || isset( $call->step_routines[ $id ] ) ) {
			return 'skip';
		}
		try {
			$reason = trim( (string) $routine->not_needed( $call ) );
		} catch ( \Throwable $e ) {
			$reason = '';
		}
		if ( '' === $reason ) {
			$call->routine( $id, 'skipped', 'not needed for this tool' );
			return 'skip';
		}
		if ( null === $call->step_note ) {
			$call->step_note = $reason; // A note another routine of the step left stays.
		}
		$call->routine( $id, 'skipped', $reason );
		return 'skip';
	}

	/**
	 * The status of a step that did not stop the call, from what its critical routines that ran made
	 * of it: exception when one broke, error when one turned a success into an error, skip when every
	 * one skipped itself, pass otherwise. Without such a routine (none, or none that runs for this
	 * tool): pass when a routine ran or failed (one that threw is failed, with why); skip when every
	 * routine skipped (it only noted something) or none recorded anything.
	 *
	 * @param string[] $made What each critical routine that ran made of the step, in order.
	 */
	private static function status( array $made, Call $call ): string {
		if ( ! $made ) {
			$statuses = array_column( $call->step_routines, 'status' );
			return array_intersect( $statuses, array( 'ran', 'failed' ) ) ? 'pass' : 'skip';
		}
		foreach ( array( 'exception', 'error' ) as $worst ) {
			if ( in_array( $worst, $made, true ) ) {
				return $worst;
			}
		}
		return array( 'skip' ) === array_values( array_unique( $made ) ) ? 'skip' : 'pass';
	}

	/**
	 * The before phase of the routines on the nodes that run only after the tool, right before it:
	 * one step per node that has such a routine for this tool.
	 *
	 * @return Result|null The Result of a routine that stops the call, or null.
	 */
	private function run_early( Ability $ability, Call $call ): ?Result {
		foreach ( Nodes::AFTER as $node ) {
			if ( in_array( $node, Nodes::BEFORE, true ) || ( $call->is_child() && ! Nodes::children( $node ) ) ) {
				continue;
			}
			$routines = $this->routines()->at( $node, 'before' );
			$runs     = array_filter(
				$routines,
				static function ( Routine $routine ) use ( $ability ): bool {
					try {
						return '' !== $routine->runs_for( $ability );
					} catch ( \Throwable $e ) {
						return true; // before() records it as failed.
					}
				}
			);
			if ( ! $runs ) {
				continue;
			}
			$result = $this->before( $node, $routines, $ability, $call );
			if ( $result ) {
				return $result;
			}
		}
		return null;
	}

	/** Clears what the previous step said of itself. */
	private static function open_step( Call $call ): void {
		$call->step_note     = null;
		$call->step_skipped  = false;
		$call->step_routines = array();
	}

	/**
	 * Appends one step to the call trace.
	 *
	 * @param array<string, string> $owners The critical routines that worked in the step, id => what
	 *                                      they made of it (a status of step; id '' reports nothing):
	 *                                      each is reported in it. None for the step of the routines
	 *                                      alone (run_early()).
	 */
	private static function trace( Call $call, string $stage, string $phase, string $status, float $start, ?Result $result, array $detail = array(), array $owners = array() ): void {
		$step = array(
			'stage'  => $stage,
			'phase'  => $phase,
			'status' => $status,
			'ms'     => round( ( microtime( true ) - $start ) * 1000, 2 ),
		);
		if ( $result && $result->is_error() && in_array( $status, array( 'stop', 'error', 'exception' ), true ) ) {
			$step['code'] = (string) $result->error->get_error_code();
		} elseif ( $result && 'stop' === $status && $result->dry_run ) {
			$step['code'] = 'dry_run';
		}
		if ( null !== $call->step_note ) {
			$step['note'] = $call->step_note;
		}
		$routines = $call->step_routines;
		unset( $owners[''] );
		// A stop that a routine that is not critical made is that routine's: the critical ones ran.
		$stopped_by_added = 'stop' === $status && in_array( 'stopped', array_column( array_diff_key( $routines, $owners ), 'status' ), true );
		foreach ( $owners as $owner => $made ) {
			// A step of a critical routine always reports it; a stop or a failure outranks what it said.
			$ended = array(
				'stop'      => 'stopped',
				'error'     => 'failed',
				'exception' => 'failed',
				'skip'      => 'skipped',
			);
			if ( isset( $ended[ $made ] ) && ! $stopped_by_added ) {
				$routines[ $owner ] = array_merge( array( 'summary' => '', 'facts' => array() ), $routines[ $owner ] ?? array(), array( 'status' => $ended[ $made ] ) );
			} elseif ( ! isset( $routines[ $owner ] ) ) {
				$routines[ $owner ] = array( 'status' => 'ran', 'summary' => '', 'facts' => array() );
			}
		}
		if ( $routines ) {
			$step['routines'] = $routines;
		}
		if ( $detail ) {
			$step['detail'] = $detail;
		}
		$call->trace[] = $step;
	}

	/**
	 * What the AI gets when a critical routine breaks: the code and words of the stages, which the
	 * traces and the AI know (synenia_stage_error, "stage" kept as the stored data names it), with
	 * what it threw cleaned of secrets (the routine may break after the result was cleaned).
	 */
	private static function routine_error( string $node, \Throwable $e ): Result {
		return Result::fail( new \WP_Error( 'synenia_stage_error', (string) Scrubber::message( 'Synenia stage "' . $node . '" failed: ' . get_class( $e ) . ': ' . $e->getMessage() ) ) );
	}
}
