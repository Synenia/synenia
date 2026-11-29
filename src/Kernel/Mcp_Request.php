<?php
/**
 * Reads an MCP (JSON-RPC over HTTP) request and its response for the call log.
 */

namespace Synenia\Kernel;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

final class Mcp_Request {

	/** Name of the optional field where the AI says what the user asked for. */
	const REQUEST_FIELD = 'user_request';

	/** Longest request kept. */
	const REQUEST_MAX = 120;

	/** The request as it is stored: one line of plain text, cut, with what looks like a secret taken out. Pure. */
	public static function clean_request( string $text ): string {
		$text = trim( (string) preg_replace( '/\s+/u', ' ', wp_strip_all_tags( $text ) ) );
		$text = (string) preg_replace( '/\b[\w.+-]+@[\w-]+\.[\w.-]+\b/u', '[email]', $text );
		$text = (string) preg_replace( '/\b[A-Za-z0-9_\-]{32,}\b/', '[redacted]', $text );
		return mb_substr( $text, 0, self::REQUEST_MAX );
	}

	/**
	 * @param string $body     Raw request body.
	 * @param int    $status   HTTP status of the response.
	 * @param mixed  $response Decoded response data.
	 * @param string $http     HTTP method: a request without body (GET stream, DELETE to close the
	 *                         session) is named after it.
	 * @return array method, tool, ability, outcome (ok|blocked|error), error, tools_count, client, request.
	 */
	public static function summary( string $body, int $status, $response, string $http = 'POST' ): array {
		$summary = array(
			'method'      => 'unknown',
			'tool'        => '',
			'ability'     => '',
			'outcome'     => 'ok',
			'error'       => '',
			'tools_count' => null,
			'client'      => '',
			'request'     => '',
		);
		$request = json_decode( $body, true );
		if ( '' === trim( $body ) && 'POST' !== strtoupper( $http ) ) {
			$summary['method'] = strtoupper( $http );
		} elseif ( is_array( $request ) && $request && array_keys( $request ) === range( 0, count( $request ) - 1 ) ) {
			$summary['method'] = 'batch';
		} elseif ( is_array( $request ) && isset( $request['method'] ) && is_string( $request['method'] ) ) {
			$summary['method'] = $request['method'];
			$params            = is_array( $request['params'] ?? null ) ? $request['params'] : array();
			$summary['tool']   = is_string( $params['name'] ?? null ) ? $params['name'] : '';
			$args              = is_array( $params['arguments'] ?? null ) ? $params['arguments'] : array();
			if ( is_string( $args['ability_name'] ?? null ) ) {
				$summary['ability'] = $args['ability_name'];
			}
			// What the AI says the user asked for: beside the name of the ability, or inside its parameters.
			$said = $args[ self::REQUEST_FIELD ] ?? ( is_array( $args['parameters'] ?? null ) ? ( $args['parameters'][ self::REQUEST_FIELD ] ?? null ) : null );
			if ( 'tools/call' === $summary['method'] && is_string( $said ) ) {
				$summary['request'] = self::clean_request( $said );
			}
			// initialize carries clientInfo; from protocol 2026-07-28 every request has it in _meta.
			$meta = is_array( $params['_meta'] ?? null ) ? $params['_meta'] : array();
			$info = 'initialize' === $summary['method'] && is_array( $params['clientInfo'] ?? null ) ? $params['clientInfo'] : ( $meta['io.modelcontextprotocol/clientInfo'] ?? null );
			$info = is_array( $info ) ? $info : array();
			if ( is_string( $info['name'] ?? null ) ) {
				$version           = is_string( $info['version'] ?? null ) ? ' ' . $info['version'] : '';
				$summary['client'] = mb_substr( trim( $info['name'] . $version ), 0, 100 );
			}
		}

		$data = self::plain( $response );
		$data = is_array( $data ) ? $data : array();
		if ( isset( $data['result']['tools'] ) && is_array( $data['result']['tools'] ) ) {
			$summary['tools_count'] = count( $data['result']['tools'] );
		}
		if ( in_array( $status, array( 401, 403 ), true ) ) {
			$summary['outcome'] = 'blocked';
			$summary['error']   = is_string( $data['message'] ?? null ) ? $data['message'] : 'HTTP ' . $status;
		} elseif ( $status >= 400 || 'unknown' === $summary['method'] ) {
			$summary['outcome'] = 'error';
			$summary['error']   = is_string( $data['message'] ?? null ) ? $data['message'] : 'HTTP ' . $status;
		} elseif ( isset( $data['error'] ) ) {
			$summary['outcome'] = 'error';
			$summary['error']   = is_string( $data['error']['message'] ?? null ) ? $data['error']['message'] : 'JSON-RPC error';
		} elseif ( ! empty( $data['result']['isError'] ) ) {
			$summary['outcome'] = 'error';
			$summary['error']   = 'tool returned an error';
		}
		return $summary;
	}

	/**
	 * The MCP Adapter answers with schema objects (JsonSerializable), not arrays: turns them into
	 * plain arrays, so they can be read and stored.
	 *
	 * @param mixed $data Response data.
	 * @return mixed
	 */
	public static function plain( $data ) {
		if ( null === $data || is_scalar( $data ) ) {
			return $data;
		}
		$json = json_encode( $data, JSON_PARTIAL_OUTPUT_ON_ERROR );
		return false === $json ? null : json_decode( $json, true );
	}
}
