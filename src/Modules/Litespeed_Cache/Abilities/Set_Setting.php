<?php

namespace Synenia\Modules\Litespeed_Cache\Abilities;

use Synenia\Modules\Cache_Settings\Set_Setting as Base;
use Synenia\Modules\Cache_Settings\Store;
use Synenia\Modules\Litespeed_Cache\Config;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

final class Set_Setting extends Base {

	public $name        = 'litespeed-set-setting';
	public $label       = 'LiteSpeed Cache: change a setting';
	public $description = 'Changes one setting of LiteSpeed Cache through the plugin\'s own update_confs (as its settings pages do: it clears the cache and writes its rules in .htaccess): field is one of the names in can_change of synenia/litespeed-get-settings, value its new value (true/false, a whole number, or the whole list for the addresses, cookies, browsers and query strings never cached; these are plain texts, not regular expressions). Call with dry_run first to see the value before and after and the warnings. The change journal keeps the option and .htaccess: synenia/undo-change puts them back. Turning the page cache on or off (it writes WP_CACHE in wp-config.php), browser cache, roles, variants by cookie, deferred scripts, CDN and guest mode stay in wp-admin.';
	public $category    = 'litespeed-cache';

	protected function store(): Store {
		return new Config();
	}
}
