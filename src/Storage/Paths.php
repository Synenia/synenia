<?php
/**
 * Path confinement and the Synenia data folder.
 *
 * Every file ability goes through resolve(): paths are relative to the
 * WordPress root (ABSPATH), symlinks are resolved, and the result must stay
 * inside ABSPATH or WP_CONTENT_DIR.
 */

namespace Synenia\Storage;

use WP_Error;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

final class Paths {

	/** Files that are never read or written. */
	const DENIED_NAMES = array( '.env', '.htpasswd', '.git-credentials', '.npmrc', 'auth.json' );

	/** Extensions that are never read or written. */
	const DENIED_EXTENSIONS = array( 'pem', 'key', 'p12', 'pfx', 'crt', 'kdbx' );

	/** Folders that are never read or written. */
	const DENIED_DIRS = array( '.git', '.svn', '.ssh' );

	/** @return string WordPress root, real path without trailing slash. */
	public static function root(): string {
		return self::real_dir( ABSPATH );
	}

	/** @return string[] Allowed roots (ABSPATH and, if elsewhere, WP_CONTENT_DIR). */
	public static function roots(): array {
		$roots = array( self::root() );
		$content = self::real_dir( WP_CONTENT_DIR );
		if ( ! self::is_inside( $content, $roots[0] ) ) {
			$roots[] = $content;
		}
		return $roots;
	}

	/**
	 * Resolves a user supplied path to an absolute real path inside the allowed roots.
	 *
	 * @param string $path       Path relative to the WordPress root (absolute paths are accepted if inside).
	 * @param bool   $must_exist Whether the target must already exist.
	 * @return string|WP_Error
	 */
	public static function resolve( string $path, bool $must_exist = true ) {
		$path = str_replace( '\\', '/', trim( $path ) );
		if ( false !== strpos( $path, "\0" ) ) {
			return new WP_Error( 'synenia_bad_path', 'Invalid path.' );
		}
		if ( '' === $path || '.' === $path || '/' === $path ) {
			return self::root();
		}

		$absolute = ( '/' === $path[0] || preg_match( '#^[A-Za-z]:/#', $path ) ) ? $path : self::root() . '/' . $path;
		$absolute = self::normalize( $absolute );
		if ( null === $absolute ) {
			return new WP_Error( 'synenia_bad_path', 'The path goes above the filesystem root.' );
		}

		if ( file_exists( $absolute ) ) {
			$real = realpath( $absolute );
		} else {
			if ( $must_exist ) {
				return new WP_Error( 'synenia_not_found', 'Not found: ' . $path );
			}
			// Resolve the closest existing parent, then append the missing segments.
			$parent = dirname( $absolute );
			while ( ! file_exists( $parent ) && dirname( $parent ) !== $parent ) {
				$parent = dirname( $parent );
			}
			$real_parent = realpath( $parent );
			$real        = false === $real_parent ? false : rtrim( $real_parent, '/' ) . substr( $absolute, strlen( rtrim( $parent, '/' ) ) );
		}

		if ( false === $real ) {
			return new WP_Error( 'synenia_bad_path', 'Cannot resolve path: ' . $path );
		}
		$real = str_replace( '\\', '/', $real );

		foreach ( self::roots() as $root ) {
			if ( self::is_inside( $real, $root ) ) {
				if ( self::is_denied( $real ) ) {
					return new WP_Error( 'synenia_denied', 'Access to this file is not allowed: ' . self::relative( $real ) );
				}
				return $real;
			}
		}
		return new WP_Error( 'synenia_outside_root', 'The path is outside the WordPress folder: ' . $path );
	}

	/** Path relative to the WordPress root, for output. */
	public static function relative( string $absolute ): string {
		$absolute = str_replace( '\\', '/', $absolute );
		foreach ( self::roots() as $i => $root ) {
			if ( $absolute === $root ) {
				return 0 === $i ? '.' : $root;
			}
			if ( self::is_inside( $absolute, $root ) ) {
				$rel = substr( $absolute, strlen( $root ) + 1 );
				return 0 === $i ? $rel : $root . '/' . $rel;
			}
		}
		return $absolute;
	}

	/**
	 * A path as the journal keeps it: relative to the WordPress root when it is inside, so the
	 * row still points at the right file after the site moves to another folder or server.
	 */
	public static function portable( string $absolute ): string {
		return self::relative( $absolute );
	}

	/** The real path of a path kept by portable(); absolute paths (older rows) stay as they are. */
	public static function local( string $kept ): string {
		$kept = str_replace( '\\', '/', $kept );
		if ( '' === $kept || '/' === $kept[0] || 1 === preg_match( '#^[A-Za-z]:/#', $kept ) ) {
			return $kept;
		}
		return '.' === $kept ? self::root() : self::root() . '/' . $kept;
	}

	public static function is_inside( string $path, string $dir ): bool {
		$dir = rtrim( $dir, '/' );
		return $path === $dir || 0 === strpos( $path, $dir . '/' );
	}

	public static function is_denied( string $absolute ): bool {
		// Backups and journal copies are unredacted (wp-config.php included): only Synenia reads them.
		$data = rtrim( str_replace( '\\', '/', (string) ( realpath( WP_CONTENT_DIR ) ?: WP_CONTENT_DIR ) ), '/' ) . '/synenia/';
		foreach ( array( 'backups', 'journal' ) as $private ) {
			if ( self::is_inside( str_replace( '\\', '/', $absolute ), $data . $private ) ) {
				return true;
			}
		}
		$name = strtolower( basename( $absolute ) );
		if ( in_array( $name, self::DENIED_NAMES, true ) ) {
			return true;
		}
		$ext = strtolower( pathinfo( $name, PATHINFO_EXTENSION ) );
		if ( in_array( $ext, self::DENIED_EXTENSIONS, true ) ) {
			return true;
		}
		$segments = explode( '/', str_replace( '\\', '/', $absolute ) );
		return (bool) array_intersect( $segments, self::DENIED_DIRS );
	}

	/** Real path of wp-config.php, which may sit one level above ABSPATH. */
	public static function wp_config(): ?string {
		if ( file_exists( ABSPATH . 'wp-config.php' ) ) {
			return str_replace( '\\', '/', (string) realpath( ABSPATH . 'wp-config.php' ) );
		}
		$up = dirname( ABSPATH ) . '/wp-config.php';
		if ( file_exists( $up ) && ! file_exists( dirname( ABSPATH ) . '/wp-settings.php' ) ) {
			return str_replace( '\\', '/', (string) realpath( $up ) );
		}
		return null;
	}

	/** Whether the user asked for wp-config.php (it gets special treatment). */
	public static function is_wp_config_request( string $path ): bool {
		$config = self::wp_config();
		if ( ! $config ) {
			return false;
		}
		$path = str_replace( '\\', '/', trim( $path ) );
		if ( in_array( $path, array( 'wp-config.php', './wp-config.php', '../wp-config.php', '/wp-config.php' ), true ) ) {
			return true;
		}
		$resolved = self::normalize( '/' === ( $path[0] ?? '' ) ? $path : self::root() . '/' . $path );
		return null !== $resolved && file_exists( $resolved ) && str_replace( '\\', '/', (string) realpath( $resolved ) ) === $config;
	}

	/** Whether the path is part of WordPress core (wp-admin, wp-includes or a root PHP file). */
	public static function is_core( string $absolute ): bool {
		$root = self::root();
		if ( self::is_inside( $absolute, $root . '/wp-admin' ) || self::is_inside( $absolute, $root . '/wp-includes' ) ) {
			return true;
		}
		return dirname( $absolute ) === $root && \Synenia\Safety\Code_Files::is_php_file( $absolute );
	}

	/**
	 * Synenia data folder (wp-content/synenia), created on demand with web access blocked.
	 *
	 * @param string $sub Optional sub folder, e.g. 'backups'.
	 */
	public static function data_dir( string $sub = '' ): string {
		$base = self::real_dir( WP_CONTENT_DIR ) . '/synenia';
		$dir  = '' === $sub ? $base : $base . '/' . $sub;
		if ( ! is_dir( $dir ) ) {
			wp_mkdir_p( $dir );
		}
		if ( ! file_exists( $base . '/index.php' ) ) {
			@file_put_contents( $base . '/index.php', "<?php\n// Silence is golden.\n" ); // phpcs:ignore
		}
		if ( ! file_exists( $base . '/.htaccess' ) ) {
			@file_put_contents( $base . '/.htaccess', "Require all denied\nDeny from all\n" ); // phpcs:ignore
		}
		if ( '' !== $sub && ! file_exists( $dir . '/index.php' ) ) {
			@file_put_contents( $dir . '/index.php', "<?php\n// Silence is golden.\n" ); // phpcs:ignore
		}
		return $dir;
	}

	/** Collapses "." and ".." segments. Returns null if the path climbs above "/". */
	public static function normalize( string $path ): ?string {
		$prefix = '';
		if ( preg_match( '#^([A-Za-z]:)/#', $path, $m ) ) {
			$prefix = $m[1];
			$path   = substr( $path, 2 );
		}
		$out = array();
		foreach ( explode( '/', $path ) as $segment ) {
			if ( '' === $segment || '.' === $segment ) {
				continue;
			}
			if ( '..' === $segment ) {
				if ( ! $out ) {
					return null;
				}
				array_pop( $out );
				continue;
			}
			$out[] = $segment;
		}
		return $prefix . '/' . implode( '/', $out );
	}

	private static function real_dir( string $dir ): string {
		$real = realpath( $dir );
		return rtrim( str_replace( '\\', '/', false === $real ? $dir : $real ), '/' );
	}
}
