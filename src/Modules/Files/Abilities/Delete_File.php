<?php

namespace Synenia\Modules\Files\Abilities;

use Synenia\Kernel\Ability;
use Synenia\Kernel\Call;
use Synenia\Kernel\Risk;
use Synenia\Kernel\Schema;
use Synenia\Modules\Files\File_Writer;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

final class Delete_File extends Ability {

	public $name        = 'delete-file';
	public $label       = 'Delete file';
	public $description = 'Deletes a file the AI may write on this site (the CSS files of the active child theme; more where Synenia Pro allows it). Its content is recorded in the change journal, so synenia/undo-change can bring it back. Folders are not deleted. Requires confirm=true.';
	public $category    = 'files';
	public $risk        = Risk::DESTRUCTIVE;
	public $health      = 'php';
	public $frontend    = true;

	public function schema(): array {
		return Schema::object(
			array(
				'path'    => File_Writer::path_property(),
			),
			array( 'path' )
		);
	}

	public function plan( Call $call ) {
		return File_Writer::plan( 'delete', $call->input );
	}

	public function targets( Call $call ): array {
		return File_Writer::target( (string) ( $call->input['path'] ?? '' ), true );
	}

	/** The role of the user, then the rule of what the AI may write: refused before a confirmation is asked. */
	public function authorize( array $input ): ?\WP_Error {
		return parent::authorize( $input ) ?? File_Writer::refusal_for( (string) ( $input['path'] ?? '' ), 'delete' );
	}

	public function run( Call $call ) {
		return File_Writer::delete( $call->input );
	}
}
