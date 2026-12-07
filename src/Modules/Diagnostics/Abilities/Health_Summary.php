<?php

namespace Synenia\Modules\Diagnostics\Abilities;

use Synenia\Kernel\Ability;
use Synenia\Kernel\Call;
use Synenia\Kernel\Risk;
use Synenia\Kernel\Schema;
use Synenia\Modules\Diagnostics\Diagnostics;
use Synenia\Modules\Diagnostics\Health;
use Synenia\Modules\Diagnostics\Mail;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

final class Health_Summary extends Ability {

	public $name        = 'health-summary';
	public $label       = 'Site health summary';
	public $description = 'The state of the site in one call, for a health check: pending updates, PHP errors of the last 24 hours, scheduled events overdue, emails that failed, caches, the writing switch, and what a move from a stage or an old domain left (canonical of the home elsewhere, the old address in options and post meta, a PHP log shared with another installation, global styles of old themes). "attention" lists what deserves a look and names the ability with the details. It reads only; security and SEO are in the health-check procedure (synenia/get-procedure).';
	public $category    = 'diagnostics';
	public $risk        = Risk::READ;

	public function schema(): array {
		return Schema::object(
			array(
				'refresh' => array(
					'type'        => 'boolean',
					'default'     => false,
					'description' => 'Ask WordPress.org again for updates before answering (slower).',
				),
			)
		);
	}

	public function run( Call $call ) {
		$updates = Health::updates( \Synenia\Modules\Site\Updates::list( ! empty( $call->input['refresh'] ) ) );
		$log     = Diagnostics::debug_log( array( 'lines' => 2000 ) );
		$errors  = Health::errors( (array) ( $log['lines'] ?? array() ), time() );
		$cron    = Health::cron( Diagnostics::cron() );
		$email   = Health::email( (array) ( Mail::log( array( 'limit' => 200 ) )['emails'] ?? array() ) );
		$logging = ! empty( $log['logging'] );
		$display = in_array( strtolower( (string) ini_get( 'display_errors' ) ), array( '1', 'on', 'true', 'stdout' ), true );
		$left    = \Synenia\Modules\Diagnostics\Leftovers::find( (array) ( $log['lines'] ?? array() ) );
		return array(
			'attention' => array_merge( Health::attention( compact( 'updates', 'errors', 'cron', 'email', 'logging', 'display' ) ), \Synenia\Modules\Diagnostics\Leftovers::lines( $left ) ),
			'leftovers' => $left,
			'updates'   => $updates,
			'errors'    => $errors + array(
				'log'     => $log['file'] ?? null,
				'logging' => $logging,
				'shown_to_visitors' => $display,
			),
			'cron'      => $cron,
			'email'     => $email,
			'cache'     => \Synenia\Modules\Core\Context::cache(),
			'writing'   => \Synenia\Policy\Mode::writing() ? 'on' : 'off',
			'checked'   => gmdate( 'c' ),
		);
	}
}
