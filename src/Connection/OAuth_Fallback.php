<?php
/**
 * claude.ai on hosts that keep /.well-known/ for themselves.
 *
 * The discovery documents of the OAuth library live in /.well-known/. On many hosts (cPanel,
 * Plesk, CloudPanel, SiteGround, OVH) the web server answers there itself and WordPress never
 * runs: claude.ai finds no metadata. It then falls back on the defaults of the first MCP
 * authorization spec (2025-03-26): /register, /authorize and /token at the root of the site,
 * addresses that reach WordPress like any page. Seen in the access log of a site with
 * /.well-known/ blocked: the two documents 404, then "POST /register".
 *
 * Synenia answers those three addresses:
 * - POST /register (dynamic client registration, RFC 7591): the library has no registration, it
 *   knows clients by their metadata document (CIMD). When every redirect URI asked for is one of
 *   Claude's, the answer gives the address of Claude's document as client_id: from there the
 *   library checks the client as it always does (only Claude, its redirect URIs). Nothing is
 *   stored.
 * - GET /authorize and POST /token: served by the library's own endpoints (/oauth/authorize,
 *   /oauth/token), as if those had been asked.
 *
 * Only requests with the exact shape of OAuth are taken (method, parameters, body): a page of the
 * site called "register", "authorize" or "token" keeps working. Nothing happens when the library
 * is not running on this site.
 */

namespace Synenia\Connection;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

final class OAuth_Fallback {

	/** Claude's client metadata document: the client_id the library knows. */
	const CLAUDE_CLIENT_ID = 'https://claude.ai/oauth/mcp-oauth-client-metadata';

	/** Redirect URIs of Claude's document. */
	const CLAUDE_REDIRECTS = array( 'https://claude.ai/api/mcp/auth_callback' );

	/** @var string The library page this request is served by ('' when none). */
	private static $route = '';

	public static function init(): void {
		add_filter( 'do_parse_request', array( __CLASS__, 'parse' ), 1, 2 );
		add_filter( 'request', array( __CLASS__, 'request' ), 1 );
	}

	/**
	 * Which fallback address a request asks for: 'register', 'authorize', 'token' or ''. Pure.
	 *
	 * @param string               $method Request method.
	 * @param string               $path   Path of the request, relative to the home path.
	 * @param array<string, mixed> $query  Query string.
	 * @param array<string, mixed> $post   Form fields.
	 * @param string               $type   Content type.
	 * @param array<string, mixed> $json   Decoded JSON body (empty when not JSON).
	 */
	public static function route( string $method, string $path, array $query, array $post, string $type, array $json ): string {
		$path   = trim( $path, '/' );
		$method = strtoupper( $method );
		if ( 'register' === $path ) {
			return 'POST' === $method && false !== stripos( $type, 'application/json' ) && isset( $json['redirect_uris'] ) ? 'register' : '';
		}
		if ( 'authorize' === $path ) {
			return 'GET' === $method && isset( $query['response_type'], $query['client_id'] ) ? 'authorize' : '';
		}
		if ( 'token' === $path ) {
			$fields = false !== stripos( $type, 'application/json' ) ? $json : $post;
			return 'POST' === $method && isset( $fields['grant_type'] ) ? 'token' : '';
		}
		return '';
	}

	/**
	 * The answer to a registration request. Pure.
	 *
	 * @param array<string, mixed> $request The JSON body.
	 * @param int                  $now     Timestamp.
	 * @return array{status: int, body: array<string, mixed>}
	 */
	public static function registration( array $request, int $now ): array {
		$asked = $request['redirect_uris'] ?? null;
		$uris  = is_array( $asked ) ? array_values( array_filter( $asked, 'is_string' ) ) : array();
		if ( array() === $uris || count( $uris ) !== count( (array) $asked ) || array_diff( $uris, self::CLAUDE_REDIRECTS ) ) {
			return array(
				'status' => 400,
				'body'   => array(
					'error'             => 'invalid_redirect_uri',
					'error_description' => 'This site accepts connections from Claude only.',
				),
			);
		}
		return array(
			'status' => 201,
			'body'   => array(
				'client_id'                  => self::CLAUDE_CLIENT_ID,
				'client_id_issued_at'        => $now,
				'client_name'                => 'Claude',
				'redirect_uris'              => $uris,
				'grant_types'                => array( 'authorization_code', 'refresh_token' ),
				'response_types'             => array( 'code' ),
				'token_endpoint_auth_method' => 'none',
			),
		);
	}

	/** Path of a request URI relative to the home path. Pure. */
	public static function relative_path( string $uri, string $home_path ): string {
		$path = (string) strtok( $uri, '?' );
		$home = rtrim( $home_path, '/' );
		if ( '' !== $home && 0 === strpos( $path, $home . '/' ) ) {
			$path = substr( $path, strlen( $home ) );
		}
		return $path;
	}

	/** Whether the OAuth library runs on this site (whoever started it) and is switched on. */
	private static function library_running(): bool {
		if ( ! OAuth::available() || ! class_exists( '\\WPMedia\\MCP\\OAuth\\Context' ) ) {
			return false;
		}
		// The library adds its query var only when it has started.
		return in_array( OAuth::QUERY_VAR, (array) apply_filters( 'query_vars', array() ), true )
			&& ( new \WPMedia\MCP\OAuth\Context() )->is_enabled();
	}

	/**
	 * Before WordPress parses the request: a registration is answered here, /authorize and /token
	 * are noted for request().
	 *
	 * @param bool $parse Whether WordPress parses the request.
	 * @param \WP  $wp    The request.
	 */
	public static function parse( $parse, $wp ) {
		if ( ! $parse || ! is_object( $wp ) ) {
			return $parse;
		}
		// phpcs:disable WordPress.Security.NonceVerification, WordPress.Security.ValidatedSanitizedInput
		$method = isset( $_SERVER['REQUEST_METHOD'] ) ? (string) $_SERVER['REQUEST_METHOD'] : 'GET';
		$uri    = isset( $_SERVER['REQUEST_URI'] ) ? (string) wp_unslash( $_SERVER['REQUEST_URI'] ) : '/';
		$type   = isset( $_SERVER['CONTENT_TYPE'] ) ? (string) $_SERVER['CONTENT_TYPE'] : '';
		$path   = trim( self::relative_path( $uri, (string) wp_parse_url( home_url( '/' ), PHP_URL_PATH ) ), '/' );
		if ( ! in_array( $path, array( 'register', 'authorize', 'token' ), true ) ) {
			return $parse;
		}
		$json = array();
		if ( 'POST' === strtoupper( $method ) && false !== stripos( $type, 'application/json' ) ) {
			$decoded = json_decode( substr( (string) file_get_contents( 'php://input' ), 0, 32768 ), true ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents
			$json    = is_array( $decoded ) ? $decoded : array();
		}
		$route = self::route( $method, $path, (array) wp_unslash( $_GET ), (array) wp_unslash( $_POST ), $type, $json );
		// phpcs:enable
		if ( '' === $route || ! self::library_running() ) {
			return $parse;
		}
		if ( 'register' === $route ) {
			$answer = self::registration( $json, time() );
			nocache_headers();
			wp_send_json( $answer['body'], $answer['status'] );
		}
		self::$route = $route;
		return $parse;
	}

	/**
	 * After WordPress parsed the request: the library serves its own page, as if /oauth/<route>
	 * had been asked, whatever page of the site the address matched.
	 *
	 * @param array<string, mixed> $query_vars Query vars.
	 * @return array<string, mixed>
	 */
	public static function request( $query_vars ) {
		return '' === self::$route ? $query_vars : array( OAuth::QUERY_VAR => self::$route );
	}
}
