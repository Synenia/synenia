<?php
/**
 * The actions of one area of the back end: which forms it answers and the notices they show.
 * A new page brings its own handler and adds it to Actions::HANDLERS.
 */

namespace Synenia\Admin\Handlers;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

interface Handler {

	/** @return array<string, string> Action name (the synenia_action field of a form) => method. */
	public static function actions(): array;

	/** @return array<string, array{0: string, 1: bool}> Notice code => text and whether it is an error. */
	public static function messages(): array;
}
