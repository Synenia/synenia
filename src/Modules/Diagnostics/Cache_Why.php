<?php
/**
 * Why a page is not served from a cache (#120): what the cache plugins of the site say about that
 * address (WP Super Cache, W3 Total Cache, LiteSpeed Cache, WP Rocket), what the language plugin
 * does to the home, and what the answer of the page itself says (Cache-Control, cookies). Read only.
 */

namespace Synenia\Modules\Diagnostics;

use Synenia\Modules\Litespeed_Cache\Config as Litespeed;
use Synenia\Modules\W3_Total_Cache\Config as W3tc;
use Synenia\Modules\Wp_Rocket\Config as Rocket;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

final class Cache_Why {

	/**
	 * The reasons, from the facts gathered on the site. Pure.
	 *
	 * @param array $facts path, query (bool), home (bool), hit (true|false|null), headers (lower case),
	 *                     plugins: name => settings (enabled, reject_uri[], reject_cookies[],
	 *                     logged_in), polylang_browser (bool).
	 * @return string[]
	 */
	public static function reasons( array $facts ): array {
		$out     = array();
		$path    = (string) ( $facts['path'] ?? '/' );
		$plugins = (array) ( $facts['plugins'] ?? array() );
		$headers = array_change_key_case( (array) ( $facts['headers'] ?? array() ), CASE_LOWER );
		if ( ! $plugins ) {
			$out[] = 'No page cache plugin is active (WP Super Cache, W3 Total Cache, LiteSpeed Cache, WP Rocket): only a cache of the host or a CDN could serve the page.';
		}
		foreach ( $plugins as $name => $set ) {
			if ( empty( $set['enabled'] ) ) {
				$out[] = $name . ': the page cache is off in its settings.';
				continue;
			}
			foreach ( (array) ( $set['reject_uri'] ?? array() ) as $rule ) {
				$rule = trim( (string) $rule );
				if ( '' !== $rule && self::matches( $rule, $path ) ) {
					$out[] = $name . ': the address matches the rule "' . $rule . '" of the pages never cached.';
				}
			}
			if ( ! empty( $set['reject_cookies'] ) ) {
				$out[] = $name . ': visitors with one of these cookies skip the cache: ' . implode( ', ', array_slice( (array) $set['reject_cookies'], 0, 8 ) ) . '. A language or cart cookie sends every visitor past it.';
			}
			if ( ! empty( $facts['query'] ) && empty( $set['caches_query'] ) ) {
				$out[] = $name . ': an address with a query string (?…) is not cached.';
			}
		}
		if ( ! empty( $facts['home'] ) && ! empty( $facts['polylang_browser'] ) ) {
			$out[] = 'Polylang detects the language of the browser (Languages › Settings › Detect browser language): the home is then drawn for each visitor, and caches skip it. Turn the detection off, or let the home have its language in the address.';
		}
		$control = strtolower( (string) ( $headers['cache-control'] ?? '' ) );
		if ( preg_match( '/no-store|no-cache|private|max-age=0/', $control ) ) {
			$out[] = 'The page itself answers Cache-Control: ' . $headers['cache-control'] . '. A plugin or the theme asks not to cache it (a form with a nonce, a cart, a page for logged-in users).';
		}
		if ( ! empty( $headers['set-cookie'] ) ) {
			$out[] = 'The page sets a cookie for every visitor (Set-Cookie): many caches do not store such a page. Find the plugin that sets it (a language, a consent banner, a session).';
		}
		if ( ! $out && false === ( $facts['hit'] ?? null ) ) {
			$out[] = 'Nothing in the settings read here explains it: the page may set DONOTCACHEPAGE (a form, a shop page), or the cache was just cleared. Request it twice with synenia/render-page repeat 2.';
		}
		return $out;
	}

	/** Whether a rule of the pages never cached matches the path: a regular expression (WP Super Cache, LiteSpeed, Rocket) or a part of the address. Pure. */
	public static function matches( string $rule, string $path ): bool {
		$ok = @preg_match( '~' . $rule . '~i', $path ); // phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged
		if ( false === $ok ) {
			return false !== stripos( $path, $rule );
		}
		return 1 === $ok;
	}

	/**
	 * The cache plugins active on this site, each with what matters here.
	 *
	 * @return array<string, array>
	 */
	public static function plugins(): array {
		$out = array();
		if ( function_exists( 'wp_cache_setting' ) || defined( 'WPCACHEHOME' ) ) {
			global $cache_enabled, $cache_rejected_uri, $wpsc_rejected_cookies, $wp_cache_no_cache_for_get;
			$out['WP Super Cache'] = array(
				'enabled'        => ! empty( $cache_enabled ),
				'reject_uri'     => (array) $cache_rejected_uri,
				'reject_cookies' => array_values( array_filter( (array) $wpsc_rejected_cookies ) ),
				'caches_query'   => empty( $wp_cache_no_cache_for_get ),
			);
		}
		if ( defined( 'W3TC' ) ) {
			$conf                  = ( new W3tc() )->read();
			$out['W3 Total Cache'] = array(
				'enabled'        => ! empty( $conf['pgcache.enabled'] ),
				'reject_uri'     => (array) ( $conf['pgcache.reject.uri'] ?? array() ),
				'reject_cookies' => (array) ( $conf['pgcache.reject.cookie'] ?? array() ),
				'caches_query'   => ! empty( $conf['pgcache.cache.query'] ),
				'read'           => array_intersect_key( $conf, array_flip( array( 'pgcache.enabled', 'pgcache.engine', 'pgcache.cache.home', 'pgcache.reject.logged', 'pgcache.lifetime', 'browsercache.enabled', 'minify.enabled' ) ) ),
			);
		}
		if ( defined( 'LSCWP_V' ) ) {
			$conf                   = ( new Litespeed() )->read();
			$out['LiteSpeed Cache'] = array(
				'enabled'        => ! empty( $conf['cache'] ),
				'reject_uri'     => (array) ( $conf['cache-exc'] ?? array() ),
				'reject_cookies' => (array) ( $conf['cache-exc_cookies'] ?? array() ),
				'caches_query'   => true,
				'read'           => array_intersect_key( $conf, array_flip( array( 'cache-priv', 'cache-mobile', 'cache-ttl_pub', 'crawler' ) ) ),
			);
		}
		if ( defined( 'WP_ROCKET_VERSION' ) ) {
			$set              = ( new Rocket() )->read();
			$out['WP Rocket'] = array(
				'enabled'        => true,
				'reject_uri'     => (array) ( $set['cache_reject_uri'] ?? array() ),
				'reject_cookies' => (array) ( $set['cache_reject_cookies'] ?? array() ),
				'caches_query'   => ! empty( $set['cache_query_strings'] ),
				'read'           => array_intersect_key( $set, array_flip( array( 'cache_mobile', 'do_caching_mobile_files', 'cache_logged_user', 'purge_cron_interval', 'purge_cron_unit', 'manual_preload', 'minify_css', 'minify_js', 'defer_all_js', 'delay_js', 'lazyload' ) ) ),
			);
		}
		return $out;
	}

	/**
	 * The cache files WP Rocket keeps for an address, relative to its cache folder (#120): host and
	 * path, then index-https.html or index.html. None for an address with a query (WP Rocket keeps
	 * those apart) or a path that climbs out of the folder. Pure.
	 *
	 * @return string[]
	 */
	public static function rocket_files( string $url ): array {
		$parts = wp_parse_url( $url );
		if ( ! is_array( $parts ) || empty( $parts['host'] ) || ! empty( $parts['query'] ) ) {
			return array();
		}
		$path = trim( (string) ( $parts['path'] ?? '' ), '/' );
		if ( preg_match( '#(^|/)\.\.?(/|$)#', $path ) || ! preg_match( '#^[\w\-./%]*$#', $path ) ) {
			return array();
		}
		$dir = strtolower( (string) $parts['host'] ) . ( '' === $path ? '' : '/' . $path );
		return array( $dir . '/index-https.html', $dir . '/index.html' );
	}

	/**
	 * Whether WP Rocket has the page in its cache: the name of the file found, or null. For a page
	 * that the comment does not settle (WP Rocket signs only with a comment, which can be removed).
	 */
	public static function rocket_cached( string $url ): ?string {
		if ( ! defined( 'WP_ROCKET_CACHE_PATH' ) ) {
			return null;
		}
		$root = trailingslashit( (string) constant( 'WP_ROCKET_CACHE_PATH' ) );
		foreach ( self::rocket_files( $url ) as $file ) {
			if ( is_file( $root . $file ) ) {
				return $file;
			}
		}
		return null;
	}

	/** Whether Polylang shows the home in the language of the browser. */
	public static function polylang_browser(): bool {
		if ( ! defined( 'POLYLANG_VERSION' ) ) {
			return false;
		}
		$options = (array) get_option( 'polylang', array() );
		return ! empty( $options['browser'] );
	}
}
