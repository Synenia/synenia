<?php
/**
 * Journal rows in {prefix}synenia_changes.
 */

namespace Synenia\Journal;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

final class Wpdb_Journal_Store implements Journal_Store {

	const DB_VERSION        = '2';
	const DB_VERSION_OPTION = 'synenia_journal_db_version';

	/** Target types whose id is a path: kept relative to the WordPress root. */
	const PATH_TYPES = array( 'file', 'folder' );

	public static function table(): string {
		global $wpdb;
		return $wpdb->prefix . 'synenia_changes';
	}

	public static function install(): void {
		global $wpdb;
		require_once ABSPATH . 'wp-admin/includes/upgrade.php';
		$table   = self::table();
		$charset = $wpdb->get_charset_collate();
		dbDelta(
			"CREATE TABLE {$table} (
				id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
				created datetime NOT NULL,
				call_id varchar(36) NOT NULL DEFAULT '',
				session_id varchar(64) NOT NULL DEFAULT '',
				user_id bigint(20) unsigned NOT NULL DEFAULT 0,
				ability varchar(191) NOT NULL DEFAULT '',
				target_type varchar(32) NOT NULL,
				target_id text NOT NULL,
				label varchar(255) NOT NULL DEFAULT '',
				action varchar(10) NOT NULL,
				before_state longtext NULL,
				after_hash char(64) NOT NULL,
				status varchar(16) NOT NULL,
				reason varchar(255) NULL,
				undo_of bigint(20) unsigned NULL,
				PRIMARY KEY  (id),
				KEY created (created),
				KEY call_id (call_id),
				KEY session_id (session_id),
				KEY target (target_type, target_id(100))
			) {$charset};"
		);
		update_option( self::DB_VERSION_OPTION, self::DB_VERSION, false );
	}

	private static function maybe_install(): void {
		if ( get_option( self::DB_VERSION_OPTION ) !== self::DB_VERSION ) {
			self::install();
		}
	}

	public function insert( array $row ): int {
		global $wpdb;
		self::maybe_install();
		$row['reason'] = null === $row['reason'] ? null : mb_substr( (string) $row['reason'], 0, 255 );
		$row['label']  = mb_substr( (string) $row['label'], 0, 255 );
		if ( in_array( $row['target_type'] ?? '', self::PATH_TYPES, true ) ) {
			$row['target_id'] = \Synenia\Storage\Paths::portable( (string) $row['target_id'] );
		}
		$wpdb->insert( self::table(), $row );
		return (int) $wpdb->insert_id;
	}

	public function get( int $id ): ?array {
		global $wpdb;
		self::maybe_install();
		$row = $wpdb->get_row( $wpdb->prepare( 'SELECT * FROM ' . self::table() . ' WHERE id = %d', $id ), ARRAY_A ); // phpcs:ignore
		return $row ? self::typed( $row ) : null;
	}

	public function update_status( int $id, string $status, ?string $reason ): void {
		global $wpdb;
		self::maybe_install();
		$wpdb->update( self::table(), array( 'status' => $status, 'reason' => $reason ), array( 'id' => $id ) );
	}

	public function delete_before( string $date ): int {
		global $wpdb;
		self::maybe_install();
		return (int) $wpdb->query( $wpdb->prepare( 'DELETE FROM ' . self::table() . ' WHERE created < %s', $date ) ); // phpcs:ignore
	}

	public function copies_in_use(): array {
		global $wpdb;
		self::maybe_install();
		$used = array();
		$rows = $wpdb->get_col( "SELECT before_state FROM " . self::table() . " WHERE target_type IN ('file','folder') AND before_state IS NOT NULL" ); // phpcs:ignore
		foreach ( (array) $rows as $blob ) {
			$state = \Synenia\Journal\Journal::decode( (string) $blob );
			foreach ( array( 'blob', 'zip' ) as $key ) {
				if ( is_array( $state ) && ! empty( $state[ $key ] ) ) {
					$used[ basename( (string) $state[ $key ] ) ] = true;
				}
			}
		}
		return $used;
	}

	public function query( array $filters, int $limit ): array {
		global $wpdb;
		self::maybe_install();
		$where = array( '1=1' );
		$args  = array();
		if ( ! empty( $filters['session_id'] ) ) {
			$where[] = 'session_id = %s';
			$args[]  = (string) $filters['session_id'];
		}
		if ( ! empty( $filters['ability'] ) ) {
			$where[] = 'ability = %s';
			$args[]  = (string) $filters['ability'];
		}
		if ( ! empty( $filters['status'] ) ) {
			$where[] = 'status = %s';
			$args[]  = (string) $filters['status'];
		}
		if ( ! empty( $filters['call_id'] ) ) {
			$where[] = 'call_id = %s';
			$args[]  = (string) $filters['call_id'];
		}
		$ids = ! empty( $filters['call_ids'] ) && is_array( $filters['call_ids'] ) ? array_values( array_filter( $filters['call_ids'], 'is_string' ) ) : array();
		if ( $ids ) {
			$where[] = 'call_id IN (' . implode( ',', array_fill( 0, count( $ids ), '%s' ) ) . ')';
			array_push( $args, ...$ids );
		}
		if ( ! empty( $filters['since'] ) ) {
			$where[] = 'created >= %s';
			$args[]  = (string) $filters['since'];
		}
		if ( ! empty( $filters['until'] ) ) {
			$where[] = 'created <= %s';
			$args[]  = (string) $filters['until'];
		}
		if ( ! empty( $filters['user_id'] ) ) {
			$where[] = 'user_id = %d';
			$args[]  = (int) $filters['user_id'];
		}
		if ( ! empty( $filters['undo_of'] ) ) {
			$where[] = 'undo_of = %d';
			$args[]  = (int) $filters['undo_of'];
		}
		if ( ! empty( $filters['target'] ) && false !== strpos( (string) $filters['target'], ':' ) ) {
			list( $type, $id ) = explode( ':', (string) $filters['target'], 2 );
			$kept              = in_array( $type, self::PATH_TYPES, true ) ? \Synenia\Storage\Paths::portable( $id ) : $id;
			$where[]           = 'target_type = %s AND ( target_id = %s OR target_id = %s OR label = %s )';
			array_push( $args, $type, $kept, $id, $id );
		}
		$args[] = max( 1, min( 500, $limit ) );
		$args[] = max( 0, (int) ( $filters['offset'] ?? 0 ) );
		$sql    = 'SELECT id, created, call_id, session_id, user_id, ability, target_type, target_id, label, action, status, reason, undo_of FROM ' . self::table() . ' WHERE ' . implode( ' AND ', $where ) . ' ORDER BY id DESC LIMIT %d OFFSET %d';
		$rows = $wpdb->get_results( $wpdb->prepare( $sql, $args ), ARRAY_A ) ?: array(); // phpcs:ignore
		return array_map( array( __CLASS__, 'typed' ), $rows );
	}

	/** Numeric columns as integers ($wpdb returns strings); file and folder paths back to real paths. */
	private static function typed( array $row ): array {
		foreach ( array( 'id', 'user_id', 'undo_of' ) as $col ) {
			if ( isset( $row[ $col ] ) ) {
				$row[ $col ] = (int) $row[ $col ];
			}
		}
		if ( isset( $row['target_id'] ) && in_array( $row['target_type'] ?? '', self::PATH_TYPES, true ) ) {
			$row['target_id'] = \Synenia\Safety\Snippet_Files::moved( \Synenia\Storage\Paths::local( (string) $row['target_id'] ) );
		}
		return $row;
	}
}
