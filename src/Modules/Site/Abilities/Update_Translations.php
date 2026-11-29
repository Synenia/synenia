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

final class Update_Translations extends Ability {

	public $name        = 'update-translations';
	public $label       = 'Update translations';
	public $description = 'Updates the translation files of WordPress, plugins and themes that have a newer version. Translations are not in the journal: there is nothing to undo, and they do not change how the site works.';
	public $category    = 'site';
	public $risk        = Risk::WRITE;

	public function schema(): array {
		return Schema::object( array() );
	}

	public function run( Call $call ) {
		return Maintenance::update_translations();
	}
}
