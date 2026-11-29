<?php
/**
 * A value made safe for JSON output, to show it (an option, a meta value): objects become arrays
 * with their class name, resources a description, depth is limited.
 */

namespace Synenia\Output;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

final class Export {

	/**
	 * Makes a value safe for JSON output: objects become arrays with their class name,
	 * resources become a description, depth is limited.
	 *
	 * @param mixed $value Value.
	 * @param int   $depth Remaining depth.
	 * @return mixed
	 */
	public static function value( $value, int $depth = 6 ) {
		if ( is_resource( $value ) ) {
			return 'resource(' . get_resource_type( $value ) . ')';
		}
		if ( is_object( $value ) ) {
			if ( $value instanceof \WP_Error ) {
				return array(
					'__class' => 'WP_Error',
					'code'    => $value->get_error_code(),
					'message' => $value->get_error_message(),
					'data'    => self::value( $value->get_error_data(), $depth - 1 ),
				);
			}
			if ( $value instanceof \Closure ) {
				return 'Closure';
			}
			if ( $depth <= 0 ) {
				return 'object(' . get_class( $value ) . ')';
			}
			$out = array( '__class' => get_class( $value ) );
			foreach ( get_object_vars( $value ) as $k => $v ) {
				$out[ $k ] = self::value( $v, $depth - 1 );
			}
			return $out;
		}
		if ( is_array( $value ) ) {
			if ( $depth <= 0 ) {
				return 'array(' . count( $value ) . ')';
			}
			$out = array();
			foreach ( $value as $k => $v ) {
				$out[ $k ] = self::value( $v, $depth - 1 );
			}
			return $out;
		}
		if ( is_float( $value ) && ( is_nan( $value ) || is_infinite( $value ) ) ) {
			return (string) $value;
		}
		if ( is_string( $value ) && ! wp_check_invalid_utf8( $value ) && '' !== $value ) {
			return 'binary string (' . strlen( $value ) . ' bytes)';
		}
		return $value;
	}

}
