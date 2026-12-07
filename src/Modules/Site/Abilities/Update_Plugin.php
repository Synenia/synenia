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

final class Update_Plugin extends Ability {

	public $name        = 'update-plugin';
	public $label       = 'Update plugin';
	public $description = 'Updates an installed plugin to the available version. A new version that needs another plugin missing, off or too old (Requires Plugins, WC requires at least, Elementor requires at least) is refused before it replaces the old one: update that plugin first. Synenia keeps a copy of the current folder, checks the site before and after, and puts the old version back if the site breaks. Undo restores the files only: database changes made by the new version stay. Elementor, Elementor Pro and WooCommerce update their database after their files: the result says so in data_update, and synenia/plugin-data-update runs it. Requires confirm=true.';
	public $category    = 'site';
	public $risk        = Risk::DESTRUCTIVE;
	public $health      = 'always';
	public $frontend    = true;

	public function schema(): array {
		return Schema::object(
			array(
				'plugin'          => Site::plugin_property(),
				'allow_no_backup' => array(
					'type'        => 'boolean',
					'default'     => false,
					'description' => 'Update even when Synenia cannot keep a copy of the folder (too large): there is then no way back.',
				),
			),
			array( 'plugin' )
		);
	}

	/** The plugin folder (or its single file) and the list of active plugins. */
	public function targets( Call $call ): array {
		$file = Site::find_plugin( (string) ( $call->input['plugin'] ?? '' ) );
		if ( is_wp_error( $file ) ) {
			return array();
		}
		$folder = Updates::plugin_folder( $file );
		return array(
			null === $folder ? Target::file( WP_PLUGIN_DIR . '/' . $file ) : Target::folder( $folder ),
			Target::option( 'active_plugins' ),
		);
	}

	public function plan( Call $call ) {
		return Updates::plan( 'plugin', (string) ( $call->input['plugin'] ?? '' ), ! empty( $call->input['allow_no_backup'] ) );
	}

	public function verify( Call $call, Result $result ): ?\WP_Error {
		$data = (array) $result->data;
		$now  = Updates::installed_version( 'plugin', (string) ( $data['plugin'] ?? '' ) );
		if ( $now !== (string) ( $data['to'] ?? '' ) ) {
			return new \WP_Error( 'synenia_verify_failed', 'After the update the plugin is at version ' . ( '' === $now ? '(unreadable)' : $now ) . ', not ' . ( $data['to'] ?? '?' ) . '.' );
		}
		return null;
	}

	public function run( Call $call ) {
		$out = Updates::update_plugin( $call->input );
		if ( is_array( $out ) && isset( $out['data_update'] ) ) {
			$call->warnings[] = $out['data_update'];
		}
		return $out;
	}
}
