<?php
/**
 * Call log: one row per ability call (ability, user, input summary, outcome, duration). This
 * class owns the table and writes the rows; Log_Query reads them.
 */

namespace Synenia\Storage;

use Synenia\Output\Scrubber;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

final class Call_Log {

	const DB_VERSION        = '9';
	const DB_VERSION_OPTION = 'synenia_db_version';

	/** Rows kept; older rows are pruned. */
	const MAX_ROWS = 5000;

	/**
	 * The reason the AI gave, by call id, for the given calls (#121: list-changes shows why).
	 *
	 * @param string[] $call_ids Call ids.
	 * @return array<string, string>
	 */
	public static function reasons( array $call_ids ): array {
		global $wpdb;
		$ids = array_values( array_unique( array_filter( array_map( 'strval', $call_ids ) ) ) );
		if ( ! $ids ) {
			return array();
		}
		$marks = implode( ',', array_fill( 0, count( $ids ), '%s' ) );
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery, WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.PreparedSQLPlaceholders.UnfinishedPrepare
		$rows = (array) $wpdb->get_results( $wpdb->prepare( 'SELECT call_id, reason FROM ' . self::table() . " WHERE call_id IN ($marks) AND reason <> ''", $ids ), ARRAY_A );
		$out  = array();
		foreach ( $rows as $row ) {
			$out[ (string) $row['call_id'] ] = (string) $row['reason'];
		}
		return $out;
	}

	public static function table(): string {
		global $wpdb;
		return $wpdb->prefix . 'synenia_log';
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
				user_id bigint(20) unsigned NOT NULL DEFAULT 0,
				ability varchar(191) NOT NULL,
				status varchar(20) NOT NULL,
				error text NULL,
				input longtext NULL,
				duration_ms int(10) unsigned NOT NULL DEFAULT 0,
				call_id varchar(36) NOT NULL DEFAULT '',
				session_id varchar(64) NOT NULL DEFAULT '',
				parent_id varchar(36) NOT NULL DEFAULT '',
				type varchar(16) NOT NULL DEFAULT '',
				outcome varchar(16) NOT NULL DEFAULT '',
				reason varchar(500) NULL,
				user_request varchar(120) NULL,
				trace longtext NULL,
				response longtext NULL,
				source varchar(16) NOT NULL DEFAULT 'synenia',
				request_id varchar(36) NOT NULL DEFAULT '',
				granted_by varchar(64) NOT NULL DEFAULT '',
				client varchar(100) NOT NULL DEFAULT '',
				app_password varchar(100) NOT NULL DEFAULT '',
				module varchar(64) NOT NULL DEFAULT '',
				server varchar(100) NOT NULL DEFAULT '',
				PRIMARY KEY  (id),
				KEY created (created),
				KEY ability (ability),
				KEY call_id (call_id),
				KEY session_id (session_id),
				KEY type (type),
				KEY outcome (outcome),
				KEY source (source),
				KEY request_id (request_id),
				KEY module (module)
			) {$charset};"
		);
		$before = (string) get_option( self::DB_VERSION_OPTION );
		update_option( self::DB_VERSION_OPTION, self::DB_VERSION, false );
		if ( '' !== $before && (int) $before < 7 ) {
			self::fill_modules();
		}
	}

	/** Ability name → Synenia module id, for Activity. */
	public static function module_lookup(): callable {
		return static fn( string $ability ): string => \Synenia\Plugin::registry()->module_of( $ability );
	}

	/** Gives a module to the rows written before the column existed (one update per ability). */
	private static function fill_modules(): void {
		global $wpdb;
		$table    = self::table();
		$suppress = $wpdb->suppress_errors( true );
		$names    = (array) $wpdb->get_col( "SELECT DISTINCT ability FROM {$table} WHERE module = '' AND type NOT IN ('system','mcp') LIMIT 1000" ); // phpcs:ignore
		foreach ( $names as $name ) {
			$module = Activity::module_of( (string) $name, self::module_lookup() );
			if ( '' !== $module ) {
				$wpdb->query( $wpdb->prepare( "UPDATE {$table} SET module = %s WHERE ability = %s AND module = ''", $module, $name ) ); // phpcs:ignore
			}
		}
		$wpdb->suppress_errors( $suppress );
	}

	/** Creates the table if the plugin was updated or copied without activation. */
	public static function maybe_install(): void {
		if ( get_option( self::DB_VERSION_OPTION ) !== self::DB_VERSION ) {
			self::install();
		}
	}

	/**
	 * Records a call that went through the pipeline. Child calls are listed in the
	 * input summary of the outermost call ("children").
	 *
	 * @param \Synenia\Kernel\Call   $call     Call.
	 * @param \Synenia\Kernel\Result $result   Result.
	 * @param int                    $duration Milliseconds.
	 * @return int Id of the row written, 0 if the insert failed.
	 */
	public static function record_call( \Synenia\Kernel\Call $call, \Synenia\Kernel\Result $result, int $duration ): int {
		global $wpdb;
		self::maybe_install();

		$error = $result->error ? $result->error->get_error_code() . ': ' . $result->error->get_error_message() : null;
		$input = $call->input;
		if ( $call->children ) {
			$input['children'] = $call->children;
		}
		if ( $call->dry_run ) {
			$input['dry_run'] = true;
		}

		$kind   = \Synenia\Kernel\Call_Kind::classify( $call, $result );
		$reason = isset( $call->input['reason'] ) && is_string( $call->input['reason'] ) && '' !== trim( $call->input['reason'] )
			? mb_substr( trim( $call->input['reason'] ), 0, 500 )
			: null;

		$suppress = $wpdb->suppress_errors( true );
		$written  = $wpdb->insert(
			self::table(),
			array(
				'created'     => gmdate( 'Y-m-d H:i:s' ),
				'user_id'     => $call->user_id,
				'ability'     => $call->ability,
				'status'      => $error ? 'error' : 'ok',
				'error'       => $error ? mb_substr( $error, 0, 2000 ) : null,
				'input'       => self::summarize( $input ),
				'duration_ms' => max( 0, $duration ),
				'call_id'     => $call->id,
				'session_id'  => $call->session_id,
				'parent_id'   => $call->parent ? $call->parent->id : '',
				'type'        => $kind['type'],
				'outcome'     => $kind['outcome'],
				'reason'      => $reason,
				'trace'       => (string) wp_json_encode( Scrubber::message( $call->trace ), JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE ),
				'response'    => self::summarize( self::response( $result ) ),
				'source'      => 'synenia',
				'request_id'  => self::request_id(),
				'granted_by'  => (string) ( $call->context['grant'] ?? '' ),
				'client'      => Caller::client(),
				'app_password' => Caller::app_password(),
				'module'      => Activity::module_of( $call->ability, self::module_lookup() ),
				'server'      => Traffic::server(),
				'user_request' => '' !== Caller::request() ? Caller::request() : null,
			),
			array( '%s', '%d', '%s', '%s', '%s', '%s', '%d', '%s', '%s', '%s', '%s', '%s', '%s', '%s', '%s', '%s', '%s', '%s', '%s', '%s', '%s', '%s', '%s' )
		);
		$id = $written ? (int) $wpdb->insert_id : 0;
		self::prune( $id );
		$wpdb->suppress_errors( $suppress );
		return $id;
	}

	/**
	 * A site event that is not an agent call (writing switch, key, passwords, owner accounts).
	 *
	 * @param string $event   Short name, e.g. 'writing-on'.
	 * @param array  $details Context (scrubbed and shortened like call inputs).
	 */
	public static function record_event( string $event, array $details = array() ): void {
		global $wpdb;
		self::maybe_install();

		$suppress = $wpdb->suppress_errors( true );
		$wpdb->insert(
			self::table(),
			array(
				'created' => gmdate( 'Y-m-d H:i:s' ),
				'user_id' => (int) get_current_user_id(),
				'ability' => 'system/' . $event,
				'status'  => 'ok',
				'input'   => self::summarize( $details ),
				'type'    => 'system',
				'outcome' => 'ok',
			),
			array( '%s', '%d', '%s', '%s', '%s', '%s', '%s' )
		);
		$wpdb->suppress_errors( $suppress );
	}

	/** @var string|null Id shared by every row written during this HTTP request. */
	private static $request_id = null;

	public static function request_id(): string {
		if ( null === self::$request_id ) {
			self::$request_id = wp_generate_uuid4();
		}
		return self::$request_id;
	}

	/**
	 * An ability of another plugin, run outside the Synenia pipeline (no journal, no undo).
	 *
	 * When Synenia watches the ability (Bridge\Observer) the row carries the id of the watched call
	 * and the changes kept in the journal, so they can be undone from the row.
	 *
	 * @param mixed  $result  What the ability returned.
	 * @param string $call_id Id of the watched call, '' when the ability is not watched.
	 * @param int[]  $changes Ids of the journal rows.
	 */
	public static function record_plugin_call( string $ability, $input, $result, int $duration, bool $readonly, string $session, string $call_id = '', array $changes = array() ): void {
		$error = $result instanceof \WP_Error ? $result->get_error_code() . ': ' . $result->get_error_message() : null;
		self::insert(
			array(
				'user_id'     => (int) get_current_user_id(),
				'ability'     => $ability,
				'status'      => $error ? 'error' : 'ok',
				'error'       => $error ? mb_substr( $error, 0, 2000 ) : null,
				'input'       => self::summarize( is_array( $input ) ? $input : array( 'input' => $input ) ),
				'duration_ms' => max( 0, $duration ),
				'session_id'  => $session,
				'type'        => $readonly ? 'read' : 'change',
				'outcome'     => $error ? 'error' : 'ok',
				'response'    => self::summarize( ( $error ? array( 'error' => $error ) : array( 'data' => self::shorten( $result ) ) ) + ( $changes ? array( 'change' => array( 'ids' => $changes, 'undo' => 'synenia/undo-change' ) ) : array() ) ),
				'call_id'     => $call_id,
				'source'      => 'plugin',
				'module'      => Activity::module_of( $ability, self::module_lookup() ),
				'server'      => Traffic::server(),
				'granted_by'  => \Synenia\Policy\Mode::grant(),
			)
		);
	}

	/**
	 * An MCP request (JSON-RPC over HTTP), also when refused.
	 *
	 * @param array $summary From Kernel\Mcp_Request::summary().
	 * @param mixed $data    Response data.
	 */
	public static function record_mcp_request( array $summary, string $body, int $status, $data, string $session, string $route, int $duration ): void {
		$compact = in_array( $summary['method'], array( 'initialize', 'tools/list', 'notifications/initialized' ), true );
		$request = json_decode( $body, true );
		$label   = 'mcp/' . $summary['method'] . ( '' !== $summary['tool'] ? ' ' . $summary['tool'] : '' );
		self::insert(
			array(
				'user_id'     => (int) get_current_user_id(),
				'ability'     => mb_substr( $label, 0, 191 ),
				'status'      => 'ok' === $summary['outcome'] ? 'ok' : 'error',
				'error'       => '' !== $summary['error'] ? mb_substr( (string) $summary['error'], 0, 2000 ) : null,
				'input'       => self::summarize( array( 'route' => $route, 'http_status' => $status, 'ability' => $summary['ability'], 'body' => is_array( $request ) ? $request : mb_substr( $body, 0, 2000 ) ) ),
				'duration_ms' => max( 0, $duration ),
				'session_id'  => $session,
				'type'        => 'mcp',
				'outcome'     => $summary['outcome'],
				'response'    => self::summarize( $compact ? array_filter( array( 'tools' => $summary['tools_count'] ), static fn( $v ) => null !== $v ) : array( 'http_status' => $status, 'data' => self::shorten( self::without_text_copies( $data ) ) ) ),
				'source'      => 'mcp',
				'module'      => Activity::module_of( (string) $summary['ability'], self::module_lookup() ),
				'server'      => Activity::server_of_route( $route ),
				'client'      => '' !== ( $summary['client'] ?? '' ) ? $summary['client'] : Caller::client(),
			)
		);
	}

	/**
	 * A request on the WordPress REST API signed in with an application password, outside MCP:
	 * nothing of Synenia applied to it (unless Synenia refused it), this row is its only trace.
	 *
	 * @param string $error  "code: message", '' when it ended well.
	 * @param array  $params Request parameters.
	 */
	public static function record_rest_request( string $method, string $route, int $status, string $error, array $params, int $duration ): void {
		$outcome = $status < 400 ? 'ok' : ( in_array( $status, array( 401, 403 ), true ) ? 'blocked' : 'error' );
		self::insert(
			array(
				'user_id'     => (int) get_current_user_id(),
				'ability'     => mb_substr( $method . ' ' . $route, 0, 191 ),
				'status'      => 'ok' === $outcome ? 'ok' : 'error',
				'error'       => '' !== $error ? mb_substr( $error, 0, 2000 ) : ( 'ok' === $outcome ? null : 'HTTP ' . $status ),
				'input'       => self::summarize( array( 'route' => $route, 'method' => $method, 'http_status' => $status, 'params' => self::shorten( $params ) ) ),
				'duration_ms' => max( 0, $duration ),
				'type'        => in_array( $method, array( 'GET', 'HEAD', 'OPTIONS' ), true ) ? 'read' : 'change',
				'outcome'     => $outcome,
				'response'    => self::summarize( array( 'http_status' => $status ) ),
				'source'      => 'rest',
				'module'      => Activity::module_of_route( $route ),
			)
		);
	}

	/**
	 * The id of the row of a call of Synenia, from the id of the call (Call::$id); 0 when there is
	 * none (not written yet, pruned, or the insert failed). For what runs after the call, such as
	 * the webhook of the Pro, which links to the call in MCP Activity.
	 */
	public static function id_for_call( string $call_id ): int {
		global $wpdb;
		if ( '' === $call_id ) {
			return 0;
		}
		$table = self::table();
		return (int) $wpdb->get_var( $wpdb->prepare( "SELECT id FROM {$table} WHERE call_id = %s AND source = 'synenia' ORDER BY id DESC LIMIT 1", $call_id ) ); // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared,WordPress.DB.DirectDatabaseQuery
	}

	/** @var bool Whether this HTTP request already wrote a row. */
	private static $wrote = false;

	public static function wrote(): bool {
		return self::$wrote;
	}

	/**
	 * MCP tool results carry the same data twice: structuredContent (an object, scrubbed by key) and
	 * content[].text (the same JSON as a string, which key scrubbing cannot see). Keep one.
	 */
	private static function without_text_copies( $data ) {
		if ( is_array( $data ) && isset( $data['result']['content'] ) && is_array( $data['result']['content'] ) ) {
			if ( isset( $data['result']['structuredContent'] ) ) {
				unset( $data['result']['content'] );
			} else {
				foreach ( $data['result']['content'] as $i => $part ) {
					if ( is_array( $part ) && isset( $part['text'] ) && is_string( $part['text'] ) ) {
						$decoded = json_decode( $part['text'], true );
						if ( is_array( $decoded ) ) {
							$data['result']['content'][ $i ]['text'] = $decoded;
						}
					}
				}
			}
		}
		return $data;
	}

	/** Large values cut to about 4000 characters of JSON, after scrubbing (so cut text has no secrets). */
	private static function shorten( $value ) {
		$value = Scrubber::value( $value );
		$json  = (string) wp_json_encode( $value );
		return strlen( $json ) > 4000 ? mb_substr( $json, 0, 4000 ) . '… (' . strlen( $json ) . ' bytes)' : $value;
	}

	private static function insert( array $row ): void {
		global $wpdb;
		self::maybe_install();
		self::$wrote = true;
		$row         = array_merge(
			array(
				'created'      => gmdate( 'Y-m-d H:i:s' ),
				'request_id'   => self::request_id(),
				'client'       => Caller::client(),
				'app_password' => Caller::app_password(),
				'user_request' => '' !== Caller::request() ? Caller::request() : null,
			),
			$row
		);
		$suppress = $wpdb->suppress_errors( true );
		$wpdb->insert( self::table(), $row );
		$id = (int) $wpdb->insert_id;
		self::prune( $id );
		// Anonymous MCP rows (refused requests) have their own small cap, so a flood cannot push
		// the real rows out.
		if ( 'mcp' === ( $row['type'] ?? '' ) && empty( $row['user_id'] ) && 0 === $id % 20 ) {
			$table = self::table();
			$wpdb->query( "DELETE FROM {$table} WHERE type = 'mcp' AND user_id = 0 AND id < ( SELECT id FROM ( SELECT id FROM {$table} WHERE type = 'mcp' AND user_id = 0 ORDER BY id DESC LIMIT 1 OFFSET 500 ) AS keep )" ); // phpcs:ignore
		}
		$wpdb->suppress_errors( $suppress );
	}

	public static function delete_before( string $date ): int {
		global $wpdb;
		self::maybe_install();
		return (int) $wpdb->query( $wpdb->prepare( 'DELETE FROM ' . self::table() . ' WHERE created < %s', $date ) ); // phpcs:ignore
	}

	private static function prune( int $id ): void {
		global $wpdb;
		// Only reads and dry runs are capped: rows of changes stay until the retention cleanup,
		// because the journal page reaches the changes through them.
		if ( $id > self::MAX_ROWS && 0 === $id % 100 ) {
			$wpdb->query( $wpdb->prepare( 'DELETE FROM ' . self::table() . " WHERE id <= %d AND type IN ('read','dry_run','mcp','')", $id - self::MAX_ROWS ) ); // phpcs:ignore
		}
	}

	/** Input summary: secrets redacted, long strings shortened. */
	/** What the agent got back, without the data body when it is large (scrubbed later). */
	private static function response( \Synenia\Kernel\Result $result ): array {
		$out = array_filter(
			array(
				'error'    => $result->error ? $result->error->get_error_code() . ': ' . $result->error->get_error_message() : null,
				'dry_run'  => $result->dry_run ?: null,
				'change'   => $result->change,
				'health'   => $result->health,
				'warnings' => $result->warnings ?: null,
				'notes'    => $result->notes ?: null,
			),
			static fn( $v ) => null !== $v
		);
		if ( ! $result->error ) {
			$out['data'] = self::shorten( $result->data );
		}
		return $out;
	}

	private static function summarize( array $input ): string {
		$input = Scrubber::value( $input );
		array_walk_recursive(
			$input,
			static function ( &$value ) {
				if ( is_string( $value ) ) {
					// The token of a preview link (#132) opens a draft: the agent receives it, the log does not keep it.
					$value = \Synenia\Modules\Content\Preview::hide( $value );
				}
				if ( is_string( $value ) && mb_strlen( $value ) > 500 ) {
					$value = mb_substr( $value, 0, 500 ) . '… (' . strlen( $value ) . ' bytes)';
				}
			}
		);
		$json = (string) wp_json_encode( $input, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE );
		// Many keys can still make a huge row: cap the whole value too.
		return strlen( $json ) > 16000 ? mb_substr( $json, 0, 16000 ) . '… (' . strlen( $json ) . ' bytes, cut)' : $json;
	}
}
