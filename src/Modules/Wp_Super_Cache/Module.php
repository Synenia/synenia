<?php

namespace Synenia\Modules\Wp_Super_Cache;

use Synenia\Modules\Base_Module;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/** WP Super Cache through Synenia (#87): its settings read and changed one at a time, preload, the cache of a page. */
final class Module extends Base_Module {

	protected $id          = 'wp-super-cache';
	protected $label       = 'WP Super Cache';
	protected $description = 'WP Super Cache through Synenia: its settings (life of a cached page, preload, compression, clearing on edit, pages never cached), changed one at a time with a preview and undo; preload started or stopped; the cache of one page cleared.';

	public function kind(): string {
		return 'integration';
	}

	public function is_available(): bool {
		return function_exists( 'wp_cache_setting' ) && function_exists( 'wp_cache_clear_cache' );
	}

	public function abilities(): array {
		return array(
			new Abilities\Get_Settings(),
			new Abilities\Set_Setting(),
			new Abilities\Preload(),
			new Abilities\Clear_Page(),
		);
	}

	public function guide(): string {
		return <<<'MD'
# WP Super Cache through Synenia

- Read first with synenia/wpsc-get-settings: the values of wp-content/wp-cache-config.php and
  "advice", what is worth changing for speed and for the personal pages.
- Change one setting per call with synenia/wpsc-set-setting (dry_run first, then confirm=true after
  the user's yes). It writes through the plugin's own function, as its Advanced page does, and the
  change journal keeps the file: synenia/undo-change puts it back.
- Values that usually work: cache_max_time 86400 (a day) with wp_cache_clear_on_post_edit 1, so a
  page lives long and is rebuilt when it changes; cache_compression 1 unless the server already
  compresses; wp_cache_not_logged_in 2 (never a cached page for someone with a login cookie);
  wp_cache_preload_on 1 with wp_cache_preload_interval 0 or a few hours on a site that changes
  rarely. A short life (30 minutes) without preload means most visitors wait for the whole page.
- After a change: synenia/wpsc-preload with action start when preload is on, then synenia/render-page
  twice on the same page: the second visit must be fast and come from the cache (its headers or the
  comment at the end of the page).
- Personal pages (cart, checkout, account, forms that show a name) are never cached: WooCommerce
  asks for it, but check with render-page twice; add them to cache_rejected_uri if needed.
- Turning the cache on or off, the expert mode (mod_rewrite, which writes .htaccess) and the CDN
  stay in wp-admin (Settings › WP Super Cache): say what to change and let the user do it.
- Traps: in expert mode the rules in .htaccess serve pages without PHP, so a change of the settings
  may need the rules updated in wp-admin. After deactivating the plugin, advanced-cache.php and
  define('WP_CACHE', true) in wp-config.php can stay: the plugin removes them only from its own
  screen.
- The whole cache is emptied with synenia/flush-cache; one page with synenia/wpsc-clear-page.
MD;
	}

	/** Whether the site has WooCommerce: the shop pages must stay out of the cache. */
	public static function shop(): bool {
		return class_exists( 'WooCommerce' );
	}
}
