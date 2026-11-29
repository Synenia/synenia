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

final class Get_Template extends Ability {

	public $name        = 'get-template';
	public $label       = 'Get template';
	public $description = 'Returns the block markup of a template or template part. id is theme//slug, e.g. twentytwentyfive//header.';
	public $category    = 'gutenberg';
	public $capability  = 'edit_theme_options';

	public function schema(): array {
		return Schema::object(
			array(
				'id'   => array( 'type' => 'string' ),
				'type' => Site::template_type_schema(),
			),
			array( 'id' )
		);
	}

	public function run( Call $call ) {
		if ( ! wp_is_block_theme() ) {
			return new \WP_Error( 'synenia_not_block_theme', 'Templates need a block theme; the active theme is a classic theme (use its Customizer or page builder).' );
		}
		$item = Rest::request( 'GET', Site::template_route( (string) ( $call->input['type'] ?? 'template' ) ) . '/' . $call->input['id'], array( 'context' => 'edit' ) );
		return is_wp_error( $item ) ? $item : Site::shape_template( $item, true );
	}
}
