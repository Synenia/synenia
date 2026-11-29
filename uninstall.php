<?php
/**
 * Uninstall: what is removed follows Synenia › Settings › Uninstall (all on by default).
 * journal = change journal; log = call log; agent = agent user and its passwords;
 * snippets = data folder (snippets and backups). Settings, accesses, rules, procedures, permissions per
 * person and the writing switch always go. The license key stays: it belongs to Synenia Pro, whose
 * uninstall removes it. The list of what Synenia keeps is in src/Storage/Data.php.
 */

if ( ! defined( 'WP_UNINSTALL_PLUGIN' ) ) {
	exit;
}

global $wpdb;

$synenia_settings = get_option( 'synenia_settings', array() );
$synenia_remove   = array_merge(
	array(
		'journal' => true,
		'log'     => true,
		'agent'   => true,
		'snippets' => true,
	),
	is_array( $synenia_settings['uninstall'] ?? null ) ? array_map( 'boolval', $synenia_settings['uninstall'] ) : array()
);

// What Synenia keeps on a site is listed in one place: Storage\Data.
require_once __DIR__ . '/src/Storage/Data.php';

foreach ( Synenia\Storage\Data::removed( Synenia\Storage\Data::TABLES, $synenia_remove ) as $synenia_table ) {
	$wpdb->query( "DROP TABLE IF EXISTS {$wpdb->prefix}{$synenia_table}" ); // phpcs:ignore
}
// The accesses Synenia created on the users of the site go with it (same choice as the old agent user).
if ( $synenia_remove['agent'] && class_exists( 'WP_Application_Passwords' ) ) {
	foreach ( (array) get_option( 'synenia_passwords', array() ) as $synenia_uuid => $synenia_user ) {
		WP_Application_Passwords::delete_application_password( (int) $synenia_user, (string) $synenia_uuid );
	}
}
foreach ( array_merge( Synenia\Storage\Data::removed( Synenia\Storage\Data::OPTIONS, $synenia_remove ), Synenia\Storage\Data::RETIRED_OPTIONS ) as $synenia_option ) {
	delete_option( $synenia_option );
}
foreach ( Synenia\Storage\Data::USER_META as $synenia_meta ) {
	delete_metadata( 'user', 0, $synenia_meta, '', true );
}
foreach ( Synenia\Storage\Data::CRON as $synenia_hook ) {
	wp_clear_scheduled_hook( $synenia_hook );
}

$synenia_agent = get_user_by( 'login', 'synenia-agent' );
if ( $synenia_agent && $synenia_remove['agent'] ) {
	if ( class_exists( 'WP_Application_Passwords' ) ) {
		WP_Application_Passwords::delete_all_application_passwords( $synenia_agent->ID );
	}
	require_once ABSPATH . 'wp-admin/includes/user.php';
	// Content written by the agent goes to another administrator: never deleted with the user.
	$synenia_heir = get_users(
		array(
			'role'    => 'administrator',
			'exclude' => array( $synenia_agent->ID ),
			'number'  => 1,
			'orderby' => 'ID',
			'fields'  => 'ID',
		)
	);
	if ( $synenia_heir ) {
		if ( is_multisite() ) {
			require_once ABSPATH . 'wp-admin/includes/ms.php';
			revoke_super_admin( $synenia_agent->ID );
		}
		wp_delete_user( $synenia_agent->ID, (int) $synenia_heir[0] );
	}
}

$synenia_dir = rtrim( WP_CONTENT_DIR, '/\\' ) . '/synenia';
if ( $synenia_remove['snippets'] && is_dir( $synenia_dir ) ) {
	$synenia_items = new RecursiveIteratorIterator(
		new RecursiveDirectoryIterator( $synenia_dir, FilesystemIterator::SKIP_DOTS ),
		RecursiveIteratorIterator::CHILD_FIRST
	);
	foreach ( $synenia_items as $synenia_item ) {
		if ( $synenia_item->isDir() && ! $synenia_item->isLink() ) {
			@rmdir( $synenia_item->getPathname() ); // phpcs:ignore
		} else {
			@unlink( $synenia_item->getPathname() ); // phpcs:ignore
		}
	}
	@rmdir( $synenia_dir ); // phpcs:ignore
}
