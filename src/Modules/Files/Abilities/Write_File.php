<?php

namespace Synenia\Modules\Files\Abilities;

use Synenia\Kernel\Ability;
use Synenia\Kernel\Call;
use Synenia\Kernel\Result;
use Synenia\Kernel\Risk;
use Synenia\Kernel\Schema;
use Synenia\Modules\Files\File_Writer;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

final class Write_File extends Ability {

	public $name        = 'write-file';
	public $label       = 'Write file';
	public $description = 'Creates or overwrites a text file. Which files: the CSS files of the active child theme; more only where Synenia Pro allows it (otherwise the call fails with synenia_pro_feature: tell the user). The previous content is recorded in the change journal (undo with synenia/undo-change). Not allowed: WordPress core, PHP in uploads, overwriting wp-config.php.';
	public $category    = 'files';
	public $risk        = Risk::WRITE;
	public $health      = 'php';
	public $frontend    = true;

	public function schema(): array {
		return Schema::object(
			array(
				'path'    => File_Writer::path_property(),
				'content' => array( 'type' => 'string', 'description' => 'Full file content (UTF-8 text).' ),
				'verify'  => File_Writer::verify_property(),
			),
			array( 'path', 'content' )
		);
	}

	public function plan( Call $call ) {
		return File_Writer::plan( 'write', $call->input );
	}

	public function targets( Call $call ): array {
		return File_Writer::target( (string) ( $call->input['path'] ?? '' ), false );
	}

	/** The file and the content it will hold, for the Confirmation routine. */
	public function written_files( Call $call ): array {
		$out = array();
		foreach ( $this->targets( $call ) as $target ) {
			$out[ $target->id ] = is_string( $call->input['content'] ?? null ) ? $call->input['content'] : null;
		}
		return $out;
	}

	public function verify( Call $call, Result $result ): ?\WP_Error {
		return File_Writer::verify_written( (array) $result->data );
	}

	/** The role of the user, then the rule of what the AI may write: refused before a confirmation is asked. */
	public function authorize( array $input ): ?\WP_Error {
		return parent::authorize( $input ) ?? File_Writer::refusal_for( (string) ( $input['path'] ?? '' ), 'write' );
	}

	public function run( Call $call ) {
		$out = File_Writer::write( $call->input );
		foreach ( File_Writer::covered( $out ) as $warning ) {
			$call->warnings[] = $warning;
		}
		if ( is_array( $out ) && isset( $out['opcache_warning'] ) ) {
			$call->context['health_unverifiable'] = $out['opcache_warning'];
		}
		return $out;
	}
}
