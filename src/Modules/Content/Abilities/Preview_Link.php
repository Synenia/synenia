<?php
/**
 * A preview link of a draft that a browser without login can open (#132): to look at a page being
 * built at the widths of a computer, a tablet and a phone, or to show it to the user on their phone.
 */

namespace Synenia\Modules\Content\Abilities;

use Synenia\Kernel\Ability;
use Synenia\Kernel\Call;
use Synenia\Kernel\Risk;
use Synenia\Kernel\Schema;
use Synenia\Modules\Content\Preview;
use WP_Error;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

final class Preview_Link extends Ability {

	public $name        = 'preview-link';
	public $label       = 'Preview link of a draft';
	public $description = 'Makes a link that shows a draft (draft, pending or scheduled; never a private post or one with a password), or your change to a published page not published yet (update-content saved it as the autosave; on a scheduled post the link shows your change too), to anyone who opens it, without login, as it will look once published: for a browser that takes photos of the page at 1400, 820 and 390 px, or for the user to open on a phone. It lasts minutes (30 by default, from 5 to 1440) and only for that post; it closes earlier when the post (or your change) is published, when someone saves the page, or when the link is closed in Synenia › Access. Not indexed by search engines, never cached. Tell the user until when it works. Not the preview_link of get-content: that one needs a login.';
	public $category    = 'content';
	public $risk        = Risk::WRITE;
	public $capability  = 'edit_posts';
	public $post_field  = 'post_id';

	public function schema(): array {
		return Schema::object(
			array(
				'post_id' => array( 'type' => 'integer', 'minimum' => 1, 'description' => 'The draft, or the published page you changed with update-content.' ),
				'minutes' => array( 'type' => 'integer', 'minimum' => Preview::MIN_MINUTES, 'maximum' => Preview::MAX_MINUTES, 'default' => Preview::PREVIEW, 'description' => 'How long the link works.' ),
			),
			array( 'post_id' )
		);
	}

	public function run( Call $call ) {
		$post = get_post( (int) $call->input['post_id'] );
		if ( ! $post instanceof \WP_Post ) {
			return new WP_Error( 'synenia_not_found', 'No post with this id.' );
		}
		// #177: the change of the AI waiting in the autosave, where update-content keeps it (published and scheduled posts).
		$pending  = Preview::linkable( $post->post_status ) && \Synenia\Modules\Gutenberg\Autosave::applies( (int) $post->ID ) ? \Synenia\Modules\Gutenberg\Autosave::pending( (int) $post->ID, (int) $call->user_id ) : null;
		$autosave = Preview::link_change( $post->post_status, $pending ? (int) $pending->ID : 0 );
		if ( null === $autosave && 'publish' === $post->post_status ) {
			return new WP_Error( 'synenia_bad_input', 'This post is published and has no change of yours waiting: its address is ' . get_permalink( $post ) . ' . A preview link is for drafts, or for a change saved with update-content.' );
		}
		if ( null === $autosave ) {
			return new WP_Error( 'synenia_bad_input', 'A preview link opens only drafts, pending and scheduled posts: this one is ' . $post->post_status . ', and a link without login must not open it.' );
		}
		if ( '' !== (string) $post->post_password ) {
			return new WP_Error( 'synenia_bad_input', 'This post has a password: a link without login must not open it.' );
		}
		$minutes = Preview::minutes( $call->input['minutes'] ?? null );
		$link    = Preview::share( $post, (int) $call->user_id, $minutes, $autosave );
		if ( is_wp_error( $link ) ) {
			return $link;
		}
		$until = wp_date( 'Y-m-d H:i', $link['until'] );
		return array(
			'post_id'    => (int) $post->ID,
			'title'      => get_the_title( $post ),
			'url'        => $link['url'],
			'expires_at' => $until . ' (' . wp_timezone_string() . ')',
			'minutes'    => $minutes,
			'next'       => 'Open url at 1400, 820 and 390 px if you have a browser. Tell the user: anyone with this link sees the ' . ( $autosave ? 'change' : 'draft' ) . ' until ' . $until . '; it can be closed earlier in Synenia › Access, and it closes when the ' . ( $autosave ? 'change is published or someone saves the page' : 'page is published' ) . '.',
		);
	}
}
