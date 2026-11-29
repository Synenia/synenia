<?php
/**
 * A Synenia module: a group of abilities with its own category.
 */

namespace Synenia\Modules;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

interface Module {

	/** Module id, also the category suffix: 'files' → synenia-files. */
	public function id(): string;

	public function label(): string;

	public function description(): string;

	/** Whether the module applies to this site (e.g. Astra active). */
	public function is_available(): bool;

	/** @return \Synenia\Kernel\Ability[] */
	public function abilities(): array;

	/** @return array Journal target types provided by the module. */
	public function target_types(): array;

	public function boot(): void;

	/** 'core' (Synenia itself) or 'integration' (works on another plugin). */
	public function kind(): string;

	/** Locked modules cannot be switched off (context, sessions, journal). */
	public function locked(): bool;
}
