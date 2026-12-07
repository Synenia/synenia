<?php
/**
 * The settings of WP Rocket (#120). They live in the option wp_rocket_settings; from it the plugin
 * writes its config file in wp-content/wp-rocket-config/ and its rules in .htaccess. Synenia writes
 * one setting at a time with the plugin's own update_rocket_option(): on save WP Rocket regenerates
 * the config file and .htaccess and clears the cache (rocket_after_save_options). Where that hook is
 * not loaded on this request, Synenia calls the same functions after the save.
 */

namespace Synenia\Modules\Wp_Rocket;

use Synenia\Journal\Target;
use Synenia\Modules\Cache_Settings\Fields;
use Synenia\Modules\Cache_Settings\Store;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

final class Config extends Store {

	const NAME   = 'WP Rocket';
	const ADMIN  = 'Settings › WP Rocket in wp-admin';
	const OPTION = 'wp_rocket_settings';

	const FIELDS = array(
		'cache_logged_user'       => array( 'type' => 'flag', 'as' => 'int', 'logged' => 1, 'what' => 'a cache for logged-in visitors (1: on; 0 is the safe value for a site with accounts or a shop)' ),
		'cache_mobile'            => array( 'type' => 'flag', 'as' => 'int', 'what' => 'cache the pages for phones' ),
		'do_caching_mobile_files' => array( 'type' => 'flag', 'as' => 'int', 'what' => 'a separate cache for phones (with cache_mobile 1)' ),
		'purge_cron_interval'     => array( 'type' => 'int', 'min' => 0, 'max' => 100000, 'what' => 'how long a cached page lives, in units of purge_cron_unit (0: until it is cleared)' ),
		'purge_cron_unit'         => array( 'type' => 'enum', 'values' => array( 'MINUTE_IN_SECONDS', 'HOUR_IN_SECONDS', 'DAY_IN_SECONDS' ), 'what' => 'the unit of purge_cron_interval' ),
		'cache_reject_uri'        => array( 'type' => 'list', 'kind' => 'regex', 'delimiter' => '#', 'guard' => 'personal', 'what' => 'addresses never cached (regular expressions on the path, e.g. /cart/(.*), /members/(.*))' ),
		'cache_reject_cookies'    => array( 'type' => 'list', 'kind' => 'regex', 'delimiter' => '#', 'what' => 'cookies that make a visitor skip the cache (regular expressions on the name)' ),
		'cache_reject_ua'         => array( 'type' => 'list', 'kind' => 'regex', 'delimiter' => '#', 'spaces' => true, 'what' => 'browsers or bots that skip the cache (regular expressions on the name)' ),
		'cache_query_strings'     => array( 'type' => 'list', 'kind' => 'query', 'what' => 'query string parameters that get their own cached page' ),
		'manual_preload'          => array( 'type' => 'flag', 'as' => 'int', 'what' => 'preload: build the cache of the pages in advance, from the sitemap' ),
		'minify_css'              => array( 'type' => 'flag', 'as' => 'int', 'what' => 'minify the CSS files' ),
		'minify_js'               => array( 'type' => 'flag', 'as' => 'int', 'what' => 'minify the JavaScript files' ),
	);

	const SHOWN = array(
		'cache_ssl'             => 'Settings › WP Rocket › Cache',
		'defer_all_js'          => 'deferring scripts can break a page: Settings › WP Rocket › File Optimization, then check every template',
		'delay_js'              => 'delaying scripts can break forms, menus and the cookie banner: Settings › WP Rocket › File Optimization',
		'minify_concatenate_js' => 'combining scripts can break a page: Settings › WP Rocket › File Optimization',
		'remove_unused_css'     => 'uses the service of WP Rocket: Settings › WP Rocket › File Optimization',
		'lazyload'              => 'Settings › WP Rocket › Media',
		'cdn'                   => 'Settings › WP Rocket › CDN',
	);

	/** The settings whose change rewrites advanced-cache.php, the drop-in WordPress loads first. */
	const DROPIN_FIELDS = array( 'cache_mobile', 'do_caching_mobile_files' );

	/** The folder of the config files WP Rocket writes from the option. */
	public static function config_dir(): string {
		return WP_CONTENT_DIR . '/wp-rocket-config';
	}

	/** The page cache drop-in: WP Rocket writes it, WordPress loads it before everything else. */
	public static function dropin(): string {
		return WP_CONTENT_DIR . '/advanced-cache.php';
	}

	public function loaded(): bool {
		return defined( 'WP_ROCKET_VERSION' );
	}

	public function read(): array {
		$set = get_option( self::OPTION, array() );
		$set = is_array( $set ) ? $set : array();
		return array_intersect_key( $set, array_flip( array_merge( array_keys( self::FIELDS ), array_keys( self::SHOWN ) ) ) );
	}

	public function write( string $field, $value ) {
		self::admin_functions();
		$hooked = (bool) has_action( 'update_option_' . self::OPTION );
		// On a save WP Rocket writes WP_CACHE in wp-config.php when it is not true: out of the journal, never here.
		// A callback of its own: removing a shared __return_false would drop the site's own one.
		$no_wp_cache = static function () {
			return false;
		};
		add_filter( 'rocket_set_wp_cache_constant', $no_wp_cache, PHP_INT_MAX );
		try {
			if ( function_exists( 'update_rocket_option' ) ) {
				update_rocket_option( $field, $value );
			} else {
				$set           = get_option( self::OPTION, array() );
				$set           = is_array( $set ) ? $set : array();
				$set[ $field ] = $value;
				update_option( self::OPTION, $set );
			}
			if ( ! $hooked ) {
				$this->rebuild( $field );
			}
			// Its hook rewrites advanced-cache.php only for a form of wp-admin ($_POST): here by hand,
			// the file kept in the change journal (targets()).
			if ( in_array( $field, self::DROPIN_FIELDS, true ) && function_exists( 'rocket_generate_advanced_cache_file' ) ) {
				rocket_generate_advanced_cache_file();
			}
		} finally {
			remove_filter( 'rocket_set_wp_cache_constant', $no_wp_cache, PHP_INT_MAX );
		}
		return true;
	}

	/** The work WP Rocket does after a save of its settings, when its hook is not loaded here. */
	private function rebuild( string $field ): void {
		if ( function_exists( 'rocket_generate_config_file' ) ) {
			rocket_generate_config_file();
		}
		if ( function_exists( 'flush_rocket_htaccess' ) ) {
			flush_rocket_htaccess();
		}
		if ( in_array( $field, array( 'minify_css', 'minify_js' ), true ) && function_exists( 'rocket_clean_minify' ) ) {
			rocket_clean_minify( 'minify_css' === $field ? 'css' : 'js' );
		}
		if ( function_exists( 'rocket_clean_domain' ) ) {
			rocket_clean_domain();
		}
	}

	public function targets( string $field ): array {
		$out = array( Target::option( self::OPTION ) );
		if ( is_dir( self::config_dir() ) ) {
			$out[] = Target::folder( self::config_dir() );
		}
		if ( in_array( $field, self::DROPIN_FIELDS, true ) ) {
			$out[] = Target::file( self::dropin() );
		}
		return array_merge( $out, self::htaccess() );
	}

	public function next( string $field, $value ): string {
		if ( 'manual_preload' === $field && $value ) {
			return 'WP Rocket preloads from the sitemap in the background: give it some minutes, then synenia/render-page twice on a page.';
		}
		if ( in_array( $field, array( 'minify_css', 'minify_js' ), true ) ) {
			return 'Check with synenia/render-page the pages with forms, menus, the cookie banner and purchases: the page as before. If something broke, synenia/undo-change.';
		}
		return parent::next( $field, $value );
	}

	public static function advice( array $values, bool $shop ): array {
		$out = array();
		if ( ! empty( $values['cache_logged_user'] ) ) {
			$out[] = 'Pages are cached for logged-in visitors too (cache_logged_user 1): on a site with accounts, a shop or member pages one visitor could see the page of another. Set it to 0 unless the site has no personal pages.';
		}
		$units = array(
			'MINUTE_IN_SECONDS' => 60,
			'HOUR_IN_SECONDS'   => 3600,
			'DAY_IN_SECONDS'    => 86400,
		);
		$life  = (int) ( $values['purge_cron_interval'] ?? 0 ) * ( $units[ (string) ( $values['purge_cron_unit'] ?? 'HOUR_IN_SECONDS' ) ] ?? 3600 );
		if ( $life > 0 && $life < 3 * 3600 && empty( $values['manual_preload'] ) ) {
			$out[] = 'Cached pages live ' . $life . ' s and preload is off: a visitor after that waits for the whole page. Raise purge_cron_interval (e.g. 10 hours, WP Rocket clears a page when it changes) or turn manual_preload on.';
		}
		return $out;
	}
}
