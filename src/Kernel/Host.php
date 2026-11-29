<?php
/**
 * Site domains as Synenia compares them: lower case, no scheme, port, path or leading www.
 */

namespace Synenia\Kernel;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

final class Host {

	public static function normalize( string $url_or_host ): string {
		$host = strtolower( trim( $url_or_host ) );
		$host = (string) preg_replace( '#^[a-z][a-z0-9+.-]*://#', '', $host );
		$host = (string) preg_replace( '#[/?\#].*$#', '', $host );
		$host = (string) preg_replace( '#:\d+$#', '', $host );
		$host = rtrim( $host, '.' );
		return 0 === strpos( $host, 'www.' ) ? substr( $host, 4 ) : $host;
	}

	/** Exact match only: no wildcards. */
	public static function matches( array $domains, string $site ): bool {
		$site = self::normalize( $site );
		foreach ( $domains as $domain ) {
			if ( is_string( $domain ) && '' !== $site && self::normalize( $domain ) === $site ) {
				return true;
			}
		}
		return false;
	}
}
