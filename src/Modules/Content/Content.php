<?php
/**
 * Content read abilities: post types, posts, terms, users, menus.
 *
 * Changes to content belong to the builder modules (Gutenberg, Elementor...),
 * which know how each builder stores its data.
 */

namespace Synenia\Modules\Content;

use Synenia\Output\Export;
use Synenia\Output\Scrubber;

use WP_Error;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

final class Content {

	public static function post_types(): array {
		$out = array();
		foreach ( get_post_types( array(), 'objects' ) as $type ) {
			$out[] = array(
				'name'         => $type->name,
				'label'        => $type->label,
				'public'       => (bool) $type->public,
				'hierarchical' => (bool) $type->hierarchical,
				'show_in_rest' => (bool) $type->show_in_rest,
				'taxonomies'   => get_object_taxonomies( $type->name ),
				'count'        => array_sum( array_map( 'intval', (array) wp_count_posts( $type->name ) ) ),
			);
		}
		return array( 'post_types' => $out );
	}

	public static function list_posts( array $input ) {
		$args = array(
			'post_type'        => (string) ( $input['post_type'] ?? 'page' ),
			'post_status'      => 'any' === ( $input['status'] ?? 'any' ) ? array( 'publish', 'draft', 'pending', 'private', 'future' ) : (string) $input['status'],
			's'                => (string) ( $input['search'] ?? '' ),
			'posts_per_page'   => max( 1, min( 100, (int) ( $input['per_page'] ?? 20 ) ) ),
			'paged'            => max( 1, (int) ( $input['page'] ?? 1 ) ),
			'orderby'          => (string) ( $input['orderby'] ?? 'modified' ),
			'order'            => 'ASC' === strtoupper( (string) ( $input['order'] ?? 'DESC' ) ) ? 'ASC' : 'DESC',
			'no_found_rows'    => false,
		);
		if ( ! empty( $input['meta_key'] ) ) {
			$args['meta_key'] = (string) $input['meta_key']; // phpcs:ignore
		}
		if ( isset( $input['parent'] ) ) {
			$args['post_parent'] = (int) $input['parent'];
		}
		$query = new \WP_Query( $args );

		return array(
			'total' => (int) $query->found_posts,
			'pages' => (int) $query->max_num_pages,
			// The role is the ceiling: posts the user could not open in the editor are left out.
			'posts' => array_map( array( __CLASS__, 'summary' ), array_values( array_filter( $query->posts, static fn( $post ) => current_user_can( 'edit_post', $post->ID ) ) ) ),
		);
	}

	public static function summary( \WP_Post $post ): array {
		return array(
			'id'       => $post->ID,
			'type'     => $post->post_type,
			'title'    => $post->post_title,
			'status'   => $post->post_status,
			'slug'     => $post->post_name,
			'parent'   => $post->post_parent,
			'author'   => (int) $post->post_author,
			'date'     => $post->post_date_gmt,
			'modified' => $post->post_modified_gmt,
			'link'     => get_permalink( $post ),
			'template' => get_page_template_slug( $post ),
			'builder'  => self::builder( $post->ID, $post->post_content ),
		);
	}

	/** Which builder stores this post's layout. */
	public static function builder( int $id, string $content ): string {
		if ( 'builder' === get_post_meta( $id, '_elementor_edit_mode', true ) ) {
			return 'elementor';
		}
		if ( 'active' === get_post_meta( $id, '_aviaLayoutBuilder_active', true ) ) {
			return 'enfold';
		}
		if ( 'on' === get_post_meta( $id, '_et_pb_use_builder', true ) ) {
			return 'divi';
		}
		if ( get_post_meta( $id, '_bricks_page_content_2', true ) ) {
			return 'bricks';
		}
		if ( false !== strpos( $content, '[vc_row' ) ) {
			return 'wpbakery';
		}
		if ( function_exists( 'has_blocks' ) && has_blocks( $content ) ) {
			return 'gutenberg';
		}
		return '' === trim( $content ) ? 'empty' : 'classic';
	}

	public static function get_post( array $input ) {
		$post = get_post( (int) $input['id'] );
		if ( ! $post ) {
			return new WP_Error( 'synenia_not_found', 'Post not found: ' . (int) $input['id'] );
		}
		$out            = self::summary( $post );
		$out['excerpt'] = $post->post_excerpt;
		$out['content'] = $post->post_content;
		$out['terms']   = array();
		foreach ( get_object_taxonomies( $post->post_type ) as $taxonomy ) {
			$terms = wp_get_object_terms( $post->ID, $taxonomy, array( 'fields' => 'id=>name' ) );
			if ( ! is_wp_error( $terms ) && $terms ) {
				$out['terms'][ $taxonomy ] = $terms;
			}
		}
		$only = (string) ( $input['meta_key'] ?? '' );
		if ( '' !== $only ) {
			if ( ! metadata_exists( 'post', $post->ID, $only ) ) {
				return new WP_Error( 'synenia_not_found', 'Post ' . $post->ID . ' has no meta ' . $only . '.' );
			}
			$all = get_post_meta( $post->ID, $only );
			if ( is_array( $all ) && count( $all ) > 1 ) {
				// #79: a meta with more values (add_post_meta without unique): every value, each shortened.
				$values = array();
				foreach ( $all as $one ) {
					list( $short ) = self::shorten( self::scrub_meta( maybe_unserialize( $one ), $only ) );
					$values[]      = Export::value( $short );
				}
				return array( 'id' => $post->ID, 'meta_key' => $only, 'values' => $values );
			}
			$value = self::scrub_meta( maybe_unserialize( is_array( $all ) && $all ? $all[0] : '' ), $only );
			if ( ! is_string( $value ) ) {
				return array( 'id' => $post->ID, 'meta_key' => $only, 'value' => Export::value( $value ) );
			}
			$out = array_merge( array( 'id' => $post->ID, 'meta_key' => $only ), self::meta_piece( $value, max( 0, (int) ( $input['offset'] ?? 0 ) ), self::META_PIECE ) );
			return $out;
		}
		if ( $input['include_meta'] ?? true ) {
			$meta = array();
			$cut  = array();
			foreach ( get_post_meta( $post->ID ) as $key => $values ) {
				$values               = array_map( 'maybe_unserialize', $values );
				$value                = 1 === count( $values ) ? $values[0] : $values;
				list( $short, $note ) = self::shorten( self::scrub_meta( $value, (string) $key ) );
				$meta[ $key ]         = Export::value( $short );
				if ( null !== $note ) {
					$cut[ $key ] = $note + array( 'read_rest' => 'get-post with meta_key "' . $key . '" and offset 0, then next_offset, until it is null' );
				}
			}
			$out['meta'] = $meta;
			if ( $cut ) {
				$out['meta_truncated'] = $cut;
			}
		}
		return $out;
	}

	/**
	 * A meta value as the AI reads it: secrets redacted, also inside a JSON text (the data of a
	 * builder such as _elementor_data keeps the keys of its forms there; reopened #19). A JSON
	 * text without secrets comes back as it was, byte for byte. Pure.
	 *
	 * @param mixed $value The value, unserialized.
	 * @return mixed
	 */
	public static function scrub_meta( $value, string $key ) {
		return Scrubber::structured( $value, $key ); // JSON inside JSON too (second round of #19).
	}

	/** Bytes of a meta value shown when the whole post is read. */
	const META_PREVIEW = 20000;

	/** Bytes of a piece when one meta is read (meta_key). */
	const META_PIECE = 100000;

	/**
	 * A meta value as the whole post shows it: whole, or its first META_PREVIEW bytes and a note
	 * with its size (issue #19: the value is not followed by a text of ours, so what is shown is
	 * the start of the real value, and meta_truncated says it is not all). Pure.
	 *
	 * @return array{0: mixed, 1: array{bytes: int, shown: int}|null}
	 */
	public static function shorten( $value ): array {
		if ( ! is_string( $value ) || strlen( $value ) <= self::META_PREVIEW ) {
			return array( $value, null );
		}
		$short = mb_strcut( $value, 0, self::META_PREVIEW, 'UTF-8' );
		return array( $short, array( 'bytes' => strlen( $value ), 'shown' => strlen( $short ) ) );
	}

	/**
	 * One piece of a long value, from a byte offset, never splitting a letter. The pieces from
	 * offset 0, following next_offset until it is null, put together give the value. Pure.
	 *
	 * @return array{value: string, offset: int, bytes: int, next_offset: int|null}
	 */
	public static function meta_piece( string $value, int $offset, int $size ): array {
		$total = strlen( $value );
		$piece = $offset >= $total ? '' : mb_strcut( $value, $offset, $size, 'UTF-8' );
		if ( '' === $piece && $offset < $total ) {
			$piece = substr( $value, $offset, $size ); // Bytes that are not UTF-8: cut where asked, never stop early.
		}
		$end   = $offset + strlen( $piece );
		return array(
			'value'       => $piece,
			'offset'      => $offset,
			'bytes'       => $total,
			'next_offset' => $end < $total && '' !== $piece ? $end : null,
		);
	}

	public static function list_terms( array $input ) {
		$taxonomy = (string) ( $input['taxonomy'] ?? 'category' );
		if ( ! taxonomy_exists( $taxonomy ) ) {
			return new WP_Error( 'synenia_bad_taxonomy', 'Unknown taxonomy: ' . $taxonomy . '. Available: ' . implode( ', ', get_taxonomies() ) );
		}
		$terms = get_terms(
			array(
				'taxonomy'   => $taxonomy,
				'hide_empty' => false,
				'search'     => (string) ( $input['search'] ?? '' ),
				'number'     => max( 1, min( 500, (int) ( $input['limit'] ?? 100 ) ) ),
			)
		);
		if ( is_wp_error( $terms ) ) {
			return $terms;
		}
		return array(
			'taxonomy' => $taxonomy,
			'terms'    => array_map(
				static fn( $t ) => array(
					'id'     => $t->term_id,
					'name'   => $t->name,
					'slug'   => $t->slug,
					'parent' => $t->parent,
					'count'  => $t->count,
				),
				$terms
			),
		);
	}

	public static function list_users( array $input ) {
		$args = array(
			'number'  => max( 1, min( 200, (int) ( $input['limit'] ?? 50 ) ) ),
			'search'  => '' !== ( $input['search'] ?? '' ) ? '*' . $input['search'] . '*' : '',
			'role'    => (string) ( $input['role'] ?? '' ),
			'orderby' => 'ID',
		);
		$users = get_users( $args );
		return array(
			'users' => array_map(
				static fn( $u ) => array(
					'id'           => $u->ID,
					'login'        => $u->user_login,
					'email'        => $u->user_email,
					'display_name' => $u->display_name,
					'roles'        => array_values( $u->roles ),
					'registered'   => $u->user_registered,
				),
				$users
			),
		);
	}

	public static function list_menus(): array {
		$locations = get_nav_menu_locations();
		$out       = array();
		foreach ( wp_get_nav_menus() as $menu ) {
			$items = wp_get_nav_menu_items( $menu->term_id ) ?: array();
			$out[] = array(
				'id'        => $menu->term_id,
				'name'      => $menu->name,
				'locations' => array_keys( $locations, $menu->term_id, true ),
				'items'     => array_map(
					static fn( $i ) => array(
						'id'        => $i->ID,
						'title'     => $i->title,
						'url'       => $i->url,
						'parent'    => (int) $i->menu_item_parent,
						'object'    => $i->object,
						'object_id' => (int) $i->object_id,
					),
					$items
				),
			);
		}
		return array(
			'menus'              => $out,
			'registered_locations' => get_registered_nav_menus(),
			'block_navigation'   => (int) wp_count_posts( 'wp_navigation' )->publish,
		);
	}
}
