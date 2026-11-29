<?php
/**
 * Elementor: the AI uses the abilities of Elementor itself (Synenia adds one, the anchor of an
 * element, which Elementor leaves out), through
 * the MCP server of Synenia or the one of Elementor, and Synenia keeps their changes to pages and
 * global variables in the change journal (Bridge\Observer).
 */

namespace Synenia\Modules\Elementor;

use Synenia\Modules\Base_Module;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

final class Module extends Base_Module implements \Synenia\Modules\Observing {

	protected $id          = 'elementor';
	protected $label       = 'Elementor';
	protected $description = 'The AI works with the abilities of Elementor itself, listed as tools on the MCP servers of Synenia as on the one of Elementor. Synenia keeps what they change on a page (elements, settings, status) and the global variables in the change journal, so it can be undone from MCP Activity.';

	protected $abilities = array(
		Abilities\Set_Anchor::class,
	);

	public function kind(): string {
		return 'integration';
	}

	public function is_available(): bool {
		return defined( 'ELEMENTOR_VERSION' );
	}

	/** @return array<string, array{targets: callable|null, label: string}> Abilities Synenia watches. */
	public function observed(): array {
		return Catalog::observed();
	}

	/** @return string[] The abilities of Elementor to list as tools on the servers of Synenia. */
	public function direct_tools(): array {
		try {
			$registered = array();
			foreach ( wp_get_abilities() as $ability ) {
				$registered[ $ability->get_name() ] = (string) ( $ability->get_meta()['mcp']['type'] ?? 'tool' );
			}
			$class = '\\Elementor\\MCP\\Composer\\Mcp\\Registry';
			$own   = class_exists( $class ) && method_exists( $class, 'instance' ) ? $class::instance()->get_tools() : null;
			return Catalog::tools( is_array( $own ) ? $own : null, $registered );
		} catch ( \Throwable $e ) {
			return array();
		}
	}

	/** @return array<string, string> */
	public function instructions(): array {
		return array(
			'elementor' => 'The elementor-… tools build and edit pages made with Elementor: use them only for that, not to inspect the site and not for other WordPress content.',
		);
	}

	/** @return string[] Steps this module adds to a procedure. */
	public function procedure_steps( string $name, array $open = array() ): array {
		return 'health-check' === $name ? array( 'Do not use the elementor-… tools for the health check: elementor-get-system-info repeats what Synenia already gave you and returns the email of the administrator.' ) : array();
	}

	/** Tools of Elementor that look at the site, not at a page: their description says where to look instead. */
	const SITE_TOOLS = array( 'elementor-get-system-info', 'elementor-agent-ready-scan', 'elementor-get-license-status', 'elementor-list-experiments' );

	/** @return array<string, string> Tool name => text added to its description on the servers of Synenia. */
	public function tool_hints(): array {
		return array_fill_keys( self::SITE_TOOLS, ' On this site, for the state of the site (health check, plugins, updates, errors) use synenia-get-procedure and synenia-health-summary instead of this tool.' );
	}

	public function boot(): void {
		add_action( 'synenia_journal_restored', array( Catalog::class, 'after_restore' ), 10, 2 );
	}

	public function guide(): string {
		return <<<'MD'
# Elementor with Synenia

- The abilities of Elementor are listed as tools of this server (elementor-…): read the
  description of a tool before its first use, it is the manual of that ability.
- Work on Elementor pages with the abilities of Elementor (elementor/…), not by writing
  _elementor_data yourself: only the Elementor abilities are kept in the change journal.
- Changes made to one page (elementor/build-composition, manage-elements, update-page-settings,
  publish-document) and to the global variables can be undone: synenia/list-changes shows them,
  synenia/undo-change puts the page back as it was before that call. One call can leave more
  than one row (the post and its Elementor data): undo every id of its change.ids.
- Anchors: the tools of Elementor drop the id you give an element, without saying so. To make a
  link such as #contacts work, call synenia/elementor-set-anchor on the element it must reach.
- Text accepts a few inline tags only: a style or an id written inside the text is removed when
  the page is saved. Put colours and sizes in the style input or in a class.
- There is no HTML block among the elements you can create: a form or an embed of another
  service cannot be pasted in. Use the form element of Elementor, or tell the user.
- Images: when you can run a command, elementor/request-media-upload with curl is the lighter
  way; synenia/upload-media (base64) is for small files when you cannot.
- To check a page before it is published call synenia/render-page with its post_id: it reads the
  draft as a visitor will see it. A picture of the page needs a browser on your side
  (elementor/create-preview-link gives the address).
- If the description of an Elementor tool reaches you cut, read it whole with
  mcp-adapter-get-ability-info before using the tool.
- Global classes, default styles, components and new pages are not kept: Synenia cannot undo
  them. Describe such a change to the user before making it.
- A page is a draft until elementor/publish-document: build, give the user the preview link
  (elementor/create-preview-link), publish only when they ask.
- After an undo Elementor rebuilds the CSS of the page at its next view: check the result with
  synenia/render-page.
MD;
	}
}
