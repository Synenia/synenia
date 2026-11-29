<?php

namespace Synenia\Modules\Files;

use Synenia\Modules\Base_Module;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

final class Module extends Base_Module {

	protected $id          = 'files';
	protected $label       = 'Synenia · Files';
	protected $description = 'Read, search and edit files under the WordPress root, with every change recorded in the change journal.';
	protected $abilities   = array(
		Abilities\Read_File::class,
		Abilities\List_Directory::class,
		Abilities\Search_Files::class,
		Abilities\Write_File::class,
		Abilities\Edit_File::class,
		Abilities\Delete_File::class,
	);
}
