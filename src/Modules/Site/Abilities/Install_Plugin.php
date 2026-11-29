<?php

namespace Synenia\Modules\Site\Abilities;

use Synenia\Kernel\Ability;
use Synenia\Journal\Target;
use Synenia\Kernel\Call;
use Synenia\Kernel\Risk;
use Synenia\Kernel\Schema;
use Synenia\Modules\Site\Site;
use Synenia\Modules\Site\Maintenance;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

final class Install_Plugin extends Ability {

	public $name        = 'install-plugin';
	public $label       = 'Install plugin';
	public $description = 'Installs a plugin from WordPress.org by its slug and leaves it inactive (activate it with synenia/activate-plugin). Undo removes the folder. Paid plugins and zip files are installed by the user from wp-admin. Requires confirm=true.';
	public $category    = 'site';
	public $risk        = Risk::DESTRUCTIVE;

	public function schema(): array {
		return Schema::object(
			array( 'slug' => array( 'type' => 'string', 'description' => 'WordPress.org slug, e.g. "wp-mail-smtp".' ) ),
			array( 'slug' )
		);
	}

	/** The folder the plugin will be installed into: it does not exist yet, so undo removes it. */
	public function targets( Call $call ): array {
		$slug = strtolower( trim( (string) ( $call->input['slug'] ?? '' ) ) );
		return Maintenance::slug_ok( $slug ) ? array( Target::folder( Maintenance::install_folder( $slug ) ) ) : array();
	}

	public function plan( Call $call ) {
		$slug  = strtolower( trim( (string) ( $call->input['slug'] ?? '' ) ) );
		$block = Maintenance::install_blocker( $slug );
		return array( 'would_install' => $slug, 'from' => 'WordPress.org', 'active_after' => false ) + ( $block ? array( 'would_fail' => $block->get_error_message() ) : array() );
	}

	public function run( Call $call ) {
		return Maintenance::install_plugin( $call->input );
	}
}
