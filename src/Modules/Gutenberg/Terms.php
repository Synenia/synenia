<?php
/**
 * Categories, tags (and the taxonomies of the content types) and the featured image of a post,
 * set by create-draft and update-content and carried to the original by publish-draft (#116). A
 * term that does not exist is never created here: the error lists the terms there are.
 */

namespace Synenia\Modules\Gutenberg;

use Synenia\Journal\Target;
use WP_Error;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

final class Terms {

	/** Meta of an old draft copy (before #177) whose terms and featured image are its own: publish-draft carries them. */
	const COPIED = '_synenia_terms_copied';

	/** Terms named in an error, at most. */
	const LISTED = 30;

	/** The properties of the input. */
	public static function schema(): array {
		return array(
			'terms'          => array(
				'type'                 => 'object',
				'description'          => 'Categories, tags and other taxonomies of this content type: taxonomy => list of term ids or slugs, e.g. {"category":["guides"],"post_tag":[12,"ga4"]}. A term that does not exist is refused (see synenia/list-terms). On a published item it changes the live page at once (WordPress keeps no unpublished version of terms): it needs confirm=true.',
				'additionalProperties' => array(
					'type'  => 'array',
					'items' => array( 'type' => array( 'integer', 'string' ) ),
				),
			),
			'terms_mode'     => array(
				'type'        => 'string',
				'enum'        => array( 'set', 'add', 'remove' ),
				'default'     => 'set',
				'description' => 'set replaces the terms of each taxonomy given; add and remove change only those sent.',
			),
			'featured_media' => array(
				'type'        => 'integer',
				'minimum'     => 0,
				'description' => 'Id of an image of the media library as featured image; 0 removes it.',
			),
		);
	}

	/** Whether the input changes terms or the featured image. Pure. */
	public static function wanted( array $input ): bool {
		return ! empty( $input['terms'] ) || array_key_exists( 'featured_media', $input );
	}

	/**
	 * The terms after the change. Pure.
	 *
	 * @param int[] $now Ids now.
	 * @param int[] $ids Ids sent.
	 * @return int[]
	 */
	public static function merge( array $now, array $ids, string $mode ): array {
		$now = array_map( 'intval', $now );
		$ids = array_map( 'intval', $ids );
		if ( 'add' === $mode ) {
			return array_values( array_unique( array_merge( $now, $ids ) ) );
		}
		if ( 'remove' === $mode ) {
			return array_values( array_diff( $now, $ids ) );
		}
		return array_values( array_unique( $ids ) );
	}

	/**
	 * The terms sent, as ids by taxonomy, checked against the content type; or a WP_Error that
	 * names what is wrong and what there is.
	 *
	 * @return array<string, int[]>|WP_Error
	 */
	public static function resolve( array $input, string $post_type ) {
		$out = array();
		foreach ( (array) ( $input['terms'] ?? array() ) as $taxonomy => $list ) {
			$taxonomy = (string) $taxonomy;
			if ( ! taxonomy_exists( $taxonomy ) || ! is_object_in_taxonomy( $post_type, $taxonomy ) ) {
				return new WP_Error( 'synenia_bad_terms', 'terms: ' . $taxonomy . ' is not a taxonomy of ' . $post_type . '. Taxonomies of ' . $post_type . ': ' . implode( ', ', get_object_taxonomies( $post_type ) ) . '.' );
			}
			$ids = array();
			foreach ( (array) $list as $one ) {
				$term = is_int( $one ) || ctype_digit( (string) $one ) ? get_term( (int) $one, $taxonomy ) : get_term_by( 'slug', sanitize_title( (string) $one ), $taxonomy );
				if ( ! $term || is_wp_error( $term ) ) {
					return new WP_Error( 'synenia_bad_terms', 'terms: no ' . $taxonomy . ' "' . (string) $one . '" on this site. It is not created here. There are: ' . self::available( $taxonomy ) . '.' );
				}
				$ids[] = (int) $term->term_id;
			}
			$out[ $taxonomy ] = $ids;
		}
		if ( array_key_exists( 'featured_media', $input ) ) {
			$media = (int) $input['featured_media'];
			if ( $media > 0 && ( 'attachment' !== get_post_type( $media ) || ! wp_attachment_is_image( $media ) ) ) {
				return new WP_Error( 'synenia_bad_media', 'featured_media: ' . $media . ' is not an image of the media library (synenia/upload-media adds one).' );
			}
			if ( ! post_type_supports( $post_type, 'thumbnail' ) ) {
				return new WP_Error( 'synenia_bad_media', 'featured_media: ' . $post_type . ' has no featured image on this site.' );
			}
		}
		return $out;
	}

	/** Some terms of a taxonomy, "slug (id)", for an error. */
	private static function available( string $taxonomy ): string {
		$terms = get_terms(
			array(
				'taxonomy'   => $taxonomy,
				'hide_empty' => false,
				'number'     => self::LISTED,
				'orderby'    => 'count',
				'order'      => 'DESC',
			)
		);
		if ( is_wp_error( $terms ) || ! $terms ) {
			return 'none';
		}
		return implode( ', ', array_map( static fn( $t ) => $t->slug . ' (' . $t->term_id . ')', $terms ) );
	}

	/**
	 * What the journal keeps before the change: the terms of the taxonomies sent and the featured
	 * image.
	 *
	 * @return Target[]
	 */
	public static function targets( int $post_id, array $input ): array {
		$out = array();
		foreach ( array_keys( (array) ( $input['terms'] ?? array() ) ) as $taxonomy ) {
			$out[] = Target::post_terms( $post_id, (string) $taxonomy );
		}
		if ( array_key_exists( 'featured_media', $input ) ) {
			$out[] = Target::post_meta( $post_id, '_thumbnail_id' );
		}
		return $out;
	}

	/**
	 * Sets the terms and the featured image of a post (resolve() first).
	 *
	 * @param array<string, int[]> $resolved Ids by taxonomy.
	 * @return array{terms: array, featured_media: int}|WP_Error
	 */
	public static function apply( int $post_id, array $resolved, array $input ) {
		$mode = (string) ( $input['terms_mode'] ?? 'set' );
		foreach ( $resolved as $taxonomy => $ids ) {
			$now  = wp_get_object_terms( $post_id, $taxonomy, array( 'fields' => 'ids' ) );
			$done = wp_set_object_terms( $post_id, self::merge( is_wp_error( $now ) ? array() : $now, $ids, $mode ), $taxonomy );
			if ( is_wp_error( $done ) ) {
				return $done;
			}
		}
		if ( array_key_exists( 'featured_media', $input ) ) {
			$media = (int) $input['featured_media'];
			if ( $media > 0 ) {
				set_post_thumbnail( $post_id, $media );
			} else {
				delete_post_thumbnail( $post_id );
			}
		}
		return self::of( $post_id );
	}

	/**
	 * The terms and the featured image of an old draft copy go to its original when publish-draft
	 * publishes it (#177: no copy is made any more; a copy made before 1.2 has no mark and carries none).
	 */
	public static function copy( int $from, int $to, bool $mark = true ): void {
		foreach ( get_object_taxonomies( (string) get_post_type( $from ) ) as $taxonomy ) {
			$ids = wp_get_object_terms( $from, $taxonomy, array( 'fields' => 'ids' ) );
			if ( ! is_wp_error( $ids ) ) {
				wp_set_object_terms( $to, array_map( 'intval', $ids ), $taxonomy );
			}
		}
		$thumb = (int) get_post_thumbnail_id( $from );
		if ( $thumb ) {
			set_post_thumbnail( $to, $thumb );
		} else {
			delete_post_thumbnail( $to );
		}
		if ( $mark ) {
			update_post_meta( $to, self::COPIED, 1 );
		}
	}

	/** Whether publish-draft carries the terms and the featured image of this copy. */
	public static function carried( int $copy ): bool {
		return (bool) get_post_meta( $copy, self::COPIED, true );
	}

	/**
	 * What the journal keeps of the original before publish-draft carries the terms: every taxonomy
	 * of the type and the featured image.
	 *
	 * @return Target[]
	 */
	public static function all_targets( int $post_id ): array {
		$out = array();
		foreach ( get_object_taxonomies( (string) get_post_type( $post_id ) ) as $taxonomy ) {
			$out[] = Target::post_terms( $post_id, $taxonomy );
		}
		$out[] = Target::post_meta( $post_id, '_thumbnail_id' );
		return $out;
	}

	/** The terms of every taxonomy and the featured image of a post, for get-content. */
	public static function of( int $post_id ): array {
		$terms = array();
		foreach ( get_object_taxonomies( (string) get_post_type( $post_id ) ) as $taxonomy ) {
			if ( in_array( $taxonomy, array( 'post_format', 'wp_theme', 'wp_template_part_area' ), true ) ) {
				continue;
			}
			$list = wp_get_object_terms( $post_id, $taxonomy );
			if ( ! is_wp_error( $list ) ) {
				$terms[ $taxonomy ] = array_map(
					static fn( $t ) => array(
						'id'   => (int) $t->term_id,
						'slug' => (string) $t->slug,
						'name' => (string) $t->name,
					),
					$list
				);
			}
		}
		return array(
			'terms'          => (object) $terms,
			'featured_media' => (int) get_post_thumbnail_id( $post_id ),
		);
	}
}
