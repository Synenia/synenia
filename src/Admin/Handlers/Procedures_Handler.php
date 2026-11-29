<?php
/**
 * Procedures page: the switch of a procedure. The forms of the procedures written for this site
 * and of the steps of the site are Synenia Pro's.
 */

namespace Synenia\Admin\Handlers;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

final class Procedures_Handler implements Handler {

	public static function actions(): array {
		return array(
			'toggle_procedure' => 'handle_toggle_procedure',
		);
	}

	public static function messages(): array {
		return array();
	}

	public static function handle_toggle_procedure( array $post ): string {
		$name = sanitize_key( (string) ( $post['procedure'] ?? '' ) );
		return \Synenia\Knowledge\Procedures::toggle( $name, ! empty( $post['on'] ) ) ? 'saved' : 'forbidden';
	}
}
