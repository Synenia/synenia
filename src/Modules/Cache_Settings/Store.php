<?php
/**
 * Where a cache plugin keeps its settings and how Synenia writes one of them through the plugin's
 * own API (#120). One per plugin: W3 Total Cache, LiteSpeed Cache, WP Rocket. The constants are
 * read by Fields and by the tests: name, settings that change, settings shown as they are.
 */

namespace Synenia\Modules\Cache_Settings;

use Synenia\Journal\Target;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

abstract class Store {

	/** Name of the plugin. */
	const NAME = '';

	/** Where the person changes the other settings in wp-admin. */
	const ADMIN = '';

	/** The settings Synenia changes: name => definition (see Fields). */
	const FIELDS = array();

	/** The settings shown as they are: name => why they stay in wp-admin. */
	const SHOWN = array();

	/** Whether the plugin and its API are loaded on this request. */
	abstract public function loaded(): bool;

	/**
	 * The current values of the settings in FIELDS and SHOWN, as the plugin gives them.
	 *
	 * @return array<string, mixed>
	 */
	abstract public function read(): array;

	/**
	 * Writes one setting through the plugin, so its own work runs (rules, files, clearing the cache).
	 *
	 * @param mixed $value Checked by Fields::value().
	 * @return true|\WP_Error
	 */
	abstract public function write( string $field, $value );

	/**
	 * What the change journal keeps before the change.
	 *
	 * @return Target[]
	 */
	abstract public function targets( string $field ): array;

	/**
	 * What is worth changing, from the values read. Pure.
	 *
	 * @param array $values read().
	 * @param bool  $shop   Whether WooCommerce is active.
	 * @return string[]
	 */
	public static function advice( array $values, bool $shop ): array {
		return array();
	}

	/** What to do after a change of this setting. */
	public function next( string $field, $value ): string {
		return 'Check with synenia/render-page twice on a page that the second visit comes from the cache (or synenia/cache-why).';
	}

	/**
	 * The functions of wp-admin the plugins use to write .htaccess and their files (get_home_path,
	 * insert_with_markers, WP_Filesystem): an MCP call is not a request of wp-admin, so they may
	 * not be loaded.
	 */
	protected static function admin_functions(): void {
		// Fixed paths, one by one: the package check of the Base allows only constant paths.
		if ( ! function_exists( 'get_home_path' ) ) {
			require_once ABSPATH . 'wp-admin/includes/file.php';
		}
		if ( ! function_exists( 'insert_with_markers' ) ) {
			require_once ABSPATH . 'wp-admin/includes/misc.php';
		}
		if ( ! function_exists( 'is_plugin_active' ) ) {
			require_once ABSPATH . 'wp-admin/includes/plugin.php';
		}
	}

	/**
	 * The .htaccess of the site, when there is one: the cache plugins write their rules in it.
	 *
	 * @return Target[]
	 */
	protected static function htaccess(): array {
		$file = ABSPATH . '.htaccess';
		return is_file( $file ) ? array( Target::file( $file ) ) : array();
	}
}
