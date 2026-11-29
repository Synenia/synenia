<?php
/**
 * An ability of another plugin that Synenia watches instead of wrapping: the AI calls the
 * original, on whatever MCP server exposes it, and Synenia keeps the state before the change in
 * the journal, so it can be undone. Nothing is added in front of the original: no dry run, no
 * confirmation, no health check.
 *
 * It stands for the original in the journal (same name), and is never run by the pipeline.
 */

namespace Synenia\Bridge;

use Synenia\Kernel\Ability;
use Synenia\Kernel\Call;
use Synenia\Kernel\Risk;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

final class Observed_Ability extends Ability {

	/** @var string Name of the original ability, e.g. 'elementor/manage-elements'. */
	public $source;

	/** @var callable(array): \Synenia\Journal\Target[] */
	private $target_fn;

	/**
	 * @param string   $category Module id.
	 * @param string   $source   Name of the original ability.
	 * @param callable $targets  (array $input): Target[], what a call touches.
	 */
	public function __construct( string $category, string $source, callable $targets ) {
		$this->source      = $source;
		$this->category    = $category;
		$this->name        = $source;
		$this->label       = $source;
		$this->risk        = Risk::WRITE;
		$this->target_fn   = $targets;
		$this->description = $source . ', watched by Synenia: its changes are kept in the change journal.';
	}

	/** The original name: journal rows carry it, so undo and the access map follow the plugin. */
	public function full_name(): string {
		return $this->source;
	}

	public function schema(): array {
		return array( 'type' => 'object' );
	}

	public function targets( Call $call ): array {
		return (array) ( $this->target_fn )( $call->input );
	}

	public function run( Call $call ) {
		return new \WP_Error( 'synenia_observed', $this->source . ' is run by its own plugin, not by Synenia.' );
	}
}
