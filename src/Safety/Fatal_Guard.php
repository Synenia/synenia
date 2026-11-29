<?php
/**
 * Turns a PHP fatal error during an ability call into a readable JSON-RPC error.
 *
 * Armed around the outermost ability call only: a fatal anywhere else keeps the normal
 * WordPress behaviour. WordPress answers a fatal on a JSON request through wp_die(), so the
 * guard takes over the wp_die_json_handler filter, and only while armed and only for a fatal.
 */

namespace Synenia\Safety;

use Synenia\Kernel\Call;
use Synenia\Storage\Call_Log;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

final class Fatal_Guard {

	const CODE = 'synenia_call_fatal';

	const TAIL = 'The work may be half done: check synenia/list-changes, then retry with a smaller batch.';

	/** Most bytes of the request body read to find the request id. */
	const MAX_BODY = 65536;

	/** Longest PHP error text put in a message. */
	const MAX_TEXT = 500;

	/** Error types that end the request. */
	const FATAL_TYPES = array( E_ERROR, E_PARSE, E_CORE_ERROR, E_COMPILE_ERROR, E_USER_ERROR );

	/** @var string|null Memory kept aside so the handler can run after an out-of-memory fatal. */
	private static $reserve = null; // @phpstan-ignore property.onlyWritten (it only has to occupy memory until the handler frees it)

	/** @var string|null Ability of the call in progress; null when not armed. */
	private static $ability = null;

	/** @var int Output buffers below this level are left alone (0 in production; the tests raise it). */
	private static $buffer_floor = 0;

	/** @var float */
	private static $started = 0.0;

	public static function init(): void {
		add_filter( 'wp_die_json_handler', array( __CLASS__, 'filter_handler' ) );
	}

	public static function arm( Call $call ): void {
		self::$reserve = str_repeat( 'x', 512 * 1024 );
		self::$ability = $call->ability;
		self::$started = microtime( true );
	}

	public static function disarm(): void {
		self::$reserve = null;
		self::$ability = null;
	}

	/** Gives WordPress our handler only for a fatal that happened inside an ability call. */
	public static function filter_handler( $handler ) {
		if ( null === self::$ability ) {
			return $handler;
		}
		$error = error_get_last();
		if ( ! $error || ! in_array( $error['type'], self::FATAL_TYPES, true ) ) {
			return $handler;
		}
		return array( __CLASS__, 'handle' );
	}

	/**
	 * wp_die handler: must be short and must not throw, the process is ending. Like core's own
	 * handler it exits only when asked to: the fatal error handler passes 'exit' => false so the
	 * shutdown functions that come after (the crash file of Snippets, safe mode) still run.
	 */
	public static function handle( $message = '', $title = '', $args = array() ): void {
		self::$reserve = null;
		try {
			$error   = error_get_last() ?: array(
				'type'    => E_ERROR,
				'message' => 'Unknown fatal error',
				'file'    => '',
				'line'    => 0,
			);
			$ability = (string) self::$ability;
			$result  = self::explain(
				$error,
				$ability,
				(int) round( microtime( true ) - self::$started ),
				array(
					'time'   => (int) ini_get( 'max_execution_time' ),
					'memory' => (string) ini_get( 'memory_limit' ),
				)
			);
			try {
				$result['message'] = (string) \Synenia\Output\Scrubber::message( $result['message'] );
			} catch ( \Throwable $e ) {
				// Redaction failed: answer with the kind only, never with the raw text.
				$result['message'] = 'The call stopped with a fatal error (' . $result['kind'] . '). ' . self::TAIL;
			}
			try {
				Call_Log::record_event(
					'call-fatal',
					array(
						'ability' => $ability,
						'kind'    => $result['kind'],
						'message' => $result['message'],
					)
				);
			} catch ( \Throwable $e ) {
				unset( $e ); // Logging must never hide the answer.
			}
			$body = self::jsonrpc( (string) file_get_contents( 'php://input', false, null, 0, self::MAX_BODY ), $result['message'] );
			// A tool that runs code (execute-php of Synenia Pro) may leave an output buffer open: drop whatever it holds, or the
			// answer would follow it and no longer be valid JSON.
			while ( ob_get_level() > self::$buffer_floor ) {
				if ( ! @ob_end_clean() ) { // phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged -- a buffer that cannot be removed.
					break;
				}
			}
			if ( ! headers_sent() ) {
				status_header( 200 );
				header( 'Content-Type: application/json; charset=utf-8' );
			}
			echo $body; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- JSON for the MCP client.
		} catch ( \Throwable $e ) {
			unset( $e );
		}
		if ( ! is_array( $args ) || ! isset( $args['exit'] ) || $args['exit'] ) {
			exit;
		}
	}

	/**
	 * Says in plain words what happened.
	 *
	 * @param array  $error   error_get_last() result.
	 * @param string $ability Full ability name.
	 * @param int    $elapsed Seconds since the call started.
	 * @param array  $limits  array( 'time' => int, 'memory' => string ).
	 * @return array{kind:string,message:string}
	 */
	public static function explain( array $error, string $ability, int $elapsed, array $limits ): array {
		$text = (string) ( $error['message'] ?? '' );

		if ( false !== strpos( $text, 'Maximum execution time' ) ) {
			return array(
				'kind'    => 'timeout',
				'message' => sprintf( '%s stopped after %ds: PHP reached max_execution_time (%ds). %s', $ability, $elapsed, (int) $limits['time'], self::TAIL ),
			);
		}
		if ( false !== strpos( $text, 'Allowed memory size' ) ) {
			return array(
				'kind'    => 'memory',
				'message' => sprintf( '%s stopped: PHP ran out of memory (memory_limit %s). %s', $ability, $limits['memory'], self::TAIL ),
			);
		}

		// Cut at the stack trace (it carries paths and argument fragments), drop the server
		// root from the text, and keep it short.
		$cut = strpos( $text, "\nStack trace:" );
		if ( false !== $cut ) {
			$text = substr( $text, 0, $cut );
		}
		$text = str_replace( ABSPATH, '', $text );
		if ( strlen( $text ) > self::MAX_TEXT ) {
			$text = substr( $text, 0, self::MAX_TEXT ) . '...';
		}
		$file = str_replace( ABSPATH, '', (string) ( $error['file'] ?? '' ) );
		return array(
			'kind'    => 'fatal',
			'message' => sprintf( '%s stopped by a PHP fatal error: %s in %s:%d. %s', $ability, $text, $file, (int) ( $error['line'] ?? 0 ), self::TAIL ),
		);
	}

	/** JSON-RPC error answering the request that was running, keeping its id. */
	public static function jsonrpc( string $request_body, string $message ): string {
		$request = json_decode( $request_body, true );
		$id      = null;
		if ( is_array( $request ) ) {
			if ( isset( $request['id'] ) && ( is_int( $request['id'] ) || is_string( $request['id'] ) ) ) {
				$id = $request['id'];
			}
		} elseif ( preg_match( '/"id"\s*:\s*(?:(-?\d+)\s*[,}]|"((?:[^"\\\\]|\\\\.)*)")/', $request_body, $m ) ) {
			// Truncated body: take the first "id" member from what was read.
			if ( isset( $m[2] ) ) {
				$decoded = json_decode( '"' . $m[2] . '"' );
				$id      = is_string( $decoded ) ? $decoded : null;
			} else {
				$id = (int) $m[1];
			}
		}

		return (string) wp_json_encode(
			array(
				'jsonrpc' => '2.0',
				'id'      => $id,
				'error'   => array(
					'code'    => -32603,
					'message' => $message . ' [' . self::CODE . ']',
				),
			)
		);
	}
}
