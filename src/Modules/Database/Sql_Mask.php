<?php
/**
 * Masks secrets and personal data inside the query itself. Every table that holds them is read
 * through a derived table whose columns are already masked, so an alias, a function, a filter or
 * a join sees the masked value: there is nothing left to get around on the way out. Pure: the
 * names of the tables, of their columns and of the databases come from the caller.
 */

namespace Synenia\Modules\Database;

use Synenia\Output\Privacy;
use Synenia\Output\Scrubber;
use WP_Error;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

final class Sql_Mask {

	/** Name column => value column: the value is a secret when the name says so. */
	const PAIRS = array(
		'option_name' => 'option_value',
		'meta_key'    => 'meta_value',
		'name'        => 'value',
	);

	/** Words that may follow a table name and are not its alias. */
	const NOT_AN_ALIAS = array(
		'WHERE', 'JOIN', 'INNER', 'LEFT', 'RIGHT', 'CROSS', 'NATURAL', 'STRAIGHT_JOIN', 'OUTER', 'FULL', 'ON', 'USING',
		'GROUP', 'ORDER', 'HAVING', 'LIMIT', 'OFFSET', 'UNION', 'EXCEPT', 'INTERSECT', 'WINDOW', 'PARTITION', 'FOR',
		'USE', 'FORCE', 'IGNORE', 'TABLESAMPLE', 'PROCEDURE', 'FETCH', 'LOCK',
	);

	/** The only other database a query may name, and what it may read there: the structure. */
	const OPEN_SCHEMA = 'information_schema';
	const OPEN_TABLES = array(
		'tables', 'columns', 'statistics', 'schemata', 'key_column_usage', 'table_constraints', 'referential_constraints',
		'partitions', 'views', 'triggers', 'routines', 'events', 'engines', 'collations', 'character_sets',
	);

	/** Column types that hold text: only these are masked (a token_id that is a number stays a number). */
	const TEXT_TYPES = array( 'char', 'varchar', 'tinytext', 'text', 'mediumtext', 'longtext', 'binary', 'varbinary', 'tinyblob', 'blob', 'mediumblob', 'longblob', 'json', 'enum', 'set' );

	/** What a value that holds secrets inside reads as. */
	const HOLDS_SECRETS = '[redacted: secrets inside, read it with get-option or the abilities for meta]';

	/**
	 * Columns that keep a copy of what a change replaced (the change journal, before_state): an
	 * option, a meta value or a file whole, secrets included, gzip and base64 that anyone can undo.
	 * Never read from here, whatever their name: the journal is read with synenia/list-changes.
	 */
	const SNAPSHOTS = array( 'before_state' );

	const SNAPSHOT_TEXT = '[not read here: a copy kept by the change journal, see synenia/list-changes]';

	/**
	 * The query with every table that holds secrets or personal data read through its masked
	 * copy, or an error when the query names a table in a way that would read it unmasked.
	 *
	 * @param string   $sql     A query the read-only guard accepted.
	 * @param string[] $modes   The sql_mode flags of the connection, upper case.
	 * @param string[] $tables  The tables and views of the database.
	 * @param string[] $schemas The databases of the server.
	 * @param callable $columns Gives the columns of the tables it is passed, in order, with their
	 *                          type: fn( string[] ): array<string, array<string, string>>.
	 * @param string   $salt    Random letters and digits, new for every query: it keys the tags.
	 * @return string|WP_Error
	 */
	public static function rewrite( string $sql, array $modes, array $tables, array $schemas, callable $columns, string $salt ) {
		$tokens = Sql_Tokens::of( $sql, $modes );
		if ( is_wp_error( $tokens ) ) {
			return $tokens;
		}
		if ( null !== Sql_Tokens::unsafe( $tokens ) ) {
			return new WP_Error( 'synenia_sql_characters', 'Outside strings only plain ASCII letters, digits and symbols are allowed.' );
		}
		if ( ! self::reads_rows( $tokens ) ) {
			return $sql;
		}
		if ( ! $tables || ! $schemas ) {
			return new WP_Error( 'synenia_sql_unavailable', 'The tables of the database cannot be listed, so nothing can be masked: the query was not run.' );
		}
		$exact   = array_fill_keys( $tables, true );
		$by_name = array();
		foreach ( $tables as $table ) {
			$by_name[ strtolower( $table ) ][] = $table;
		}
		$open = array_change_key_case( array_fill_keys( $schemas, true ) );

		$found = array(); // Token index => table.
		foreach ( $tokens as $i => $token ) {
			if ( Sql_Tokens::WORD !== $token[0] && Sql_Tokens::IDENT !== $token[0] ) {
				continue;
			}
			$name   = strtolower( $token[1] );
			$next   = Sql_Tokens::neighbour( $tokens, $i, 1 );
			$before = Sql_Tokens::neighbour( $tokens, $i, -1 );
			$dot    = null !== $next && '.' === $tokens[ $next ][1] && Sql_Tokens::SYMBOL === $tokens[ $next ][0];
			$dotted = null !== $before && '.' === $tokens[ $before ][1] && Sql_Tokens::SYMBOL === $tokens[ $before ][0];
			if ( $dot && ! $dotted && self::OPEN_SCHEMA === $name ) {
				$table = Sql_Tokens::neighbour( $tokens, (int) $next, 1 );
				if ( null === $table || ! in_array( strtolower( $tokens[ $table ][1] ), self::OPEN_TABLES, true ) ) {
					return new WP_Error( 'synenia_sql_schema', 'In information_schema only the structure can be read: ' . implode( ', ', self::OPEN_TABLES ) . '.' );
				}
				continue;
			}
			if ( $dot && ! $dotted && isset( $open[ $name ] ) && ! isset( $by_name[ $name ] ) ) {
				return new WP_Error( 'synenia_sql_schema', 'Only the database of the site and information_schema can be read. Write the tables without the name of the database.' );
			}
			if ( ! isset( $by_name[ $name ] ) || $dot ) {
				continue; // Not a table, or a table used as the qualifier of a column.
			}
			if ( $dotted ) {
				return new WP_Error( 'synenia_sql_schema', 'Write the tables without the name of the database: ' . $token[1] . '.' );
			}
			if ( ! isset( $exact[ $token[1] ] ) && count( $by_name[ $name ] ) > 1 ) {
				return new WP_Error( 'synenia_sql_schema', 'Two tables differ only by case: write the name exactly: ' . implode( ', ', $by_name[ $name ] ) . '.' );
			}
			$found[ $i ] = isset( $exact[ $token[1] ] ) ? $token[1] : $by_name[ $name ][0];
		}
		if ( ! $found ) {
			return $sql;
		}

		$masked = array();
		foreach ( (array) $columns( array_values( array_unique( $found ) ) ) as $table => $list ) {
			$masked[ $table ] = self::derived( (string) $table, (array) $list, $salt );
		}
		$out = '';
		foreach ( $tokens as $i => $token ) {
			$copy = isset( $found[ $i ] ) ? ( $masked[ $found[ $i ] ] ?? null ) : '';
			if ( null === $copy ) {
				return new WP_Error( 'synenia_sql_columns', 'The columns of this table cannot be read: ' . $found[ $i ] . '.' );
			}
			if ( '' === $copy ) {
				$out .= $token[2];
				continue;
			}
			$next = Sql_Tokens::neighbour( $tokens, $i, 1 );
			$out .= $copy . ( self::has_alias( $tokens, $next ) ? '' : ' AS ' . $token[2] );
		}
		return $out;
	}

	/**
	 * Whether the statement can read rows of a table: a SELECT anywhere in it. SHOW and DESCRIBE
	 * without a SELECT only read the structure.
	 *
	 * @param array<int, array{0: string, 1: string, 2: string}> $tokens Tokens.
	 */
	private static function reads_rows( array $tokens ): bool {
		foreach ( $tokens as $token ) {
			if ( Sql_Tokens::WORD === $token[0] && in_array( strtoupper( $token[1] ), array( 'SELECT', 'TABLE', 'VALUES' ), true ) ) {
				return true;
			}
		}
		return false;
	}

	/**
	 * Whether the token after a table name is the alias the query gives it.
	 *
	 * @param array<int, array{0: string, 1: string, 2: string}> $tokens Tokens.
	 * @param int|null                                           $next   The token after the table name.
	 */
	private static function has_alias( array $tokens, ?int $next ): bool {
		if ( null === $next ) {
			return false;
		}
		if ( Sql_Tokens::IDENT === $tokens[ $next ][0] ) {
			return true;
		}
		return Sql_Tokens::WORD === $tokens[ $next ][0] && ! in_array( strtoupper( $tokens[ $next ][1] ), self::NOT_AN_ALIAS, true );
	}

	/**
	 * The masked copy of a table: "(SELECT … FROM `table`)", with the columns in their order
	 * and under their names. Empty when the table has nothing to mask.
	 *
	 * @param string                $table   The table.
	 * @param array<string, string> $columns Its columns in order, each with its type (varchar, bigint…).
	 * @param string                $salt    Keys the tags.
	 */
	public static function derived( string $table, array $columns, string $salt ): string {
		$lower = array();
		foreach ( $columns as $column => $type ) {
			$lower[ strtolower( (string) $column ) ] = (string) $column;
		}
		$changed = false;
		$list    = array();
		foreach ( $columns as $column => $type ) {
			$column     = (string) $column;
			$expression = in_array( strtolower( (string) $type ), self::TEXT_TYPES, true ) ? self::column( $column, $lower, $salt ) : self::quote( $column );
			$changed    = $changed || self::quote( $column ) !== $expression;
			$list[]     = self::quote( $column ) === $expression ? $expression : $expression . ' AS ' . self::quote( $column );
		}
		return $changed ? '(SELECT ' . implode( ', ', $list ) . ' FROM ' . self::quote( $table ) . ')' : '';
	}

	/**
	 * What a column reads as in the masked copy: itself, or the expression that hides it.
	 *
	 * @param string                $column The column.
	 * @param array<string, string> $lower  The columns of the table, by their lower-case name.
	 * @param string                $salt   Keys the tags.
	 */
	private static function column( string $column, array $lower, string $salt ): string {
		$name = strtolower( $column );
		$col  = self::quote( $column );
		if ( in_array( $name, self::SNAPSHOTS, true ) ) {
			return self::unless_empty( $col, self::text( self::SNAPSHOT_TEXT ) );
		}
		if ( Scrubber::is_secret_key( $column ) ) {
			$plain = self::unless_empty( $col, self::text( Scrubber::MARK ) );
		} elseif ( in_array( $name, Privacy::COLUMNS, true ) ) {
			$plain = false !== strpos( $name, 'email' ) ? self::email( $col, $salt ) : self::unless_empty( $col, self::hidden( $col, $salt ) );
		} else {
			$plain = $col;
		}
		$pair = array_search( $name, self::PAIRS, true );
		if ( false === $pair || ! isset( $lower[ $pair ] ) ) {
			return $plain;
		}
		// A serialized or JSON value with a secret inside: get-post and get-option clean it on the
		// way out (JSON included, also one inside another: Scrubber::structured()), but a function could read it in pieces. So the query sees none of it; the mask
		// is as long as the value, so that sizes still add up.
		$tests  = array();
		foreach ( self::inside_patterns() as $one ) {
			$tests[] = self::readable( $col ) . ' REGEXP ' . self::text( $one );
		}
		$inside = "LOCATE('\"', " . $col . ') > 0 AND (' . implode( ' OR ', $tests ) . ')';
		$masked = 'RPAD(' . self::text( self::HOLDS_SECRETS ) . ', GREATEST(LENGTH(' . $col . '), ' . strlen( self::HOLDS_SECRETS ) . "), '.')";
		$plain  = 'CASE WHEN ' . $inside . ' THEN ' . $masked . ' ELSE ' . $plain . ' END';
		$key    = 'LOWER(' . self::readable( self::quote( $lower[ $pair ] ) ) . ')';
		$case = 'CASE WHEN ' . $key . ' REGEXP ' . self::text( self::pattern( Scrubber::KEY_PATTERN ) ) . ' THEN ' . self::unless_empty( $col, self::text( Scrubber::MARK ) );
		if ( 'meta_key' === $pair ) {
			$case .= ' WHEN ' . $key . ' REGEXP ' . self::text( self::pattern( Privacy::META_KEYS ) ) . ' THEN ' . self::unless_empty( $col, self::hidden( $col, $salt ) );
		}
		return $case . ' ELSE ' . $plain . ' END';
	}

	/** A PHP pattern of ours as MySQL reads it: no delimiters, no flags, no backslashes. */
	public static function pattern( string $php ): string {
		$body = substr( $php, 1, strrpos( $php, '/' ) - 1 );
		return str_replace( '\\-', '-', $body );
	}

	/**
	 * Matches a key that names a secret inside serialized PHP ("api_key";s:12:, with a value that
	 * is not empty, of any type) or JSON ("api_key": with any value): the patterns of
	 * inside_patterns() as one.
	 */
	public static function inside_pattern(): string {
		return '(' . implode( '|', self::inside_patterns() ) . ')';
	}

	/**
	 * The same, one pattern per name of a secret, each starting from the name. Built from the key
	 * pattern: the alternatives that lean on the start or the end of the name (pass, pwd, salt)
	 * lean on the quotes of the key, or on a dash or underscore, instead.
	 *
	 * Issue #18: the regex of MySQL 8 (ICU) counts its steps, and on a big value (_elementor_data
	 * of a long page) a single pattern with all the names, or one that starts with [^"]* from the
	 * quote of the key, runs out of them ("Timeout exceeded in regular expression match"). A
	 * pattern that starts with a fixed word is looked for quickly; the query joins them with OR.
	 *
	 * @return string[]
	 */
	public static function inside_patterns(): array {
		$body  = substr( self::pattern( Scrubber::KEY_PATTERN ), 1, -1 );
		$parts = array();
		$depth = 0;
		$part  = '';
		foreach ( str_split( $body . '|' ) as $c ) {
			$depth += '(' === $c ? 1 : ( ')' === $c ? -1 : 0 );
			if ( '|' === $c && 0 === $depth ) {
				$parts[] = $part;
				$part    = '';
				continue;
			}
			$part .= $c;
		}
		$tail = '"(;(s:[1-9]|a:[1-9]|O:|C:|E:|R:|r:|i:|d:|b:1)|[[:space:]]*:)';
		$out  = array();
		foreach ( $parts as $p ) {
			if ( 1 === preg_match( '/^\(\^\|\[_-\]\)([a-z]+)\(\[_-\]\|\$\)$/', $p, $m ) ) {
				$out[] = '["_-]' . $m[1] . '([_-][^"]*)?' . $tail;
			} elseif ( false === strpos( $p, '^' ) && false === strpos( $p, '$' ) ) {
				$out[] = $p . '[^"]*' . $tail;
			}
		}
		return $out;
	}

	/**
	 * A column as a pattern must read it: converted, so that bytes and text with a collation
	 * that tells upper from lower case are compared without regard to case.
	 */
	private static function readable( string $col ): string {
		return 'CONVERT(' . $col . ' USING utf8mb4)';
	}

	/**
	 * A value masked for the secrets inside it comes back as long as the original: here it gets
	 * short again, with its size.
	 *
	 * @param mixed $value A cell of the result.
	 * @return mixed
	 */
	public static function tidy( $value ) {
		$mark = self::HOLDS_SECRETS;
		if ( ! is_string( $value ) || 0 !== strpos( $value, $mark ) || '' !== trim( substr( $value, strlen( $mark ) ), '.' ) ) {
			return $value;
		}
		return strlen( $value ) > strlen( $mark ) ? $mark . ' (' . strlen( $value ) . ' bytes)' : $mark;
	}

	/** "[personal data hidden #tag]": the tag tells two hidden values apart, so counting and joining still work. */
	private static function hidden( string $col, string $salt ): string {
		return "CONCAT('" . substr( Privacy::HIDDEN, 0, -1 ) . " #', " . self::tag( $col, $salt ) . ", ']')";
	}

	/** An email as Privacy::email() writes it (first letter, ***, domain), then its tag. */
	private static function email( string $col, string $salt ): string {
		$domain = 'SUBSTRING(' . $col . ', CHAR_LENGTH(' . $col . ") - LOCATE('@', REVERSE(" . $col . ')) + 1)';
		return 'CASE WHEN ' . $col . ' IS NULL OR ' . $col . " = '' THEN " . $col
			. " WHEN LOCATE('@', " . $col . ') > 1 THEN CONCAT(LEFT(' . $col . ", 1), '***', " . $domain . ", ' #', " . self::tag( $col, $salt ) . ')'
			. ' ELSE ' . self::hidden( $col, $salt ) . ' END';
	}

	private static function tag( string $col, string $salt ): string {
		// Lower case and trimmed, as the comparison of two text columns reads them.
		return "LEFT(SHA2(CONCAT('" . preg_replace( '/[^A-Za-z0-9]/', '', $salt ) . "', LOWER(TRIM(" . $col . '))), 256), 8)';
	}

	private static function unless_empty( string $col, string $masked ): string {
		return 'CASE WHEN ' . $col . ' IS NULL OR ' . $col . " = '' THEN " . $col . ' ELSE ' . $masked . ' END';
	}

	private static function quote( string $name ): string {
		return '`' . str_replace( '`', '``', $name ) . '`';
	}

	private static function text( string $value ): string {
		return "'" . str_replace( array( '\\', "'" ), array( '\\\\', "''" ), $value ) . "'";
	}
}
