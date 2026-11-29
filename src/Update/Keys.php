<?php
/**
 * Public keys whose signatures the updater of Synenia accepts on a release of synenia.com.
 *
 * From trust.php in the plugin root (array( 'release_keys' => array( ... ) ): only release keys,
 * never the key of the account site, S1) and from the SYNENIA_EXTRA_PUBLIC_KEYS constant (comma
 * separated, for test sites). Invalid keys are skipped silently.
 */

namespace Synenia\Update;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

final class Keys {

	/** @return string[] Base64 Ed25519 public keys. */
	public static function public_keys(): array {
		$candidates = self::from_file( dirname( __DIR__, 2 ) . '/trust.php' );
		if ( defined( 'SYNENIA_EXTRA_PUBLIC_KEYS' ) && is_string( SYNENIA_EXTRA_PUBLIC_KEYS ) ) {
			$candidates = array_merge( $candidates, explode( ',', SYNENIA_EXTRA_PUBLIC_KEYS ) );
		}
		return self::filter( $candidates );
	}

	/** @return array Raw candidates from a trust file; a missing or broken file gives none. */
	public static function from_file( string $file ): array {
		if ( ! is_readable( $file ) ) {
			return array();
		}
		try {
			$config = include $file;
		} catch ( \Throwable $e ) {
			return array();
		}
		return is_array( $config ) && is_array( $config['release_keys'] ?? null ) ? $config['release_keys'] : array();
	}

	/** @return string[] Valid keys (32 bytes once decoded), trimmed, without duplicates. */
	public static function filter( array $candidates ): array {
		$keys = array();
		foreach ( $candidates as $candidate ) {
			if ( ! is_string( $candidate ) ) {
				continue;
			}
			$candidate = trim( $candidate );
			$raw       = base64_decode( $candidate, true );
			if ( false !== $raw && 32 === strlen( $raw ) ) {
				$keys[ $candidate ] = $candidate;
			}
		}
		return array_values( $keys );
	}
}
