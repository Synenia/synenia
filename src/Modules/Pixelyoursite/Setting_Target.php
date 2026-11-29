<?php
/**
 * One group of settings of PixelYourSite (pys_core, pys_facebook, …) in the table of the plugin.
 *
 * PixelYourSite 11.4+ and 12.6+ keep their settings in {prefix}pys_options (option_name,
 * option_value, migrated), not in wp_options; wp_options is only its fallback when the table
 * cannot be written. The journal keeps the row as it is in the table.
 *
 * PixelYourSite reads the row from the database on every request (Settings::maybeLoad) and keeps no
 * copy in the object cache: the only thing it caches there is whether the table exists
 * (pys_options_table_exists, group pys). So a restore written with $wpdb is seen at once, also with
 * Redis or Memcached. Studied on free 11.4.7 and Pro 12.6.11.2.
 */

namespace Synenia\Modules\Pixelyoursite;

use Synenia\Journal\Target_Type;
use WP_Error;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

final class Setting_Target implements Target_Type {

	public function type(): string {
		return Catalog::TARGET_TYPE;
	}

	public function snapshot( string $id ): ?array {
		global $wpdb;
		$table = self::table();
		if ( null === $table ) {
			return null;
		}
		$row = $wpdb->get_row( $wpdb->prepare( "SELECT option_value, migrated FROM {$table} WHERE option_name = %s LIMIT 1", $id ), ARRAY_A ); // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- table name built from the prefix.
		return $row ? array(
			'value'    => (string) $row['option_value'],
			'migrated' => (int) $row['migrated'],
		) : null;
	}

	public function restore( string $id, ?array $state ) {
		global $wpdb;
		$table = self::table();
		if ( null === $table ) {
			return null === $state ? true : new WP_Error( 'synenia_restore_failed', 'The settings table of PixelYourSite is gone: ' . $id . ' cannot be put back.' );
		}
		$exists = null !== $this->snapshot( $id );
		if ( null === $state ) {
			$ok = $exists ? false !== $wpdb->delete( $table, array( 'option_name' => $id ) ) : true;
		} elseif ( $exists ) {
			$ok = false !== $wpdb->update( $table, array( 'option_value' => (string) $state['value'], 'migrated' => (int) ( $state['migrated'] ?? 1 ) ), array( 'option_name' => $id ) );
		} else {
			$ok = false !== $wpdb->insert( $table, array( 'option_name' => $id, 'option_value' => (string) $state['value'], 'migrated' => (int) ( $state['migrated'] ?? 1 ) ) );
		}
		return $ok ? true : new WP_Error( 'synenia_restore_failed', 'Could not restore the PixelYourSite setting ' . $id . ': ' . $wpdb->last_error );
	}

	public function label( string $id ): string {
		return 'PixelYourSite setting ' . $id;
	}

	public function runs_php( string $id ): bool {
		return false;
	}

	/** @var array<string, true> Tables seen in this request (only "there": the plugin may create it later). */
	private static $exists = array();

	/** The table of the plugin, or null when it does not exist. */
	private static function table(): ?string {
		global $wpdb;
		$table = $wpdb->prefix . 'pys_options';
		if ( ! isset( self::$exists[ $table ] ) ) {
			// Compared without case: with lower_case_table_names MySQL answers in lower case.
			if ( 0 !== strcasecmp( $table, (string) $wpdb->get_var( $wpdb->prepare( 'SHOW TABLES LIKE %s', $wpdb->esc_like( $table ) ) ) ) ) {
				return null;
			}
			self::$exists[ $table ] = true;
		}
		return $table;
	}
}
