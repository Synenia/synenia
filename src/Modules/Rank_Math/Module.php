<?php

namespace Synenia\Modules\Rank_Math;

use Synenia\Bridge\Wrapped_Ability;
use Synenia\Modules\Base_Module;
use Synenia\Modules\Seo\Common;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

final class Module extends Base_Module {

	protected $id          = 'rank-math';
	protected $label       = 'Rank Math SEO';
	protected $description = 'Rank Math abilities through Synenia: audit, settings, sitemap, home SEO, redirects and 404 logs. Changes to settings and home SEO can be undone from the journal.';

	public function kind(): string {
		return 'integration';
	}

	public function is_available(): bool {
		return defined( 'RANK_MATH_VERSION' );
	}

	public function guide(): string {
		return <<<'MD'
# Rank Math through Synenia

- Rank Math exposes its abilities only when the site is connected to a Rank Math account or the
  registration step was skipped. If a synenia/rank-math-* ability says it is not available, tell
  the user to open Rank Math in wp-admin and skip or complete the registration.
- Read before writing: synenia/rank-math-get-settings and synenia/rank-math-get-system-status.
- Per-post SEO (title, description, focus keyword, canonical, noindex): use synenia/seo-get-meta and
  synenia/seo-set-meta. Rank Math free has no ability to write post SEO meta.
- Home page SEO: synenia/rank-math-set-homepage-seo. With a static front page it writes that
  page's meta, with "latest posts" it writes the titles settings.
- synenia/rank-math-audit-site-seo first, then synenia/rank-math-fix-site-seo one test at a time.
  A fix can change the permalinks or the site description and cannot be undone from the journal:
  show the user the audit finding and get approval before passing confirm=true.
- Turning modules on/off (set-module-status) creates tables and jobs: undo puts back only the list.
  Ask first; after it, check the sitemap URL.
- create-ai-visibility-brand uses the Rank Math online service and its credits: only on explicit
  request.
- After settings changes, clear caches (synenia/flush-cache) and check the front end.
- The Rank Math SEO score of a post is computed in the editor: it stays old after changes made here.
MD . Common::guide( 'rank-math' );
	}

	public function boot(): void {
		add_action( 'synenia_journal_restored', array( Catalog::class, 'after_restore' ), 10, 2 );
	}

	public function abilities(): array {
		$wrapped = array_map( fn( array $entry ) => new Wrapped_Ability( $this->id, $entry ), Catalog::entries() );
		return array_merge( $wrapped, Common::abilities( $this->id, 'rank-math' ) );
	}
}
