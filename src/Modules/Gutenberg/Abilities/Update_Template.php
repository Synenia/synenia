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

final class Update_Template extends Ability {

	public $name        = 'update-template';
	public $label       = 'Update template';
	public $description = 'Replaces the block markup of a template or template part (e.g. header, footer). A template from the theme file becomes a customized copy (the file stays untouched; first customizations are not in the journal, later ones are undoable). Visible on the site at once: requires confirm=true.';
	public $category    = 'gutenberg';
	public $risk        = Risk::DESTRUCTIVE;
	public $frontend    = true;
	public $capability  = 'edit_theme_options';

	public function schema(): array {
		return Schema::object(
			array(
				'id'      => array( 'type' => 'string' ),
				'type'    => Site::template_type_schema(),
				'content' => array( 'type' => 'string' ),
			),
			array( 'id', 'content' )
		);
	}

	public function targets( Call $call ): array {
		$post = Site::template_post_id( (string) ( $call->input['id'] ?? '' ), (string) ( $call->input['type'] ?? 'template' ) );
		return $post ? array( Target::post( $post ) ) : array();
	}

	/** No script in what the AI writes (Safety\Script_Guard), checked before the confirmation. */
	public function authorize( array $input ): ?\WP_Error {
		return parent::authorize( $input ) ?? \Synenia\Safety\Script_Guard::check( array_intersect_key( $input, array_flip( array( 'content' ) ) ), $input );
	}

	public function run( Call $call ) {
		if ( ! wp_is_block_theme() ) {
			return new \WP_Error( 'synenia_not_block_theme', 'Templates need a block theme; the active theme is a classic theme (use its Customizer or page builder).' );
		}
		$item = Rest::request( 'POST', Site::template_route( (string) ( $call->input['type'] ?? 'template' ) ) . '/' . $call->input['id'], array( 'content' => (string) $call->input['content'] ) );
		return is_wp_error( $item ) ? $item : Site::shape_template( $item );
	}
}
