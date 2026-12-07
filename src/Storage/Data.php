<?php
/**
 * Everything Synenia keeps on a site, in one list: options, user meta, tables, scheduled hooks.
 *
 * The classes that use an option keep its name in a constant of their own; this list is what
 * uninstall.php and the migrations read, and a unit test fails when the code uses a name that
 * is not here. Pure, and with no dependency on the rest of the plugin: uninstall.php loads this
 * file alone.
 *
 * Groups follow Settings › Uninstall: "log" and "journal" go only when their box is ticked;
 * "keep" never goes with Synenia (the license key: Synenia Pro owns it and removes it with its own
 * uninstall); everything else (settings, accesses, rules, procedures, the writing switch) always goes.
 */

namespace Synenia\Storage;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

final class Data {

	const ALWAYS  = 'always';
	const LOG     = 'log';
	const JOURNAL = 'journal';
	const KEEP    = 'keep';

	/** Option name => group. */
	const OPTIONS = array(
		// State of the plugin.
		'synenia_version'            => self::ALWAYS,  // Version that last ran on the site.
		'synenia_schema'             => self::ALWAYS,  // Number of the last migration applied.
		'synenia_db_version'         => self::LOG,     // Structure of the call log table.
		'synenia_journal_db_version' => self::JOURNAL, // Structure of the change journal table.
		// What the administrators set.
		'synenia_settings'           => self::ALWAYS,
		'synenia_license'            => self::KEEP,    // Key of Synenia Pro: its uninstall removes it, never this one.
		'synenia_site_rules'         => self::ALWAYS,
		'synenia_procedures'         => self::ALWAYS,  // Switched off, steps of this site, own procedures.
		'synenia_procedure_pack'     => self::ALWAYS,  // Procedures received with the license.
		// Access and writing.
		'synenia_passwords'          => self::ALWAYS,  // Application passwords created as accesses.
		'synenia_writing'            => self::ALWAYS,
		'synenia_writing_ai'         => self::ALWAYS,  // Window opened by an AI.
		'synenia_seen_areas'         => self::ALWAYS,  // Areas of other plugins seen in the permissions.
		'synenia_snippets_test_key'  => self::ALWAYS,  // Signs the tokens of the test-only snippets (Synenia Pro).
		'synenia_inspect_key'        => self::ALWAYS,  // Signs the requests render-page inspects (template and PHP errors).
		'synenia_preview_links'      => self::ALWAYS,  // Preview links of drafts (sha256 of the token, post, who, until).
		'synenia_snippets_not_loaded' => self::ALWAYS, // The set of snippets the Log heard were not loaded (Safety\Snippets_Move).
		// Diagnostics.
		'synenia_connection_check'   => self::ALWAYS,
		'synenia_connection_check_ran' => self::ALWAYS, // When the checks were run again from Access.
		'synenia_routine_try'        => self::ALWAYS,  // Last try of the Site check routine.
		'synenia_mail_log'           => self::ALWAYS,
	);

	/** Options of previous versions: the migrations remove them, and so does the uninstall. */
	const RETIRED_OPTIONS = array(
		'synenia_pro_token',       // Sessions, gone with 0.12.
		'synenia_pro_revoked',
		'synenia_write_until',
		'synenia_connections',     // Signed authorizations per password, gone with 0.13.
		'synenia_access',          // The shared agent user, gone with 0.20.
		'synenia_legacy_adopted',  // Flag of the 0.20 migration, replaced by synenia_schema.
		'synenia_owner_alerts',
		'synenia_procedure_steps', // Moved into synenia_procedures with 0.30.
		'synenia_sandbox_test_key', // Renamed synenia_snippets_test_key with 0.44.
	);

	/** User meta: the permissions of each person, the state of a pending account connection. */
	const USER_META = array( 'synenia_map', 'synenia_connect_state', 'synenia_snippets_notice', 'synenia_content_types_closed', 'synenia_start_closed', 'synenia_start_hidden' );

	/** Table name without the prefix => group. */
	const TABLES = array(
		'synenia_log'     => self::LOG,
		'synenia_changes' => self::JOURNAL,
	);

	/** Scheduled hooks. */
	const CRON = array( 'synenia_cleanup' );

	/**
	 * The names of a list (OPTIONS or TABLES) an uninstall removes.
	 *
	 * @param array<string, string> $list  Name => group.
	 * @param array<string, bool>   $flags Group => whether its box is ticked ("log", "journal").
	 * @return string[]
	 */
	public static function removed( array $list, array $flags ): array {
		$out = array();
		foreach ( $list as $name => $group ) {
			if ( self::KEEP !== $group && ( self::ALWAYS === $group || ! empty( $flags[ $group ] ) ) ) {
				$out[] = $name;
			}
		}
		return $out;
	}

	/** Every name Synenia uses or used for an option. */
	public static function known_options(): array {
		return array_merge( array_keys( self::OPTIONS ), self::RETIRED_OPTIONS );
	}
}
