<?php
/**
 * Installing and removing plugins and themes, translations, automatic updates. The rules (what blocks an install or a removal) are pure; the rest uses the upgraders of WordPress through Updates.
 */

namespace Synenia\Modules\Site;

use Synenia\Journal\Targets\Folder_Target;
use WP_Error;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

final class Maintenance {

	/** A plugin slug as WordPress.org writes it. Pure. */
	public static function slug_ok( string $slug ): bool {
		return 1 === preg_match( '/^[a-z0-9][a-z0-9-]{1,80}$/', $slug );
	}

	/**
	 * Whether a plugin or theme can be removed, or why not. Pure.
	 *
	 * @param string $kind 'plugin' or 'theme'.
	 * @param array  $state exists, active, lifeline, parent_of_active.
	 */
	public static function removal_blocker( string $kind, array $state ): ?WP_Error {
		$block = static fn( string $text ): WP_Error => new WP_Error( 'synenia_update_blocked', $text );
		if ( empty( $state['exists'] ) ) {
			return $block( 'This ' . $kind . ' is not installed.' );
		}
		if ( ! empty( $state['lifeline'] ) ) {
			return $block( 'Synenia and MCP Adapter cannot be removed from here.' );
		}
		if ( ! empty( $state['active'] ) ) {
			return $block( 'plugin' === $kind ? 'This plugin is active: deactivate it first (synenia/deactivate-plugin) and check the site.' : 'This theme is in use: it cannot be removed.' );
		}
		if ( ! empty( $state['parent_of_active'] ) ) {
			return $block( 'This theme is the parent of the theme in use: removing it would break the site.' );
		}
		return null;
	}

	/** The folder a WordPress.org plugin installs into. */
	public static function install_folder( string $slug ): string {
		return WP_PLUGIN_DIR . '/' . $slug;
	}

	public static function install_blocker( string $slug ): ?WP_Error {
		if ( ! self::slug_ok( $slug ) ) {
			return new WP_Error( 'synenia_bad_input', 'slug is the WordPress.org name of the plugin, e.g. "wp-mail-smtp".' );
		}
		if ( is_dir( self::install_folder( $slug ) ) ) {
			return new WP_Error( 'synenia_update_blocked', 'A plugin is already installed in the folder ' . $slug . '. Use synenia/update-plugin or synenia/activate-plugin.' );
		}
		return Updates::server_blocker( Updates::env() );
	}

	/** Installs a plugin from WordPress.org. It is left inactive. */
	public static function install_plugin( array $input ) {
		Updates::load_api();
		require_once ABSPATH . 'wp-admin/includes/plugin-install.php';
		$slug  = strtolower( trim( (string) ( $input['slug'] ?? '' ) ) );
		$block = self::install_blocker( $slug );
		if ( $block ) {
			return $block;
		}
		$info = plugins_api(
			'plugin_information',
			array(
				'slug'   => $slug,
				'fields' => array( 'sections' => false ),
			)
		);
		if ( is_wp_error( $info ) || empty( $info->download_link ) ) {
			return new WP_Error( 'synenia_plugin_not_found', 'WordPress.org has no plugin called ' . $slug . '. Paid plugins are installed by the user from wp-admin.' );
		}
		$requires = (string) ( $info->requires_php ?? '' );
		if ( '' !== $requires && version_compare( PHP_VERSION, $requires, '<' ) ) {
			return new WP_Error( 'synenia_update_blocked', 'This plugin needs PHP ' . $requires . '; this site runs ' . PHP_VERSION . '.' );
		}
		$result = Updates::run_upgrader( static fn( $skin ) => ( new \Plugin_Upgrader( $skin ) )->install( $info->download_link ) );
		wp_clean_plugins_cache( false );
		if ( is_wp_error( $result ) ) {
			return $result;
		}
		$file = Site::find_plugin( $slug );
		return array(
			'plugin'   => is_wp_error( $file ) ? $slug : $file,
			'name'     => (string) ( $info->name ?? $slug ),
			'version'  => (string) ( $info->version ?? '' ),
			'active'   => false,
			'messages' => $result,
			'note'     => 'Installed, not active. Activate it with synenia/activate-plugin.',
		);
	}

	/** Removes the folder of an inactive plugin. Its data in the database stays. */
	public static function delete_plugin( array $input ) {
		Updates::load_api();
		$file  = Site::find_plugin( (string) ( $input['plugin'] ?? '' ) );
		$state = is_wp_error( $file ) ? array( 'exists' => false ) : array(
			'exists'   => true,
			'active'   => is_plugin_active( $file ) || is_plugin_active_for_network( $file ),
			'lifeline' => Site::is_lifeline( $file ),
		);
		$block = self::removal_blocker( 'plugin', $state ) ?? Updates::server_blocker( Updates::env() );
		if ( $block ) {
			return $block;
		}
		$folder = Updates::plugin_folder( $file );
		$path   = null === $folder ? WP_PLUGIN_DIR . '/' . $file : $folder;
		$name   = (string) ( get_plugins()[ $file ]['Name'] ?? $file );
		$gone   = null === $folder ? @unlink( $path ) : Folder_Target::remove( $path ); // phpcs:ignore
		wp_clean_plugins_cache( false );
		if ( ! $gone ) {
			return new WP_Error( 'synenia_update_failed', 'The plugin files could not be removed.' );
		}
		return array(
			'plugin'  => $file,
			'name'    => $name,
			'removed' => true,
			'note'    => 'The files are gone. Options and tables the plugin created stay in the database: its own uninstall routine was not run, so undo brings back a working plugin.',
		);
	}

	/**
	 * Whether a theme is installed besides the one in use and its parent: the one WordPress can
	 * fall back to. Pure.
	 *
	 * @param string[] $installed Stylesheets of the installed themes.
	 */
	public static function has_fallback_theme( array $installed, string $stylesheet, string $template ): bool {
		return array() !== array_diff( $installed, array( $stylesheet, $template ) );
	}

	public static function delete_theme( array $input ) {
		Updates::load_api();
		$stylesheet = (string) ( $input['theme'] ?? '' );
		$theme      = wp_get_theme( $stylesheet );
		$state      = array(
			'exists'           => '' !== $stylesheet && $theme->exists(),
			'active'           => get_stylesheet() === $stylesheet,
			'parent_of_active' => get_template() === $stylesheet && get_stylesheet() !== $stylesheet,
		);
		$block = self::removal_blocker( 'theme', $state ) ?? Updates::server_blocker( Updates::env() );
		if ( $block ) {
			return $block;
		}
		$name = (string) $theme->get( 'Name' );
		if ( ! Folder_Target::remove( Updates::theme_folder( $stylesheet ) ) ) {
			return new WP_Error( 'synenia_update_failed', 'The theme files could not be removed.' );
		}
		wp_clean_themes_cache( false );
		return array(
			'theme'   => $stylesheet,
			'name'    => $name,
			'removed' => true,
		);
	}

	/** Updates every translation WordPress has a newer file for. */
	public static function update_translations() {
		Updates::load_api();
		$block = Updates::server_blocker( Updates::env() );
		if ( $block ) {
			return $block;
		}
		$pending = wp_get_translation_updates();
		if ( ! $pending ) {
			return array( 'updated' => 0, 'note' => 'Translations are up to date.' );
		}
		$result = Updates::run_upgrader( static fn( $skin ) => ( new \Language_Pack_Upgrader( $skin ) )->bulk_upgrade( $pending ) );
		if ( is_wp_error( $result ) ) {
			return $result;
		}
		return array(
			'updated'  => count( $pending ) - count( wp_get_translation_updates() ),
			'pending'  => count( wp_get_translation_updates() ),
			'messages' => array_slice( $result, -6 ),
		);
	}

	/** Options that hold the automatic update choices. */
	const AUTO_OPTIONS = array( 'auto_update_plugins', 'auto_update_themes', 'auto_update_core_minor', 'auto_update_core_major', 'auto_update_core_dev' );

	/** What updates by itself on this site, including what wp-config.php forces. */
	public static function auto_updates(): array {
		return array(
			'plugins'    => count( (array) get_site_option( 'auto_update_plugins', array() ) ),
			'themes'     => count( (array) get_site_option( 'auto_update_themes', array() ) ),
			'core_minor' => 'disabled' !== get_site_option( 'auto_update_core_minor', 'enabled' ),
			'core_major' => 'enabled' === get_site_option( 'auto_update_core_major', 'unset' ),
			'constants'  => array_filter(
				array(
					'AUTOMATIC_UPDATER_DISABLED' => defined( 'AUTOMATIC_UPDATER_DISABLED' ) ? AUTOMATIC_UPDATER_DISABLED : null,
					'WP_AUTO_UPDATE_CORE'        => defined( 'WP_AUTO_UPDATE_CORE' ) ? WP_AUTO_UPDATE_CORE : null,
				),
				static fn( $v ) => null !== $v
			),
		);
	}

	/**
	 * Turns automatic updates on or off. Only what is passed changes.
	 *
	 * @param array $input plugins, themes ('off' clears the lists), core_minor, core_major (booleans).
	 */
	public static function set_auto_updates( array $input ) {
		if ( isset( $input['plugins'] ) ) {
			if ( 'off' !== $input['plugins'] ) {
				return new WP_Error( 'synenia_bad_input', 'plugins can only be "off": automatic updates of single plugins are turned on by the user in wp-admin.' );
			}
			update_site_option( 'auto_update_plugins', array() );
		}
		if ( isset( $input['themes'] ) ) {
			if ( 'off' !== $input['themes'] ) {
				return new WP_Error( 'synenia_bad_input', 'themes can only be "off".' );
			}
			update_site_option( 'auto_update_themes', array() );
		}
		if ( array_key_exists( 'core_minor', $input ) ) {
			update_site_option( 'auto_update_core_minor', $input['core_minor'] ? 'enabled' : 'disabled' );
		}
		if ( array_key_exists( 'core_major', $input ) ) {
			update_site_option( 'auto_update_core_major', $input['core_major'] ? 'enabled' : 'disabled' );
		}
		return self::auto_updates() + array( 'note' => 'A constant in wp-config.php wins over these settings: see constants.' );
	}
}
