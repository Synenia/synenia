<?php

namespace Synenia\Modules\Site\Abilities;

use Synenia\Kernel\Ability;
use Synenia\Journal\Target;
use Synenia\Kernel\Call;
use Synenia\Kernel\Result;
use Synenia\Kernel\Risk;
use Synenia\Kernel\Schema;
use Synenia\Modules\Site\Site;
use Synenia\Modules\Site\Updates;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

final class Update_Core extends Ability {

	public $name        = 'update-core';
	public $label       = 'Update WordPress';
	public $description = 'Updates WordPress core. By default only within the current series (7.1.4 to 7.1.5); pass major=true for a new series. This cannot be undone from Synenia: make sure the host has a backup. Requires confirm=true.';
	public $category    = 'site';
	public $risk        = Risk::IRREVERSIBLE;
	public $health      = 'always';
	public $frontend    = true;

	public function schema(): array {
		return Schema::object(
			array(
				'major' => array(
					'type'        => 'boolean',
					'default'     => false,
					'description' => 'Allow an update to a new series (7.1 to 7.2). Only after the user agreed.',
				),
			)
		);
	}

	public function plan( Call $call ) {
		$current = (string) get_bloginfo( 'version' );
		$target  = Updates::core_target( get_site_transient( 'update_core' ), $current, ! empty( $call->input['major'] ) );
		$block   = Updates::server_blocker( Updates::env() );
		$plan    = array(
			'from'       => $current,
			'to'         => is_wp_error( $target ) ? null : $target['version'],
			'time_limit' => (int) ini_get( 'max_execution_time' ),
			'note'       => 'A core update cannot be undone from Synenia.',
		);
		if ( is_wp_error( $target ) ) {
			$plan['would_fail'] = $target->get_error_message();
		} elseif ( $block ) {
			$plan['would_fail'] = $block->get_error_message();
		}
		return $plan;
	}

	public function run( Call $call ) {
		return Updates::update_core( $call->input );
	}
}
