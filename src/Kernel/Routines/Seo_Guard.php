<?php
/**
 * Routine SEO guard (Base): compares what search engines see before and after a change and warns
 * when something that costs traffic changed: "Discourage search engines" turned on, a published
 * page turned noindex, its title or description emptied, its canonical address changed. It
 * never undoes anything: a change may be wanted, so the AI tells the person.
 */

namespace Synenia\Kernel\Routines;

use Synenia\Kernel\Ability;
use Synenia\Kernel\Base_Routine;
use Synenia\Kernel\Call;
use Synenia\Kernel\Result;
use Synenia\Kernel\Routine_Registry;
use Synenia\Kernel\Routines;
use Synenia\Modules\Seo\Seo;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

final class Seo_Guard extends Base_Routine {

	const ID = 'seo-guard';

	/** The most findings listed, and the most pages looked at in one call. */
	const MAX_FACTS = 10;
	const MAX_POSTS = 20;

	/** @var callable fn( int $post_id ): ?array What search engines see of a published post; null if it is not published. */
	private $page;

	/** @var callable fn(): bool Whether the site asks search engines to index it ("blog_public"). */
	private $public;

	/** @var int How many posts the last call touched (before the cut at MAX_POSTS). */
	private $seen = 0;

	/** @var callable fn( int $post_id ): string The title of the post. */
	private $title;

	/** @var callable fn( int $post_id ): ?array The fields of the SEO plugin; null without one. */
	private $seo;

	/** @var callable fn( int $post_id ): ?string The permalink path of the post if it is published, else null. */
	private $path;

	/** @var Routine_Registry|null Where Copy is asked whether it runs; null: the routines of this site. */
	private $routines;

	/**
	 * @param callable|null $page   Reads a whole post (tests pass their own; it replaces the three below).
	 * @param callable|null $public Reads the "Discourage search engines" setting.
	 * @param callable|null $title  Reads the title of a post.
	 * @param callable|null $seo    Reads the SEO plugin fields of a post, null without a plugin.
	 * @param callable|null $path   The path of a published post, null if it is not published.
	 * @param Routine_Registry|null $routines Where Copy is (tests pass their own); null: Plugin::routines(), asked at call time.
	 */
	public function __construct( ?callable $page = null, ?callable $public = null, ?callable $title = null, ?callable $seo = null, ?callable $path = null, ?Routine_Registry $routines = null ) {
		$this->routines = $routines;
		$this->public = $public ?? static fn(): bool => '0' !== (string) get_option( 'blog_public', '1' );
		$this->title  = $title ?? static fn( int $id ): string => (string) get_the_title( $id );
		$this->seo    = $seo ?? static function ( int $id ): ?array {
			$provider = Seo::provider();
			return null === $provider ? null : Seo::read( $provider, $id );
		};
		$this->path   = $path ?? static function ( int $id ): ?string {
			return 'publish' === get_post_status( $id ) ? (string) wp_parse_url( (string) get_permalink( $id ), PHP_URL_PATH ) : null;
		};
		$this->page   = $page ?? array( $this, 'read_page' );
	}

	public function id(): string {
		return self::ID;
	}

	public function points(): array {
		return array(
			array(
				'node'    => 'health',
				'phase'   => 'before',
				'does'    => array(
					__( 'Notes the "Discourage search engines" setting and, for each published page the call touches, its title, description, canonical address and noindex.', 'synenia' ),
				),
				'effect'  => 'observes',
				'options' => array(),
			),
			array(
				'node'    => 'health',
				'phase'   => 'after',
				'does'    => array(
					__( 'Reads the same again and compares.', 'synenia' ),
					__( 'A site turned invisible, a page turned noindex, a title or description emptied, a canonical address changed: the AI is told, with the path of the page.', 'synenia' ),
				),
				'effect'  => 'observes',
				'options' => array(),
			),
		);
	}

	public function info(): array {
		return array(
			'label' => __( 'SEO guard', 'synenia' ),
			'icon'  => 'search',
			'what'  => __( 'Compares what search engines see before and after a change and warns when something that costs traffic changed.', 'synenia' ),
			'limit' => __( 'It warns, it never undoes: a change may be wanted. It looks at the pages the change touched and at the setting that hides the whole site. For description and canonical it compares only the fields of the SEO plugin.', 'synenia' ),
		);
	}

	/** Where Copy runs: the tools that declare what they touch. */
	public function runs_for( Ability $ability ): string {
		return '' !== Routines::runs_for( Routines::COPY, $ability, $this->routines ) ? 'when it changes content, options or SEO settings' : '';
	}

	public function before( Call $call, string $node ): ?Result {
		$posts = $this->post_ids( $call );
		if ( null === $posts ) {
			$call->routine( self::ID, 'skipped', 'nothing search engines see in this call' );
			return null;
		}
		try {
			$pages = array();
			foreach ( $posts as $id ) {
				$page = ( $this->page )( $id );
				if ( is_array( $page ) ) {
					$pages[ $id ] = $page;
				}
			}
			$call->context['seo_before'] = array(
				'public' => (bool) ( $this->public )(),
				'pages'  => $pages,
			);
		} catch ( \Throwable $e ) {
			$call->routine( self::ID, 'skipped', 'could not read what search engines see' );
			return null;
		}
		$count = count( $call->context['seo_before']['pages'] );
		$call->routine( self::ID, 'ran', 'noted the site and ' . $count . ( 1 === $count ? ' page' : ' pages' ) . ( $this->seen > self::MAX_POSTS ? ' (first ' . self::MAX_POSTS . ' of ' . $this->seen . ')' : '' ) );
		return null;
	}

	public function after( Call $call, Result $result, string $node ): Result {
		$before = $call->context['seo_before'] ?? null;
		if ( ! is_array( $before ) ) {
			$call->routine( self::ID, 'skipped', 'nothing search engines see in this call' );
			return $result;
		}
		$found = array();
		try {
			if ( ! empty( $before['public'] ) && ! ( $this->public )() ) {
				$found[] = array( 'Search engines', 'discouraged (Settings › Reading)' );
			}
			foreach ( (array) $before['pages'] as $id => $old ) {
				$new = ( $this->page )( (int) $id );
				if ( ! is_array( $new ) ) {
					continue; // Turned draft, trashed or deleted: the person did it, it does not count.
				}
				$path = (string) ( $new['path'] ?? $old['path'] ?? '' );
				if ( empty( $old['noindex'] ) && ! empty( $new['noindex'] ) ) {
					$found[] = array( 'noindex', $path );
				}
				if ( '' !== trim( (string) ( $old['title'] ?? '' ) ) && '' === trim( (string) ( $new['title'] ?? '' ) ) ) {
					$found[] = array( 'Title removed', $path );
				}
				if ( '' !== trim( (string) ( $old['description'] ?? '' ) ) && '' === trim( (string) ( $new['description'] ?? '' ) ) ) {
					$found[] = array( 'Description removed', $path );
				}
				if ( (string) ( $old['canonical'] ?? '' ) !== (string) ( $new['canonical'] ?? '' ) ) {
					$found[] = array( 'Canonical changed', $path . ': ' . self::url( (string) ( $old['canonical'] ?? '' ) ) . ' → ' . self::url( (string) ( $new['canonical'] ?? '' ) ) );
				}
			}
		} catch ( \Throwable $e ) {
			$call->routine( self::ID, 'skipped', 'could not read what search engines see' );
			return $result;
		}
		$count   = count( $found );
		$found   = array_slice( $found, 0, self::MAX_FACTS );
		$summary = 0 === $count ? 'no SEO change' : ( 1 === $count ? '1 SEO change' : $count . ' SEO changes' );
		$call->routine( self::ID, 'ran', $summary, $found );
		if ( $count ) {
			$text               = implode( '; ', array_map( static fn( array $f ): string => $f[0] . ' ' . $f[1], $found ) );
			$result->warnings[] = 'This change may cost search traffic: ' . $text . ( $count > self::MAX_FACTS ? '; and ' . ( $count - self::MAX_FACTS ) . ' more' : '' ) . '. Nothing was undone: tell the user and check that it was wanted.';
		}
		return $result;
	}

	/**
	 * The posts the call touches, or null when there is nothing search engines see in it (no target
	 * that is a post, a post meta key or the blog_public option).
	 *
	 * @return int[]|null
	 */
	private function post_ids( Call $call ): ?array {
		try {
			$targets = Copy::targets( $call );
		} catch ( \Throwable $e ) {
			return null;
		}
		$ids   = array();
		$watch = false;
		foreach ( (array) $targets as $target ) {
			if ( ! $target instanceof \Synenia\Journal\Target ) {
				continue;
			}
			if ( 'option' === $target->type ) {
				$watch = $watch || 'blog_public' === $target->id;
			} elseif ( 'post' === $target->type || 'post_meta' === $target->type ) {
				$watch = true;
				$id    = (int) explode( '|', $target->id, 2 )[0];
				if ( $id > 0 ) {
					$ids[ $id ] = $id;
				}
			}
		}
		$this->seen = count( $ids );
		return $watch ? array_slice( array_values( $ids ), 0, self::MAX_POSTS ) : null;
	}

	/**
	 * What search engines see of a published post: its path, the title they get (the SEO plugin's
	 * if it has one, else the title of the post), and the description, canonical address and noindex
	 * of the SEO plugin.
	 *
	 * @return array|null Null if the post is not published.
	 */
	public function read_page( int $post_id ): ?array {
		$path = ( $this->path )( $post_id );
		if ( null === $path ) {
			return null;
		}
		$data  = ( $this->seo )( $post_id );
		$seo   = is_array( $data ) ? (string) ( $data['title'] ?? '' ) : '';
		$title = '' !== trim( $seo ) ? $seo : (string) ( $this->title )( $post_id );
		$page  = array(
			'path'  => $path,
			'title' => $title,
		);
		if ( is_array( $data ) ) {
			$page['description'] = (string) ( $data['description'] ?? '' );
			$page['canonical']   = (string) ( $data['canonical'] ?? '' );
			$page['noindex']     = ! empty( $data['noindex'] );
		}
		return $page;
	}

	/** A URL for a fact: "(none)" when empty, cut at 150 characters. */
	private static function url( string $url ): string {
		$url = trim( $url );
		if ( '' === $url ) {
			return '(none)';
		}
		return mb_strlen( $url, 'UTF-8' ) > 150 ? mb_substr( $url, 0, 150, 'UTF-8' ) . '…' : $url;
	}
}
