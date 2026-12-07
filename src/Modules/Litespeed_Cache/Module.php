<?php

namespace Synenia\Modules\Litespeed_Cache;

use Synenia\Modules\Base_Module;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/** LiteSpeed Cache through Synenia (#120): its settings read and changed one at a time. */
final class Module extends Base_Module {

	protected $id          = 'litespeed-cache';
	protected $label       = 'LiteSpeed Cache';
	protected $description = 'LiteSpeed Cache through Synenia: its settings (page cache, logged-in visitors, life of the pages, pages, cookies and browsers never cached, crawler, minify) read and changed one at a time with a preview and undo.';

	public function kind(): string {
		return 'integration';
	}

	public function is_available(): bool {
		return defined( 'LSCWP_V' );
	}

	public function abilities(): array {
		return array(
			new Abilities\Get_Settings(),
			new Abilities\Set_Setting(),
		);
	}

	public function guide(): string {
		return <<<'MD'
# LiteSpeed Cache through Synenia

- Read first with synenia/litespeed-get-settings: the values, can_change, read_only (what stays in
  wp-admin and why) and advice.
- Change one setting per call with synenia/litespeed-set-setting (dry_run first, then confirm=true
  after the user's yes). It saves through the plugin's own update_confs, as its settings pages do:
  it clears what the change needs and writes its rules in .htaccess. The change journal keeps the
  option and .htaccess: synenia/undo-change puts them back.
- Lists are sent whole: read them, add or remove the item, send the new list. They are plain texts,
  not regular expressions: cache-exc takes a part of the path, with ^ for the start and $ for the
  end (^/cart/$); cache-exc_cookies whole cookie names; cache-exc_useragents a part of the name.
- The page cache works only on a LiteSpeed server or behind QUIC.cloud: on another server the
  settings save but no page comes from this cache. render-page shows x-litespeed-cache.
- The page cache on or off (cache) stays in wp-admin, LiteSpeed Cache › Cache › Cache: it writes
  WP_CACHE in wp-config.php, which the change journal does not keep.
- Values that usually work: cache-ttl_pub 604800 (the plugin clears a page when it
  changes); cache-priv only for a site with logged-in users that are many and see the same pages;
  the WooCommerce pages are left out by the plugin itself, check them twice with render-page.
- Minify and combine (optm-*): one at a time, then check the pages with forms, menus, the cookie
  banner and purchases. Deferred or delayed scripts, the CDN and QUIC.cloud stay in wp-admin.
- After a change: synenia/render-page twice on the same page, or synenia/cache-why.
- The whole cache is emptied with synenia/flush-cache.
MD;
	}
}
