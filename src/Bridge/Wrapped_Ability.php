<?php
/**
 * A Synenia ability around an ability of another plugin.
 *
 * The other plugin does the work; Synenia adds levels, consent, journal and log. The catalog
 * entry says how risky it is and what it touches (journal targets), because Synenia cannot see
 * inside the other plugin.
 */

namespace Synenia\Bridge;

use Synenia\Kernel\Ability;
use Synenia\Kernel\Call;
use Synenia\Kernel\Risk;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

final class Wrapped_Ability extends Ability {

	/** @var string Name of the original ability, e.g. 'rank-math/get-settings'. */
	public $source;

	/** @var (callable(array): \Synenia\Journal\Target[])|null */
	private $target_fn;

	/** @var (callable(mixed, Call): mixed)|null Reworks what the original returned. */
	private $after_fn;

	/**
	 * @param string $category Module id, also the name prefix: synenia/<category>-<action>.
	 * @param array  $entry    source, risk, external (bool), targets (callable), label, description,
	 *                         after (callable that reworks the result),
	 *                         capability and post_field (Synenia's own ceiling: the plugin still
	 *                         applies its permission check when the original runs).
	 */
	public function __construct( string $category, array $entry ) {
		$this->source    = (string) $entry['source'];
		$this->category  = $category;
		$this->risk      = $entry['risk'] ?? Risk::READ;
		$this->external  = ! empty( $entry['external'] );
		$this->target_fn = $entry['targets'] ?? null;
		$this->after_fn  = $entry['after'] ?? null;
		if ( isset( $entry['capability'] ) ) {
			$this->capability = (string) $entry['capability'];
		}
		$this->post_field = $entry['post_field'] ?? null;
		$action          = substr( $this->source, strpos( $this->source, '/' ) + 1 );
		$this->name      = $category . '-' . $action;
		$this->label     = $entry['label'] ?? $action;
		$this->description = $entry['description'] ?? ( 'Runs ' . $this->source . ' through Synenia (levels, journal, log).' );
	}

	public function schema(): array {
		$original = $this->original();
		$schema   = $original ? $original->get_input_schema() : array();
		if ( ! empty( $schema ) ) {
			return $schema;
		}
		// Original missing (plugin not set up): accept anything, so the call reaches run() and
		// gets the clear synenia_bridge_missing error instead of an input validation error.
		return array(
			'type'                 => 'object',
			'additionalProperties' => true,
		);
	}

	/**
	 * The ability this one wraps, or null when its plugin did not register it. wp_has_ability()
	 * first: wp_get_ability() on a missing name is a _doing_it_wrong() notice with WP_DEBUG on.
	 *
	 * @return \WP_Ability|null
	 */
	private function original() {
		return function_exists( 'wp_has_ability' ) && wp_has_ability( $this->source ) ? wp_get_ability( $this->source ) : null;
	}

	public function declares_targets(): bool {
		return null !== $this->target_fn;
	}

	public function targets( Call $call ): array {
		return $this->target_fn ? (array) ( $this->target_fn )( $call->input ) : array();
	}

	public function run( Call $call ) {
		$original = $this->original();
		if ( ! $original ) {
			return new \WP_Error( 'synenia_bridge_missing', $this->source . ' is not available on this site (is the plugin set up?). Tell the user.' );
		}
		if ( $this->target_fn && Risk::WRITE === $this->risk && ! $this->targets( $call ) ) {
			return new \WP_Error( 'synenia_no_targets', 'Synenia could not tell what this change would touch, so it would not be undoable: nothing was changed. Pass the id instead of a URL, or check the input.' );
		}
		$input = $call->input;
		unset( $input['reason'] );
		// No arguments: an empty object when the original declares an input schema, else nothing.
		$schema = $original->get_input_schema();
		$data   = $original->execute( $input || ! empty( $schema ) ? $input : null );
		// Some plugins (Rank Math) return validation errors as array( 'error' => array( code, message ) ).
		if ( is_array( $data ) && isset( $data['error']['code'] ) && is_string( $data['error']['code'] ) ) {
			return new \WP_Error( $data['error']['code'], (string) ( $data['error']['message'] ?? $data['error']['code'] ) );
		}
		return $this->after_fn ? ( $this->after_fn )( $data, $call ) : $data;
	}
}
