<?php
/**
 * Module with fixed metadata and a list of ability classes.
 */

namespace Synenia\Modules;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

abstract class Base_Module implements Module, Guided {

	/** @var string */
	protected $id = '';

	/** @var string */
	protected $label = '';

	/** @var string */
	protected $description = '';

	/** @var string[] Ability class names. */
	protected $abilities = array();

	public function id(): string {
		return $this->id;
	}

	public function label(): string {
		return $this->label;
	}

	public function description(): string {
		return $this->description;
	}

	public function is_available(): bool {
		return true;
	}

	public function abilities(): array {
		return array_map( static fn( $class ) => new $class(), $this->abilities );
	}

	public function target_types(): array {
		return array();
	}

	public function boot(): void {
	}

	public function kind(): string {
		return 'core';
	}

	public function locked(): bool {
		return false;
	}

	/** Short markdown guide for the agent (rules and pitfalls of this module), or ''. Optional. */
	public function guide(): string {
		return '';
	}

	/**
	 * Settings of this module's plugin that code could repeat: rows of module, setting, on, how,
	 * touches (signatures, see Knowledge\Covered). Optional.
	 */
	public function covering(): array {
		return array();
	}

	/** Rules this module adds to the agent instructions: id => one-line text. Optional. */
	public function instructions(): array {
		return array();
	}
}
