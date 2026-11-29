<?php
/**
 * Connections from claude.ai, which signs in with OAuth instead of an application password
 * (library wp-media/mcp-oauth, bundled). The library adds a second MCP server
 * (/wp-json/mcp/mcp-oauth-server) and, for every connection, creates an application password
 * on the user and gives the client a signed token (JWT) that names it. So a connection is an
 * access like the others: it is listed in Access, revoked from there, limited to MCP.
 *
 * What Synenia adds:
 * - recognise(): a request that comes in with such a token is an AI calling, with that
 *   application password. Without this WordPress says "no application password" and the request
 *   would count as a person: no map, no Guard, no site rules. The library sets the current user
 *   late (inside its route callback), so the token is checked here on its own, never against the
 *   current user, and never more strictly than the library does (signature, expiry, the two
 *   claims, the password still there): a token the library accepts and Synenia does not would be
 *   a way round.
 * - adoption: the password the library creates goes in the list of Synenia's accesses.
 * - who may authorize: users who can edit posts.
 * - only Claude as a client, and ChatGPT too when its own switch is on ("Allow ChatGPT too", off
 *   by default), when Synenia is the one that turns the library on (ChatGPT's client document is
 *   read as a public client: see client_document()).
 *
 * Off unless the site turns it on (Settings › claude.ai & writing). Another plugin may carry the same library
 * and start it (Rank Math SEO 1.0.281 does, on every site with the Abilities API): then the
 * server exists whatever Synenia's setting says, and recognition, adoption and the check on who
 * may authorize still apply. To have no OAuth at all the site sets "oauth_off": then Synenia
 * answers false to the library's own switch (wpmedia_mcp_oauth_server_enabled), for every plugin.
 */

namespace Synenia\Connection;

use Synenia\Policy\Settings;
use Synenia\Storage\Call_Log;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

final class OAuth {

	/** Id of the MCP server the library registers. */
	const SERVER_ID = 'mcp-oauth-server';

	/** Query var of the OAuth pages of the library (Auth\Rewrite::OAUTH_QUERY_VAR). */
	const QUERY_VAR = 'mcp_oauth_endpoint';

	/** The address ChatGPT gives as its client_id: its client document (CIMD, issue #1). */
	const CHATGPT_CLIENT = 'https://chatgpt.com/oauth/client.json';

	/** Days without use after which a connection is removed. */
	const IDLE_DAYS = 30;

	/** @var array{token: string, id: string, user: int}|null The token recognised in this request. */
	private static $known = null;

	/** Whether the library is in this installation. */
	public static function available(): bool {
		return class_exists( '\\WPMedia\\MCP\\OAuth\\Bootstrap' ) && class_exists( '\\WPMedia\\MCP\\OAuth\\Auth\\JWT' ) && class_exists( '\\WPMedia\\MCP\\OAuth\\Auth\\SecretManager' );
	}

	/** Whether this site lets claude.ai connect through Synenia. */
	public static function enabled(): bool {
		return self::available() && (bool) Settings::get( 'oauth' );
	}

	/**
	 * Whether the OAuth server exists on this site, whoever started it. Needs the REST routes, so
	 * it is for the back end pages, not for the early hooks.
	 */
	public static function active(): bool {
		return self::available() && isset( rest_get_server()->get_routes()[ '/mcp/' . self::SERVER_ID ] );
	}

	/** Whether another plugin started the library: Synenia's setting is off and the server is there. */
	public static function started_elsewhere(): bool {
		return ! self::enabled() && self::active();
	}

	/**
	 * Names of the active plugins, Synenia apart, that carry the OAuth library: when the server was
	 * not started by Synenia, one of them did. Looks in the usual vendor folders only.
	 *
	 * @return string[]
	 */
	public static function carriers(): array {
		if ( ! function_exists( 'get_plugins' ) ) {
			require_once ABSPATH . 'wp-admin/includes/plugin.php';
		}
		$own   = dirname( plugin_basename( SYNENIA_FILE ) );
		$names = array();
		foreach ( get_plugins() as $file => $data ) {
			$folder = dirname( (string) $file );
			if ( '.' === $folder || $folder === $own || ! is_plugin_active( (string) $file ) ) {
				continue;
			}
			foreach ( array( 'vendor', 'vendor-prefixed', 'vendor_prefixed', 'includes/vendor', 'lib', 'libraries' ) as $vendor ) {
				if ( is_dir( WP_PLUGIN_DIR . '/' . $folder . '/' . $vendor . '/wp-media/mcp-oauth' ) ) {
					$names[] = (string) ( $data['Name'] ?? $folder );
					break;
				}
			}
		}
		return $names;
	}

	/**
	 * Whether Synenia turns the library off for the whole site. Pure.
	 *
	 * @param bool $allowed Synenia's own setting: claude.ai may connect.
	 * @param bool $off     The setting "no OAuth at all".
	 */
	public static function blocks( bool $allowed, bool $off ): bool {
		return $off && ! $allowed;
	}

	/** Whether OAuth is turned off for the whole site from Synenia. */
	public static function blocked(): bool {
		return self::available() && self::blocks( (bool) Settings::get( 'oauth' ), (bool) Settings::get( 'oauth_off' ) );
	}

	/** Address to give claude.ai. */
	public static function endpoint(): string {
		return rest_url( 'mcp/' . self::SERVER_ID );
	}

	/** Query vars of the OAuth library: its addresses are served as they are asked. */
	const QUERY_VARS = array( 'mcp_oauth_discovery', 'mcp_oauth_endpoint' );

	/**
	 * Whether WordPress must leave the address alone. With a permalink structure that ends in a
	 * slash, the canonical redirect sends /.well-known/oauth-protected-resource (and /oauth/token)
	 * to the same address with a slash, which no rule of the library matches: a 404, then the home
	 * page. Pure.
	 *
	 * @param array<string, mixed> $query_vars The query vars of the request.
	 */
	public static function keeps_address( array $query_vars ): bool {
		foreach ( self::QUERY_VARS as $var ) {
			if ( isset( $query_vars[ $var ] ) && '' !== (string) $query_vars[ $var ] ) {
				return true;
			}
		}
		return false;
	}

	public static function init(): void {
		// Also when another plugin starts the library: the addresses are the same.
		add_filter(
			'redirect_canonical',
			static function ( $redirect ) {
				global $wp;
				return is_object( $wp ) && self::keeps_address( (array) $wp->query_vars ) ? false : $redirect;
			}
		);
		if ( ! self::available() ) {
			return;
		}
		add_action( 'wp_create_application_password', array( __CLASS__, 'adopt' ), 10, 4 );
		add_action( 'wp_delete_application_password', array( __CLASS__, 'forget' ), 10, 2 );
		add_action( 'template_redirect', array( __CLASS__, 'gate' ), 5 );
		if ( self::blocked() ) {
			// The library asks for a real boolean. Late priority: the last word is the site's.
			add_filter( 'wpmedia_mcp_oauth_server_enabled', '__return_false', 999 );
		}
		if ( self::enabled() ) {
			// Only clients the library knows as verified publishers: Claude, and ChatGPT (issue #1).
			add_filter( 'wpmedia_mcp_oauth_allow_untrusted_providers', '__return_false' );
			if ( self::chatgpt_on( true, (bool) Settings::get( 'oauth_chatgpt' ) ) ) {
				add_filter( 'wpmedia_mcp_oauth_trusted_publishers', array( __CLASS__, 'trusted' ) );
				add_filter( 'http_response', array( __CLASS__, 'client_document' ), 10, 3 );
			}
			// After the autoloader has loaded the function files of the packages, and well before
			// rest_api_init, when the Adapter registers its servers.
			add_action(
				'plugins_loaded',
				static function (): void {
					\WPMedia\MCP\OAuth\Bootstrap::instance();
				},
				20
			);
		}
	}

	/**
	 * The publishers the library trusts, with ChatGPT next to Claude: its exact client_id and its
	 * host. The library still checks the exact address, the host, the redirect address the
	 * document gives and PKCE. Pure.
	 *
	 * @param array $publishers Slug => array( client_ids, host ).
	 */
	public static function trusted( $publishers ): array {
		$publishers            = is_array( $publishers ) ? $publishers : array();
		$publishers['chatgpt'] = array(
			'client_ids' => array( self::CHATGPT_CLIENT ),
			'host'       => 'chatgpt.com',
		);
		return $publishers;
	}

	/**
	 * When the library fetches the document of ChatGPT, read it as a public client. The library
	 * takes only public clients (token_endpoint_auth_method "none", with PKCE, like Claude);
	 * ChatGPT names private_key_jwt as its method but lists "none" among the ones it supports, and
	 * this server offers only "none". Only that exact address is touched.
	 *
	 * @param mixed  $response The answer the HTTP API of WordPress got.
	 * @param array  $args     Arguments of the request.
	 * @param string $url      Address asked for.
	 * @return mixed
	 */
	public static function client_document( $response, $args = array(), $url = '' ) {
		if ( self::CHATGPT_CLIENT !== $url || ! is_array( $response ) || ! isset( $response['body'] ) ) {
			return $response;
		}
		$response['body'] = self::as_public_client( (string) $response['body'] );
		return $response;
	}

	/** The document of ChatGPT with "none" as its method, when it says it supports it; anything else as it is. Pure. */
	public static function as_public_client( string $body ): string {
		$doc = json_decode( $body, true );
		if ( ! is_array( $doc ) || self::CHATGPT_CLIENT !== ( $doc['client_id'] ?? '' ) || ! in_array( 'none', (array) ( $doc['token_endpoint_auth_methods_supported'] ?? array() ), true ) ) {
			return $body;
		}
		// The rules of the spec (reopened #1): no secret, the code grant, every return address on chatgpt.com.
		if ( array_key_exists( 'client_secret', $doc ) || ! in_array( 'authorization_code', (array) ( $doc['grant_types'] ?? array() ), true ) ) {
			return $body;
		}
		$uris = (array) ( $doc['redirect_uris'] ?? array() );
		if ( ! $uris || array_filter( $uris, static fn( $uri ): bool => ! is_string( $uri ) || 0 !== strpos( $uri, 'https://chatgpt.com/' ) ) ) {
			return $body;
		}
		$doc['token_endpoint_auth_method'] = 'none';
		return (string) wp_json_encode( $doc );
	}

	/** Whether ChatGPT may sign in: OAuth on, and its own switch on ("Allow ChatGPT too", reopened #1). Pure. */
	public static function chatgpt_on( bool $oauth, bool $chatgpt ): bool {
		return $oauth && $chatgpt;
	}

	/** The transient where the library keeps the record of the client document of ChatGPT. */
	public static function chatgpt_cache_key(): string {
		$prefix = class_exists( '\\WPMedia\\MCP\\OAuth\\Auth\\CimdResolver' ) && defined( '\\WPMedia\\MCP\\OAuth\\Auth\\CimdResolver::CACHE_PREFIX' ) ? (string) constant( '\\WPMedia\\MCP\\OAuth\\Auth\\CimdResolver::CACHE_PREFIX' ) : 'mcp_cimd_';
		return $prefix . md5( self::CHATGPT_CLIENT );
	}

	/**
	 * Switched off: the library forgets the record it kept, so ChatGPT is refused at once, not when
	 * the cache expires, and the ChatGPT connections already made are revoked: the library checks
	 * that their password exists on every call and on every refresh (second round of #1). Returns
	 * how many were revoked.
	 */
	public static function forget_chatgpt(): int {
		delete_transient( self::chatgpt_cache_key() );
		$revoked = 0;
		foreach ( self::chatgpt_ids( Passwords::all() ) as $id ) {
			$row = Passwords::revoke( $id );
			if ( null === $row ) {
				continue;
			}
			++$revoked;
			Call_Log::record_event(
				'access-revoked',
				array(
					'user'   => (string) $row['user'],
					'access' => (string) $row['name'],
					'by'     => 'Allow ChatGPT too switched off',
				)
			);
		}
		return $revoked;
	}

	/** The accesses made by ChatGPT signing in: the client document is their app id. Pure. */
	public static function chatgpt_ids( array $rows ): array {
		$out = array();
		foreach ( $rows as $row ) {
			if ( self::CHATGPT_CLIENT === ( $row['client'] ?? '' ) ) {
				$out[] = (string) $row['id'];
			}
		}
		return $out;
	}

	/** The rewrite rules of the OAuth pages are written again at the next request (after the switch changes). */
	public static function refresh_routes(): void {
		if ( self::available() ) {
			\WPMedia\MCP\OAuth\Bootstrap::schedule_rewrite_flush();
		}
	}

	/** The token of an "Authorization: Bearer <token>" header, '' when it is not one. Pure. */
	public static function bearer( string $header ): string {
		return 1 === preg_match( '/^Bearer\s+(\S+)$/i', trim( $header ), $m ) ? $m[1] : '';
	}

	/**
	 * The application password a token stands for, or null. Pure.
	 *
	 * @param string   $token        The JWT.
	 * @param callable $decode       (string $token): ?array, the claims when signature and expiry hold.
	 * @param callable $has_password (int $user, string $uuid): bool, whether that password still exists.
	 * @return array{id: string, user: int}|null
	 */
	public static function recognise( string $token, callable $decode, callable $has_password ): ?array {
		if ( '' === $token ) {
			return null;
		}
		$claims = $decode( $token );
		if ( ! is_array( $claims ) ) {
			return null;
		}
		$user = (int) ( $claims['sub'] ?? 0 );
		$id   = is_string( $claims['app_pass_id'] ?? null ) ? $claims['app_pass_id'] : '';
		if ( $user <= 0 || '' === $id || ! $has_password( $user, $id ) ) {
			return null;
		}
		return array(
			'id'   => $id,
			'user' => $user,
		);
	}

	/** The Authorization header, read the way the REST API reads it. */
	private static function header(): string {
		foreach ( array( 'HTTP_AUTHORIZATION', 'REDIRECT_HTTP_AUTHORIZATION' ) as $key ) {
			if ( ! empty( $_SERVER[ $key ] ) && is_string( $_SERVER[ $key ] ) ) {
				return trim( wp_unslash( $_SERVER[ $key ] ) ); // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized
			}
		}
		return '';
	}

	/**
	 * The access this request came in with, when it carries a token of the library. Only a
	 * success is remembered, for that token: asking early (before the library set the user) must
	 * not fix a "no" for the rest of the request.
	 *
	 * @return array{id: string, user: int}|null
	 */
	public static function current(): ?array {
		if ( ! self::available() || ! class_exists( '\\WP_Application_Passwords' ) ) {
			return null;
		}
		$token = self::bearer( self::header() );
		if ( '' === $token ) {
			return null;
		}
		if ( self::$known && hash_equals( self::$known['token'], $token ) ) {
			return self::$known;
		}
		try {
			$found = self::recognise(
				$token,
				static fn( string $t ): ?array => \WPMedia\MCP\OAuth\Auth\JWT::decode( $t, \WPMedia\MCP\OAuth\Auth\SecretManager::get_secret() ),
				static fn( int $user, string $uuid ): bool => is_array( \WP_Application_Passwords::get_user_application_password( $user, $uuid ) )
			);
		} catch ( \Throwable $e ) {
			$found = null;
		}
		if ( ! $found ) {
			return null;
		}
		self::$known = $found + array( 'token' => $token );
		// The library does not record the use: without it Access would say "never used" for ever.
		// WordPress writes it at most once a day.
		\WP_Application_Passwords::record_application_password_usage( $found['user'], $found['id'] );
		return self::$known;
	}

	/** Whether an application password item was made by an OAuth client: its app id is the address of the client document. Pure. */
	public static function is_oauth_item( array $item ): bool {
		return 0 === strpos( (string) ( $item['app_id'] ?? '' ), 'https://' );
	}

	/** Which OAuth page of the library is being served ('' when none). */
	private static function page(): string {
		return (string) get_query_var( self::QUERY_VAR, '' );
	}

	/**
	 * The password the library creates when it issues a token becomes an access of Synenia. The
	 * request comes from the client's servers, so the current user is nobody: the user is the one
	 * of the action. The plain password is not read.
	 *
	 * @param int   $user_id User.
	 * @param array $item    The new application password.
	 */
	public static function adopt( $user_id, $item = array(), $password = '', $args = array() ): void {
		unset( $password );
		if ( 'token' !== self::page() || ! is_array( $item ) || ! self::is_oauth_item( $item ) ) {
			return;
		}
		$id   = (string) ( $item['uuid'] ?? '' );
		$user = get_userdata( (int) $user_id );
		if ( '' === $id || ! $user ) {
			return;
		}
		Passwords::add( $id, (int) $user_id );
		Call_Log::record_event(
			'access-oauth-created',
			array(
				'user'   => (string) $user->user_login,
				'access' => (string) ( $item['name'] ?? '' ),
				'client' => (string) ( $item['app_id'] ?? '' ),
			)
		);
	}

	/**
	 * An application password was deleted somewhere else (the profile page, the library pruning
	 * old sessions, its revoke endpoint): if it was an access of Synenia, it leaves the list.
	 *
	 * @param int   $user_id User.
	 * @param array $item    The deleted application password.
	 */
	public static function forget( $user_id, $item = array() ): void {
		$id = is_array( $item ) ? (string) ( $item['uuid'] ?? '' ) : '';
		if ( '' === $id || Passwords::revoking() || ! Passwords::is_ours( $id ) ) {
			return;
		}
		Passwords::remove( $id );
		$user = get_userdata( (int) $user_id );
		Call_Log::record_event(
			'access-revoked',
			array(
				'user'   => $user ? (string) $user->user_login : '#' . (int) $user_id,
				'access' => (string) ( $item['name'] ?? '' ),
				'by'     => 'outside Synenia',
			)
		);
	}

	/** Whether a user may authorize an AI. Pure. */
	public static function may_authorize( string $page, bool $logged_in, bool $can_edit ): bool {
		// Not logged in: the library sends to the login page, then back here.
		return ! in_array( $page, array( 'authorize-callback', 'consent' ), true ) || ! $logged_in || $can_edit;
	}

	/** Before the library shows or accepts the consent: the user must be able to edit posts. */
	public static function gate(): void {
		if ( self::may_authorize( self::page(), is_user_logged_in(), current_user_can( 'edit_posts' ) ) ) {
			return;
		}
		wp_die(
			esc_html__( 'Your user on this site cannot connect an AI: it needs a role that can edit content. Ask an administrator.', 'synenia' ),
			esc_html__( 'Not allowed', 'synenia' ),
			array( 'response' => 403 )
		);
	}

	/** Removes the connections nobody used for IDLE_DAYS: their refresh token is expired by then. Returns how many. */
	public static function prune(): int {
		$count = 0;
		foreach ( Passwords::all() as $row ) {
			if ( empty( $row['oauth'] ) || ! self::idle( (int) $row['created'], $row['last_used'] ? (int) $row['last_used'] : null, time() ) ) {
				continue;
			}
			if ( Passwords::revoke( $row['id'] ) ) {
				++$count;
				Call_Log::record_event( 'access-revoked', array( 'user' => $row['user'], 'access' => $row['name'], 'by' => 'not used for ' . self::IDLE_DAYS . ' days' ) );
			}
		}
		return $count;
	}

	/** Whether a connection was last used (or, never used, created) more than IDLE_DAYS ago. Pure. */
	public static function idle( int $created, ?int $last_used, int $now ): bool {
		return ( $last_used ?? $created ) < $now - self::IDLE_DAYS * DAY_IN_SECONDS;
	}
}
