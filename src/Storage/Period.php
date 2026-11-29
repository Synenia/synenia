<?php
/**
 * Dates in the readings of the journal and of the call log: the AI asks in the time of the site,
 * the tables keep UTC.
 */

namespace Synenia\Storage;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

final class Period {

	/**
	 * A date of the site ("Y-m-d" or "Y-m-d H:i", also with seconds or a T) as UTC "Y-m-d H:i:s";
	 * null when empty or not a date. A day alone starts at 00:00:00, or ends at 23:59:59 for $end.
	 */
	public static function utc( string $text, bool $end ): ?string {
		$text = trim( $text );
		if ( ! preg_match( '/^(\d{4})-(\d{2})-(\d{2})(?:[ T]((\d{2}):(\d{2}))(:\d{2})?)?$/', $text, $m ) || ! checkdate( (int) $m[2], (int) $m[3], (int) $m[1] ) ) {
			return null;
		}
		if ( isset( $m[4] ) && ( (int) $m[5] > 23 || (int) $m[6] > 59 ) ) {
			return null;
		}
		$local = $m[1] . '-' . $m[2] . '-' . $m[3] . ' ' . ( isset( $m[4] ) ? $m[4] . ( $m[7] ?? ':00' ) : ( $end ? '23:59:59' : '00:00:00' ) );
		return get_gmt_from_date( $local );
	}

	/** A UTC time of a table in the time of the site, "Y-m-d H:i:s". */
	public static function local( string $utc ): string {
		return '' === $utc ? '' : (string) get_date_from_gmt( $utc );
	}

	/**
	 * since and until of an input as UTC filters, or an error for a date that is not one or an
	 * empty period.
	 *
	 * @return array|\WP_Error
	 */
	public static function filters( array $input ) {
		$out = array();
		foreach ( array( 'since' => false, 'until' => true ) as $key => $end ) {
			$text = trim( (string) ( $input[ $key ] ?? '' ) );
			if ( '' === $text ) {
				continue;
			}
			$utc = self::utc( $text, $end );
			if ( null === $utc ) {
				return new \WP_Error( 'synenia_bad_input', $key . ' is not a date: use "2026-11-16" or "2026-11-16 09:00", in the time of the site.' );
			}
			$out[ $key ] = $utc;
		}
		if ( isset( $out['since'], $out['until'] ) && $out['since'] >= $out['until'] ) {
			return new \WP_Error( 'synenia_bad_input', 'The period is empty: since is not before until.' );
		}
		return $out;
	}

	/** The schema of since and until. */
	public static function properties(): array {
		return array(
			'since' => array( 'type' => 'string', 'default' => '', 'description' => 'Start, in the time of the site: "2026-11-16" or "2026-11-16 09:00".' ),
			'until' => array( 'type' => 'string', 'default' => '', 'description' => 'End, in the time of the site, same formats (a day alone ends at 23:59:59).' ),
		);
	}
}
