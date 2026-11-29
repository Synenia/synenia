<?php

namespace Synenia\Modules\Gutenberg\Abilities;

use Synenia\Journal\Target;
use Synenia\Kernel\Ability;
use Synenia\Kernel\Call;
use Synenia\Kernel\Risk;
use Synenia\Kernel\Schema;
use Synenia\Modules\Gutenberg\Rest;
use Synenia\Modules\Gutenberg\Site;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

final class Get_Site_Identity extends Ability {

	public $name        = 'get-site-identity';
	public $label       = 'Get site identity';
	public $description = 'Site title, tagline, logo (media id) and site icon (favicon, media id).';
	public $category    = 'gutenberg';

	public function schema(): array {
		return Schema::object( array() );
	}

	public function run( Call $call ) {
		$settings = Rest::request( 'GET', '/wp/v2/settings' );
		return is_wp_error( $settings ) ? $settings : array_intersect_key( $settings, array_flip( array( 'title', 'description', 'url', 'site_logo', 'site_icon' ) ) );
	}
}
