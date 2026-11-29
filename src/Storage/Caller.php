<?php
/**
 * Who is calling, for the call log: the MCP client program (the name it gives when the session
 * opens) and the application password used to sign in. All agents share the limited agent user;
 * these two tell them apart.
 */

namespace Synenia\Storage;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

final class Caller {

	/** How long the client name of an MCP session is remembered. */
	const TTL = WEEK_IN_SECONDS;

	/** @var string|null */
	private static $client = null;

	/** @var string|null */
	private static $app_password = null;

	/** Called when a session opens (initialize): later requests of the session find the name. */
	public static function remember_client( string $session, string $client ): void {
		if ( '' === $client ) {
			return;
		}
		self::$client = $client;
		// Clients on protocol 2026-07-28 send it on every request: write only when it changes.
		if ( '' !== $session && get_transient( self::key( $session ) ) !== $client ) {
			set_transient( self::key( $session ), $client, self::TTL );
		}
	}

	/** Client program of the current MCP session, e.g. "claude-code 2.1.3"; '' if unknown. */
	public static function client(): string {
		if ( null === self::$client ) {
			$session      = self::session();
			$name         = '' !== $session ? get_transient( self::key( $session ) ) : '';
			self::$client = is_string( $name ) ? $name : '';
		}
		return self::$client;
	}

	/** Name of the application password of the current request; '' for other sign-ins. */
	public static function app_password(): string {
		if ( null !== self::$app_password ) {
			return self::$app_password;
		}
		$uuid = \Synenia\Connection\Passwords::current_id();
		if ( ! $uuid || ! class_exists( '\WP_Application_Passwords' ) ) {
			return '';
		}
		$item               = \WP_Application_Passwords::get_user_application_password( \Synenia\Connection\Passwords::current_user_id(), (string) $uuid );
		self::$app_password = is_array( $item ) && isset( $item['name'] ) ? mb_substr( (string) $item['name'], 0, 100 ) : '';
		return self::$app_password;
	}

	/** @var string What the AI said, in this request, that the user asked for. */
	private static $request = '';

	/** Kept for the rows written in this request. */
	public static function remember_request( string $text ): void {
		self::$request = $text;
	}

	public static function request(): string {
		return self::$request;
	}

	/**
	 * The MCP session of the request. Clients on protocol 2026-07-28 have no sessions: their calls
	 * get a stand-in that groups the work of one access with one program in one day, so the
	 * journal can still show and filter "what was done together".
	 */
	public static function session(): string {
		$id = isset( $_SERVER['HTTP_MCP_SESSION_ID'] ) ? sanitize_text_field( wp_unslash( $_SERVER['HTTP_MCP_SESSION_ID'] ) ) : '';
		if ( '' !== $id ) {
			return mb_substr( $id, 0, 64 );
		}
		$access = \Synenia\Connection\Passwords::current_id();
		if ( null === $access ) {
			return '';
		}
		return self::stand_in( \Synenia\Connection\Passwords::current_user_id(), $access, (string) self::$client, gmdate( 'Y-m-d' ) );
	}

	/** The stand-in of a session: the same for one user, access, program and day. Pure. */
	public static function stand_in( int $user, string $access, string $client, string $day ): string {
		return 'day-' . substr( hash( 'sha256', $user . '|' . $access . '|' . $client . '|' . $day ), 0, 16 );
	}

	private static function key( string $session ): string {
		return 'synenia_mcp_client_' . md5( $session );
	}
}
