<?php
/**
 * Site Health of WordPress, read: the information of Tools › Site Health › Info (WP_Debug_Data)
 * and the direct tests (WP_Site_Health), the ones WordPress runs on the page itself. The fields
 * WordPress marks private (the user and the host of the database, and the like) are left out, the
 * rest goes through the Scrubber. The asynchronous tests (loopback, REST from outside, updates
 * in the background) are not run here: the result says so.
 */

namespace Synenia\Modules\Diagnostics;

use Synenia\Output\Scrubber;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

final class Site_Health {

	/** Seconds the direct tests may take together. */
	const TESTS_SECONDS = 15;

	/**
	 * The sections of the information without the private fields and the sections WordPress
	 * computes later on its page (sizes of the folders). Pure.
	 *
	 * @param array $info WP_Debug_Data::debug_data().
	 * @return array<string, array{label: string, fields: array<string, mixed>}>
	 */
	public static function clean_info( array $info, ?string $only = null ): array {
		$out = array();
		foreach ( $info as $id => $section ) {
			if ( ! is_array( $section ) || ! empty( $section['private'] ) || 'wp-paths-sizes' === $id || ( null !== $only && $only !== $id ) ) {
				continue;
			}
			$fields = array();
			foreach ( (array) ( $section['fields'] ?? array() ) as $name => $field ) {
				if ( ! is_array( $field ) || ! empty( $field['private'] ) ) {
					continue;
				}
				$value             = array_key_exists( 'debug', $field ) ? $field['debug'] : ( $field['value'] ?? null );
				$fields[ $name ]   = Scrubber::value( $value, (string) $name );
			}
			if ( $fields ) {
				$out[ $id ] = array(
					'label'  => (string) ( $section['label'] ?? $id ),
					'fields' => $fields,
				);
			}
		}
		return $out;
	}

	/** The information of Site Health, without the private fields. */
	public static function info( ?string $only = null ): array {
		self::load();
		if ( ! class_exists( '\WP_Debug_Data' ) ) {
			return array();
		}
		return self::clean_info( (array) \WP_Debug_Data::debug_data(), $only );
	}

	/**
	 * The direct tests, each with status (good, recommended, critical), label and what to do; the
	 * ones not reached in time are listed as skipped.
	 *
	 * @return array{tests: array<int, array>, skipped: string[], not_run: string[]}
	 */
	public static function tests(): array {
		self::load();
		$out = array(
			'tests'   => array(),
			'skipped' => array(),
			'not_run' => array(),
		);
		if ( ! class_exists( '\WP_Site_Health' ) ) {
			return $out;
		}
		$health = \WP_Site_Health::get_instance();
		$all    = \WP_Site_Health::get_tests();
		$start  = microtime( true );
		foreach ( (array) ( $all['direct'] ?? array() ) as $id => $test ) {
			if ( microtime( true ) - $start > self::TESTS_SECONDS ) {
				$out['skipped'][] = (string) $id;
				continue;
			}
			$callback = $test['test'] ?? null;
			if ( is_string( $callback ) && method_exists( $health, 'get_test_' . $callback ) ) {
				$callback = array( $health, 'get_test_' . $callback );
			}
			if ( ! is_callable( $callback ) ) {
				continue;
			}
			try {
				$result = call_user_func( $callback );
			} catch ( \Throwable $e ) {
				$result = array(
					'status' => 'error',
					'label'  => $e->getMessage(),
				);
			}
			if ( is_array( $result ) ) {
				$out['tests'][] = array(
					'test'        => (string) $id,
					'status'      => (string) ( $result['status'] ?? '' ),
					'label'       => wp_strip_all_tags( (string) ( $result['label'] ?? '' ) ),
					'description' => mb_substr( trim( (string) preg_replace( '/\s+/', ' ', wp_strip_all_tags( (string) ( $result['description'] ?? '' ) ) ) ), 0, 600 ),
					'actions'     => mb_substr( trim( (string) preg_replace( '/\s+/', ' ', wp_strip_all_tags( (string) ( $result['actions'] ?? '' ) ) ) ), 0, 300 ),
				);
			}
		}
		$out['not_run'] = array_map( 'strval', array_keys( (array) ( $all['async'] ?? array() ) ) );
		return $out;
	}

	/** The files of wp-admin that Site Health needs outside its page (each path a constant). */
	private static function load(): void {
		$dir = ABSPATH . 'wp-admin/includes/';
		if ( is_readable( $dir . 'class-wp-debug-data.php' ) ) {
			require_once ABSPATH . 'wp-admin/includes/class-wp-debug-data.php';
		}
		if ( is_readable( $dir . 'class-wp-site-health.php' ) ) {
			require_once ABSPATH . 'wp-admin/includes/class-wp-site-health.php';
		}
		if ( is_readable( $dir . 'update.php' ) ) {
			require_once ABSPATH . 'wp-admin/includes/update.php';
		}
		if ( is_readable( $dir . 'plugin.php' ) ) {
			require_once ABSPATH . 'wp-admin/includes/plugin.php';
		}
		if ( is_readable( $dir . 'misc.php' ) ) {
			require_once ABSPATH . 'wp-admin/includes/misc.php';
		}
		if ( is_readable( $dir . 'file.php' ) ) {
			require_once ABSPATH . 'wp-admin/includes/file.php';
		}
		if ( is_readable( $dir . 'theme.php' ) ) {
			require_once ABSPATH . 'wp-admin/includes/theme.php';
		}
	}
}
