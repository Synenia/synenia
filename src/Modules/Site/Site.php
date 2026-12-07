<?php
/**
 * Site abilities that replace common WP-CLI commands: plugins, caches,
 * transients, rewrite rules. They work on shared hosting where exec is disabled.
 */

namespace Synenia\Modules\Site;


use WP_Error;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

final class Site {

	private static function load_plugin_api(): void {
		if ( ! function_exists( 'get_plugins' ) ) {
			require_once ABSPATH . 'wp-admin/includes/plugin.php';
		}
	}

	/** Plugins the agent must not switch off: it would lose its own connection. */
	public static function is_lifeline( string $file ): bool {
		return in_array( $file, array( plugin_basename( SYNENIA_FILE ), 'mcp-adapter/mcp-adapter.php' ), true );
	}

	public static function list_plugins(): array {
		self::load_plugin_api();
		$updates = get_site_transient( 'update_plugins' );
		$out     = array();
		foreach ( get_plugins() as $file => $data ) {
			$out[] = array(
				'file'             => $file,
				'name'             => $data['Name'],
				'version'          => $data['Version'],
				'active'           => is_plugin_active( $file ),
				'network_active'   => is_multisite() && is_plugin_active_for_network( $file ),
				'update_available' => isset( $updates->response[ $file ] ) ? $updates->response[ $file ]->new_version : null,
				'requires_plugins' => $data['RequiresPlugins'] ?? '',
			);
		}
		return array( 'plugins' => $out );
	}

	/** Accepts "folder/file.php" or just the folder slug. */
	public static function find_plugin( string $plugin ) {
		self::load_plugin_api();
		$all = get_plugins();
		if ( isset( $all[ $plugin ] ) ) {
			return $plugin;
		}
		foreach ( array_keys( $all ) as $file ) {
			if ( dirname( $file ) === $plugin || basename( $file, '.php' ) === $plugin ) {
				return $file;
			}
		}
		return new WP_Error( 'synenia_plugin_not_found', 'Plugin not found: ' . $plugin . '. Use synenia/list-plugins.' );
	}

	public static function activate( array $input ) {
		$file = self::find_plugin( (string) $input['plugin'] );
		if ( is_wp_error( $file ) ) {
			return $file;
		}
		if ( is_plugin_active( $file ) ) {
			return array( 'plugin' => $file, 'active' => true, 'changed' => false );
		}
		$result = activate_plugin( $file, '', ! empty( $input['network'] ) );
		if ( is_wp_error( $result ) ) {
			return $result;
		}
		return array( 'plugin' => $file, 'active' => is_plugin_active( $file ), 'changed' => true );
	}

	public static function deactivate( array $input ) {
		$file = self::find_plugin( (string) $input['plugin'] );
		if ( is_wp_error( $file ) ) {
			return $file;
		}
		if ( self::is_lifeline( $file ) ) {
			return new WP_Error( 'synenia_denied', 'Synenia and MCP Adapter keep this connection alive and cannot be deactivated from here. Ask the user to do it in wp-admin.' );
		}
		if ( ! is_plugin_active( $file ) ) {
			return array( 'plugin' => $file, 'active' => false, 'changed' => false );
		}
		deactivate_plugins( $file, false, ! empty( $input['network'] ) );
		return array( 'plugin' => $file, 'active' => is_plugin_active( $file ), 'changed' => true );
	}

	/** Fires the purge hook of a cache plugin; false when nothing listens to it. */
	private static function fire( string $hook ): bool {
		if ( ! has_action( $hook ) ) {
			return false;
		}
		do_action( $hook ); // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals
		return true;
	}

	/** @var bool A flush of Synenia is running: the listener of Elementor stays out of it. */
	private static $flushing = false;

	/** Page caches Synenia knows how to empty: label => call that says whether it did. */
	private static function page_caches(): array {
		return array(
			'LiteSpeed Cache'  => static fn() => self::fire( 'litespeed_purge_all' ),
			'WP Rocket'        => static fn() => function_exists( 'rocket_clean_domain' ) ? rocket_clean_domain() || true : false,
			'W3 Total Cache'   => static fn() => function_exists( 'w3tc_flush_all' ) ? w3tc_flush_all() || true : false,
			'WP Super Cache'   => static fn() => function_exists( 'wp_cache_clear_cache' ) ? wp_cache_clear_cache() || true : false,
			'WP Fastest Cache' => static fn() => isset( $GLOBALS['wp_fastest_cache'] ) && method_exists( $GLOBALS['wp_fastest_cache'], 'deleteCache' ) ? $GLOBALS['wp_fastest_cache']->deleteCache( true ) || true : false,
			'Autoptimize'      => static fn() => class_exists( 'autoptimizeCache' ) ? \autoptimizeCache::clearall() || true : false,
			'SiteGround'       => static fn() => function_exists( 'sg_cachepress_purge_cache' ) ? sg_cachepress_purge_cache() || true : false,
			'Breeze'           => static fn() => self::fire( 'breeze_clear_all_cache' ),
			'Cache Enabler'    => static fn() => class_exists( 'Cache_Enabler' ) && method_exists( 'Cache_Enabler', 'clear_complete_cache' ) ? \Cache_Enabler::clear_complete_cache() || true : false,
			'Hummingbird'      => static fn() => self::fire( 'wphb_clear_page_cache' ),
		);
	}

	/**
	 * Runs the calls in order; the labels that did something go in $done, the failures in $errors.
	 *
	 * @param array<string, callable> $calls
	 */
	private static function run_flushes( array $calls, array &$done, array &$errors ): void {
		foreach ( $calls as $label => $call ) {
			try {
				if ( $call() ) {
					$done[] = $label;
				}
			} catch ( \Throwable $e ) {
				$errors[ $label ] = $e->getMessage();
			}
		}
	}

	public static function flush_cache(): array {
		$done   = array();
		$errors = array();
		self::$flushing = true;

		wp_cache_flush();
		$done[] = 'object cache';

		// The CSS files of Elementor go first and the page caches after: a page cached in between
		// would link CSS files that are no longer there, and show without style.
		self::run_flushes(
			array(
				'Elementor CSS' => static fn() => class_exists( '\Elementor\Plugin' ) && isset( \Elementor\Plugin::$instance->files_manager ) ? \Elementor\Plugin::$instance->files_manager->clear_cache() || true : false,
			) + self::page_caches(),
			$done,
			$errors
		);
		self::$flushing = false;

		/**
		 * Fires when Synenia flushes caches, so modules and site code can add their own.
		 */
		do_action( 'synenia_flush_cache' );

		return array(
			'flushed' => $done,
			'errors'  => $errors,
			'note'    => 'Server or CDN caches (Varnish, Cloudflare, hosting panels) are not covered unless a plugin above manages them.',
		);
	}

	/**
	 * Elementor emptied its CSS files by itself (its database update does it when it ends, minutes
	 * after the plugin update; "Regenerate files" does it too): the pages in a page cache still link
	 * the old files. Empty the page caches, once per request.
	 */
	public static function after_elementor_css(): void {
		static $done = false;
		if ( self::$flushing || $done ) {
			return;
		}
		/**
		 * Lets site code keep the page caches when Elementor empties its CSS files.
		 *
		 * @param bool $flush Whether to empty the page caches.
		 */
		if ( ! apply_filters( 'synenia_flush_pages_after_elementor_css', true ) ) {
			return;
		}
		$done    = true;
		$flushed = array();
		$errors  = array();
		self::run_flushes( self::page_caches(), $flushed, $errors );
	}

	/** The scope of delete-transients: what scope says, name when names are sent without it. Pure. */
	public static function transients_scope( array $input ): string {
		$names = self::transient_names( $input );
		$scope = (string) ( $input['scope'] ?? ( $names ? 'name' : 'expired' ) );
		if ( $names && 'expired' === $scope ) {
			$scope = 'name'; // #121: a name sent means that transient, not the expired ones.
		}
		return $scope;
	}

	/** Deletes transients; scope all is confirmed before, by the Confirmation routine (Delete_Transients::live_change()). */
	public static function delete_transients( array $input ) {
		global $wpdb;
		$names = self::transient_names( $input );
		$scope = self::transients_scope( $input );

		if ( 'name' === $scope ) {
			if ( ! $names ) {
				return new WP_Error( 'synenia_bad_input', 'Pass name (or names) with scope name.' );
			}
			$out = array();
			foreach ( $names as $name ) {
				$out[ $name ] = delete_transient( $name ) || delete_site_transient( $name );
			}
			return 1 === count( $out )
				? array(
					'deleted' => reset( $out ),
					'name'    => (string) key( $out ),
				)
				: array( 'deleted' => $out );
		}
		if ( 'all' === $scope ) {
			$count = (int) $wpdb->query(
				$wpdb->prepare(
					"DELETE FROM {$wpdb->options} WHERE option_name LIKE %s OR option_name LIKE %s",
					$wpdb->esc_like( '_transient_' ) . '%',
					$wpdb->esc_like( '_site_transient_' ) . '%'
				)
			);
			wp_cache_flush();
			return array( 'deleted_rows' => $count );
		}
		$before = (int) $wpdb->get_var( "SELECT COUNT(*) FROM {$wpdb->options} WHERE option_name LIKE '\\_transient\\_timeout\\_%'" ); // phpcs:ignore
		delete_expired_transients( true );
		$after = (int) $wpdb->get_var( "SELECT COUNT(*) FROM {$wpdb->options} WHERE option_name LIKE '\\_transient\\_timeout\\_%'" ); // phpcs:ignore
		return array( 'deleted_expired' => max( 0, $before - $after ) );
	}

	/**
	 * The transients named in the input, without the prefixes of the options table (#121). Pure.
	 *
	 * @return string[]
	 */
	public static function transient_names( array $input ): array {
		$list = array_merge( array( (string) ( $input['name'] ?? '' ) ), array_map( 'strval', (array) ( $input['names'] ?? array() ) ) );
		$out  = array();
		foreach ( $list as $name ) {
			$name = (string) preg_replace( '/^_(site_)?transient_(timeout_)?/', '', trim( $name ) );
			if ( '' !== $name ) {
				$out[] = $name;
			}
		}
		return array_values( array_unique( $out ) );
	}

	public static function flush_rewrite( array $input ): array {
		flush_rewrite_rules( ! empty( $input['hard'] ) );
		return array(
			'flushed'   => true,
			'hard'      => ! empty( $input['hard'] ),
			'structure' => (string) get_option( 'permalink_structure' ),
		);
	}

	public static function plugin_property(): array {
		return array(
		'type'        => 'string',
		'description' => 'Plugin file ("akismet/akismet.php") or folder slug ("akismet").',
	);
	}

	/** Dry-run preview of activate-plugin and deactivate-plugin. */
	public static function plan( string $action, array $input ): array {
		$file = self::find_plugin( (string) ( $input['plugin'] ?? '' ) );
		if ( is_wp_error( $file ) ) {
			return array( 'action' => $action, 'would_fail' => $file->get_error_message() );
		}
		$plan = array(
			'action'       => $action,
			'plugin'       => $file,
			'active_now'   => is_plugin_active( $file ),
			'would_change' => ( 'activate' === $action ) !== is_plugin_active( $file ),
		);
		if ( 'deactivate' === $action && self::is_lifeline( $file ) ) {
			$plan['would_fail'] = 'Synenia and MCP Adapter cannot be deactivated from here.';
		}
		return $plan;
	}
}
