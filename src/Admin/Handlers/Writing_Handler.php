<?php
/**
 * The writing switch of the bar at the top.
 */

namespace Synenia\Admin\Handlers;

use Synenia\Policy\Mode;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

final class Writing_Handler implements Handler {

	public static function actions(): array {
		return array(
			'writing_on' => 'handle_writing_on',
			'stop' => 'handle_stop',
		);
	}

	public static function messages(): array {
		return array(
			'started' => array( __( 'Writing is on.', 'synenia' ), false ),
			'stopped' => array( __( 'Writing is off.', 'synenia' ), false ),
		);
	}

	public static function handle_writing_on( array $post ): string {
		Mode::set_writing( true );
		return 'started';
	}

	public static function handle_stop( array $post ): string {
		Mode::stop();
		return 'stopped';
	}
}
