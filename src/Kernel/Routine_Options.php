<?php
/**
 * The one place that reads, cleans and saves the options a routine declares. An option is one
 * array: key, type (bool, int, choice, text, link), label, help, default, min, max, unit,
 * choices, settings (a key of Policy\Settings that
 * already holds it) and url (for a link: where it is set). The ones that exist today stay in Policy\Settings, the new ones live in
 * Settings['routines'][routine id][key]. A link stores nothing. A value outside the schema falls
 * back to the default when read, with no error; one sent to save() leaves what is stored as it is.
 * A key not sent means unchanged: a form must send a value for an unchecked checkbox (a hidden 0).
 * A settings binding counts only for a key of BINDABLE (the settings the routines of the Base hold),
 * else the option lives with the routine: an add-on cannot reach another setting (claude.ai, the
 * modules switched off) by naming it.
 */

namespace Synenia\Kernel;

use Synenia\Policy\Settings;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

final class Routine_Options {

	/** The keys of Policy\Settings an option may be bound to: the ones the routines of the Base hold. */
	const BINDABLE = array( 'person_confirms', 'ai_writing', 'retention_days', 'ask_reason', 'ask_request' );

	/**
	 * The options a routine declares: its own, then those of its points. A key declared twice
	 * counts once, the first one. With the registry that holds the routine, what it said when it was
	 * registered (it is not asked again).
	 *
	 * @param Routine_Registry|null $registry The registry of the routine, if it is there.
	 * @return array<string, array>
	 */
	public static function schema( Routine $routine, ?Routine_Registry $registry = null ): array {
		$entry = null !== $registry ? $registry->entry( $routine ) : null;
		if ( null !== $entry ) {
			return self::schema_of( (array) $entry['options'], (array) $entry['points'] );
		}
		return self::schema_of( (array) $routine->options(), (array) $routine->points() );
	}

	/**
	 * The options of a routine from what it declares: those of the whole routine, then those of
	 * its points, by key (the first one counts). Pure.
	 *
	 * @param array   $options The options of the whole routine.
	 * @param array[] $points  Its points, with their options.
	 * @return array<string, array>
	 */
	public static function schema_of( array $options, array $points ): array {
		$all = $options;
		foreach ( $points as $point ) {
			if ( is_array( $point ) && isset( $point['options'] ) && is_array( $point['options'] ) ) {
				$all = array_merge( $all, array_values( $point['options'] ) );
			}
		}
		$schema = array();
		foreach ( $all as $option ) {
			$key = is_array( $option ) && isset( $option['key'] ) && is_string( $option['key'] ) ? $option['key'] : '';
			if ( '' !== $key && ! isset( $schema[ $key ] ) ) {
				$schema[ $key ] = $option;
			}
		}
		return $schema;
	}

	/**
	 * Whether a schema has an option that holds a value (a link holds none): the routine can be set
	 * up on its page (Save) and the list calls it configurable. Pure.
	 *
	 * @param array<string, array> $schema What schema() returns.
	 */
	public static function holds_values( array $schema ): bool {
		foreach ( $schema as $option ) {
			if ( 'link' !== ( $option['type'] ?? '' ) ) {
				return true;
			}
		}
		return false;
	}

	/**
	 * The value of an option: the saved one or the default. Null for a key the routine does not
	 * declare and for a link.
	 *
	 * @return mixed
	 */
	public static function get( Routine $routine, string $key ) {
		$option = self::schema( $routine )[ $key ] ?? null;
		if ( null === $option || 'link' === ( $option['type'] ?? '' ) ) {
			return null;
		}
		$bound = self::bound( $option );
		if ( '' !== $bound ) {
			$saved = Settings::get( $bound );
			return null === $saved ? self::default_of( $option ) : self::clean( $option, $saved );
		}
		$stored = Settings::get( 'routines' );
		$mine   = is_array( $stored ) && isset( $stored[ $routine->id() ] ) && is_array( $stored[ $routine->id() ] ) ? $stored[ $routine->id() ] : array();
		return array_key_exists( $key, $mine ) ? self::clean( $option, $mine[ $key ] ) : self::default_of( $option );
	}

	/**
	 * Cleans what a form or a call sent with the schema of the routine and saves it. The keys the
	 * routine does not declare, the links and the invalid values are dropped; the options not sent stay as they are.
	 *
	 * @param array $raw Key => value.
	 * @return array<string, mixed> The values now saved, for every option that holds one.
	 */
	public static function save( Routine $routine, array $raw ): array {
		$settings = array();
		$mine     = array();
		foreach ( self::schema( $routine ) as $key => $option ) {
			if ( 'link' === ( $option['type'] ?? '' ) || ! array_key_exists( $key, $raw ) ) {
				continue;
			}
			$valid = true;
			$value = self::parse( $option, $raw[ $key ], $valid );
			if ( ! $valid ) {
				continue;
			}
			$bound = self::bound( $option );
			if ( '' !== $bound ) {
				$settings[ $bound ] = $value;
			} else {
				$mine[ $key ] = $value;
			}
		}
		$stored   = Settings::get( 'routines' );
		$routines = is_array( $stored ) ? $stored : array();
		$id       = $routine->id();
		if ( $mine ) {
			$routines[ $id ] = array_merge( isset( $routines[ $id ] ) && is_array( $routines[ $id ] ) ? $routines[ $id ] : array(), $mine );
		}
		Settings::update( $settings + array( 'routines' => $routines ) );

		$saved = array();
		foreach ( self::schema( $routine ) as $key => $option ) {
			if ( 'link' !== ( $option['type'] ?? '' ) ) {
				$saved[ $key ] = self::get( $routine, $key );
			}
		}
		return $saved;
	}

	/**
	 * A value cleaned with the schema of one option, the default when it does not fit. Pure.
	 *
	 * @param array $option Schema of the option.
	 * @param mixed $value  What was sent.
	 * @return mixed
	 */
	public static function clean( array $option, $value ) {
		$valid  = true;
		$result = self::parse( $option, $value, $valid );
		return $valid ? $result : self::default_of( $option );
	}

	/**
	 * Cleans a value and says whether it fitted the schema ($valid false: the result is a stand-in).
	 *
	 * @param array $option Schema of the option.
	 * @param mixed $value  What was sent.
	 * @param bool  $valid  Set to false when the value does not fit.
	 * @return mixed
	 */
	private static function parse( array $option, $value, bool &$valid ) {
		switch ( $option['type'] ?? '' ) {
			case 'bool':
				if ( is_bool( $value ) ) {
					return $value;
				}
				if ( is_scalar( $value ) ) {
					$word = strtolower( trim( (string) $value ) );
					if ( in_array( $word, array( '1', 'true', 'on', 'yes' ), true ) ) {
						return true;
					}
					if ( in_array( $word, array( '0', 'false', 'off', 'no', '' ), true ) ) {
						return false;
					}
				}
				break;
			case 'int':
				$number = null;
				if ( is_int( $value ) ) {
					$number = $value;
				} elseif ( is_float( $value ) && is_finite( $value ) && floor( $value ) === $value ) {
					$number = (int) $value;
				} elseif ( is_string( $value ) ) {
					$found  = filter_var( $value, FILTER_VALIDATE_INT );
					$number = false === $found ? null : $found;
				}
				if ( null !== $number && ( ! isset( $option['min'] ) || $number >= $option['min'] ) && ( ! isset( $option['max'] ) || $number <= $option['max'] ) ) {
					return $number;
				}
				break;
			case 'choice':
				$choices = isset( $option['choices'] ) && is_array( $option['choices'] ) ? array_map( 'strval', array_keys( $option['choices'] ) ) : array();
				if ( ( is_string( $value ) || is_int( $value ) ) && in_array( (string) $value, $choices, true ) ) {
					return (string) $value;
				}
				break;
			case 'text':
				if ( is_scalar( $value ) ) {
					return mb_substr( sanitize_text_field( (string) $value ), 0, 500 );
				}
				break;
		}
		$valid = false;
		return null;
	}

	/** The key of Policy\Settings that holds this option (one of BINDABLE), '' when it lives with the routine. Pure. */
	public static function bound( array $option ): string {
		$key = isset( $option['settings'] ) && is_string( $option['settings'] ) ? $option['settings'] : '';
		return in_array( $key, self::BINDABLE, true ) ? $key : '';
	}

	/** @return mixed */
	private static function default_of( array $option ) {
		return $option['default'] ?? null;
	}
}
