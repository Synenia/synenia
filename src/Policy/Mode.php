<?php
/**
 * The writing switch.
 *
 * Read abilities always work. Writes need one switch, "writing", turned on from the top bar of the
 * Synenia pages by an administrator, with no timer. It is one switch for the whole site: who may do what is
 * decided by the WordPress role of the user (and, later, by the map of the user).
 *
 * The switch comes from, in this order:
 * - the SYNENIA_WRITE_MODE constant in wp-config.php (true = on, false = off, wins over everything);
 * - an action clicked in the back end (run_from_backend): on for that action only;
 * - the stored option (Mode::WRITING_OPTION).
 */

namespace Synenia\Policy;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

final class Mode {

	/** '1' when writing is on; absent when off. */
	const WRITING_OPTION = 'synenia_writing';

	/** The window an AI opened with synenia/writing-on: array( 'until' => timestamp, 'user' => id, 'access' => name ). */
	const AI_OPTION = 'synenia_writing_ai';

	/** Minutes writing stays on when an AI turns it on. */
	const AI_MINUTES = 60;

	/** @var bool True while run_from_backend() runs. */
	private static $backend = false;

	/**
	 * Runs a callback with writing open, then closes it again: for what an administrator clicks in
	 * the back end (undo, redo), which is a person's action and not the AI's. Nothing is stored
	 * and SYNENIA_WRITE_MODE false still wins.
	 *
	 * @return mixed What the callback returns.
	 */
	public static function run_from_backend( callable $callback ) {
		self::$backend = true;
		try {
			return $callback();
		} finally {
			self::$backend = false;
		}
	}

	/**
	 * Where the switch comes from: 'constant' (on), 'backend', 'switch' (the option), 'ai' (the
	 * window an AI opened, while it lasts) or 'off'. Pure: the callers pass what they read.
	 *
	 * @param bool|null $constant SYNENIA_WRITE_MODE, null when not defined.
	 * @param bool      $ai       Whether a window opened by an AI is still running.
	 */
	public static function source_for( ?bool $constant, bool $backend, bool $switch, bool $ai = false ): string {
		if ( null !== $constant ) {
			return $constant ? 'constant' : 'off';
		}
		if ( $backend ) {
			return 'backend';
		}
		if ( $switch ) {
			return 'switch';
		}
		return $ai ? 'ai' : 'off';
	}

	/** Where the switch comes from right now. */
	public static function source(): string {
		$constant = defined( 'SYNENIA_WRITE_MODE' ) ? (bool) SYNENIA_WRITE_MODE : null;
		if ( null !== $constant || self::$backend ) {
			return self::source_for( $constant, self::$backend, false );
		}
		return self::source_for( null, false, self::stored_on(), null !== self::ai_window() );
	}

	/**
	 * The window of an AI, when the stored value is one and it has not ended. Pure.
	 *
	 * @param mixed $stored Value of AI_OPTION.
	 * @return array{until: int, user: int, access: string}|null
	 */
	public static function window( $stored, int $now ): ?array {
		if ( ! is_array( $stored ) || (int) ( $stored['until'] ?? 0 ) <= $now ) {
			return null;
		}
		return array(
			'until'  => (int) $stored['until'],
			'user'   => (int) ( $stored['user'] ?? 0 ),
			'access' => (string) ( $stored['access'] ?? '' ),
		);
	}

	/** The window an AI opened, while it lasts. Nothing is written when it ends: it just stops counting. */
	public static function ai_window(): ?array {
		return self::window( get_option( self::AI_OPTION, null ), time() );
	}

	/**
	 * What the call log keeps for a write allowed by the window of an AI: who opened it and until
	 * when. Pure.
	 */
	public static function ai_grant( array $window ): string {
		return 'ai:' . (int) $window['user'] . ':' . (int) $window['until'];
	}

	/**
	 * Opens the window for AI_MINUTES, in the name of the current user, and records it. The
	 * callers check that the site allows it and that no constant decides.
	 *
	 * @return array{until: int, user: int, access: string}
	 */
	public static function open_by_ai(): array {
		$user   = wp_get_current_user();
		$window = array(
			'until'  => time() + self::AI_MINUTES * MINUTE_IN_SECONDS,
			'user'   => (int) get_current_user_id(),
			'access' => \Synenia\Storage\Caller::app_password(),
		);
		update_option( self::AI_OPTION, $window, false );
		\Synenia\Storage\Call_Log::record_event(
			'writing-on',
			array(
				'by'     => 'ai',
				'user'   => $user instanceof \WP_User ? (string) $user->user_login : '',
				'access' => $window['access'],
				'until'  => gmdate( 'Y-m-d H:i', $window['until'] ) . ' UTC',
			)
		);
		return $window;
	}

	/** Whether writing is on (constant, back end action, then the option). */
	public static function writing(): bool {
		return 'off' !== self::source();
	}

	/**
	 * What allowed a write, for the call log: 'constant', 'backend', 'switch', 'ai:<user>:<until>'
	 * for the window of an AI, or '' when off.
	 */
	public static function grant(): string {
		$source = self::source();
		if ( 'ai' === $source ) {
			$window = self::ai_window();
			return $window ? self::ai_grant( $window ) : '';
		}
		return 'off' === $source ? '' : $source;
	}

	/** Turns the switch on or off, and records it. Off closes the window of an AI too. */
	public static function set_writing( bool $on ): void {
		$was = self::stored_on();
		if ( $on ) {
			update_option( self::WRITING_OPTION, '1', false );
		} else {
			$was = $was || null !== self::ai_window();
			delete_option( self::WRITING_OPTION );
			delete_option( self::AI_OPTION );
		}
		if ( $was !== $on ) {
			\Synenia\Storage\Call_Log::record_event( $on ? 'writing-on' : 'writing-off' );
		}
	}

	/** Alias of set_writing( false ): the smoke scenarios close writing with it. */
	public static function stop(): void {
		self::set_writing( false );
	}

	/** State for the admin screen: writing on or off and where it comes from. */
	public static function state(): array {
		$source = self::source();
		return array(
			'writing' => 'off' === $source ? 'off' : 'on',
			'source'  => $source,
			'window'  => 'ai' === $source ? self::ai_window() : null,
		);
	}

	private static function stored_on(): bool {
		return '1' === get_option( self::WRITING_OPTION, '' );
	}
}
