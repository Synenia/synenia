<?php
/**
 * The block editor and the AI on the same page (#170).
 *
 * - Every post an MCP call of Synenia writes gets a mark (META: when, who, which tool), and so does
 *   a published page whose change the AI wrote in its autosave (#177, record()). The block editor
 *   asks with its heartbeat, the periodic request WordPress already sends for the edit lock,
 *   whether the page open there got a mark after it was loaded; if so it shows a notice with a
 *   button to reload. After the reload WordPress itself offers the autosave of the AI, with its
 *   own notice. No new request, no new timer.
 * - The AI is told when a page is open in the block editor: the edit lock of WordPress
 *   (_edit_lock, "time:user", refreshed by the heartbeat) younger than its window.
 */

namespace Synenia\Modules\Gutenberg;

use Synenia\Kernel\Pipeline;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

final class Editor_Watch {

	/** Post meta: the last change an MCP call of Synenia made to the post {time, user, ability}. */
	const META = '_synenia_ai_changed';

	/** Field of the heartbeat, sent by the editor and answered here. */
	const BEAT = 'synenia_ai_watch';

	const HANDLE = 'synenia-editor-watch';

	public static function init(): void {
		add_action( 'wp_after_insert_post', array( __CLASS__, 'mark' ), 10, 2 );
		add_filter( 'heartbeat_received', array( __CLASS__, 'beat' ), 10, 2 );
		add_action( 'enqueue_block_editor_assets', array( __CLASS__, 'enqueue' ) );
	}

	/**
	 * Marks a post written during an MCP call of Synenia (not a revision, not an autosave).
	 *
	 * @param int      $post_id Post.
	 * @param \WP_Post $post    The post.
	 */
	public static function mark( $post_id, $post = null ): void {
		$call = Pipeline::current();
		if ( null === $call || ! $post instanceof \WP_Post || 'revision' === $post->post_type || wp_is_post_autosave( (int) $post_id ) ) {
			return;
		}
		update_post_meta(
			(int) $post_id,
			self::META,
			array(
				'time'    => time(),
				'user'    => (int) $call->user_id,
				'ability' => (string) $call->ability,
			)
		);
	}

	/**
	 * Marks a page whose change the AI wrote in its autosave (#177): the page itself does not
	 * change, so mark() does not see it. The mark names the autosave, so Autosave knows it is the
	 * AI's.
	 */
	public static function record( int $post_id, int $autosave_id, int $user_id, string $ability ): void {
		update_post_meta(
			$post_id,
			self::META,
			array(
				'time'     => time(),
				'user'     => $user_id,
				'ability'  => $ability,
				'autosave' => $autosave_id,
			)
		);
	}

	/** Whether a mark is newer than the moment the editor loaded the page. Pure. */
	public static function changed_since( $mark, int $since ): bool {
		return is_array( $mark ) && (int) ( $mark['time'] ?? 0 ) > $since;
	}

	/**
	 * Who holds the edit lock of WordPress, read from _edit_lock ("time:user"), or null when it is
	 * older than the window (nobody has the page open now). Pure.
	 *
	 * @return array{time: int, user: int}|null
	 */
	public static function lock_state( $meta, int $now, int $window ): ?array {
		$parts = explode( ':', is_string( $meta ) ? $meta : '' );
		$time  = (int) ( $parts[0] ?? 0 );
		$user  = (int) ( $parts[1] ?? 0 );
		if ( $time <= 0 || $user <= 0 || $time <= $now - $window ) {
			return null;
		}
		return array(
			'time' => $time,
			'user' => $user,
		);
	}

	/** The edit lock of WordPress on this post, if younger than its window. */
	private static function lock( int $id ): ?array {
		/** Same window WordPress uses for the edit lock (wp_check_post_lock). */
		$window = (int) apply_filters( 'wp_check_post_lock_window', 150 );
		return self::lock_state( get_post_meta( $id, '_edit_lock', true ), time(), $window );
	}

	/**
	 * Who has this post open in the block editor now, or null.
	 *
	 * @return array{user: string, seen: string}|null
	 */
	public static function open_by( int $id ): ?array {
		$lock = self::lock( $id );
		if ( null === $lock ) {
			return null;
		}
		$user = get_userdata( $lock['user'] );
		return array(
			'user' => $user ? $user->user_login : '#' . $lock['user'],
			'seen' => wp_date( 'H:i', $lock['time'] ),
		);
	}

	/** The id of the user who has this post open in the block editor now, or null. */
	public static function open_by_user( int $id ): ?int {
		$lock = self::lock( $id );
		return null === $lock ? null : (int) $lock['user'];
	}

	/**
	 * What the AI is told about a page open in the block editor: the post itself, or the original
	 * of an old draft copy (made before Synenia 1.2). Empty when nobody has them open.
	 *
	 * @return array{open_in_editor?: string}
	 */
	public static function note( int $id ): array {
		foreach ( array_unique( array_filter( array( $id, Content::original_of( $id ) ) ) ) as $one ) {
			$open = self::open_by( (int) $one );
			if ( $open ) {
				return array( 'open_in_editor' => self::sentence( $open, (int) $one ) );
			}
		}
		return array();
	}

	/** The sentence for the AI about a page open in the editor. Pure. */
	public static function sentence( array $open, int $id ): string {
		return 'Post ' . $id . ' is open in the block editor by ' . $open['user'] . ' (seen at ' . $open['seen'] . '). They get a notice to reload when you change it; if they save without reloading, your change is lost. Tell the user and ask before writing or publishing.';
	}

	/**
	 * Answers the editor: whether the AI changed the page it shows after the moment it sent (since).
	 *
	 * @param array $response Heartbeat response.
	 * @param array $data     Heartbeat data.
	 * @return array
	 */
	public static function beat( $response, $data ) {
		if ( ! is_array( $response ) || ! is_array( $data ) || ! isset( $data[ self::BEAT ] ) || ! is_array( $data[ self::BEAT ] ) ) {
			return $response;
		}
		$id    = (int) ( $data[ self::BEAT ]['post'] ?? 0 );
		$since = (int) ( $data[ self::BEAT ]['since'] ?? 0 );
		if ( $id <= 0 || ! current_user_can( 'edit_post', $id ) ) {
			return $response;
		}
		$mark = get_post_meta( $id, self::META, true );
		if ( self::changed_since( $mark, $since ) ) {
			$response[ self::BEAT ] = array(
				'changed' => array(
					'time' => (int) $mark['time'],
					'at'   => wp_date( 'H:i', (int) $mark['time'] ),
				),
			);
		}
		return $response;
	}

	/** The script of the notice, in the block editor of a post only. */
	public static function enqueue(): void {
		$screen = function_exists( 'get_current_screen' ) ? get_current_screen() : null;
		$post   = get_post();
		if ( ! $screen || 'post' !== $screen->base || ! $post instanceof \WP_Post || ! current_user_can( 'edit_post', $post->ID ) ) {
			return;
		}
		wp_enqueue_script( self::HANDLE, plugins_url( 'assets/editor-watch.js', SYNENIA_FILE ), array( 'jquery', 'heartbeat', 'wp-data', 'wp-notices', 'wp-editor' ), SYNENIA_VERSION, true );
		wp_localize_script(
			self::HANDLE,
			'synenia_editor_watch',
			array(
				'post'  => (int) $post->ID,
				'since' => time(),
				'text'  => array(
					/* translators: %s: time of the change. */
					'changed' => __( 'The AI changed this page at %s while you had it open. If you save now, you lose its changes: reload to see them.', 'synenia' ),
					'unsaved' => __( 'Your changes that are not saved yet will be lost if you reload.', 'synenia' ),
					'reload'  => __( 'Reload', 'synenia' ),
				),
			)
		);
	}
}
