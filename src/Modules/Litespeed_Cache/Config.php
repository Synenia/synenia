<?php
/**
 * The settings of LiteSpeed Cache (#120). Each one is an option litespeed.conf.<id>, the lists kept
 * as JSON. Synenia writes one setting at a time through the plugin's own Conf::update_confs(), as
 * its settings pages do: that clears the cache when needed and writes its rules in .htaccess.
 */

namespace Synenia\Modules\Litespeed_Cache;

use Synenia\Journal\Target;
use Synenia\Modules\Cache_Settings\Fields;
use Synenia\Modules\Cache_Settings\Store;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

final class Config extends Store {

	const NAME  = 'LiteSpeed Cache';
	const ADMIN = 'LiteSpeed Cache › Cache in wp-admin';

	/** Limits of the times as the plugin's own page checks them. */
	const FIELDS = array(
		'cache-priv'           => array(
			'type'        => 'flag',
			'logged'      => true,
			'logged_note' => 'This turns on the private cache for logged-in visitors: each one gets their own copy, never shown to another, but a page that changes for them (cart, account, messages) may look old until it expires. Check a page as a logged-in user after it.',
			'what'        => 'a private cache for logged-in visitors and commenters (one copy per visitor)',
		),
		'cache-commenter'      => array( 'type' => 'flag', 'what' => 'a private cache for visitors who left a comment' ),
		'cache-rest'           => array( 'type' => 'flag', 'what' => 'cache the answers of the REST API' ),
		'cache-page_login'     => array( 'type' => 'flag', 'what' => 'cache the login page' ),
		'cache-mobile'         => array( 'type' => 'flag', 'what' => 'a separate cache for phones (writes rules in .htaccess)' ),
		'cache-ttl_pub'        => array( 'type' => 'int', 'min' => 30, 'max' => 31536000, 'what' => 'how long a public cached page lives, in seconds' ),
		'cache-ttl_priv'       => array( 'type' => 'int', 'min' => 60, 'max' => 3600, 'what' => 'how long a private cached page lives, in seconds' ),
		'cache-ttl_frontpage'  => array( 'type' => 'int', 'min' => 30, 'max' => 31536000, 'what' => 'how long the cached front page lives, in seconds' ),
		'cache-ttl_feed'       => array( 'type' => 'int', 'min' => 0, 'max' => 31536000, 'what' => 'how long a cached feed lives, in seconds' ),
		'cache-exc'            => array( 'type' => 'list', 'kind' => 'path', 'guard' => 'personal', 'what' => 'addresses never cached: a part of the path, ^ for the start and $ for the end (e.g. /cart/, ^/checkout/$); not regular expressions' ),
		'cache-exc_cookies'    => array( 'type' => 'list', 'kind' => 'cookie', 'what' => 'cookies that make a visitor skip the cache (whole names; written in .htaccess)' ),
		'cache-exc_useragents' => array( 'type' => 'list', 'kind' => 'ua', 'what' => 'browsers or bots that skip the cache (a part of the name; written in .htaccess)' ),
		'cache-exc_qs'         => array( 'type' => 'list', 'kind' => 'query', 'what' => 'query string parameters that make a page skip the cache' ),
		'crawler'              => array( 'type' => 'flag', 'what' => 'the crawler: builds the cache of the pages in advance (the host may forbid it)' ),
		'optm-css_min'         => array( 'type' => 'flag', 'what' => 'minify the CSS files' ),
		'optm-js_min'          => array( 'type' => 'flag', 'what' => 'minify the JavaScript files' ),
		'optm-html_min'        => array( 'type' => 'flag', 'what' => 'minify the HTML of the pages' ),
		'optm-css_comb'        => array( 'type' => 'flag', 'what' => 'combine the CSS files in one (check the pages after it)' ),
		'optm-js_comb'         => array( 'type' => 'flag', 'what' => 'combine the JavaScript files in one (can break scripts: check forms, menus and the cookie banner after it)' ),
	);

	const SHOWN = array(
		'cache'              => 'turning the page cache on or off writes WP_CACHE in wp-config.php, out of the change journal: the user turns it on or off in LiteSpeed Cache › Cache › Cache',
		'cache-browser'      => 'browser cache: rules of the server, LiteSpeed Cache › Cache › Browser',
		'cache-exc_roles'    => 'roles that skip the cache: LiteSpeed Cache › Cache › Excludes',
		'cache-vary_cookies' => 'variants of the cache by cookie: LiteSpeed Cache › Cache › Advanced',
		'optm-js_defer'      => 'deferring or delaying scripts can break a page: LiteSpeed Cache › Page Optimization',
		'cdn'                => 'the CDN and QUIC.cloud: LiteSpeed Cache › CDN',
		'guest'              => 'guest mode: LiteSpeed Cache › General',
	);

	/** The option of a setting. */
	public static function option( string $id ): string {
		return 'litespeed.conf.' . $id;
	}

	/**
	 * A value of an option as the plugin means it: lists from JSON, flags as true/false, times as
	 * numbers. Pure.
	 *
	 * @param mixed $raw Value of the option.
	 * @return mixed
	 */
	public static function decode( array $def, $raw ) {
		switch ( $def['type'] ?? '' ) {
			case 'list':
				if ( is_array( $raw ) ) {
					return array_values( $raw );
				}
				$list = json_decode( (string) $raw, true );
				return is_array( $list ) ? array_values( $list ) : array();
			case 'flag':
				return (bool) $raw;
			case 'int':
				return (int) $raw;
		}
		return $raw;
	}

	public function loaded(): bool {
		return defined( 'LSCWP_V' ) && class_exists( '\LiteSpeed\Conf' );
	}

	public function read(): array {
		$out = array();
		foreach ( self::FIELDS as $id => $def ) {
			$out[ $id ] = $this->one( $id, $def );
		}
		foreach ( array_keys( self::SHOWN ) as $id ) {
			$out[ $id ] = $this->one( $id, 'cache' === $id ? array( 'type' => 'flag' ) : array() );
		}
		return $out;
	}

	/**
	 * One setting: from the plugin (constants in wp-config.php included) when it is loaded, from the
	 * option otherwise.
	 *
	 * @return mixed
	 */
	private function one( string $id, array $def ) {
		if ( has_filter( 'litespeed_conf' ) ) {
			$value = apply_filters( 'litespeed_conf', $id );
			if ( $value !== $id ) {
				return self::decode( $def, $value );
			}
		}
		return self::decode( $def, get_option( self::option( $id ), null ) );
	}

	public function write( string $field, $value ) {
		$class = '\LiteSpeed\Conf';
		if ( ! class_exists( $class ) || ! method_exists( $class, 'cls' ) ) {
			return new \WP_Error( 'synenia_not_available', 'The settings API of LiteSpeed Cache is not loaded: the user changes ' . $field . ' in ' . self::ADMIN . '.' );
		}
		self::admin_functions();
		// Every save rewrites WP_CACHE in wp-config.php when it differs from the page cache: never here.
		// A callback of its own: removing a shared __return_true would drop the site's own protection.
		$readonly = static function () {
			return true;
		};
		add_filter( 'litespeed_wpconfig_readonly', $readonly, PHP_INT_MAX );
		try {
			$class::cls()->update_confs( array( $field => $value ) );
		} catch ( \Throwable $e ) {
			// The pipeline puts the option and .htaccess back from the journal when the call fails.
			return new \WP_Error( 'synenia_write_failed', 'LiteSpeed Cache stopped while saving ' . $field . ': ' . wp_strip_all_tags( $e->getMessage() ) . ' Synenia put the setting and .htaccess back as they were. Let the user set it in ' . self::ADMIN . '.' );
		} finally {
			remove_filter( 'litespeed_wpconfig_readonly', $readonly, PHP_INT_MAX );
		}
		return true;
	}

	public function targets( string $field ): array {
		return array_merge( array( Target::option( self::option( $field ) ) ), self::htaccess() );
	}

	public function next( string $field, $value ): string {
		if ( 'crawler' === $field && $value ) {
			return 'The crawler runs from WP-Cron, if the host allows it (LiteSpeed Cache › Crawler shows its state). Then synenia/render-page twice on a page.';
		}
		if ( in_array( $field, array( 'optm-css_min', 'optm-js_min', 'optm-html_min', 'optm-css_comb', 'optm-js_comb' ), true ) ) {
			return 'Check with synenia/render-page the pages with forms, menus, the cookie banner and purchases: no error in the console, the page as before. If something broke, synenia/undo-change.';
		}
		return 'LiteSpeed Cache serves cached pages only on a LiteSpeed server (or QUIC.cloud): check with synenia/render-page twice that the second visit has x-litespeed-cache hit.';
	}

	public static function advice( array $values, bool $shop ): array {
		$out = array();
		$on  = ! empty( $values['cache'] );
		if ( ! $on ) {
			$out[] = 'The page cache is off (cache false): the user turns it on in LiteSpeed Cache › Cache › Cache, which writes WP_CACHE in wp-config.php; it works only on a LiteSpeed server or behind QUIC.cloud.';
		}
		$life = (int) ( $values['cache-ttl_pub'] ?? 0 );
		if ( $on && $life > 0 && $life < 3600 && empty( $values['crawler'] ) ) {
			$out[] = 'Public cached pages live ' . $life . ' s and the crawler is off: a visitor after that waits for the whole page. Raise cache-ttl_pub (e.g. 604800, the plugin clears a page when it changes).';
		}
		$missing = $shop ? Fields::missing_shop( (array) ( $values['cache-exc'] ?? array() ) ) : array();
		if ( $missing ) {
			$out[] = 'The shop pages ' . implode( ', ', $missing ) . ' are not in cache-exc. LiteSpeed Cache leaves the WooCommerce pages out by itself, but check with synenia/render-page twice that their second visit does not come from the cache; add them if it does.';
		}
		return $out;
	}
}
