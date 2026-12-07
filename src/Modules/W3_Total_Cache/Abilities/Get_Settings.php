<?php

namespace Synenia\Modules\W3_Total_Cache\Abilities;

use Synenia\Modules\Cache_Settings\Get_Settings as Base;
use Synenia\Modules\Cache_Settings\Store;
use Synenia\Modules\W3_Total_Cache\Config;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

final class Get_Settings extends Base {

	public $name        = 'w3tc-get-settings';
	public $label       = 'W3 Total Cache: read the settings';
	public $description = 'The page cache settings of W3 Total Cache from wp-content/w3tc-config/master.php (page cache on or off and engine, logged-in visitors, addresses, cookies and browsers never cached, life of a page, query strings, home, feeds, 404, preload, minify, browser cache), what can change with synenia/w3tc-set-setting, what stays in wp-admin and why, and advice. Read only.';
	public $category    = 'w3-total-cache';

	protected function store(): Store {
		return new Config();
	}
}
