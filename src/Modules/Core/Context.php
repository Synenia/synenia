<?php
/**
 * synenia/agent-context: the first ability an agent should call.
 */

namespace Synenia\Modules\Core;

use Synenia\Policy\Mode;
use Synenia\Storage\Paths;
use Synenia\Safety\Code_Files;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

final class Context {

	public static function get(): array {
		global $wpdb, $wp_version;

		// Who is not an administrator gets what is needed to work, not the description of the server.
		if ( ! \Synenia\Kernel\Ability::user_can( 'manage_options' ) ) {
			return self::reduced();
		}

		$theme  = wp_get_theme();
		$parent = $theme->parent();

		$synenia = self::head() + array(
			'connection'   => self::connection(),
			'writing'      => Mode::writing() ? 'on' : 'off',
			'writing_until' => Mode::ai_window() && 'ai' === Mode::source() ? gmdate( 'c', Mode::ai_window()['until'] ) : null,
			'ai_writing'   => \Synenia\Policy\Settings::get( 'ai_writing' ) && ! defined( 'SYNENIA_WRITE_MODE' ) ? 'allowed' : 'not allowed',
			'abilities'    => \Synenia\Plugin::registry()->summary(),
			'guides'       => self::guides(),
			'procedures'   => \Synenia\Knowledge\Procedures::names(),
			'instructions' => \Synenia\Knowledge\Instructions::text(),
			'other_access' => self::other_access(),
		);
		// Snippets are Synenia Pro's, which puts its block here; the Base says only what it does not load.
		$unloaded = \Synenia\Safety\Snippets_Move::for_context();
		if ( null !== $unloaded ) {
			$synenia['snippets'] = $unloaded;
		}
		/**
		 * The "synenia" block of agent-context for an administrator. Synenia Pro adds "license".
		 *
		 * @param array $synenia The block of the Base.
		 */
		$synenia = apply_filters( \Synenia\Kernel\Extension::CONTEXT, $synenia );

		return array(
			'synenia'      => is_array( $synenia ) ? $synenia : array(),
			'site'         => array(
				'name'          => get_bloginfo( 'name' ),
				'home_url'      => home_url( '/' ),
				'site_url'      => site_url( '/' ),
				'admin_url'     => admin_url(),
				'root_path'     => Paths::root(),
				'environment'   => wp_get_environment_type(),
				'wp_version'    => $wp_version,
				'multisite'     => is_multisite(),
				'locale'        => get_locale(),
				'timezone'      => wp_timezone_string(),
				'permalinks'    => (string) get_option( 'permalink_structure' ),
				'debug'         => array(
					'WP_DEBUG'         => defined( 'WP_DEBUG' ) && WP_DEBUG,
					'WP_DEBUG_LOG'     => defined( 'WP_DEBUG_LOG' ) ? WP_DEBUG_LOG : false,
					'WP_DEBUG_DISPLAY' => defined( 'WP_DEBUG_DISPLAY' ) ? WP_DEBUG_DISPLAY : true,
					'SCRIPT_DEBUG'     => defined( 'SCRIPT_DEBUG' ) && SCRIPT_DEBUG,
				),
				'file_mods'     => ! ( defined( 'DISALLOW_FILE_MODS' ) && constant( 'DISALLOW_FILE_MODS' ) ),
			),
			'server'       => self::server( $wpdb ),
			'theme'        => array(
				'name'        => $theme->get( 'Name' ),
				'version'     => $theme->get( 'Version' ),
				'stylesheet'  => $theme->get_stylesheet(),
				'template'    => $theme->get_template(),
				'is_child'    => (bool) $parent,
				'parent'      => $parent ? array(
					'name'    => $parent->get( 'Name' ),
					'version' => $parent->get( 'Version' ),
				) : null,
				'block_theme' => function_exists( 'wp_is_block_theme' ) && wp_is_block_theme(),
			),
			'builders'     => self::builders( $theme->get_template() ),
			'plugins'      => self::plugins(),
			'cache'        => self::cache(),
		);
	}

	/** The context of a user who is not an administrator: only the abilities their role allows. */
	private static function reduced(): array {
		$abilities = array();
		foreach ( \Synenia\Plugin::registry()->abilities() as $name => $ability ) {
			if ( $ability->permission() ) {
				$abilities[ $name ] = $ability->risk;
			}
		}
		return array(
			'synenia' => self::head() + array(
				'connection'   => self::connection(),
				'writing'      => Mode::writing() ? 'on' : 'off',
				'writing_until' => Mode::ai_window() && 'ai' === Mode::source() ? gmdate( 'c', Mode::ai_window()['until'] ) : null,
				'ai_writing'   => \Synenia\Policy\Settings::get( 'ai_writing' ) && ! defined( 'SYNENIA_WRITE_MODE' ) ? 'allowed' : 'not allowed',
				'abilities'    => $abilities,
				'guides'       => self::guides(),
				'procedures'   => \Synenia\Knowledge\Procedures::names(),
				'instructions' => \Synenia\Knowledge\Instructions::text(),
			),
			'site'   => array(
				'name'     => get_bloginfo( 'name' ),
				'home_url' => home_url( '/' ),
				'locale'   => get_locale(),
				'timezone' => wp_timezone_string(),
			),
		);
	}

	/**
	 * The start of the "synenia" block, for every user: the version and the level of the site
	 * (Levels::site(): Base, or Pro when Synenia Pro has a valid key), as the instructions promise.
	 *
	 * @return array{version: string, level: string}
	 */
	public static function head(): array {
		return array(
			'version' => SYNENIA_VERSION,
			'level'   => \Synenia\Kernel\Levels::site(),
		);
	}

	/** @return array<string, string> Modules with a guide: id => label. */
	private static function guides(): array {
		$guides = array();
		foreach ( \Synenia\Plugin::registry()->guided_modules() as $module ) {
			$guides[ $module->id() ] = $module->label();
		}
		return $guides;
	}

	/** Other AI entry points of the site, each with what Synenia does there. */
	private static function other_access(): array {
		$doors = \Synenia\Connection\Doors::scan();
		return array(
			'mcp_routes' => array_map(
				static fn( string $route ) => array(
					'route' => $route,
					'note'  => \Synenia\Connection\Doors::note( $route, '/mcp/' . \Synenia\Connection\OAuth::SERVER_ID === $route ? \Synenia\Connection\OAuth::carriers() : array() ),
				),
				$doors['mcp_routes']
			),
			'plugins'    => $doors['plugins'],
		);
	}

	/** The access this request came in with: its name and its user, never the password. */
	private static function connection(): array {
		$user = wp_get_current_user();
		return array(
			'access' => \Synenia\Storage\Caller::app_password(),
			'user'   => $user instanceof \WP_User ? (string) $user->user_login : '',
		);
	}

	private static function server( $wpdb ): array {
		$disabled = array_map( 'trim', explode( ',', (string) ini_get( 'disable_functions' ) ) );
		$can_run  = static fn( $fn ) => function_exists( $fn ) && ! in_array( $fn, $disabled, true );

		$extensions = array();
		foreach ( array( 'curl', 'gd', 'imagick', 'intl', 'mbstring', 'zip', 'exif', 'opcache', 'redis', 'memcached', 'sodium', 'xml', 'mysqli' ) as $ext ) {
			$extensions[ $ext ] = extension_loaded( $ext ) || ( 'opcache' === $ext && extension_loaded( 'Zend OPcache' ) );
		}

		return array(
			'php_version'         => PHP_VERSION,
			'php_sapi'            => PHP_SAPI,
			'software'            => isset( $_SERVER['SERVER_SOFTWARE'] ) ? sanitize_text_field( wp_unslash( $_SERVER['SERVER_SOFTWARE'] ) ) : '',
			'os'                  => PHP_OS_FAMILY,
			'database'            => $wpdb->db_server_info(),
			'memory_limit'        => ini_get( 'memory_limit' ),
			'wp_memory_limit'     => defined( 'WP_MEMORY_LIMIT' ) ? WP_MEMORY_LIMIT : null,
			'wp_max_memory_limit' => defined( 'WP_MAX_MEMORY_LIMIT' ) ? WP_MAX_MEMORY_LIMIT : null,
			'max_execution_time'  => (int) ini_get( 'max_execution_time' ),
			'upload_max_filesize' => ini_get( 'upload_max_filesize' ),
			'post_max_size'       => ini_get( 'post_max_size' ),
			'extensions'          => $extensions,
			'opcache'             => Code_Files::opcache(),
			'can_run_processes'   => $can_run( 'proc_open' ) || $can_run( 'exec' ),
			'writable'            => array(
				'wp_content' => wp_is_writable( WP_CONTENT_DIR ),
				'plugins'    => wp_is_writable( WP_PLUGIN_DIR ),
				'themes'     => wp_is_writable( get_theme_root() ),
			),
		);
	}

	/** Page builders and site builders found on the site. */
	private static function builders( string $template ): array {
		$checks = array(
			'gutenberg'      => true,
			'elementor'      => defined( 'ELEMENTOR_VERSION' ) ? ELEMENTOR_VERSION : null,
			'elementor_pro'  => defined( 'ELEMENTOR_PRO_VERSION' ) ? ELEMENTOR_PRO_VERSION : null,
			'astra'          => defined( 'ASTRA_THEME_VERSION' ) ? ASTRA_THEME_VERSION : ( 'astra' === $template ? 'theme' : null ),
			'astra_addon'    => defined( 'ASTRA_EXT_VER' ) ? ASTRA_EXT_VER : null,
			'enfold'         => 'enfold' === $template ? 'theme' : null,
			'divi'           => in_array( $template, array( 'Divi', 'Extra' ), true ) || defined( 'ET_BUILDER_PLUGIN_VERSION' ) ? 'yes' : null,
			'bricks'         => 'bricks' === $template ? 'theme' : null,
			'beaver_builder' => defined( 'FL_BUILDER_VERSION' ) ? FL_BUILDER_VERSION : null,
			'wpbakery'       => defined( 'WPB_VC_VERSION' ) ? WPB_VC_VERSION : null,
			'oxygen'         => defined( 'CT_VERSION' ) ? CT_VERSION : null,
			'generatepress'  => 'generatepress' === $template ? 'theme' : null,
			'kadence'        => 'kadence' === $template ? 'theme' : null,
			'woocommerce'    => defined( 'WC_VERSION' ) ? WC_VERSION : null,
		);
		return array_filter( $checks );
	}

	private static function plugins(): array {
		if ( ! function_exists( 'get_plugins' ) ) {
			require_once ABSPATH . 'wp-admin/includes/plugin.php';
		}
		$active = array();
		foreach ( get_plugins() as $file => $data ) {
			if ( is_plugin_active( $file ) ) {
				$active[] = array(
					'file'    => $file,
					'name'    => $data['Name'],
					'version' => $data['Version'],
				);
			}
		}
		$mu = array();
		foreach ( get_mu_plugins() as $file => $data ) {
			$mu[] = array(
				'file'    => $file,
				'name'    => $data['Name'],
				'version' => $data['Version'],
			);
		}
		return array(
			'active'   => $active,
			'mu'       => $mu,
			'drop_ins' => array_keys( get_dropins() ),
		);
	}

	public static function cache(): array {
		$plugins = array(
			'litespeed-cache'  => defined( 'LSCWP_V' ),
			'wp-rocket'        => defined( 'WP_ROCKET_VERSION' ),
			'w3-total-cache'   => defined( 'W3TC' ),
			'wp-super-cache'   => function_exists( 'wp_cache_clear_cache' ),
			'wp-fastest-cache' => class_exists( 'WpFastestCache' ),
			'autoptimize'      => class_exists( 'autoptimizeCache' ),
			'sg-optimizer'     => function_exists( 'sg_cachepress_purge_cache' ),
			'breeze'           => defined( 'BREEZE_VERSION' ),
			'cache-enabler'    => class_exists( 'Cache_Enabler' ),
			'hummingbird'      => class_exists( 'Hummingbird\\WP_Hummingbird' ),
		);
		return array(
			'plugins'               => array_keys( array_filter( $plugins ) ),
			'external_object_cache' => wp_using_ext_object_cache(),
			'page_cache_dropin'     => file_exists( WP_CONTENT_DIR . '/advanced-cache.php' ),
		);
	}
}
