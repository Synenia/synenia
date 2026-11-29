<?php
/**
 * Settings › Kit: the file that carries procedures, rules, snippets and plugin settings
 * from one site to another.
 */

namespace Synenia\Admin\Handlers;

use Synenia\Knowledge\Kit;
use Synenia\Kernel\Levels;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

final class Kit_Handler implements Handler {

	public static function actions(): array {
		return array(
			'kit_export' => 'handle_kit_export',
			'kit_import' => 'handle_kit_import',
		);
	}

	public static function messages(): array {
		return array(
			'kit_refused'  => array( __( 'Nothing done: the file is not a Synenia kit, or it holds none of the parts you chose.', 'synenia' ), true ),
			'kit_empty'    => array( __( 'Nothing to export: choose at least one part this site has.', 'synenia' ), true ),
			'kit_imported' => array( __( 'Kit imported.', 'synenia' ), false ),
		);
	}

	/** @return string[] The parts ticked in a form. */
	private static function parts( array $post ): array {
		$ticked = is_array( $post['parts'] ?? null ) ? array_map( 'sanitize_key', array_keys( array_filter( $post['parts'] ) ) ) : array();
		return array_values( array_intersect( Kit::PARTS, $ticked ) );
	}

	/** Downloads the chosen parts as one file. */
	public static function handle_kit_export( array $post ): string {
		$file = Kit::export( self::parts( $post ) );
		if ( array() === $file['parts'] ) {
			return 'kit_empty';
		}
		\Synenia\Storage\Call_Log::record_event( 'kit-exported', array( 'parts' => array_keys( $file['parts'] ) ) );
		nocache_headers();
		header( 'Content-Type: application/json; charset=utf-8' );
		header( 'Content-Disposition: attachment; filename="' . sanitize_file_name( 'synenia-kit-' . $file['site'] . '-' . gmdate( 'Y-m-d' ) . '.json' ) . '"' );
		echo wp_json_encode( $file, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES ); // phpcs:ignore
		exit;
	}

	/**
	 * Why this site may not import a kit, null when it may: the row "kit-import" of the table.
	 *
	 * @param array<string, string> $table Table of the levels.
	 * @param string                $site  Level of the site.
	 */
	public static function gate( array $table, string $site ): ?string {
		return Levels::allows_in( $table, $site, 'kit-import' ) ? null : 'pro_feature';
	}

	/** Brings the chosen parts of a kit file to this site. */
	public static function handle_kit_import( array $post ): string {
		$refused = self::gate( Levels::TABLE, Levels::site() );
		if ( null !== $refused ) {
			return $refused;
		}
		$json = is_string( $post['json'] ?? null ) ? $post['json'] : '';
		$path = isset( $_FILES['file']['tmp_name'] ) && is_string( $_FILES['file']['tmp_name'] ) ? $_FILES['file']['tmp_name'] : ''; // phpcs:ignore
		if ( '' !== $path && is_uploaded_file( $path ) ) {
			$json = filesize( $path ) <= Kit::FILE_MAX ? (string) file_get_contents( $path ) : ''; // phpcs:ignore
		}
		$result = Kit::import( $json, self::parts( $post ) );
		if ( is_string( $result ) ) {
			// An error of the add-on about the procedures of the kit is its own message ("code|numbers").
			return isset( \Synenia\Admin\Actions::messages()[ explode( '|', $result, 2 )[0] ] ) ? $result : 'kit_refused';
		}
		$added   = array_sum( array_column( $result, 'added' ) );
		$skipped = array_sum( array_column( $result, 'skipped' ) );
		return 'kit_imported|' . $added . '-' . $skipped;
	}
}
