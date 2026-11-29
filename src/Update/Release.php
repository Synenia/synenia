<?php
/**
 * The release synenia.com announces: a signed token in /downloads/latest.json, written by the
 * synenia-hub plugin at every release. Pure: it reads and checks, it does not fetch.
 *
 * Token: synenia-release1.<payload>.<signature>, base64url, Ed25519 over "<prefix>.<payload>".
 * The prefix differs from the one of licenses (synenia1), so a license can never pass for a
 * release and a release never for a license. The keys are the ones of trust.php (Update\Keys).
 *
 * Synenia Pro has its own copy of this check (Synenia\Pro\Update\Release), for its own ZIP under
 * /downloads/pro/: the copy of the Base for wordpress.org leaves this folder out.
 */

namespace Synenia\Update;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

final class Release {

	const PREFIX = 'synenia-release1';

	/** An official version: x.y (x.y.z for the oldest ones). */
	const VERSION = '/^\d+\.\d+(\.\d+)?$/';

	/** A version of the test channel: an official number followed by -beta.n (n from 1). */
	const BETA_VERSION = '/^\d+\.\d+(\.\d+)?-beta\.[1-9]\d*$/';

	/** Where the ZIP of a release may come from: nowhere else, even with a valid signature. */
	const PACKAGE_BASE = 'https://synenia.com/downloads/';

	/**
	 * The release in a manifest, or null when it is not one, not signed by a trusted key, or not
	 * a package of synenia.com.
	 *
	 * @param string   $manifest    Body of latest.json.
	 * @param string[] $public_keys Base64 Ed25519 public keys.
	 * @param bool     $beta        Whether a beta of the test channel may be taken (see read_token()).
	 * @return array{version: string, package: string, sha256: string, date: string, requires: string, requires_php: string}|null
	 */
	public static function read( string $manifest, array $public_keys, bool $beta = false ): ?array {
		$json  = json_decode( $manifest, true );
		$token = is_array( $json ) && is_string( $json['token'] ?? null ) ? $json['token'] : '';
		return self::read_token( $token, $public_keys, $beta );
	}

	/**
	 * The release in a bare token (the "channel" part of the answer of the Hub): the same checks as
	 * read(). A beta is taken only when $beta is true, that is only on the path of the test channel;
	 * latest.json and the "token" of the Hub never carry one to a site.
	 *
	 * @param string[] $public_keys Base64 Ed25519 public keys.
	 */
	public static function read_token( string $token, array $public_keys, bool $beta = false ): ?array {
		$parts = explode( '.', $token );
		if ( 3 !== count( $parts ) || self::PREFIX !== $parts[0] ) {
			return null;
		}
		$payload   = self::b64_decode( $parts[1] );
		$signature = self::b64_decode( $parts[2] );
		if ( null === $payload || null === $signature || SODIUM_CRYPTO_SIGN_BYTES !== strlen( $signature ) ) {
			return null;
		}
		if ( ! self::signed_by_any( $parts[0] . '.' . $parts[1], $signature, $public_keys ) ) {
			return null;
		}
		$data = json_decode( $payload, true );
		return is_array( $data ) ? self::clean( $data, $beta ) : null;
	}

	/**
	 * The fields of a signed payload, checked one by one.
	 *
	 * @param array<string, mixed> $data Decoded payload.
	 * @param bool                 $beta Whether a beta (channel "beta") may be taken.
	 */
	public static function clean( array $data, bool $beta = false ): ?array {
		$version = (string) ( $data['version'] ?? '' );
		$package = (string) ( $data['package'] ?? '' );
		$sha256  = strtolower( (string) ( $data['sha256'] ?? '' ) );
		$channel = $data['channel'] ?? '';
		// An official release has no channel; a beta says "beta", has a beta number and is taken only when asked for.
		if ( '' !== $channel && 'beta' !== $channel ) {
			return null;
		}
		$is_beta = 'beta' === $channel;
		if ( $is_beta && ! $beta ) {
			return null;
		}
		if ( 1 !== preg_match( $is_beta ? self::BETA_VERSION : self::VERSION, $version ) || 1 !== preg_match( '/^[0-9a-f]{64}$/', $sha256 ) ) {
			return null;
		}
		if ( self::package( $version ) !== $package ) {
			return null;
		}
		$short = static fn( $value ): string => 1 === preg_match( '/^\d+(\.\d+){0,2}$/', (string) $value ) ? (string) $value : '';
		return array(
			'version'      => $version,
			'package'      => $package,
			'sha256'       => $sha256,
			'date'         => 1 === preg_match( '/^\d{4}-\d{2}-\d{2}$/', (string) ( $data['date'] ?? '' ) ) ? (string) $data['date'] : '',
			'requires'     => $short( $data['requires'] ?? '' ),
			'requires_php' => $short( $data['requires_php'] ?? '' ),
			'channel'      => $is_beta ? 'beta' : '',
		);
	}

	/** Whether a version number is the one of a beta (x.y-beta.n or x.y.z-beta.n). Pure. */
	public static function is_beta( string $version ): bool {
		return 1 === preg_match( self::BETA_VERSION, $version );
	}

	/** The address of the ZIP of a version of Synenia. Pure. */
	public static function package( string $version ): string {
		return self::PACKAGE_BASE . ( self::is_beta( $version ) ? 'beta/' : '' ) . 'synenia-' . $version . '.zip';
	}

	/**
	 * Whether an address has the shape of a ZIP of Synenia: synenia.com/downloads/synenia-<version>.zip (x.y, or x.y.z up to 0.49.0),
	 * or synenia.com/downloads/beta/synenia-<version>-beta.<n>.zip (test channel), nothing else (the
	 * ZIPs of Synenia Pro are under /downloads/pro/ and are not ones). Pure.
	 */
	public static function is_package( string $package ): bool {
		return 1 === preg_match( '#^' . preg_quote( self::PACKAGE_BASE, '#' ) . '(synenia-\d+\.\d+(\.\d+)?|beta/synenia-\d+\.\d+(\.\d+)?-beta\.[1-9]\d*)\.zip$#', $package );
	}

	/** Whether a downloaded file is the ZIP the release names. */
	public static function matches( string $file, string $sha256 ): bool {
		$hash = is_readable( $file ) ? hash_file( 'sha256', $file ) : false;
		return is_string( $hash ) && hash_equals( strtolower( $sha256 ), $hash );
	}

	private static function signed_by_any( string $body, string $signature, array $public_keys ): bool {
		foreach ( $public_keys as $key ) {
			$raw = is_string( $key ) ? base64_decode( $key, true ) : false; // phpcs:ignore
			if ( false === $raw || SODIUM_CRYPTO_SIGN_PUBLICKEYBYTES !== strlen( $raw ) ) {
				continue;
			}
			try {
				if ( sodium_crypto_sign_verify_detached( $signature, $body, $raw ) ) {
					return true;
				}
			} catch ( \Throwable $e ) {
				continue;
			}
		}
		return false;
	}

	private static function b64_decode( string $text ): ?string {
		if ( '' === $text || 1 !== preg_match( '/^[A-Za-z0-9_-]+$/', $text ) ) {
			return null;
		}
		$raw = base64_decode( strtr( $text, '-_', '+/' ), true ); // phpcs:ignore
		return false === $raw ? null : $raw;
	}
}
