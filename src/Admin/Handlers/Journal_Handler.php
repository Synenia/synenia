<?php
/**
 * MCP Activity: undo, redo and the download of a file as it was.
 */

namespace Synenia\Admin\Handlers;

use Synenia\Admin\Pages;
use Synenia\Policy\Mode;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

final class Journal_Handler implements Handler {

	public static function actions(): array {
		return array(
			'undo' => 'handle_undo',
			'redo' => 'handle_redo',
			'download_before' => 'handle_download_before',
		);
	}

	public static function messages(): array {
		return array(
			'undone' => array( __( 'Change undone.', 'synenia' ), false ),
			'redone' => array( __( 'Change applied again.', 'synenia' ), false ),
			'undo_failed' => array( __( 'The change could not be undone.', 'synenia' ), true ),
		);
	}

	/**
	 * Undo from the journal page: through the pipeline (health checks, journal), with write mode
	 * open for this request only because an administrator clicked it.
	 */
	public static function handle_undo( array $post ): string {
		$result = self::undo( (int) ( $post['change_id'] ?? 0 ), ! empty( $post['force'] ) );
		return true === $result ? 'undone' : 'undo_failed|' . $result;
	}

	/** Redo = undo of the row that undid the change. */
	public static function handle_redo( array $post ): string {
		$rows = \Synenia\Plugin::journal()->store()->query( array( 'undo_of' => (int) ( $post['change_id'] ?? 0 ), 'status' => 'active' ), 1 );
		if ( ! $rows ) {
			return 'undo_failed|synenia_change_not_found';
		}
		$result = self::undo( (int) $rows[0]['id'], false );
		return true === $result ? 'redone' : 'undo_failed|' . $result;
	}

	/** @return true|string True, or the error code. */
	private static function undo( int $change_id, bool $force ) {
		$ability = \Synenia\Plugin::registry()->abilities()['synenia/undo-change'] ?? null;
		if ( ! $ability ) {
			return 'synenia_change_not_found';
		}
		// The administrator who clicked is the person: an undo that puts PHP back is confirmed.
		$result = Mode::run_from_backend( static fn() => \Synenia\Plugin::pipeline()->run( $ability, array( 'change_id' => $change_id, 'force' => $force, 'confirm' => true ) ) );
		return $result->is_error() ? (string) $result->error->get_error_code() : true;
	}

	/** Sends the file as it was before a change. */
	public static function handle_download_before( array $post ): string {
		$change = \Synenia\Plugin::journal()->store()->get( (int) ( $post['change_id'] ?? 0 ) );
		$state  = $change && 'file' === $change['target_type'] ? \Synenia\Journal\Journal::decode( $change['before_state'] ) : null;
		$text   = is_array( $state ) && ! empty( $state['blob'] ) ? Pages\Journal_Detail::file_text( array_merge( $state, array( 'size' => 0 ) ) ) : null;
		if ( null === $text ) {
			return 'undo_failed|synenia_not_undoable';
		}
		nocache_headers();
		header( 'Content-Type: application/octet-stream' );
		header( 'Content-Disposition: attachment; filename="' . sanitize_file_name( basename( (string) $change['target_id'] ) ) . '.before"' );
		echo $text; // phpcs:ignore
		exit;
	}
}
