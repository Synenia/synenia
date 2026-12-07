<?php

namespace Synenia\Modules\Gutenberg\Abilities;

use Synenia\Journal\Target;
use Synenia\Kernel\Ability;
use Synenia\Kernel\Call;
use Synenia\Kernel\Risk;
use Synenia\Kernel\Schema;
use Synenia\Modules\Gutenberg\Autosave;
use Synenia\Modules\Gutenberg\Blocks\Builder;
use Synenia\Modules\Gutenberg\Content;
use Synenia\Modules\Gutenberg\Editor_Watch;
use Synenia\Modules\Gutenberg\Page_Lock;
use Synenia\Modules\Gutenberg\Rest;
use Synenia\Modules\Gutenberg\Terms;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

final class Update_Content extends Ability {

	public $name        = 'update-content';
	public $label       = 'Update content';
	public $description = 'Changes title, content (block markup, or blocks that Synenia writes as markup), excerpt, slug, template, categories and tags (terms) or featured image. Drafts: changed directly. Published pages and posts: title, content and excerpt go to the autosave of WordPress (returned in autosave), the live page does not change until publish-draft; template, terms and featured image change the live page at once and need confirm=true after the user approved. Synced patterns and menus: changed at once, need confirm=true after the user approved. Changes to the same page run one at a time; pass if_modified (the "modified" you read) to be told when someone changed the page in the meantime.';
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
				'if_modified' => array( 'type' => 'string', 'description' => 'The "modified" of the page as you last read it (get-content, or the answer of the last change): if the page changed since, nothing is written and the error says so.' ),
			) + \Synenia\Modules\Gutenberg\Terms::schema(),
			array( 'id' )
		);
	}

	/** Why a synced pattern or a menu asks: it has no unpublished version. */
	const LIVE_ITEM = 'synced patterns and menus change on the live site at once, wherever they are shown (they have no unpublished version)';

	/** Why the template or the terms of a published page ask. */
	const LIVE_FIELDS = 'the template, categories, tags and featured image of a published page change on the live page at once (WordPress keeps no unpublished version of them); title, content and excerpt alone go to the autosave and do not need confirm';

	/**
	 * For the Confirmation routine (#177): the calls that change the live site at once, the same
	 * branches as write(). Read on the raw input, outside the pipeline too (synenia-confirm).
	 */
	public function live_change( Call $call ): string {
		$id      = (int) ( $call->input['id'] ?? 0 );
		$reasons = array( self::live_reason( (string) get_post_type( $id ), (string) get_post_status( $id ), $call->input ) );
		// A script the add-on lets through with approval: the person approves it here too.
		$written = self::written( $call->input );
		if ( ! is_wp_error( $written ) ) {
			$reasons[] = \Synenia\Safety\Script_Guard::live_reason( $written[0] );
		}
		return implode( '; ', array_filter( $reasons ) );
	}

	/**
	 * Why a change to an item of this type and status goes live at once, '' when it does not: a synced
	 * pattern or a menu always (with terms it is refused anyway), a draft never, any other status
	 * (published, scheduled, private) when the template or the terms change. Pure.
	 */
	public static function live_reason( string $type, string $status, array $input ): string {
		$terms = Terms::wanted( $input );
		if ( in_array( $type, Content::LIVE, true ) ) {
			return $terms ? '' : self::LIVE_ITEM;
		}
		if ( in_array( $status, Content::DRAFT_STATUSES, true ) ) {
			return '';
		}
		return isset( $input['template'] ) || $terms ? self::LIVE_FIELDS : '';
	}

	/** The draft or the pattern/menu itself; for a published page its autosave, and the template and terms changed live. */
	public function targets( Call $call ): array {
		$id       = (int) ( $call->input['id'] ?? 0 );
		$template = array_key_exists( 'template', $call->input );
		if ( Autosave::applies( $id ) ) {
			$targets = array( Target::autosave( $id, (int) get_current_user_id() ) );
			return array_merge( $targets, $template ? array( Target::post_meta( $id, '_wp_page_template' ) ) : array(), Terms::targets( $id, $call->input ) );
		}
		return array_merge( $template ? array( Target::post( $id ), Target::post_meta( $id, '_wp_page_template' ) ) : array( Target::post( $id ) ), Terms::targets( $id, $call->input ) );
	}

	/** What the page holds now, where blocks_at changes a piece: the pending change of the AI, else the page. */
	private static function current( int $id ): callable {
		return static function () use ( $id ): ?string {
			$post = Autosave::working( $id );
			return $post ? (string) $post->post_content : null;
		};
	}

	/**
	 * The role first (PR #11: blocks_at reads the page, and its errors tell what is in it), then
	 * blocks written as markup, then no script in what the AI writes (Safety\Script_Guard), checked
	 * before the confirmation.
	 */
	public function authorize( array $input ): ?\WP_Error {
		$denied = parent::authorize( $input );
		if ( $denied ) {
			return $denied;
		}
		// #128: the lock is taken before the journal keeps the state before, so both see the page
		// as the other write left it. It is let go when the call ends, or at the end of the request.
		if ( ! Page_Lock::take( (int) ( $input['id'] ?? 0 ) ) ) {
			return new \WP_Error( 'synenia_page_busy', 'Another change to this page is still being written. Send the changes to one page one after the other, then read it again.' );
		}
		$written = self::written( $input );
		if ( is_wp_error( $written ) ) {
			return $written;
		}
		return \Synenia\Safety\Script_Guard::check( $written[0], $written[1] );
	}

	/**
	 * What the AI writes, for the check of scripts: the texts with blocks written as markup, and the
	 * input with them. Read only (blocks_at reads the page).
	 *
	 * @return array{0: array, 1: array}|\WP_Error
	 */
	private static function written( array $input ) {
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
			$check['content'] = \Synenia\Modules\Gutenberg\Blocks\Markup::serialize( Builder::sent_blocks( $sent ), Builder::registered() );
		}
		return array( $check, $input );
	}

	/**
	 * One write at a time on a page (#128), checked against if_modified; blocks become content, then
	 * the ability works as before; the note says when WordPress is not the version of the
	 * templates, the advice what would not adapt to phones.
	 */
	public function run( Call $call ) {
		$id = (int) ( $call->input['id'] ?? 0 );
		if ( ! Page_Lock::take( $id ) ) {
			return new \WP_Error( 'synenia_page_busy', 'Another change to this page is still being written. Send the changes to one page one after the other, then read it again.' );
		}
		try {
			$post = Autosave::working( $id );
			if ( $post && Page_Lock::changed( (string) ( $call->input['if_modified'] ?? '' ), (string) $post->post_modified ) ) {
				$open = \Synenia\Modules\Gutenberg\Editor_Watch::note( $id );
				return new \WP_Error( 'synenia_changed_meanwhile', 'The page changed after you read it (modified ' . $post->post_modified . ', you sent ' . (string) $call->input['if_modified'] . '): read it again with get-content and redo the change on what is there now. Nothing was written.' . ( $open ? ' ' . $open['open_in_editor'] . ' Stop here and ask the user: the change was probably made by that person.' : '' ) );
			}
			$resolved = Terms::resolve( $call->input, (string) get_post_type( $id ) );
			if ( is_wp_error( $resolved ) ) {
				return $resolved;
			}
			$built = Builder::from_input( $call->input, null, self::current( $id ) );
			if ( is_wp_error( $built ) ) {
				return $built;
			}
			if ( null === $built ) {
				$result = $this->write( $call, $resolved );
				return is_array( $result ) ? $result + \Synenia\Modules\Gutenberg\Editor_Watch::note( $id ) : $result;
			}
			$blocks      = Builder::sent_blocks( $call->input );
			$call->input = $built;
			$result      = $this->write( $call, $resolved );
			return is_array( $result ) ? $result + Builder::note( (string) get_bloginfo( 'version' ) ) + Builder::advice( $blocks ) + \Synenia\Modules\Gutenberg\Editor_Watch::note( $id ) : $result;
		} finally {
			Page_Lock::release( $id );
		}
	}

	/** @param array<string, int[]> $resolved Terms::resolve() of the input. */
	private function write( Call $call, array $resolved ) {
		$input  = $call->input;
		$id     = (int) $input['id'];
		$type   = (string) get_post_type( $id );
		$route  = Content::route( $type );
		$fields = Content::fields( $input );
		if ( is_wp_error( $route ) ) {
			return $route;
		}
		$terms = Terms::wanted( $input );
		if ( ! $fields && ! $terms ) {
			return new \WP_Error( 'synenia_nothing_to_update', 'Nothing to change: pass title, content, excerpt, slug, template, terms or featured_media.' );
		}
		if ( $terms && in_array( $type, Content::LIVE, true ) ) {
			return new \WP_Error( 'synenia_bad_terms', 'Synced patterns and menus have no categories or featured image.' );
		}
		if ( in_array( $type, Content::LIVE, true ) ) {
			// Confirmed before it runs: the Confirmation routine (live_change()).
			$item = Rest::request( 'POST', $route . '/' . $id, $fields );
			return is_wp_error( $item ) ? $item : Content::shape( $item );
		}
		if ( in_array( get_post_status( $id ), Content::DRAFT_STATUSES, true ) ) {
			$item = $fields ? Rest::request( 'POST', $route . '/' . $id, $fields ) : Rest::request( 'GET', $route . '/' . $id, array( 'context' => 'edit' ) );
			if ( is_wp_error( $item ) ) {
				return $item;
			}
			if ( $terms ) {
				$set = Terms::apply( $id, $resolved, $input );
				if ( is_wp_error( $set ) ) {
					return $set;
				}
				return Content::shape( $item ) + $set;
			}
			return Content::shape( $item );
		}

		return $this->write_published( $call, $id, $route, $fields, $terms, $resolved );
	}

	/**
	 * A published page (#177): title, content and excerpt go to the autosave of WordPress for this
	 * user, the version the editor offers and publish-draft puts on the page; template, terms and
	 * featured image have no unpublished version in WordPress, so they change the live page, after
	 * the Confirmation routine (live_change()).
	 *
	 * @param array<string, int[]> $resolved Terms::resolve() of the input.
	 */
	private function write_published( Call $call, int $id, string $route, array $fields, bool $terms, array $resolved ) {
		if ( isset( $fields['slug'] ) ) {
			return new \WP_Error( 'synenia_slug_on_published', 'The slug of a published item is its live address: it is not changed here. Tell the user: changing a live URL needs a redirect.' );
		}
		$live = isset( $fields['template'] ) || $terms;
		$texts = array_intersect_key( $fields, array_flip( array( 'title', 'content', 'excerpt' ) ) );
		$out   = array( 'id' => $id );
		if ( $texts ) {
			$user = (int) get_current_user_id();
			$open = Editor_Watch::open_by_user( $id );
			if ( $open === $user ) {
				return new \WP_Error( 'synenia_open_same_user', 'Page ' . $id . ' is open in the block editor by the same user Synenia is connected as: the editor writes in the same autosave and would wipe your change. Ask the user to close the page in the editor (saving what they want to keep), then try again. Nothing was written.' );
			}
			$fresh = Autosave::fresh( $id, $user );
			if ( $fresh && ! Autosave::by_ai( get_post_meta( $id, Editor_Watch::META, true ), (int) $fresh->ID, (string) $fresh->post_modified_gmt ) ) {
				return new \WP_Error( 'synenia_user_autosave', 'Page ' . $id . ' has an autosave of this user written in the editor (' . $fresh->post_modified . '), newer than the page: changes a person did not save. Writing here would replace them. Ask the user to open the page in the editor and save or discard that autosave, then try again. Nothing was written.' );
			}
			$base = $fresh ?? get_post( $id );
			$data = array_merge(
				array(
					'title'   => (string) $base->post_title,
					'content' => (string) $base->post_content,
					'excerpt' => (string) $base->post_excerpt,
				),
				$texts
			);
			$saved = Rest::request( 'POST', $route . '/' . $id . '/autosaves', $data );
			if ( is_wp_error( $saved ) ) {
				return $saved;
			}
			$autosave = get_post( (int) ( $saved['id'] ?? 0 ) );
			if ( ! $autosave instanceof \WP_Post || 'revision' !== $autosave->post_type ) {
				return new \WP_Error( 'synenia_autosave_failed', 'WordPress did not save the change as an autosave of page ' . $id . '.' );
			}
			Editor_Watch::record( $id, (int) $autosave->ID, $user, 'update-content' );
			$out['message']  = 'Change saved as the autosave of the page (WordPress keeps one per user). The live page did not change: show the change with synenia/preview-link, put it online with synenia/publish-draft (id ' . $id . ') when the user approves. Pass modified as if_modified in the next change.';
			$out['modified'] = (string) $autosave->post_modified;
			$out['autosave'] = Autosave::shape( $autosave );
		}
		if ( isset( $fields['template'] ) ) {
			// Only the meta: saving the page would make it newer than the autosave, and the pending
			// change of the AI would count as overtaken by a save.
			$template = '' === (string) $fields['template'] ? 'default' : (string) $fields['template'];
			$page     = get_post( $id );
			$allowed  = $page ? wp_get_theme()->get_page_templates( $page, $page->post_type ) : array();
			if ( 'default' !== $template && ! isset( $allowed[ $template ] ) ) {
				return new \WP_Error( 'synenia_bad_template', 'The template "' . $template . '" does not exist in the active theme for this content type. Templates there: ' . ( $allowed ? implode( ', ', array_keys( $allowed ) ) : 'none besides the default' ) . '.' );
			}
			update_post_meta( $id, '_wp_page_template', $template );
			clean_post_cache( $id );
			$out['template'] = 'default' === $template ? '' : $template;
		}
		if ( $terms ) {
			$set = Terms::apply( $id, $resolved, $call->input );
			if ( is_wp_error( $set ) ) {
				return $set;
			}
			$out += $set;
		}
		if ( $live ) {
			$out['live'] = 'The template, categories, tags or featured image changed on the live page at once.';
		}
		return $out;
	}
}
