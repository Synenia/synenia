<?php
/**
 * Routine Copy (Base, critical), in the journal node, before and after the tool: the undo safety
 * net. Before a write it photographs the targets the tool declares (Journal::begin); after it
 * records the change in the change journal (Journal::commit), or puts the copy back when the call
 * ended in an error (Journal::discard). It runs for the writes that declare what they touch
 * (Ability::targets()) and act on the site; for a read, a tool that acts outside the site or one
 * that declares no targets it is not needed (runs_for() is ''), and the trace says why. A tool
 * that declares targets but names none for a call goes through the journal, and the trace says it
 * cannot be undone. A copy that cannot be saved stops the call (synenia_journal_failed).
 *
 * It replaces the journal stage with the same copies, restores, codes, notes and context: the
 * routines added after it read $call->context['change_ids'] and $call->context['change_id'].
 */

namespace Synenia\Kernel\Routines;

use Synenia\Journal\Journal;
use Synenia\Kernel\Ability;
use Synenia\Kernel\Base_Routine;
use Synenia\Kernel\Call;
use Synenia\Kernel\Fact;
use Synenia\Kernel\Result;
use Synenia\Kernel\Risk;
use Synenia\Kernel\Routines;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

final class Copy extends Base_Routine {

	const ID = Routines::COPY;

	const NO_TARGETS = 'the interface declares no targets for this call: the change cannot be undone';

	const NOTHING_KEPT = 'nothing was kept before';

	/** @var Journal */
	private $journal;

	public function __construct( Journal $journal ) {
		$this->journal = $journal;
	}

	public function id(): string {
		return self::ID;
	}

	public function critical(): bool {
		return true;
	}

	public function info(): array {
		return array(
			'label' => __( 'Copy', 'synenia' ),
			'icon'  => 'admin-page',
			'what'  => __( 'Keeps what is about to change, so it can be undone.', 'synenia' ),
			'limit' => __( 'The database is never copied: after an update the way back is the backup of the hosting. Code run once (with Synenia Pro) leaves no copy.', 'synenia' ),
		);
	}

	public function points(): array {
		return array(
			array(
				'node'    => 'journal',
				'phase'   => 'before',
				'does'    => array( __( 'The file, setting, content or plugin folder the tool names is copied.', 'synenia' ) ),
				'effect'  => 'can-stop',
				'options' => array(),
			),
			array(
				'node'    => 'journal',
				'phase'   => 'after',
				'does'    => array( __( 'The copy is listed in MCP Activity, with an Undo button.', 'synenia' ), __( 'If the site breaks, the Site check routine puts this copy back.', 'synenia' ) ),
				'effect'  => 'can-undo',
				'options' => array(),
			),
		);
	}

	/** The ability's targets, computed once per call. */
	public static function targets( Call $call ): array {
		if ( ! array_key_exists( 'targets', $call->context ) ) {
			$call->context['targets'] = $call->definition->targets( $call );
		}
		return $call->context['targets'];
	}

	/**
	 * The writes that declare what they touch and act on the site: a read keeps nothing, a tool
	 * that acts outside the site (an email) or declares no targets cannot be undone.
	 */
	public function runs_for( Ability $ability ): string {
		return Risk::writes( $ability->risk ) && ! $ability->external && $ability->declares_targets() ? 'always' : '';
	}

	/** Why it keeps nothing, before the tool and after it, as the stage wrote it. */
	public function not_needed( Call $call ): string {
		if ( $call->ran ) {
			return self::NOTHING_KEPT;
		}
		return Risk::writes( $call->definition->risk ) ? self::NO_TARGETS : 'the interface is "read": nothing to keep';
	}

	public function before( Call $call, string $node ): ?Result {
		$targets = self::targets( $call );
		if ( $targets ) {
			$keys = array_map( static fn( $t ) => $t->key(), $targets );
			$call->noted(
				self::ID,
				'applied: the interface declares what it touches; ' . count( $targets ) . ' target(s) saved: ' . implode( ', ', array_slice( $keys, 0, 5 ) ),
				array( Fact::items( 'Saved', $keys ) )
			);
		} else {
			$call->skipped( self::ID, self::NO_TARGETS );
		}
		try {
			$this->journal->begin( $call, $targets );
		} catch ( \Throwable $e ) {
			unset( $call->context['journal'] );
			return Result::fail(
				new \WP_Error(
					'synenia_journal_failed',
					'Could not save the current state of what this call would change (' . $e->getMessage() . '), so nothing was changed. Check that wp-content/synenia is writable and the disk is not full.'
				)
			);
		}
		return null;
	}

	public function after( Call $call, Result $result, string $node ): Result {
		if ( ! empty( $call->context['discarded'] ) || ! isset( $call->context['journal'] ) ) {
			$call->skipped( self::ID, ! empty( $call->context['discarded'] ) ? 'the change was already put back' : self::NOTHING_KEPT );
			return $result;
		}
		if ( $result->is_error() ) {
			$outcome                   = $this->journal->discard( $call, 'error' );
			$call->context['restored'] = ! empty( $outcome['restored'] );
			$text                      = Journal::describe_discard( $outcome, 'The call failed' );
			if ( '' !== $text ) {
				$result->notes[] = $text;
			}
			$call->routine( self::ID, 'ran', '' !== $text ? $text : 'put back after the error' );
			return $result;
		}
		$change = $this->journal->commit( $call );
		if ( $change && $change['unrecorded'] ) {
			$result->warnings[] = 'These changes were made but could not be recorded in the change journal, so they cannot be undone with synenia/undo-change: ' . implode( ', ', $change['unrecorded'] ) . '.';
		}
		if ( $change ) {
			unset( $change['unrecorded'] );
			$result->change = $change['ids'] ? $change : null;
			if ( $change['ids'] ) {
				// Text, not a link: no page shows one change by its id (the entry of the call is written later, in the log node).
				$call->routine( self::ID, 'ran', '', array_map( static fn( $id ) => array( 'Change', '#' . (int) $id ), $change['ids'] ) );
				// For the routines added after this step: the change journal rows this call wrote.
				$call->context['change_ids'] = array_map( 'intval', $change['ids'] );
				$call->context['change_id']  = $call->context['change_ids'][0];
			}
		}
		return $result;
	}
}
