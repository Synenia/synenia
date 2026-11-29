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

final class Edit_File extends Ability {

	public $name        = 'edit-file';
	public $label       = 'Edit file';
	public $description = 'Replaces old_string with new_string in a file (exact match, must be unique unless replace_all=true). Which files: the CSS files of the active child theme; more only where Synenia Pro allows it (otherwise the call fails with synenia_pro_feature: tell the user). The previous content is recorded in the change journal (undo with synenia/undo-change).';
	public $category    = 'files';
	public $risk        = Risk::WRITE;
	public $health      = 'php';
	public $frontend    = true;

	public function schema(): array {
		return Schema::object(
			array(
				'path'        => File_Writer::path_property(),
				'old_string'  => array( 'type' => 'string', 'description' => 'Exact text to replace, including whitespace.' ),
				'new_string'  => array( 'type' => 'string' ),
				'replace_all' => array( 'type' => 'boolean', 'default' => false ),
				'verify'      => File_Writer::verify_property(),
			),
			array( 'path', 'old_string', 'new_string' )
		);
	}

	public function plan( Call $call ) {
		return File_Writer::plan( 'edit', $call->input );
	}

	public function targets( Call $call ): array {
		return File_Writer::target( (string) ( $call->input['path'] ?? '' ), true );
	}

	/**
	 * The file and what it will hold after the replacement, as run() makes it (an edit that would
	 * fail leaves it as it is), for the Confirmation routine; null when it cannot be read.
	 */
	public function written_files( Call $call ): array {
		$out = array();
		foreach ( $this->targets( $call ) as $target ) {
			$content = \Synenia\Modules\Files\Files::read_text( $target->id );
			if ( ! is_string( $content ) ) {
				$out[ $target->id ] = null;
				continue;
			}
			$old   = (string) ( $call->input['old_string'] ?? '' );
			$count = '' === $old ? 0 : substr_count( $content, $old );
			$new   = (string) ( $call->input['new_string'] ?? '' );
			if ( 1 === $count ) {
				$content = str_replace( $old, $new, $content );
			} elseif ( $count > 1 && ! empty( $call->input['replace_all'] ) ) {
				$content = str_replace( $old, $new, $content );
			}
			$out[ $target->id ] = $content;
		}
		return $out;
	}

	public function verify( Call $call, Result $result ): ?\WP_Error {
		return File_Writer::verify_written( (array) $result->data );
	}

	/** The role of the user, then the rule of what the AI may write: refused before a confirmation is asked. */
	public function authorize( array $input ): ?\WP_Error {
		return parent::authorize( $input ) ?? File_Writer::refusal_for( (string) ( $input['path'] ?? '' ), 'edit' );
	}

	public function run( Call $call ) {
		$out = File_Writer::edit( $call->input );
		foreach ( File_Writer::covered( $out ) as $warning ) {
			$call->warnings[] = $warning;
		}
		if ( is_array( $out ) && isset( $out['opcache_warning'] ) ) {
			$call->context['health_unverifiable'] = $out['opcache_warning'];
		}
		return $out;
	}
}
