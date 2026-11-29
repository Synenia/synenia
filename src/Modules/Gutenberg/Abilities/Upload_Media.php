<?php

namespace Synenia\Modules\Gutenberg\Abilities;

use Synenia\Journal\Target;
use Synenia\Kernel\Ability;
use Synenia\Kernel\Call;
use Synenia\Kernel\Risk;
use Synenia\Kernel\Schema;
use Synenia\Modules\Gutenberg\Rest;
use Synenia\Modules\Gutenberg\Site;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

final class Upload_Media extends Ability {

	/** Largest upload, in bytes. */
	const MAX = 10485760;

	/** Files a browser opens as a page of the site, or runs: never in the library (issue #33). */
	const PAGES = array( 'html', 'htm', 'shtml', 'xhtml', 'xht', 'mht', 'mhtml', 'js', 'mjs', 'hta', 'xsl', 'xslt' );

	/** Markup a browser reads as a document on the address of the site: only without a script. */
	const MARKUP = array( 'svg', 'svgz', 'xml' );

	public $name        = 'upload-media';
	public $label       = 'Upload media';
	public $description = 'Uploads an image or a file to the media library (base64, max 10 MB, file types allowed by WordPress; never HTML or JavaScript files, and SVG or XML only without scripts, whatever the role). For an image found on the web, download it yourself and send it here: then use the returned id and url in the image block (attrs id and url), so WordPress makes the smaller sizes and the page does not depend on another site. It shows on the site only once used in content. Not in the change journal.';
	public $category    = 'gutenberg';
	public $risk        = Risk::WRITE;
	public $capability  = 'upload_files';

	public function schema(): array {
		return Schema::object(
			array(
				'filename'    => array( 'type' => 'string', 'description' => 'File name with extension, e.g. logo.png' ),
				'data_base64' => array( 'type' => 'string' ),
				'alt_text'    => array( 'type' => 'string' ),
				'title'       => array( 'type' => 'string' ),
			),
			array( 'filename', 'data_base64' )
		);
	}

	/**
	 * The file it puts in the uploads folder and its bytes, for the Confirmation routine (null: not
	 * valid base64): by the name sent and by the name the media library stores (sanitize_file_name()),
	 * so the call asks if either would.
	 */
	public function written_files( Call $call ): array {
		$bytes = base64_decode( (string) ( $call->input['data_base64'] ?? '' ), true );
		$bytes = false === $bytes ? null : $bytes;
		$name  = (string) ( $call->input['filename'] ?? '' );
		$out   = array( $name => $bytes );
		if ( function_exists( 'sanitize_file_name' ) ) {
			$out[ (string) sanitize_file_name( $name ) ] = $bytes;
		}
		return $out;
	}

	public function authorize( array $input ): ?\WP_Error {
		$denied = parent::authorize( $input );
		if ( $denied ) {
			return $denied;
		}
		$bytes  = base64_decode( (string) ( $input['data_base64'] ?? '' ), true );
		$reason = self::refusal( (string) ( $input['filename'] ?? '' ), false === $bytes ? '' : $bytes );
		return null === $reason ? null : new \WP_Error( 'synenia_bad_type', $reason, array( 'status' => 403 ) );
	}

	/**
	 * Why this file must not go in the media library, or null. The library serves a file at an
	 * address of the site: an HTML page or a script there runs on the site for whoever opens it
	 * (stored XSS), even when the role may write HTML (unfiltered_html). Judged by the name sent
	 * and by the name the library stores. Pure (sanitize_file_name() when WordPress is loaded).
	 */
	public static function refusal( string $filename, string $bytes ): ?string {
		$names = array( $filename );
		if ( function_exists( 'sanitize_file_name' ) ) {
			$names[] = (string) sanitize_file_name( $filename );
		} else {
			$names[] = (string) preg_replace( '/[^A-Za-z0-9._-]/', '', $filename );
		}
		foreach ( $names as $name ) {
			$extension = strtolower( (string) pathinfo( rtrim( $name, ". \t" ), PATHINFO_EXTENSION ) );
			if ( in_array( $extension, self::PAGES, true ) ) {
				return 'A .' . $extension . ' file would be a page or a script served from this site: the media library does not take it. Build a page with the content tools instead. Nothing was uploaded.';
			}
			if ( in_array( $extension, self::MARKUP, true ) ) {
				$found = self::markup_script( $extension, $bytes );
				if ( null !== $found ) {
					return 'This .' . $extension . ' file holds ' . $found . ': the browser would run it on this site. Remove it and upload the file again. Nothing was uploaded.';
				}
			}
		}
		return null;
	}

	/**
	 * What in a markup file (SVG, SVGZ, XML) a browser would run, or null. Reopened #33: the
	 * text must be UTF-8 (UTF-16 with its zero bytes passed the patterns), a script element counts
	 * with any namespace prefix (s.v:script, é:script are names XML accepts), and an
	 * xml-stylesheet instruction is refused (an XSL sheet can make a script). Pure.
	 */
	public static function markup_script( string $extension, string $bytes ): ?string {
		$text = $bytes;
		if ( 'svgz' === $extension ) {
			$open = function_exists( 'gzdecode' ) ? @gzdecode( $bytes, 4 * self::MAX ) : false; // phpcs:ignore WordPress.PHP.NoSilencedErrors
			if ( false === $open ) {
				return 'compressed data that cannot be read';
			}
			$text = (string) $open;
		}
		if ( strlen( $text ) > self::MAX ) {
			return 'more than ' . (int) ( self::MAX / 1048576 ) . ' MB of markup, which this check does not read to the end';
		}
		if ( ! mb_check_encoding( $text, 'UTF-8' ) ) {
			return 'text that is not UTF-8 (UTF-16 or bytes of another kind), which this check cannot read';
		}
		// Second round of #33: UTF-16 without a byte order mark is valid UTF-8 with zero bytes, and
		// ISO-2022-JP hides words behind escape bytes. The browser follows the declared encoding.
		if ( false !== strpbrk( $text, "\x00\x1b" ) ) {
			return 'zero or escape bytes (text in another encoding), which this check cannot read';
		}
		if ( preg_match( '/<\?\s*xml\b[^>]*\bencoding\s*=\s*["\']?\s*([^"\'\s?>]+)/i', $text, $declared ) && 'utf-8' !== strtolower( $declared[1] ) && 'utf8' !== strtolower( $declared[1] ) ) {
			return 'the encoding ' . $declared[1] . ' (only UTF-8 is read by this check)';
		}
		if ( preg_match( '/<\?\s*xml-stylesheet\b/i', $text ) ) {
			return 'an xml-stylesheet instruction';
		}
		if ( preg_match( '/<\s*(?:[^\s<>\/!?:]+:)?script(?=[\s>\/])/iu', $text ) ) {
			return 'a script tag';
		}
		return \Synenia\Safety\Script_Guard::found( $text );
	}

	public function run( Call $call ) {
		$bytes = base64_decode( (string) $call->input['data_base64'], true );
		if ( false === $bytes || '' === $bytes ) {
			return new \WP_Error( 'synenia_bad_file', 'data_base64 is not valid base64.' );
		}
		if ( strlen( $bytes ) > self::MAX ) {
			return new \WP_Error( 'synenia_file_too_big', 'The file is over 10 MB.' );
		}
		$check = wp_check_filetype( (string) $call->input['filename'] );
		if ( empty( $check['type'] ) ) {
			return new \WP_Error( 'synenia_bad_type', 'This file type is not allowed by WordPress.' );
		}
		$item = Rest::upload( $bytes, (string) $call->input['filename'], $check['type'] );
		if ( is_wp_error( $item ) ) {
			return $item;
		}
		$extra = array_intersect_key( $call->input, array_flip( array( 'alt_text', 'title' ) ) );
		if ( $extra ) {
			$updated = Rest::request( 'POST', '/wp/v2/media/' . $item['id'], $extra );
			if ( ! is_wp_error( $updated ) ) {
				$item = $updated;
			}
		}
		return array(
			'id'         => (int) $item['id'],
			'url'        => $item['source_url'] ?? '',
			'mime_type'  => $item['mime_type'] ?? '',
			'alt_text'   => $item['alt_text'] ?? '',
			'media_type' => $item['media_type'] ?? '',
		);
	}
}
