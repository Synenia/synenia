<?php
/**
 * Option abilities: get, list, set, delete.
 */

namespace Synenia\Modules\Options;

use Synenia\Output\Export;
use Synenia\Output\Scrubber;

use WP_Error;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

final class Options {

	/** Autoload values that mean "loaded on every request" (WordPress 6.6+ and older). */
	const AUTOLOAD_ON = array( 'yes', 'on', 'auto-on', 'auto' );

	/**
	 * Options the agent cannot change through set-option / delete-option. The name is compared the
	 * way the database compares it: "SYNENIA_Settings" or "synenia_séttings " are the same row as
	 * "synenia_settings". A name that cannot be reduced to plain ASCII is refused too.
	 */
	/** Options that switch the PHP the site loads: the active plugins and the theme. */
	const LOADS_PHP = array( 'active_plugins', 'active_sitewide_plugins', 'template', 'stylesheet', 'template_root', 'stylesheet_root' );

	/** Options that decide who has which capabilities and who can register: changed only from wp-admin. */
	const USERS = array( 'default_role', 'users_can_register' );

	public static function is_protected( string $name ): bool {
		$key = self::canonical( $name );
		return null === $key || 0 === strpos( $key, 'synenia_' ) || in_array( $key, self::LOADS_PHP, true ) || self::is_users( $key );
	}

	/** The roles ({prefix}user_roles, one per site on a network), the default role and registration. Pure. */
	private static function is_users( string $key ): bool {
		return in_array( $key, self::USERS, true ) || 'user_roles' === substr( $key, -10 );
	}

	/**
	 * The refusal for a protected option, with the tool that does the job where one exists.
	 *
	 * @param string $verb "changed" or "deleted".
	 */
	public static function refusal( string $name, string $verb ): string {
		$key  = (string) self::canonical( $name );
		$text = 'This option cannot be ' . $verb . ' here: ' . $name;
		if ( 0 === strpos( $key, 'active' ) ) {
			return $text . '. Use synenia/activate-plugin or synenia/deactivate-plugin.';
		}
		if ( in_array( $key, array( 'template', 'stylesheet', 'template_root', 'stylesheet_root' ), true ) ) {
			return $text . '. It switches the theme, which changes the PHP the site loads: Synenia has no tool that switches themes. Ask the user to do it in wp-admin (Appearance › Themes).';
		}
		if ( self::is_users( $key ) ) {
			return $text . '. Roles, the default role and registration decide who can do what on this site: they are changed only by a person in wp-admin (Settings › General, or a plugin for roles). Tell the user.';
		}
		return $text . '.';
	}

	/**
	 * The name without the differences the options table ignores (case, accents, spaces around it),
	 * or null when characters outside ASCII are left and the row it would hit cannot be told.
	 */
	public static function canonical( string $name ): ?string {
		$key = strtolower( trim( function_exists( 'remove_accents' ) ? remove_accents( $name ) : $name ) );
		return 1 === preg_match( '/[^\x20-\x7E]/', $key ) ? null : $key;
	}

	/** Splits "a.b.c" into keys. */
	private static function keys( string $path ): array {
		return '' === $path ? array() : explode( '.', $path );
	}

	public static function get( array $input ) {
		global $wpdb;
		$name = (string) $input['name'];
		$row  = $wpdb->get_row( $wpdb->prepare( "SELECT option_value, autoload FROM {$wpdb->options} WHERE option_name = %s LIMIT 1", $name ), ARRAY_A );
		if ( ! $row ) {
			return new WP_Error( 'synenia_option_not_found', 'Option not found: ' . $name );
		}
		$value = maybe_unserialize( $row['option_value'] );
		foreach ( self::keys( (string) ( $input['key'] ?? '' ) ) as $key ) {
			if ( ! is_array( $value ) || ! array_key_exists( $key, $value ) ) {
				return new WP_Error( 'synenia_key_not_found', 'Key not found in option: ' . $input['key'] );
			}
			$value = $value[ $key ];
		}
		return array(
			'name'     => $name,
			'key'      => (string) ( $input['key'] ?? '' ),
			'autoload' => $row['autoload'],
			'size'     => strlen( (string) $row['option_value'] ),
			'value'    => Export::value( Scrubber::structured( $value, '' === ( $input['key'] ?? '' ) ? $name : (string) $input['key'] ) ),
		);
	}

	public static function list_options( array $input ) {
		global $wpdb;
		$search = (string) ( $input['search'] ?? '' );
		$limit  = max( 1, min( 500, (int) ( $input['limit'] ?? 100 ) ) );
		$where  = array( '1=1' );
		$args   = array();

		if ( '' !== $search ) {
			$where[] = 'option_name LIKE %s';
			$args[]  = '%' . $wpdb->esc_like( $search ) . '%';
		}
		if ( empty( $input['include_transients'] ) ) {
			$where[] = 'option_name NOT LIKE %s AND option_name NOT LIKE %s';
			$args[]  = $wpdb->esc_like( '_transient_' ) . '%';
			$args[]  = $wpdb->esc_like( '_site_transient_' ) . '%';
		}
		if ( ! empty( $input['autoload_only'] ) ) {
			$where[] = "autoload IN ('" . implode( "','", self::AUTOLOAD_ON ) . "')";
		}
		$order = 'size' === ( $input['order_by'] ?? 'name' ) ? 'size DESC' : 'option_name ASC';
		$sql   = "SELECT option_name, autoload, LENGTH(option_value) AS size FROM {$wpdb->options} WHERE " . implode( ' AND ', $where ) . " ORDER BY {$order} LIMIT %d";
		$args[] = $limit;

		$rows = $wpdb->get_results( $wpdb->prepare( $sql, $args ), ARRAY_A ); // phpcs:ignore

		$autoload_total = (int) $wpdb->get_var( "SELECT SUM(LENGTH(option_value)) FROM {$wpdb->options} WHERE autoload IN ('" . implode( "','", self::AUTOLOAD_ON ) . "')" ); // phpcs:ignore

		return array(
			'options'             => array_map(
				static fn( $r ) => array(
					'name'     => $r['option_name'],
					'autoload' => $r['autoload'],
					'size'     => (int) $r['size'],
				),
				$rows ?: array()
			),
			'autoload_total_size' => $autoload_total,
		);
	}

	public static function set( array $input ) {
		$name = (string) $input['name'];
		if ( self::is_protected( $name ) ) {
			return new WP_Error( 'synenia_denied', self::refusal( $name, 'changed' ) );
		}
		$value = $input['value'] ?? null;
		if ( false !== strpos( (string) wp_json_encode( $value ), Scrubber::MARK ) ) {
			return new WP_Error( 'synenia_denied', 'The value contains a redacted placeholder. Set only the keys you want to change, using "key".' );
		}

		$previous = get_option( $name, null );
		$keys     = self::keys( (string) ( $input['key'] ?? '' ) );
		if ( $keys ) {
			if ( null !== $previous && ! is_array( $previous ) ) {
				return new WP_Error( 'synenia_not_array', 'The option is not an array, so "key" cannot be used.' );
			}
			$new    = is_array( $previous ) ? $previous : array();
			$cursor = &$new;
			foreach ( $keys as $i => $key ) {
				if ( $i === count( $keys ) - 1 ) {
					$cursor[ $key ] = $value;
					break;
				}
				if ( ! isset( $cursor[ $key ] ) || ! is_array( $cursor[ $key ] ) ) {
					$cursor[ $key ] = array();
				}
				$cursor = &$cursor[ $key ];
			}
			unset( $cursor );
			$value = $new;
		}

		$autoload = isset( $input['autoload'] ) ? (bool) $input['autoload'] : null;
		$changed  = null === $previous ? add_option( $name, $value, '', false !== $autoload ) : update_option( $name, $value, $autoload );

		return array(
			'_expected' => $value,
			'name'      => $name,
			'key'       => (string) ( $input['key'] ?? '' ),
			'created'   => null === $previous,
			'changed'   => (bool) $changed,
			'note'      => 'Clear caches with synenia/flush-cache if the change affects the front end.',
		);
	}

	public static function delete( array $input ) {
		$name = (string) $input['name'];
		if ( self::is_protected( $name ) ) {
			return new WP_Error( 'synenia_denied', self::refusal( $name, 'deleted' ) );
		}
		if ( null === get_option( $name, null ) ) {
			return new WP_Error( 'synenia_option_not_found', 'Option not found: ' . $name );
		}
		return array(
			'name'    => $name,
			'deleted' => delete_option( $name ),
		);
	}

	public static function name_property(): array {
		return array(
		'type'        => 'string',
		'minLength'   => 1,
		'description' => 'Option name, e.g. "blogname" or "astra-settings".',
	);
	}

	public static function key_property(): array {
		return array(
		'type'        => 'string',
		'default'     => '',
		'description' => 'Optional key inside an array option, dot separated, e.g. "header-main-rt-section".',
	);
	}

	/** Dry-run preview of set-option and delete-option. */
	public static function plan( string $action, array $input ): array {
		global $wpdb;
		$name = (string) ( $input['name'] ?? '' );
		$row  = $wpdb->get_row( $wpdb->prepare( "SELECT option_value, autoload FROM {$wpdb->options} WHERE option_name = %s LIMIT 1", $name ), ARRAY_A );
		$plan = array(
			'action'       => $action,
			'name'         => $name,
			'exists'       => (bool) $row,
			'autoload'     => $row ? $row['autoload'] : null,
			'current_size' => $row ? strlen( (string) $row['option_value'] ) : 0,
		);
		if ( self::is_protected( $name ) ) {
			$plan['would_fail'] = 'This option cannot be changed here.';
			return $plan;
		}
		if ( 'set' !== $action ) {
			return $plan;
		}
		$current = $row ? maybe_unserialize( $row['option_value'] ) : null;
		$key     = (string) ( $input['key'] ?? '' );
		$new     = $input['value'] ?? null;
		if ( '' !== $key ) {
			$plan['key'] = $key;
			$cursor      = $current;
			foreach ( explode( '.', $key ) as $k ) {
				$cursor = is_array( $cursor ) && array_key_exists( $k, $cursor ) ? $cursor[ $k ] : null;
			}
			$plan['current'] = Scrubber::value( $cursor, $key );
		} else {
			$plan['current'] = Scrubber::value( $current, $name );
		}
		$plan['proposed']   = Scrubber::value( $new, '' !== $key ? $key : $name );
		$plan['size_delta'] = '' === $key ? strlen( maybe_serialize( $new ) ) - $plan['current_size'] : null;
		return $plan;
	}

	/** Read-back check: the table holds the value that was set. */
	public static function verify_stored( string $name, $expected ): ?WP_Error {
		global $wpdb;
		$raw = $wpdb->get_var( $wpdb->prepare( "SELECT option_value FROM {$wpdb->options} WHERE option_name = %s LIMIT 1", $name ) );
		if ( null === $raw || (string) maybe_serialize( $expected ) !== (string) $raw ) {
			return new WP_Error( 'synenia_verify_failed', 'After saving, option ' . $name . ' does not hold the value that was set (a filter or another plugin changed it).' );
		}
		return null;
	}
}
