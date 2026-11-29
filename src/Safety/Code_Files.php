<?php
/**
 * Files the server may run as PHP: how to recognise them, and making PHP pick up a changed one
 * (OPcache). It runs and writes no code: the Base uses it to put files back (undo of an update)
 * and to refuse PHP where it does not belong.
 */

namespace Synenia\Safety;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

final class Code_Files {

	/** OPcache settings that decide whether a changed file runs at once. */
	public static function opcache(): array {
		$enabled = function_exists( 'opcache_invalidate' ) && filter_var( ini_get( 'opcache.enable' ), FILTER_VALIDATE_BOOLEAN );
		return array(
			'enabled'             => $enabled,
			'restrict_api'        => (string) ini_get( 'opcache.restrict_api' ),
			'validate_timestamps' => filter_var( ini_get( 'opcache.validate_timestamps' ), FILTER_VALIDATE_BOOLEAN ),
			'revalidate_freq'     => (int) ini_get( 'opcache.revalidate_freq' ),
		);
	}

	/** Executable PHP extensions: php, php5, php8…, phtml, pht, phar, phps, inc. */
	const EXTENSIONS = '/^(php\d*|phtml|pht|phar|phps|inc)$/';

	/**
	 * Whether a server may run a file as PHP: one of EXTENSIONS in any position of its name after
	 * the first part (x.php.jpg, fix.php.test, fix.php.disabled).
	 */
	public static function is_php_file( string $path ): bool {
		$parts = explode( '.', strtolower( basename( str_replace( '\\', '/', $path ) ) ) );
		array_shift( $parts );
		foreach ( $parts as $part ) {
			if ( 1 === preg_match( self::EXTENSIONS, $part ) ) {
				return true;
			}
		}
		return false;
	}

	/**
	 * Makes PHP pick up a changed file on the next request.
	 *
	 * When OPcache is on but cannot be reset (opcache.restrict_api on shared
	 * hosting), waits until it revalidates by itself, at most 5 seconds.
	 *
	 * @param bool $wait false: do not wait for the revalidation (a caller that already waited once).
	 * @return string|null Warning when the new code may not run yet.
	 */
	public static function reset_opcache( string $absolute, bool $wait = true ): ?string {
		clearstatcache( true, $absolute );
		if ( ! self::is_php_file( $absolute ) ) {
			return null;
		}
		$opcache = self::opcache();
		if ( ! $opcache['enabled'] || @opcache_invalidate( $absolute, true ) ) { // phpcs:ignore
			return null;
		}
		if ( ! $opcache['validate_timestamps'] ) {
			return 'OPcache could not be reset and does not check file changes (opcache.validate_timestamps=0): the new code may not run until PHP restarts. Ask the hosting to reset OPcache.';
		}
		if ( $opcache['revalidate_freq'] > 4 ) {
			return 'OPcache could not be reset and rechecks files every ' . $opcache['revalidate_freq'] . ' seconds: the new code may take that long to run.';
		}
		if ( $wait ) {
			sleep( $opcache['revalidate_freq'] + 1 );
		}
		return null;
	}
}
