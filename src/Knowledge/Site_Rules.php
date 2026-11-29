<?php
/**
 * Rules the site owners write in wp-admin for the agent ("never touch the footer", "images in WebP").
 * They are appended to the core rules and never replace them. The agent cannot change them through
 * Synenia's option abilities: synenia_* options are refused there. As a second line, during a Synenia
 * call or any request of the agent user, update_option(), add_option() and delete_option() on this
 * exact option name leave it as it was. That second line stops mistakes, not PHP code written to
 * get around it (Pro level: another spelling of the name, removing these hooks, a direct database
 * write, code run by an add-on). Cleaned when saved and when read.
 */

namespace Synenia\Knowledge;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

final class Site_Rules {

	const OPTION     = 'synenia_site_rules';
	const MAX_RULES  = 20;
	const MAX_LENGTH = 300;

	/** @var mixed Value stored before a delete_option() in a call; false when there was none. */
	private static $removed = false;

	/** @var bool Set while the rules are being put back, so that the guard lets that write through. */
	private static $restoring = false;

	/**
	 * Keeps the rules as they are while an ability runs (one that runs code included) and for the agent
	 * user. Core applies sanitize_option_{option} in add_option() and update_option(),
	 * pre_update_option_{option} in update_option(), and fires delete_option before the delete and
	 * deleted_option after it.
	 */
	public static function init(): void {
		add_filter(
			'pre_update_option_' . self::OPTION,
			static fn( $value, $old_value ) => self::guard( $value, $old_value, self::in_call() ),
			10,
			2
		);
		add_filter(
			'sanitize_option_' . self::OPTION,
			static fn( $value ) => self::keep( $value, get_option( self::OPTION, false ), self::in_call() && ! self::$restoring ),
			10,
			1
		);
		add_action(
			'delete_option',
			static function ( $option ) {
				self::$removed = self::OPTION === $option && self::in_call() ? get_option( self::OPTION, false ) : false;
			}
		);
		add_action(
			'deleted_option',
			static function ( $option ) {
				if ( self::OPTION !== $option || false === self::$removed ) {
					return;
				}
				$stored          = self::$removed;
				self::$removed   = false;
				self::$restoring = true;
				try {
					add_option( self::OPTION, $stored, '', false );
				} finally {
					self::$restoring = false;
				}
			}
		);
	}

	/** Whether the code running is a Synenia call or a request that came in with an application password (an AI). */
	private static function in_call(): bool {
		return null !== \Synenia\Kernel\Pipeline::current() || \Synenia\Connection\Passwords::via_password();
	}

	/**
	 * What an add_option() in a call stores: what was there (nothing changes), or an empty list,
	 * which all() reads as "no rules", when nothing was stored.
	 *
	 * @param mixed $value  Value being added.
	 * @param mixed $stored Stored value (false when missing).
	 * @return mixed
	 */
	public static function keep( $value, $stored, bool $in_call ) {
		if ( ! $in_call ) {
			return $value;
		}
		return false === $stored ? array() : $stored;
	}

	/**
	 * The value to save: the old one during a Synenia call, so update_option() changes nothing
	 * (and does not create the option). Direct database writes are not covered.
	 *
	 * @param mixed $value     New value.
	 * @param mixed $old_value Stored value (false when missing).
	 * @return mixed
	 */
	public static function guard( $value, $old_value, bool $in_call ) {
		return $in_call ? $old_value : $value;
	}

	/**
	 * One rule per line (or a list), cleaned: no tags or control characters, one line each,
	 * list markers dropped, at most MAX_LENGTH characters, no duplicates, at most MAX_RULES.
	 *
	 * @param string|array $raw Text from the form or the stored list.
	 * @return string[]
	 */
	public static function sanitize( $raw ): array {
		$lines = is_array( $raw ) ? $raw : preg_split( '/\R/u', (string) $raw );
		$clean = array();
		foreach ( (array) $lines as $line ) {
			if ( ! is_string( $line ) ) {
				continue;
			}
			$line = wp_strip_all_tags( (string) preg_replace( '#<(script|style)\b[^>]*>.*?</\1\s*>#isu', ' ', $line ) );
			$line = (string) preg_replace( '/[\x00-\x1F\x7F]+/u', ' ', $line );
			$line = (string) preg_replace( '/\s+/u', ' ', $line );
			$line = trim( (string) preg_replace( '/^\s*(?:[-*•]|\d+[.)])\s+/u', '', $line ) );
			if ( '' === $line ) {
				continue;
			}
			if ( mb_strlen( $line ) > self::MAX_LENGTH ) {
				$line = rtrim( mb_substr( $line, 0, self::MAX_LENGTH - 1 ) ) . '…';
			}
			if ( in_array( $line, $clean, true ) ) {
				continue;
			}
			$clean[] = $line;
			if ( count( $clean ) >= self::MAX_RULES ) {
				break;
			}
		}
		return $clean;
	}

	/** @return string[] */
	public static function all(): array {
		$stored = get_option( self::OPTION, array() );
		return self::sanitize( is_array( $stored ) ? $stored : array() );
	}

	/**
	 * Saves the rules from the form text; an empty text removes them.
	 *
	 * @return string[] The rules as saved.
	 */
	public static function save( string $text ): array {
		if ( self::in_call() ) {
			return self::all();
		}
		$rules = self::sanitize( $text );
		if ( array() === $rules ) {
			delete_option( self::OPTION );
		} else {
			update_option( self::OPTION, $rules, false );
		}
		return $rules;
	}
}
