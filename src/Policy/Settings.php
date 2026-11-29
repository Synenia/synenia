<?php
/**
 * Synenia settings, one option with defaults. Most only turn things off or tune the back end.
 * Two of them open something (PROTECTED: an AI may turn writing on, claude.ai may connect): they
 * are changed from the back end only. While an AI is calling, update_option() leaves them as
 * they were; like the guard of Knowledge\Site_Rules, this stops mistakes, not PHP code written
 * to get around it.
 */

namespace Synenia\Policy;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

final class Settings {

	const OPTION = 'synenia_settings';

	/** Settings that open access: an AI cannot change them. */
	const PROTECTED = array( 'ai_writing', 'oauth', 'oauth_chatgpt', 'oauth_off', 'person_confirms' );

	/** Lists that open access the same way: the content types Synenia may edit. */
	const PROTECTED_LISTS = array( 'content_types' );

	/**
	 * Options of the routines that open access the same way when they are off: routine id => keys,
	 * saved in Settings['routines'][id][key] (the confirmations of PHP of Confirmation).
	 */
	const PROTECTED_ROUTINE_OPTIONS = array( 'confirmation' => array( 'ask_run_php', 'ask_write_php' ) );

	public static function init(): void {
		add_filter(
			'pre_update_option_' . self::OPTION,
			static function ( $value, $old_value ) {
				$kept = self::keep_protected( $value, $old_value, \Synenia\Connection\Passwords::via_password() || null !== \Synenia\Kernel\Pipeline::current() );
				if ( $kept !== $value ) {
					\Synenia\Storage\Call_Log::record_event( 'settings-guarded', array( 'settings' => implode( ', ', array_merge( self::PROTECTED, self::PROTECTED_LISTS, self::protected_routine_names() ) ) ) );
				}
				return $kept;
			},
			10,
			2
		);
	}

	/** The protected options of the routines, named by their path: "routines.confirmation.ask_run_php". */
	public static function protected_routine_names(): array {
		$out = array();
		foreach ( self::PROTECTED_ROUTINE_OPTIONS as $id => $keys ) {
			foreach ( $keys as $key ) {
				$out[] = 'routines.' . $id . '.' . $key;
			}
		}
		return $out;
	}

	/**
	 * The value to save: with the protected settings as they were when an AI is calling. Pure.
	 * A protected option of a routine is put back exactly as it was stored (or left unsaved, so its
	 * default counts), whatever shape the new value gives to the routines; the other options of the
	 * routines keep what was sent.
	 *
	 * @param mixed $value     New value.
	 * @param mixed $old_value Stored value.
	 * @return mixed
	 */
	public static function keep_protected( $value, $old_value, bool $from_ai ) {
		if ( ! $from_ai || ! is_array( $value ) ) {
			return $value;
		}
		$old = is_array( $old_value ) ? $old_value : array();
		foreach ( self::PROTECTED as $key ) {
			if ( ! empty( $value[ $key ] ) !== ! empty( $old[ $key ] ) ) {
				$value[ $key ] = ! empty( $old[ $key ] );
			}
		}
		foreach ( self::PROTECTED_LISTS as $key ) {
			$before = isset( $old[ $key ] ) && is_array( $old[ $key ] ) ? $old[ $key ] : array();
			$after  = isset( $value[ $key ] ) && is_array( $value[ $key ] ) ? $value[ $key ] : array();
			if ( $after !== $before ) {
				$value[ $key ] = $before;
			}
		}
		foreach ( self::PROTECTED_ROUTINE_OPTIONS as $id => $keys ) {
			$was = isset( $old['routines'][ $id ] ) && is_array( $old['routines'][ $id ] ) ? $old['routines'][ $id ] : array();
			$is  = isset( $value['routines'][ $id ] ) && is_array( $value['routines'][ $id ] ) ? $value['routines'][ $id ] : array();
			foreach ( $keys as $key ) {
				$kept = array_key_exists( $key, $was );
				if ( $kept === array_key_exists( $key, $is ) && ( ! $kept || $was[ $key ] === $is[ $key ] ) ) {
					continue;
				}
				if ( ! isset( $value['routines'] ) || ! is_array( $value['routines'] ) ) {
					$value['routines'] = array();
				}
				if ( ! isset( $value['routines'][ $id ] ) || ! is_array( $value['routines'][ $id ] ) ) {
					$value['routines'][ $id ] = array();
				}
				if ( $kept ) {
					$value['routines'][ $id ][ $key ] = $was[ $key ];
				} else {
					unset( $value['routines'][ $id ][ $key ] );
				}
			}
		}
		return $value;
	}

	public static function defaults(): array {
		return array(
			'ask_reason'         => false,
			// The AI is asked to say, in one sentence, what the user asked for (shown in MCP Activity).
			'ask_request'        => true,
			'retention_days'     => 90,
			'uninstall'          => array(
				'journal' => true,
				'log'     => true,
				'agent'   => true,
				'snippets' => true,
			),
			// An AI may turn writing on for a while (synenia/writing-on). Off unless the site says so.
			'ai_writing'         => false,
			// Changes that need confirmation are approved by the person in their program; confirm=true from an AI is refused.
			'person_confirms'    => false,
			// claude.ai may connect with OAuth. Off unless the site says so.
			'oauth'              => false,
			'oauth_chatgpt'      => false, // ChatGPT signs in too (reopened #1): off by default.
			// No OAuth at all on this site, also when another plugin carries the library and starts it.
			'oauth_off'          => false,
			'disabled_modules'   => array(),
			'disabled_abilities' => array(),
			// Pages the Site check routine reads after a change, besides the home page.
			'check_pages'        => array(),
			// Content types of other plugins and themes the content abilities may edit, besides pages and posts.
			'content_types'      => array(),
			// Whether an administrator has looked at that list (the reminder on the Synenia pages stops).
			'content_types_seen' => array(),
			// Options of the routines that no setting above holds: routine id => key => value
			// (Kernel\Routine_Options cleans each one with the schema of its routine).
			'routines'           => array(),
		);
	}

	public static function sanitize( array $raw ): array {
		$clean = self::defaults();
		if ( array_key_exists( 'ask_reason', $raw ) ) {
			$clean['ask_reason'] = (bool) $raw['ask_reason'];
		}
		if ( array_key_exists( 'ask_request', $raw ) ) {
			$clean['ask_request'] = (bool) $raw['ask_request'];
		}
		foreach ( array( 'ai_writing', 'oauth', 'oauth_chatgpt', 'oauth_off', 'person_confirms' ) as $flag ) {
			if ( array_key_exists( $flag, $raw ) ) {
				$clean[ $flag ] = (bool) $raw[ $flag ];
			}
		}
		if ( isset( $raw['retention_days'] ) && is_numeric( $raw['retention_days'] ) ) {
			$days                    = (int) $raw['retention_days'];
			$clean['retention_days'] = ( $days >= 7 && $days <= 3650 ) ? $days : 90;
		}
		if ( isset( $raw['uninstall'] ) && is_array( $raw['uninstall'] ) ) {
			foreach ( array_keys( $clean['uninstall'] ) as $key ) {
				if ( array_key_exists( $key, $raw['uninstall'] ) ) {
					$clean['uninstall'][ $key ] = (bool) $raw['uninstall'][ $key ];
				}
			}
		}
		foreach ( array( 'disabled_modules', 'disabled_abilities' ) as $key ) {
			if ( isset( $raw[ $key ] ) && is_array( $raw[ $key ] ) ) {
				$clean[ $key ] = array_values( array_unique( array_filter( $raw[ $key ], 'is_string' ) ) );
			}
		}
		if ( isset( $raw['content_types'] ) && is_array( $raw['content_types'] ) ) {
			$clean['content_types'] = array_values( array_unique( array_filter( array_map( static fn( $type ) => is_string( $type ) ? sanitize_key( $type ) : '', $raw['content_types'] ) ) ) );
		}
		if ( array_key_exists( 'content_types_seen', $raw ) ) {
			// The content types already seen in Settings › Content types (issue #15). True is the
			// flag of before 1.1 ("an administrator has looked"): Content_Types_Notice turns it into
			// the types of that moment.
			$seen                        = $raw['content_types_seen'];
			$clean['content_types_seen'] = true === $seen ? true : ( is_array( $seen ) ? array_values( array_unique( array_filter( array_map( static fn( $type ) => is_string( $type ) ? (string) preg_replace( '/[^a-z0-9_\-]/', '', strtolower( $type ) ) : '', $seen ) ) ) ) : array() );
		}
		if ( isset( $raw['check_pages'] ) ) {
			$clean['check_pages'] = \Synenia\Kernel\Routines::clean_pages( $raw['check_pages'] );
		}
		if ( isset( $raw['routines'] ) && is_array( $raw['routines'] ) ) {
			$clean['routines'] = self::clean_routines( $raw['routines'] );
		}
		return $clean;
	}

	/**
	 * The shape of the routines setting: ids to arrays of values, nothing else (no objects). The
	 * value of each option is cleaned by Routine_Options before it reaches here.
	 *
	 * @param array $raw Routine id => key => value.
	 * @return array<string, array>
	 */
	private static function clean_routines( array $raw ): array {
		$out = array();
		foreach ( $raw as $id => $options ) {
			if ( ! is_array( $options ) ) {
				continue;
			}
			$out[ (string) $id ] = self::plain( $options );
		}
		return $out;
	}

	/** An array with only scalars and arrays inside, at any depth. */
	private static function plain( array $values ): array {
		$out = array();
		foreach ( $values as $key => $value ) {
			if ( is_array( $value ) ) {
				$out[ $key ] = self::plain( $value );
			} elseif ( is_scalar( $value ) ) {
				$out[ $key ] = $value;
			}
		}
		return $out;
	}

	public static function all(): array {
		$stored = get_option( self::OPTION, array() );
		return self::sanitize( is_array( $stored ) ? $stored : array() );
	}

	/** @return mixed */
	public static function get( string $key ) {
		return self::all()[ $key ] ?? null;
	}

	public static function update( array $values ): array {
		$clean = self::sanitize( array_merge( self::all(), $values ) );
		update_option( self::OPTION, $clean, false );
		return $clean;
	}
}
