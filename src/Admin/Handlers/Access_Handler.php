<?php
/**
 * Access page: creating a connection key, disconnecting, turning sign-in (OAuth) on, running the
 * checks again, removing the limits of a person. Changing the permissions of a person is Synenia Pro's (Pro\Admin\Access_Map).
 */

namespace Synenia\Admin\Handlers;

use Synenia\Admin\Admin;
use Synenia\Connection\OAuth;
use Synenia\Policy\Settings;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

final class Access_Handler implements Handler {

	public static function actions(): array {
		return array(
			'agent' => 'handle_agent',
			'start_close' => 'handle_start_close',
			'start_hide' => 'handle_start_hide',
			'start_show' => 'handle_start_show',
			'access_revoke' => 'handle_access_revoke',
			'access_oauth_on' => 'handle_access_oauth_on',
			'access_map_clear' => 'handle_access_map_clear',
			'access_checks_run' => 'handle_access_checks_run',
			'preview_revoke' => 'handle_preview_revoke',
			'preview_revoke_all' => 'handle_preview_revoke_all',
		);
	}

	public static function messages(): array {
		return array(
			'agent' => array( __( 'Key created. Paste it in your AI app now: it will not be shown again.', 'synenia' ), false ),
			'agent_failed' => array( __( 'Could not create the key: this site does not allow application passwords. The Checks on this page say what is blocking them.', 'synenia' ), true ),
			'access_revoked' => array( __( 'Disconnected: that AI app can no longer reach this site.', 'synenia' ), false ),
			'oauth_on' => array( __( 'Sign-in is on. People can now connect by signing in with WordPress.', 'synenia' ), false ),
			'checks_run' => array( __( 'Checks run again.', 'synenia' ), false ),
			'preview_revoked' => array( __( 'Preview link closed: it no longer opens the draft.', 'synenia' ), false ),
			'map_cleared' => array( __( 'Limits removed. This person\'s AI can use everything their role allows.', 'synenia' ), false ),
		);
	}

	/** Connection key: a new application password, always for the user who clicked, never for someone else. */
	public static function handle_agent( array $post ): string {
		if ( ! self::own_key( $post, get_current_user_id() ) ) {
			return 'forbidden';
		}
		return Admin::create_access( sanitize_text_field( (string) ( $post['access_name'] ?? '' ) ) ) ? 'agent' : 'agent_failed';
	}

	/**
	 * Whether a request for a key is for the user who sends it: logged in, and no user_id of
	 * another user (a request that names one is refused, not ignored). Pure.
	 */
	public static function own_key( array $post, int $current ): bool {
		if ( $current <= 0 ) {
			return false;
		}
		return ! isset( $post['user_id'] ) || '' === (string) $post['user_id'] || (int) $post['user_id'] === $current;
	}

	/** Disconnects one connection. */
	public static function handle_access_revoke( array $post ): string {
		$row = \Synenia\Connection\Passwords::revoke( sanitize_text_field( (string) ( $post['access_id'] ?? '' ) ) );
		if ( ! $row ) {
			return 'forbidden';
		}
		\Synenia\Storage\Call_Log::record_event( 'access-revoked', array( 'access' => $row['name'], 'user' => $row['user'] ) );
		return 'access_revoked';
	}

	/** Revokes one preview link of a draft (#132), by the sha256 of its token. */
	public static function handle_preview_revoke( array $post ): string {
		if ( ! \Synenia\Policy\Access::can_manage() ) {
			return 'forbidden';
		}
		$link = \Synenia\Modules\Content\Preview::revoke( preg_replace( '/[^a-f0-9]/', '', (string) ( $post['preview_id'] ?? '' ) ) );
		if ( ! $link ) {
			return 'forbidden';
		}
		\Synenia\Storage\Call_Log::record_event( 'preview-link-revoked', array( 'post' => (int) $link['post'] ) );
		return 'preview_revoked';
	}

	/** Revokes every preview link of drafts (#132). */
	public static function handle_preview_revoke_all( array $post ): string {
		unset( $post );
		if ( ! \Synenia\Policy\Access::can_manage() ) {
			return 'forbidden';
		}
		\Synenia\Storage\Call_Log::record_event( 'preview-links-revoked', array( 'links' => \Synenia\Modules\Content\Preview::revoke_all() ) );
		return 'preview_revoked';
	}

	/**
	 * Turns sign-in on from the Access page: the same setting, the same refresh and the same events
	 * as Settings › claude.ai & writing (Settings_Handler::handle_settings_access), nothing else.
	 */
	public static function handle_access_oauth_on( array $post ): string {
		unset( $post );
		if ( ! \Synenia\Policy\Access::can_manage() || ! OAuth::available() ) {
			return 'forbidden';
		}
		$before = Settings::all();
		$after  = Settings::update(
			array(
				'oauth'     => true,
				'oauth_off' => false,
			)
		);
		if ( $before['oauth_off'] !== $after['oauth_off'] ) {
			delete_option( 'rewrite_rules' );
			\Synenia\Storage\Call_Log::record_event( 'oauth-off-setting', array( 'state' => 'off' ) );
		}
		if ( $before['oauth'] !== $after['oauth'] || $before['oauth_off'] !== $after['oauth_off'] ) {
			// The OAuth pages are rewrite rules: they are written at the next request.
			OAuth::refresh_routes();
			delete_transient( 'synenia_oauth_discovery' );
		}
		if ( $before['oauth'] !== $after['oauth'] ) {
			\Synenia\Storage\Call_Log::record_event( 'oauth-setting', array( 'state' => 'on' ) );
		}
		return 'oauth_on';
	}

	/** Runs the checks of Access again (Doctor::run_again): what Synenia can test without a key. */
	public static function handle_access_checks_run( array $post ): string {
		unset( $post );
		if ( ! \Synenia\Policy\Access::can_manage() ) {
			return 'forbidden';
		}
		\Synenia\Connection\Doctor::run_again();
		return 'checks_run';
	}

	/** Removes every limit of a person. Works on any level: a saved map always applies, and anyone may lift it. */
	public static function handle_access_map_clear( array $post ): string {
		if ( ! \Synenia\Policy\Access::can_manage() ) { // #79: the check of the handler, not only the one of the dispatch.
			return 'forbidden';
		}
		$user = get_userdata( (int) ( $post['user_id'] ?? 0 ) );
		if ( ! $user ) {
			return 'forbidden';
		}
		\Synenia\Policy\Map::save( (int) $user->ID, array() ); // Records the change in the Log.
		return 'map_cleared';
	}

	/** The notice of the guided start on the Plugins page, closed by this administrator. */
	public static function handle_start_close( array $post ): string {
		return \Synenia\Admin\Start::close();
	}

	/** "Don't show again" on the guide at the top of Access. */
	public static function handle_start_hide( array $post ): string {
		return \Synenia\Admin\Start::hide();
	}

	/** The guide on top of Access again. */
	public static function handle_start_show( array $post ): string {
		return \Synenia\Admin\Start::show();
	}
}
