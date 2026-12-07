<?php
/**
 * The common SEO abilities (same fields with Rank Math or Yoast). They have no module of their
 * own: the module of the active SEO plugin carries them, with this guide section.
 */

namespace Synenia\Modules\Seo;

use Synenia\Kernel\Ability;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

final class Common {

	/** @return Ability[] Empty unless $provider is the SEO plugin Synenia writes to. */
	public static function abilities( string $module_id, string $provider ): array {
		if ( Seo::provider() !== $provider ) {
			return array();
		}
		$list = array( new Abilities\Get_Meta(), new Abilities\Set_Meta(), new Abilities\Set_Home() );
		foreach ( $list as $ability ) {
			$ability->category = $module_id;
		}
		return $list;
	}

	public static function guide( string $provider ): string {
		if ( Seo::provider() !== $provider ) {
			return '';
		}
		return <<<'MD'


# Common SEO fields

- synenia/seo-get-meta and synenia/seo-set-meta read and write title, description, focus keyword,
  canonical and noindex of a post or page. The same abilities work with Rank Math and Yoast.
- Only the fields you pass change; an empty string clears a field. Each field is one journal
  change: to undo everything, undo every change id returned.
- Before writing, read the current values and show the user old and new.
- Titles: about 50-60 characters, descriptions about 120-155; keep the brand style of the site.
- noindex hides the page from search engines: never set it without the user's explicit request.
MD;
	}
}
