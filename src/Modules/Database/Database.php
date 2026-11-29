<?php
/**
 * Database abilities: schema and read-only queries.
 */

namespace Synenia\Modules\Database;


use Synenia\Output\Scrubber;

use WP_Error;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

final class Database {

	const MAX_ROWS = 1000;

	public static function query( array $input ) {
		global $wpdb;

		$limit = max( 1, min( self::MAX_ROWS, (int) ( $input['limit'] ?? 100 ) ) );
		$modes = array_map( 'strtoupper', array_filter( explode( ',', (string) $wpdb->get_var( 'SELECT @@SESSION.sql_mode' ) ) ) );
		// In these character sets a backslash can be the second byte of a letter: a string would not end where it seems to.
		if ( in_array( strtolower( (string) $wpdb->get_var( 'SELECT @@character_set_client' ) ), array( 'big5', 'gbk', 'sjis', 'cp932', 'gb18030' ), true ) ) {
			return new WP_Error( 'synenia_sql_unavailable', 'db-query does not run on a connection with this character set.' );
		}
		$asked = Sql_Guard::prepare_readonly( str_replace( '{prefix}', $wpdb->prefix, (string) $input['sql'] ), $limit, $modes );
		if ( is_wp_error( $asked ) ) {
			return $asked;
		}
		// Secrets and personal data are masked inside the query: an alias or a function sees the mask.
		$sql = Sql_Mask::rewrite(
			$asked,
			$modes,
			(array) $wpdb->get_col( 'SHOW TABLES' ),
			(array) $wpdb->get_col( 'SHOW DATABASES' ),
			array( self::class, 'columns' ),
			wp_generate_password( 32, false )
		);
		if ( is_wp_error( $sql ) ) {
			return $sql;
		}

		$suppress = $wpdb->suppress_errors( true );
		// Defense in depth: a read-only transaction and a statement timeout, where supported.
		$readonly = false !== $wpdb->query( 'START TRANSACTION READ ONLY' );
		$wpdb->query( 'SET SESSION MAX_EXECUTION_TIME = 15000' ); // MySQL.
		$wpdb->query( 'SET SESSION max_statement_time = 15' );     // MariaDB.
		$wpdb->last_error = '';

		$start = microtime( true );
		$rows  = $wpdb->get_results( $sql, ARRAY_A ); // phpcs:ignore
		$error = $wpdb->last_error;
		$ms    = (int) round( ( microtime( true ) - $start ) * 1000 );

		if ( $readonly ) {
			$wpdb->query( 'ROLLBACK' );
		}
		$wpdb->suppress_errors( $suppress );

		// @phpstan-ignore notIdentical.alwaysFalse (get_results() fills last_error: the analysis only sees the reset above)
		if ( '' !== $error ) {
			$hint = $sql === $asked ? '' : ' (The tables with secrets or personal data are read through a masked copy, which takes no index hint and needs each table written once per FROM or JOIN.)';
			return new WP_Error( 'synenia_sql_error', $error . $hint, array( 'sql' => $asked ) );
		}
		$rows = is_array( $rows ) ? $rows : array();

		// Personal data of customers and users never reaches the agent through a query.
		$hidden = 0;
		foreach ( $rows as $i => $row ) {
			$rows[ $i ] = \Synenia\Output\Privacy::row( array_map( array( Sql_Mask::class, 'tidy' ), (array) $row ), $hidden );
		}

		return array(
			'sql'                  => $asked,
			'row_count'            => count( $rows ),
			'truncated'            => count( $rows ) >= $limit,
			'duration_ms'          => $ms,
			'read_only_transaction' => $readonly,
			'personal_data_hidden'  => $hidden,
			'rows'                 => array_map( array( Scrubber::class, 'row' ), array_slice( $rows, 0, self::MAX_ROWS ) ),
		);
	}

	/**
	 * The columns of some tables of the database, in their order, each with its type.
	 *
	 * @param string[] $tables Table names.
	 * @return array<string, array<string, string>>
	 */
	public static function columns( array $tables ): array {
		global $wpdb;
		$out = array();
		if ( ! $tables ) {
			return $out;
		}
		$in   = implode( ', ', array_fill( 0, count( $tables ), '%s' ) );
		$rows = $wpdb->get_results( $wpdb->prepare( "SELECT TABLE_NAME AS t, COLUMN_NAME AS c, DATA_TYPE AS d FROM information_schema.COLUMNS WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME IN ($in) ORDER BY TABLE_NAME, ORDINAL_POSITION", $tables ), ARRAY_A ); // phpcs:ignore
		foreach ( (array) $rows as $row ) {
			$out[ (string) $row['t'] ][ (string) $row['c'] ] = (string) $row['d'];
		}
		return $out;
	}

	public static function schema( array $input ) {
		global $wpdb;
		$table = (string) ( $input['table'] ?? '' );

		if ( '' === $table ) {
			$rows = $wpdb->get_results( 'SHOW TABLE STATUS', ARRAY_A ) ?: array();
			return array(
				'prefix' => $wpdb->prefix,
				'tables' => array_map(
					static fn( $r ) => array(
						'name'       => $r['Name'],
						'engine'     => $r['Engine'],
						'rows'       => (int) $r['Rows'],
						'data_size'  => (int) $r['Data_length'],
						'index_size' => (int) $r['Index_length'],
						'collation'  => $r['Collation'],
					),
					$rows
				),
			);
		}

		$table = str_replace( '{prefix}', $wpdb->prefix, $table );
		if ( ! preg_match( '/^[A-Za-z0-9_$]+$/', $table ) ) {
			return new WP_Error( 'synenia_bad_table', 'Invalid table name.' );
		}
		$columns = $wpdb->get_results( "SHOW FULL COLUMNS FROM `{$table}`", ARRAY_A ); // phpcs:ignore
		if ( ! $columns ) {
			return new WP_Error( 'synenia_bad_table', 'Table not found: ' . $table );
		}
		$indexes = $wpdb->get_results( "SHOW INDEX FROM `{$table}`", ARRAY_A ) ?: array(); // phpcs:ignore
		return array(
			'table'   => $table,
			'columns' => array_map(
				static fn( $c ) => array(
					'name'     => $c['Field'],
					'type'     => $c['Type'],
					'null'     => 'YES' === $c['Null'],
					'key'      => $c['Key'],
					'default'  => $c['Default'],
					'extra'    => $c['Extra'],
				),
				$columns
			),
			'indexes' => array_map(
				static fn( $i ) => array(
					'name'   => $i['Key_name'],
					'column' => $i['Column_name'],
					'unique' => '0' === (string) $i['Non_unique'],
				),
				$indexes
			),
		);
	}
}
