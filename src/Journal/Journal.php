<?php
/**
 * Change journal: the state of every target before a change, so the change can be undone.
 *
 * begin() photographs the declared targets; commit() records a row for each target that
 * changed; discard() puts changed targets back at once (automatic restore); undo() puts a
 * committed change back, refusing when the target changed since (unless forced).
 */

namespace Synenia\Journal;

use Synenia\Kernel\Call;
use WP_Error;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

final class Journal {

	const ABSENT = '0000000000000000000000000000000000000000000000000000000000000000';

	/** @var Journal_Store */
	private $store;

	/** @var array<string, Target_Type> */
	private $types = array();

	/**
	 * @param Journal_Store $store   Row storage.
	 * @param Target_Type[] $types   Known target types.
	 */
	public function __construct( Journal_Store $store, array $types ) {
		$this->store = $store;
		foreach ( $types as $type ) {
			$this->types[ $type->type() ] = $type;
		}
	}

	/**
	 * Deletes the copies of files and folders that no kept row points at any more, after the rows
	 * themselves were deleted. A copy written in the last day is kept: a call may be using it.
	 *
	 * @return int How many copies were deleted.
	 */
	public function prune_copies( string $dir, int $now ): int {
		if ( ! is_dir( $dir ) ) {
			return 0;
		}
		$used    = $this->store->copies_in_use();
		$deleted = 0;
		// Two patterns instead of GLOB_BRACE, which some systems lack.
		foreach ( array_merge( (array) glob( $dir . '/*.php' ), (array) glob( $dir . '/*.zip' ) ) as $file ) {
			$name = basename( (string) $file );
			if ( 'index.php' === $name || isset( $used[ $name ] ) || (int) @filemtime( (string) $file ) > $now - DAY_IN_SECONDS ) { // phpcs:ignore
				continue;
			}
			if ( @unlink( (string) $file ) ) { // phpcs:ignore
				++$deleted;
			}
		}
		return $deleted;
	}

	public function store(): Journal_Store {
		return $this->store;
	}

	/** Order-independent hash of a state; null (absent) has a fixed hash. */
	public static function hash( ?array $state ): string {
		return null === $state ? self::ABSENT : hash( 'sha256', (string) wp_json_encode( self::canonical( $state ) ) );
	}

	/**
	 * The hash undo compares to tell whether a target changed since the change: of the whole state,
	 * or of the part a Conflict_Scope type names.
	 */
	public static function conflict_hash( Target_Type $type, ?array $state ): string {
		return null !== $state && $type instanceof Conflict_Scope ? self::hash( $type->conflict_part( $state ) ) : self::hash( $state );
	}

	/** conflict_hash() for a stored change, by the name of its type (the detail page). */
	public function drift_hash( string $type, ?array $state ): string {
		return isset( $this->types[ $type ] ) ? self::conflict_hash( $this->types[ $type ], $state ) : self::hash( $state );
	}

	private static function canonical( $value ) {
		if ( ! is_array( $value ) ) {
			return $value;
		}
		ksort( $value );
		return array_map( array( __CLASS__, 'canonical' ), $value );
	}

	public static function encode( ?array $state ): ?string {
		return null === $state ? null : base64_encode( (string) gzcompress( (string) wp_json_encode( $state ) ) ); // phpcs:ignore
	}

	public static function decode( ?string $blob ): ?array {
		if ( null === $blob || '' === $blob ) {
			return null;
		}
		$json = @gzuncompress( (string) base64_decode( $blob ) ); // phpcs:ignore
		$data = false === $json ? null : json_decode( $json, true );
		return is_array( $data ) ? $data : null;
	}

	/**
	 * Tells the modules that a target was put back without the usual WordPress hooks (restores
	 * write straight to the database), so they can clear their own caches.
	 */
	private static function restored( string $type, string $id, $applied, ?array $previous ): void {
		if ( true === $applied ) {
			do_action( 'synenia_journal_restored', $type, $id, $previous );
		}
	}

	/** Current state of a target, or null (missing target or unknown type). */
	public function current( string $type, string $id ): ?array {
		try {
			return $this->type( $type )->snapshot( $id );
		} catch ( \Throwable $e ) {
			return null;
		}
	}

	/** Whether changing this target changes the PHP the site loads (unknown type: no). */
	public function runs_php( Target $target ): bool {
		try {
			return $this->type( $target->type )->runs_php( $target->id );
		} catch ( \Throwable $e ) {
			return false;
		}
	}

	/** Like runs_php(), null when the type is unknown or cannot tell (the Confirmation routine asks then). */
	public function may_run_php( Target $target ): ?bool {
		try {
			return $this->type( $target->type )->runs_php( $target->id );
		} catch ( \Throwable $e ) {
			return null;
		}
	}

	private function type( string $name ): Target_Type {
		if ( ! isset( $this->types[ $name ] ) ) {
			throw new \RuntimeException( esc_html( 'Unknown journal target type: ' . $name ) );
		}
		return $this->types[ $name ];
	}

	/**
	 * Photographs the targets before the change.
	 *
	 * @param Target[] $targets Targets.
	 * @throws \RuntimeException When a target type cannot save its state: the write must not run.
	 */
	public function begin( Call $call, array $targets ): void {
		$entries = array();
		foreach ( $targets as $target ) {
			$before                    = $this->type( $target->type )->snapshot( $target->id );
			$entries[ $target->key() ] = array(
				'target'      => $target,
				'before'      => $before,
				'before_hash' => self::hash( $before ),
			);
		}
		$call->context['journal'] = $entries;
	}

	/**
	 * A target that did not exist when the call began and was created by it (a post added by a
	 * watched ability, #79): its state before is none, so undo removes it.
	 */
	public function add_created( Call $call, Target $target ): void {
		if ( ! isset( $call->context['journal'] ) || isset( $call->context['journal'][ $target->key() ] ) ) {
			return;
		}
		$call->context['journal'][ $target->key() ] = array(
			'target'      => $target,
			'before'      => null,
			'before_hash' => self::hash( null ),
		);
	}

	/**
	 * Records a row for each target that changed.
	 *
	 * @return array|null ['ids', 'targets', 'undo', 'unrecorded'] or null when nothing changed.
	 *                    'unrecorded' lists targets whose row could not be stored (not undoable).
	 */
	public function commit( Call $call ): ?array {
		$ids        = array();
		$targets    = array();
		$unrecorded = array();
		$changed    = false;
		foreach ( $call->context['journal'] ?? array() as $key => $entry ) {
			$type  = $this->type( $entry['target']->type );
			$after = $type->snapshot( $entry['target']->id );
			$hash  = self::hash( $after );
			if ( $hash === $entry['before_hash'] ) {
				continue;
			}
			$changed   = true;
			$too_large = ! empty( $entry['before']['too_large'] ) || ! empty( $after['too_large'] );
			$note      = null;
			if ( $too_large ) {
				$note = (string) ( ( ! empty( $after['too_large'] ) ? $after['reason'] ?? null : null ) ?? $entry['before']['reason'] ?? 'No copy was kept.' );
			}
			$id        = $this->store->insert(
				$this->row(
					$call,
					$entry,
					self::conflict_hash( $type, $after ),
					null === $entry['before'] ? 'create' : ( null === $after ? 'delete' : 'update' ),
					$too_large ? 'not_undoable' : 'active',
					$note
				)
			);
			if ( $id > 0 ) {
				$ids[]     = $id;
				$targets[] = $key;
			} else {
				$unrecorded[] = $key;
			}
		}
		unset( $call->context['journal'] );
		if ( ! $changed ) {
			return null;
		}
		return array(
			'ids'        => $ids,
			'targets'    => $targets,
			'undo'       => 'synenia/undo-change',
			'unrecorded' => $unrecorded,
		);
	}

	/**
	 * Puts back the targets that changed during the call (automatic restore).
	 *
	 * @return array{restored: string[], failed: array<string, string>} Keys put back, and keys
	 *               that could not be put back with the reason.
	 */
	public function discard( Call $call, string $reason ): array {
		$restored = array();
		$failed   = array();
		foreach ( $call->context['journal'] ?? array() as $key => $entry ) {
			$type    = $this->type( $entry['target']->type );
			$current = $type->snapshot( $entry['target']->id );
			if ( self::hash( $current ) === $entry['before_hash'] ) {
				continue;
			}
			if ( ! empty( $entry['before']['too_large'] ) ) {
				$applied = new WP_Error( 'synenia_not_undoable', 'no copy was kept (too large)' );
			} else {
				$applied = $type->restore( $entry['target']->id, $entry['before'] );
				self::restored( $entry['target']->type, $entry['target']->id, $applied, $current );
			}
			if ( $applied instanceof WP_Error ) {
				$failed[ $key ] = $applied->get_error_message();
				$this->store->insert( $this->row( $call, $entry, self::hash( $current ), 'update', 'restore_failed', $reason . ': ' . $applied->get_error_message() ) );
			} else {
				$restored[] = $key;
				$this->store->insert( $this->row( $call, $entry, self::hash( $current ), 'update', 'restored', $reason ) );
			}
		}
		if ( ! empty( $call->context['undo_of'] ) && ! $failed ) {
			$this->store->update_status( (int) $call->context['undo_of'], 'active', null );
		}
		unset( $call->context['journal'] );
		return array(
			'restored' => $restored,
			'failed'   => $failed,
		);
	}

	/** Agent-facing sentence about a discard outcome, or '' when nothing was changed. */
	public static function describe_discard( array $outcome, string $what ): string {
		$text = '';
		if ( $outcome['restored'] ) {
			$text .= $what . ', so what it had already changed was put back: ' . implode( ', ', $outcome['restored'] ) . '. ';
		}
		if ( $outcome['failed'] ) {
			$parts = array();
			foreach ( $outcome['failed'] as $key => $why ) {
				$parts[] = $key . ' (' . $why . ')';
			}
			$text .= $what . ' and these changes could NOT be put back: ' . implode( ', ', $parts ) . '. Check them by hand now.';
		}
		return trim( $text );
	}

	/**
	 * Undoes a committed change.
	 *
	 * @param int  $id     Change id.
	 * @param bool $force  Undo even if the target changed since.
	 * @param bool $record Write the redo row here. False when the undo runs inside a call whose
	 *                     Copy routine records it (with undo_of from the call context).
	 * @return array|WP_Error
	 */
	public function undo( int $id, bool $force = false, bool $record = true ) {
		$row = $this->store->get( $id );
		if ( ! $row ) {
			return new WP_Error( 'synenia_change_not_found', 'Change not found: ' . $id );
		}
		if ( 'undone' === $row['status'] ) {
			return new WP_Error( 'synenia_already_undone', 'Change ' . $id . ' was already undone.' );
		}
		if ( 'active' !== $row['status'] ) {
			return new WP_Error( 'synenia_not_undoable', 'Change ' . $id . ' cannot be undone (' . $row['status'] . ( $row['reason'] ? ': ' . $row['reason'] : '' ) . ').' );
		}
		$type    = $this->type( $row['target_type'] );
		$current = $type->snapshot( $row['target_id'] );
		if ( ! $force && self::conflict_hash( $type, $current ) !== $row['after_hash'] ) {
			return new WP_Error(
				'synenia_undo_conflict',
				'"' . $row['label'] . '" changed after change ' . $id . ', so undoing it would also wipe the later change. Look at the current state first; pass force=true to undo anyway.'
			);
		}
		$before = self::decode( $row['before_state'] );
		$lost   = $type instanceof Undo_Losses ? $type->losses( $row['target_id'], $before, $current ) : array();
		$note   = $type instanceof Undo_Losses ? $type->undo_note( $row['target_id'], $before, $current ) : '';
		if ( $lost && ! $force ) {
			return new WP_Error(
				'synenia_undo_conflict',
				'Undoing change ' . $id . ' ("' . $row['label'] . '") would also delete what was set after it: ' . implode( ', ', $lost ) . '. Tell the user what would be lost; pass force=true to undo anyway.'
			);
		}
		$applied = $type->restore( $row['target_id'], $before );
		self::restored( $row['target_type'], $row['target_id'], $applied, $current );
		if ( $applied instanceof WP_Error ) {
			return $applied;
		}
		$now      = $type->snapshot( $row['target_id'] );
		$verified = self::hash( $now ) === self::hash( $before );
		$redo_id  = $record ? $this->store->insert(
			array(
				'created'      => gmdate( 'Y-m-d H:i:s' ),
				'call_id'      => $row['call_id'],
				'session_id'   => $row['session_id'],
				'user_id'      => (int) get_current_user_id(),
				'ability'      => 'synenia/undo-change',
				'target_type'  => $row['target_type'],
				'target_id'    => $row['target_id'],
				'label'        => $row['label'],
				'action'       => 'create' === $row['action'] ? 'delete' : ( 'delete' === $row['action'] ? 'create' : 'update' ),
				'before_state' => self::encode( $current ),
				'after_hash'   => self::conflict_hash( $type, $now ),
				'status'       => 'active',
				'reason'       => null,
				'undo_of'      => $id,
			)
		) : null;
		$this->store->update_status( $id, 'undone', null );
		if ( ! empty( $row['undo_of'] ) ) {
			// Undoing an undo is a redo: the original change is in effect again and can be undone.
			$this->store->update_status( (int) $row['undo_of'], 'active', null );
		}

		$out = array(
			'undone'         => $id,
			'target'         => $row['target_type'] . ':' . $row['label'],
			'redo_change_id' => $redo_id,
			'verified'       => $verified,
		);
		if ( $lost ) {
			$out['lost'] = $lost; // Deleted with force: the redo change puts them back.
		}
		if ( '' !== $note ) {
			$out['note'] = $note;
		}
		return $out;
	}

	private function row( Call $call, array $entry, string $after_hash, string $action, string $status, ?string $reason ): array {
		$target = $entry['target'];
		return array(
			'created'      => gmdate( 'Y-m-d H:i:s' ),
			'call_id'      => $call->root()->id,
			'session_id'   => $call->session_id,
			'user_id'      => $call->user_id,
			'ability'      => $call->ability,
			'target_type'  => $target->type,
			'target_id'    => $target->id,
			'label'        => $this->type( $target->type )->label( $target->id ),
			'action'       => $action,
			'before_state' => self::encode( $entry['before'] ),
			'after_hash'   => $after_hash,
			'status'       => $status,
			'reason'       => $reason,
			'undo_of'      => $call->context['undo_of'] ?? null,
		);
	}
}
