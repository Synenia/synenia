<?php

namespace Synenia\Modules\Site\Abilities;

use Synenia\Kernel\Ability;
use Synenia\Journal\Target;
use Synenia\Kernel\Call;
use Synenia\Kernel\Risk;
use Synenia\Kernel\Schema;
use Synenia\Modules\Site\Site;
use Synenia\Modules\Site\Updates;
use Synenia\Modules\Site\Maintenance;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

final class Delete_Plugin extends Ability {

	public $name        = 'delete-plugin';
	public $label       = 'Delete plugin';
	public $description = 'Removes the files of an inactive plugin. Synenia keeps a copy of the folder, so undo brings it back. The data the plugin left in the database is not touched. An active plugin must be deactivated first. Requires confirm=true.';
	public $category    = 'site';
	public $risk        = Risk::DESTRUCTIVE;
	public $health      = 'always';

	public function schema(): array {
		return Schema::object( array( 'plugin' => Site::plugin_property() ), array( 'plugin' ) );
	}

	public function targets( Call $call ): array {
		$file = Site::find_plugin( (string) ( $call->input['plugin'] ?? '' ) );
		if ( is_wp_error( $file ) ) {
			return array();
		}
		$folder = Updates::plugin_folder( $file );
		return array( null === $folder ? Target::file( WP_PLUGIN_DIR . '/' . $file ) : Target::folder( $folder ) );
	}

	public function run( Call $call ) {
		return Maintenance::delete_plugin( $call->input );
	}
}
