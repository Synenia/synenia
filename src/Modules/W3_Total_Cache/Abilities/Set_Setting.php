<?php

namespace Synenia\Modules\W3_Total_Cache\Abilities;

use Synenia\Modules\Cache_Settings\Set_Setting as Base;
use Synenia\Modules\Cache_Settings\Store;
use Synenia\Modules\W3_Total_Cache\Config;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

final class Set_Setting extends Base {

	public $name        = 'w3tc-set-setting';
	public $label       = 'W3 Total Cache: change a setting';
	public $description = 'Changes one page cache setting of W3 Total Cache through the plugin\'s own config and save (as its settings pages do: rules and clearing run as there): field is one of the names in can_change of synenia/w3tc-get-settings, value its new value (true/false, a whole number, or the whole list for the addresses (regular expressions), cookies and browsers never cached). Call with dry_run first to see the value before and after and the warnings. The change journal keeps w3tc-config/master.php and .htaccess: synenia/undo-change puts them back. Turning the page cache on or off, the engine, minify and the browser cache stay in wp-admin (they write advanced-cache.php, wp-config.php or server rules).';
	public $category    = 'w3-total-cache';

	protected function store(): Store {
		return new Config();
	}
}
