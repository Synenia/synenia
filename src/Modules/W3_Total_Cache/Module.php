<?php

namespace Synenia\Modules\W3_Total_Cache;

use Synenia\Modules\Base_Module;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/** W3 Total Cache through Synenia (#120): its settings read and changed one at a time. */
final class Module extends Base_Module {

	protected $id          = 'w3-total-cache';
	protected $label       = 'W3 Total Cache';
	protected $description = 'W3 Total Cache through Synenia: its page cache settings (logged-in visitors, pages, cookies and browsers never cached, life of a page, query strings, preload) read and changed one at a time with a preview and undo.';

	public function kind(): string {
		return 'integration';
	}

	public function is_available(): bool {
		return defined( 'W3TC' ) && class_exists( '\\W3TC\\Config' );
	}

	public function abilities(): array {
		return array(
			new Abilities\Get_Settings(),
			new Abilities\Set_Setting(),
		);
	}

	public function guide(): string {
		return <<<'MD'
# W3 Total Cache through Synenia

- Read first with synenia/w3tc-get-settings: the values, can_change, read_only (what stays in
  wp-admin and why) and advice.
- Change one setting per call with synenia/w3tc-set-setting (dry_run first, then confirm=true after
  the user's yes). It saves through the plugin's own config, as its settings pages do: the rules in
  .htaccess and the clearing of the cache run as there. The change journal keeps
  w3tc-config/master.php and .htaccess: synenia/undo-change puts them back.
- Lists (pgcache.reject.uri, pgcache.reject.cookie, pgcache.reject.ua) are sent whole: read them,
  add or remove the item, send the new list. pgcache.reject.uri holds regular expressions (W3TC
  matches them with ~…~i); cookies and browsers are a part of the name.
- Values that usually work: pgcache.reject.logged true (never a cached page for a logged-in
  visitor); the shop pages (/cart/, /checkout/, /my-account/) out of the cache; pgcache.cache.query
  false unless the site uses query strings for content; preload (pgcache.prime.enabled) with the
  sitemap set in Performance › Page Cache.
- Turning the page cache on or off, the engine, minify and the browser cache stay in wp-admin
  (Performance › General Settings): they write advanced-cache.php, WP_CACHE in wp-config.php or the
  rules of the server. Say what to change and let the user do it. If the settings live in the
  database (W3TC_CONFIG_DATABASE) nothing is written here.
- After a change: synenia/render-page twice on the same page, or synenia/cache-why.
- The whole cache is emptied with synenia/flush-cache.
MD;
	}
}
