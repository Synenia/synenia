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

final class List_Templates extends Ability {

	public $name        = 'list-templates';
	public $label       = 'List templates';
	public $description = 'Lists the templates (home, page, single, archive…) or template parts (header, footer…) of the active block theme, showing which ones are customized.';
	public $category    = 'gutenberg';
	public $capability  = 'edit_theme_options';

	public function schema(): array {
		return Schema::object( array( 'type' => Site::template_type_schema() ) );
	}

	public function run( Call $call ) {
		if ( ! wp_is_block_theme() ) {
			return new \WP_Error( 'synenia_not_block_theme', 'Templates need a block theme; the active theme is a classic theme (use its Customizer or page builder).' );
		}
		$items = Rest::request( 'GET', Site::template_route( (string) ( $call->input['type'] ?? 'template' ) ), array( 'context' => 'edit' ) );
		return is_wp_error( $items ) ? $items : array( 'items' => array_map( array( Site::class, 'shape_template' ), $items ) );
	}
}
