<?php

namespace Synenia\Modules\Litespeed_Cache\Abilities;

use Synenia\Modules\Cache_Settings\Get_Settings as Base;
use Synenia\Modules\Cache_Settings\Store;
use Synenia\Modules\Litespeed_Cache\Config;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

final class Get_Settings extends Base {

	public $name        = 'litespeed-get-settings';
	public $label       = 'LiteSpeed Cache: read the settings';
	public $description = 'The settings of LiteSpeed Cache (page cache on or off, private cache for logged-in visitors, commenters, REST, login page, phones, life of public, private and front pages and feeds, addresses, cookies, browsers and query strings never cached, crawler, minify and combine of CSS, JavaScript and HTML), what can change with synenia/litespeed-set-setting, what stays in wp-admin and why, and advice. Read only.';
	public $category    = 'litespeed-cache';

	protected function store(): Store {
		return new Config();
	}
}
