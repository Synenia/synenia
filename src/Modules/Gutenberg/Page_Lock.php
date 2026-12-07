<?php
/**
 * One write at a time on the same page (#128): two update-content on one page each read the whole
 * content and write it back, so the second could wipe the first without an error. The lock is an
 * option added with add_option(), which the database makes unique; it expires on its own.
 */

namespace Synenia\Modules\Gutenberg;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

final class Page_Lock {

	/** Seconds after which a lock left by a request that died is ignored. */
	const TTL = 60;

	/** Seconds a call waits for the other write to end. */
	const WAIT = 15;

	/** @var array<int, true> Pages this request holds. */
	private static $held = array();

	private static function name( int $id ): string {
		return 'synenia_lock_post_' . $id;
	}

	/**
	 * Takes the lock of a page, waiting a little for another write; false when it stays taken. A
	 * request that holds it already gets it again. It is let go at the end of the request in any
	 * case. What WordPress keeps of the page in memory is dropped: it may be older than the write
	 * that just ended.
	 */
	public static function take( int $id ): bool {
		if ( isset( self::$held[ $id ] ) ) {
			return true;
		}
		$until = microtime( true ) + self::WAIT;
		do {
			if ( add_option( self::name( $id ), (string) ( time() + self::TTL ), '', false ) ) {
				self::$held[ $id ] = true;
				if ( 1 === count( self::$held ) ) {
					add_action( 'shutdown', array( __CLASS__, 'release_all' ) );
				}
				clean_post_cache( $id );
				return true;
			}
			wp_cache_delete( self::name( $id ), 'options' );
			wp_cache_delete( 'notoptions', 'options' );
			$held = (int) get_option( self::name( $id ), 0 );
			if ( self::expired( $held, time() ) ) {
				delete_option( self::name( $id ) );
				continue;
			}
			usleep( 200000 );
		} while ( microtime( true ) < $until );
		return false;
	}

	public static function release( int $id ): void {
		if ( isset( self::$held[ $id ] ) ) {
			unset( self::$held[ $id ] );
			delete_option( self::name( $id ) );
		}
	}

	/** At the end of the request: the locks a call took and did not let go (it stopped before writing). */
	public static function release_all(): void {
		foreach ( array_keys( self::$held ) as $id ) {
			self::release( (int) $id );
		}
	}

	/** Whether a lock that ends at $until is left over. Pure. */
	public static function expired( int $until, int $now ): bool {
		return $until <= $now;
	}

	/**
	 * Whether the page changed since the AI read it (#128): if_modified is the "modified" of the
	 * last read; empty means "do not check". Pure.
	 */
	public static function changed( string $if_modified, string $modified ): bool {
		$if_modified = trim( $if_modified );
		if ( '' === $if_modified ) {
			return false;
		}
		$a = strtotime( str_replace( 'T', ' ', $if_modified ) );
		$b = strtotime( str_replace( 'T', ' ', $modified ) );
		return false === $a || false === $b ? $if_modified !== $modified : $a !== $b;
	}
}
