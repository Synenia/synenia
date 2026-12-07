<?php

namespace Synenia\Modules\Wp_Rocket;

use Synenia\Modules\Base_Module;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/** WP Rocket through Synenia (#120): its settings read and changed one at a time. */
final class Module extends Base_Module {

	protected $id          = 'wp-rocket';
	protected $label       = 'WP Rocket';
	protected $description = 'WP Rocket through Synenia: its settings (logged-in visitors, phones, life of a page, pages, cookies and browsers never cached, preload, minify) read and changed one at a time with a preview and undo.';

	public function kind(): string {
		return 'integration';
	}

	public function is_available(): bool {
		return defined( 'WP_ROCKET_VERSION' );
	}

	public function abilities(): array {
		return array(
			new Abilities\Get_Settings(),
			new Abilities\Set_Setting(),
		);
	}

	public function guide(): string {
		return <<<'MD'
# WP Rocket through Synenia

- Read first with synenia/rocket-get-settings: the values, can_change, read_only (what stays in
  wp-admin and why) and advice.
- Change one setting per call with synenia/rocket-set-setting (dry_run first, then confirm=true
  after the user's yes). It saves through the plugin's own update_rocket_option: WP Rocket rewrites
  its config file and .htaccess and clears the cache, as when its settings page is saved. The
  change journal keeps the option, wp-content/wp-rocket-config and .htaccess: synenia/undo-change
  puts them back.
- Lists are sent whole: read them, add or remove the item, send the new list. cache_reject_uri,
  cache_reject_cookies and cache_reject_ua are regular expressions, as in the settings page
  (/members/(.*)).
- Values that usually work: cache_logged_user 0 on a site with accounts or a shop; a life
  (purge_cron_interval and purge_cron_unit) of 10 hours or more, since WP Rocket clears a page when
  it changes; manual_preload 1. WP Rocket leaves the WooCommerce pages out by itself: check them
  twice with render-page.
- Minify (minify_css, minify_js): one at a time, then check the pages with forms, menus, the cookie
  banner and purchases. Deferred or delayed scripts, combine, unused CSS, lazy load and the CDN stay
  in wp-admin (Settings › WP Rocket): they can break a page, say what to change and let the user
  do it.
- After a change: synenia/render-page twice on the same page, or synenia/cache-why.
- The whole cache is emptied with synenia/flush-cache.
MD;
	}
}
