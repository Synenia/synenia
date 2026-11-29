<?php
/**
 * The pieces of HTML the pages of the back end share: a paragraph of explanation, the opening
 * of a table, a notice, a date, a size. Each returns the HTML already escaped, so a page writes
 * what it shows and not how it is marked up.
 */

namespace Synenia\Admin;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

final class View {

	/**
	 * A paragraph of explanation in the muted colour.
	 *
	 * @param string $text Plain text.
	 * @param string $help More, behind the question mark ('' for none).
	 * @param string $icon Dashicon before the text, without the "dashicons-" prefix ('' for none).
	 */
	public static function muted( string $text, string $help = '', string $icon = '' ): string {
		$mark = '' !== $icon ? '<span class="dashicons dashicons-' . esc_attr( $icon ) . '" aria-hidden="true"></span> ' : '';
		return '<p class="synenia-muted">' . $mark . esc_html( $text ) . ( '' !== $help ? Layout::help( $help ) : '' ) . '</p>';
	}

	/**
	 * Opens a table with its header row. Close it with table_close().
	 *
	 * @param string[] $headers Column titles, plain text ('' for a column without a title).
	 */
	public static function table_open( array $headers ): string {
		$html = '<table class="synenia-table"><thead><tr>';
		foreach ( $headers as $header ) {
			$html .= '<th>' . esc_html( (string) $header ) . '</th>';
		}
		return $html . '</tr></thead><tbody>';
	}

	public static function table_close(): string {
		return '</tbody></table>';
	}

	/**
	 * A notice box.
	 *
	 * @param string $text  Plain text.
	 * @param string $kind  ok, warn or error.
	 * @param string $after HTML to put after the paragraph (a button), already escaped.
	 */
	public static function notice( string $text, string $kind = 'ok', string $after = '' ): string {
		$kind = in_array( $kind, array( 'ok', 'warn', 'error' ), true ) ? $kind : 'ok';
		return '<div class="synenia-notice is-' . $kind . '"><p>' . esc_html( $text ) . '</p>' . $after . '</div>';
	}

	/** Date and time in the format of the site. */
	public static function datetime( int $time ): string {
		return (string) wp_date( get_option( 'date_format' ) . ' ' . get_option( 'time_format' ), $time );
	}

	/** A size in bytes as a person reads it. */
	public static function size( int $bytes ): string {
		return (string) ( size_format( $bytes ) ?: '0 B' );
	}
}
