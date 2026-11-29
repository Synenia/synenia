<?php
/**
 * Files: the content is kept once per sha256 in wp-content/synenia/journal/, behind an exit guard.
 */

namespace Synenia\Journal\Targets;

use Synenia\Journal\Target_Type;
use Synenia\Safety\Code_Files;
use Synenia\Storage\Paths;
use WP_Error;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

final class File_Target implements Target_Type {

	const MAX_BYTES = 10485760; // 10 MB.
	const GUARD     = "<?php exit; ?>\n";

	public function type(): string {
		return 'file';
	}

	public function snapshot( string $id ): ?array {
		clearstatcache( true, $id );
		if ( ! is_file( $id ) ) {
			return null;
		}
		$size = (int) filesize( $id );
		if ( $size > self::MAX_BYTES ) {
			return array(
				'too_large' => true,
				'reason'    => 'The file is too large to keep a copy.',
				'size'      => $size,
				'mtime'     => (int) filemtime( $id ),
			);
		}
		$content = (string) file_get_contents( $id );
		$sha     = hash( 'sha256', $content );
		$blob    = Paths::data_dir( 'journal' ) . '/' . $sha . '.php';
		if ( ! is_file( $blob ) ) {
			file_put_contents( $blob, self::GUARD . $content ); // phpcs:ignore
		}
		return array(
			'sha256' => $sha,
			'size'   => strlen( $content ),
			'blob'   => $sha . '.php',
		);
	}

	public function restore( string $id, ?array $state ) {
		if ( null === $state ) {
			if ( is_file( $id ) && ! @unlink( $id ) ) { // phpcs:ignore
				return new WP_Error( 'synenia_restore_failed', 'Could not remove ' . Paths::relative( $id ) );
			}
			Code_Files::reset_opcache( $id );
			return true;
		}
		if ( ! empty( $state['too_large'] ) ) {
			return new WP_Error( 'synenia_not_undoable', 'No copy was kept of ' . Paths::relative( $id ) . ' (too large).' );
		}
		$raw = @file_get_contents( Paths::data_dir( 'journal' ) . '/' . basename( (string) $state['blob'] ) ); // phpcs:ignore
		if ( false === $raw || 0 !== strpos( $raw, self::GUARD ) ) {
			return new WP_Error( 'synenia_restore_failed', 'The saved copy of ' . Paths::relative( $id ) . ' is missing or damaged.' );
		}
		wp_mkdir_p( dirname( $id ) );
		if ( false === @file_put_contents( $id, substr( $raw, strlen( self::GUARD ) ) ) ) { // phpcs:ignore
			return new WP_Error( 'synenia_restore_failed', 'Could not write ' . Paths::relative( $id ) );
		}
		Code_Files::reset_opcache( $id );
		return true;
	}

	/**
	 * The content a restore of this state writes back: '' when it removes the file (no state), null
	 * when no copy can be read (too large, missing, damaged).
	 */
	public static function saved_content( ?array $state ): ?string {
		if ( null === $state ) {
			return '';
		}
		if ( empty( $state['blob'] ) || ! empty( $state['too_large'] ) ) {
			return null;
		}
		$raw = @file_get_contents( Paths::data_dir( 'journal' ) . '/' . basename( (string) $state['blob'] ) ); // phpcs:ignore
		return false === $raw || 0 !== strpos( $raw, self::GUARD ) ? null : substr( $raw, strlen( self::GUARD ) );
	}

	public function runs_php( string $id ): bool {
		return Code_Files::is_php_file( $id );
	}

	public function label( string $id ): string {
		return Paths::relative( $id );
	}
}
