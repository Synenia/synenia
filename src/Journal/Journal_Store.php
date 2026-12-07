<?php
/**
 * Storage of journal rows.
 */

namespace Synenia\Journal;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

interface Journal_Store {

	/** @return int New row id. */
	public function insert( array $row ): int;

	public function get( int $id ): ?array;

	public function update_status( int $id, string $status, ?string $reason ): void;

	/**
	 * @param array $filters session_id, ability, target (type:id), status, call_id, call_ids, undo_of, since and until (UTC, Y-m-d H:i:s), user_id, offset.
	 * @param int   $limit   Max rows, newest first.
	 */
	public function query( array $filters, int $limit ): array;

	/** Deletes rows created before a UTC date (Y-m-d H:i:s); returns how many. */
	public function delete_before( string $date ): int;

	/** @return array<string, true> File names of the copies (blobs, zips) the kept rows still point at. */
	public function copies_in_use(): array;
}
