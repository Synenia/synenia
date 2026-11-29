<?php
/**
 * Options: the raw stored value and autoload flag, read and written straight in the table
 * (no filters, no object cache), so what comes back is exactly what was there.
 */

namespace Synenia\Journal\Targets;

use Synenia\Journal\Target_Type;
use WP_Error;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

final class Option_Target implements Target_Type {

	public function type(): string {
		return 'option';
	}

	public function snapshot( string $id ): ?array {
		global $wpdb;
		$row = $wpdb->get_row( $wpdb->prepare( "SELECT option_value, autoload FROM {$wpdb->options} WHERE option_name = %s LIMIT 1", $id ), ARRAY_A );
		return $row ? array(
			'value'    => (string) $row['option_value'],
			'autoload' => (string) $row['autoload'],
		) : null;
	}

	public function restore( string $id, ?array $state ) {
		global $wpdb;
		$exists = null !== $this->snapshot( $id );
		if ( null === $state ) {
			$ok = $exists ? false !== $wpdb->delete( $wpdb->options, array( 'option_name' => $id ) ) : true;
		} elseif ( $exists ) {
			$ok = false !== $wpdb->update( $wpdb->options, array( 'option_value' => $state['value'], 'autoload' => $state['autoload'] ), array( 'option_name' => $id ) );
		} else {
			$ok = false !== $wpdb->insert( $wpdb->options, array( 'option_name' => $id, 'option_value' => $state['value'], 'autoload' => $state['autoload'] ) );
		}
		wp_cache_delete( $id, 'options' );
		wp_cache_delete( 'alloptions', 'options' );
		wp_cache_delete( 'notoptions', 'options' );
		return $ok ? true : new WP_Error( 'synenia_restore_failed', 'Could not restore option ' . $id . ': ' . $wpdb->last_error );
	}

	/** A different list of active plugins, or another theme, loads different PHP. */
	public function runs_php( string $id ): bool {
		return in_array( $id, array( 'active_plugins', 'active_sitewide_plugins', 'template', 'stylesheet', 'template_root', 'stylesheet_root' ), true );
	}

	public function label( string $id ): string {
		return $id;
	}
}
