<?php

namespace Synenia\Modules\Polylang\Abilities;

use Synenia\Kernel\Ability;
use Synenia\Kernel\Call;
use Synenia\Kernel\Risk;
use Synenia\Kernel\Schema;
use Synenia\Modules\Polylang\Polylang;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

final class Get_Languages extends Ability {

	public $name        = 'polylang-get-languages';
	public $label       = 'Polylang: languages';
	public $description = 'The languages of the site with Polylang: slug, name, locale, whether it is the default, its home address and how many posts and pages it has; how the language shows in the addresses, whether the default language is hidden, whether the language of the browser is detected (then caches skip the home), and whether the cache of the languages is set. Read only.';
	public $category    = 'polylang';
	public $risk        = Risk::READ;
	public $capability  = 'edit_posts';

	public function schema(): array {
		return Schema::object( array() );
	}

	public function run( Call $call ) {
		$out = array();
		foreach ( Polylang::languages() as $lang ) {
			$out[] = array(
				'slug'    => (string) $lang->slug,
				'name'    => (string) $lang->name,
				'locale'  => (string) $lang->locale,
				'default' => function_exists( 'pll_default_language' ) && pll_default_language() === $lang->slug,
				'home'    => function_exists( 'pll_home_url' ) ? (string) pll_home_url( (string) $lang->slug ) : '',
				'posts'   => function_exists( 'pll_count_posts' ) ? (int) pll_count_posts( (string) $lang->slug, array( 'post_type' => array( 'post', 'page' ) ) ) : null,
			);
		}
		return array(
			'languages' => $out,
			'settings'  => Polylang::settings(),
			'cached'    => false !== get_transient( Polylang::CACHE ),
		);
	}
}
