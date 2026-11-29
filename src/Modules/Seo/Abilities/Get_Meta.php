<?php

namespace Synenia\Modules\Seo\Abilities;

use Synenia\Kernel\Ability;
use Synenia\Kernel\Call;
use Synenia\Kernel\Risk;
use Synenia\Kernel\Schema;
use Synenia\Modules\Seo\Seo;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

final class Get_Meta extends Ability {

	public $name        = 'seo-get-meta';
	public $label       = 'Get SEO meta';
	public $description = 'SEO title, meta description, focus keyword, canonical URL and noindex of a post or page, from the active SEO plugin (Rank Math or Yoast). The same fields work with both. noindex reflects the post setting only (not post type defaults or private/password-protected rules).';
	public $category    = 'seo';
	public $risk        = Risk::READ;
	public $capability  = 'edit_posts';
	public $post_field  = 'post_id';

	public function schema(): array {
		return Schema::object( array( 'post_id' => array( 'type' => 'integer', 'minimum' => 1 ) ), array( 'post_id' ) );
	}

	public function run( Call $call ) {
		$provider = Seo::provider();
		$post_id  = (int) $call->input['post_id'];
		if ( ! $provider ) {
			return new \WP_Error( 'synenia_no_seo_plugin', 'No supported SEO plugin (Rank Math or Yoast) is active on this site.' );
		}
		if ( ! get_post( $post_id ) ) {
			return new \WP_Error( 'synenia_post_not_found', 'Post not found: ' . $post_id );
		}
		return Seo::read( $provider, $post_id );
	}
}
