<?php

namespace Synenia\Modules\Wp_Rocket\Abilities;

use Synenia\Modules\Cache_Settings\Get_Settings as Base;
use Synenia\Modules\Cache_Settings\Store;
use Synenia\Modules\Wp_Rocket\Config;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

final class Get_Settings extends Base {

	public $name        = 'rocket-get-settings';
	public $label       = 'WP Rocket: read the settings';
	public $description = 'The settings of WP Rocket from the option wp_rocket_settings (logged-in visitors, phones, life of a page, addresses, cookies and browsers never cached, query strings, preload, minify of CSS and JavaScript; read only: deferred and delayed scripts, combine, unused CSS, lazy load, CDN), what can change with synenia/rocket-set-setting, what stays in wp-admin and why, and advice. Read only.';
	public $category    = 'wp-rocket';

	protected function store(): Store {
		return new Config();
	}
}
