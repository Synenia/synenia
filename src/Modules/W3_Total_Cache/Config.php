<?php
/**
 * The settings of W3 Total Cache (#120). They live in wp-content/w3tc-config/master.php (JSON behind
 * an exit guard). Synenia writes one setting at a time through the plugin's own Config and
 * Util_Admin::config_save(), as its settings pages do: that runs its own work (rules in .htaccess,
 * clearing the cache when needed).
 */

namespace Synenia\Modules\W3_Total_Cache;

use Synenia\Journal\Target;
use Synenia\Modules\Cache_Settings\Fields;
use Synenia\Modules\Cache_Settings\Store;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

final class Config extends Store {

	const NAME  = 'W3 Total Cache';
	const ADMIN = 'Performance › Page Cache in wp-admin';

	const FIELDS = array(
		'pgcache.reject.logged'     => array( 'type' => 'flag', 'logged' => false, 'what' => 'no cached pages for logged-in visitors (true is the safe value)' ),
		'pgcache.reject.uri'        => array( 'type' => 'list', 'kind' => 'regex', 'delimiter' => '~', 'guard' => 'personal', 'what' => 'addresses never cached (regular expressions, e.g. wp-.*\.php, /cart/, /checkout/, /my-account/)' ),
		'pgcache.reject.cookie'     => array( 'type' => 'list', 'kind' => 'cookie', 'what' => 'cookies that make a visitor skip the cache (a part of the name)' ),
		'pgcache.reject.ua'         => array( 'type' => 'list', 'kind' => 'ua', 'what' => 'browsers or bots that skip the cache (a part of the name)' ),
		'pgcache.lifetime'          => array( 'type' => 'int', 'min' => 0, 'max' => 31536000, 'what' => 'how long a cached page lives, in seconds (for the engines other than disk)' ),
		'pgcache.cache.query'       => array( 'type' => 'flag', 'what' => 'cache the addresses with a query string (?…)' ),
		'pgcache.cache.home'        => array( 'type' => 'flag', 'what' => 'cache the home page' ),
		'pgcache.cache.feed'        => array( 'type' => 'flag', 'what' => 'cache the feeds' ),
		'pgcache.cache.404'         => array( 'type' => 'flag', 'what' => 'cache the pages not found (404)' ),
		'pgcache.reject.front_page' => array( 'type' => 'flag', 'what' => 'never cache the front page' ),
		'pgcache.prime.enabled'     => array( 'type' => 'flag', 'what' => 'preload: build the cache of the pages in advance, from the sitemap' ),
		'pgcache.prime.interval'    => array( 'type' => 'int', 'min' => 60, 'max' => 604800, 'what' => 'seconds between two rounds of preload' ),
		'pgcache.prime.limit'       => array( 'type' => 'int', 'min' => 1, 'max' => 1000, 'what' => 'pages built in each round of preload' ),
	);

	const SHOWN = array(
		'pgcache.enabled'             => 'turning the page cache on or off writes advanced-cache.php and WP_CACHE in wp-config.php: Performance › General Settings',
		'pgcache.engine'              => 'the engine (disk, disk enhanced, memcached) changes the rules of the server: Performance › General Settings',
		'minify.enabled'              => 'minify combines and rewrites the scripts and styles and can break a page: Performance › General Settings, then check every template',
		'browsercache.enabled'        => 'writes the rules of the server: Performance › General Settings',
		'pgcache.reject.logged_roles' => 'cache by role: Performance › Page Cache',
		'pgcache.reject.roles'        => 'cache by role: Performance › Page Cache',
		'pgcache.prime.sitemap'       => 'the address of the sitemap for the preload: Performance › Page Cache',
		'mobile.enabled'              => 'groups of browsers: Performance › User Agent Groups',
	);

	/** The file. */
	public static function path(): string {
		return WP_CONTENT_DIR . '/w3tc-config/master.php';
	}

	/**
	 * The file as values: JSON behind "<?php exit; ?>". Never runs it. Pure.
	 *
	 * @return array<string, mixed>
	 */
	public static function parse( string $text ): array {
		$json = json_decode( (string) preg_replace( '/^<\?php[^?]*\?>/', '', ltrim( $text ) ), true );
		return is_array( $json ) ? $json : array();
	}

	/** Whether the settings live in the database instead of the file (W3TC_CONFIG_DATABASE). */
	public static function in_database(): bool {
		return defined( 'W3TC_CONFIG_DATABASE' ) && constant( 'W3TC_CONFIG_DATABASE' );
	}

	public function loaded(): bool {
		return defined( 'W3TC' ) && class_exists( '\W3TC\Config' );
	}

	public function read(): array {
		$keys = array_merge( array_keys( self::FIELDS ), array_keys( self::SHOWN ) );
		$out  = array();
		if ( class_exists( '\W3TC\Config' ) ) {
			$class  = '\W3TC\Config';
			$config = new $class();
			foreach ( $keys as $key ) {
				$out[ $key ] = $config->get( $key );
			}
			return $out;
		}
		$raw = is_readable( self::path() ) ? self::parse( (string) file_get_contents( self::path() ) ) : array(); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents
		return array_intersect_key( $raw, array_flip( $keys ) );
	}

	public function write( string $field, $value ) {
		if ( self::in_database() ) {
			return new \WP_Error( 'synenia_not_undoable', 'On this site W3 Total Cache keeps its settings in the database (W3TC_CONFIG_DATABASE), out of the change journal: the user changes ' . $field . ' in ' . self::ADMIN . '.' );
		}
		$file = self::path();
		$dir  = dirname( $file );
		if ( is_file( $file ) ? ! is_writable( $file ) : ! wp_is_writable( is_dir( $dir ) ? $dir : dirname( $dir ) ) ) {
			return new \WP_Error( 'synenia_not_writable', 'wp-content/w3tc-config/master.php cannot be written by the web server: the user changes ' . $field . ' in ' . self::ADMIN . '.' );
		}
		$config_class = '\W3TC\Config';
		$admin_class  = '\W3TC\Util_Admin';
		$dispatcher   = '\W3TC\Dispatcher';
		if ( ! class_exists( $config_class ) ) {
			return new \WP_Error( 'synenia_not_available', 'The settings API of W3 Total Cache is not loaded: the user changes ' . $field . ' in ' . self::ADMIN . '.' );
		}
		self::admin_functions();
		try {
			$new = new $config_class();
			$new->set( $field, $value );
			if ( class_exists( $admin_class ) && method_exists( $admin_class, 'config_save' ) && class_exists( $dispatcher ) ) {
				$admin_class::config_save( $dispatcher::config(), $new );
			} else {
				$new->save();
				if ( function_exists( 'w3tc_flush_all' ) ) {
					w3tc_flush_all();
				}
			}
		} catch ( \Throwable $e ) {
			// The pipeline puts the file and .htaccess back from the journal when the call fails.
			return new \WP_Error( 'synenia_write_failed', 'W3 Total Cache stopped while saving ' . $field . ': ' . wp_strip_all_tags( $e->getMessage() ) . ' Synenia put its settings file and .htaccess back as they were. Let the user set it in ' . self::ADMIN . '.' );
		}
		return true;
	}

	public function targets( string $field ): array {
		return array_merge( array( Target::file( self::path() ) ), self::htaccess() );
	}

	public function next( string $field, $value ): string {
		if ( 'pgcache.prime.enabled' === $field && $value ) {
			return 'The preload runs from WP-Cron with the sitemap set in Performance › Page Cache (pgcache.prime.sitemap): check it is there. Then synenia/render-page twice on a page.';
		}
		return parent::next( $field, $value );
	}

	public static function advice( array $values, bool $shop ): array {
		$out = array();
		$on  = ! empty( $values['pgcache.enabled'] );
		if ( ! $on ) {
			$out[] = 'The page cache is off (pgcache.enabled false): the user turns it on in Performance › General Settings, which writes advanced-cache.php and WP_CACHE in wp-config.php.';
		}
		if ( array_key_exists( 'pgcache.reject.logged', $values ) && ! $values['pgcache.reject.logged'] ) {
			$out[] = 'Pages are cached for logged-in visitors too (pgcache.reject.logged false): a page with a name or a cart could be shown to someone else. Set it to true.';
		}
		$missing = $shop ? Fields::missing_shop( (array) ( $values['pgcache.reject.uri'] ?? array() ) ) : array();
		if ( $missing ) {
			$out[] = 'The shop pages ' . implode( ', ', $missing ) . ' are not in pgcache.reject.uri. WooCommerce asks not to cache them, but check with synenia/render-page twice that their second visit does not come from the cache; add them if it does.';
		}
		if ( $on && empty( $values['pgcache.prime.enabled'] ) && 'file_generic' !== ( $values['pgcache.engine'] ?? '' ) && (int) ( $values['pgcache.lifetime'] ?? 0 ) > 0 && (int) $values['pgcache.lifetime'] < 3600 ) {
			$out[] = 'Cached pages live ' . (int) $values['pgcache.lifetime'] . ' s and the preload is off: raise pgcache.lifetime or turn the preload on.';
		}
		return $out;
	}
}
