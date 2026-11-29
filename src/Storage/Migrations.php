<?php
/**
 * Changes to the data of a site between versions, as numbered steps. Each site remembers the
 * number of the last step it applied (option synenia_schema) and runs the ones after it, in
 * order, once.
 *
 * Rules for a new step: add it at the end with the next number, never change or renumber an
 * existing one, and write it so that running it twice does no harm (a request may stop half
 * way, and a site that had no number yet runs every step from the first).
 *
 * The structure of the two tables is not here: Call_Log and Wpdb_Journal_Store keep their own
 * version and update the table with dbDelta.
 */

namespace Synenia\Storage;

use Synenia\Connection\Passwords;
use Synenia\Knowledge\Procedures;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

final class Migrations {

	const OPTION = 'synenia_schema';

	/** @return array<int, callable(): void> Step number => what it does. */
	public static function steps(): array {
		return array(
			1 => static fn() => self::remove_retired_options(),
			2 => static fn() => self::adopt_shared_user_accesses(),
			3 => static fn() => self::move_procedure_steps(),
			4 => static fn() => self::rename_sandbox_settings(),
		);
	}

	/**
	 * The steps still to run, in order. Pure.
	 *
	 * @param int               $done  Last step applied.
	 * @param array<int, mixed> $steps Step number => step.
	 * @return array<int, mixed>
	 */
	public static function pending( int $done, array $steps ): array {
		ksort( $steps );
		return array_filter( $steps, static fn( int $number ): bool => $number > $done, ARRAY_FILTER_USE_KEY );
	}

	public static function init(): void {
		// On init: a step may need the users of WordPress, not loaded yet when the plugin boots.
		add_action( 'init', array( __CLASS__, 'run' ), 1 );
	}

	public static function run(): void {
		$done = (int) get_option( self::OPTION, 0 );
		foreach ( self::pending( $done, self::steps() ) as $number => $step ) {
			$step();
			// Saved after each step: a request that stops half way resumes from the next one.
			update_option( self::OPTION, $number, true );
		}
		if ( get_option( 'synenia_version' ) !== SYNENIA_VERSION ) {
			update_option( 'synenia_version', SYNENIA_VERSION );
		}
	}

	/** 1. Options of the sessions (0.12), of the signed authorizations (0.13), of the old alerts. */
	private static function remove_retired_options(): void {
		foreach ( array( 'synenia_pro_token', 'synenia_pro_revoked', 'synenia_write_until', 'synenia_connections', 'synenia_owner_alerts' ) as $option ) {
			delete_option( $option );
		}
	}

	/**
	 * 2. 0.20: the shared agent user is gone. Its passwords become accesses of the list, so they
	 * keep working and stay limited to MCP. A site that already did it has the old flag.
	 */
	private static function adopt_shared_user_accesses(): void {
		if ( '1' !== get_option( 'synenia_legacy_adopted', '' ) ) {
			Passwords::adopt_legacy();
		}
		delete_option( 'synenia_access' );
		delete_option( 'synenia_legacy_adopted' );
	}

	/** 4. 0.44: Sandbox is called Snippets. The settings that named it keep their choice. */
	private static function rename_sandbox_settings(): void {
		$stored = get_option( \Synenia\Policy\Settings::OPTION, null );
		if ( ! is_array( $stored ) ) {
			return;
		}
		$renamed = self::snippets_settings( $stored );
		if ( $renamed !== $stored ) {
			update_option( \Synenia\Policy\Settings::OPTION, $renamed );
		}
	}

	/**
	 * Stored settings with the names of 0.44: the switched off tools synenia/sandbox-* become
	 * synenia/snippets-*, and the uninstall choice for the data folder moves from "sandbox" to
	 * "snippets". Pure; settings already renamed stay as they are.
	 */
	public static function snippets_settings( array $stored ): array {
		if ( is_array( $stored['disabled_abilities'] ?? null ) ) {
			$stored['disabled_abilities'] = array_values(
				array_unique(
					array_map(
						static fn( $name ) => is_string( $name ) ? (string) preg_replace( '#^synenia/sandbox-#', 'synenia/snippets-', $name ) : $name,
						$stored['disabled_abilities']
					)
				)
			);
		}
		if ( is_array( $stored['uninstall'] ?? null ) && array_key_exists( 'sandbox', $stored['uninstall'] ) ) {
			if ( ! array_key_exists( 'snippets', $stored['uninstall'] ) ) {
				$stored['uninstall']['snippets'] = $stored['uninstall']['sandbox'];
			}
			unset( $stored['uninstall']['sandbox'] );
		}
		return $stored;
	}

	/** 3. 0.30: the steps a site adds to a procedure moved from their own option into synenia_procedures. */
	private static function move_procedure_steps(): void {
		$legacy = get_option( 'synenia_procedure_steps', null );
		if ( null === $legacy ) {
			return;
		}
		$stored = get_option( Procedures::OPTION, array() );
		$stored = is_array( $stored ) ? $stored : array();
		if ( ! is_array( $stored['steps'] ?? null ) && is_array( $legacy ) ) {
			$stored['steps'] = $legacy;
			update_option( Procedures::OPTION, $stored, false );
		}
		delete_option( 'synenia_procedure_steps' );
	}
}
