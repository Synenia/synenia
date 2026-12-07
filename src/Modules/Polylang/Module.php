<?php

namespace Synenia\Modules\Polylang;

use Synenia\Modules\Base_Module;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/** Polylang through Synenia (#119): languages, translations of the strings, links between translations, the cache of the languages. */
final class Module extends Base_Module {

	protected $id          = 'polylang';
	protected $label       = 'Polylang';
	protected $description = 'Polylang through Synenia: the languages and how they show in the addresses, the translations of the strings (title, tagline and the strings of themes and plugins) in the change journal, the translations of a content and the links between them, the cache of the languages.';

	public function kind(): string {
		return 'integration';
	}

	public function is_available(): bool {
		return function_exists( 'pll_languages_list' ) && function_exists( 'PLL' );
	}

	public function abilities(): array {
		return array(
			new Abilities\Get_Languages(),
			new Abilities\Get_Strings(),
			new Abilities\Set_String(),
			new Abilities\Get_Translations(),
			new Abilities\Link_Translations(),
			new Abilities\Clear_Cache(),
		);
	}

	/** The translations of the strings live in a meta of the term of each language: kept by the journal. */
	public function target_types(): array {
		return array( new \Synenia\Journal\Targets\Term_Meta_Target() );
	}

	public function guide(): string {
		return <<<'MD'
# Polylang through Synenia

- Start with synenia/polylang-get-languages: the languages, the default one, how the language
  shows in the address (directory, subdomain, a domain per language), whether the default language
  is hidden from the addresses and whether the language of the browser is detected.
- Title, tagline and the strings of themes and plugins (Languages › Translations): read them with
  synenia/polylang-get-strings, set one translation per call with synenia/polylang-set-string. The
  change journal keeps it: synenia/undo-change puts it back. Never PHP with the classes of Polylang.
- The translations of a page or a post: synenia/polylang-get-translations. To link two contents as
  translations of each other: synenia/polylang-link-translations (each must already be in its
  language). The answer gives the links before, to put them back if needed.
- Home and canonical on an old address (after a move from a stage), or a language that does not
  show: the list of the languages is cached in a transient. Empty it with
  synenia/polylang-clear-cache, then check with synenia/render-page.
- The home is not cached when Polylang detects the language of the browser: every visitor gets the
  home drawn for them (synenia/cache-why says it). Turning the detection off, or giving the home its
  language in the address, lets the cache serve it: a choice for the user, in Languages › Settings.
- SEO: with Rank Math or Yoast, the title and the description of the home of each language are set
  on the page of that language (synenia/seo-set-meta with its id): polylang-get-languages gives the
  home address of each one.
MD;
	}
}
