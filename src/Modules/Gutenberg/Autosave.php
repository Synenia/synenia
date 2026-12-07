<?php
/**
 * A change of the AI to a published page or post (#177): written as the autosave of WordPress,
 * the revision "{id}-autosave-v1" that WordPress keeps one per user, not as a second post. The
 * editor shows it with its own notice ("There is an autosave of this post that is more recent
 * than the version below"), the revisions keep the history, publish-draft puts it on the page.
 *
 * An autosave counts only while it is newer than the page, as for WordPress: once someone saves
 * the page, the change of the AI is behind it and is never published over that save.
 *
 * Which autosave the AI wrote: the mark of Editor_Watch on the page names it, with the time. An
 * autosave of the same user changed after that time was written by the editor of a person.
 */

namespace Synenia\Modules\Gutenberg;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

final class Autosave {

	/** Seconds between the write of the autosave and its mark. */
	const SLACK = 5;

	/** Whether a published item takes the changes of the AI as an autosave: published pages, posts and content types turned on. */
	public static function applies( int $id ): bool {
		return in_array( (string) get_post_type( $id ), Content::draftable(), true ) && ! in_array( (string) get_post_status( $id ), Content::DRAFT_STATUSES, true );
	}

	/** Whether an autosave is newer than its page, the rule of WordPress (edit-form-blocks.php). Pure. */
	public static function newer( string $autosave_gmt, string $post_gmt ): bool {
		$a = strtotime( $autosave_gmt . ' UTC' );
		$b = strtotime( $post_gmt . ' UTC' );
		return false !== $a && false !== $b && $a > $b;
	}

	/**
	 * Whether the AI wrote this autosave: the mark of the page names it, and nobody changed it
	 * after (the editor of a person writes in the same autosave when it is the same user). Pure.
	 *
	 * @param mixed $mark Editor_Watch::META of the page.
	 */
	public static function by_ai( $mark, int $autosave_id, string $autosave_gmt ): bool {
		if ( ! is_array( $mark ) || (int) ( $mark['autosave'] ?? 0 ) !== $autosave_id || $autosave_id <= 0 ) {
			return false;
		}
		$written = strtotime( $autosave_gmt . ' UTC' );
		return false !== $written && $written <= (int) ( $mark['time'] ?? 0 ) + self::SLACK;
	}

	/** The autosave of this user for the page, current or not. */
	public static function of( int $id, int $user_id ): ?\WP_Post {
		if ( $user_id <= 0 ) {
			return null;
		}
		$autosave = wp_get_post_autosave( $id, $user_id );
		return $autosave instanceof \WP_Post ? $autosave : null;
	}

	/** The autosave of this user, only while it is newer than the page. */
	public static function fresh( int $id, int $user_id ): ?\WP_Post {
		$autosave = self::of( $id, $user_id );
		$post     = get_post( $id );
		return $autosave && $post && self::newer( (string) $autosave->post_modified_gmt, (string) $post->post_modified_gmt ) ? $autosave : null;
	}

	/** The change of the AI waiting on the page: the autosave of this user, newer than the page, written by the AI. */
	public static function pending( int $id, int $user_id ): ?\WP_Post {
		$autosave = self::fresh( $id, $user_id );
		return $autosave && self::by_ai( get_post_meta( $id, Editor_Watch::META, true ), (int) $autosave->ID, (string) $autosave->post_modified_gmt ) ? $autosave : null;
	}

	/**
	 * What the AI works on for this page: its pending change when there is one, else the page.
	 * check-page-layout of the Pro reads the content from here.
	 */
	public static function working( int $id, int $user_id = 0 ): ?\WP_Post {
		$user_id = $user_id > 0 ? $user_id : (int) get_current_user_id();
		return ( self::applies( $id ) ? self::pending( $id, $user_id ) : null ) ?? ( get_post( $id ) ?: null );
	}

	/** What get-content and update-content say about a pending change. */
	public static function shape( \WP_Post $autosave ): array {
		return array(
			'id'       => (int) $autosave->ID,
			'modified' => (string) $autosave->post_modified,
			'note'     => 'Your change is saved as the autosave of this page: the live page does not have it yet. See it with synenia/preview-link or synenia/render-page (post_id); put it online with synenia/publish-draft (id of the page) after the user approves.',
		);
	}
}
