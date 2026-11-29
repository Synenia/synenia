<?php
/**
 * The functions hooked to an action or a filter of WordPress, read without running them: priority,
 * what each callback is (function, Class::method, closure) and where it is written (file and line,
 * relative to the WordPress root). It is how a fault caused by a plugin that hooks where it should
 * not is found without running code (the sitemap of Rank Math that was not refreshed).
 */

namespace Synenia\Modules\Diagnostics;

use Synenia\Storage\Paths;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

final class Hooks {

	/** Most callbacks listed for one hook. */
	const MAX = 200;

	/**
	 * The callbacks of a hook as WP_Hook keeps them: priority => id => array( function, accepted_args ).
	 *
	 * @param array $callbacks WP_Hook::$callbacks.
	 * @return array<int, array{priority: int, callback: string, args: int, file: string|null, line: int|null, plugin: string|null}>
	 */
	public static function describe( array $callbacks ): array {
		ksort( $callbacks );
		$out = array();
		foreach ( $callbacks as $priority => $list ) {
			foreach ( (array) $list as $entry ) {
				if ( count( $out ) >= self::MAX ) {
					break 2;
				}
				$where = self::where( $entry['function'] ?? null );
				$out[] = array(
					'priority' => (int) $priority,
					'callback' => self::name( $entry['function'] ?? null ),
					'args'     => (int) ( $entry['accepted_args'] ?? 1 ),
					'file'     => $where[0],
					'line'     => $where[1],
					'plugin'   => self::owner( $where[0] ),
				);
			}
		}
		return $out;
	}

	/** A readable name of a callback. Pure. */
	public static function name( $callback ): string {
		if ( is_string( $callback ) ) {
			return $callback;
		}
		if ( $callback instanceof \Closure ) {
			return 'Closure';
		}
		if ( is_array( $callback ) && 2 === count( $callback ) ) {
			$class = is_object( $callback[0] ) ? get_class( $callback[0] ) : (string) $callback[0];
			return $class . ( is_object( $callback[0] ) ? '->' : '::' ) . (string) $callback[1];
		}
		if ( is_object( $callback ) ) {
			return get_class( $callback ) . '::__invoke';
		}
		return 'unknown';
	}

	/**
	 * Where a callback is written, read with reflection (nothing runs): array( file, line ), or
	 * nulls when it cannot be told (a function of PHP, a missing method).
	 *
	 * @return array{0: string|null, 1: int|null}
	 */
	public static function where( $callback ): array {
		try {
			if ( is_string( $callback ) && false !== strpos( $callback, '::' ) ) {
				$callback = explode( '::', $callback, 2 );
			}
			if ( is_array( $callback ) && 2 === count( $callback ) ) {
				$reflection = new \ReflectionMethod( $callback[0], (string) $callback[1] );
			} elseif ( $callback instanceof \Closure || is_string( $callback ) ) {
				$reflection = new \ReflectionFunction( $callback );
			} elseif ( is_object( $callback ) && method_exists( $callback, '__invoke' ) ) {
				$reflection = new \ReflectionMethod( $callback, '__invoke' );
			} else {
				return array( null, null );
			}
			$file = $reflection->getFileName();
			return false === $file ? array( null, null ) : array( Paths::relative( str_replace( '\\', '/', $file ) ), (int) $reflection->getStartLine() );
		} catch ( \Throwable $e ) {
			return array( null, null );
		}
	}

	/** The plugin, theme or mu-plugin a file belongs to ("plugin:seo-by-rank-math"), or null for WordPress itself. Pure. */
	public static function owner( ?string $file ): ?string {
		if ( null === $file ) {
			return null;
		}
		if ( preg_match( '#^wp-content/(plugins|themes|mu-plugins)/([^/]+)#', $file, $m ) ) {
			return array( 'plugins' => 'plugin', 'themes' => 'theme', 'mu-plugins' => 'mu-plugin' )[ $m[1] ] . ':' . preg_replace( '/\.php$/', '', $m[2] );
		}
		return 0 === strpos( $file, 'wp-content/' ) ? 'wp-content' : 'wordpress';
	}

	/** The callbacks of a hook on this request, or why there are none. */
	public static function of( string $hook ): array {
		global $wp_filter;
		$hook = trim( $hook );
		if ( '' === $hook ) {
			return array( 'error' => 'Pass the name of an action or a filter.' );
		}
		$entry = $wp_filter[ $hook ] ?? null;
		$list  = $entry instanceof \WP_Hook ? self::describe( (array) $entry->callbacks ) : array();
		return array(
			'hook'      => $hook,
			'count'     => count( $list ),
			'callbacks' => $list,
			'done'      => function_exists( 'did_action' ) ? (int) did_action( $hook ) : 0,
		);
	}
}
