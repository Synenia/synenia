<?php
/**
 * What can be blocking the application passwords or the MCP routes of a site: the security plugins Synenia knows, the hooks that refuse a request, the plugins to suspect. Used by the Connection check (Doctor).
 */

namespace Synenia\Connection;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

final class Blockers {

	/** Where to change the setting, for the plugins known to turn application passwords off. */
	const HINTS = array(
		'wordfence'            => 'Wordfence › Firewall › All Firewall Options › Brute Force Protection: untick "Disable WordPress application passwords".',
		// Kadence Security, formerly Solid Security and iThemes Security (studied on 10.0.6): the
		// Two-Factor feature limits application passwords to the chosen user groups.
		'better-wp-security'   => self::KADENCE,
		'ithemes-security-pro' => self::KADENCE,
	);

	const KADENCE = 'Security › Settings › Features › Login Security › Two-Factor: under "Application Passwords" choose a user group this user belongs to (or all users).';

	/** Says who turns a WordPress permission off, from the functions hooked to its filter. */
	public static function blocked_by( string $filter, bool $no_https ): string {
		// A plugin that turns the permission off is named first: it is the usual cause, also on HTTPS sites.
		$names = self::known_blockers() + self::plugins_on( $filter );
		if ( ! $names ) {
			if ( self::generic_hook( $filter ) ) {
				// Hooked with a WordPress function such as __return_false: the file does not say who.
				$suspects = self::suspects( self::active_plugins() );
				return $suspects
					/* translators: %s: plugin names. */
					? sprintf( __( 'A plugin turns them off. The security plugins active on this site are: %s. Look in their settings for "application passwords".', 'synenia' ), implode( ', ', $suspects ) )
					: __( 'A plugin turns them off, but Synenia could not tell which. Deactivate the plugins one at a time to find it.', 'synenia' );
			}
			return $no_https
				? __( 'This site is not served over HTTPS: WordPress allows application passwords only on HTTPS.', 'synenia' )
				: __( 'Something on this site turns them off, but Synenia could not tell what. Check the security plugins.', 'synenia' );
		}
		$text = array();
		foreach ( $names as $folder => $name ) {
			/* translators: %s: plugin name. */
			$line   = sprintf( __( 'Turned off by %s.', 'synenia' ), $name );
			$text[] = isset( self::HINTS[ $folder ] ) ? $line . ' ' . self::HINTS[ $folder ] : $line . ' ' . __( 'Look in its settings for "application passwords".', 'synenia' );
		}
		return implode( ' ', $text );
	}

	/**
	 * Plugins whose own setting is known to turn application passwords off: folder => name.
	 *
	 * @return array<string, string>
	 */
	public static function known_blockers(): array {
		$found = array();
		try {
			if ( class_exists( '\\wfConfig' ) && \wfConfig::get( 'loginSec_disableApplicationPasswords' ) ) {
				$found['wordfence'] = 'Wordfence Security';
			}
		} catch ( \Throwable $e ) {
			unset( $e );
		}
		return $found;
	}

	/** Whether a filter has a callback that is a plain WordPress function (its file names nobody). */
	private static function generic_hook( string $filter ): bool {
		global $wp_filter;
		if ( empty( $wp_filter[ $filter ] ) || ! is_object( $wp_filter[ $filter ] ) ) {
			return false;
		}
		foreach ( (array) $wp_filter[ $filter ]->callbacks as $callbacks ) {
			foreach ( (array) $callbacks as $callback ) {
				if ( '__return_false' === ( $callback['function'] ?? null ) ) {
					return true;
				}
			}
		}
		return false;
	}

	/** @return array<string, string> Folder => name of the active plugins. */
	private static function active_plugins(): array {
		$installed = self::installed();
		$active    = array();
		foreach ( (array) get_option( 'active_plugins', array() ) as $file ) {
			$folder            = explode( '/', (string) $file )[0];
			$active[ $folder ] = $installed[ $folder ] ?? $folder;
		}
		return $active;
	}

	/**
	 * The plugins that look like security plugins, by folder or name. Pure.
	 *
	 * @param array<string, string> $plugins Folder => name.
	 * @return string[] Names.
	 */
	public static function suspects( array $plugins ): array {
		$found = array();
		foreach ( $plugins as $folder => $name ) {
			if ( 1 === preg_match( '/secur|wordfence|ithemes|solid|kadence|sucuri|defender|shield|cerber|firewall|hide-my-wp|loginizer|limit-login/i', $folder . ' ' . $name ) ) {
				$found[] = $name;
			}
		}
		return array_values( array_unique( $found ) );
	}

	/**
	 * The plugins that hook a filter: folder => name.
	 *
	 * @return array<string, string>
	 */
	public static function plugins_on( string $filter ): array {
		global $wp_filter;
		if ( empty( $wp_filter[ $filter ] ) || ! is_object( $wp_filter[ $filter ] ) ) {
			return array();
		}
		$files = array();
		foreach ( (array) $wp_filter[ $filter ]->callbacks as $callbacks ) {
			foreach ( (array) $callbacks as $callback ) {
				$file = self::file_of( $callback['function'] ?? null );
				if ( null !== $file ) {
					$files[] = $file;
				}
			}
		}
		return self::plugin_names( $files, wp_normalize_path( WP_PLUGIN_DIR ), self::installed() );
	}

	/**
	 * Folder => name of the plugins that own these files. Pure.
	 *
	 * @param string[]              $files     Absolute paths.
	 * @param string                $plugins   The plugins directory.
	 * @param array<string, string> $installed Folder => plugin name.
	 * @return array<string, string>
	 */
	public static function plugin_names( array $files, string $plugins, array $installed ): array {
		$found   = array();
		$plugins = rtrim( str_replace( '\\', '/', $plugins ), '/' ) . '/';
		foreach ( $files as $file ) {
			$file = str_replace( '\\', '/', (string) $file );
			if ( 0 !== strpos( $file, $plugins ) ) {
				continue;
			}
			$folder = explode( '/', substr( $file, strlen( $plugins ) ) )[0];
			if ( '' === $folder || 'synenia' === $folder ) {
				continue;
			}
			$found[ $folder ] = $installed[ $folder ] ?? $folder;
		}
		return $found;
	}

	/** @return array<string, string> Folder => name of the installed plugins. */
	private static function installed(): array {
		if ( ! function_exists( 'get_plugins' ) ) {
			require_once ABSPATH . 'wp-admin/includes/plugin.php';
		}
		$names = array();
		foreach ( get_plugins() as $file => $data ) {
			$names[ explode( '/', $file )[0] ] = (string) ( $data['Name'] ?? $file );
		}
		return $names;
	}

	/** The file that defines a hooked callback, or null. */
	private static function file_of( $callback ): ?string {
		try {
			if ( is_array( $callback ) && 2 === count( $callback ) ) {
				$ref = new \ReflectionMethod( $callback[0], (string) $callback[1] );
			} elseif ( is_string( $callback ) && false !== strpos( $callback, '::' ) ) {
				$ref = new \ReflectionMethod( $callback );
			} elseif ( $callback instanceof \Closure || is_string( $callback ) ) {
				$ref = new \ReflectionFunction( $callback );
			} else {
				return null;
			}
			$file = $ref->getFileName();
			return is_string( $file ) ? $file : null;
		} catch ( \Throwable $e ) {
			return null;
		}
	}
}
