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

final class Get_Global_Styles extends Ability {

	public $name        = 'get-global-styles';
	public $label       = 'Get global styles';
	public $description = 'Global styles of a block theme: the user layer (settings and styles, the one you change) and the theme base (palette, fonts, spacing).';
	public $category    = 'gutenberg';
	public $capability  = 'edit_theme_options';

	public function schema(): array {
		return Schema::object( array() );
	}

	public function run( Call $call ) {
		if ( ! wp_is_block_theme() ) {
			return new \WP_Error( 'synenia_not_block_theme', 'Global styles need a block theme; the active theme is a classic theme.' );
		}
		$id   = Site::user_styles_id();
		$user = Rest::request( 'GET', '/wp/v2/global-styles/' . $id, array( 'context' => 'edit' ) );
		if ( is_wp_error( $user ) ) {
			return $user;
		}
		$theme = Rest::request( 'GET', '/wp/v2/global-styles/themes/' . get_stylesheet() );
		return array(
			'id'           => $id,
			'theme'        => is_wp_error( $theme ) ? null : array(
				'settings' => $theme['settings'] ?? array(),
				'styles'   => $theme['styles'] ?? array(),
			),
			'user'         => array(
				'settings' => $user['settings'] ?? array(),
				'styles'   => $user['styles'] ?? array(),
			),
			// Variations the blocks can use with className "is-style-<name>" (set-block-style adds more).
			'block_styles' => \Synenia\Modules\Gutenberg\Block_Styles::registered(),
		);
	}
}
