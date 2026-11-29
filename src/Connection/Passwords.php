<?php
/**
 * The accesses: application passwords Synenia created with Connect Claude, each on the WordPress
 * user of the person who uses it.
 *
 * Synenia keeps the list of the ids (never the passwords). A password in the list works only on
 * the MCP routes (Policy\Guard): the AI that holds it cannot go round Synenia through the REST API.
 * Passwords people create themselves in their WordPress profile are not in the list.
 */

namespace Synenia\Connection;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

final class Passwords {

	/** Option: id of the application password => id of its user. */
	const OPTION = 'synenia_passwords';

	/** The shared user of the versions before 0.20: its passwords are adopted, nothing else. */
	const LEGACY_USER = 'synenia-agent';

	/** Id of the application password this request signed in with, or null. */
	public static function current_id(): ?string {
		$id = function_exists( 'rest_get_authenticated_app_password' ) ? rest_get_authenticated_app_password() : null;
		if ( is_string( $id ) && '' !== $id ) {
			return $id;
		}
		// claude.ai: a token that stands for an application password (Connection\OAuth).
		$oauth = OAuth::current();
		return $oauth ? $oauth['id'] : null;
	}

	/**
	 * The user the access of this request belongs to. With a token it is known before WordPress
	 * has a current user.
	 */
	public static function current_user_id(): int {
		$oauth = OAuth::current();
		return $oauth ? (int) $oauth['user'] : (int) get_current_user_id();
	}

	/** @var bool True while revoke() deletes a password itself. */
	private static $revoking = false;

	public static function revoking(): bool {
		return self::$revoking;
	}

	/** Whether this request signed in with an application password: that is how an AI comes in. */
	public static function via_password(): bool {
		return null !== self::current_id();
	}

	/** @return array<string, int> Clean list: password id => user id. */
	public static function ids(): array {
		$stored = get_option( self::OPTION, array() );
		$clean  = array();
		foreach ( is_array( $stored ) ? $stored : array() as $id => $user ) {
			if ( is_string( $id ) && '' !== $id && (int) $user > 0 ) {
				$clean[ $id ] = (int) $user;
			}
		}
		return $clean;
	}

	/** Whether a password id is one Synenia created. Pure. */
	public static function known( array $ids, ?string $id ): bool {
		return null !== $id && '' !== $id && isset( $ids[ $id ] );
	}

	public static function is_ours( ?string $id ): bool {
		return self::known( self::ids(), $id );
	}

	public static function add( string $id, int $user ): void {
		$ids        = self::ids();
		$ids[ $id ] = $user;
		update_option( self::OPTION, $ids, false );
	}

	public static function remove( string $id ): void {
		$ids = self::ids();
		unset( $ids[ $id ] );
		update_option( self::OPTION, $ids, false );
	}

	/**
	 * The accesses that still exist, for the admin page. Ids whose password or user is gone are
	 * dropped from the list on the way.
	 *
	 * @return array[] id, user_id, user, name, created, last_used, oauth.
	 */
	public static function all(): array {
		if ( ! class_exists( '\WP_Application_Passwords' ) ) {
			return array();
		}
		$ids  = self::ids();
		$rows = array();
		$gone = false;
		foreach ( $ids as $id => $user_id ) {
			$user = get_userdata( $user_id );
			$item = $user ? \WP_Application_Passwords::get_user_application_password( $user_id, $id ) : null;
			if ( ! $user || ! is_array( $item ) ) {
				unset( $ids[ $id ] );
				$gone = true;
				continue;
			}
			$rows[] = array(
				'id'        => $id,
				'user_id'   => $user_id,
				'user'      => (string) $user->user_login,
				'name'      => (string) ( $item['name'] ?? '' ),
				'created'   => (int) ( $item['created'] ?? 0 ),
				'last_used' => $item['last_used'] ?? null,
				'oauth'     => OAuth::is_oauth_item( $item ),
				'client'    => (string) ( $item['app_id'] ?? '' ),
			);
		}
		if ( $gone ) {
			update_option( self::OPTION, $ids, false );
		}
		return $rows;
	}

	/** One access by id, or null. */
	public static function get( string $id ): ?array {
		foreach ( self::all() as $row ) {
			if ( $row['id'] === $id ) {
				return $row;
			}
		}
		return null;
	}

	/**
	 * Creates an access on a user. The plain password is returned once and never stored.
	 *
	 * @return array{0: string, 1: array}|\WP_Error Password and its item.
	 */
	public static function create( \WP_User $user, string $name ) {
		if ( ! wp_is_application_passwords_available_for_user( $user ) ) {
			return new \WP_Error( 'synenia_no_app_passwords', 'Application passwords are not available for this user.' );
		}
		$name    = '' !== trim( $name ) ? mb_substr( trim( $name ), 0, 60 ) : 'Claude ' . gmdate( 'Y-m-d H:i' );
		$created = \WP_Application_Passwords::create_new_application_password( $user->ID, array( 'name' => $name ) );
		if ( is_wp_error( $created ) ) {
			return $created;
		}
		self::add( (string) $created[1]['uuid'], (int) $user->ID );
		return $created;
	}

	/** Revokes an access. Returns its row as it was, or null when it is not one of Synenia's. */
	public static function revoke( string $id ): ?array {
		$row = self::get( $id );
		if ( ! $row ) {
			return null;
		}
		self::$revoking = true;
		try {
			\WP_Application_Passwords::delete_application_password( $row['user_id'], $id );
		} finally {
			self::$revoking = false;
		}
		self::remove( $id );
		return $row;
	}

	/**
	 * Upgrade from the shared agent user: its passwords become accesses of the list, so they keep
	 * working and stay limited to MCP. Returns how many were adopted.
	 */
	public static function adopt_legacy(): int {
		$user = get_user_by( 'login', self::LEGACY_USER );
		if ( ! $user || ! class_exists( '\WP_Application_Passwords' ) ) {
			return 0;
		}
		$ids   = self::ids();
		$count = 0;
		foreach ( \WP_Application_Passwords::get_user_application_passwords( $user->ID ) as $item ) {
			$id = (string) ( $item['uuid'] ?? '' );
			if ( '' !== $id && ! isset( $ids[ $id ] ) ) {
				$ids[ $id ] = (int) $user->ID;
				++$count;
			}
		}
		if ( $count ) {
			update_option( self::OPTION, $ids, false );
		}
		return $count;
	}
}
