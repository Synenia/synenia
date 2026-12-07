<?php

namespace Synenia\Modules\Wp_Super_Cache\Abilities;

use Synenia\Journal\Target;
use Synenia\Kernel\Ability;
use Synenia\Kernel\Call;
use Synenia\Kernel\Risk;
use Synenia\Kernel\Schema;
use Synenia\Modules\Wp_Super_Cache\Config;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

final class Set_Setting extends Ability {

	public $name        = 'wpsc-set-setting';
	public $label       = 'WP Super Cache: change a setting';
	public $description = 'Changes one setting of WP Super Cache, through the plugin\'s own function (as its Advanced page does): field is one of the names in can_change of synenia/wpsc-get-settings, value its new value (whole number, true/false, or a list of texts for the pages, cookies and browsers never cached: each is a regular expression, matched as ~item~). For a list, mode add or remove changes only the items sent; set (default) replaces the whole list. Call with dry_run first to see the value before and after. The change journal keeps wp-cache-config.php: synenia/undo-change puts it back. Turning the cache on or off and the expert mode stay in wp-admin.';
	public $category    = 'wp-super-cache';
	public $risk        = Risk::DESTRUCTIVE;
	public $frontend    = true;
	public $health      = 'always';

	public function schema(): array {
		return Schema::object(
			array(
				'field' => array(
					'type' => 'string',
					'enum' => array_keys( Config::FIELDS ),
				),
				'value' => array( 'type' => array( 'integer', 'boolean', 'array' ) ),
				'mode'  => array(
					'type'        => 'string',
					'enum'        => array( 'set', 'add', 'remove' ),
					'description' => 'For a list: set replaces it (default), add and remove change only the items sent.',
				),
			),
			array( 'field', 'value' )
		);
	}

	public function targets( Call $call ): array {
		return array( Target::file( Config::path() ) );
	}

	/**
	 * The new value, checked, with a list merged as mode says, or a WP_Error.
	 *
	 * @param array $input  The input.
	 * @param mixed $before The value now in the file.
	 * @return mixed
	 */
	private static function new_value( array $input, $before ) {
		$field = (string) ( $input['field'] ?? '' );
		$value = Config::value( $field, $input['value'] ?? null );
		if ( is_wp_error( $value ) ) {
			return $value;
		}
		if ( 'cache_compression' === $field && 1 === $value ) {
			$why = Config::compression_refusal( defined( 'WPSC_DISABLE_COMPRESSION' ), (string) ini_get( 'zlib.output_compression' ) );
			if ( '' !== $why ) {
				return new \WP_Error( 'synenia_bad_input', $why );
			}
		}
		$mode = (string) ( $input['mode'] ?? 'set' );
		if ( is_array( $value ) ) {
			return Config::merged_list( $before, $value, $mode );
		}
		return $value;
	}

	/** @return array<string, mixed> parse() of the file now. */
	private static function now(): array {
		clearstatcache( true, Config::path() );
		return is_readable( Config::path() ) ? Config::parse( (string) file_get_contents( Config::path() ) ) : array(); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents
	}

	public function plan( Call $call ) {
		$field  = (string) ( $call->input['field'] ?? '' );
		$before = self::now()[ $field ] ?? null;
		$value  = self::new_value( $call->input, $before );
		if ( is_wp_error( $value ) ) {
			return array( 'would_fail' => $value->get_error_message() );
		}
		$plan = array(
			'field'  => $field,
			'what'   => Config::FIELDS[ $field ]['what'],
			'before' => $before,
			'after'  => $value,
		);
		$warnings = Config::warnings( $field, $before, $value );
		if ( $warnings ) {
			$plan['warnings'] = $warnings;
		}
		return $plan;
	}

	public function run( Call $call ) {
		$field = (string) $call->input['field'];
		global $wp_cache_config_file;
		if ( ! function_exists( 'wp_cache_setting' ) ) {
			return new \WP_Error( 'synenia_not_available', 'WP Super Cache is not loaded on this request: the user changes this setting in Settings › WP Super Cache.' );
		}
		if ( empty( $wp_cache_config_file ) || ! is_writable( Config::path() ) ) {
			return new \WP_Error( 'synenia_not_writable', 'The settings file of WP Super Cache cannot be written by the web server: the user changes this setting in Settings › WP Super Cache.' );
		}
		$before = self::now()[ $field ] ?? null;
		$value  = self::new_value( $call->input, $before );
		if ( is_wp_error( $value ) ) {
			return $value;
		}
		wp_cache_setting( $field, $value );
		$after = self::now()[ $field ] ?? null;
		if ( $after !== $value ) {
			// The pipeline puts the file back from the journal when the call fails.
			return new \WP_Error( 'synenia_verify_failed', 'WP Super Cache did not keep the new value of ' . $field . ' in its file: Synenia put the file back as it was. Let the user set it in Settings › WP Super Cache.' );
		}
		self::follow_up( $field, $before, $after );
		return array(
			'field'    => $field,
			'before'   => $before,
			'after'    => $after,
			'warnings' => Config::warnings( $field, $before, $after ),
			'next'     => 'wp_cache_preload_on' === $field && $value ? 'Start the preload with synenia/wpsc-preload action start.' : 'Check with synenia/render-page twice on a page that the second visit comes from the cache.',
		);
	}

	/**
	 * What WP Super Cache's own page does after these settings (#108): the preload event follows the
	 * preload settings; a change of compression empties the cache, whose copies are of the other kind.
	 *
	 * @param mixed $before Value before.
	 * @param mixed $after  Value after.
	 */
	private static function follow_up( string $field, $before, $after ): void {
		if ( in_array( $field, array( 'wp_cache_preload_on', 'wp_cache_preload_interval' ), true ) && function_exists( 'wp_next_scheduled' ) ) {
			global $wp_cache_preload_on, $wp_cache_preload_interval;
			$next   = wp_next_scheduled( 'wp_cache_full_preload_hook' );
			$should = ! empty( $wp_cache_preload_on ) && (int) $wp_cache_preload_interval > 0;
			if ( $next && ( ! $should || 'wp_cache_preload_interval' === $field ) ) {
				if ( function_exists( 'wpsc_reset_preload_counter' ) ) {
					wpsc_reset_preload_counter();
				}
				if ( function_exists( 'wpsc_create_stop_preload_flag' ) ) {
					wpsc_create_stop_preload_flag();
				}
				wp_unschedule_event( $next, 'wp_cache_full_preload_hook' );
				$next = 0;
			}
			if ( ! $next && $should ) {
				wp_schedule_single_event( time() + (int) $wp_cache_preload_interval * 60, 'wp_cache_full_preload_hook' );
			}
		}
		if ( 'cache_compression' === $field && (int) $before !== (int) $after ) {
			global $cache_path;
			if ( function_exists( 'prune_super_cache' ) && ! empty( $cache_path ) ) {
				prune_super_cache( $cache_path, true );
			}
			delete_option( 'super_cache_meta' );
		}
	}
}
