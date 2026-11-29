<?php
/**
 * The map of a user: what their AI may not do although their WordPress role would allow it.
 *
 * The role is the ceiling (Ability::authorize); the map only takes away. It is a list of areas,
 * each "off" or "read" (read abilities only); an area that is not listed is complete. An area is
 * a Synenia module, with the abilities of the plugin it wraps, or another plugin that registers
 * abilities of its own, named by the prefix of its abilities ("elementor"). The map applies to
 * requests that came in with an application password, that is to an AI: never to what the person
 * does by hand in the back end.
 *
 * This is self-regulation, not security: any administrator may change any map, also their own,
 * and every change is an event in the Log.
 */

namespace Synenia\Policy;

use Synenia\Connection\Passwords;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

final class Map {

	/** User meta: area id => 'off' | 'read'. */
	const META = 'synenia_map';

	const OFF  = 'off';
	const READ = 'read';
	const FULL = 'full';

	/** Option: prefixes of the abilities other plugins registered, as Synenia saw them (some register only on REST requests). */
	const SEEN = 'synenia_seen_areas';

	/** Prefixes that are not areas: Synenia's own abilities go by module, the Adapter only dispatches. */
	const NOT_AREAS = array( 'synenia', 'mcp-adapter' );

	/**
	 * The area of an ability. Pure.
	 *
	 * @param string   $ability   Full ability name.
	 * @param callable $module_of Synenia ability name → module id, '' when it is not Synenia's.
	 * @param array    $wrapped   Original name => Synenia name, for the abilities Synenia wraps.
	 * @param string[] $unmapped  Module ids that are never in a map (Synenia itself).
	 * @return string Area id, '' when the ability belongs to no area.
	 */
	public static function area_of( string $ability, callable $module_of, array $wrapped = array(), array $unmapped = array() ): string {
		$name   = $wrapped[ $ability ] ?? $ability;
		$module = (string) $module_of( $name );
		if ( '' !== $module ) {
			return in_array( $module, $unmapped, true ) ? '' : $module;
		}
		$prefix = strstr( $name, '/', true );
		if ( false === $prefix || in_array( $prefix, self::NOT_AREAS, true ) ) {
			return '';
		}
		return 'core' === $prefix ? 'wordpress' : $prefix;
	}

	/**
	 * What a map says of a call. Pure.
	 *
	 * @param array  $map     Area id => 'off' | 'read'.
	 * @param string $area    Area of the ability, '' when it has none.
	 * @param bool   $is_read Whether the ability only reads.
	 * @return string '' when allowed, else self::OFF or self::READ (the area is read only).
	 */
	public static function decide( array $map, string $area, bool $is_read ): string {
		$level = '' === $area ? self::FULL : ( $map[ $area ] ?? self::FULL );
		if ( self::OFF === $level ) {
			return self::OFF;
		}
		return self::READ === $level && ! $is_read ? self::READ : '';
	}

	/** A map as it is stored: only known levels, only areas that are not complete. Pure. */
	public static function clean( $map ): array {
		$clean = array();
		foreach ( is_array( $map ) ? $map : array() as $area => $level ) {
			$area = (string) preg_replace( '/[^a-z0-9_\-]/', '', strtolower( (string) $area ) );
			if ( '' !== $area && in_array( $level, array( self::OFF, self::READ ), true ) ) {
				$clean[ $area ] = $level;
			}
		}
		ksort( $clean );
		return $clean;
	}

	/** The stored map of a user. */
	public static function of( int $user_id ): array {
		return $user_id > 0 ? self::clean( get_user_meta( $user_id, self::META, true ) ) : array();
	}

	/** Saves the map of a user and records what changed. */
	public static function save( int $user_id, array $map ): void {
		$before = self::of( $user_id );
		$after  = self::clean( $map );
		if ( $before === $after ) {
			return;
		}
		if ( $after ) {
			update_user_meta( $user_id, self::META, $after );
		} else {
			delete_user_meta( $user_id, self::META );
		}
		$user = get_userdata( $user_id );
		\Synenia\Storage\Call_Log::record_event(
			'access-map',
			array(
				'user'   => $user ? (string) $user->user_login : '#' . $user_id,
				'before' => $before ? $before : 'everything',
				'after'  => $after ? $after : 'everything',
			)
		);
	}

	/** The map that applies to this request: the one of the user when an AI is calling, else none. */
	public static function current(): array {
		return Passwords::via_password() ? self::of( (int) get_current_user_id() ) : array();
	}

	/** Area of an ability on this site. */
	public static function area( string $ability ): string {
		static $unmapped = null;
		$registry = \Synenia\Plugin::registry();
		if ( null === $unmapped ) {
			$unmapped = array();
			foreach ( $registry->all_modules() as $module ) {
				if ( $module->locked() ) {
					$unmapped[] = $module->id();
				}
			}
		}
		return self::area_of( $ability, array( $registry, 'module_of' ), $registry->wrapped(), $unmapped );
	}

	/** The refusal for a call the map does not allow, null when it does. */
	public static function refusal( string $ability, bool $is_read, ?array $map = null ): ?\WP_Error {
		$area = self::area( $ability );
		$what = self::decide( $map ?? self::current(), $area, $is_read );
		if ( self::OFF === $what ) {
			return new \WP_Error( 'synenia_area_off', 'The area "' . $area . '" is switched off for this user in Synenia › Access. Tell the user; do not look for another way.', array( 'status' => 403 ) );
		}
		if ( self::READ === $what ) {
			return new \WP_Error( 'synenia_area_read_only', 'The area "' . $area . '" is read only for this user in Synenia › Access: ' . $ability . ' changes something. Tell the user; do not look for another way.', array( 'status' => 403 ) );
		}
		return null;
	}

	/**
	 * The map check of the pipeline. Undo and redo follow the area of the change they act on: who
	 * may not change files does not undo a change to a file either.
	 */
	public static function check( \Synenia\Kernel\Call $call ): ?\WP_Error {
		$map = self::current();
		if ( ! $map ) {
			return null;
		}
		$name = $call->definition->full_name();
		if ( 'synenia/undo-change' === $name ) {
			$origin = self::origin_of_change( (int) ( $call->input['change_id'] ?? 0 ) );
			return '' === $origin ? null : self::refusal( $origin, false, $map );
		}
		return self::refusal( $name, ! \Synenia\Kernel\Risk::writes( $call->definition->risk ), $map );
	}

	/** The ability that made a change, following undo rows back to the change they undid. */
	private static function origin_of_change( int $id ): string {
		$store = \Synenia\Plugin::journal()->store();
		$row   = $id > 0 ? $store->get( $id ) : null;
		for ( $depth = 0; $depth < 20 && is_array( $row ) && 'synenia/undo-change' === ( $row['ability'] ?? '' ) && ! empty( $row['undo_of'] ); $depth++ ) {
			$row = $store->get( (int) $row['undo_of'] );
		}
		return is_array( $row ) ? (string) ( $row['ability'] ?? '' ) : '';
	}

	/**
	 * The areas of this site, for the Access page: id => array( label, kind ), Synenia modules
	 * first, then WordPress and the other plugins that register abilities.
	 *
	 * @return array<string, array{label: string, kind: string}>
	 */
	public static function areas(): array {
		$areas = array();
		foreach ( \Synenia\Plugin::registry()->all_modules() as $module ) {
			if ( ! $module->locked() ) {
				$areas[ $module->id() ] = array(
					'label' => (string) preg_replace( '/^Synenia · /', '', $module->label() ),
					'kind'  => 'synenia',
				);
			}
		}
		$others = array();
		if ( function_exists( 'wp_get_abilities' ) ) {
			foreach ( wp_get_abilities() as $ability ) {
				$area = self::area( (string) $ability->get_name() );
				if ( '' !== $area && ! isset( $areas[ $area ] ) ) {
					$others[ $area ] = array(
						'label' => 'wordpress' === $area ? 'WordPress' : $area,
						'kind'  => 'plugin',
					);
				}
			}
		}
		foreach ( (array) get_option( self::SEEN, array() ) as $area ) {
			if ( is_string( $area ) && '' !== $area && ! isset( $areas[ $area ] ) && ! isset( $others[ $area ] ) ) {
				$others[ $area ] = array(
					'label' => 'wordpress' === $area ? 'WordPress' : $area,
					'kind'  => 'plugin',
				);
			}
		}
		ksort( $others );
		return $areas + $others;
	}

	/** @var string[] Areas of other plugins seen in this request. */
	private static $seen = array();

	/**
	 * Notes the area of an ability another plugin registers; at the end of the request the new
	 * ones are remembered, so the Access page lists also the plugins that register their
	 * abilities only when the request is an MCP or REST one.
	 */
	public static function note( string $ability ): void {
		$prefix = strstr( $ability, '/', true );
		if ( false === $prefix || in_array( $prefix, self::NOT_AREAS, true ) ) {
			return;
		}
		if ( ! self::$seen ) {
			add_action( 'shutdown', array( __CLASS__, 'remember' ) );
		}
		self::$seen[ $prefix ] = true;
	}

	public static function remember(): void {
		$known = array_filter( (array) get_option( self::SEEN, array() ), 'is_string' );
		$new   = array();
		foreach ( array_keys( self::$seen ) as $prefix ) {
			foreach ( wp_get_abilities() as $ability ) {
				if ( 0 === strpos( (string) $ability->get_name(), $prefix . '/' ) ) {
					$area = self::area( (string) $ability->get_name() );
					if ( '' !== $area && ! in_array( $area, $known, true ) ) {
						$new[ $area ] = true;
					}
					break;
				}
			}
		}
		if ( $new ) {
			update_option( self::SEEN, array_values( array_unique( array_merge( $known, array_keys( $new ) ) ) ), false );
		}
	}
}
