<?php
/**
 * Yoast SEO abilities that Synenia wraps (studied on Yoast SEO 28.8).
 *
 * Settings go to the wpseo, wpseo_social and wpseo_titles options; post SEO data goes to the
 * _yoast_wpseo_* post meta, then Yoast rebuilds its indexable (its read model) from that meta.
 */

namespace Synenia\Modules\Yoast;

use Synenia\Journal\Target;
use Synenia\Kernel\Risk;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

final class Catalog {

	const READ = array( 'get-post-seo-data', 'get-readability-scores', 'get-seo-scores', 'get-inclusive-language-scores' );

	/** Settings abilities and the options they write. */
	const SETTINGS = array(
		'set-xml-sitemap-status'                 => array( 'wpseo' ),
		'set-schema-framework-status'            => array( 'wpseo' ),
		'set-schema-aggregation-endpoint-status' => array( 'wpseo' ),
		'set-open-graph-status'                  => array( 'wpseo_social' ),
		'set-x-card-status'                      => array( 'wpseo_social' ),
		'update-site-representation'             => array( 'wpseo_titles', 'wpseo_social' ),
	);

	/** Post meta written by update-post-seo-data (without the _yoast_wpseo_ prefix). */
	const POST_META = array( 'title', 'metadesc', 'canonical', 'opengraph-title', 'opengraph-description', 'twitter-title', 'twitter-description', 'schema_page_type', 'schema_article_type', 'is_cornerstone', 'meta-robots-noindex', 'meta-robots-nofollow', 'meta-robots-adv', 'focuskw' );

	const OPTIONS = array( 'wpseo', 'wpseo_social', 'wpseo_titles' );

	/** @return array[] Catalog entries for Wrapped_Ability. */
	public static function entries(): array {
		$entries = array();
		foreach ( self::READ as $action ) {
			// The data of one post: whoever can edit that post (Yoast checks its own capability too).
			$entries[] = array(
				'source' => 'yoast-seo/' . $action,
				'risk'   => Risk::READ,
			) + ( 'get-post-seo-data' === $action ? array( 'capability' => 'edit_posts', 'post_field' => 'post_id' ) : array() );
		}
		foreach ( self::SETTINGS as $action => $options ) {
			$entries[] = array(
				'source'  => 'yoast-seo/' . $action,
				'risk'    => Risk::WRITE,
				'targets' => static fn() => array_map( array( Target::class, 'option' ), $options ),
			);
		}
		$entries[] = array(
			'source'     => 'yoast-seo/update-post-seo-data',
			'risk'       => Risk::WRITE,
			'targets'    => array( __CLASS__, 'post_targets' ),
			'capability' => 'edit_posts',
			'post_field' => 'post_id',
		);
		$entries[] = array(
			'source'      => 'yoast-seo/set-llms-txt-status',
			'risk'        => Risk::DESTRUCTIVE,
			'targets'     => static fn() => array( Target::option( 'wpseo' ) ),
			'description' => 'Runs yoast-seo/set-llms-txt-status through Synenia. Turning llms.txt on or off also writes or removes the llms.txt file and its weekly job; undo replays Yoast so the file follows the setting again. Requires confirm=true.',
		);
		return $entries;
	}

	/** The SEO meta of the post named by post_id or permalink. */
	public static function post_targets( array $input ): array {
		$id = (int) ( $input['post_id'] ?? 0 );
		if ( ! $id && ! empty( $input['permalink'] ) && is_string( $input['permalink'] ) ) {
			$id = self::post_by_permalink( $input['permalink'] );
		}
		if ( ! $id ) {
			return array();
		}
		return array_map( static fn( $key ) => Target::post_meta( $id, '_yoast_wpseo_' . $key ), self::POST_META );
	}

	/** The post id the way Yoast resolves a permalink (its indexables), 0 when not a post. */
	private static function post_by_permalink( string $permalink ): int {
		if ( function_exists( 'YoastSEO' ) ) {
			try {
				$indexable = \YoastSEO()->classes->get( \Yoast\WP\SEO\Repositories\Indexable_Repository::class )->find_by_permalink( $permalink );
				if ( $indexable && 'post' === $indexable->object_type ) {
					return (int) $indexable->object_id;
				}
			} catch ( \Throwable $e ) {
				return 0;
			}
		}
		return 0;
	}

	/** @var array<int, bool> Posts already rebuilt in this request. */
	private static $rebuilt = array();

	/**
	 * After the journal puts back Yoast data straight to the database (no update_option hooks):
	 * rebuild the post indexable once, clear the options cache, and replay Yoast's update_option
	 * watchers (llms.txt file and schedule, schema aggregation, sitemap) with old and new value.
	 *
	 * @param array|null $previous State before the restore (from the journal).
	 */
	public static function after_restore( string $type, string $id, $previous = null ): void {
		if ( 'post_meta' === $type && false !== strpos( $id, '|_yoast_wpseo_' ) ) {
			$post = (int) strtok( $id, '|' );
			if ( empty( self::$rebuilt[ $post ] ) ) {
				self::$rebuilt[ $post ] = true;
				add_action( 'shutdown', static fn() => self::rebuild_post( $post ) );
			}
			return;
		}
		if ( 'option' !== $type || ! in_array( $id, self::OPTIONS, true ) ) {
			return;
		}
		if ( class_exists( '\\WPSEO_Options' ) && method_exists( '\\WPSEO_Options', 'clear_cache' ) ) {
			\WPSEO_Options::clear_cache();
		}
		wp_cache_delete( $id, 'options' );
		$old = is_array( $previous ) && isset( $previous['value'] ) ? maybe_unserialize( $previous['value'] ) : array();
		$new = get_option( $id );
		do_action( "update_option_{$id}", $old, $new, $id );
		if ( 'wpseo' === $id ) {
			delete_option( 'rewrite_rules' );
		}
	}

	/** Rebuilds the Yoast indexable of a post from its meta (what Yoast does after its own writes). */
	public static function rebuild_post( int $post_id ): void {
		if ( ! $post_id || ! function_exists( 'YoastSEO' ) ) {
			return;
		}
		try {
			$repository = \YoastSEO()->classes->get( \Yoast\WP\SEO\Repositories\Indexable_Repository::class );
			$builder    = \YoastSEO()->classes->get( \Yoast\WP\SEO\Builders\Indexable_Builder::class );
			$indexable  = $repository->find_by_id_and_type( $post_id, 'post', false );
			$builder->build_for_id_and_type( $post_id, 'post', $indexable ? $indexable : false );
		} catch ( \Throwable $e ) {
			return;
		}
	}
}
