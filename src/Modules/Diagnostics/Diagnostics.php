<?php
/**
 * Diagnostic abilities: debug log, cron events, Synenia call log.
 */

namespace Synenia\Modules\Diagnostics;

use Synenia\Storage\Call_Log;
use Synenia\Storage\Log_Query;
use Synenia\Storage\Paths;
use Synenia\Output\Scrubber;

use WP_Error;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

final class Diagnostics {

	/** Candidate PHP error log files, most specific first. */
	public static function log_files(): array {
		$files = array();
		// constant(): WP_DEBUG_LOG is true/false or the path of the log file.
		$debug_log = defined( 'WP_DEBUG_LOG' ) ? constant( 'WP_DEBUG_LOG' ) : false;
		if ( is_string( $debug_log ) && '' !== $debug_log ) {
			$files[] = $debug_log;
		}
		$files[] = WP_CONTENT_DIR . '/debug.log';
		$ini     = (string) ini_get( 'error_log' );
		if ( '' !== $ini && 'syslog' !== $ini ) {
			$files[] = $ini;
		}
		$files[] = ABSPATH . 'error_log';
		return array_values( array_unique( array_filter( $files, 'is_file' ) ) );
	}

	/**
	 * Last lines of a file, read backwards in chunks.
	 */
	public static function tail( string $file, int $lines ): array {
		$handle = @fopen( $file, 'rb' ); // phpcs:ignore
		if ( ! $handle ) {
			return array();
		}
		$size   = (int) filesize( $file );
		$pos    = $size;
		$buffer = '';
		$chunk  = 65536;
		while ( $pos > 0 && substr_count( $buffer, "\n" ) <= $lines && $size - $pos < 20971520 ) {
			$read   = min( $chunk, $pos );
			$pos   -= $read;
			fseek( $handle, $pos );
			$buffer = fread( $handle, $read ) . $buffer; // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fread -- the end of a log that can be large: WP_Filesystem reads whole files and cannot seek.
		}
		fclose( $handle ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fclose -- see fread above.
		if ( '' === trim( $buffer ) ) {
			return array();
		}
		$all = preg_split( "/\r\n|\n|\r/", rtrim( $buffer ) );
		return array_slice( $all, -$lines );
	}

	/** "wp_debug_log" for the log WordPress writes with WP_DEBUG_LOG, "server_error_log" for the one of PHP. */
	public static function log_source( string $file ): string {
		$debug_log = defined( 'WP_DEBUG_LOG' ) ? constant( 'WP_DEBUG_LOG' ) : false;
		$wp        = is_string( $debug_log ) && '' !== $debug_log ? $debug_log : WP_CONTENT_DIR . '/debug.log';
		return realpath( $file ) === realpath( $wp ) ? 'wp_debug_log' : 'server_error_log';
	}

	/** Whether PHP is writing errors to this file now. */
	public static function logging( string $file ): bool {
		if ( 'wp_debug_log' === self::log_source( $file ) ) {
			return defined( 'WP_DEBUG' ) && WP_DEBUG && defined( 'WP_DEBUG_LOG' ) && WP_DEBUG_LOG;
		}
		return (bool) ini_get( 'log_errors' ) && realpath( (string) ini_get( 'error_log' ) ) === realpath( $file );
	}

	/** Whether the AI may edit wp-config.php on this site (Synenia Pro widens the rule of the Base). */
	private static function can_edit_config(): bool {
		$config = \Synenia\Storage\Paths::wp_config();
		return is_string( $config ) && '' !== $config && null === \Synenia\Modules\Files\File_Writer::allowed( $config, 'edit' );
	}

	public static function debug_log( array $input ) {
		$files = self::log_files();
		if ( ! $files ) {
			return array(
				'file'    => null,
				'logging' => false,
				'lines'   => array(),
				'note'    => 'No PHP error log found. To enable one, WP_DEBUG and WP_DEBUG_LOG go to true and WP_DEBUG_DISPLAY to false in wp-config.php' . ( self::can_edit_config() ? ' (synenia/edit-file).' : ': the AI does not change wp-config.php on this site, so tell the user to do it at the hosting.' ),
			);
		}
		$file  = $files[0];
		$count = max( 1, min( 2000, (int) ( $input['lines'] ?? 100 ) ) );
		$lines = self::tail( $file, '' === ( $input['contains'] ?? '' ) ? $count : 5000 );
		if ( '' !== ( $input['contains'] ?? '' ) ) {
			$needle = (string) $input['contains'];
			$lines  = array_slice( array_values( array_filter( $lines, static fn( $l ) => false !== stripos( $l, $needle ) ) ), -$count );
		}
		return array(
			'file'     => Paths::relative( str_replace( '\\', '/', (string) realpath( $file ) ) ),
			'size'     => (int) filesize( $file ),
			'modified' => gmdate( 'c', (int) filemtime( $file ) ),
			// Which log this is and whether PHP writes to it: an empty log means "no errors" only then.
			'source'   => self::log_source( $file ),
			'logging'  => self::logging( $file ),
			'lines'    => array_map( static fn( $l ) => mb_substr( $l, 0, 2000 ), $lines ),
			'other'    => array_map( array( Paths::class, 'relative' ), array_slice( $files, 1 ) ),
		);
	}

	public static function cron(): array {
		$events = array();
		foreach ( _get_cron_array() ?: array() as $time => $hooks ) {
			foreach ( $hooks as $hook => $instances ) {
				foreach ( $instances as $instance ) {
					$events[] = array(
						'hook'     => $hook,
						'next_run' => gmdate( 'c', (int) $time ),
						'overdue'  => $time < time() - 600,
						'schedule' => $instance['schedule'] ?: 'single',
						'interval' => $instance['interval'] ?? null,
						'args'     => Scrubber::value( $instance['args'] ),
					);
				}
			}
		}
		return array(
			'disabled' => defined( 'DISABLE_WP_CRON' ) && DISABLE_WP_CRON,
			'count'    => count( $events ),
			'events'   => array_slice( $events, 0, 500 ),
		);
	}

	/**
	 * The ids of the journal rows a call left, from the response kept in the log. Pure.
	 *
	 * @return int[]
	 */
	public static function change_ids( string $response ): array {
		$data = json_decode( $response, true );
		$ids  = is_array( $data ) ? ( $data['change']['ids'] ?? array() ) : array();
		return is_array( $ids ) ? array_values( array_map( 'intval', $ids ) ) : array();
	}

	/**
	 * The calls of the log for read-call-log: filtered, one by one or grouped in blocks of work.
	 *
	 * @return array|\WP_Error
	 */
	public static function call_log( array $input ) {
		$period = \Synenia\Storage\Period::filters( $input );
		if ( is_wp_error( $period ) ) {
			return $period;
		}
		$filters = $period + array(
			'view'         => in_array( $input['view'] ?? 'all', array( 'all', 'changes', 'problems' ), true ) ? (string) ( $input['view'] ?? 'all' ) : 'all',
			// The MCP requests that only carried a call say nothing more than the call.
			'hide_carried' => true,
		);
		if ( '' !== (string) ( $input['ability'] ?? '' ) ) {
			$filters['abilities'] = array( (string) $input['ability'] );
		}
		if ( '' !== (string) ( $input['session_id'] ?? '' ) ) {
			$filters['session'] = (string) $input['session_id'];
		}
		if ( ! empty( $input['mine'] ) ) {
			$filters['user_id'] = (int) get_current_user_id();
		}
		$limit  = max( 1, min( 500, (int) ( $input['limit'] ?? 50 ) ) );
		$rows   = Log_Query::query( $filters, $limit, max( 0, (int) ( $input['offset'] ?? 0 ) ) );
		$logins = array();
		$login  = static function ( int $id ) use ( &$logins ) {
			if ( ! array_key_exists( $id, $logins ) ) {
				$user          = $id ? get_userdata( $id ) : false;
				$logins[ $id ] = $user ? (string) $user->user_login : '';
			}
			return $logins[ $id ];
		};
		if ( 'task' === ( $input['group'] ?? '' ) ) {
			return array(
				'tasks' => array_map(
					static fn( array $block ): array => array(
						'start'      => $block['first'] . ' UTC',
						'end'        => $block['last'] . ' UTC',
						'start_site' => \Synenia\Storage\Period::local( (string) $block['first'] ),
						'end_site'   => \Synenia\Storage\Period::local( (string) $block['last'] ),
						'session_id' => $block['session'],
						'user'       => $login( (int) $block['user_id'] ),
						'client'     => $block['client'],
						'asked'      => array_values( array_map( static fn( $c ) => $c['text'], (array) $block['chapters'] ) ),
						'reason'     => $block['reason'],
						'summary'    => \Synenia\Storage\Blocks::summary( $block ),
						'calls'      => $block['calls'],
						'changes'    => $block['changes'],
						'reads'      => $block['reads'],
						'problems'   => $block['problems'],
					),
					\Synenia\Storage\Blocks::group( $rows )
				),
				'read'  => count( $rows ),
			);
		}
		return array(
			'calls' => array_map(
				static function ( $r ) use ( $login ) {
					return array(
						'time'         => $r['created'] . ' UTC',
						'time_site'    => \Synenia\Storage\Period::local( (string) $r['created'] ),
						'user'         => '' !== $login( (int) $r['user_id'] ) ? $login( (int) $r['user_id'] ) : (int) $r['user_id'],
						'ability'      => $r['ability'],
						'type'         => (string) ( $r['type'] ?? '' ),
						'outcome'      => (string) ( $r['outcome'] ?? '' ),
						'session_id'   => (string) ( $r['session_id'] ?? '' ),
						'client'       => (string) ( $r['client'] ?? '' ),
						'user_request' => (string) ( $r['user_request'] ?? '' ),
						'reason'       => (string) ( $r['reason'] ?? '' ),
						'module'       => \Synenia\Storage\Activity::module( $r, Call_Log::module_lookup() ),
						'pipeline'     => \Synenia\Storage\Activity::PIPELINE === \Synenia\Storage\Activity::path( $r ),
						'status'       => $r['status'] ?? '',
						'error'        => $r['error'],
						'changes'      => self::change_ids( (string) ( $r['response'] ?? '' ) ),
						'input'        => json_decode( (string) $r['input'], true ),
						'duration_ms'  => (int) $r['duration_ms'],
					);
				},
				$rows
			),
		);
	}
}
