<?php

namespace Synenia\Modules\Site\Abilities;

use Synenia\Kernel\Ability;
use Synenia\Kernel\Call;
use Synenia\Kernel\Risk;
use Synenia\Kernel\Schema;
use Synenia\Modules\Site\Themes;
use Synenia\Modules\Site\Theme_Target;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

final class Activate_Theme extends Ability {

	public $name        = 'activate-theme';
	public $label       = 'Activate theme';
	public $description = 'Switches the site to another installed theme (folder name from synenia/list-themes). To leave a theme, activate another one: WordPress always has one theme in use. Refuses a theme that is not installed, that WordPress reports as broken, or a child theme whose parent is missing. Synenia keeps a copy of the theme settings, widgets and menu locations of both themes; if the site stops working after the switch, the previous theme is put back. Requires confirm=true.';
	public $category    = 'site';
	public $risk        = Risk::DESTRUCTIVE;
	public $health      = 'php';
	public $frontend    = true;

	public function schema(): array {
		return Schema::object(
			array( 'theme' => array( 'type' => 'string', 'description' => 'Theme folder (stylesheet), e.g. "twentytwentyfive".' ) ),
			array( 'theme' )
		);
	}

	/** The theme in use, the widgets and the settings of both themes, as one target: undone together. */
	public function targets( Call $call ): array {
		$next = (string) ( $call->input['theme'] ?? '' );
		if ( null !== Themes::refusal( Themes::state( $next ) ) ) {
			return array();
		}
		return array( Theme_Target::of( (string) get_stylesheet(), $next ) );
	}

	public function plan( Call $call ) {
		return Themes::plan( $call->input );
	}

	public function run( Call $call ) {
		return Themes::activate( $call->input );
	}
}
