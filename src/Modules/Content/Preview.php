<?php
/**
 * Lets Synenia read a page that is not published yet as a visitor would see it: for one request,
 * with a token that lasts two minutes and is made only for who may edit that post. Without the
 * token nothing changes for anybody.
 */

namespace Synenia\Modules\Content;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

final class Preview {

	const QUERY = 'synenia_preview';

	/** Seconds a token lasts. */
	const TTL = 120;

	/** Statuses that can be previewed. */
	const STATUSES = array( 'draft', 'pending', 'future', 'private', 'auto-draft' );

	public static function init(): void {
		add_filter( 'posts_results', array( __CLASS__, 'show' ), 10, 2 );
		add_filter( 'redirect_canonical', static fn( $url ) => self::asked() ? false : $url );
	}

	private static function asked(): string {
		return isset( $_GET[ self::QUERY ] ) ? preg_replace( '/[^a-f0-9]/', '', (string) wp_unslash( $_GET[ self::QUERY ] ) ) : ''; // phpcs:ignore
	}

	/** Whether a stored token opens this post. Pure. */
	public static function opens( $stored, int $post_id ): bool {
		return $post_id > 0 && is_numeric( $stored ) && (int) $stored === $post_id;
	}

	/** A token for one post, valid for TTL seconds. */
	public static function token( int $post_id ): string {
		$token = bin2hex( random_bytes( 16 ) );
		set_transient( 'synenia_preview_' . $token, $post_id, self::TTL );
		return $token;
	}

	/** The address that shows the post with this token. */
	public static function url( \WP_Post $post, string $token ): string {
		$args = 'page' === $post->post_type ? array( 'page_id' => $post->ID ) : array( 'p' => $post->ID );
		if ( ! in_array( $post->post_type, array( 'post', 'page' ), true ) ) {
			$args['post_type'] = $post->post_type;
		}
		return add_query_arg( $args + array( self::QUERY => $token ), home_url( '/' ) );
	}

	/** The same address without the token, for what is returned to the agent. */
	public static function without_token( string $url ): string {
		return remove_query_arg( self::QUERY, $url );
	}

	/**
	 * In the main query of a request that carries a valid token for the post asked, the post
	 * counts as published, so WordPress shows it.
	 *
	 * @param mixed $posts Posts found.
	 * @param mixed $query The query.
	 * @return mixed
	 */
	public static function show( $posts, $query = null ) {
		$token = self::asked();
		if ( '' === $token || ! is_array( $posts ) || 1 !== count( $posts ) || ! is_object( $query ) || ! method_exists( $query, 'is_main_query' ) || ! $query->is_main_query() ) {
			return $posts;
		}
		$post = $posts[0];
		if ( ! $post instanceof \WP_Post || ! in_array( $post->post_status, self::STATUSES, true ) || ! self::opens( get_transient( 'synenia_preview_' . $token ), (int) $post->ID ) ) {
			return $posts;
		}
		$post->post_status = 'publish';
		nocache_headers();
		if ( ! headers_sent() ) {
			header( 'X-Robots-Tag: noindex, nofollow' );
		}
		add_filter( 'wp_robots', 'wp_robots_no_robots' );
		return $posts;
	}
}
