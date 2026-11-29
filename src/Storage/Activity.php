<?php
/**
 * Reads a log row: which way the activity took (Synenia pipeline or not) and which module it used.
 */

namespace Synenia\Storage;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

final class Activity {

	/** A Synenia ability: every step of the pipeline had its say. */
	const PIPELINE = 'pipeline';

	/** An ability of another plugin, run as it is: no policy, journal, undo or health check. */
	const OUTSIDE = 'outside';

	/** The MCP request that carried a call: the call itself has its own row. */
	const TRANSPORT = 'transport';

	/** A request on the WordPress REST API with an application password, without MCP. */
	const DIRECT = 'direct';

	/** A site event (writing switch, license, accesses): not a call. */
	const EVENT = 'event';

	public static function path( array $row ): string {
		$type   = (string) ( $row['type'] ?? '' );
		$source = (string) ( $row['source'] ?? 'synenia' );
		if ( 'system' === $type ) {
			return self::EVENT;
		}
		if ( 'mcp' === $source || 'mcp' === $type ) {
			return self::TRANSPORT;
		}
		if ( 'rest' === $source ) {
			return self::DIRECT;
		}
		return 'plugin' === $source ? self::OUTSIDE : self::PIPELINE;
	}

	/**
	 * How many steps of the pipeline did something for this call.
	 *
	 * @return array{applied: int, total: int}
	 */
	public static function steps( array $row ): array {
		$trace = json_decode( (string) ( $row['trace'] ?? '' ), true );
		$trace = is_array( $trace ) ? $trace : array();
		$skip  = count( array_filter( $trace, static fn( $step ) => 'skip' === ( $step['status'] ?? '' ) ) );
		return array(
			'applied' => count( $trace ) - $skip,
			'total'   => count( $trace ),
		);
	}

	/** The ability a row is about: for an MCP request, the one it carried. */
	public static function ability( array $row ): string {
		if ( self::TRANSPORT !== self::path( $row ) ) {
			return self::EVENT === self::path( $row ) ? '' : (string) ( $row['ability'] ?? '' );
		}
		$input = json_decode( (string) ( $row['input'] ?? '' ), true );
		return is_array( $input ) && is_string( $input['ability'] ?? null ) ? $input['ability'] : '';
	}

	/**
	 * Module of an ability: the Synenia module that owns it, else the namespace of the plugin
	 * that registered it ("elementor/…" → "elementor").
	 *
	 * @param callable|null $lookup Ability name → Synenia module id, '' when unknown.
	 */
	public static function module_of( string $ability, ?callable $lookup = null ): string {
		if ( '' === $ability ) {
			return '';
		}
		$found = $lookup ? (string) $lookup( $ability ) : '';
		if ( '' !== $found ) {
			return $found;
		}
		$namespace = strstr( $ability, '/', true );
		return false === $namespace || 'synenia' === $namespace ? '' : mb_substr( $namespace, 0, 64 );
	}

	/**
	 * Area a REST route belongs to, with the names of the access map: "/wp/v2/posts" →
	 * "wordpress", "/wc/v3/orders" → "woocommerce", else the first part of the route.
	 */
	public static function module_of_route( string $route ): string {
		$first = (string) strtok( trim( $route, '/' ), '/' );
		$known = array(
			'wp'               => 'wordpress',
			'wp-site-health'   => 'wordpress',
			'wp-block-editor'  => 'wordpress',
			'wp-abilities'     => 'wordpress',
			'wc'               => 'woocommerce',
			'wc-admin'         => 'woocommerce',
			'wc-analytics'     => 'woocommerce',
		);
		return mb_substr( $known[ $first ] ?? $first, 0, 64 );
	}

	/** Id of the MCP server a route belongs to: "/mcp/my-server/x" → "my-server". */
	public static function server_of_route( string $route ): string {
		$route = trim( $route, '/' );
		if ( '' === $route ) {
			return '';
		}
		$parts = explode( '/', $route );
		$id    = 'mcp' === $parts[0] && isset( $parts[1] ) ? $parts[1] : $route;
		return mb_substr( $id, 0, 100 );
	}

	/** Error code of a row ("code: message" → "code"), '' when it ended well. */
	public static function error_code( array $row ): string {
		$error = (string) ( $row['error'] ?? '' );
		$code  = strstr( $error, ':', true );
		return false === $code || preg_match( '/\s/', $code ) ? '' : $code;
	}

	/** Module of a row: the stored one, else worked out now (rows written before 0.16). */
	public static function module( array $row, ?callable $lookup = null ): string {
		$stored = (string) ( $row['module'] ?? '' );
		return '' !== $stored ? $stored : self::module_of( self::ability( $row ), $lookup );
	}
}
