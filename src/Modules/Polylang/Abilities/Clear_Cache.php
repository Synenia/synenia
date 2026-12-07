<?php

namespace Synenia\Modules\Polylang\Abilities;

use Synenia\Kernel\Ability;
use Synenia\Kernel\Call;
use Synenia\Kernel\Risk;
use Synenia\Kernel\Schema;
use Synenia\Modules\Polylang\Polylang;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

final class Clear_Cache extends Ability {

	public $name        = 'polylang-clear-cache';
	public $label       = 'Polylang: clear the cache of the languages';
	public $description = 'Empties the cache of the languages of Polylang (the transient pll_languages_list and its copy in memory), which keeps the home address of each language: after a move from a stage it can keep the old address in the canonical and in the links. Polylang rebuilds it on the next visit. Nothing to undo.';
	public $category    = 'polylang';
	public $risk        = Risk::WRITE;
	public $frontend    = true;

	public function schema(): array {
		return Schema::object( array() );
	}

	public function run( Call $call ) {
		return array(
			'cleared' => Polylang::clear_cache(),
			'next'    => 'Check the canonical of the home with synenia/render-page.',
		);
	}
}
