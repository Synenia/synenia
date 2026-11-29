<?php
/**
 * PixelYourSite (free and Pro): the AI uses the abilities of the plugin itself, listed as tools on
 * the servers of Synenia, and Synenia keeps what they change in the change journal
 * (Bridge\Observer). The abilities exist only while "external access" is on in PixelYourSite.
 */

namespace Synenia\Modules\Pixelyoursite;

use Synenia\Modules\Base_Module;
use Synenia\Modules\Observing;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

final class Module extends Base_Module implements Observing {

	protected $id          = 'pixelyoursite';
	protected $label       = 'PixelYourSite';
	protected $description = 'The AI works with the abilities of PixelYourSite itself: pixels, events, advanced matching and the tracking audit of the plugin. Synenia keeps every change to the settings and to existing events in the change journal, so it can be undone from MCP Activity.';

	public function kind(): string {
		return 'integration';
	}

	/** @return \Synenia\Journal\Target_Type[] */
	public function target_types(): array {
		return array( new Setting_Target() );
	}

	public function is_available(): bool {
		return function_exists( '\PixelYourSite\PYS' );
	}

	/** @return array<string, array{targets: callable|null, label: string}> Abilities Synenia watches. */
	public function observed(): array {
		return Catalog::observed();
	}

	/** @return string[] The abilities of PixelYourSite to list as tools on the servers of Synenia. */
	public function direct_tools(): array {
		try {
			$registered = array();
			foreach ( wp_get_abilities() as $ability ) {
				$type = Catalog::tool_type( (array) $ability->get_meta() );
				if ( null !== $type ) {
					$registered[ $ability->get_name() ] = $type;
				}
			}
			return Catalog::tools( $registered );
		} catch ( \Throwable $e ) {
			return array();
		}
	}

	/** @return array<string, string> */
	public function instructions(): array {
		return self::instructions_for( Catalog::has_tools( $this->direct_tools() ) );
	}

	/**
	 * The instruction of the module, with or without the tools of the plugin. Pure.
	 *
	 * @return array<string, string>
	 */
	public static function instructions_for( bool $has_tools ): array {
		if ( $has_tools ) {
			return array(
				'pixelyoursite' => 'Tracking with PixelYourSite: start from synenia/tracking-audit (what is on the pages and where it comes from), then the pixelyoursite-… tools of the plugin. Read the guide of the pixelyoursite module first.',
			);
		}
		return array(
			'pixelyoursite' => 'PixelYourSite is active but its tools are not open to this server: its external access is off. If the user wants to work on the pixels, ask them to switch on "Allow other MCP servers to use PixelYourSite tools" (Other MCP servers, in PixelYourSite → MCP), and tell them that it opens the abilities of PixelYourSite to every MCP server of the site, not only to Synenia.',
		);
	}

	public function guide(): string {
		return <<<'MD'
# PixelYourSite with Synenia

- The abilities of PixelYourSite are listed as tools of this server: pixelyoursite-… on the
  free plugin, pixelyoursite-pro-… on the Pro one. Other MCP servers can use them only while
  "Allow other MCP servers to use PixelYourSite tools" (Other MCP servers, in PixelYourSite → MCP)
  is on; without it they are not listed here, or they are refused. Ask the user to switch it on,
  and say that it opens them to every MCP server of the site.
- Start with synenia/tracking-audit: it reads the pages as a visitor gets them and says which
  tags are there, with which ids, and where each one comes from. Then get-tracking-audit of the
  plugin for what PixelYourSite itself thinks is missing.
- One place for each pixel. A Meta Pixel, a Google tag or a TikTok pixel sent by PixelYourSite
  must not also come from Google Tag Manager, the theme or a snippet: it would count every event
  twice. Show the user where each one is and agree which one stays.
- Every write of PixelYourSite follows its own protocol: the first call returns a preview and a
  confirmation_id and changes nothing. Show the preview to the user, wait for an explicit yes in a
  new message, then send the same arguments with confirm true and that confirmation_id. The
  request of the user is not the yes.
- Never repeat a token (Conversions API, TikTok Events API, OpenAI) you read or the user gives
  you: say only whether it is set.
- Consent: do not switch on a pixel on a site without a consent banner. Check the consent
  settings of the plugin and tell the user what is missing.
- What can be undone: Synenia keeps the settings as they were before the call and the custom
  events that already existed; synenia/list-changes shows the change, synenia/undo-change puts it
  back. Creating, copying or deleting a custom event cannot be undone: say so before asking for
  the yes, and prefer disabling an event to deleting it.
- The free plugin has no tools for platform credentials, advanced matching or the Super Pack:
  those need PixelYourSite Pro.
- Calls made through the MCP server of PixelYourSite itself (with its own tokens) are kept in the
  journal too and can be undone the same way, but the writing switch and the permissions of
  Synenia do not apply there: they sign in with a token of PixelYourSite, not with an access of
  Synenia. Only the confirmation and the read-only switch of PixelYourSite stand in front of them.
- After a change check the result with synenia/tracking-audit on the same pages. It reads the
  HTML: it sees that a pixel is on the page, not that it fires. Firing is checked by the user with
  the test tools of each platform (Meta Events Manager, Google Tag Assistant, TikTok Pixel
  Helper).
MD;
	}
}
