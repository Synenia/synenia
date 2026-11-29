<?php

namespace Synenia\Modules\Journal\Abilities;

use Synenia\Journal\Target;
use Synenia\Kernel\Ability;
use Synenia\Kernel\Call;
use Synenia\Kernel\Risk;
use Synenia\Kernel\Schema;
use Synenia\Plugin;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

final class Undo_Change extends Ability {

	public $name        = 'undo-change';
	public $label       = 'Undo change';
	public $description = 'Puts a target back as it was before a recorded change. Refused if the target changed again since, or, for a theme switch, if settings were set on the new theme after it (logo, menu locations…): the error names them; force=true undoes anyway, wiping them, and the result lists them under lost. Undoing a theme switch also puts the widgets back as they were before it: widgets placed after the switch go. The undo is itself recorded, so it can be undone too.';
	public $category    = 'journal';
	public $risk        = Risk::WRITE;
	public $health      = 'php';
	public $frontend    = true;

	public function schema(): array {
		return Schema::object(
			array(
				'change_id' => array( 'type' => 'integer', 'minimum' => 1, 'description' => 'Id from the "change" key of a result or from synenia/list-changes.' ),
				'force'     => array( 'type' => 'boolean', 'default' => false ),
			),
			array( 'change_id' )
		);
	}

	public function targets( Call $call ): array {
		$row = Plugin::journal()->store()->get( (int) ( $call->input['change_id'] ?? 0 ) );
		return $row ? array( new Target( $row['target_type'], $row['target_id'] ) ) : array();
	}

	/** A file change: the file and the content the undo puts back ('' when it removes it), for the Confirmation routine. */
	public function written_files( Call $call ): array {
		$row = Plugin::journal()->store()->get( (int) ( $call->input['change_id'] ?? 0 ) );
		if ( ! $row || 'file' !== $row['target_type'] ) {
			return array();
		}
		return array( (string) $row['target_id'] => \Synenia\Journal\Targets\File_Target::saved_content( \Synenia\Journal\Journal::decode( $row['before_state'] ?? null ) ) );
	}

	public function run( Call $call ) {
		$id     = (int) $call->input['change_id'];
		$result = Plugin::journal()->undo( $id, ! empty( $call->input['force'] ), false );
		if ( ! is_wp_error( $result ) ) {
			// Read by the Copy routine: links the recorded undo to the change, and lets an
			// automatic restore mark the change active again.
			$call->context['undo_of'] = $id;
		}
		return $result;
	}
}
