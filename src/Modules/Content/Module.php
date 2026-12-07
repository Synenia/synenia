<?php

namespace Synenia\Modules\Content;

use Synenia\Modules\Base_Module;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

final class Module extends Base_Module {

	protected $id          = 'content';
	protected $label       = 'Synenia · Content';
	protected $description = 'Read posts, pages, custom post types, terms, users and menus, render a page of the site, and make a preview link of a draft that opens without login.';
	protected $abilities   = array(
		Abilities\List_Post_Types::class,
		Abilities\List_Posts::class,
		Abilities\Get_Post::class,
		Abilities\Render_Page::class,
		Abilities\Preview_Link::class,
		Abilities\List_Terms::class,
		Abilities\List_Users::class,
		Abilities\List_Menus::class,
	);

	public function boot(): void {
		\Synenia\Modules\Content\Preview::init();
	}
}
