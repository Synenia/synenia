<?php

namespace Synenia\Modules\Seo\Abilities;

use Synenia\Kernel\Ability;
use Synenia\Kernel\Call;
use Synenia\Kernel\Risk;
use Synenia\Kernel\Schema;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/** The SEO of the home of one language (#122): the page shown as home in that language, with seo-set-meta. */
final class Set_Home extends Ability {

	public $name        = 'seo-set-home';
	public $label       = 'Set SEO of the home of a language';
	public $description = 'Sets SEO title, meta description and focus keyword of the home page, in the language given on a site with Polylang or WPML (lang, e.g. "en"; without it, the default language), in the active SEO plugin (Rank Math or Yoast). It finds the page that is the home in that language and writes it as synenia/seo-set-meta does (undoable from the journal). A home that shows the latest posts has no page: then use the settings of the SEO plugin.';
	public $category    = 'seo';
	public $risk        = Risk::WRITE;
	public $capability  = 'edit_pages';

	public function schema(): array {
		return Schema::object(
			array(
				'lang'          => array( 'type' => 'string', 'description' => 'Language slug (Polylang or WPML); empty: the default language.' ),
				'title'         => array( 'type' => 'string' ),
				'description'   => array( 'type' => 'string' ),
				'focus_keyword' => array( 'type' => 'string' ),
			)
		);
	}

	/**
	 * The page that is the home in a language: the front page, or its translation. 0 when the home
	 * shows the latest posts, or the language has no translation of it. Pure but for the callables.
	 *
	 * @param callable $translate front page id, lang => id or 0.
	 */
	public static function home_of( int $front, string $lang, callable $translate ): int {
		if ( $front <= 0 ) {
			return 0;
		}
		return '' === $lang ? $front : (int) $translate( $front, $lang );
	}

	/** The translation of a page with the language plugin of the site. */
	private static function translate( int $id, string $lang ): int {
		if ( function_exists( 'pll_get_post' ) ) {
			return (int) pll_get_post( $id, $lang );
		}
		if ( has_filter( 'wpml_object_id' ) ) {
			return (int) apply_filters( 'wpml_object_id', $id, 'page', false, $lang );
		}
		return 0;
	}

	public function run( Call $call ) {
		$front = 'page' === get_option( 'show_on_front' ) ? (int) get_option( 'page_on_front' ) : 0;
		if ( ! $front ) {
			return new \WP_Error( 'synenia_bad_input', 'The home shows the latest posts: there is no page to write. With Rank Math use synenia/rank-math-set-homepage-seo (one title for every language), with Yoast its settings.' );
		}
		$lang = trim( (string) ( $call->input['lang'] ?? '' ) );
		if ( '' !== $lang && ! function_exists( 'pll_get_post' ) && ! has_filter( 'wpml_object_id' ) ) {
			return new \WP_Error( 'synenia_bad_input', 'lang needs Polylang or WPML, and neither is active.' );
		}
		$page = self::home_of( $front, $lang, static fn( int $id, string $l ): int => self::translate( $id, $l ) );
		if ( ! $page ) {
			return new \WP_Error( 'synenia_bad_input', 'The home has no translation in ' . $lang . ': create it in that language first.' );
		}
		$set = \Synenia\Plugin::registry()->abilities()['synenia/seo-set-meta'] ?? null;
		if ( ! $set instanceof Ability ) {
			return new \WP_Error( 'synenia_no_seo_plugin', 'No supported SEO plugin (Rank Math or Yoast) is active on this site.' );
		}
		$input = array_intersect_key( $call->input, array_flip( array( 'title', 'description', 'focus_keyword' ) ) ) + array( 'post_id' => $page );
		$out   = \Synenia\Plugin::pipeline()->run( $set, $input )->to_output();
		return is_wp_error( $out ) ? $out : array(
			'home_page' => $page,
			'lang'      => '' === $lang ? 'default' : $lang,
			'result'    => $out,
		);
	}
}
