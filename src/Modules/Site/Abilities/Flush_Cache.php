<?php

namespace Synenia\Modules\Site\Abilities;

use Synenia\Kernel\Ability;
use Synenia\Kernel\Call;
use Synenia\Kernel\Risk;
use Synenia\Kernel\Schema;
use Synenia\Modules\Site\Site;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

final class Flush_Cache extends Ability {

	public $name        = 'flush-cache';
	public $label       = 'Flush caches';
	public $description = 'Flushes the object cache and the page caches of known plugins (LiteSpeed, WP Rocket, W3TC, WP Super Cache, WP Fastest Cache, Autoptimize, SiteGround, Breeze, Cache Enabler, Hummingbird) and Elementor CSS. Runs automatically after front-end changes.';
	public $category    = 'site';
	public $risk        = Risk::WRITE;

	public function schema(): array {
		return Schema::object( array() );
	}

	public function run( Call $call ) {
		return Site::flush_cache();
	}
}
