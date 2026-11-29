<?php
/**
 * What happened inside one front-end request that synenia/render-page makes with inspect: the
 * template that drew the page and the PHP errors (warnings, notices, a fatal error) raised while
 * it was drawn. The request carries a signed header valid for a few minutes, made for that call
 * only; without it nothing here runs, so visitors are never inspected. The result is kept in a
 * transient for render-page to read right after, then deleted. Nothing in the answer of the page
 * changes, and a page cache is told not to store it.
 */

namespace Synenia\Safety;

use Synenia\Output\Scrubber;
use Synenia\Storage\Paths;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

final class Inspect {

	const HEADER       = 'X-Synenia-Inspect';
	const SERVER       = 'HTTP_X_SYNENIA_INSPECT';
	const KEY_OPTION   = 'synenia_inspect_key';
	const TRANSIENT    = 'synenia_inspect_';
	const TTL          = 120;
	const MAX_ERRORS   = 30;
	const ERROR_TYPES  = array(
		E_WARNING           => 'warning',
		E_NOTICE            => 'notice',
		E_USER_WARNING      => 'warning',
		E_USER_NOTICE       => 'notice',
		E_DEPRECATED        => 'deprecated',
		E_USER_DEPRECATED   => 'deprecated',
		E_RECOVERABLE_ERROR => 'error',
		E_USER_ERROR        => 'error',
	);

	/** @var array{id: string, template: string|null, errors: array}|null The request being inspected. */
	private static $current = null;

	/** A token "id.expiry.signature", for one request. */
	public static function token(): array {
		$key = (string) get_option( self::KEY_OPTION, '' );
		if ( '' === $key ) {
			$key = bin2hex( random_bytes( 32 ) );
			update_option( self::KEY_OPTION, $key, false );
		}
		$id     = bin2hex( random_bytes( 8 ) );
		$expiry = (string) ( time() + self::TTL );
		return array(
			'id'    => $id,
			'token' => $id . '.' . $expiry . '.' . hash_hmac( 'sha256', $id . '.' . $expiry, $key ),
		);
	}

	/** The id of a valid token, or null. Pure. */
	public static function valid( string $token, string $key, int $now ): ?string {
		$parts = explode( '.', $token );
		if ( '' === $key || 3 !== count( $parts ) || ! preg_match( '/^[a-f0-9]{16}$/', $parts[0] ) || ! ctype_digit( $parts[1] ) || (int) $parts[1] < $now ) {
			return null;
		}
		return hash_equals( hash_hmac( 'sha256', $parts[0] . '.' . $parts[1], $key ), $parts[2] ) ? $parts[0] : null;
	}

	/** While Synenia boots: when this request carries a valid token, it is watched. */
	public static function early(): void {
		$token = isset( $_SERVER[ self::SERVER ] ) && is_string( $_SERVER[ self::SERVER ] ) ? $_SERVER[ self::SERVER ] : ''; // phpcs:ignore
		if ( '' === $token || ! function_exists( 'get_option' ) ) {
			return;
		}
		$id = self::valid( $token, (string) get_option( self::KEY_OPTION, '' ), time() );
		if ( null === $id ) {
			return;
		}
		self::$current = array(
			'id'       => $id,
			'template' => null,
			'errors'   => array(),
		);
		if ( ! defined( 'DONOTCACHEPAGE' ) ) {
			define( 'DONOTCACHEPAGE', true );
		}
		$previous = null;
		$previous = set_error_handler( // phpcs:ignore
			static function ( int $type, string $message, string $file = '', int $line = 0 ) use ( &$previous ) {
				self::note( $type, $message, $file, $line );
				return is_callable( $previous ) ? (bool) call_user_func( $previous, $type, $message, $file, $line ) : false;
			}
		);
		add_filter( 'template_include', array( __CLASS__, 'template' ), PHP_INT_MAX );
		register_shutdown_function( array( __CLASS__, 'shutdown' ) );
	}

	/** One error of the request, with its file relative to the root and the message cleaned. */
	public static function note( int $type, string $message, string $file, int $line ): void {
		if ( null === self::$current || count( self::$current['errors'] ) >= self::MAX_ERRORS ) {
			return;
		}
		self::$current['errors'][] = array(
			'type'    => self::ERROR_TYPES[ $type ] ?? 'error',
			'message' => mb_substr( Scrubber::text( $message ), 0, 500 ),
			'file'    => '' === $file ? '' : Paths::relative( str_replace( '\\', '/', $file ) ),
			'line'    => $line,
		);
	}

	/**
	 * On template_include, last: the template that draws the page.
	 *
	 * @param mixed $template The file.
	 * @return mixed
	 */
	public static function template( $template ) {
		if ( null !== self::$current && is_string( $template ) ) {
			self::$current['template'] = '' === $template ? '' : Paths::relative( str_replace( '\\', '/', $template ) );
			if ( function_exists( 'wp_is_block_theme' ) && wp_is_block_theme() ) {
				global $_wp_current_template_id;
				if ( is_string( $_wp_current_template_id ?? null ) ) {
					self::$current['block_template'] = $_wp_current_template_id;
				}
			}
		}
		return $template;
	}

	/** At the end of the request: a fatal error too, then the result for render-page. */
	public static function shutdown(): void {
		if ( null === self::$current ) {
			return;
		}
		$last = error_get_last();
		if ( is_array( $last ) && ( $last['type'] & ( E_ERROR | E_PARSE | E_CORE_ERROR | E_COMPILE_ERROR ) ) ) {
			self::$current['errors'][] = array(
				'type'    => 'fatal',
				'message' => mb_substr( Scrubber::text( (string) $last['message'] ), 0, 500 ),
				'file'    => Paths::relative( str_replace( '\\', '/', (string) $last['file'] ) ),
				'line'    => (int) $last['line'],
			);
		}
		set_transient( self::TRANSIENT . self::$current['id'], self::$current, self::TTL );
	}

	/** What the inspected request left, read once (then deleted), or null when it did not reach WordPress. */
	public static function result( string $id ): ?array {
		$key  = self::TRANSIENT . preg_replace( '/[^a-f0-9]/', '', $id );
		$data = get_transient( $key );
		delete_transient( $key );
		return is_array( $data ) ? $data : null;
	}
}
