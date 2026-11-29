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

final class Delete_Theme extends Ability {

	public $name        = 'delete-theme';
	public $label       = 'Delete theme';
	public $description = 'Removes the files of a theme that is not in use and is not the parent of the theme in use. Synenia keeps a copy of the folder, so undo brings it back. Requires confirm=true.';
	public $category    = 'site';
	public $risk        = Risk::DESTRUCTIVE;
	public $health      = 'always';

	public function schema(): array {
		return Schema::object( array( 'theme' => array( 'type' => 'string', 'description' => 'Theme folder (stylesheet).' ) ), array( 'theme' ) );
	}

	public function targets( Call $call ): array {
		$stylesheet = (string) ( $call->input['theme'] ?? '' );
		return '' !== $stylesheet && wp_get_theme( $stylesheet )->exists() ? array( Target::folder( Updates::theme_folder( $stylesheet ) ) ) : array();
	}

	public function run( Call $call ) {
		$result = Maintenance::delete_theme( $call->input );
		if ( ! is_wp_error( $result ) && ! Maintenance::has_fallback_theme( array_keys( wp_get_themes() ), get_stylesheet(), get_template() ) ) {
			$call->warnings[] = 'No theme is left besides the one in use: when the active theme breaks, WordPress falls back to a default theme (Twenty Twenty-…) if one is installed. Tell the user; synenia/undo-change brings this one back.';
		}
		return $result;
	}
}
