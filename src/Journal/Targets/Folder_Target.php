<?php
/**
 * Folders (a plugin, a theme): the whole content is kept as one zip in wp-content/synenia/journal/,
 * once per content, under a name that cannot be guessed.
 */

namespace Synenia\Journal\Targets;

use Synenia\Journal\Target_Type;
use WP_Error;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

final class Folder_Target implements Target_Type {

	const MAX_BYTES = 209715200; // 200 MB of files, not compressed.

	/** @var string|null Where the zips are kept (null: wp-content/synenia/journal). */
	private $store;

	/** @var string|null Secret for the zip names (null: wp_salt()). */
	private $salt;

	/** @var int */
	private $max_bytes;

	public function __construct( ?string $store = null, ?string $salt = null, int $max_bytes = self::MAX_BYTES ) {
		$this->store     = $store;
		$this->salt      = $salt;
		$this->max_bytes = $max_bytes;
	}

	public function type(): string {
		return 'folder';
	}

	/**
	 * What a folder contains, without dates: after a restore the fingerprint is the one of before.
	 *
	 * @return array hash, files, size, list (relative paths).
	 */
	public static function fingerprint( string $dir ): array {
		$dir   = rtrim( $dir, '/\\' );
		$paths = array();
		$size  = 0;
		if ( is_dir( $dir ) ) {
			$walker = new \RecursiveIteratorIterator( new \RecursiveDirectoryIterator( $dir, \FilesystemIterator::SKIP_DOTS ) );
			foreach ( $walker as $file ) {
				if ( $file->isFile() && ! $file->isLink() ) {
					$paths[] = str_replace( '\\', '/', substr( $file->getPathname(), strlen( $dir ) + 1 ) );
				}
			}
		}
		sort( $paths, SORT_STRING );
		$hash = hash_init( 'sha256' );
		foreach ( $paths as $path ) {
			$full  = $dir . '/' . $path;
			$size += (int) filesize( $full );
			hash_update( $hash, $path . "\0" . md5_file( $full ) . "\n" );
		}
		return array(
			'hash'  => hash_final( $hash ),
			'files' => count( $paths ),
			'size'  => $size,
			'list'  => $paths,
		);
	}

	public function snapshot( string $id ): ?array {
		clearstatcache();
		if ( ! is_dir( $id ) ) {
			return null;
		}
		$print = self::fingerprint( $id );
		if ( $print['size'] > $this->max_bytes ) {
			return array(
				'too_large' => true,
				'reason'    => 'The folder is too large to keep a copy.',
				'size'      => $print['size'],
				'files'     => $print['files'],
			);
		}
		if ( ! class_exists( '\ZipArchive' ) ) {
			return array(
				'too_large' => true,
				'reason'    => 'ZipArchive is not available on this server: no copy was kept.',
				'size'      => $print['size'],
				'files'     => $print['files'],
			);
		}
		$name = hash_hmac( 'sha256', $print['hash'], $this->salt() ) . '.zip';
		$path = $this->store() . '/' . $name;
		if ( ! is_file( $path ) ) {
			$made = $this->zip( $id, $print['list'], $path );
			if ( true !== $made ) {
				return array(
					'too_large' => true,
					'reason'    => 'The copy of the folder could not be written: no copy was kept.',
					'size'      => $print['size'],
					'files'     => $print['files'],
				);
			}
		}
		return array(
			'fingerprint' => $print['hash'],
			'files'       => $print['files'],
			'size'        => $print['size'],
			'zip'         => $name,
		);
	}

	public function restore( string $id, ?array $state ) {
		$id = rtrim( $id, '/\\' );
		if ( null === $state ) {
			if ( is_dir( $id ) && ! self::remove( $id ) ) {
				return new WP_Error( 'synenia_restore_failed', 'Could not remove the folder ' . $this->label( $id ) );
			}
			self::reset_opcache();
			return true;
		}
		if ( ! empty( $state['too_large'] ) ) {
			return new WP_Error( 'synenia_not_undoable', 'No copy was kept of the folder ' . $this->label( $id ) . '.' );
		}
		$zip_path = $this->store() . '/' . basename( (string) ( $state['zip'] ?? '' ) );
		if ( ! is_file( $zip_path ) || ! class_exists( '\ZipArchive' ) ) {
			return new WP_Error( 'synenia_restore_failed', 'The saved copy of the folder ' . $this->label( $id ) . ' is missing.' );
		}
		$new = $id . '.synenia-new';
		$old = $id . '.synenia-old';
		self::remove( $new );
		self::remove( $old );
		$zip = new \ZipArchive();
		if ( true !== $zip->open( $zip_path ) || ! @mkdir( $new, 0755, true ) || ! $zip->extractTo( $new ) ) { // phpcs:ignore
			self::remove( $new );
			return new WP_Error( 'synenia_restore_failed', 'The saved copy of the folder ' . $this->label( $id ) . ' could not be unpacked.' );
		}
		$zip->close();
		$had = is_dir( $id );
		if ( $had && ! @rename( $id, $old ) ) { // phpcs:ignore
			self::remove( $new );
			return new WP_Error( 'synenia_restore_failed', 'Could not move the current folder ' . $this->label( $id ) . ' aside.' );
		}
		if ( ! @rename( $new, $id ) ) { // phpcs:ignore
			if ( $had ) {
				@rename( $old, $id ); // phpcs:ignore
			}
			self::remove( $new );
			return new WP_Error( 'synenia_restore_failed', 'Could not put the saved copy of ' . $this->label( $id ) . ' in place.' );
		}
		self::remove( $old );
		self::reset_opcache();
		return true;
	}

	public function runs_php( string $id ): bool {
		return true;
	}

	public function label( string $id ): string {
		return class_exists( '\Synenia\Storage\Paths' ) && defined( 'WP_CONTENT_DIR' ) ? \Synenia\Storage\Paths::relative( $id ) . '/' : $id . '/';
	}

	/** Writes the zip under a temporary name first, so a half-written copy is never taken for good. */
	private function zip( string $dir, array $paths, string $target ) {
		$temp = $target . '.' . bin2hex( random_bytes( 4 ) ) . '.tmp';
		$zip  = new \ZipArchive();
		if ( true !== $zip->open( $temp, \ZipArchive::CREATE | \ZipArchive::OVERWRITE ) ) {
			return false;
		}
		foreach ( $paths as $path ) {
			if ( ! $zip->addFile( $dir . '/' . $path, $path ) ) {
				$zip->close();
				@unlink( $temp ); // phpcs:ignore
				return false;
			}
		}
		if ( ! $paths ) {
			$zip->addEmptyDir( '.' );
		}
		if ( ! $zip->close() || ! @rename( $temp, $target ) ) { // phpcs:ignore
			@unlink( $temp ); // phpcs:ignore
			return false;
		}
		return true;
	}

	private function store(): string {
		return null !== $this->store ? $this->store : \Synenia\Storage\Paths::data_dir( 'journal' );
	}

	private function salt(): string {
		return null !== $this->salt ? $this->salt : wp_salt();
	}

	/** Removes a folder and everything in it. True when it is gone. */
	public static function remove( string $dir ): bool {
		if ( is_link( $dir ) || is_file( $dir ) ) {
			return @unlink( $dir ); // phpcs:ignore
		}
		if ( ! is_dir( $dir ) ) {
			return true;
		}
		$walker = new \RecursiveIteratorIterator( new \RecursiveDirectoryIterator( $dir, \FilesystemIterator::SKIP_DOTS ), \RecursiveIteratorIterator::CHILD_FIRST );
		foreach ( $walker as $item ) {
			if ( $item->isDir() && ! $item->isLink() ) {
				@rmdir( $item->getPathname() ); // phpcs:ignore
			} else {
				@unlink( $item->getPathname() ); // phpcs:ignore
			}
		}
		return @rmdir( $dir ); // phpcs:ignore
	}

	private static function reset_opcache(): void {
		if ( function_exists( 'opcache_reset' ) ) {
			@opcache_reset(); // phpcs:ignore
		}
	}
}
