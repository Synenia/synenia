<?php

namespace Synenia\Modules\Gutenberg\Abilities;

use Synenia\Journal\Target;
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

final class Update_Content extends Ability {

	public $name        = 'update-content';
	public $label       = 'Update content';
	public $description = 'Changes title, content (block markup, or blocks that Synenia writes as markup), excerpt, slug or template. Drafts: changed directly. Published pages and posts: the change goes to a linked draft copy (returned in draft_copy), the live original does not change until publish-draft. Synced patterns and menus: changed at once, need confirm=true after the user approved.';
	public $category    = 'gutenberg';
	public $risk        = Risk::WRITE;
	public $capability  = 'edit_posts';
	public $post_field  = 'id';

	public function schema(): array {
		return Schema::object(
			array(
				'id'       => array( 'type' => 'integer', 'minimum' => 1 ),
				'title'    => array( 'type' => 'string' ),
				'content'  => array( 'type' => 'string' ),
				'blocks'   => Builder::schema(),
				'blocks_at' => Builder::at_schema(),
				'excerpt'  => array( 'type' => 'string' ),
				'slug'     => array( 'type' => 'string' ),
				'template' => array( 'type' => 'string', 'description' => 'Page template slug; empty = default.' ),
				'confirm'  => array( 'type' => 'boolean', 'default' => false, 'description' => 'Only for synced patterns and menus, after the user approved.' ),
			),
			array( 'id' )
		);
	}

	/** The draft itself, the open copy of a published item, or the pattern/menu. */
	public function targets( Call $call ): array {
		$id   = (int) ( $call->input['id'] ?? 0 );
		$type = (string) get_post_type( $id );
		$template = array_key_exists( 'template', $call->input );
		if ( in_array( $type, Content::LIVE, true ) || in_array( get_post_status( $id ), Content::DRAFT_STATUSES, true ) ) {
			return $template ? array( Target::post( $id ), Target::post_meta( $id, '_wp_page_template' ) ) : array( Target::post( $id ) );
		}
		$copy = Content::find_draft_copy( $id );
		if ( ! $copy ) {
			return array();
		}
		return $template ? array( Target::post( $copy ), Target::post_meta( $copy, '_wp_page_template' ) ) : array( Target::post( $copy ) );
	}

	/**
	 * What the page holds now, where blocks_at changes a piece: the draft itself, or the open draft
	 * copy of a published item (else the original, which the copy starts from).
	 */
	private static function current( int $id ): callable {
		return static function () use ( $id ): ?string {
			$source = in_array( get_post_status( $id ), Content::DRAFT_STATUSES, true ) || in_array( get_post_type( $id ), Content::LIVE, true ) ? $id : ( Content::find_draft_copy( $id ) ?? $id );
			$post   = get_post( $source );
			return $post ? (string) $post->post_content : null;
		};
	}

	/** Blocks written as markup first, then no script in what the AI writes (Safety\Script_Guard), checked before the confirmation. */
	public function authorize( array $input ): ?\WP_Error {
		$built = Builder::from_input( $input, null, self::current( (int) ( $input['id'] ?? 0 ) ) );
		if ( is_wp_error( $built ) ) {
			return $built;
		}
		$sent  = $input;
		$input = $built ?? $input;
		$check = array_intersect_key( $input, array_flip( array( 'title', 'content', 'excerpt' ) ) );
		if ( isset( $sent['blocks_at'] ) ) {
			// Only the new piece (reopened #2): a script a person put elsewhere in the page is not the AI's,
			// and must not stop every change nor lead the AI to remove it.
			$check['content'] = \Synenia\Modules\Gutenberg\Blocks\Markup::serialize( (array) ( $sent['blocks'] ?? array() ), Builder::registered() );
		}
		return parent::authorize( $input ) ?? \Synenia\Safety\Script_Guard::check( $check, $input );
	}

	/** blocks become content, then the ability works as before; the note says when WordPress is not the version of the templates, the advice what would not adapt to phones. */
	public function run( Call $call ) {
		$built = Builder::from_input( $call->input, null, self::current( (int) ( $call->input['id'] ?? 0 ) ) );
		if ( is_wp_error( $built ) ) {
			return $built;
		}
		if ( null === $built ) {
			return $this->write( $call );
		}
		$blocks      = (array) ( $call->input['blocks'] ?? array() );
		$call->input = $built;
		$result      = $this->write( $call );
		return is_array( $result ) ? $result + Builder::note( (string) get_bloginfo( 'version' ) ) + Builder::advice( $blocks ) : $result;
	}

	private function write( Call $call ) {
		$input  = $call->input;
		$id     = (int) $input['id'];
		$type   = (string) get_post_type( $id );
		$route  = Content::route( $type );
		$fields = Content::fields( $input );
		if ( is_wp_error( $route ) ) {
			return $route;
		}
		if ( ! $fields ) {
			return new \WP_Error( 'synenia_nothing_to_update', 'Nothing to change: pass title, content, excerpt, slug or template.' );
		}
		if ( in_array( $type, Content::LIVE, true ) ) {
			if ( ! $call->confirm ) {
				return new \WP_Error( 'synenia_confirm_required', 'Synced patterns and menus change on the live site at once: describe the change to the user, get approval, then call again with confirm=true.' );
			}
			$item = Rest::request( 'POST', $route . '/' . $id, $fields );
			return is_wp_error( $item ) ? $item : Content::shape( $item );
		}
		if ( in_array( get_post_status( $id ), Content::DRAFT_STATUSES, true ) ) {
			$item = Rest::request( 'POST', $route . '/' . $id, $fields );
			return is_wp_error( $item ) ? $item : Content::shape( $item );
		}

		if ( isset( $fields['slug'] ) ) {
			return new \WP_Error( 'synenia_slug_on_published', 'The slug of a published item cannot change through a draft copy (it would be lost on publish). Tell the user: changing a live URL needs a redirect.' );
		}
		$copy_id = Content::find_draft_copy( $id );
		if ( $copy_id ) {
			$item = Rest::request( 'POST', $route . '/' . $copy_id, $fields );
		} else {
			$original = Rest::request( 'GET', $route . '/' . $id, array( 'context' => 'edit' ) );
			if ( is_wp_error( $original ) ) {
				return $original;
			}
			$params = array_merge(
				array(
					'title'    => $original['title']['raw'] ?? '',
					'content'  => $original['content']['raw'] ?? '',
					'excerpt'  => $original['excerpt']['raw'] ?? '',
					'parent'   => $original['parent'] ?? 0,
					'template' => $original['template'] ?? '',
				),
				$fields,
				array( 'status' => 'draft' )
			);
			unset( $params['slug'] ); // The copy keeps a slug of its own; the original keeps its URL.
			$item = Rest::request( 'POST', $route, $params );
			// The inherited template may not exist in the active theme: try again without it.
			if ( is_wp_error( $item ) && ! isset( $fields['template'] ) && 'rest_invalid_param' === $item->get_error_code() ) {
				unset( $params['template'] );
				$item = Rest::request( 'POST', $route, $params );
			}
			if ( ! is_wp_error( $item ) ) {
				update_post_meta( (int) $item['id'], Content::DRAFT_META, $id );
			}
		}
		if ( is_wp_error( $item ) ) {
			return $item;
		}
		return array(
			'original_id' => $id,
			'message'     => 'Change saved in a draft copy. The live original did not change: publish the copy with publish-draft when the user approves.',
			'draft_copy'  => Content::shape( $item ),
		);
	}
}
