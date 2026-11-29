<?php
/**
 * Read-only SQL guard: one statement, no comments, no write or locking keywords, LIMIT added.
 */

namespace Synenia\Modules\Database;

use WP_Error;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

final class Sql_Guard {

	/** Statements allowed as the first keyword. */
	const ALLOWED_START = array( 'SELECT', 'SHOW', 'DESCRIBE', 'DESC', 'EXPLAIN', 'WITH' );

	/** Words never allowed anywhere outside string literals. */
	const FORBIDDEN = array(
		'INSERT', 'UPDATE', 'DELETE', 'REPLACE INTO', 'DROP', 'ALTER', 'CREATE', 'TRUNCATE', 'RENAME',
		'GRANT', 'REVOKE', 'HANDLER', 'CALL', 'DO', 'SET', 'LOAD', 'INTO', 'OUTFILE', 'DUMPFILE',
		'LOAD_FILE', 'SLEEP', 'BENCHMARK', 'LOCK', 'UNLOCK', 'GET_LOCK', 'RELEASE_LOCK', 'FOR UPDATE',
		'SHARE MODE', 'PREPARE', 'EXECUTE', 'DEALLOCATE', 'FLUSH', 'KILL', 'SHUTDOWN', 'INSTALL', 'UNINSTALL',
		'PURGE', 'RESET', 'CHANGE', 'START', 'COMMIT', 'ROLLBACK', 'SAVEPOINT', 'XA', 'USE',
		// They show the queries that are running, the password hash of the database user, the log.
		'PROCESSLIST', 'INNODB_TRX', 'GRANTS', 'SHOW ENGINE', 'BINLOG', 'RELAYLOG', 'FOR CONNECTION',
	);

	/** Names refused even between backticks: quoting them must not get around the rule. */
	const FORBIDDEN_NAMES = array( 'PROCESSLIST', 'INNODB_TRX' );

	/**
	 * Checks a query and returns it ready to run (with a LIMIT), or an error.
	 *
	 * @param string   $sql   Query from the agent.
	 * @param int      $limit Row limit added when the query has none.
	 * @param string[] $modes The sql_mode flags of the connection, upper case: they change what a string is.
	 * @return string|WP_Error
	 */
	public static function prepare_readonly( string $sql, int $limit, array $modes = array() ) {
		$sql = trim( $sql );
		$sql = rtrim( $sql, " \t\n\r;" );
		if ( '' === $sql ) {
			return new WP_Error( 'synenia_sql_empty', 'Empty query.' );
		}

		$tokens = Sql_Tokens::of( $sql, $modes );
		if ( is_wp_error( $tokens ) ) {
			return $tokens;
		}
		$odd = Sql_Tokens::unsafe( $tokens );
		if ( null !== $odd ) {
			return new WP_Error( 'synenia_sql_characters', 'Outside strings only plain ASCII letters, digits and symbols are allowed (found ' . $odd . ').' );
		}
		foreach ( $tokens as $token ) {
			if ( Sql_Tokens::IDENT === $token[0] && in_array( strtoupper( $token[1] ), self::FORBIDDEN_NAMES, true ) ) {
				return new WP_Error( 'synenia_sql_forbidden', 'Not allowed in a read-only query: ' . strtoupper( $token[1] ) . '.' );
			}
		}
		$code = (string) self::strip_literals( $sql, $modes );
		if ( false !== strpos( $code, ';' ) ) {
			return new WP_Error( 'synenia_sql_multiple', 'Only one statement is allowed.' );
		}
		if ( preg_match( '~(--|#|/\*)~', $code ) ) {
			return new WP_Error( 'synenia_sql_comment', 'Comments are not allowed in queries.' );
		}
		$upper = strtoupper( preg_replace( '/\s+/', ' ', $code ) );
		$first = strtok( ltrim( $upper, ' (' ), ' (' );
		if ( ! in_array( $first, self::ALLOWED_START, true ) ) {
			return new WP_Error( 'synenia_sql_not_read', 'Only SELECT, SHOW, DESCRIBE, EXPLAIN and WITH ... SELECT queries are allowed.' );
		}
		if ( in_array( $first, array( 'SHOW', 'DESCRIBE', 'DESC' ), true ) && preg_match( '/(?<![A-Z0-9_$])SELECT(?![A-Z0-9_$])/', $upper ) ) {
			return new WP_Error( 'synenia_sql_forbidden', 'A SELECT inside SHOW or DESCRIBE is not allowed: run the SELECT on its own.' );
		}
		foreach ( self::FORBIDDEN as $word ) {
			if ( preg_match( '/(?<![A-Z0-9_$])' . str_replace( ' ', '\s+', preg_quote( $word, '/' ) ) . '(?![A-Z0-9_$])/', $upper ) ) {
				return new WP_Error( 'synenia_sql_forbidden', 'Not allowed in a read-only query: ' . $word . '. If it is a column or table name, wrap it in backticks.' );
			}
		}
		if ( preg_match( '/(?<![A-Z0-9_$])MYSQL\s*\./', $upper ) ) {
			return new WP_Error( 'synenia_sql_forbidden', 'The mysql system schema is not readable.' );
		}
		if ( in_array( $first, array( 'SELECT', 'WITH' ), true ) && ! preg_match( '/\bLIMIT\s+\d+(\s*,\s*\d+|\s+OFFSET\s+\d+)?\s*$/', $upper ) ) {
			$sql .= ' LIMIT ' . $limit;
		}
		return $sql;
	}

	/**
	 * Replaces string literals and quoted identifiers with placeholders so that
	 * keywords inside them are ignored. Fails on unterminated quotes.
	 *
	 * @param string   $sql   The query.
	 * @param string[] $modes The sql_mode flags of the connection, upper case.
	 * @return string|WP_Error
	 */
	public static function strip_literals( string $sql, array $modes = array() ) {
		$tokens = Sql_Tokens::of( $sql, $modes );
		if ( is_wp_error( $tokens ) ) {
			return $tokens;
		}
		$out = '';
		foreach ( $tokens as $token ) {
			if ( Sql_Tokens::STRING === $token[0] ) {
				$out .= ' ? ';
			} elseif ( Sql_Tokens::IDENT === $token[0] ) {
				$out .= ' ident ';
			} else {
				$out .= $token[2];
			}
		}
		return $out;
	}
}
