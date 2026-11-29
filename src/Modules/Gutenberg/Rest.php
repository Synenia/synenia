<?php
/**
 * Internal REST requests: Gutenberg abilities go through the same routes as the block editor
 * (same permissions, validation and revisions).
 */

namespace Synenia\Modules\Gutenberg;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

final class Rest {

	/** @return array|\WP_Error Response data. */
	public static function request( string $method, string $route, array $params = array() ) {
		$request = new \WP_REST_Request( $method, $route );
		if ( 'GET' === $method ) {
			$request->set_query_params( $params );
		} else {
			$request->set_header( 'content-type', 'application/json' );
			$request->set_body( (string) wp_json_encode( $params ) );
		}
		return self::dispatch( $request );
	}

	/** @return array|\WP_Error Attachment data. */
	public static function upload( string $bytes, string $filename, string $mime ) {
		$request = new \WP_REST_Request( 'POST', '/wp/v2/media' );
		$request->set_header( 'content-type', $mime );
		$request->set_header( 'content-disposition', 'attachment; filename="' . sanitize_file_name( $filename ) . '"' );
		$request->set_body( $bytes );
		return self::dispatch( $request );
	}

	/** @var bool True while a Gutenberg ability dispatches its internal REST request. */
	public static $internal = false;

	private static function dispatch( \WP_REST_Request $request ) {
		self::$internal = true;
		try {
			$response = rest_do_request( $request );
		} finally {
			self::$internal = false;
		}
		if ( $response->is_error() ) {
			return $response->as_error();
		}
		return (array) rest_get_server()->response_to_data( $response, false );
	}
}
