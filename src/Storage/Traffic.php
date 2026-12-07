<?php
/**
 * Records the MCP traffic that does not go through the Synenia pipeline: every request to an MCP
 * route (also refused ones) and, during MCP requests only, the abilities of other plugins. Same
 * scrubbing and retention as the rest of the call log.
 *
 * It also records what an application password does on the WordPress REST API directly, without
 * MCP: every request that changes something, and the ones Synenia refused. Nothing is stopped
 * here: it is a trace, so that work done round Synenia can be seen.
 *
 * Limits: request bodies are cut before anything else, anonymous rows are capped per minute and
 * pruned first, nothing is recorded for unmatched routes.
 */

namespace Synenia\Storage;

use Synenia\Kernel\Mcp_Request;
use Synenia\Kernel\Pipeline;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

final class Traffic {

	/** Request bodies above this size are not decoded nor stored. */
	const MAX_BODY = 65536;

	/** Anonymous MCP rows per minute (the rest is only counted). */
	const ANON_PER_MINUTE = 30;

	/** @var bool Whether the current HTTP request is an MCP request (set before dispatch). */
	private static $mcp = false;

	/** @var array<int, array{name: string, input: mixed, start: float, readonly: bool}> Running abilities. */
	private static $running = array();

	public static function init(): void {
		add_filter( 'rest_pre_dispatch', array( __CLASS__, 'pre' ), 1, 3 );
		add_action( 'wp_before_execute_ability', array( __CLASS__, 'before' ), 10, 3 );
		add_action( 'wp_after_execute_ability', array( __CLASS__, 'after' ), 10, 4 );
		add_filter( 'wp_ability_execute_result', array( __CLASS__, 'result' ), 10, 4 );
		add_filter( 'rest_post_dispatch', array( __CLASS__, 'rest' ), 999, 3 );
	}

	/** Whether the current HTTP request is an MCP request (known once WordPress dispatches it). */
	public static function is_mcp(): bool {
		return self::$mcp;
	}

	/** @var string Route of the MCP request being served. */
	private static $route = '';

	/** Id of the MCP server the current request came in through ('' outside MCP requests). */
	public static function server(): string {
		return Activity::server_of_route( self::$route );
	}

	/**
	 * Whether a REST route looks like the MCP entry point of another plugin: "mcp" as a word of
	 * the route ("/elementor/v1/mcp-proxy"), outside the Adapter namespace. Pure.
	 */
	public static function foreign_mcp_route( string $route ): bool {
		return 0 !== strpos( $route, '/mcp/' ) && 1 === preg_match( '#(^|[/_-])mcp([/_-]|$)#i', $route );
	}

	/**
	 * Whether a request to the MCP entry point of another plugin is worth a row: an AI calling
	 * (application password, or a JSON-RPC body), not the settings screens of that plugin. Pure.
	 */
	public static function foreign_worth_logging( bool $via_password, string $body ): bool {
		return $via_password || false !== strpos( $body, '"jsonrpc"' );
	}

	/**
	 * Whether a request on the WordPress REST API, outside MCP, is worth a row: it signed in with
	 * an application password and either changes something or was refused by Synenia. Pure.
	 *
	 * @param bool   $via_password Whether it signed in with an application password.
	 * @param string $method       HTTP method.
	 * @param string $route        REST route.
	 * @param string $error_code   Error code of the response, '' when it ended well.
	 */
	public static function direct_worth_logging( bool $via_password, string $method, string $route, string $error_code = '' ): bool {
		if ( ! $via_password || 0 === strpos( $route, '/synenia/v1/' ) ) {
			return false;
		}
		return 'synenia_mcp_only' === $error_code || in_array( strtoupper( $method ), array( 'POST', 'PUT', 'PATCH', 'DELETE' ), true );
	}

	/** Records a request on the WordPress REST API that did not come through MCP. */
	private static function direct( \WP_REST_Response $response, \WP_REST_Request $request ): void {
		$data = Mcp_Request::plain( $response->get_data() );
		$code = (int) $response->get_status() >= 400 && is_array( $data ) && is_string( $data['code'] ?? null ) ? $data['code'] : '';
		if ( ! self::direct_worth_logging( \Synenia\Connection\Passwords::via_password(), (string) $request->get_method(), (string) $request->get_route(), $code ) ) {
			return;
		}
		// An ability run through the Abilities REST API by the pipeline already has its row.
		if ( Call_Log::wrote() ) {
			return;
		}
		$body   = (string) $request->get_body();
		$params = strlen( $body ) > self::MAX_BODY ? array( 'note' => 'body over ' . self::MAX_BODY . ' bytes, not stored' ) : array_diff_key( (array) $request->get_params(), (array) $request->get_url_params() );
		$start  = isset( $_SERVER['REQUEST_TIME_FLOAT'] ) ? (float) $_SERVER['REQUEST_TIME_FLOAT'] : microtime( true );
		Call_Log::record_rest_request(
			strtoupper( (string) $request->get_method() ),
			(string) $request->get_route(),
			(int) $response->get_status(),
			'' !== $code ? $code . ': ' . ( is_string( $data['message'] ?? null ) ? $data['message'] : '' ) : '',
			$params,
			(int) round( ( microtime( true ) - $start ) * 1000 )
		);
	}

	/** Whether this request is recorded as MCP traffic. */
	private static function recorded( \WP_REST_Request $request ): bool {
		$route = (string) $request->get_route();
		if ( self::is_mcp_route( $route ) ) {
			return true;
		}
		return self::foreign_mcp_route( $route ) && self::foreign_worth_logging( \Synenia\Connection\Passwords::via_password(), (string) $request->get_body() );
	}

	/** Marks MCP requests, so only abilities run by MCP are recorded. */
	public static function pre( $result, $server, $request ) {
		if ( $request instanceof \WP_REST_Request && self::recorded( $request ) ) {
			self::$mcp   = true;
			self::$route = (string) $request->get_route();
			// Before the abilities run, so their rows get the client too (it comes in _meta of each request).
			$body = (string) $request->get_body();
			if ( strlen( $body ) <= self::MAX_BODY ) {
				$summary = Mcp_Request::summary( $body, 200, null );
				Caller::remember_client( self::session(), $summary['client'] );
				Caller::remember_request( self::session(), $summary['request'] );
			}
		}
		return $result;
	}

	/** Synenia abilities are logged by the pipeline, MCP meta-tools by the request row. */
	private static function skip( string $name ): bool {
		return ! self::$mcp || 0 === strpos( $name, 'synenia/' ) || 0 === strpos( $name, 'mcp-adapter/' ) || null !== Pipeline::current();
	}

	public static function before( $name, $input = null, $ability = null ): void {
		$name = (string) $name;
		if ( self::skip( $name ) ) {
			return;
		}
		$ability         = $ability instanceof \WP_Ability ? $ability : ( function_exists( 'wp_get_ability' ) ? wp_get_ability( $name ) : null );
		self::$running[] = array(
			'name'     => $name,
			'input'    => $input,
			'start'    => microtime( true ),
			'readonly' => $ability instanceof \WP_Ability && ! empty( $ability->get_meta()['annotations']['readonly'] ),
		);
	}

	/** WordPress 6.9 passes three arguments, 7.1 four. */
	public static function after( $name, $input = null, $result = null, $ability = null ): void {
		self::finish( (string) $name, $result );
	}

	/** WordPress 7.1+: also the results that end in an error (no after-action for those). */
	public static function result( $result, $name = '', $input = null, $ability = null ) {
		if ( is_wp_error( $result ) ) {
			self::finish( (string) $name, $result );
		}
		return $result;
	}

	private static function finish( string $name, $result ): void {
		for ( $i = count( self::$running ) - 1; $i >= 0; $i-- ) {
			if ( self::$running[ $i ]['name'] === $name ) {
				$run = self::$running[ $i ];
				array_splice( self::$running, $i, 1 );
				$kept = \Synenia\Bridge\Observer::take( $name );
				Call_Log::record_plugin_call( $name, $run['input'], $result, (int) round( ( microtime( true ) - $run['start'] ) * 1000 ), $run['readonly'], self::session(), $kept ? $kept['call_id'] : '', $kept ? $kept['ids'] : array() );
				return;
			}
		}
	}

	/**
	 * @param \WP_REST_Response|mixed $response Response.
	 * @param \WP_REST_Server         $server   Server.
	 * @param \WP_REST_Request        $request  Request.
	 * @return mixed The response, unchanged.
	 */
	public static function rest( $response, $server, $request ) {
		if ( ! $request instanceof \WP_REST_Request || ! $response instanceof \WP_REST_Response ) {
			return $response;
		}
		if ( ! self::recorded( $request ) ) {
			self::direct( $response, $request );
			return $response;
		}
		$status = (int) $response->get_status();
		$user   = (int) get_current_user_id();
		// Unmatched routes are noise, and anonymous traffic is capped.
		if ( 404 === $status && ! $user ) {
			return $response;
		}
		if ( ! $user && ! self::anonymous_allowed() ) {
			return $response;
		}
		// Abilities that started but never finished: errors or exceptions without a result (WP 6.9).
		foreach ( self::$running as $run ) {
			Call_Log::record_plugin_call( $run['name'], $run['input'], new \WP_Error( 'synenia_no_result', 'The ability ended without a result (error or exception).' ), (int) round( ( microtime( true ) - $run['start'] ) * 1000 ), $run['readonly'], self::session() );
		}
		self::$running = array();

		$body    = (string) $request->get_body();
		$too_big = strlen( $body ) > self::MAX_BODY;
		if ( $too_big ) {
			$body = '';
		}
		$data    = Mcp_Request::plain( $response->get_data() );
		$headers = $response->get_headers();
		$session = (string) ( $request->get_header( 'mcp_session_id' ) ?: ( $headers['Mcp-Session-Id'] ?? '' ) ?: Caller::session() );
		$start   = isset( $_SERVER['REQUEST_TIME_FLOAT'] ) ? (float) $_SERVER['REQUEST_TIME_FLOAT'] : microtime( true );
		$summary = Mcp_Request::summary( $body, $status, $data, (string) $request->get_method() );
		if ( 'initialize' === $summary['method'] ) {
			Caller::remember_client( mb_substr( sanitize_text_field( $session ), 0, 64 ), $summary['client'] );
		}
		if ( $too_big ) {
			$summary['error'] = trim( $summary['error'] . ' (body over ' . self::MAX_BODY . ' bytes, not stored)' );
		}
		Call_Log::record_mcp_request( $summary, $body, $status, $data, mb_substr( sanitize_text_field( $session ), 0, 64 ), (string) $request->get_route(), (int) round( ( microtime( true ) - $start ) * 1000 ) );
		return $response;
	}

	/** At most ANON_PER_MINUTE anonymous rows per minute, site wide. */
	private static function anonymous_allowed(): bool {
		$key   = 'synenia_anon_' . gmdate( 'YmdHi' );
		$count = (int) get_transient( $key );
		set_transient( $key, $count + 1, 2 * MINUTE_IN_SECONDS );
		return $count < self::ANON_PER_MINUTE;
	}

	private static function is_mcp_route( string $route ): bool {
		/**
		 * Route prefixes recorded as MCP traffic.
		 *
		 * @param string[] $prefixes Default: '/mcp/' (MCP Adapter servers).
		 */
		foreach ( (array) apply_filters( 'synenia_mcp_routes', array( '/mcp/' ) ) as $prefix ) {
			if ( is_string( $prefix ) && 0 === strpos( $route, $prefix ) ) {
				return true;
			}
		}
		return false;
	}

	private static function session(): string {
		return Caller::session();
	}
}
