<?php

namespace Synenia\Modules\Site\Abilities;

use Synenia\Kernel\Ability;
use Synenia\Kernel\Call;
use Synenia\Kernel\Risk;
use Synenia\Kernel\Schema;
use Synenia\Modules\Site\Data_Updates;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

final class Plugin_Data_Update extends Ability {

	public $name        = 'plugin-data-update';
	public $label       = 'Plugin data update';
	public $description = 'Runs the database update that Elementor, Elementor Pro and WooCommerce need after their files are updated, when it did not start by itself (nobody opened wp-admin, or the site cannot call itself). Call it after synenia/update-plugin of one of them, in a call of its own: with dry_run true it only lists what is pending. It uses the updater of the plugin itself and may need more than one call: read still_pending. It changes the database and cannot be undone: the hosting backup is the way back. Requires confirm=true.';
	public $category    = 'site';
	public $risk        = Risk::IRREVERSIBLE;
	public $health      = 'always';
	public $frontend    = true;

	public function schema(): array {
		return Schema::object( array() );
	}

	public function plan( Call $call ) {
		$pending = Data_Updates::pending();
		return $pending ? array( 'would_run' => $pending ) : array( 'pending' => array(), 'note' => 'No database update is pending for Elementor, Elementor Pro or WooCommerce.' );
	}

	public function run( Call $call ) {
		if ( ! Data_Updates::pending() ) {
			return array(
				'ran'           => array(),
				'still_pending' => array(),
				'note'          => 'No database update was pending.',
			);
		}
		$out = Data_Updates::run();
		if ( $out['still_pending'] ) {
			$call->warnings[] = 'A database update is still pending: call synenia/plugin-data-update again in a minute. If it stays pending, ask the user to open wp-admin and use the notice of the plugin.';
		}
		return $out;
	}
}
