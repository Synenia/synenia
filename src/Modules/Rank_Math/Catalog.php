<?php
/**
 * Rank Math abilities that Synenia wraps (studied on Rank Math 1.0.281).
 *
 * Settings abilities write the rank-math-options-* options; set-homepage-seo writes the meta of
 * the static front page, or the titles option when the home shows the latest posts.
 */

namespace Synenia\Modules\Rank_Math;

use Synenia\Journal\Target;
use Synenia\Kernel\Risk;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

final class Catalog {

	const READ = array(
		'audit-site-seo',
		'get-link-report',
		'get-post-links',
		'get-post-seo-meta',
		'get-post-schema',
		'get-top-keywords',
		'get-ai-visibility-overview',
		'get-ai-visibility-brand-insights',
		'get-ai-visibility-brand-queries',
		'get-settings',
		'get-system-status',
		'get-llms-txt',
		'get-robots-txt',
		'get-seo-scores',
		'analyze-post-content',
		'get-sitemap-status',
		'get-404-logs',
		'get-redirections',
	);

	/** Abilities about one post: whoever can edit that post may use them (Rank Math checks its own capabilities too). */
	const PER_POST = array( 'get-post-links', 'get-post-seo-meta', 'get-post-schema', 'analyze-post-content' );

	/** Settings abilities and the options they write. */
	const SETTINGS = array(
		'set-website-identity'       => array( 'rank-math-options-titles', 'rank-math-options-general' ),
		'set-global-seo-settings'    => array( 'rank-math-options-titles', 'rank-math-options-general' ),
		'set-link-settings'          => array( 'rank-math-options-general' ),
		'set-sitemap-settings'       => array( 'rank-math-options-sitemap', 'rank-math-options-general' ),
		'set-post-type-seo-settings' => array( 'rank-math-options-titles' ),
		'set-breadcrumb-settings'    => array( 'rank-math-options-general' ),
	);

	/** Read abilities whose result Synenia reworks: action => method of this class. */
	const AFTER = array(
		'audit-site-seo' => 'lighter_audit',
		'get-404-logs'   => 'explain_404',
	);

	/**
	 * The audit without what is there twice: where a finding has its fix as text, the same fix as
	 * HTML goes away. Pure.
	 *
	 * @param mixed $data What Rank Math returned.
	 * @return mixed
	 */
	public static function lighter_audit( $data, $call = null ) {
		unset( $call );
		return self::without_fix_html( $data );
	}

	/** @param mixed $value Any value. @return mixed The same without fix_html next to a fix_text. */
	public static function without_fix_html( $value, int &$dropped = 0 ) {
		if ( ! is_array( $value ) ) {
			return $value;
		}
		if ( isset( $value['fix_html'], $value['fix_text'] ) && ( '' !== (string) $value['fix_text'] || '' === (string) $value['fix_html'] ) ) {
			unset( $value['fix_html'] );
			++$dropped;
		}
		foreach ( $value as $key => $item ) {
			$value[ $key ] = self::without_fix_html( $item, $dropped );
		}
		return $value;
	}

	/** An empty list of 404s says why when the monitor of Rank Math is off. */
	public static function explain_404( $data, $call = null ) {
		$off = class_exists( '\\RankMath\\Helper' ) && method_exists( '\\RankMath\\Helper', 'is_module_active' ) && ! \RankMath\Helper::is_module_active( '404-monitor' );
		if ( $off && is_object( $call ) ) {
			$call->warnings[] = 'The 404 Monitor module of Rank Math is off: an empty list means nothing was recorded, not that there are no broken pages.';
		}
		if ( is_array( $data ) && is_array( $data['items'] ?? null ) ) {
			$data['groups'] = self::group_404( $data['items'] );
		}
		return $data;
	}

	/**
	 * The addresses of a 404 list grouped by their first folder, most requested first: many
	 * addresses under one folder are usually the pages of a previous version of the site, to be
	 * redirected together. Groups of one address are left out. Pure.
	 *
	 * @param array[] $items Rows with uri and hits.
	 * @return array[] folder, urls, hits.
	 */
	public static function group_404( array $items ): array {
		$groups = array();
		foreach ( $items as $item ) {
			$uri = is_array( $item ) ? ltrim( (string) ( $item['uri'] ?? '' ), '/' ) : '';
			if ( '' === $uri || false === strpos( $uri, '/' ) || preg_match( '#^https?:#i', $uri ) ) {
				continue;
			}
			$folder = (string) strtok( $uri, '/' );
			if ( ! isset( $groups[ $folder ] ) ) {
				$groups[ $folder ] = array(
					'folder' => $folder . '/',
					'urls'   => 0,
					'hits'   => 0,
				);
			}
			++$groups[ $folder ]['urls'];
			$groups[ $folder ]['hits'] += (int) ( $item['hits'] ?? $item['times_accessed'] ?? 0 );
		}
		$groups = array_values( array_filter( $groups, static fn( array $g ): bool => $g['urls'] > 1 ) );
		usort( $groups, static fn( array $a, array $b ): int => $b['urls'] <=> $a['urls'] );
		return array_slice( $groups, 0, 10 );
	}

	/** @return array[] Catalog entries for Wrapped_Ability. */
	public static function entries(): array {
		$entries = array();
		foreach ( self::READ as $action ) {
			$entries[] = array(
				'source' => 'rank-math/' . $action,
				'risk'   => Risk::READ,
			) + ( in_array( $action, self::PER_POST, true ) ? array( 'capability' => 'edit_posts', 'post_field' => 'post_id' ) : array() )
				+ ( isset( self::AFTER[ $action ] ) ? array( 'after' => array( __CLASS__, self::AFTER[ $action ] ) ) : array() );
		}
		foreach ( self::SETTINGS as $action => $options ) {
			$entries[] = array(
				'source'  => 'rank-math/' . $action,
				'risk'    => Risk::WRITE,
				'targets' => static fn() => array_map( array( Target::class, 'option' ), $options ),
			);
		}
		$entries[] = array(
			'source'      => 'rank-math/set-module-status',
			'risk'        => Risk::DESTRUCTIVE,
			'targets'     => static fn() => array( Target::option( 'rank_math_modules' ) ),
			'description' => 'Runs rank-math/set-module-status through Synenia. Turning modules on or off also creates tables, rewrite rules and scheduled jobs: undo puts back only the list of modules (and resets the rewrite rules), so requires confirm=true.',
		);
		$entries[] = array(
			'source'      => 'rank-math/set-plugin-preferences',
			'risk'        => is_multisite() ? Risk::DESTRUCTIVE : Risk::WRITE,
			'targets'     => is_multisite() ? null : static fn() => array( Target::option( 'auto_update_plugins' ) ),
			'description' => is_multisite()
				? 'Runs rank-math/set-plugin-preferences through Synenia. On multisite the setting is network wide and cannot be undone from the journal: requires confirm=true.'
				: 'Runs rank-math/set-plugin-preferences through Synenia (undoable).',
		);
		$entries[] = array(
			'source'  => 'rank-math/set-homepage-seo',
			'risk'    => Risk::WRITE,
			'targets' => array( __CLASS__, 'homepage_targets' ),
		);
		$entries[] = array(
			'source'      => 'rank-math/fix-site-seo',
			'risk'        => Risk::DESTRUCTIVE,
			'description' => 'Runs rank-math/fix-site-seo through Synenia. What a fix changes depends on the test, so it cannot be undone from the journal: requires confirm=true.',
		);
		$entries[] = array(
			'source'      => 'rank-math/create-ai-visibility-brand',
			'risk'        => Risk::IRREVERSIBLE,
			'external'    => true,
			'description' => 'Runs rank-math/create-ai-visibility-brand through Synenia. It uses the Rank Math online service and its credits: cannot be undone, requires confirm=true.',
		);
		return $entries;
	}

	/** Options whose restore must clear the Rank Math caches. */
	const OPTIONS = array( 'rank-math-options-general', 'rank-math-options-titles', 'rank-math-options-sitemap', 'rank_math_modules' );

	/**
	 * After the journal puts back a Rank Math option (straight to the database, so Rank Math's own
	 * update_option hooks do not run): clear its settings and sitemap caches, and the rewrite rules
	 * when modules changed.
	 */
	public static function after_restore( string $type, string $id ): void {
		if ( 'option' !== $type || ! in_array( $id, self::OPTIONS, true ) ) {
			return;
		}
		if ( class_exists( '\\RankMath\\Sitemap\\Cache_Watcher' ) ) {
			\RankMath\Sitemap\Cache_Watcher::clear();
		}
		if ( function_exists( 'rank_math' ) && isset( rank_math()->settings ) ) {
			rank_math()->settings->reset();
		}
		if ( 'rank_math_modules' === $id ) {
			delete_option( 'rewrite_rules' );
		}
	}

	/** Static front page: its Rank Math meta; latest posts: the titles option. */
	public static function homepage_targets(): array {
		$page = 'page' === get_option( 'show_on_front' ) ? (int) get_option( 'page_on_front' ) : 0;
		if ( ! $page ) {
			return array( Target::option( 'rank-math-options-titles' ) );
		}
		return array(
			Target::post_meta( $page, 'rank_math_title' ),
			Target::post_meta( $page, 'rank_math_description' ),
			Target::post_meta( $page, 'rank_math_focus_keyword' ),
		);
	}
}
