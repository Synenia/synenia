<?php

namespace Synenia\Modules\Journal;

use Synenia\Journal\Targets\File_Target;
use Synenia\Journal\Targets\Folder_Target;
use Synenia\Journal\Targets\Option_Target;
use Synenia\Journal\Targets\Post_Meta_Target;
use Synenia\Journal\Targets\Post_Target;
use Synenia\Modules\Base_Module;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

final class Module extends Base_Module {

	protected $id          = 'journal';
	protected $label       = 'Synenia · Changes';
	protected $description = 'The change journal: what Synenia changed on the site, and how to undo it.';
	protected $abilities   = array(
		Abilities\List_Changes::class,
		Abilities\Undo_Change::class,
	);

	public function target_types(): array {
		return array( new File_Target(), new Folder_Target(), new Option_Target(), new Post_Target(), new Post_Meta_Target(), new \Synenia\Journal\Targets\Post_Terms_Target() );
	}

	public function locked(): bool {
		return true;
	}
}
