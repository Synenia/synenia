<?php

namespace Synenia\Modules\Site;

use Synenia\Modules\Base_Module;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

final class Module extends Base_Module {

	protected $id          = 'site';
	protected $label       = 'Synenia · Site';
	protected $description = 'Plugins, updates, caches, transients and rewrite rules without WP-CLI.';
	protected $abilities   = array(
		Abilities\List_Plugins::class,
		Abilities\Activate_Plugin::class,
		Abilities\Deactivate_Plugin::class,
		Abilities\List_Updates::class,
		Abilities\Update_Plugin::class,
		Abilities\Plugin_Data_Update::class,
		Abilities\Update_Theme::class,
		Abilities\Update_Core::class,
		Abilities\Update_Translations::class,
		Abilities\Set_Auto_Updates::class,
		Abilities\Install_Plugin::class,
		Abilities\Delete_Plugin::class,
		Abilities\Delete_Theme::class,
		Abilities\List_Themes::class,
		Abilities\Activate_Theme::class,
		Abilities\Flush_Cache::class,
		Abilities\Delete_Transients::class,
		Abilities\Flush_Rewrite_Rules::class,
	);

	/** @return \Synenia\Journal\Target_Type[] */
	public function target_types(): array {
		return array( new Theme_Target() );
	}

	public function boot(): void {
		add_action( 'elementor/core/files/clear_cache', array( Site::class, 'after_elementor_css' ), 99 );
	}

	public function instructions(): array {
		return array(
			'updates' => 'Updates: call synenia/list-updates first, update one item at a time, and check the site after each one (synenia/render-page). Undo restores files, never the database. After Elementor, Elementor Pro or WooCommerce call synenia/plugin-data-update: their database update does not start by itself from here.',
		);
	}
}
