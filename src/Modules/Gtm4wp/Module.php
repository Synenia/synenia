<?php
/**
 * GTM4WP (Google Tag Manager for WordPress): the AI uses the abilities of the plugin itself,
 * listed as tools on the servers of Synenia, and Synenia keeps the settings they change in the
 * change journal (Bridge\Observer).
 */

namespace Synenia\Modules\Gtm4wp;

use Synenia\Modules\Base_Module;
use Synenia\Modules\Observing;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

final class Module extends Base_Module implements Observing {

	protected $id          = 'gtm4wp';
	protected $label       = 'GTM4WP';
	protected $description = 'The AI works with the abilities of Google Tag Manager for WordPress itself: status, settings, export and import. Synenia keeps every change to the settings in the change journal, so it can be undone from MCP Activity.';

	public function kind(): string {
		return 'integration';
	}

	public function is_available(): bool {
		return defined( 'GTM4WP_VERSION' );
	}

	/** @return array<string, array{targets: callable|null, label: string}> Abilities Synenia watches. */
	public function observed(): array {
		return Catalog::observed();
	}

	/** @return string[] The abilities of GTM4WP to list as tools on the servers of Synenia. */
	public function direct_tools(): array {
		try {
			$registered = array();
			foreach ( wp_get_abilities() as $ability ) {
				$registered[ $ability->get_name() ] = (string) ( $ability->get_meta()['mcp']['type'] ?? 'tool' );
			}
			return Catalog::tools( $registered );
		} catch ( \Throwable $e ) {
			return array();
		}
	}

	/** @return array<string, string> */
	public function instructions(): array {
		return array(
			'gtm4wp' => 'Tracking: start from synenia/tracking-audit (what is on the pages and where it comes from), then the gtm4wp-… tools for the Google Tag Manager plugin. Read the guide of the gtm4wp module first.',
		);
	}

	public function guide(): string {
		return <<<'MD'
# Google Tag Manager for WordPress (GTM4WP) with Synenia

- The abilities of GTM4WP are listed as tools of this server (gtm4wp-…). Start with
  gtm4wp/get-status: containers that load, where the code is placed, the modules switched on
  and the configuration problems the plugin reports.
- Before changing anything call synenia/tracking-audit: it reads the pages as a visitor gets
  them and says which tags are there, with which ids, and where each one comes from. A tag
  that is both in the page and in the GTM container fires twice.
- One point of control: tags belong in the GTM container. A Pixel, a gtag.js or another
  container found in the theme, in a snippet plugin or in a page must be removed from there
  once the same tag is in the container — never before, or tracking stops in between. Removing
  them is a change the user must approve one by one.
- gtm4wp/update-settings follows its own protocol: get-settings first, show the user the old
  and the new value and wait for an explicit yes, then send only the options that change with
  the values_hash you read as expected_hash. A table option (the containers) is sent whole.
  Synenia keeps the settings as they were before the call: synenia/list-changes shows the
  change, synenia/undo-change puts them back. gtm4wp/import-settings replaces every option and
  needs confirm true: it can be undone the same way.
- The abilities that test a Google key, test a destination or send refunds again act outside
  the site: they are listed in MCP Activity and cannot be undone.
- GTM4WP writes the data layer; what the tags do with it is decided inside Google Tag Manager,
  which you cannot reach from here. Say so, and give the user the names of the events and of
  the variables to use there.
- Forms: GTM4WP knows Contact Form 7 only. A form of Elementor, WPForms or another plugin
  sends nothing to the data layer: it needs a listener tag in the GTM container, or a small
  piece of code. Propose the first; for the second tell the user it is code (Synenia Pro).
- Consent: do not switch on a tag for a site that has no consent banner. GTM4WP has a Consent
  Mode section and works with CookieYes, Cookiebot, Axeptio and WebToffee: check it in
  get-settings and tell the user what is missing.
- Page cache: a value written by PHP into the page is the same for every visitor of a cached
  page. Never put an event id or anything about one visitor there.
- After a change check the result with synenia/tracking-audit on the same pages. It reads the
  HTML: it sees that a tag is on the page, not that it fires. Firing is checked by the user
  with the preview of Google Tag Manager.
- "Only output on production environments" keeps the container off a staging copy: check
  get-status (container_output) before concluding that the plugin does not work.
MD;
	}
}
