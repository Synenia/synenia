<?php
/**
 * Pages, posts, synced patterns and navigation menus. Published pages and posts are never changed
 * directly: changes go to a linked draft copy, put online with publish-draft.
 */

namespace Synenia\Modules\Gutenberg;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

final class Content {

	/** Meta on a draft copy: id of the published original. */
	const DRAFT_META = '_synenia_draft_of';

	/** Same meta written by the old soluzionewp-site-abilities plugin (still read). */
	const LEGACY_META = '_swp_draft_of';

	const DRAFTABLE = array( 'page', 'post' );

	/**
	 * Public types of other plugins that are not content an AI should write: templates and parts of a
	 * builder. They are never offered in Settings › Content types.
	 */
	const NOT_CONTENT = array( 'elementor_library', 'e-floating-buttons', 'elementor_snippet', 'product_variation' );

	/** Changed at once on the live site (need confirm). */
	const LIVE = array( 'wp_block', 'wp_navigation' );

	const DRAFT_STATUSES = array( 'draft', 'pending', 'auto-draft' );

	public static function types(): array {
		return array_merge( self::draftable(), self::LIVE );
	}

	/**
	 * Types that go through draft copies: pages, posts and the content types an administrator turned on
	 * in Settings › Content types (those still registered on the site).
	 *
	 * @return string[]
	 */
	public static function draftable(): array {
		$chosen = (array) \Synenia\Policy\Settings::get( 'content_types' );
		return array_values( array_unique( array_merge( self::DRAFTABLE, array_intersect( $chosen, array_keys( self::candidates() ) ) ) ) );
	}

	/**
	 * Content types of the theme and the other plugins Synenia can edit when an administrator lets it:
	 * public, with the REST API and the editor, not built into WordPress, not a builder template.
	 *
	 * @return array<string, string> Name => label.
	 */
	public static function candidates(): array {
		$out = array();
		foreach ( get_post_types( array( 'public' => true, '_builtin' => false ), 'objects' ) as $type ) {
			if ( empty( $type->show_in_rest ) || ! post_type_supports( $type->name, 'editor' ) || in_array( $type->name, self::NOT_CONTENT, true ) ) {
				continue;
			}
			$out[ $type->name ] = (string) $type->labels->name;
		}
		return $out;
	}

	/**
	 * Why a content type is refused, in words the AI can repeat to the person. Pure.
	 *
	 * @param array<string, string> $candidates Content::candidates().
	 */
	public static function type_refusal( string $type, array $candidates ): string {
		if ( isset( $candidates[ $type ] ) ) {
			return sprintf( 'Synenia does not edit "%1$s" (%2$s) on this site yet. Tell the user: an administrator can let it in Synenia › Settings › Content types. Do not edit it another way.', $candidates[ $type ], $type );
		}
		return 'Content type not handled: ' . $type . ' (pages, posts, synced patterns, navigation menus, and the content types turned on in Settings › Content types).';
	}

	/** @return string|\WP_Error REST base route, e.g. '/wp/v2/pages'. */
	public static function route( string $type ) {
		$object = get_post_type_object( $type );
		if ( ! $object || ! in_array( $type, self::types(), true ) ) {
			return new \WP_Error( 'synenia_bad_type', self::type_refusal( $type, self::candidates() ) );
		}
		return '/' . ( $object->rest_namespace ?: 'wp/v2' ) . '/' . ( $object->rest_base ?: $type );
	}

	/**
	 * Why a page or post cannot go to the trash, or null when it can. The home page and the posts
	 * page are refused: without them the site breaks until the setting changes. Pure.
	 */
	public static function trash_refusal( int $id, string $type, string $status, int $front_page, int $posts_page, array $draftable = self::DRAFTABLE ): ?string {
		if ( ! in_array( $type, $draftable, true ) ) {
			return 'Only pages, posts and the content types turned on in Settings › Content types go to the trash with trash-content.';
		}
		if ( 'trash' === $status ) {
			return 'This item is already in the trash.';
		}
		if ( $id === $front_page ) {
			return 'This page is the home page of the site (Settings > Reading). Choose another home page first.';
		}
		if ( $id === $posts_page ) {
			return 'This page shows the posts of the site (Settings > Reading). Choose another posts page first.';
		}
		return null;
	}

	/** Original of a draft copy (new or legacy meta), 0 when it is not a copy. */
	public static function original_of( int $id ): int {
		$original = (int) get_post_meta( $id, self::DRAFT_META, true );
		return $original ? $original : (int) get_post_meta( $id, self::LEGACY_META, true );
	}

	/** Open draft copy of a published item, if any (new or legacy meta). */
	public static function find_draft_copy( int $original_id ): ?int {
		foreach ( array( self::DRAFT_META, self::LEGACY_META ) as $meta ) {
			$ids = get_posts(
				array(
					'post_type'      => get_post_type( $original_id ) ?: 'any',
					'post_status'    => array( 'draft', 'pending' ),
					'meta_key'       => $meta, // phpcs:ignore
					'meta_value'     => (string) $original_id, // phpcs:ignore
					'fields'         => 'ids',
					'posts_per_page' => 1,
				)
			);
			if ( $ids ) {
				return (int) $ids[0];
			}
		}
		return null;
	}

	/** Editable fields taken from the input. */
	public static function fields( array $input ): array {
		return array_intersect_key( $input, array_flip( array( 'title', 'content', 'excerpt', 'slug', 'parent', 'template' ) ) );
	}

	/** REST item reduced to the useful fields. */
	public static function shape( array $item, bool $with_content = false ): array {
		$id  = (int) $item['id'];
		$out = array(
			'id'           => $id,
			'type'         => $item['type'] ?? get_post_type( $id ),
			'title'        => $item['title']['raw'] ?? ( $item['title']['rendered'] ?? '' ),
			'status'       => $item['status'] ?? '',
			'slug'         => $item['slug'] ?? '',
			'modified'     => $item['modified'] ?? '',
			'link'         => $item['link'] ?? '',
			'preview_link' => get_preview_post_link( $id ) ?: '',
			'draft_of'     => self::original_of( $id ) ?: null,
			'draft_copy'   => self::find_draft_copy( $id ),
		);
		if ( $with_content ) {
			$out['content'] = $item['content']['raw'] ?? '';
			$out['excerpt'] = $item['excerpt']['raw'] ?? '';
			$out['parent']  = $item['parent'] ?? 0;
		}
		return $out;
	}
}
