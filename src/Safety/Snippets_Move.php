<?php
/**
 * Snippets run with Synenia Pro: the Base does not load the folder wp-content/synenia/snippets/.
 * When it finds snippets that are on (or in test) and no add-on loaded them, it says so to who
 * manages Synenia: on the pages of Synenia and on the dashboard (a notice that can be closed), in
 * the row of the plugin, once in the Log and to the AI (agent-context). Nothing is deleted,
 * renamed or switched off: with Synenia Pro they start again as they were, and the files can be
 * downloaded to move them into a mu-plugin.
 */

namespace Synenia\Safety;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

final class Snippets_Move {

	/** Fired by the add-on that loads the snippets (Synenia Pro), on every request. */
	const LOADED_BY_ADD_ON = 'synenia_snippets_loaded';

	/** The set of files the Log already heard about (a hash), so the event is written once. */
	const LOGGED_OPTION = 'synenia_snippets_not_loaded';

	/** The set of files a person closed the notice for (a hash), per user. */
	const DISMISSED_META = 'synenia_snippets_notice';

	public static function init(): void {
		add_action( 'admin_notices', array( __CLASS__, 'notice' ) );
		add_action( 'after_plugin_row_' . plugin_basename( SYNENIA_FILE ), array( __CLASS__, 'plugin_row' ) );
		add_action( 'admin_init', array( __CLASS__, 'log_once' ) );
	}

	/**
	 * The snippets that would run (on, or in test), from a list of files. Pure.
	 *
	 * @param array[] $files Snippet_Files::files().
	 * @return string[] Their file names.
	 */
	public static function running( array $files ): array {
		$names = array();
		foreach ( $files as $file ) {
			if ( in_array( $file['state'] ?? '', array( 'on', 'test' ), true ) ) {
				$names[] = (string) $file['file'];
			}
		}
		return $names;
	}

	/** @return string[] The snippets that are on and that nobody loads on this site: none when an add-on loads them. */
	public static function affected(): array {
		if ( did_action( self::LOADED_BY_ADD_ON ) ) {
			return array();
		}
		return self::running( Snippet_Files::files() );
	}

	/**
	 * The sentence, for people. Pure.
	 *
	 * @param int         $count       How many snippets.
	 * @param string|null $pro_version The version of an active Synenia Pro, or null: a Pro older than
	 *                                 the one that loads the snippets must be updated, not bought.
	 */
	public static function sentence( int $count, ?string $pro_version = null ): string {
		/* translators: %d: number of snippets. */
		$first = sprintf( _n( '%d snippet is no longer loaded.', '%d snippets are no longer loaded.', $count, 'synenia' ), $count );
		if ( \Synenia\Admin\Pro_Notice::pro_too_old( $pro_version ) ) {
			return $first . ' ' . __( 'They are still in wp-content/synenia/snippets/. Update Synenia Pro: the new version loads them again as before.', 'synenia' );
		}
		return $first . ' ' . __( 'They are still in wp-content/synenia/snippets/. With Synenia Pro they start again as before; or move them into a mu-plugin.', 'synenia' );
	}

	/** The key of a set of files, for "already logged" and "closed". Pure. */
	public static function key( array $names ): string {
		return md5( implode( "\n", $names ) );
	}

	/** On the pages of Synenia and on the dashboard: which files, the download, and a button to close it. */
	public static function notice(): void {
		$page   = isset( $_GET['page'] ) ? sanitize_key( wp_unslash( $_GET['page'] ) ) : ''; // phpcs:ignore
		$screen = function_exists( 'get_current_screen' ) ? get_current_screen() : null;
		if ( 0 !== strpos( $page, 'synenia' ) && ! ( $screen && 'dashboard' === $screen->id ) ) {
			return;
		}
		if ( ! current_user_can( 'manage_options' ) ) {
			return;
		}
		$names = self::affected();
		if ( ! $names || self::key( $names ) === get_user_meta( get_current_user_id(), self::DISMISSED_META, true ) ) {
			return;
		}
		echo '<div class="notice notice-warning"><p><strong>' . esc_html( self::sentence( count( $names ), defined( 'SYNENIA_PRO_VERSION' ) ? (string) constant( 'SYNENIA_PRO_VERSION' ) : null ) ) . '</strong></p>';
		echo '<p>' . implode( ' ', array_map( static fn( $name ) => '<code>' . esc_html( $name ) . '</code>', $names ) ) . '</p>'; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- each name escaped.
		echo '<p>' . \Synenia\Admin\Layout::button_form( 'snippets_download', __( 'Download the snippets', 'synenia' ) ) . ' ' . \Synenia\Admin\Layout::button_form( 'snippets_notice_close', __( 'Close', 'synenia' ), 'button-link' ) . '</p></div>'; // phpcs:ignore
	}

	/** Closes the notice for this person, for this set of files: a new file shows it again. */
	public static function close(): void {
		$names = self::affected();
		if ( $names ) {
			update_user_meta( get_current_user_id(), self::DISMISSED_META, self::key( $names ) );
		}
	}

	/**
	 * In the list of plugins, under Synenia.
	 *
	 * @param string $file The plugin of the row.
	 */
	public static function plugin_row( $file ): void {
		if ( ! current_user_can( 'manage_options' ) ) {
			return;
		}
		$names = self::affected();
		if ( ! $names ) {
			return;
		}
		echo '<tr class="plugin-update-tr active"><td colspan="4" class="plugin-update colspanchange"><div class="update-message notice inline notice-warning notice-alt"><p>' . esc_html( self::sentence( count( $names ), defined( 'SYNENIA_PRO_VERSION' ) ? (string) constant( 'SYNENIA_PRO_VERSION' ) : null ) ) . '</p></div></td></tr>';
	}

	/** Writes the event in the Log once for a set of files (a new file writes it again). */
	public static function log_once(): void {
		$names = self::affected();
		if ( ! $names ) {
			return;
		}
		$key = self::key( $names );
		if ( get_option( self::LOGGED_OPTION ) === $key ) {
			return;
		}
		update_option( self::LOGGED_OPTION, $key, false );
		\Synenia\Storage\Call_Log::record_event( 'snippets-not-loaded', array( 'files' => implode( ', ', $names ) ) );
	}

	/** For agent-context: "N files not loaded", with the names, or null. */
	public static function for_context(): ?string {
		$names = self::affected();
		return $names ? count( $names ) . ' files not loaded (' . implode( ', ', $names ) . '): snippets run with Synenia Pro. Nothing was deleted. Tell the user.' : null;
	}

	/**
	 * Sends the snippet files as one ZIP (every state). False when there is nothing to send or
	 * the server cannot make a ZIP.
	 */
	public static function download(): bool {
		$dir   = Snippet_Files::path();
		$files = array();
		foreach ( Snippet_Files::files() as $file ) {
			$path = $dir . '/' . $file['file'];
			if ( is_file( $path ) && is_readable( $path ) ) {
				$files[ $file['file'] ] = $path;
			}
		}
		if ( ! $files || ! class_exists( '\ZipArchive' ) ) {
			return false;
		}
		$zip_file = wp_tempnam( 'synenia-snippets.zip' );
		$zip      = new \ZipArchive();
		if ( true !== $zip->open( $zip_file, \ZipArchive::CREATE | \ZipArchive::OVERWRITE ) ) {
			return false;
		}
		foreach ( $files as $name => $path ) {
			$zip->addFile( $path, 'synenia-snippets/' . $name );
		}
		$zip->close();
		nocache_headers();
		header( 'Content-Type: application/zip' );
		header( 'Content-Disposition: attachment; filename="' . sanitize_file_name( 'synenia-snippets-' . wp_parse_url( home_url(), PHP_URL_HOST ) . '-' . gmdate( 'Y-m-d' ) . '.zip' ) . '"' );
		header( 'Content-Length: ' . (int) filesize( $zip_file ) );
		readfile( $zip_file ); // phpcs:ignore
		@unlink( $zip_file ); // phpcs:ignore
		exit;
	}
}
