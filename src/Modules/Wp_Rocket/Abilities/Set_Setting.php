<?php

namespace Synenia\Modules\Wp_Rocket\Abilities;

use Synenia\Modules\Cache_Settings\Set_Setting as Base;
use Synenia\Modules\Cache_Settings\Store;
use Synenia\Modules\Wp_Rocket\Config;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

final class Set_Setting extends Base {

	public $name        = 'rocket-set-setting';
	public $label       = 'WP Rocket: change a setting';
	public $description = 'Changes one setting of WP Rocket through the plugin\'s own update_rocket_option (WP Rocket then rewrites its config file and .htaccess and clears the cache, as when its settings page is saved): field is one of the names in can_change of synenia/rocket-get-settings, value its new value (true/false, a whole number, a unit, or the whole list for the addresses, cookies and browsers never cached, regular expressions as in its settings page). Call with dry_run first to see the value before and after and the warnings. The change journal keeps the option, wp-rocket-config and .htaccess, and advanced-cache.php for cache_mobile and do_caching_mobile_files (which rewrite it): synenia/undo-change puts them back. WP_CACHE in wp-config.php is never written here. Deferred and delayed scripts, combine, unused CSS, lazy load and the CDN stay in wp-admin.';
	public $category    = 'wp-rocket';

	protected function store(): Store {
		return new Config();
	}
}
