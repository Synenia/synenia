<?php

namespace Synenia\Modules\Gutenberg\Abilities;

use Synenia\Kernel\Ability;
use Synenia\Kernel\Call;
use Synenia\Kernel\Risk;
use Synenia\Kernel\Schema;
use Synenia\Modules\Gutenberg\Blocks\Builder;
use Synenia\Modules\Gutenberg\Content;
use Synenia\Modules\Gutenberg\Rest;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

final class Create_Draft extends Ability {

	public $name        = 'create-draft';
	public $label       = 'Create draft';
	public $description = 'Creates a new page, post or item of a content type turned on in Settings as a draft, with block markup content, or blocks that Synenia writes as markup. Never publishes. A new draft is not in the change journal (move it to the trash if not wanted).';
	public $category    = 'gutenberg';
	public $risk        = Risk::WRITE;
	public $capability  = 'edit_posts';

	public function schema(): array {
		return Schema::object(
			array(
				'post_type' => array( 'type' => 'string', 'enum' => Content::draftable(), 'default' => 'page' ),
				'title'     => array( 'type' => 'string' ),
				'content'   => array( 'type' => 'string', 'description' => 'Block markup, e.g. <!-- wp:paragraph --><p>…</p><!-- /wp:paragraph -->' ),
				'blocks'    => Builder::schema(),
				'excerpt'   => array( 'type' => 'string' ),
				'slug'      => array( 'type' => 'string' ),
				'parent'    => array( 'type' => 'integer', 'minimum' => 0 ),
				'template'  => array( 'type' => 'string', 'description' => 'Page template slug; empty = default.' ),
			),
			array( 'title' )
		);
	}

	/** Blocks written as markup first, then no script in what the AI writes (Safety\Script_Guard), checked before the confirmation. */
	public function authorize( array $input ): ?\WP_Error {
		$built = Builder::from_input( $input );
		if ( is_wp_error( $built ) ) {
			return $built;
		}
		$input = $built ?? $input;
		return parent::authorize( $input ) ?? \Synenia\Safety\Script_Guard::check( array_intersect_key( $input, array_flip( array( 'title', 'content', 'excerpt' ) ) ), $input );
	}

	/** blocks become content, then the ability works as before; the note says when WordPress is not the version of the templates, the advice what would not adapt to phones. */
	public function run( Call $call ) {
		$built = Builder::from_input( $call->input );
		if ( is_wp_error( $built ) ) {
			return $built;
		}
		if ( null === $built ) {
			return $this->write( $call );
		}
		$blocks      = (array) $call->input['blocks'];
		$call->input = $built;
		$result      = $this->write( $call );
		return is_array( $result ) ? $result + Builder::note( (string) get_bloginfo( 'version' ) ) + Builder::advice( $blocks ) : $result;
	}

	private function write( Call $call ) {
		$route = Content::route( (string) ( $call->input['post_type'] ?? 'page' ) );
		if ( is_wp_error( $route ) ) {
			return $route;
		}
		$params           = Content::fields( $call->input );
		$params['status'] = 'draft';
		$item             = Rest::request( 'POST', $route, $params );
		return is_wp_error( $item ) ? $item : Content::shape( $item );
	}
}
