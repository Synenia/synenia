<?php
/**
 * Updates of Synenia from synenia.com, through WordPress's own mechanism: the "Update URI" header
 * of synenia.php sends the check for this plugin to update_plugins_synenia.com instead of
 * wordpress.org. WordPress (and MainWP, which reads the same list) then shows and installs the
 * update like any other.
 *
 * What travels: one GET of https://synenia.com/downloads/latest.json, a static file, with a
 * user agent that names Synenia and its version only. No site address, license or content. The
 * answer is kept for 6 hours; when synenia.com does not answer, nothing is offered.
 *
 * What is checked: the manifest must be signed by a key the plugin trusts (Release::read), and
 * the ZIP WordPress downloads must have the SHA-256 the signed manifest names, or the update
 * stops before anything is installed.
 *
 * Test channel (beta): on a site with Synenia Pro and the key of the test channel, the add-on gets
 * from the Hub a token of the Base too and hands it over with the synenia_update_channel_token
 * filter. The Base checks it with its own keys and offers the newer of that and the official
 * release. The Base sends nothing more on its own: without the add-on, or without the key, nothing
 * changes. Any plugin can answer the filter; it opens nothing, since only a token signed by a key
 * of trust.php is taken.
 *
 * Synenia Pro has the same "Update URI", so its check and its download pass through the same two
 * filters: this updater answers only for the file of Synenia and checks only a ZIP of Synenia
 * (Release::is_package); the add-on has its own updater for its own file and ZIP.
 */

namespace Synenia\Update;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

final class Updater {

	const HOST     = 'synenia.com';
	const MANIFEST = 'https://synenia.com/downloads/latest.json';
	const CACHE    = 'synenia_update_release';
	const TTL      = 6 * HOUR_IN_SECONDS;
	const TTL_FAIL = HOUR_IN_SECONDS;

	/** Filter through which the add-on hands over the token of the Base from the test channel. */
	const CHANNEL_FILTER = 'synenia_update_channel_token';

	public static function init(): void {
		if ( defined( 'SYNENIA_UPDATES_OFF' ) && SYNENIA_UPDATES_OFF ) {
			return;
		}
		add_filter( 'update_plugins_' . self::HOST, array( __CLASS__, 'offer' ), 10, 3 );
		add_filter( 'upgrader_pre_download', array( __CLASS__, 'download' ), 10, 3 );
	}

	/** Where the manifest is read: SYNENIA_UPDATE_MANIFEST points the lab at a local file. */
	public static function manifest_url(): string {
		return defined( 'SYNENIA_UPDATE_MANIFEST' ) && is_string( SYNENIA_UPDATE_MANIFEST ) && '' !== SYNENIA_UPDATE_MANIFEST ? SYNENIA_UPDATE_MANIFEST : self::MANIFEST;
	}

	/**
	 * The update WordPress shows for Synenia (it compares the versions itself).
	 *
	 * @param mixed  $update      What another filter returned, or false.
	 * @param array  $plugin_data Plugin headers.
	 * @param string $plugin_file Plugin file, relative to the plugins folder.
	 * @return mixed
	 */
	public static function offer( $update, $plugin_data, $plugin_file ) {
		if ( false !== $update || plugin_basename( SYNENIA_FILE ) !== $plugin_file ) {
			return $update;
		}
		$release = self::offered();
		return null === $release ? $update : self::entry( $release, $plugin_file );
	}

	/**
	 * The entry of update_plugins_{hostname}. Pure.
	 *
	 * @param array  $release     Release::clean().
	 * @param string $plugin_file Plugin file.
	 */
	public static function entry( array $release, string $plugin_file ): array {
		return array(
			'id'           => 'https://' . self::HOST . '/',
			'slug'         => dirname( $plugin_file ),
			'plugin'       => $plugin_file,
			'version'      => $release['version'],
			'url'          => 'https://' . self::HOST . '/changelog/',
			'package'      => $release['package'],
			'requires'     => $release['requires'],
			'requires_php' => $release['requires_php'],
		);
	}

	/**
	 * Downloads the ZIP of Synenia and checks its SHA-256 before WordPress unpacks it. Any other
	 * package (Synenia Pro's included) goes on as usual; a ZIP of Synenia that is not the one of
	 * the signed manifest is stopped.
	 *
	 * @param mixed  $reply   False, or what another filter decided.
	 * @param string $package The URL WordPress is about to download.
	 * @return mixed A local file, a WP_Error, or $reply.
	 */
	public static function download( $reply, $package, $upgrader = null ) {
		unset( $upgrader );
		if ( false !== $reply || ! is_string( $package ) || ! Release::is_package( $package ) ) {
			return $reply;
		}
		$release = self::offered();
		if ( null === $release || $release['package'] !== $package ) {
			return new \WP_Error( 'synenia_update_unknown', __( 'This Synenia package is not the one synenia.com announces: the update was stopped.', 'synenia' ) );
		}
		if ( ! function_exists( 'download_url' ) ) {
			require_once ABSPATH . 'wp-admin/includes/file.php';
		}
		$file = download_url( $package, 300 );
		if ( is_wp_error( $file ) ) {
			return $file;
		}
		if ( ! Release::matches( (string) $file, $release['sha256'] ) ) {
			wp_delete_file( (string) $file );
			return new \WP_Error( 'synenia_update_hash', __( 'The downloaded Synenia package does not match the signed release of synenia.com: the update was stopped and nothing was installed.', 'synenia' ) );
		}
		return $file;
	}

	/** What this site is offered: the newer of the official release and the one of the test channel. */
	public static function offered(): ?array {
		return self::newest( self::release(), self::channel_release( Keys::public_keys() ) );
	}

	/**
	 * The release of the test channel the add-on handed over, checked with these keys; null when
	 * there is none or it does not verify.
	 *
	 * @param string[] $keys Trusted public keys.
	 */
	public static function channel_release( array $keys ): ?array {
		$token = apply_filters( self::CHANNEL_FILTER, '' );
		return is_string( $token ) && '' !== $token ? Release::read_token( $token, $keys, true ) : null;
	}

	/** The newer of two releases (either may be missing). Pure. */
	public static function newest( ?array $a, ?array $b ): ?array {
		if ( null === $a || null === $b ) {
			return $a ?? $b;
		}
		return version_compare( (string) $b['version'], (string) $a['version'], '>' ) ? $b : $a;
	}

	/** Drops the cached answer: the next check asks synenia.com again. */
	public static function forget(): void {
		delete_site_transient( self::CACHE );
	}

	/** The official release announced now, from the cache or from synenia.com; null when there is none. */
	public static function release(): ?array {
		$cached = get_site_transient( self::CACHE );
		if ( is_array( $cached ) ) {
			return array() === $cached ? null : $cached;
		}
		$response = wp_remote_get(
			self::manifest_url(),
			array(
				'timeout'     => 5,
				'redirection' => 1,
				// Not the default "WordPress/x; https://site": the address of the site stays home.
				'user-agent'  => 'Synenia/' . SYNENIA_VERSION,
			)
		);
		$body    = is_wp_error( $response ) || 200 !== (int) wp_remote_retrieve_response_code( $response ) ? '' : (string) wp_remote_retrieve_body( $response );
		$release = '' === $body ? null : Release::read( $body, Keys::public_keys() );
		set_site_transient( self::CACHE, null === $release ? array() : $release, null === $release ? self::TTL_FAIL : self::TTL );
		return $release;
	}
}
