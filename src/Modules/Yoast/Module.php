<?php

namespace Synenia\Modules\Yoast;

use Synenia\Bridge\Wrapped_Ability;
use Synenia\Modules\Base_Module;
use Synenia\Modules\Seo\Common;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

final class Module extends Base_Module {

	protected $id          = 'yoast';
	protected $label       = 'Yoast SEO';
	protected $description = 'Yoast SEO abilities through Synenia: SEO and readability scores, post SEO data, sitemap, schema, social settings. Changes to settings and post SEO data can be undone from the journal.';

	public function kind(): string {
		return 'integration';
	}

	public function is_available(): bool {
		return defined( 'WPSEO_VERSION' );
	}

	public function guide(): string {
		return <<<'MD'
# Yoast SEO through Synenia

- Yoast keeps a read model (indexables). If a post "cannot be found", the site may not be indexed
  yet: tell the user to run the SEO data optimization in Yoast (Tools) or `wp yoast index`.
- Per-post SEO: prefer synenia/seo-get-meta and synenia/seo-set-meta (same fields as Rank Math).
  synenia/yoast-update-post-seo-data covers more fields (Open Graph, X, schema types, cornerstone).
- Scores: synenia/yoast-get-seo-scores and synenia/yoast-get-readability-scores to find weak posts.
- Feature switches (sitemap, schema, Open Graph, X card) are undoable; after the sitemap switch,
  check /sitemap_index.xml.
- llms.txt (set-llms-txt-status) also writes a file that undo does not remove: ask first,
  confirm=true.
- Site representation (organization or person, logo, social profiles) is undoable.
- SEO scores (_yoast_wpseo_linkdex) are computed in the editor: after changes made here they stay
  old until someone opens the post in the editor.
MD . Common::guide( 'yoast' );
	}

	public function boot(): void {
		add_action( 'synenia_journal_restored', array( Catalog::class, 'after_restore' ), 10, 3 );
	}

	public function abilities(): array {
		$wrapped = array_map( fn( array $entry ) => new Wrapped_Ability( $this->id, $entry ), Catalog::entries() );
		return array_merge( $wrapped, Common::abilities( $this->id, 'yoast' ) );
	}
}
