<?php
/**
 * Log: what happened to the plugin and the site outside the agent calls (writing switch,
 * license, accesses, owner accounts, automatic restores). The calls are in MCP Activity.
 */

namespace Synenia\Admin\Pages;

use Synenia\Admin\Admin;
use Synenia\Admin\Layout;
use Synenia\Admin\View;
use Synenia\Storage\Log_Query;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

final class Log_Page {

	const PER_PAGE = 50;

	public static function render(): void {
		Layout::open( __( 'Log', 'synenia' ) );
		$get   = static fn( string $key ): string => isset( $_GET[ $key ] ) ? sanitize_text_field( wp_unslash( $_GET[ $key ] ) ) : ''; // phpcs:ignore
		$from  = preg_match( '/^\d{4}-\d{2}-\d{2}$/', $get( 'from' ) ) ? $get( 'from' ) : '';
		$to    = preg_match( '/^\d{4}-\d{2}-\d{2}$/', $get( 'to' ) ) ? $get( 'to' ) : '';
		$kinds = self::kinds();
		$kind  = isset( $kinds[ $get( 'kind' ) ] ) ? $get( 'kind' ) : '';
		$text  = $get( 's' );
		$paged = max( 1, (int) $get( 'paged' ) );

		$filters = array(
			'view'      => 'system',
			'since'     => $from ? get_gmt_from_date( $from . ' 00:00:00' ) : '',
			'until'     => $to ? get_gmt_from_date( $to . ' 23:59:59' ) : '',
			'abilities' => $kind ? array_map( static fn( $event ) => 'system/' . $event, self::GROUPS[ $kind ] ) : array(),
			'search'    => $text,
		);
		$rows  = Log_Query::query( $filters, self::PER_PAGE, ( $paged - 1 ) * self::PER_PAGE );
		$total = Log_Query::count( $filters );

		echo Layout::filter_box( Layout::active_filters( array( $from, $to, $kind, $text ) ) ); // phpcs:ignore
		echo '<form method="get" class="synenia-card synenia-filters"><input type="hidden" name="page" value="synenia-log">';
		echo '<fieldset><legend>' . esc_html__( 'Date', 'synenia' ) . '</legend><input type="date" name="from" value="' . esc_attr( $from ) . '"> – <input type="date" name="to" value="' . esc_attr( $to ) . '"></fieldset>';
		echo '<fieldset><legend>' . esc_html__( 'About', 'synenia' ) . '</legend><select name="kind"><option value="">' . esc_html__( 'Everything', 'synenia' ) . '</option>';
		foreach ( $kinds as $value => $label ) {
			echo '<option value="' . esc_attr( $value ) . '"' . selected( $value, $kind, false ) . '>' . esc_html( $label ) . '</option>';
		}
		echo '</select></fieldset>';
		echo '<fieldset class="is-grow"><legend>' . esc_html__( 'Search', 'synenia' ) . '</legend><input type="search" name="s" value="' . esc_attr( $text ) . '"></fieldset>';
		echo '<div class="synenia-filter-actions"><button class="button button-primary">' . esc_html__( 'Filter', 'synenia' ) . '</button> <a href="' . esc_url( Admin::page_url( array(), 'synenia-log' ) ) . '">' . esc_html__( 'Reset', 'synenia' ) . '</a></div>';
		echo '</form></details>';
		/* translators: %d: number of entries. */
		echo '<p class="synenia-muted synenia-count">' . esc_html( sprintf( _n( '%d entry', '%d entries', $total, 'synenia' ), $total ) ) . Layout::help( __( 'What happened to Synenia on this site outside the agent calls: writing switched on or off, license, accesses, owner accounts, automatic restores. The calls of the agents are in MCP Activity.', 'synenia' ) ) . '</p>'; // phpcs:ignore

		echo '<div class="synenia-card synenia-flush"><table class="synenia-table synenia-log"><thead><tr>';
		foreach ( array( __( 'Date', 'synenia' ), __( 'About', 'synenia' ), __( 'What happened', 'synenia' ), __( 'By', 'synenia' ) ) as $head ) {
			echo '<th>' . esc_html( $head ) . '</th>';
		}
		echo '</tr></thead><tbody>';
		if ( ! $rows ) {
			echo '<tr><td colspan="4" class="synenia-muted">' . esc_html__( 'Nothing here yet.', 'synenia' ) . '</td></tr>';
		}
		foreach ( $rows as $row ) {
			$time    = strtotime( $row['created'] . ' UTC' );
			$event   = substr( (string) $row['ability'], strlen( 'system/' ) );
			$details = json_decode( (string) $row['input'], true );
			$details = is_array( $details ) ? $details : array();
			$group   = self::group_of( $event );
			$day     = wp_date( 'Y', $time ) === wp_date( 'Y' ) ? 'j M' : 'j M Y';
			$user    = get_userdata( (int) $row['user_id'] );
			echo '<tr>';
			echo '<td class="synenia-cell-date" title="' . esc_attr( View::datetime( $time ) ) . '"><strong>' . esc_html( wp_date( $day, $time ) ) . '</strong> <span class="synenia-muted">' . esc_html( wp_date( 'H:i', $time ) ) . '</span></td>';
			echo '<td class="synenia-cell-module">' . Layout::badge( $kinds[ $group ] ?? $event, self::KIND_STYLE[ $group ] ?? 'muted' ) . '</td>'; // phpcs:ignore
			echo '<td><strong>' . esc_html( self::describe( $event, $details ) ) . '</strong>' . self::extra( $event, $details ) . '</td>'; // phpcs:ignore
			echo '<td class="synenia-cell-user"><span class="dashicons dashicons-admin-users"></span> ' . esc_html( $user ? $user->user_login : ( (int) $row['user_id'] ? '#' . (int) $row['user_id'] : __( 'Synenia', 'synenia' ) ) ) . '</td>';
			echo '</tr>';
		}
		echo '</tbody></table>';
		if ( $total > self::PER_PAGE ) {
			echo '<div class="synenia-pages">' . paginate_links( // phpcs:ignore
				array(
					'base'    => add_query_arg( 'paged', '%#%' ),
					'format'  => '',
					'current' => $paged,
					'total'   => (int) ceil( $total / self::PER_PAGE ),
				)
			) . '</div>';
		}
		echo '</div>';
		Layout::close();
	}

	/** Events by subject, for the filter and the badge. */
	const GROUPS = array(
		'writing' => array( 'writing-on', 'writing-off', 'ai-writing-setting', 'settings-guarded' ),
		'license' => array( 'key-saved', 'key-removed' ),
		'access'  => array( 'agent-password-created', 'agent-passwords-revoked', 'accesses-revoked-on-deactivation', 'access-level', 'access-revoked', 'legacy-user-removed', 'access-map', 'access-permissions', 'access-oauth-created', 'oauth-setting', 'oauth-chatgpt-setting', 'oauth-off-setting', 'preview-link-revoked', 'preview-links-revoked' ),
		'owner'   => array( 'owner-account-created', 'owner-account-changed' ),
		'safety'  => array( 'call-fatal', 'builder-data-refused', 'snippets-file', 'sandbox-file', 'ask-run-php-setting', 'ask-write-php-setting' ),
		'procedures' => array( 'procedures-imported' ),
	);

	const KIND_STYLE = array(
		'writing' => 'write',
		'license' => 'pro',
		'access'  => 'read',
		'owner'   => 'danger',
		'safety'  => 'error',
		'procedures' => 'read',
	);

	public static function kinds(): array {
		return array(
			'writing' => __( 'Writing', 'synenia' ),
			'license' => __( 'License', 'synenia' ),
			'access'  => __( 'Accesses', 'synenia' ),
			'owner'   => __( 'Owner accounts', 'synenia' ),
			'safety'  => __( 'Safety', 'synenia' ),
			'procedures' => __( 'Procedures', 'synenia' ),
		);
	}

	public static function group_of( string $event ): string {
		foreach ( self::GROUPS as $group => $events ) {
			if ( in_array( $event, $events, true ) ) {
				return $group;
			}
		}
		return '';
	}

	/** An event in words. Unknown events keep their name. */
	public static function describe( string $event, array $d ): string {
		$s = static fn( string $key ): string => is_scalar( $d[ $key ] ?? null ) ? (string) $d[ $key ] : '';
		switch ( $event ) {
			case 'writing-on':
				if ( 'ai' === $s( 'by' ) ) {
					/* translators: 1: user login, 2: end time. */
					return sprintf( __( 'Writing turned on by the AI of %1$s, until %2$s', 'synenia' ), $s( 'user' ), $s( 'until' ) );
				}
				return __( 'Writing turned on', 'synenia' );
			case 'ai-writing-setting':
				return 'allowed' === $s( 'state' ) ? __( 'The AI may now turn writing on', 'synenia' ) : __( 'The AI may no longer turn writing on', 'synenia' );
			case 'ask-run-php-setting':
				return 'on' === $s( 'state' ) ? __( 'Running PHP asks for confirmation again', 'synenia' ) : __( 'Running PHP no longer asks for confirmation', 'synenia' );
			case 'ask-write-php-setting':
				return 'on' === $s( 'state' ) ? __( 'Writing PHP the site loads asks for confirmation again', 'synenia' ) : __( 'Writing PHP the site loads no longer asks for confirmation', 'synenia' );
			case 'settings-guarded':
				return __( 'An AI tried to change a protected setting: left as it was', 'synenia' );
			case 'procedures-imported':
				/* translators: 1: new procedures, 2: replaced, 3: site the file comes from. */
				return sprintf( __( 'Procedures imported from a file: %1$d new, %2$d replaced (exported from %3$s)', 'synenia' ), (int) $s( 'new' ), (int) $s( 'replaced' ), '' !== $s( 'from' ) ? $s( 'from' ) : '?' );
			case 'snippets-file':
			case 'sandbox-file': // Its name before 0.44.
				/* translators: %s: file name. */
				return sprintf( 'on' === $s( 'state' ) ? __( 'Snippet "%s" enabled from the back end', 'synenia' ) : __( 'Snippet "%s" disabled from the back end', 'synenia' ), $s( 'file' ) );
			case 'writing-off':
				return __( 'Writing turned off', 'synenia' );
			case 'key-saved':
				return __( 'License saved', 'synenia' );
			case 'key-removed':
				return __( 'License removed', 'synenia' );
			case 'agent-password-created':
				/* translators: 1: access name, 2: user. */
				return sprintf( __( 'Access "%1$s" created for %2$s', 'synenia' ), $s( 'access' ), $s( 'user' ) );
			case 'agent-passwords-revoked':
				return __( 'All accesses revoked', 'synenia' );
			case 'accesses-revoked-on-deactivation':
				/* translators: %s: the accesses, as "user: name". */
				return sprintf( __( 'Synenia deactivated: its accesses were revoked (%s)', 'synenia' ), $s( 'accesses' ) );
			case 'access-level':
				/* translators: 1: access name, 2: level. */
				return sprintf( __( 'Access "%1$s" set to %2$s', 'synenia' ), $s( 'access' ), ucfirst( $s( 'level' ) ) );
			case 'access-revoked':
				/* translators: %s: access name. */
				return sprintf( __( 'Access "%s" revoked', 'synenia' ), $s( 'access' ) );
			case 'preview-link-revoked':
				/* translators: %s: post id. */
				return sprintf( __( 'Preview link of post %s closed', 'synenia' ), $s( 'post' ) );
			case 'preview-links-revoked':
				/* translators: %s: how many links. */
				return sprintf( __( 'All preview links closed (%s)', 'synenia' ), $s( 'links' ) );
			case 'access-map':
				/* translators: %s: user. */
				return sprintf( __( 'Permissions of "%s" changed', 'synenia' ), $s( 'user' ) );
			case 'access-oauth-created':
				/* translators: 1: client name, 2: user login. */
				return sprintf( __( '%1$s connected with OAuth as "%2$s"', 'synenia' ), $s( 'access' ), $s( 'user' ) );
			case 'oauth-setting':
				return 'on' === $s( 'state' ) ? __( 'Connections by signing in (OAuth) allowed', 'synenia' ) : __( 'Connections by signing in (OAuth) no longer allowed', 'synenia' );
			case 'oauth-chatgpt-setting':
				return 'on' === $s( 'state' ) ? __( 'ChatGPT allowed to connect by signing in', 'synenia' ) : __( 'ChatGPT no longer allowed to connect by signing in', 'synenia' );
			case 'oauth-off-setting':
				return 'on' === $s( 'state' ) ? __( 'OAuth turned off for the whole site, other plugins included', 'synenia' ) : __( 'OAuth of other plugins no longer turned off', 'synenia' );
			case 'access-permissions': // The switch of all the permissions, until 0.32: kept to read old entries.
				return 'on' === $s( 'state' ) ? __( 'Per-user permissions switched on', 'synenia' ) : __( 'Per-user permissions switched off', 'synenia' );
			case 'legacy-user-removed':
				return __( 'Shared user of the previous versions deleted', 'synenia' );
			case 'owner-account-created':
				/* translators: 1: user login, 2: who did it. */
				return sprintf( __( 'Owner account "%1$s" created by %2$s', 'synenia' ), $s( 'owner' ), $s( 'by' ) );
			case 'owner-account-changed':
				/* translators: 1: user login, 2: who did it. */
				return sprintf( __( 'Owner account "%1$s" changed by %2$s', 'synenia' ), $s( 'owner' ), $s( 'by' ) );
			case 'call-fatal':
				/* translators: %s: ability name. */
				return sprintf( __( 'Fatal error during %s: the call stopped and its work may be half done', 'synenia' ), $s( 'ability' ) );
			case 'builder-data-refused':
				/* translators: %s: post id. */
				return sprintf( __( 'An AI tried to save the Elementor data of post %s cut short or with redacted keys: not saved', 'synenia' ), $s( 'post' ) );
		}
		return $event;
	}

	/** Second line of an event: the details the sentence does not say. */
	private static function extra( string $event, array $d ): string {
		$said = array(
			'agent-password-created' => array( 'access', 'level', 'user' ),
			'agent-passwords-revoked' => array( 'user' ),
			'accesses-revoked-on-deactivation' => array( 'accesses' ),
			'access-level'           => array( 'access', 'level' ),
			'access-revoked'         => array( 'access', 'user' ),
			'preview-link-revoked'   => array( 'post' ),
			'preview-links-revoked'  => array( 'links' ),
			'legacy-user-removed'    => array( 'user' ),
			'access-map'             => array( 'user' ),
			'access-oauth-created'   => array( 'user', 'access' ),
			'oauth-setting'          => array( 'state' ),
			'oauth-off-setting'      => array( 'state' ),
			'oauth-chatgpt-setting'  => array( 'state' ),
			'access-permissions'     => array( 'state' ),
			'owner-account-created'  => array( 'owner', 'by' ),
			'owner-account-changed'  => array( 'owner', 'by' ),
			'call-fatal'             => array( 'ability' ),
			'builder-data-refused'   => array( 'post' ),
		);
		$parts = array();
		foreach ( $d as $key => $value ) {
			if ( in_array( $key, $said[ $event ] ?? array(), true ) || '' === $value || array() === $value ) {
				continue;
			}
			$parts[] = $key . ': ' . ( is_scalar( $value ) ? (string) $value : (string) wp_json_encode( $value, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE ) );
		}
		$html = $parts ? '<span class="synenia-via">' . esc_html( mb_substr( implode( ' · ', $parts ), 0, 300 ) ) . '</span>' : '';
		if ( 'call-fatal' === $event && is_string( $d['ability'] ?? null ) ) {
			$html .= '<span class="synenia-via"><a href="' . esc_url( Admin::page_url( array( 's' => $d['ability'], 'outcome' => 'restored' ), 'synenia-journal' ) ) . '">' . esc_html__( 'See the call in MCP Activity', 'synenia' ) . '</a></span>';
		}
		return $html;
	}
}
