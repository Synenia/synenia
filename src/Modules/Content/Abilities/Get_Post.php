<?php

namespace Synenia\Modules\Content\Abilities;

use Synenia\Kernel\Ability;
use Synenia\Kernel\Call;
use Synenia\Kernel\Risk;
use Synenia\Kernel\Schema;
use Synenia\Modules\Content\Content;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

final class Get_Post extends Ability {

	public $name        = 'get-post';
	public $label       = 'Get post';
	public $description = 'Reads one post of any type: fields, raw content, terms and meta (secrets redacted). A meta value over 20000 bytes (builder data such as _elementor_data) shows its start and is listed in meta_truncated with its size: read it whole with meta_key, in pieces of 100000 bytes from offset 0, following next_offset until it is null, and put the pieces together.';
	public $category    = 'content';
	public $risk        = Risk::READ;
	public $capability  = 'edit_posts';
	public $post_field  = 'id';

	public function schema(): array {
		return Schema::object(
			array(
				'id'           => array( 'type' => 'integer', 'minimum' => 1 ),
				'include_meta' => array( 'type' => 'boolean', 'default' => true ),
				'meta_key'     => array( 'type' => 'string', 'description' => 'Read only this meta, whole or in pieces (see offset). A meta stored with more values comes back as values, every one of them.' ),
				'offset'       => array( 'type' => 'integer', 'minimum' => 0, 'default' => 0, 'description' => 'With meta_key: the byte where the piece starts (next_offset of the previous piece).' ),
			),
			array( 'id' )
		);
	}

	public function run( Call $call ) {
		return Content::get_post( $call->input );
	}
}
