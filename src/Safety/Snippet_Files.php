<?php
/**
 * The folder of the snippets (wp-content/synenia/snippets/), without loading anything: where it
 * is, its old name, which files are there and in which state. Loading, testing and switching the
 * snippets is Synenia Pro's code; the Base keeps the folder as it is (nothing is deleted or
 * renamed) and says when files that used to run are no longer loaded.
 */

namespace Synenia\Safety;

use Synenia\Storage\Paths;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

final class Snippet_Files {

	const TEST_SUFFIX = '.test';

	/** The key that signs the tokens of the test-only snippets: written by Synenia Pro, removed by the uninstall of the Base (Storage\Data). */
	const TEST_KEY_OPTION = 'synenia_snippets_test_key';

	public static function dir(): string {
		if ( ! is_dir( self::path() ) ) {
			self::migrate(); // Before creating the new folder: the old one becomes it.
		}
		return Paths::data_dir( 'snippets' );
	}

	/** Snippets folder path without creating it. */
	public static function path(): string {
		return rtrim( str_replace( '\\', '/', WP_CONTENT_DIR ), '/' ) . '/synenia/snippets';
	}

	/** The folder of the snippets before 0.44, when it was called sandbox. */
	public static function old_path(): string {
		return dirname( self::path() ) . '/sandbox';
	}

	/**
	 * Before 0.44 the folder was wp-content/synenia/sandbox: moved once to its new name, with the
	 * state of every file (on, off, test) and safe mode, so the site keeps running the same code.
	 */
	public static function migrate(): bool {
		$old = self::old_path();
		$new = self::path();
		if ( ! is_dir( $old ) ) {
			return false;
		}
		if ( ! file_exists( $new ) ) {
			$moved = @rename( $old, $new ); // phpcs:ignore
		} else {
			// The new folder may exist already, empty but for the files that protect it (another
			// part of Synenia created it first): the old files go into it. A folder with
			// snippets of its own is never touched.
			$guards = array( 'index.php', '.htaccess' );
			$there  = array_diff( (array) scandir( $new ), array( '.', '..' ), $guards );
			if ( ! is_dir( $new ) || $there ) {
				return false;
			}
			$moved = true;
			foreach ( array_diff( (array) scandir( $old ), array( '.', '..' ) ) as $name ) {
				$from = $old . '/' . $name;
				$to   = $new . '/' . $name;
				if ( in_array( $name, $guards, true ) && file_exists( $to ) ) {
					@unlink( $from ); // phpcs:ignore
					continue;
				}
				$moved = @rename( $from, $to ) && $moved; // phpcs:ignore
			}
			if ( $moved ) {
				@rmdir( $old ); // phpcs:ignore
			}
		}
		if ( $moved && function_exists( 'delete_option' ) ) {
			delete_option( 'synenia_sandbox_test_key' );
		}
		return $moved;
	}

	/** A path written before 0.44 inside the old folder, as it is now; any other path as it is. Pure. */
	public static function moved( string $path ): string {
		$old = self::old_path() . '/';
		return 0 === strpos( str_replace( '\\', '/', $path ), $old ) ? self::path() . '/' . substr( str_replace( '\\', '/', $path ), strlen( $old ) ) : $path;
	}

	/** Whether a path is inside the folder of the snippets. */
	public static function is_inside( string $absolute ): bool {
		return Paths::is_inside( $absolute, str_replace( '\\', '/', (string) ( realpath( self::path() ) ?: self::path() ) ) );
	}

	/**
	 * The snippets in the folder and their state: on (name.php), off (name.php.disabled) or test
	 * (name.php.test). index.php and the files of safe mode are not snippets.
	 *
	 * @return array<int, array{file: string, state: string}>
	 */
	public static function files(): array {
		$dir   = self::path();
		$found = is_dir( $dir ) ? array_merge( glob( $dir . '/*.php' ) ?: array(), glob( $dir . '/*.php.disabled' ) ?: array(), glob( $dir . '/*.php' . self::TEST_SUFFIX ) ?: array() ) : array();
		sort( $found );
		$files = array();
		foreach ( $found as $file ) {
			$name = basename( $file );
			if ( 'index.php' !== $name ) {
				$files[] = array(
					'file'  => $name,
					'state' => '.php' === substr( $name, -4 ) ? 'on' : ( self::TEST_SUFFIX === substr( $name, -strlen( self::TEST_SUFFIX ) ) ? 'test' : 'off' ),
				);
			}
		}
		return $files;
	}
}
