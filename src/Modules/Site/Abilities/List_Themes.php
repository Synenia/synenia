<?php

namespace Synenia\Modules\Site\Abilities;

use Synenia\Kernel\Ability;
use Synenia\Kernel\Call;
use Synenia\Kernel\Risk;
use Synenia\Kernel\Schema;
use Synenia\Modules\Site\Themes;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

final class List_Themes extends Ability {

	public $name        = 'list-themes';
	public $label       = 'List themes';
	public $description = 'Lists installed themes: folder name (stylesheet), name, version, whether it is active or the parent of the active theme, whether it is a block theme, the parent a child theme needs, and the problems WordPress reports (a missing parent, a missing style.css).';
	public $category    = 'site';
	public $risk        = Risk::READ;

	public function schema(): array {
		return Schema::object( array() );
	}

	public function run( Call $call ) {
		return array( 'themes' => Themes::all() );
	}
}
