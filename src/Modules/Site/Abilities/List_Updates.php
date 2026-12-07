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

final class List_Updates extends Ability {

	public $name        = 'list-updates';
	public $label       = 'List updates';
	public $description = 'Updates available for WordPress core, plugins and themes, as WordPress last checked them (checked_at). For each plugin: current and available version, whether WordPress has the package (false usually means a missing or expired licence), whether the PHP version is enough, and update_after: the plugins in the list it needs, to update first. Pass refresh=true to ask WordPress.org again first.';
	public $category    = 'site';

	public function schema(): array {
		return Schema::object(
			array(
				'refresh' => array( 'type' => 'boolean', 'default' => false ),
			)
		);
	}

	public function run( Call $call ) {
		$list    = Updates::list( ! empty( $call->input['refresh'] ) );
		$pending = \Synenia\Modules\Site\Data_Updates::pending();
		if ( $pending ) {
			$list['data_updates_pending'] = $pending;
			$call->warnings[]             = 'A plugin has new files and an old database (see data_updates_pending): run synenia/plugin-data-update before anything else.';
		}
		return $list;
	}
}
