<?php

namespace Synenia\Modules\Wp_Super_Cache\Abilities;

use Synenia\Kernel\Ability;
use Synenia\Kernel\Call;
use Synenia\Kernel\Risk;
use Synenia\Kernel\Schema;
use Synenia\Modules\Wp_Super_Cache\Config;
use Synenia\Modules\Wp_Super_Cache\Module;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

final class Get_Settings extends Ability {

	public $name        = 'wpsc-get-settings';
	public $label       = 'WP Super Cache: read the settings';
	public $description = 'The settings of WP Super Cache from wp-content/wp-cache-config.php (life of a cached page, garbage collection, preload, compression, clearing on edit, logged-in visitors, pages, cookies and browsers never cached, mobile, expert mode), whether preload is running, and advice: what is worth changing for speed and for the personal pages. Read only.';
	public $category    = 'wp-super-cache';
	public $risk        = Risk::READ;

	public function schema(): array {
		return Schema::object( array() );
	}

	public function run( Call $call ) {
		$path = Config::path();
		if ( ! is_readable( $path ) ) {
			return new \WP_Error( 'synenia_not_found', 'wp-content/wp-cache-config.php is not there: open Settings › WP Super Cache once in wp-admin, the plugin writes it.' );
		}
		$out            = Config::summary( Config::parse( (string) file_get_contents( $path ) ), Module::shop() ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents
		$out['preload'] = array(
			'running' => function_exists( 'wpsc_is_preload_active' ) ? (bool) wpsc_is_preload_active() : null,
		);
		$out['can_change'] = array_map( static fn( array $def ): string => $def['what'], Config::FIELDS );
		return $out;
	}
}
