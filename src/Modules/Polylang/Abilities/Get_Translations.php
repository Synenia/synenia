<?php

namespace Synenia\Modules\Polylang\Abilities;

use Synenia\Kernel\Ability;
use Synenia\Kernel\Call;
use Synenia\Kernel\Risk;
use Synenia\Kernel\Schema;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

final class Get_Translations extends Ability {

	public $name        = 'polylang-get-translations';
	public $label       = 'Polylang: translations of a content';
	public $description = 'The language of a page or post and its translations, by language: id, title, status and address. Read only.';
	public $category    = 'polylang';
	public $risk        = Risk::READ;
	public $capability  = 'edit_posts';
	public $post_field  = 'post_id';
	public $aliases     = array( 'id' => 'post_id' );

	public function schema(): array {
		return Schema::object( array( 'post_id' => array( 'type' => 'integer', 'minimum' => 1 ) ), array( 'post_id' ) );
	}

	public function run( Call $call ) {
		$id   = (int) $call->input['post_id'];
		$lang = pll_get_post_language( $id );
		$out  = array();
		foreach ( (array) pll_get_post_translations( $id ) as $slug => $other ) {
			$post         = get_post( (int) $other );
			$out[ $slug ] = $post ? array(
				'id'     => (int) $post->ID,
				'title'  => get_the_title( $post ),
				'status' => $post->post_status,
				'link'   => (string) get_permalink( $post ),
			) : null;
		}
		return array(
			'post_id'      => $id,
			'language'     => $lang ? (string) $lang : null,
			'translations' => (object) $out,
		);
	}
}
