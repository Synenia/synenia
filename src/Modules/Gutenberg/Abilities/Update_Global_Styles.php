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

final class Update_Global_Styles extends Ability {

	public $name        = 'update-global-styles';
	public $label       = 'Update global styles';
	public $description = 'Changes the user layer of the global styles (theme.json format: settings and/or styles). With merge=true send only what changes: objects are merged key by key, lists replaced, null removes a key. Without merge the whole layer is replaced: pass the whole object read with get-global-styles, keys left out are removed. Visible on the whole site at once: requires confirm=true. Undoable from the journal.';
	public $category    = 'gutenberg';
	public $risk        = Risk::DESTRUCTIVE;
	public $frontend    = true;
	public $capability  = 'edit_theme_options';

	public function schema(): array {
		return Schema::object(
			array(
				'settings' => array( 'type' => 'object' ),
				'styles'   => array( 'type' => 'object' ),
				'merge'    => array( 'type' => 'boolean', 'default' => false, 'description' => 'Merge into the current layer instead of replacing it.' ),
			)
		);
	}

	public function targets( Call $call ): array {
		$id = wp_is_block_theme() ? Site::user_styles_id() : 0;
		return $id ? array( Target::post( $id ) ) : array();
	}

	public function run( Call $call ) {
		if ( ! wp_is_block_theme() ) {
			return new \WP_Error( 'synenia_not_block_theme', 'Global styles need a block theme; the active theme is a classic theme.' );
		}
		$params = array_intersect_key( $call->input, array_flip( array( 'settings', 'styles' ) ) );
		if ( ! $params ) {
			return new \WP_Error( 'synenia_nothing_to_update', 'Pass settings and/or styles.' );
		}
		$id = Site::user_styles_id();
		if ( ! empty( $call->input['merge'] ) ) {
			$now = Rest::request( 'GET', '/wp/v2/global-styles/' . $id, array( 'context' => 'edit' ) );
			if ( is_wp_error( $now ) ) {
				return $now;
			}
			$params = \Synenia\Modules\Gutenberg\Block_Styles::merge(
				array( 'settings' => (array) ( $now['settings'] ?? array() ), 'styles' => (array) ( $now['styles'] ?? array() ) ),
				$params
			);
		}
		$item = Rest::request( 'POST', '/wp/v2/global-styles/' . $id, $params );
		if ( is_wp_error( $item ) ) {
			return $item;
		}
		return array(
			'id'       => $id,
			'settings' => $item['settings'] ?? array(),
			'styles'   => $item['styles'] ?? array(),
		);
	}
}
