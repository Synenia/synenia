<?php
/**
 * Updates of plugins, themes and WordPress core: what is available, what stops one, and the
 * update itself through WordPress's own upgraders. The journal keeps a copy of the folder, the
 * pipeline checks the site before and after. The database is never put back.
 *
 * Installing, removing, translations and automatic updates are in Maintenance.
 */

namespace Synenia\Modules\Site;

use Synenia\Journal\Targets\Folder_Target;
use WP_Error;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

final class Updates {

	const NOTE = 'Undo restores the files only, not the database.';

	/**
	 * What WordPress knows about available updates. Pure: it gets the update transients already read.
	 *
	 * @param mixed $core    Transient update_core.
	 * @param mixed $plugins Transient update_plugins.
	 * @param mixed $themes  Transient update_themes.
	 * @param array $installed_plugins File => data (Name, Version).
	 * @param array $installed_themes  Stylesheet => array( name, version ).
	 * @param array $env     current_core, php, active_plugins, stylesheet, template, auto_update_plugins.
	 */
	public static function summary( $core, $plugins, $themes, array $installed_plugins, array $installed_themes, array $env = array() ): array {
		$php     = (string) ( $env['php'] ?? PHP_VERSION );
		$current = (string) ( $env['current_core'] ?? '' );
		$active  = (array) ( $env['active_plugins'] ?? array() );
		$auto    = (array) ( $env['auto_update_plugins'] ?? array() );

		$available = null;
		foreach ( (array) ( is_object( $core ) ? ( $core->updates ?? array() ) : array() ) as $offer ) {
			$version = is_object( $offer ) ? (string) ( $offer->version ?? ( $offer->current ?? '' ) ) : '';
			if ( is_object( $offer ) && 'upgrade' === ( $offer->response ?? '' ) && '' !== $version && version_compare( $version, $current, '>' ) ) {
				// Prefer the closest one: an update inside the current series before a new series.
				if ( null === $available || ( self::same_series( $version, $current ) && ! self::same_series( $available, $current ) ) || ( self::same_series( $version, $current ) === self::same_series( $available, $current ) && version_compare( $version, $available, '>' ) ) ) {
					$available = $version;
				}
			}
		}

		$plugin_rows = array();
		$queue       = array();
		foreach ( array_keys( (array) ( is_object( $plugins ) ? ( $plugins->response ?? array() ) : array() ) ) as $file ) {
			$queue[ self::slug( (string) $file ) ] = (string) $file;
		}
		$needs = (array) ( $env['needs'] ?? array() );
		foreach ( (array) ( is_object( $plugins ) ? ( $plugins->response ?? array() ) : array() ) as $file => $offer ) {
			$offer = (object) $offer;
			$data  = (array) ( $installed_plugins[ $file ] ?? array() );
			if ( ! $data ) {
				continue;
			}
			$requires      = (string) ( $offer->requires_php ?? '' );
			$plugin_rows[] = array(
				'plugin'       => (string) $file,
				'name'         => (string) ( $data['Name'] ?? $file ),
				'current'      => (string) ( $data['Version'] ?? '' ),
				'available'    => (string) ( $offer->new_version ?? '' ),
				'package'      => ! empty( $offer->package ),
				'requires_php' => $requires,
				'php_ok'       => '' === $requires || version_compare( $php, $requires, '>=' ),
				'active'       => in_array( $file, $active, true ),
				'auto_update'  => in_array( $file, $auto, true ),
			);
			// #29: the plugins in the queue this one needs: update them first.
			$need  = (array) ( $needs[ $file ] ?? array() );
			$after = array();
			foreach ( array_unique( array_merge( (array) ( $need['plugins'] ?? array() ), array_keys( (array) ( $need['min'] ?? array() ) ) ) ) as $slug ) {
				if ( isset( $queue[ $slug ] ) && $queue[ $slug ] !== $file ) {
					$after[] = $queue[ $slug ];
				}
			}
			if ( $after ) {
				$plugin_rows[ count( $plugin_rows ) - 1 ]['update_after'] = $after;
			}
		}

		$theme_rows = array();
		foreach ( (array) ( is_object( $themes ) ? ( $themes->response ?? array() ) : array() ) as $stylesheet => $offer ) {
			$offer = (array) $offer;
			$data  = (array) ( $installed_themes[ $stylesheet ] ?? array() );
			if ( ! $data ) {
				continue;
			}
			$theme_rows[] = array(
				'theme'               => (string) $stylesheet,
				'name'                => (string) ( $data['name'] ?? $stylesheet ),
				'current'             => (string) ( $data['version'] ?? '' ),
				'available'           => (string) ( $offer['new_version'] ?? '' ),
				'package'             => ! empty( $offer['package'] ),
				'active'              => ( $env['stylesheet'] ?? '' ) === $stylesheet,
				'is_parent_of_active' => ( $env['template'] ?? '' ) === $stylesheet && ( $env['stylesheet'] ?? '' ) !== $stylesheet,
			);
		}

		$translations = 0;
		foreach ( array( $core, $plugins, $themes ) as $transient ) {
			$translations += is_object( $transient ) && is_array( $transient->translations ?? null ) ? count( $transient->translations ) : 0;
		}

		$checked = is_object( $plugins ) ? (int) ( $plugins->last_checked ?? 0 ) : 0;
		return array(
			'checked_at'   => $checked > 0 ? gmdate( 'c', $checked ) : null,
			'core'         => array(
				'current'   => $current,
				'available' => $available,
				'minor'     => null !== $available && self::same_series( $available, $current ),
			),
			'plugins'      => $plugin_rows,
			'themes'       => $theme_rows,
			'translations' => $translations,
		);
	}

	/** Headers by which a plugin says it needs another plugin at a minimum version (#29). */
	const MIN_HEADERS = array(
		'woocommerce' => 'WC requires at least',
		'elementor'   => 'Elementor requires at least',
	);

	/** The folder of a plugin as WordPress.org names it (hello.php for a single file: hello). Pure. */
	public static function slug( string $file ): string {
		return false === strpos( $file, '/' ) ? (string) preg_replace( '/\.php$/', '', $file ) : dirname( $file );
	}

	/**
	 * What a version of a plugin needs from other plugins, read from the header of its main file:
	 * Requires Plugins (slugs) and the minimum versions of WooCommerce and Elementor. Pure.
	 *
	 * @return array{plugins: string[], min: array<string, string>}
	 */
	public static function needs_from_header( string $text ): array {
		$head  = str_replace( "\r", "\n", substr( $text, 0, 8192 ) );
		$value = static function ( string $field ) use ( $head ): string {
			return preg_match( '/^[ \t\/*#@]*' . preg_quote( $field, '/' ) . ':(.*)$/mi', $head, $m ) ? trim( (string) preg_replace( '/\s*(?:\*\/|\?>).*/', '', $m[1] ) ) : '';
		};
		$plugins = array_values( array_filter( array_map( 'trim', explode( ',', strtolower( $value( 'Requires Plugins' ) ) ) ) ) );
		$min     = array();
		foreach ( self::MIN_HEADERS as $slug => $field ) {
			$version = $value( $field );
			if ( '' !== $version && preg_match( '/^\d+(\.\d+)*$/', $version ) ) {
				$min[ $slug ] = $version;
			}
		}
		return array(
			'plugins' => $plugins,
			'min'     => $min,
		);
	}

	/**
	 * What stops a version that needs other plugins (#29): a required plugin missing or off, or at a
	 * version lower than the minimum; with the update to do first when it is in the queue. Pure.
	 *
	 * A plugin that is off does not need its plugins on (#108): WordPress checks them when it is
	 * switched on, and the update of a plugin that is off changes nothing on the site.
	 *
	 * @param array $needs     needs_from_header().
	 * @param array $installed Slug => name, version, active.
	 * @param array $queue     Slug => version available.
	 * @param bool  $active    Whether the plugin updated is switched on.
	 * @return string[]
	 */
	public static function dependency_problems( array $needs, array $installed, array $queue, bool $active = true ): array {
		$out = array();
		if ( ! $active ) {
			return $out;
		}
		foreach ( (array) ( $needs['plugins'] ?? array() ) as $slug ) {
			$have = $installed[ $slug ] ?? null;
			if ( null === $have ) {
				$out[] = 'The new version needs the plugin ' . $slug . ', which is not installed on this site.';
			} elseif ( empty( $have['active'] ) ) {
				$out[] = 'The new version needs ' . $have['name'] . ' switched on; it is off on this site.';
			}
		}
		foreach ( (array) ( $needs['min'] ?? array() ) as $slug => $min ) {
			$have = $installed[ $slug ] ?? null;
			if ( null === $have || empty( $have['active'] ) || version_compare( (string) $have['version'], (string) $min, '>=' ) ) {
				continue;
			}
			$first = isset( $queue[ $slug ] ) && version_compare( (string) $queue[ $slug ], (string) $min, '>=' ) ? ': update ' . $have['name'] . ' first (' . $queue[ $slug ] . ' is available)' : '';
			$out[] = 'The new version needs ' . $have['name'] . ' ' . $min . ' or higher; this site has ' . $have['version'] . $first . '.';
		}
		return $out;
	}

	/** Whether two versions are in the same series: 7.1.4 and 7.1.5 are, 7.1.4 and 7.2 are not. */
	public static function same_series( string $a, string $b ): bool {
		$series = static fn( string $v ): string => implode( '.', array_slice( array_pad( explode( '.', $v ), 2, '0' ), 0, 2 ) );
		return $series( $a ) === $series( $b );
	}

	/**
	 * What stops an update before anything is touched, or null. Pure.
	 *
	 * @param array  $update available, package, php_ok, requires_php, php (empty when there is no update).
	 * @param array  $env    file_mods (bool), fs_method (string), lifeline (bool).
	 * @param string $kind   'plugin' or 'theme'.
	 */
	public static function blockers( array $update, array $env, string $kind = 'plugin' ): ?WP_Error {
		$block = static fn( string $text ): WP_Error => new WP_Error( 'synenia_update_blocked', $text );
		if ( ! empty( $env['lifeline'] ) ) {
			return $block( 'Synenia and MCP Adapter cannot be updated from here. Ask the user to do it in wp-admin.' );
		}
		if ( '' === (string) ( $update['available'] ?? '' ) ) {
			return $block( 'No update is available for this ' . $kind . '. Call synenia/list-updates with refresh=true.' );
		}
		if ( empty( $update['package'] ) ) {
			return $block( 'WordPress has no package for this update: the ' . $kind . ' licence may be missing or expired.' );
		}
		if ( array_key_exists( 'php_ok', $update ) && ! $update['php_ok'] ) {
			return $block( 'The new version needs PHP ' . ( $update['requires_php'] ?? '?' ) . '; this site runs ' . ( $update['php'] ?? PHP_VERSION ) . '.' );
		}
		return self::server_blocker( $env );
	}

	/** The two server conditions that stop any update. Pure. */
	public static function server_blocker( array $env ): ?WP_Error {
		if ( empty( $env['file_mods'] ) ) {
			return new WP_Error( 'synenia_update_blocked', 'File changes are disabled on this site (DISALLOW_FILE_MODS).' );
		}
		if ( 'direct' !== ( $env['fs_method'] ?? '' ) ) {
			return new WP_Error( 'synenia_update_blocked', 'WordPress cannot write files directly on this server (method: ' . ( $env['fs_method'] ?? 'unknown' ) . ').' );
		}
		return null;
	}

	/**
	 * The core update to apply. Pure.
	 *
	 * @param mixed $update_core Transient update_core.
	 * @return array|WP_Error version, offer (the object WordPress needs).
	 */
	public static function core_target( $update_core, string $current, bool $major ) {
		$minor  = null;
		$bigger = null;
		foreach ( (array) ( is_object( $update_core ) ? ( $update_core->updates ?? array() ) : array() ) as $offer ) {
			$version = is_object( $offer ) ? (string) ( $offer->version ?? ( $offer->current ?? '' ) ) : '';
			if ( ! is_object( $offer ) || 'upgrade' !== ( $offer->response ?? '' ) || '' === $version || ! version_compare( $version, $current, '>' ) ) {
				continue;
			}
			if ( self::same_series( $version, $current ) ) {
				if ( null === $minor || version_compare( $version, $minor['version'], '>' ) ) {
					$minor = array( 'version' => $version, 'offer' => $offer );
				}
			} elseif ( null === $bigger || version_compare( $version, $bigger['version'], '>' ) ) {
				$bigger = array( 'version' => $version, 'offer' => $offer );
			}
		}
		if ( $major && $bigger ) {
			return $bigger;
		}
		if ( $minor ) {
			return $minor;
		}
		if ( $bigger ) {
			return new WP_Error( 'synenia_update_blocked', 'Only a major update is available (' . $bigger['version'] . '). Pass major=true after the user agreed.' );
		}
		return new WP_Error( 'synenia_update_blocked', 'WordPress is up to date.' );
	}

	// ---- WordPress side -------------------------------------------------------------------------

	public static function load_api(): void {
		require_once ABSPATH . 'wp-admin/includes/file.php';
		require_once ABSPATH . 'wp-admin/includes/plugin.php';
		require_once ABSPATH . 'wp-admin/includes/theme.php';
		require_once ABSPATH . 'wp-admin/includes/misc.php';
		require_once ABSPATH . 'wp-admin/includes/update.php';
		require_once ABSPATH . 'wp-admin/includes/class-wp-upgrader.php';
	}

	public static function list( bool $refresh = false ): array {
		self::load_api();
		if ( $refresh ) {
			wp_version_check();
			wp_update_plugins();
			wp_update_themes();
		}
		$themes = array();
		foreach ( wp_get_themes() as $stylesheet => $theme ) {
			$themes[ $stylesheet ] = array(
				'name'    => (string) $theme->get( 'Name' ),
				'version' => (string) $theme->get( 'Version' ),
			);
		}
		return array( 'auto_updates' => Maintenance::auto_updates() ) + self::summary(
			get_site_transient( 'update_core' ),
			get_site_transient( 'update_plugins' ),
			get_site_transient( 'update_themes' ),
			get_plugins(),
			$themes,
			array(
				'current_core'        => (string) get_bloginfo( 'version' ),
				'php'                 => PHP_VERSION,
				'active_plugins'      => (array) get_option( 'active_plugins', array() ),
				'stylesheet'          => get_stylesheet(),
				'template'            => get_template(),
				'auto_update_plugins' => (array) get_site_option( 'auto_update_plugins', array() ),
				'needs'               => self::queue_needs( get_site_transient( 'update_plugins' ) ),
			)
		);
	}

	/** What each plugin in the queue needs, read from the header of the installed version (#29). */
	private static function queue_needs( $plugins ): array {
		$out = array();
		foreach ( array_keys( (array) ( is_object( $plugins ) ? ( $plugins->response ?? array() ) : array() ) ) as $file ) {
			$text = self::head_of( WP_PLUGIN_DIR . '/' . $file );
			if ( '' !== $text ) {
				$out[ (string) $file ] = self::needs_from_header( $text );
			}
		}
		return $out;
	}

	/** The first 8 KB of a file, where WordPress reads the header; '' when it cannot be read. */
	private static function head_of( string $path ): string {
		if ( ! is_file( $path ) || ! is_readable( $path ) ) {
			return '';
		}
		$text = file_get_contents( $path, false, null, 0, 8192 ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents
		return false === $text ? '' : $text;
	}

	/**
	 * What a plugin needs, from the header of the installed version (#29). The Base calls no site
	 * but its own: the header of the new version is read from the package WordPress downloads,
	 * before it replaces the old folder (guard_new_version()).
	 *
	 * @return array{plugins: string[], min: array<string, string>, from: string}
	 */
	public static function installed_needs( string $file ): array {
		$update = get_site_transient( 'update_plugins' );
		$row    = is_object( $update ) ? ( ( (array) ( $update->response ?? array() ) )[ $file ] ?? null ) : null;
		return self::needs_of( self::head_of( WP_PLUGIN_DIR . '/' . $file ), is_object( $row ) || is_array( $row ) ? ( ( (array) $row )['requires_plugins'] ?? null ) : null );
	}

	/**
	 * What the new version needs: the plugins it requires as the update says them (WordPress.org
	 * gives requires_plugins with the update, #108), else as the installed version says them; the
	 * minimum versions from the installed header. Pure.
	 *
	 * @param mixed $requires requires_plugins of the update (list of slugs), or null.
	 * @return array{plugins: string[], min: array<string, string>, from: string}
	 */
	public static function needs_of( string $installed_head, $requires ): array {
		$needs = self::needs_from_header( $installed_head );
		if ( is_array( $requires ) ) {
			$needs['plugins'] = array_values( array_filter( array_map( static fn( $s ) => strtolower( trim( (string) $s ) ), $requires ) ) );
			return $needs + array( 'from' => 'the new version (required plugins, from the update) and the installed one (minimum versions); the new one is checked again before it replaces it' );
		}
		return $needs + array( 'from' => 'the installed version; the new one is checked again before it replaces it' );
	}

	/**
	 * During update_plugin: the new version, unpacked by WordPress, is refused before it replaces
	 * the old folder when it needs a plugin missing, off or too old (#29). Filter
	 * upgrader_source_selection.
	 *
	 * @param string|\WP_Error $source Folder of the unpacked package.
	 * @return string|\WP_Error
	 */
	public static function guard_new_version( $source, string $file ) {
		if ( is_wp_error( $source ) ) {
			return $source;
		}
		$queue = array();
		foreach ( self::list()['plugins'] as $other ) {
			$queue[ self::slug( (string) $other['plugin'] ) ] = (string) $other['available'];
		}
		$problems = self::new_version_problems( self::head_of( trailingslashit( (string) $source ) . basename( $file ) ), self::installed_by_slug(), $queue, self::is_on( $file ) );
		return $problems ? new WP_Error( 'synenia_update_blocked', implode( ' ', $problems ) . ' Nothing was changed: the old version is still there.' ) : $source;
	}

	/**
	 * What stops the new version, from the header of its main file (guard_new_version()). Pure.
	 *
	 * @param array $installed Slug => name, version, active.
	 * @param array $queue     Slug => version available.
	 * @return string[]
	 */
	public static function new_version_problems( string $new_head, array $installed, array $queue, bool $active ): array {
		return self::dependency_problems( self::needs_from_header( $new_head ), $installed, $queue, $active );
	}

	/** Whether a plugin is switched on (on the site or the network). */
	private static function is_on( string $file ): bool {
		self::load_api();
		return in_array( $file, (array) get_option( 'active_plugins', array() ), true ) || ( function_exists( 'is_plugin_active_for_network' ) && is_plugin_active_for_network( $file ) );
	}

	/** The plugins of this site by slug: name, version, active (#29). */
	public static function installed_by_slug(): array {
		self::load_api();
		$active = (array) get_option( 'active_plugins', array() );
		$out    = array();
		foreach ( get_plugins() as $file => $data ) {
			$out[ self::slug( (string) $file ) ] = array(
				'name'    => (string) ( $data['Name'] ?? $file ),
				'version' => (string) ( $data['Version'] ?? '' ),
				'active'  => in_array( $file, $active, true ) || ( function_exists( 'is_plugin_active_for_network' ) && is_plugin_active_for_network( (string) $file ) ),
			);
		}
		return $out;
	}

	/** The available update of one plugin or theme, or an empty array. */
	public static function row( string $kind, string $id ): array {
		foreach ( self::list()[ 'theme' === $kind ? 'themes' : 'plugins' ] as $row ) {
			if ( $row[ $kind ] === $id ) {
				return $row + array( 'php' => PHP_VERSION );
			}
		}
		return array();
	}

	public static function env( bool $lifeline = false ): array {
		self::load_api();
		return array(
			'file_mods' => wp_is_file_mod_allowed( 'capability_update_core' ),
			'fs_method' => (string) get_filesystem_method(),
			'lifeline'  => $lifeline,
		);
	}

	/** The folder of a plugin, or null for a plugin that is a single file in the plugins directory. */
	public static function plugin_folder( string $file ): ?string {
		return false === strpos( $file, '/' ) ? null : WP_PLUGIN_DIR . '/' . dirname( $file );
	}

	public static function theme_folder( string $stylesheet ): string {
		return get_theme_root( $stylesheet ) . '/' . $stylesheet;
	}

	/** Whether Synenia can keep a copy of this folder, with its size. */
	public static function backup_of( ?string $folder ): array {
		if ( null === $folder || ! is_dir( $folder ) ) {
			return array( 'possible' => true, 'size' => 0 );
		}
		$size = Folder_Target::fingerprint( $folder )['size'];
		return array(
			'possible' => class_exists( '\ZipArchive' ) && $size <= Folder_Target::MAX_BYTES,
			'size'     => $size,
		);
	}

	/** Everything that stops updating this plugin now, or null. */
	public static function plugin_blocker( string $file, bool $allow_no_backup ): ?WP_Error {
		$block = self::blockers( self::row( 'plugin', $file ), self::env( Site::is_lifeline( $file ) ) );
		return $block ?? self::backup_blocker( self::plugin_folder( $file ), $allow_no_backup, 'plugin' );
	}

	public static function theme_blocker( string $stylesheet, bool $allow_no_backup ): ?WP_Error {
		$block = self::blockers( self::row( 'theme', $stylesheet ), self::env(), 'theme' );
		return $block ?? self::backup_blocker( self::theme_folder( $stylesheet ), $allow_no_backup, 'theme' );
	}

	private static function backup_blocker( ?string $folder, bool $allow_no_backup, string $kind ): ?WP_Error {
		$backup = self::backup_of( $folder );
		if ( $backup['possible'] || $allow_no_backup ) {
			return null;
		}
		return new WP_Error( 'synenia_update_blocked', 'The ' . $kind . ' folder is too large to keep a copy (' . round( $backup['size'] / 1048576 ) . ' MB). Pass allow_no_backup=true to update without a way back.' );
	}

	/** Dry-run preview of update-plugin and update-theme. */
	public static function plan( string $kind, string $id, bool $allow_no_backup ): array {
		if ( 'plugin' === $kind ) {
			$file = Site::find_plugin( $id );
			if ( is_wp_error( $file ) ) {
				return array( 'would_fail' => $file->get_error_message() );
			}
			$id     = $file;
			$folder = self::plugin_folder( $file );
			$block  = self::plugin_blocker( $file, $allow_no_backup );
		} else {
			if ( ! wp_get_theme( $id )->exists() ) {
				return array( 'would_fail' => 'Theme not found: ' . $id . '.' );
			}
			$folder = self::theme_folder( $id );
			$block  = self::theme_blocker( $id, $allow_no_backup );
		}
		$row    = self::row( $kind, $id );
		$backup = self::backup_of( $folder );
		$plan   = array(
			$kind         => $id,
			'from'        => $row['current'] ?? null,
			'to'          => $row['available'] ?? null,
			'package'     => ! empty( $row['package'] ),
			'php_ok'      => $row['php_ok'] ?? true,
			'folder_size' => $backup['size'],
			'backup'      => $backup['possible'],
			'time_limit'  => (int) ini_get( 'max_execution_time' ),
			'note'        => self::NOTE,
		);
		if ( $block ) {
			$plan['would_fail'] = $block->get_error_message();
		} elseif ( 'plugin' === $kind ) {
			// #29: the plugins the new version needs, and at which version.
			$needs = self::installed_needs( $id );
			$queue = array();
			foreach ( self::list()['plugins'] as $other ) {
				$queue[ self::slug( (string) $other['plugin'] ) ] = (string) $other['available'];
			}
			$problems = self::dependency_problems( $needs, self::installed_by_slug(), $queue, self::is_on( $id ) );
			if ( $needs['plugins'] || $needs['min'] ) {
				$plan['needs'] = array(
					'plugins' => $needs['plugins'],
					'min'     => (object) $needs['min'],
					'from'    => $needs['from'],
				);
			}
			if ( $problems ) {
				$plan['would_fail'] = implode( ' ', $problems );
			}
		}
		return $plan;
	}

	public static function update_plugin( array $input ) {
		$file = Site::find_plugin( (string) ( $input['plugin'] ?? '' ) );
		if ( is_wp_error( $file ) ) {
			return $file;
		}
		$block = self::plugin_blocker( $file, ! empty( $input['allow_no_backup'] ) );
		if ( $block ) {
			return $block;
		}
		$row    = self::row( 'plugin', $file );
		$active = get_option( 'active_plugins', array() );
		$guard  = static fn( $source ) => self::guard_new_version( $source, $file );
		add_filter( 'upgrader_source_selection', $guard, 5 );
		try {
			$result = self::run_upgrader( static fn( $skin ) => ( new \Plugin_Upgrader( $skin ) )->upgrade( $file ) );
		} finally {
			remove_filter( 'upgrader_source_selection', $guard, 5 );
		}
		// WordPress deactivates a plugin before replacing it and leaves reactivation to its own
		// screen. Put the list back as it was, without loading the plugin here: if the new version
		// is broken, the site check that follows sees it and the journal restores the old folder.
		if ( get_option( 'active_plugins', array() ) !== $active ) {
			update_option( 'active_plugins', $active );
		}
		wp_clean_plugins_cache( false );
		if ( is_wp_error( $result ) ) {
			return $result;
		}
		$out = array(
			'plugin'   => $file,
			'from'     => $row['current'],
			'to'       => $row['available'],
			'messages' => $result,
		);
		// The files are new, the code loaded in this request is the old one: whether the plugin's own
		// database update is needed, and running it, belong to a later call.
		$name = Data_Updates::known( $file );
		if ( '' !== $name ) {
			$out['data_update'] = $name . ' may now have to update its database, and it starts that by itself only from wp-admin or with a request to the site itself. Call synenia/plugin-data-update with dry_run true next: it says whether an update is pending, and without dry_run it runs it.';
		}
		return $out;
	}

	public static function update_theme( array $input ) {
		$stylesheet = (string) ( $input['theme'] ?? '' );
		if ( ! wp_get_theme( $stylesheet )->exists() ) {
			return new WP_Error( 'synenia_theme_not_found', 'Theme not found: ' . $stylesheet . '. synenia/list-updates lists the themes with an update.' );
		}
		$block = self::theme_blocker( $stylesheet, ! empty( $input['allow_no_backup'] ) );
		if ( $block ) {
			return $block;
		}
		$row    = self::row( 'theme', $stylesheet );
		$result = self::run_upgrader( static fn( $skin ) => ( new \Theme_Upgrader( $skin ) )->upgrade( $stylesheet ) );
		wp_clean_themes_cache( false );
		if ( is_wp_error( $result ) ) {
			return $result;
		}
		return array(
			'theme'    => $stylesheet,
			'from'     => $row['current'],
			'to'       => $row['available'],
			'messages' => $result,
		);
	}

	public static function update_core( array $input ) {
		self::load_api();
		$block = self::server_blocker( self::env() );
		if ( $block ) {
			return $block;
		}
		$from   = (string) get_bloginfo( 'version' );
		$target = self::core_target( get_site_transient( 'update_core' ), $from, ! empty( $input['major'] ) );
		if ( is_wp_error( $target ) ) {
			return $target;
		}
		$result = self::run_upgrader( static fn( $skin ) => ( new \Core_Upgrader( $skin ) )->upgrade( $target['offer'] ) );
		if ( is_wp_error( $result ) ) {
			return $result;
		}
		return array(
			'from'     => $from,
			'to'       => $target['version'],
			'messages' => $result,
		);
	}

	// ---- Install, remove, translations, automatic updates ----------------------------------------

	/**
	 * Runs one WordPress upgrader and always leaves maintenance mode.
	 *
	 * @param callable $run Receives the skin, returns what the upgrader returned.
	 * @return string[]|WP_Error The upgrader's messages.
	 */
	public static function run_upgrader( callable $run ) {
		self::load_api();
		if ( function_exists( 'set_time_limit' ) ) {
			@set_time_limit( 300 ); // phpcs:ignore
		}
		$skin = new \Automatic_Upgrader_Skin();
		try {
			$result = $run( $skin );
		} catch ( \Throwable $e ) {
			$result = new WP_Error( 'synenia_update_failed', $e->getMessage() );
		} finally {
			self::clear_maintenance();
		}
		$messages = array_values( array_filter( array_map( static fn( $m ) => trim( html_entity_decode( wp_strip_all_tags( (string) $m ), ENT_QUOTES, 'UTF-8' ) ), (array) $skin->get_upgrade_messages() ) ) );
		if ( is_wp_error( $result ) ) {
			return new WP_Error( 'synenia_update_failed', 'The update failed: ' . $result->get_error_message() );
		}
		if ( is_wp_error( $skin->result ) ) {
			return new WP_Error( 'synenia_update_failed', 'The update failed: ' . $skin->result->get_error_message() );
		}
		if ( ! $result ) {
			return new WP_Error( 'synenia_update_failed', 'The update failed. ' . implode( ' ', array_slice( $messages, -3 ) ) );
		}
		return $messages;
	}

	/** An interrupted update leaves .maintenance behind and the site answers 503 to everybody. */
	public static function clear_maintenance(): void {
		$file = ABSPATH . '.maintenance';
		if ( is_file( $file ) ) {
			@unlink( $file ); // phpcs:ignore
		}
	}

	/** The version WordPress reads now from a plugin's file or a theme's stylesheet. */
	public static function installed_version( string $kind, string $id ): string {
		self::load_api();
		if ( 'theme' === $kind ) {
			wp_clean_themes_cache( false );
			return (string) wp_get_theme( $id )->get( 'Version' );
		}
		$path = WP_PLUGIN_DIR . '/' . $id;
		return is_file( $path ) ? (string) ( get_plugin_data( $path, false, false )['Version'] ?? '' ) : '';
	}
}
