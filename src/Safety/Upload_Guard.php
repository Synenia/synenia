<?php
/**
 * The check of upload-media for every upload an AI makes (reopened #33, decision of Francesco of
 * 2026-11-28): through the media endpoint of WordPress, through the ability of another plugin
 * (elementor/upload-media reached with execute-ability) or through wp_upload_bits. During a
 * request of an AI (MCP, or an application password) a file the browser would run as a page of
 * the site (HTML, JavaScript, XSL, SVG or XML with a script) is refused, whatever the role and
 * with Synenia Pro too: it is served to anyone who has its address.
 */

namespace Synenia\Safety;

use Synenia\Modules\Gutenberg\Abilities\Upload_Media;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

final class Upload_Guard {

	public static function init(): void {
		add_filter( 'wp_handle_upload_prefilter', array( __CLASS__, 'prefilter' ) );
		add_filter( 'wp_handle_sideload_prefilter', array( __CLASS__, 'prefilter' ) );
		add_filter( 'wp_upload_bits', array( __CLASS__, 'bits' ) );
	}

	private static function from_ai(): bool {
		return \Synenia\Storage\Traffic::is_mcp() || \Synenia\Connection\Passwords::via_password();
	}

	/**
	 * The refusal for a file of $_FILES shape (name, tmp_name), or null. Reads at most the size
	 * upload-media takes, plus one byte. Pure but for reading the file.
	 *
	 * @param array $file name, tmp_name.
	 */
	public static function refusal_for_file( array $file ): ?string {
		$name = (string) ( $file['name'] ?? '' );
		$tmp  = (string) ( $file['tmp_name'] ?? '' );
		// MAX + 1 bytes: a markup file longer than MAX is refused by markup_script() (second round of #33).
		$data = '' !== $tmp && is_readable( $tmp ) ? (string) file_get_contents( $tmp, false, null, 0, Upload_Media::MAX + 1 ) : ''; // phpcs:ignore WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents
		return Upload_Media::refusal( $name, $data );
	}

	/**
	 * @param mixed $file The file of wp_handle_upload() or wp_handle_sideload().
	 * @return mixed
	 */
	public static function prefilter( $file ) {
		if ( ! is_array( $file ) || ! empty( $file['error'] ) || ! self::from_ai() ) {
			return $file;
		}
		$why = self::refusal_for_file( $file );
		if ( null !== $why ) {
			$file['error'] = $why;
		}
		return $file;
	}

	/**
	 * wp_upload_bits() stops when its filter returns something that is not an array: the
	 * message of the refusal.
	 *
	 * @param mixed $upload name, bits, time (wp_upload_bits()).
	 * @return mixed
	 */
	public static function bits( $upload ) {
		if ( ! is_array( $upload ) || ! self::from_ai() ) {
			return $upload;
		}
		$why = Upload_Media::refusal( (string) ( $upload['name'] ?? '' ), is_string( $upload['bits'] ?? null ) ? $upload['bits'] : '' );
		return null === $why ? $upload : $why;
	}
}
