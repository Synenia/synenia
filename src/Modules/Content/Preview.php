<?php
/**
 * Shows a page that is not published yet as a visitor would see it, with a token in the address.
 * Two kinds of token, both for one post only:
 * - for Synenia itself (render-page): one request, two minutes, made only for who may edit the post;
 * - a preview link (#132, synenia/preview-link): opens a draft in a browser without login, for
 *   PREVIEW minutes (at most MAX_MINUTES), until it is revoked from Access or the post is published.
 *   Only the sha256 of its token is kept, with the post, who made it and until when.
 * A published page with a change of the AI not published yet (#177) is opened the same ways with
 * that change: the token names the autosave, which replaces title, content and excerpt, while it
 * stays newer than the page. Once the page is saved or the change published, the link closes.
 * Without a token nothing changes for anybody.
 */

namespace Synenia\Modules\Content;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

final class Preview {

	const QUERY = 'synenia_preview';

	/** Seconds a token of render-page lasts. */
	const TTL = 120;

	/** Statuses render-page can read, for who may edit the post. */
	const STATUSES = array( 'draft', 'pending', 'future', 'private', 'auto-draft' );

	/** Statuses a preview link can open: never a private post (#132). */
	const SHARED = array( 'draft', 'pending', 'future', 'auto-draft' );

	/** Option with the preview links: sha256 of the token => {post, user, created, until}. */
	const OPTION = 'synenia_preview_links';

	/** Minutes a preview link lasts: by default, at least, at most. */
	const PREVIEW     = 30;
	const MIN_MINUTES = 5;
	const MAX_MINUTES = 1440;

	/** Preview links open at the same time on a site. */
	const MAX_LINKS = 20;

	public static function init(): void {
		add_filter( 'posts_results', array( __CLASS__, 'show' ), 10, 2 );
		add_filter( 'redirect_canonical', static fn( $url ) => self::asked() ? false : $url );
	}

	private static function asked(): string {
		return isset( $_GET[ self::QUERY ] ) ? preg_replace( '/[^a-f0-9]/', '', (string) wp_unslash( $_GET[ self::QUERY ] ) ) : ''; // phpcs:ignore
	}

	/** Whether a stored token of render-page opens this post: the id, or "id:autosave" (#177). Pure. */
	public static function opens( $stored, int $post_id ): bool {
		if ( is_string( $stored ) && false !== strpos( $stored, ':' ) ) {
			$stored = strstr( $stored, ':', true );
		}
		return $post_id > 0 && is_numeric( $stored ) && (int) $stored === $post_id;
	}

	/** The autosave a stored token of render-page shows, 0 for the post as it is. Pure. */
	public static function token_autosave( $stored ): int {
		return is_string( $stored ) && false !== strpos( $stored, ':' ) ? (int) substr( (string) strstr( $stored, ':' ), 1 ) : 0;
	}

	/** A token of render-page for one post (and the autosave to show in it), valid for TTL seconds. */
	public static function token( int $post_id, int $autosave_id = 0 ): string {
		$token = bin2hex( random_bytes( 16 ) );
		set_transient( 'synenia_preview_' . $token, $autosave_id > 0 ? $post_id . ':' . $autosave_id : $post_id, self::TTL );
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

	/** The token of a preview link taken out of a text, for the call log. Pure. */
	public static function hide( string $text ): string {
		return (string) preg_replace( '/(' . self::QUERY . '=)[a-f0-9]{16,}/', '$1[redacted]', $text );
	}

	// ---------------------------------------------------------------- Preview links (#132).

	/** The minutes asked, inside the limits. Pure. */
	public static function minutes( $asked ): int {
		$minutes = is_numeric( $asked ) ? (int) $asked : self::PREVIEW;
		return max( self::MIN_MINUTES, min( self::MAX_MINUTES, $minutes ) );
	}

	/** Whether a post in this status may be opened by a preview link. Pure. */
	public static function shareable( string $status ): bool {
		return in_array( $status, self::SHARED, true );
	}

	/** Whether a preview link may show a change of the AI on a post in this status: published or shareable, never private. Pure. */
	public static function linkable( string $status ): bool {
		return 'publish' === $status || self::shareable( $status );
	}

	/**
	 * The autosave a new preview link names: the change of the AI waiting ($pending, 0 when none),
	 * 0 for the post as it is, null when no link may be made. A published page needs the change; a
	 * draft or a scheduled post shows it when there is one (#177). Pure.
	 */
	public static function link_change( string $status, int $pending ): ?int {
		if ( 'publish' === $status ) {
			return $pending > 0 ? $pending : null;
		}
		return self::shareable( $status ) ? max( 0, $pending ) : null;
	}

	/**
	 * What a token or a link shows: 'change' when it names an autosave still the waiting change of
	 * the AI, else 'post' when it may open the post as it is, else '' (nothing: WordPress shows what
	 * it shows to anyone, the live page when it is published). Pure.
	 */
	public static function shows( int $autosave, bool $change_waiting, bool $opens_post ): string {
		if ( $autosave > 0 && $change_waiting ) {
			return 'change';
		}
		return $opens_post ? 'post' : '';
	}

	/**
	 * Whether an autosave is the change of the AI still waiting: newer than the page and written by
	 * the AI (the mark of the page names it and nobody wrote in it after). The unsaved work of a
	 * person in the same autosave is never shown. Pure.
	 *
	 * @param mixed $mark The mark of the page (Editor_Watch::META).
	 */
	public static function is_waiting( $mark, int $autosave_id, string $autosave_gmt, string $post_gmt ): bool {
		return \Synenia\Modules\Gutenberg\Autosave::newer( $autosave_gmt, $post_gmt ) && \Synenia\Modules\Gutenberg\Autosave::by_ai( $mark, $autosave_id, $autosave_gmt );
	}

	/**
	 * The links with a new one. Pure.
	 *
	 * @param array<string, array> $links Links now.
	 * @return array<string, array>
	 */
	public static function record( array $links, string $token, int $post_id, int $user_id, int $now, int $minutes, int $autosave_id = 0 ): array {
		$links[ hash( 'sha256', $token ) ] = array(
			'post'    => $post_id,
			'user'    => $user_id,
			'created' => $now,
			'until'   => $now + $minutes * 60,
		) + ( $autosave_id > 0 ? array( 'autosave' => $autosave_id ) : array() );
		return $links;
	}

	/** The links not expired yet. Pure. */
	public static function pruned( array $links, int $now ): array {
		return array_filter( $links, static fn( $link ) => is_array( $link ) && (int) ( $link['until'] ?? 0 ) > $now );
	}

	/**
	 * The link this token opens for this post, or null. Pure.
	 *
	 * @return array{post: int, user: int, created: int, until: int, autosave?: int}|null
	 */
	public static function find( array $links, string $token, int $post_id, int $now ): ?array {
		if ( '' === $token || $post_id <= 0 ) {
			return null;
		}
		$hash = hash( 'sha256', $token );
		foreach ( self::pruned( $links, $now ) as $key => $link ) {
			if ( hash_equals( (string) $key, $hash ) && (int) $link['post'] === $post_id ) {
				return $link;
			}
		}
		return null;
	}

	/**
	 * The preview links open now: not expired, their post still a draft without a password, or
	 * the change of the AI on a published page still waiting.
	 *
	 * @return array<string, array{post: int, user: int, created: int, until: int, autosave?: int}>
	 */
	public static function links(): array {
		$links = self::pruned( (array) get_option( self::OPTION, array() ), time() );
		return array_filter(
			$links,
			static function ( $link ) {
				$post = get_post( (int) $link['post'] );
				return $post instanceof \WP_Post && '' === (string) $post->post_password && ( self::shareable( $post->post_status ) || ( self::linkable( $post->post_status ) && null !== self::waiting( $post, (int) ( $link['autosave'] ?? 0 ) ) ) );
			}
		);
	}

	/**
	 * The autosave a link or a token shows on a page (#177): it must still be an autosave of that
	 * page, newer than it and written by the AI (is_waiting()). Null when there is none, it is
	 * behind, or a person wrote in it.
	 */
	public static function waiting( \WP_Post $post, int $autosave_id ): ?\WP_Post {
		if ( $autosave_id <= 0 ) {
			return null;
		}
		$autosave = get_post( $autosave_id );
		if ( ! $autosave instanceof \WP_Post || 'revision' !== $autosave->post_type || (int) $autosave->post_parent !== (int) $post->ID || ! wp_is_post_autosave( $autosave ) ) {
			return null;
		}
		$mark = get_post_meta( (int) $post->ID, \Synenia\Modules\Gutenberg\Editor_Watch::META, true );
		return self::is_waiting( $mark, (int) $autosave->ID, (string) $autosave->post_modified_gmt, (string) $post->post_modified_gmt ) ? $autosave : null;
	}

	/**
	 * A preview link for a post. The caller checked who may make it.
	 *
	 * @return array{url: string, until: int}|\WP_Error
	 */
	public static function share( \WP_Post $post, int $user_id, int $minutes, int $autosave_id = 0 ) {
		$links = self::links();
		if ( count( $links ) >= self::MAX_LINKS ) {
			return new \WP_Error( 'synenia_too_many', self::MAX_LINKS . ' preview links are open on this site: wait for some to expire or close them in Synenia › Access.' );
		}
		$token = bin2hex( random_bytes( 16 ) );
		$now   = time();
		update_option( self::OPTION, self::record( $links, $token, (int) $post->ID, $user_id, $now, $minutes, $autosave_id ), false );
		return array(
			'url'   => self::url( $post, $token ),
			'until' => $now + $minutes * 60,
		);
	}

	/** Revokes one link (by the sha256 of its token); the link revoked, or null. */
	public static function revoke( string $hash ): ?array {
		$links = (array) get_option( self::OPTION, array() );
		if ( '' === $hash || ! isset( $links[ $hash ] ) || ! is_array( $links[ $hash ] ) ) {
			return null;
		}
		$link = $links[ $hash ];
		unset( $links[ $hash ] );
		update_option( self::OPTION, self::pruned( $links, time() ), false );
		return $link;
	}

	/** Revokes every link; how many were open. */
	public static function revoke_all(): int {
		$count = count( self::links() );
		delete_option( self::OPTION );
		return $count;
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
		if ( ! $post instanceof \WP_Post ) {
			return $posts;
		}
		$opened = self::opened( $post, $token );
		if ( null === $opened ) {
			return $posts;
		}
		if ( $opened instanceof \WP_Post ) {
			// #177: the change of the AI, as WordPress shows an autosave in its preview (_set_preview).
			$post->post_title   = $opened->post_title;
			$post->post_content = $opened->post_content;
			$post->post_excerpt = $opened->post_excerpt;
		}
		$post->post_status = 'publish';
		nocache_headers();
		if ( ! defined( 'DONOTCACHEPAGE' ) ) {
			define( 'DONOTCACHEPAGE', true ); // WP Super Cache, W3 Total Cache, WP Rocket.
		}
		if ( ! headers_sent() ) {
			header( 'X-Robots-Tag: noindex, nofollow' );
			header( 'Referrer-Policy: no-referrer' ); // The token stays off the links and images of the page.
		}
		add_filter( 'wp_robots', 'wp_robots_no_robots' );
		return $posts;
	}

	/**
	 * What this token opens on this post: true for the post as it is, the autosave to show in it
	 * (#177), null when it opens nothing. A token of render-page, or a preview link still valid.
	 *
	 * @return true|\WP_Post|null
	 */
	private static function opened( \WP_Post $post, string $token ) {
		$stored = get_transient( 'synenia_preview_' . $token );
		if ( '' === (string) $post->post_password && self::opens( $stored, (int) $post->ID ) ) {
			// A token of render-page, for who may edit the post: the change of the AI, else the post.
			$autosave = self::token_autosave( $stored );
			$change   = $autosave > 0 ? self::waiting( $post, $autosave ) : null;
			$shown    = self::shows( $autosave, null !== $change, in_array( $post->post_status, self::STATUSES, true ) );
			if ( '' !== $shown ) {
				return 'change' === $shown ? $change : true;
			}
		}
		if ( '' !== (string) $post->post_password ) {
			return null;
		}
		$link = self::find( (array) get_option( self::OPTION, array() ), $token, (int) $post->ID, time() );
		// Who made the link must still be able to edit the post: a user removed, or with a lower role, closes it.
		if ( null === $link || ! user_can( (int) $link['user'], 'edit_post', (int) $post->ID ) ) {
			return null;
		}
		// A public link: the change of the AI on a published or scheduled post, else a draft as it is; never a private post.
		$autosave = (int) ( $link['autosave'] ?? 0 );
		$change   = $autosave > 0 && self::linkable( $post->post_status ) ? self::waiting( $post, $autosave ) : null;
		$shown    = self::shows( $autosave, null !== $change, self::shareable( $post->post_status ) );
		if ( '' === $shown ) {
			return null;
		}
		return 'change' === $shown ? $change : true;
	}
}
