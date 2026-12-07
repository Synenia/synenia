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

final class Update_Site_Identity extends Ability {

	/** Field => option it is stored in. */
	const OPTIONS = array(
		'title'       => 'blogname',
		'description' => 'blogdescription',
		'site_logo'   => 'site_logo',
		'site_icon'   => 'site_icon',
	);

	public $name        = 'update-site-identity';
	public $label       = 'Update site identity';
	public $description = 'Sets site title, tagline, logo (site_logo, media id) and/or site icon (site_icon, square media id, at least 512 px). Visible at once: requires confirm=true. Undoable from the journal.';
	public $category    = 'gutenberg';
	public $risk        = Risk::DESTRUCTIVE;
	public $aliases     = array( 'tagline' => 'description', 'motto' => 'description', 'name' => 'title' );
	public $frontend    = true;

	public function schema(): array {
		return Schema::object(
			array(
				'title'       => array( 'type' => 'string' ),
				'description' => array( 'type' => 'string', 'description' => 'The tagline (motto) of the site, under the title.' ),
				'site_logo'   => array( 'type' => 'integer', 'minimum' => 0 ),
				'site_icon'   => array( 'type' => 'integer', 'minimum' => 0 ),
			)
		);
	}

	public function targets( Call $call ): array {
		$targets = array();
		foreach ( self::OPTIONS as $field => $option ) {
			if ( array_key_exists( $field, $call->input ) ) {
				$targets[] = Target::option( $option );
			}
		}
		return $targets;
	}

	public function run( Call $call ) {
		$params = array_intersect_key( $call->input, self::OPTIONS );
		if ( ! $params ) {
			return new \WP_Error( 'synenia_nothing_to_update', 'Pass title, description, site_logo and/or site_icon.' );
		}
		$settings = Rest::request( 'POST', '/wp/v2/settings', $params );
		return is_wp_error( $settings ) ? $settings : array_intersect_key( $settings, array_flip( array( 'title', 'description', 'url', 'site_logo', 'site_icon' ) ) );
	}
}
