<?php

namespace Synenia\Modules\Wp_Super_Cache\Abilities;

use Synenia\Kernel\Ability;
use Synenia\Kernel\Call;
use Synenia\Kernel\Risk;
use Synenia\Kernel\Schema;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

final class Preload extends Ability {

	public $name        = 'wpsc-preload';
	public $label       = 'WP Super Cache: preload';
	public $description = 'Starts or stops the preload of WP Super Cache (it builds the cache of the pages in the background, with WP-Cron). To only see whether it is running, read synenia/wpsc-get-settings (preload.running), which needs no writing; action status is kept for older calls. Preload must be on in the settings (wp_cache_preload_on). Nothing to undo: it only fills or stops filling the cache.';
	public $category    = 'wp-super-cache';
	public $risk        = Risk::WRITE;

	public function schema(): array {
		return Schema::object(
			array(
				'action' => array(
					'type' => 'string',
					'enum' => array( 'start', 'stop', 'status' ),
				),
			),
			array( 'action' )
		);
	}

	public function run( Call $call ) {
		if ( ! function_exists( 'wpsc_enable_preload' ) || ! function_exists( 'wpsc_cancel_preload' ) || ! function_exists( 'wpsc_is_preload_active' ) ) {
			return new \WP_Error( 'synenia_not_available', 'This version of WP Super Cache has no preload functions: the user starts it in Settings › WP Super Cache › Preload.' );
		}
		$action = (string) $call->input['action'];
		if ( 'start' === $action ) {
			global $wp_cache_preload_on;
			if ( empty( $wp_cache_preload_on ) ) {
				return new \WP_Error( 'synenia_bad_input', 'Preload is off in the settings: turn on wp_cache_preload_on with synenia/wpsc-set-setting first.' );
			}
			wpsc_enable_preload();
		} elseif ( 'stop' === $action ) {
			wpsc_cancel_preload();
		}
		return array(
			'action'  => $action,
			'running' => (bool) wpsc_is_preload_active(),
			'note'    => 'start' === $action ? 'The preload starts with WP-Cron within a minute and goes on in the background.' : '',
		);
	}
}
