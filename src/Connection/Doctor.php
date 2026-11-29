<?php
/**
 * Connection check: finds out by itself what stops an agent from connecting, and names it.
 *
 * Two checks are read from WordPress at any time (are application passwords allowed, and for the
 * user who is looking). Two need a real request with a password, so they run right after an access is
 * created, when Synenia still holds the password: the site calls itself and keeps the outcome.
 *
 * What may be blocking (security plugins, hooks, plugins to suspect) is in Blockers.
 */

namespace Synenia\Connection;

use Synenia\Admin\Admin;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

final class Doctor {

	/** Option with the outcome of the last self-test. */
	const RESULT = 'synenia_connection_check';

	/** Option with when the checks were last run again from Access (Run again). */
	const RAN_OPTION = 'synenia_connection_check_ran';

	/** Error codes of security plugins the self-test can meet => what they mean. */
	const CODES = array(
		'invalid_api_type'                 => 'Kadence Security (Solid Security) does not allow this application password on the REST API: in Users › Profile › Application Passwords it must be enabled for "REST API".',
		'unsupported_http_method'          => 'Kadence Security (Solid Security) marks this application password as read only: in Users › Profile › Application Passwords set its REST API permissions to read and write.',
		'itsec_rest_api_access_restricted' => 'Kadence Security (Solid Security) restricts the REST API: Security › Settings › Advanced › WordPress Tweaks › REST API, choose "Default Access".',
	);

	/** Registers the tiny route the self-test uses to see whether the Authorization header arrives. */
	public static function init(): void {
		add_action(
			'rest_api_init',
			static function () {
				register_rest_route(
					'synenia/v1',
					'/header-check',
					array(
						'methods'             => 'GET',
						'permission_callback' => '__return_true',
						'callback'            => static fn() => array( 'authorization' => self::header_present( $_SERVER ) ), // phpcs:ignore
					)
				);
			}
		);
	}

	/** Whether PHP received an Authorization header. Says only yes or no. Pure. */
	public static function header_present( array $server ): bool {
		foreach ( array( 'HTTP_AUTHORIZATION', 'REDIRECT_HTTP_AUTHORIZATION', 'PHP_AUTH_USER' ) as $key ) {
			if ( isset( $server[ $key ] ) && '' !== $server[ $key ] ) {
				return true;
			}
		}
		return false;
	}

	/**
	 * The rows of the check: label, ok (true, false, or null when it could not be checked), detail.
	 *
	 * @return array[]
	 */
	public static function rows(): array {
		$rows      = array();
		$available = wp_is_application_passwords_available();
		$rows[]    = array(
			'label'  => __( 'Application passwords are allowed on this site', 'synenia' ),
			'way'    => 'key',
			'ok'     => $available,
			'detail' => $available ? '' : Blockers::blocked_by( 'wp_is_application_passwords_available', ! wp_is_application_passwords_supported() ),
		);

		$user = wp_get_current_user();
		if ( $user instanceof \WP_User && $user->exists() ) {
			$for_user = $available && wp_is_application_passwords_available_for_user( $user );
			$rows[]   = array(
				'label'  => __( 'Your user may use them', 'synenia' ),
				'way'    => 'key',
				'ok'     => $for_user,
				'detail' => $for_user ? '' : ( $available ? Blockers::blocked_by( 'wp_is_application_passwords_available_for_user', false ) : __( 'See the row above.', 'synenia' ) ),
			);
		}

		$last = get_option( self::RESULT, array() );
		$last = is_array( $last ) ? $last : array();
		foreach ( array( 'header', 'signin', 'mcp' ) as $key ) {
			$labels = array(
				'header' => __( 'The Authorization header reaches WordPress', 'synenia' ),
				'signin' => __( 'WordPress accepts the password of the access', 'synenia' ),
				'mcp'    => __( 'The MCP server answers that access', 'synenia' ),
			);
			$rows[] = array(
				'label'  => $labels[ $key ],
				'way'    => 'key',
				'ok'     => $last[ $key ]['ok'] ?? null,
				'detail' => isset( $last[ $key ] ) ? (string) ( $last[ $key ]['detail'] ?? '' ) : __( 'Checked when an access is created (Connect Claude).', 'synenia' ),
			);
		}
		if ( OAuth::active() ) {
			$rows = array_merge( $rows, self::oauth_rows() );
		}
		return $rows;
	}

	/**
	 * Runs the checks again, as far as Synenia can without a key: the rows read from WordPress are
	 * read at every view anyway; the answers of the discovery documents, kept for ten minutes, are
	 * forgotten. The three tests with a key keep their last outcome (the key is never stored).
	 */
	public static function run_again(): void {
		delete_transient( 'synenia_oauth_discovery' );
		update_option( self::RAN_OPTION, time(), false );
	}

	/** When the checks last ran: Run again or the self-test of a new key, whichever is later; 0 if never. */
	public static function last_run(): int {
		$last = get_option( self::RESULT, array() );
		return max( (int) get_option( self::RAN_OPTION, 0 ), is_array( $last ) ? (int) ( $last['at'] ?? 0 ) : 0 );
	}

	/**
	 * Whether the address of the site is one claude.ai can call: HTTPS on the standard port. Pure.
	 *
	 * @return string '' when it is, else 'http' or 'port'.
	 */
	public static function public_shape( string $home ): string {
		$parts = parse_url( $home ); // phpcs:ignore WordPress.WP.AlternativeFunctions.parse_url_parse_url
		if ( ! is_array( $parts ) || 'https' !== strtolower( (string) ( $parts['scheme'] ?? '' ) ) ) {
			return 'http';
		}
		return isset( $parts['port'] ) && 443 !== (int) $parts['port'] ? 'port' : '';
	}

	/**
	 * What the answer to a discovery document means. Pure.
	 *
	 * @param int    $status HTTP status, 0 when the request failed.
	 * @param string $body   Response body.
	 * @return bool|null True: served. False: blocked. Null: could not be checked.
	 */
	public static function discovery_ok( int $status, string $body ): ?bool {
		if ( 0 === $status ) {
			return null;
		}
		return 200 === $status && is_array( json_decode( $body, true ) );
	}

	/** The rows about connections from claude.ai (OAuth). The two requests are remembered for ten minutes. */
	private static function oauth_rows(): array {
		$shape = self::public_shape( home_url() );
		$rows  = array(
			array(
				'label'  => __( 'AI apps can reach this address (HTTPS, standard port)', 'synenia' ),
				'way'    => 'oauth',
				'ok'     => '' === $shape,
				'detail' => '' === $shape
					? __( 'Claude and ChatGPT call from the servers of Anthropic and OpenAI: the site must also be reachable from the internet (not a local site, a VPN, or a password in front of the whole site).', 'synenia' )
					: ( 'http' === $shape ? __( 'The site address is not HTTPS: AI apps that sign in connect only over HTTPS.', 'synenia' ) : __( 'The site address has a port: AI apps that sign in connect only on the standard HTTPS port (443).', 'synenia' ) ),
			),
		);
		$cached = get_transient( 'synenia_oauth_discovery' );
		if ( ! is_array( $cached ) ) {
			$cached = array();
			foreach ( array( 'oauth-protected-resource', 'oauth-authorization-server' ) as $doc ) {
				$response       = wp_remote_get( home_url( '/.well-known/' . $doc ), array( 'timeout' => 5, 'sslverify' => false, 'redirection' => 0 ) );
				$cached[ $doc ] = is_wp_error( $response ) ? array( 0, '' ) : array( (int) wp_remote_retrieve_response_code( $response ), (string) wp_remote_retrieve_body( $response ) );
			}
			set_transient( 'synenia_oauth_discovery', $cached, 10 * MINUTE_IN_SECONDS );
		}
		$states = array_map( static fn( array $r ) => self::discovery_ok( (int) $r[0], (string) $r[1] ), $cached );
		$ok     = in_array( false, $states, true ) ? false : ( in_array( null, $states, true ) ? null : true );
		$rows[] = array(
			'label'  => __( 'AI apps find how to sign in (OAuth discovery documents, /.well-known/oauth-…)', 'synenia' ),
			'way'    => 'oauth',
			// Blocked documents are not a failure: claude.ai falls back on addresses Synenia answers (OAuth_Fallback).
			'ok'     => false === $ok ? true : $ok,
			'detail' => true === $ok
				? __( 'Checked from the site itself: also open them from outside, a cache or a firewall can still hide them.', 'synenia' )
				: ( false === $ok
					? __( 'They do not answer: the web server keeps the /.well-known/ folder for itself (common on cPanel, Plesk, SiteGround, OVH and managed hosting) and the request never reaches WordPress. Claude connects all the same: it then falls back on /register, /authorize and /token at the root of the site, which Synenia answers. ChatGPT needs these documents: ask the host to let /.well-known/oauth-… reach WordPress. If you just turned OAuth on, reload this page once.', 'synenia' )
					: __( 'The site could not call itself to check them: open /.well-known/oauth-protected-resource from a browser.', 'synenia' ) ),
		);
		return $rows;
	}

	/**
	 * The site calls itself with a fresh access and keeps what happened. The password is used for
	 * the three requests and never stored.
	 */
	public static function self_test( string $user, #[\SensitiveParameter] string $password ): array {
		$auth   = array( 'Authorization' => 'Basic ' . base64_encode( $user . ':' . $password ) ); // phpcs:ignore
		$common = array(
			'timeout'   => 15,
			'sslverify' => false,
		);
		$result = array( 'at' => time() );

		$header = wp_remote_get( rest_url( 'synenia/v1/header-check' ), $common + array( 'headers' => $auth ) );
		if ( is_wp_error( $header ) ) {
			$unreachable = array(
				'ok'     => null,
				/* translators: %s: error message. */
				'detail' => sprintf( __( 'Could not be checked from here: the site cannot call itself (%s). Try the connection from Claude.', 'synenia' ), $header->get_error_message() ),
			);
			$result['header'] = $unreachable;
			$result['signin'] = $unreachable;
			$result['mcp']    = $unreachable;
			update_option( self::RESULT, $result, false );
			return $result;
		}
		$seen             = json_decode( (string) wp_remote_retrieve_body( $header ), true );
		$arrives          = is_array( $seen ) && ! empty( $seen['authorization'] );
		$result['header'] = array(
			'ok'     => $arrives,
			'detail' => $arrives ? '' : __( 'The server drops the Authorization header before PHP sees it. On Apache add to .htaccess, before the WordPress rules: SetEnvIf Authorization "(.*)" HTTP_AUTHORIZATION=$1', 'synenia' ),
		);

		$me               = wp_remote_get( rest_url( 'wp/v2/users/me' ), $common + array( 'headers' => $auth ) );
		$result['signin'] = self::judge( $me, __( 'WordPress did not sign the access in', 'synenia' ), $arrives );

		$mcp           = wp_remote_post(
			Admin::mcp_url(),
			$common + array(
				'headers' => $auth + array(
					'Content-Type' => 'application/json',
					'Accept'       => 'application/json, text/event-stream',
				),
				'body'    => (string) wp_json_encode(
					array(
						'jsonrpc' => '2.0',
						'id'      => 1,
						'method'  => 'initialize',
						'params'  => array(
							'protocolVersion' => '2025-06-18',
							'capabilities'    => new \stdClass(),
							'clientInfo'      => array(
								'name'    => 'synenia-connection-check',
								'version' => SYNENIA_VERSION,
							),
						),
					)
				),
			)
		);
		$result['mcp'] = self::judge( $mcp, __( 'The MCP server refused the access', 'synenia' ), $arrives );

		update_option( self::RESULT, $result, false );
		return $result;
	}

	/** Reads one answer of the self-test. */
	private static function judge( $response, string $what, bool $header_arrives ): array {
		if ( is_wp_error( $response ) ) {
			return array(
				'ok'     => null,
				'detail' => $response->get_error_message(),
			);
		}
		$status = (int) wp_remote_retrieve_response_code( $response );
		if ( $status >= 200 && $status < 300 ) {
			return array(
				'ok'     => true,
				'detail' => '',
			);
		}
		$body = json_decode( (string) wp_remote_retrieve_body( $response ), true );
		$code = is_array( $body ) ? (string) ( $body['code'] ?? ( $body['error']['message'] ?? '' ) ) : '';
		return array(
			'ok'     => false,
			'detail' => self::explain( $what, $status, $code, $header_arrives ),
		);
	}

	/** What an HTTP answer to the self-test means, in words. Pure. */
	public static function explain( string $what, int $status, string $code, bool $header_arrives ): string {
		$text = $what . ' (HTTP ' . $status . ( '' !== $code ? ', ' . $code : '' ) . ').';
		if ( ! $header_arrives ) {
			return $text . ' ' . 'The Authorization header does not arrive: fix that first.';
		}
		if ( isset( self::CODES[ $code ] ) ) {
			return $text . ' ' . self::CODES[ $code ];
		}
		if ( in_array( $code, array( 'rest_not_logged_in', 'rest_forbidden' ), true ) || 401 === $status ) {
			return $text . ' ' . 'The password arrives but is ignored: a security plugin is turning application passwords off for REST requests. Check Wordfence, Kadence Security (Solid Security) and similar plugins.';
		}
		if ( 403 === $status ) {
			return $text . ' ' . 'A firewall or security plugin is blocking the request.';
		}
		return $text;
	}
}
