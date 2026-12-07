<?php
/**
 * One redirect of Rank Math in the change journal (#105): the whole row of its table, read and
 * put back as it was. Id "id:<n>" for a redirect that exists, "src:<comparison>:<path>" for one
 * that is being created (it has no id yet: it is found by its first source).
 */

namespace Synenia\Modules\Rank_Math;

use Synenia\Journal\Target;
use Synenia\Journal\Target_Type;
use WP_Error;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

final class Redirect_Target implements Target_Type {

	const TYPE = 'rank-math-redirect';

	/**
	 * Columns kept and put back. The visits (hits, last_accessed) are left out: Rank Math counts
	 * them on every visit, and they would make every visited redirect look changed after its change.
	 */
	const COLUMNS = array( 'id', 'sources', 'url_to', 'header_code', 'status', 'created', 'updated' );

	public static function of_id( int $id ): Target {
		return new Target( self::TYPE, 'id:' . $id );
	}

	public static function of_source( string $comparison, string $path ): Target {
		return new Target( self::TYPE, 'src:' . $comparison . ':' . $path );
	}

	public function type(): string {
		return self::TYPE;
	}

	private function find( string $id ): ?array {
		if ( 0 === strpos( $id, 'id:' ) ) {
			return Redirects::row( (int) substr( $id, 3 ) );
		}
		$parts = explode( ':', $id, 3 );
		return 3 === count( $parts ) ? Redirects::row_by_source( $parts[1], $parts[2] ) : null;
	}

	public function snapshot( string $id ): ?array {
		$row = $this->find( $id );
		return null === $row ? null : array_intersect_key( $row, array_flip( self::COLUMNS ) );
	}

	public function restore( string $id, ?array $state ) {
		global $wpdb;
		$now = $this->find( $id );
		if ( null === $state ) {
			if ( null !== $now ) {
				$wpdb->delete( Redirects::table(), array( 'id' => (int) $now['id'] ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery
				Redirects::purge( (int) $now['id'] );
			}
			return true;
		}
		$row = array_intersect_key( $state, array_flip( self::COLUMNS ) );
		$key = (int) ( $row['id'] ?? 0 );
		$ok  = null !== Redirects::row( $key )
			? false !== $wpdb->update( Redirects::table(), $row, array( 'id' => $key ) ) // phpcs:ignore WordPress.DB.DirectDatabaseQuery
			: false !== $wpdb->insert( Redirects::table(), $row ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery
		Redirects::purge( $key );
		return $ok ? true : new WP_Error( 'synenia_restore_failed', 'Could not put back the redirect ' . $key . ': ' . $wpdb->last_error );
	}

	public function label( string $id ): string {
		return 'Rank Math redirect ' . ( 0 === strpos( $id, 'id:' ) ? '#' . substr( $id, 3 ) : substr( (string) strrchr( $id, ':' ), 1 ) );
	}

	public function runs_php( string $id ): bool {
		return false;
	}
}
