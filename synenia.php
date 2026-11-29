<?php
/**
 * Plugin Name:       Synenia
 * Plugin URI:        https://synenia.com
 * Description:       Let AI work on your WordPress site through MCP, with a professional's workflow: confirmations, a change journal and undo. You keep the reins.
 * Version:           1.1
 * Requires at least: 6.9
 * Requires PHP:      8.0
 * Author:            SoluzioneWP
 * License:           GPL-2.0-or-later
 * License URI:       https://www.gnu.org/licenses/gpl-2.0.html
 * Text Domain:       synenia
 * Domain Path:       /languages
 * Update URI:        https://synenia.com/
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

define( 'SYNENIA_VERSION', '1.1' );
define( 'SYNENIA_FILE', __FILE__ );
define( 'SYNENIA_PATH', plugin_dir_path( __FILE__ ) );

require SYNENIA_PATH . 'src/autoload.php';

// The official MCP Adapter ships inside Synenia (Composer + Jetpack Autoloader). If the site also
// has the MCP Adapter plugin, or another plugin bundles it, the newest copy is the one loaded.
if ( is_readable( SYNENIA_PATH . 'vendor/autoload_packages.php' ) ) {
	require_once SYNENIA_PATH . 'vendor/autoload_packages.php';
	Synenia\Connection\Bundled_Adapter::init();
	add_action(
		'plugins_loaded',
		static function () {
			if ( class_exists( \WP\MCP\Core\McpAdapter::class ) ) {
				\WP\MCP\Core\McpAdapter::instance();
			}
		},
		5
	);
}

// Translations: the ones of translate.wordpress.org (wp-content/languages/plugins/) come first; until
// the Base is in the directory, the ones it brings in languages/ are the only ones on the sites.
add_action(
	'init',
	static function (): void {
		load_plugin_textdomain( 'synenia', false, dirname( plugin_basename( SYNENIA_FILE ) ) . '/languages' );
	}
);

register_activation_hook( __FILE__, array( 'Synenia\\Plugin', 'activate' ) );
register_deactivation_hook( __FILE__, array( 'Synenia\\Plugin', 'deactivate' ) );

Synenia\Plugin::boot();
