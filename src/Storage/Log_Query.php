<?php
/**
 * Reading the call log: the views of MCP Activity and of the Log page, the filters, one row, the latest calls. Call_Log writes the rows; this class only reads them.
 */

namespace Synenia\Storage;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

final class Log_Query {

	/** Views of the back end journal, as SQL conditions on type and outcome. */
	const VIEWS = array(
		'changes'  => "type IN ('change','code','undo','external')",
		'problems' => "outcome IN ('blocked','error','restored')",
		'system'   => "type = 'system'",
		'calls'    => "type <> 'system'",
		'all'      => '1=1',
	);

	/**
	 * @param array $filters view (changes|problems|system|all), type, since (Y-m-d H:i:s), search.
	 */
	public static function query( array $filters, int $limit = 50, int $offset = 0 ): array {
		global $wpdb;
		Call_Log::maybe_install();
		$sql  = 'SELECT * FROM ' . Call_Log::table() . ' WHERE ' . self::where( $filters ) . ' ORDER BY id DESC';
		$sql .= $wpdb->prepare( ' LIMIT %d OFFSET %d', max( 1, min( 500, $limit ) ), max( 0, $offset ) );
		$rows = $wpdb->get_results( $sql, ARRAY_A ); // phpcs:ignore
		return is_array( $rows ) ? $rows : array();
	}

	/** Columns of light(): what the list of blocks shows, without the stored request and response. */
	const LIGHT = "id, created, user_id, ability, type, outcome, session_id, source, client, app_password, reason, user_request, duration_ms, module, server, request_id, call_id, LEFT( error, 120 ) AS error, CASE WHEN type = 'mcp' THEN input ELSE '' END AS input";

	/**
	 * The newest rows without their heavy columns, for the blocks of the activity page.
	 *
	 * @param array $filters As query().
	 */
	public static function light( array $filters, int $limit ): array {
		global $wpdb;
		Call_Log::maybe_install();
		$sql  = 'SELECT ' . self::LIGHT . ' FROM ' . Call_Log::table() . ' WHERE ' . self::where( $filters ) . ' ORDER BY id DESC';
		$sql .= $wpdb->prepare( ' LIMIT %d', max( 1, min( 10000, $limit ) ) );
		$rows = $wpdb->get_results( $sql, ARRAY_A ); // phpcs:ignore
		return is_array( $rows ) ? $rows : array();
	}

	public static function count( array $filters ): int {
		global $wpdb;
		Call_Log::maybe_install();
		return (int) $wpdb->get_var( 'SELECT COUNT(*) FROM ' . Call_Log::table() . ' WHERE ' . self::where( $filters ) ); // phpcs:ignore
	}

	/** @return int[] Users that appear in the log, for the journal filter. */
	public static function user_ids(): array {
		global $wpdb;
		Call_Log::maybe_install();
		return array_map( 'intval', (array) $wpdb->get_col( 'SELECT DISTINCT user_id FROM ' . Call_Log::table() . ' WHERE user_id > 0 LIMIT 50' ) ); // phpcs:ignore
	}

	/** @return string[] Modules that appear in the log, for the journal filter. */
	public static function modules(): array {
		global $wpdb;
		Call_Log::maybe_install();
		return array_map( 'strval', (array) $wpdb->get_col( 'SELECT DISTINCT module FROM ' . Call_Log::table() . " WHERE module <> '' ORDER BY module LIMIT 100" ) ); // phpcs:ignore
	}

	/**
	 * MCP server of the requests that carried these calls, for rows written before the server
	 * was stored on the call (one query for a whole page).
	 *
	 * @param string[] $request_ids Request ids.
	 * @return array<string, string> Request id => server id.
	 */
	public static function servers_for( array $request_ids ): array {
		global $wpdb;
		$ids = array_values( array_unique( array_filter( array_map( 'strval', $request_ids ), static fn( $v ): bool => '' !== (string) $v ) ) );
		if ( ! $ids ) {
			return array();
		}
		$in   = implode( ',', array_map( static fn( $id ) => $wpdb->prepare( '%s', $id ), $ids ) );
		$rows = (array) $wpdb->get_results( 'SELECT request_id, server, input FROM ' . Call_Log::table() . " WHERE type = 'mcp' AND request_id IN ({$in})", ARRAY_A ); // phpcs:ignore
		$out  = array();
		foreach ( $rows as $row ) {
			$server = (string) $row['server'];
			if ( '' === $server ) {
				$input  = json_decode( (string) $row['input'], true );
				$server = Activity::server_of_route( is_array( $input ) ? (string) ( $input['route'] ?? '' ) : '' );
			}
			if ( '' !== $server ) {
				$out[ (string) $row['request_id'] ] = $server;
			}
		}
		return $out;
	}

	public static function get( int $id ): ?array {
		global $wpdb;
		Call_Log::maybe_install();
		$row = $wpdb->get_row( $wpdb->prepare( 'SELECT * FROM ' . Call_Log::table() . ' WHERE id = %d', $id ), ARRAY_A ); // phpcs:ignore
		return is_array( $row ) ? $row : null;
	}

	private static function where( array $filters ): string {
		global $wpdb;
		$view  = $filters['view'] ?? 'changes';
		$parts = array( self::VIEWS[ $view ] ?? self::VIEWS['changes'] );
		if ( ! empty( $filters['type'] ) ) {
			$parts[] = $wpdb->prepare( 'type = %s', (string) $filters['type'] );
		}
		if ( ! empty( $filters['since'] ) ) {
			$parts[] = $wpdb->prepare( 'created >= %s', (string) $filters['since'] );
		}
		if ( ! empty( $filters['until'] ) ) {
			$parts[] = $wpdb->prepare( 'created <= %s', (string) $filters['until'] );
		}
		if ( ! empty( $filters['outcome'] ) ) {
			$parts[] = $wpdb->prepare( 'outcome = %s', (string) $filters['outcome'] );
		}
		if ( ! empty( $filters['source'] ) ) {
			$parts[] = $wpdb->prepare( 'source = %s', (string) $filters['source'] );
			if ( 'synenia' === $filters['source'] ) {
				$parts[] = "type <> 'system'";
			}
		}
		if ( ! empty( $filters['abilities'] ) ) {
			$names   = array_map( static fn( $name ) => $wpdb->prepare( '%s', (string) $name ), (array) $filters['abilities'] );
			$parts[] = 'ability IN (' . implode( ',', $names ) . ')';
		}
		// An MCP request that carried a call says nothing more than the call: keep only the ones
		// that failed before reaching an ability, and the ones on other MCP servers.
		if ( ! empty( $filters['hide_carried'] ) ) {
			$table   = Call_Log::table();
			// A request on another MCP server (not the one of Synenia) has no call row to stand for
			// it: it stays, or what an AI did through that server would not be listed at all. The OAuth
			// server (claude.ai) is one of Synenia's: its handshakes say nothing and are left out.
			$own     = implode( ', ', array_map( static fn( $id ) => $wpdb->prepare( '%s', $id ), \Synenia\Connection\Adapter::own_servers() ) );
			$parts[] = "NOT ( type = 'mcp' AND ( ( outcome = 'ok' AND server IN ( '', {$own} ) ) OR ( request_id <> '' AND EXISTS ( SELECT 1 FROM {$table} c WHERE c.request_id = {$table}.request_id AND c.type <> 'mcp' ) ) ) )";
		}
		if ( ! empty( $filters['module'] ) ) {
			$parts[] = $wpdb->prepare( 'module = %s', (string) $filters['module'] );
		}
		if ( ! empty( $filters['request_id'] ) ) {
			$parts[] = $wpdb->prepare( 'request_id = %s', (string) $filters['request_id'] );
		}
		// One session; "-" asks for the calls made outside any session.
		if ( ! empty( $filters['session'] ) ) {
			$parts[] = '-' === $filters['session'] ? "session_id IN ( '', 'none' )" : $wpdb->prepare( 'session_id = %s', (string) $filters['session'] );
		}
		if ( ! empty( $filters['user_id'] ) ) {
			$parts[] = $wpdb->prepare( 'user_id = %d', (int) $filters['user_id'] );
		}
		if ( ! empty( $filters['search'] ) ) {
			$like    = '%' . $wpdb->esc_like( (string) $filters['search'] ) . '%';
			$parts[] = $wpdb->prepare( '(ability LIKE %s OR input LIKE %s)', $like, $like );
		}
		return implode( ' AND ', $parts );
	}

	/**
	 * Latest rows, newest first.
	 *
	 * @param int    $limit   Max rows.
	 * @param string $ability Optional ability filter.
	 */
	public static function recent( int $limit = 50, string $ability = '', int $user_id = 0, bool $calls_only = false ): array {
		global $wpdb;
		Call_Log::maybe_install();

		$limit = max( 1, min( 500, $limit ) );
		$table = Call_Log::table();
		$where = array( '1=1' );
		if ( '' !== $ability ) {
			$where[] = $wpdb->prepare( 'ability = %s', $ability );
		}
		if ( $user_id > 0 ) {
			$where[] = $wpdb->prepare( 'user_id = %d', $user_id );
		}
		if ( $calls_only ) {
			// Without the MCP requests that only carried a call, and without the reads of this log.
			$where[] = "ability NOT LIKE 'mcp/%' AND ability <> 'synenia/read-call-log'";
		}
		$rows = $wpdb->get_results( $wpdb->prepare( "SELECT * FROM {$table} WHERE " . implode( ' AND ', $where ) . ' ORDER BY id DESC LIMIT %d', $limit ), ARRAY_A ); // phpcs:ignore
		return is_array( $rows ) ? $rows : array();
	}

	/**
	 * When the last call of an AI arrived (UTC, Y-m-d H:i:s), of any person; '' when there is none.
	 * The same rows as the list of MCP Activity: everything but the events of the Log.
	 */
	public static function last_call(): string {
		global $wpdb;
		Call_Log::maybe_install();
		$created = $wpdb->get_var( 'SELECT created FROM ' . Call_Log::table() . " WHERE type <> 'system' ORDER BY id DESC LIMIT 1" ); // phpcs:ignore
		return is_string( $created ) ? $created : '';
	}
}
