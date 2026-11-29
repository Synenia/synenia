<?php
/**
 * The database update some plugins run after their files are updated (Elementor, Elementor Pro,
 * WooCommerce). They start it from wp-admin or with a background request to the site itself; when
 * nobody opens wp-admin and the site cannot call itself (password protection, a firewall), the
 * files are new and the data stay old. Synenia cannot run it inside the update: in that request
 * the old code is loaded. It says what is pending, and runs it in a later call, through the
 * plugin's own way of doing it.
 */

namespace Synenia\Modules\Site;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

final class Data_Updates {

	/** Plugin folders that keep a database version of their own: folder => name. */
	const KNOWN = array(
		'elementor'     => 'Elementor',
		'elementor-pro' => 'Elementor Pro',
		'woocommerce'   => 'WooCommerce',
	);

	/** Whether a plugin file belongs to one of the known plugins; its name, or ''. */
	public static function known( string $plugin_file ): string {
		return self::KNOWN[ dirname( $plugin_file ) ] ?? '';
	}

	/**
	 * Whether a database version is behind the files. Pure.
	 *
	 * @param mixed $saved The version in the database (false or '' when the plugin never saved one).
	 */
	public static function behind( $saved, string $files ): bool {
		return is_string( $saved ) && '' !== $saved && '' !== $files && version_compare( $saved, $files, '<' );
	}

	/**
	 * What is pending now, read from the code that is loaded in this request.
	 *
	 * @return array<int, array{plugin: string, name: string, from: string, to: string, running: bool}>
	 */
	public static function pending(): array {
		$out = array();
		if ( defined( 'ELEMENTOR_VERSION' ) && self::behind( get_option( 'elementor_version' ), (string) ELEMENTOR_VERSION ) ) {
			$out[] = array(
				'plugin'  => 'elementor',
				'name'    => 'Elementor',
				'from'    => (string) get_option( 'elementor_version' ),
				'to'      => (string) ELEMENTOR_VERSION,
				'running' => self::elementor_running( self::elementor_manager( 'elementor' ) ),
			);
		}
		if ( defined( 'ELEMENTOR_PRO_VERSION' ) && self::behind( get_option( 'elementor_pro_version' ), (string) ELEMENTOR_PRO_VERSION ) ) {
			$out[] = array(
				'plugin'  => 'elementor-pro',
				'name'    => 'Elementor Pro',
				'from'    => (string) get_option( 'elementor_pro_version' ),
				'to'      => (string) ELEMENTOR_PRO_VERSION,
				'running' => self::elementor_running( self::elementor_manager( 'elementor-pro' ) ),
			);
		}
		if ( is_callable( array( '\\WC_Install', 'needs_db_update' ) ) && \WC_Install::needs_db_update() ) {
			$out[] = array(
				'plugin'  => 'woocommerce',
				'name'    => 'WooCommerce',
				'from'    => (string) get_option( 'woocommerce_db_version' ),
				'to'      => defined( 'WC_VERSION' ) ? (string) WC_VERSION : '',
				'running' => false,
			);
		}
		return $out;
	}

	/** The object of Elementor (or Elementor Pro) that runs its database updates, or null. */
	private static function elementor_manager( string $plugin ) {
		if ( 'elementor' === $plugin ) {
			return class_exists( '\\Elementor\\Plugin' ) && isset( \Elementor\Plugin::$instance->upgrade ) ? \Elementor\Plugin::$instance->upgrade : null;
		}
		if ( ! class_exists( '\\ElementorPro\\Plugin' ) || ! method_exists( '\\ElementorPro\\Plugin', 'instance' ) ) {
			return null;
		}
		$pro = \ElementorPro\Plugin::instance();
		return isset( $pro->upgrade ) ? $pro->upgrade : null;
	}

	private static function elementor_running( $manager ): bool {
		if ( ! is_object( $manager ) || ! method_exists( $manager, 'get_task_runner' ) ) {
			return false;
		}
		$runner = $manager->get_task_runner();
		return is_object( $runner ) && method_exists( $runner, 'is_running' ) && $runner->is_running();
	}

	/**
	 * Runs what is pending, each plugin its own way, and says how it ended.
	 *
	 * @return array{ran: array, still_pending: array}
	 */
	public static function run(): array {
		$ran = array();
		foreach ( self::pending() as $item ) {
			$line = array(
				'plugin' => $item['plugin'],
				'name'   => $item['name'],
				'from'   => $item['from'],
				'to'     => $item['to'],
			);
			try {
				$line['how'] = 'woocommerce' === $item['plugin'] ? self::run_woocommerce() : self::run_elementor( self::elementor_manager( $item['plugin'] ) );
			} catch ( \Throwable $e ) {
				$line['error'] = $e->getMessage();
			}
			$ran[] = $line;
		}
		return array(
			'ran'           => $ran,
			'still_pending' => self::pending(),
		);
	}

	/**
	 * Elementor queues its update steps when it loads and works them off with a request to the site
	 * itself. continue_run() is its own way to work the queue off here, when that request cannot
	 * arrive: it runs for some seconds and hands the rest to the next call.
	 */
	private static function run_elementor( $manager ): string {
		if ( ! is_object( $manager ) || ! method_exists( $manager, 'get_task_runner' ) ) {
			throw new \RuntimeException( 'This Elementor version has no updater Synenia knows. Ask the user to open wp-admin: Elementor shows a notice with "Update Now".' );
		}
		$runner = $manager->get_task_runner();
		if ( ! is_object( $runner ) || ! method_exists( $runner, 'continue_run' ) ) {
			throw new \RuntimeException( 'This Elementor version has no updater Synenia knows. Ask the user to open wp-admin: Elementor shows a notice with "Update Now".' );
		}
		if ( method_exists( $runner, 'is_process_locked' ) && $runner->is_process_locked() ) {
			return 'Elementor is already running it in the background: call again in a minute to see whether it is done.';
		}
		$runner->continue_run();
		return 'Run here with the updater of Elementor.';
	}

	private static function run_woocommerce(): string {
		if ( ! is_callable( array( '\\WC_Install', 'run_manual_database_update' ) ) ) {
			throw new \RuntimeException( 'This WooCommerce version has no manual database update Synenia knows. Ask the user to run it from the notice in wp-admin.' );
		}
		\WC_Install::run_manual_database_update();
		return 'Queued in the scheduled actions of WooCommerce: they run with WP-Cron in the next minutes. Call again to see whether it is done.';
	}
}
