<?php
/**
 * Access: who connects an AI to this site, what it may do, and from where an AI can come in
 * (the MCP server of Synenia with its tests, the other ways in).
 *
 * There are two ways to connect, with the same two names everywhere on the page: "Sign in with
 * WordPress" (OAuth: the AI app adds this site by its address and the person signs in) and
 * "Connection key" (an application password Synenia makes for one person). Each single link of
 * an AI app to the site is a connection: one row in Connected, whichever way it was made.
 *
 * The role of the user is the ceiling; the map of the user (Policy\Map) switches off, area by area,
 * what the role would allow. Creating and disconnecting is Base; a map is shown here read only and
 * can be removed. Changing it is Synenia Pro's: with a key the add-on draws the editor at the end of
 * the page of the person (Extension::ADMIN_PAGE_END "access") with the helpers below. A map that
 * is already set keeps applying without the key.
 */

namespace Synenia\Admin\Pages;

use Synenia\Admin\Admin;
use Synenia\Admin\Layout;
use Synenia\Admin\View;
use Synenia\Connection\Doctor;
use Synenia\Connection\Doors;
use Synenia\Connection\OAuth;
use Synenia\Connection\Passwords;
use Synenia\Kernel\Risk;
use Synenia\Kernel\Levels;
use Synenia\Policy\Map;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

final class Access_Page {

	/** The two ways to connect, as the query value ?connect= names them. */
	const WAYS = array( 'oauth', 'key' );

	public static function render(): void {
		$user = isset( $_GET['user'] ) ? get_userdata( (int) $_GET['user'] ) : false; // phpcs:ignore
		$way  = isset( $_GET['connect'] ) ? sanitize_key( wp_unslash( (string) $_GET['connect'] ) ) : ''; // phpcs:ignore
		if ( $user ) {
			Layout::open( __( 'Access', 'synenia' ) );
			self::user( $user );
		} elseif ( in_array( $way, self::WAYS, true ) ) {
			Layout::open( __( 'Connect an AI', 'synenia' ) );
			self::connect_page( $way );
		} else {
			Layout::open( __( 'Access', 'synenia' ) );
			self::overview();
		}
		do_action( \Synenia\Kernel\Extension::ADMIN_PAGE_END, 'access' );
		Layout::close();
	}

	/** Short text for a map: "Everything" or how many areas are limited. Pure. */
	public static function summary( array $map ): string {
		if ( ! $map ) {
			return __( 'Everything the role allows', 'synenia' );
		}
		$off  = count( array_keys( $map, Map::OFF, true ) );
		$read = count( array_keys( $map, Map::READ, true ) );
		$bits = array();
		if ( $off ) {
			/* translators: %d: number of areas. */
			$bits[] = sprintf( _n( '%d area off', '%d areas off', $off, 'synenia' ), $off );
		}
		if ( $read ) {
			/* translators: %d: number of areas. */
			$bits[] = sprintf( _n( '%d area read only', '%d areas read only', $read, 'synenia' ), $read );
		}
		return implode( ', ', $bits );
	}

	public static function role_of( \WP_User $user ): string {
		$names = array();
		foreach ( (array) $user->roles as $role ) {
			$names[] = translate_user_role( wp_roles()->role_names[ $role ] ?? $role );
		}
		return $names ? implode( ', ', $names ) : '–';
	}

	/** The visible head of the page: its name and one line under it. */
	private static function head( string $title, string $line, string $aside = '' ): void {
		if ( '' === $aside ) {
			echo '<div class="synenia-page-head"><p class="synenia-page-title" aria-hidden="true">' . esc_html( $title ) . '</p>' . $line . '</div>'; // phpcs:ignore
			return;
		}
		echo '<div class="synenia-page-head has-aside"><div><p class="synenia-page-title" aria-hidden="true">' . esc_html( $title ) . '</p>' . $line . '</div>' . $aside . '</div>'; // phpcs:ignore
	}

	/**
	 * The page in two columns: on the left the work (the key just created, who is connected, the two
	 * ways to connect); on the right how the site stands (status, checks, connection settings). The
	 * right column goes under the left one when the page is narrow (admin.css, container query).
	 */
	private static function overview(): void {
		$rows   = Passwords::all();
		$people = array();
		foreach ( $rows as $row ) {
			$people[ $row['user'] ] = ( $people[ $row['user'] ] ?? 0 ) + 1;
		}
		$checks  = Doctor::rows();
		$blocked = count( array_filter( $checks, static fn( $row ) => false === $row['ok'] ) );
		$skipped = count( array_filter( $checks, static fn( $row ) => null === $row['ok'] ) );
		$doors   = self::doors( Doors::scan(), OAuth::started_elsewhere() ? OAuth::carriers() : array() );

		echo '<div class="synenia-access-page">';
		// The guided start (issue #5): open on top of the page until this administrator hides it;
		// then a button in the head opens it again. Asked for (?start=, from the Plugins page) it shows anyway.
		$hidden = \Synenia\Admin\Start::hidden();
		// Only to who can act on it (reopened #5): on a network the actions and the waiting box need a super admin.
		$guide = \Synenia\Policy\Access::can_manage();
		if ( $guide && ( ! $hidden || isset( $_GET['start'] ) ) ) { // phpcs:ignore WordPress.Security.NonceVerification.Recommended
			list( $step, $app ) = \Synenia\Admin\Start::where( isset( $_GET['start'] ) ? sanitize_key( wp_unslash( (string) $_GET['start'] ) ) : '1', isset( $_GET['app'] ) ? sanitize_key( wp_unslash( (string) $_GET['app'] ) ) : '' ); // phpcs:ignore WordPress.Security.NonceVerification.Recommended
			Start_Page::render( $step, $app, $hidden );
		}
		$reopen = $guide && $hidden ? Layout::form_open( 'start_show' ) . '<button type="submit" class="synenia-start-reopen"><span class="dashicons dashicons-welcome-learn-more" aria-hidden="true"></span> ' . esc_html__( 'Get started guide', 'synenia' ) . '</button></form>' : '';
		self::head( __( 'Access', 'synenia' ), '<p class="synenia-page-lead">' . esc_html__( 'Each person connects their own AI app, on their own WordPress user. The AI can do what that user\'s role allows, and what you allow below.', 'synenia' ) . '</p>', $reopen );
		echo '<div class="synenia-acc-cols"><div class="synenia-acc-work">';
		// A key just created comes first and takes the place of the two ways, until it is pasted.
		$new = self::new_key();
		self::connected( $rows, null === $new ? '' : (string) $new );
		if ( null === $new && $rows ) {
			self::ways_card();
		}
		self::preview_links( \Synenia\Modules\Content\Preview::links() );
		echo '</div><aside class="synenia-acc-aside" aria-label="' . esc_attr__( 'This site', 'synenia' ) . '">';
		self::status( self::tiles( $people, $blocked, $skipped, count( $checks ), $doors['outside'], $doors['signin'] ) );
		self::checks( $checks, $blocked, $skipped, $doors );
		self::connection_settings();
		echo '</aside></div></div>';
	}

	/** The icon tile next to the title of a part: indigo for the main part, light for the others. */
	private static function tile_icon( string $name, string $kind = '' ): string {
		$paths = array(
			'people'   => '<circle cx="9" cy="8" r="3.5"/><path d="M2.5 20c0-3.6 2.9-6 6.5-6s6.5 2.4 6.5 6"/><circle cx="17.5" cy="9" r="2.5"/><path d="M16 14.2c3 .2 5.5 2.3 5.5 5.3"/>',
			'plus'     => '<path d="M12 5v14M5 12h14"/>',
			'visibility' => '<path d="M2 12s3.5-7 10-7 10 7 10 7-3.5 7-10 7S2 12 2 12z"/><circle cx="12" cy="12" r="3"/>',
			'pulse'    => '<path d="M3 12h4l3-7 4 14 3-7h4"/>',
			'checks'   => '<path d="M9 11l3 3 8-8"/><path d="M20 12v6a2 2 0 0 1-2 2H6a2 2 0 0 1-2-2V6a2 2 0 0 1 2-2h9"/>',
			'settings' => '<path d="M4 6h10M18 6h2M4 12h4M12 12h8M4 18h12"/><circle cx="16" cy="6" r="2"/><circle cx="10" cy="12" r="2"/><circle cx="18" cy="18" r="2"/>',
		);
		$size = 'small' === $kind ? 16 : 22;
		return '<span class="synenia-acc-tile' . ( '' !== $kind ? ' is-' . esc_attr( $kind ) : '' ) . '"><svg width="' . $size . '" height="' . $size . '" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true" focusable="false">' . $paths[ $name ] . '</svg></span>';
	}

	/** The head of a panel of the right column: small icon, title, something on the right. */
	private static function panel_head( string $icon, string $title, string $aside = '' ): string {
		return '<div class="synenia-acc-panel-head">' . self::tile_icon( $icon, 'small' ) . '<h2>' . esc_html( $title ) . '</h2>' . $aside . '</div>';
	}

	/**
	 * How the page stands, in three boxes a person who never saw Synenia can read: the connections,
	 * whether an AI can reach the site, whether there are other ways in. Each has its state, its title,
	 * one line under it and the anchor of its part. Pure.
	 *
	 * @param array<string, int> $people Login of each person with a connection => their connections.
	 * @param string[]           $found  Ways in outside Synenia (names, routes): red.
	 * @param string             $signin Who started sign-in (OAuth) instead of Synenia, '' when nobody:
	 *                                   orange, the rules of Synenia apply to those connections.
	 * @return array<int, array{state: string, title: string, detail: string, href: string}>
	 */
	public static function tiles( array $people, int $blocked, int $skipped, int $checks, array $found, string $signin = '' ): array {
		$connections = (int) array_sum( $people );
		$names       = array_slice( array_map( 'strval', array_keys( $people ) ), 0, 3 );
		$shown       = implode( ', ', $names );
		if ( count( $people ) > 3 ) {
			/* translators: 1: names of people, 2: number of other people. */
			$shown = sprintf( _n( '%1$s and %2$d more', '%1$s and %2$d more', count( $people ) - 3, 'synenia' ), $shown, count( $people ) - 3 );
		}
		$tiles   = array();
		$tiles[] = $connections ? array(
			'state'  => 'ok',
			/* translators: %d: number of connections. */
			'title'  => sprintf( _n( '%d connection', '%d connections', $connections, 'synenia' ), $connections ),
			'detail' => $shown,
			'href'   => '#synenia-people',
		) : array(
			'state'  => 'muted',
			/* translators: %d: number of connections. */
			'title'  => sprintf( _n( '%d connection', '%d connections', 0, 'synenia' ), 0 ),
			'detail' => __( 'Nobody connected yet', 'synenia' ),
			'href'   => '#synenia-connect',
		);
		if ( $blocked ) {
			$tiles[] = array(
				'state'  => 'error',
				'title'  => __( 'An AI can\'t reach this site', 'synenia' ),
				/* translators: 1: tests failed, 2: tests in all. */
				'detail' => sprintf( _n( '%1$d of %2$d tests failed', '%1$d of %2$d tests failed', $blocked, 'synenia' ), $blocked, $checks ),
				'href'   => '#synenia-checks',
			);
		} elseif ( $skipped ) {
			$tiles[] = array(
				'state'  => 'muted',
				'title'  => __( 'The connection is not fully tested', 'synenia' ),
				/* translators: 1: tests not run, 2: tests in all. */
				'detail' => sprintf( _n( '%1$d of %2$d tests could not run yet', '%1$d of %2$d tests could not run yet', $skipped, 'synenia' ), $skipped, $checks ),
				'href'   => '#synenia-checks',
			);
		} else {
			$tiles[] = array(
				'state'  => 'ok',
				'title'  => __( 'An AI can reach this site', 'synenia' ),
				/* translators: %d: number of tests. */
				'detail' => sprintf( _n( 'The %d test passed', 'All %d tests passed', $checks, 'synenia' ), $checks ),
				'href'   => '#synenia-checks',
			);
		}
		if ( $found ) {
			$tiles[] = array(
				'state'  => 'error',
				/* translators: %d: number of entry points. */
				'title'  => sprintf( _n( '%d other way in', '%d other ways in', count( $found ), 'synenia' ), count( $found ) ),
				'detail' => implode( ', ', $found ),
				'href'   => '#synenia-doors',
			);
			return $tiles;
		}
		$tiles[] = '' !== $signin ? array(
			'state'  => 'warn',
			/* translators: %s: name of the plugin, or "another plugin". */
			'title'  => sprintf( __( 'Sign-in turned on by %s', 'synenia' ), $signin ),
			'detail' => __( 'The rules of Synenia still apply', 'synenia' ),
			'href'   => '#synenia-doors',
		) : array(
			'state'  => 'ok',
			'title'  => __( 'No other way in', 'synenia' ),
			'detail' => __( 'Only through Synenia', 'synenia' ),
			'href'   => '#synenia-doors',
		);
		return $tiles;
	}

	/** This site: the three states, each a link to its part, with the state written, not only coloured. */
	private static function status( array $tiles ): void {
		$marks = array(
			'ok'    => '&#10003;',
			'error' => '!',
			'warn'  => '!',
			'muted' => '&ndash;',
		);
		echo '<div class="synenia-acc-panel" id="synenia-site">' . self::panel_head( 'pulse', __( 'This site', 'synenia' ) ) . '<div class="synenia-acc-panel-body">'; // phpcs:ignore
		foreach ( $tiles as $tile ) {
			$bad = in_array( $tile['state'], array( 'error', 'warn' ), true );
			echo '<a class="synenia-acc-state is-' . esc_attr( $tile['state'] ) . '" href="' . esc_attr( $tile['href'] ) . '"><span class="synenia-acc-status-mark" aria-hidden="true">' . $marks[ $tile['state'] ] . '</span>'; // phpcs:ignore
			echo '<span class="synenia-acc-status-text"><strong>' . esc_html( $tile['title'] ) . '</strong><span>' . esc_html( $tile['detail'] ) . '</span></span>';
			echo $bad ? '<span class="synenia-acc-status-go">' . esc_html__( 'See', 'synenia' ) . '</span>' : ''; // phpcs:ignore
			echo '</a>';
		}
		echo '</div></div>';
	}

	// ---------------------------------------------------------------- The two ways to connect.

	/** The two names of a way: the plain one and the technical one, with the same weight. */
	private static function way_title( string $way ): string {
		if ( 'oauth' === $way ) {
			return '<h3>' . esc_html__( 'Sign in with WordPress', 'synenia' ) . ' <span class="synenia-way-tech">&mdash; ' . esc_html__( 'OAuth', 'synenia' ) . '</span> ' . Layout::badge( __( 'Recommended', 'synenia' ), 'way' ) . '</h3>';
		}
		return '<h3>' . esc_html__( 'Connection key', 'synenia' ) . ' <span class="synenia-way-tech">&mdash; ' . esc_html__( 'Application password', 'synenia' ) . '</span></h3>';
	}

	private static function way_icon( string $way ): string {
		$path = 'oauth' === $way
			? '<path d="M15 3h4a2 2 0 0 1 2 2v14a2 2 0 0 1-2 2h-4"/><path d="M10 17l5-5-5-5"/><path d="M15 12H3"/>'
			: '<circle cx="8" cy="15" r="4"/><path d="M10.8 12.2L20 3"/><path d="M17 6l3 3"/><path d="M15 8l2 2"/>';
		return '<span class="synenia-way-icon"><svg width="24" height="24" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.6" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true" focusable="false">' . $path . '</svg></span>';
	}

	/** What a way is, in two lines: how it goes and for which apps. */
	private static function way_line( string $way ): string {
		$line = 'oauth' === $way
			? __( 'Paste the site address in your AI app, then sign in here and press Allow. For claude.ai, the Claude apps and ChatGPT.', 'synenia' )
			: __( 'Synenia makes a key for one person, shown once. For Claude Code, code editors and every other MCP app.', 'synenia' );
		return '<p class="synenia-muted">' . esc_html( $line ) . '</p>';
	}

	/**
	 * Signing in is off on this site: the box that says so, with the switch for who manages Synenia
	 * (the same setting as Settings › claude.ai & writing, through the usual form of the back end).
	 */
	public static function sign_in_off(): string {
		$html = '<div class="synenia-way-off"><div><p><strong>' . esc_html__( 'Sign-in is off on this site.', 'synenia' ) . '</strong></p>';
		if ( ! \Synenia\Policy\Access::can_manage() ) {
			return $html . '<p class="synenia-muted">' . esc_html__( 'An administrator can turn it on.', 'synenia' ) . '</p></div></div>';
		}
		$html .= '<p class="synenia-muted">' . esc_html__( 'Turn it on to let people connect by signing in. Only administrators see this switch.', 'synenia' ) . '</p></div>';
		return $html . Layout::button_form( 'access_oauth_on', __( 'Turn on sign-in', 'synenia' ), 'button button-primary' ) . '</div>';
	}

	/** The card "Connect an AI": the two ways side by side; each opens on its steps in place. */
	private static function ways_card(): void {
		echo '<div class="synenia-card synenia-acc-section" id="synenia-connect"><div class="synenia-acc-title">' . self::tile_icon( 'plus', 'soft' ) . '<h2>' . esc_html__( 'Connect an AI', 'synenia' ) . '</h2></div>'; // phpcs:ignore
		echo '<p class="synenia-muted synenia-acc-sub">' . esc_html__( 'Two ways. Pick the one your AI app supports; if it supports both, sign in.', 'synenia' ) . '</p>';
		self::ways();
		echo '</div>';
	}

	/** The two ways side by side. */
	private static function ways(): void {
		echo '<div class="synenia-ways">';
		if ( OAuth::available() ) {
			self::way_card( 'oauth', false );
		}
		self::way_card( 'key', false );
		echo '</div>';
	}

	public static function copy_field( string $id, string $value ): string {
		return '<div class="synenia-endpoint"><code id="' . esc_attr( $id ) . '">' . esc_html( $value ) . '</code><button type="button" class="button synenia-copy" data-synenia-copy="' . esc_attr( $id ) . '"><span class="dashicons dashicons-admin-page" aria-hidden="true"></span> ' . esc_html__( 'Copy', 'synenia' ) . '</button></div>';
	}

	/**
	 * One way to connect: icon, the two names, two lines and the button under them. The button
	 * opens the steps in the same card (admin.js); without script it leads to ?connect=<way>, where
	 * the card is drawn already open.
	 */
	private static function way_card( string $way, bool $open ): void {
		$on = 'key' === $way || OAuth::active();
		echo '<div class="synenia-way' . ( $open && $on ? ' is-open' : '' ) . '" id="synenia-way-' . esc_attr( $way ) . '"><div class="synenia-way-head">' . self::way_icon( $way ) . '<div class="synenia-way-body">' . self::way_title( $way ) . self::way_line( $way ); // phpcs:ignore
		if ( ! $on ) {
			// Sign-in is off: nothing to open, the switch is in the card.
			echo self::sign_in_off() . '</div></div></div>'; // phpcs:ignore
			return;
		}
		$label = 'oauth' === $way ? __( 'Connect by signing in', 'synenia' ) : __( 'Create a key', 'synenia' );
		echo '<p class="synenia-way-action"><a class="button' . ( 'oauth' === $way ? ' button-primary' : '' ) . '" href="' . esc_url( Admin::page_url( array( 'connect' => $way ), 'synenia-access' ) ) . '" data-synenia-way-open aria-controls="synenia-way-' . esc_attr( $way ) . '-steps">' . esc_html( $label ) . '</a></p></div></div>';
		echo '<div class="synenia-way-steps" id="synenia-way-' . esc_attr( $way ) . '-steps">';
		if ( 'oauth' === $way ) {
			echo '<ol class="synenia-steps"><li><div><strong>' . esc_html__( 'Copy the address of this site', 'synenia' ) . '</strong>' . self::copy_field( 'synenia-endpoint-oauth', OAuth::endpoint() ) . '</div></li>'; // phpcs:ignore
			echo '<li><div><strong>' . esc_html__( 'Add it to your AI app as a custom connector', 'synenia' ) . '</strong><span class="synenia-muted">' . esc_html__( 'In claude.ai: Settings › Connectors › Add custom connector. Paste the address and give it a name, like the name of this site.', 'synenia' ) . '</span></div></li>';
			echo '<li><div><strong>' . esc_html__( 'Sign in here and press Allow', 'synenia' ) . '</strong><span class="synenia-muted">' . esc_html__( 'Your AI app opens the login page of this site. Sign in with your WordPress user and press Allow. The connection then appears in Access, under Connected, marked', 'synenia' ) . ' ' . Layout::badge( __( 'OAuth', 'synenia' ), 'way' ) . '</span>'; // phpcs:ignore
			if ( OAuth::started_elsewhere() ) {
				echo '<span class="synenia-muted">' . esc_html__( 'Another plugin of this site turned OAuth on, not Synenia: the roles, the permissions and the writing switch of Synenia apply to these connections all the same.', 'synenia' ) . '</span>';
			}
			echo '</div></li></ol>';
			echo '<p class="synenia-way-works">' . esc_html__( 'Signed in as someone else in the AI app? Each person signs in with their own user: the AI gets that user\'s role.', 'synenia' ) . '</p>';
		} else {
			echo Layout::form_open( 'agent' ); // phpcs:ignore
			echo '<ol class="synenia-steps"><li><div><strong>' . esc_html__( 'Name the key', 'synenia' ) . '</strong><span class="synenia-muted">' . esc_html__( 'The key is for you: the AI gets your role. Name it after the app or the computer, so you recognise it later.', 'synenia' ) . '</span><div class="synenia-access-new">';
			echo '<input type="text" name="access_name" class="regular-text" maxlength="60" placeholder="' . esc_attr__( 'e.g. Claude Code on the office laptop', 'synenia' ) . '" aria-label="' . esc_attr__( 'Name of the key', 'synenia' ) . '" autocomplete="off"></div></div></li>';
			echo '<li><div><strong>' . esc_html__( 'Create the key', 'synenia' ) . '</strong><span class="synenia-muted">' . esc_html__( 'You see it once, with the command or the details to paste.', 'synenia' ) . '</span><div><button class="button button-primary">' . esc_html__( 'Create the key', 'synenia' ) . '</button></div></div></li></ol></form>';
		}
		echo '<p class="synenia-way-cancel"><a href="' . esc_url( Admin::page_url( array(), 'synenia-access' ) ) . '#synenia-connect" data-synenia-way-close>' . esc_html__( 'Cancel', 'synenia' ) . '</a></p></div></div>';
	}
	/** Without script, the button of a way leads here: the two ways, the one asked for open on its steps. */
	private static function connect_page( string $way ): void {
		self::head( __( 'Connect an AI', 'synenia' ), '<p class="synenia-page-lead"><a class="synenia-back" href="' . esc_url( Admin::page_url( array(), 'synenia-access' ) ) . '">&larr; ' . esc_html__( 'Access', 'synenia' ) . '</a></p>' );
		echo '<div class="synenia-ways" id="synenia-connect">';
		if ( OAuth::available() ) {
			self::way_card( 'oauth', 'oauth' === $way );
		}
		self::way_card( 'key', 'key' === $way );
		echo '</div>';
	}

	// ---------------------------------------------------------------- A key just created.

	/**
	 * The key just created, shown once: the command for Claude Code and the details for another
	 * app. Returns the id of the new connection (its row is marked in Connected), or null.
	 */
	/**
	 * @param string $done Where "Done, I've pasted it" leads (default: Access).
	 */
	public static function new_key( string $done = '' ): ?string {
		$secret = get_transient( 'synenia_new_password_' . get_current_user_id() );
		if ( ! is_array( $secret ) ) {
			return null;
		}
		delete_transient( 'synenia_new_password_' . get_current_user_id() );
		$basic   = base64_encode( $secret['user'] . ':' . $secret['password'] ); // phpcs:ignore
		$server  = 'synenia-' . sanitize_title( (string) wp_parse_url( home_url(), PHP_URL_HOST ) );
		$command = 'claude mcp add --transport http ' . $server . ' ' . Admin::mcp_url() . ' --header "Authorization: Basic ' . $basic . '"';
		$name    = (string) ( $secret['name'] ?? '' );

		echo '<div class="synenia-card synenia-newkey"><div class="synenia-card-head"><span class="synenia-card-icon is-ok"><span class="dashicons dashicons-yes" aria-hidden="true"></span></span>';
		/* translators: %s: user login. */
		echo '<div><h2>' . esc_html( sprintf( __( 'Key created for %s', 'synenia' ), $secret['user'] ) ) . '</h2><p class="synenia-muted">';
		/* translators: %s: name of the key. */
		echo ( '' !== $name ? esc_html( sprintf( __( '“%s”.', 'synenia' ), $name ) ) . ' ' : '' ) . esc_html__( 'Paste it in your AI app now.', 'synenia' ) . '</p></div></div>';
		echo '<p class="synenia-newkey-warn"><span class="dashicons dashicons-warning" aria-hidden="true"></span> ' . esc_html__( 'You see this key only once. If you lose it, disconnect it and create a new one.', 'synenia' ) . '</p>';

		// Two tabs without script: a radio for each, the checked one shows its pane.
		echo '<div class="synenia-tabs"><input type="radio" name="synenia-key-tab" id="synenia-tab-code" checked><label for="synenia-tab-code">' . esc_html__( 'Claude Code', 'synenia' ) . '</label>';
		echo '<input type="radio" name="synenia-key-tab" id="synenia-tab-other"><label for="synenia-tab-other">' . esc_html__( 'Another app', 'synenia' ) . '</label>';
		echo '<div class="synenia-tab-pane synenia-tab-code"><ol class="synenia-steps">';
		echo '<li><div><strong>' . esc_html__( 'Copy the command', 'synenia' ) . '</strong><div class="synenia-command"><pre id="synenia-command">' . esc_html( $command ) . '</pre><button type="button" class="synenia-copy" data-synenia-copy="synenia-command"><span class="dashicons dashicons-admin-page" aria-hidden="true"></span> ' . esc_html__( 'Copy', 'synenia' ) . '</button></div></div></li>';
		echo '<li><div><strong>' . esc_html__( 'Run it in a terminal, on the computer where you use Claude Code', 'synenia' ) . '</strong></div></li>';
		echo '<li><div><strong>' . esc_html__( 'Start Claude Code and ask “What can you do on this site?”', 'synenia' ) . '</strong>';
		/* translators: %s: name of the server in Claude Code. */
		echo '<span class="synenia-muted">' . wp_kses( sprintf( __( 'The site is there as %s. Under Connected, its row shows when it was last used.', 'synenia' ), '<code>' . esc_html( $server ) . '</code>' ), array( 'code' => array() ) ) . '</span></div></li></ol></div>';
		echo '<div class="synenia-tab-pane synenia-tab-other"><p class="synenia-muted">' . esc_html__( 'Put these in the settings of your AI app, where it adds an MCP server. Most apps ask for the address and either the header or the user and key.', 'synenia' ) . '</p>';
		echo '<dl class="synenia-dl synenia-newkey-fields"><dt>' . esc_html__( 'Address', 'synenia' ) . '</dt><dd>' . self::copy_field( 'synenia-key-address', Admin::mcp_url() ) . '</dd>'; // phpcs:ignore
		echo '<dt>' . esc_html__( 'User', 'synenia' ) . '</dt><dd>' . self::copy_field( 'synenia-key-user', (string) $secret['user'] ) . '</dd>'; // phpcs:ignore
		echo '<dt>' . esc_html__( 'Key', 'synenia' ) . '</dt><dd>' . self::copy_field( 'synenia-key-key', (string) $secret['password'] ) . '</dd>'; // phpcs:ignore
		echo '<dt>' . esc_html__( 'Header', 'synenia' ) . '</dt><dd>' . self::copy_field( 'synenia-key-header', 'Authorization: Basic ' . $basic ) . '</dd></dl>'; // phpcs:ignore
		/* translators: 1: user login, 2: name of the application password. */
		echo '<p class="synenia-muted">' . esc_html( sprintf( __( 'In WordPress this key is an application password on the user %1$s, named “%2$s”.', 'synenia' ), $secret['user'], $name ) ) . '</p></div></div>';
		echo '<p class="synenia-newkey-done"><a class="button button-primary" href="' . esc_url( '' !== $done ? $done : Admin::page_url( array(), 'synenia-access' ) ) . '">' . esc_html__( 'Done, I\'ve pasted it', 'synenia' ) . '</a></p></div>';
		return isset( $secret['id'] ) ? (string) $secret['id'] : null;
	}

	// ---------------------------------------------------------------- Connected.

	/**
	 * When a connection was last used, as the list says it: "Not used yet", "Today, 00:42",
	 * "Yesterday, 18:10", "12 Nov", "12 Nov 2025". Pure.
	 */
	public static function when_used( ?int $last_used, int $now, \DateTimeZone $zone ): string {
		if ( ! $last_used ) {
			return __( 'Not used yet', 'synenia' );
		}
		$then  = ( new \DateTimeImmutable( '@' . $last_used ) )->setTimezone( $zone );
		$today = ( new \DateTimeImmutable( '@' . $now ) )->setTimezone( $zone );
		if ( $then->format( 'Y-m-d' ) === $today->format( 'Y-m-d' ) ) {
			/* translators: %s: time. */
			return sprintf( __( 'Today, %s', 'synenia' ), $then->format( 'H:i' ) );
		}
		if ( $then->format( 'Y-m-d' ) === $today->modify( '-1 day' )->format( 'Y-m-d' ) ) {
			/* translators: %s: time. */
			return sprintf( __( 'Yesterday, %s', 'synenia' ), $then->format( 'H:i' ) );
		}
		return $then->format( $then->format( 'Y' ) === $today->format( 'Y' ) ? 'j M' : 'j M Y' );
	}

	/**
	 * The rows of Connected in their order: person by person, and for each the connection used
	 * (or, never used, made) last first. Pure.
	 *
	 * @param array[] $rows Rows of Passwords::all().
	 * @return array[]
	 */
	public static function in_order( array $rows ): array {
		usort(
			$rows,
			static function ( array $one, array $two ): int {
				$by_person = strcmp( (string) $one['user'], (string) $two['user'] );
				if ( 0 !== $by_person ) {
					return $by_person;
				}
				return (int) ( $two['last_used'] ?: $two['created'] ) <=> (int) ( $one['last_used'] ?: $one['created'] );
			}
		);
		return $rows;
	}

	/**
	 * Connected: one row per connection, whichever way it was made. Always there: with nobody
	 * connected it says so and holds the two ways to connect.
	 */
	private static function connected( array $rows, string $new ): void {
		$count = count( $rows );
		echo '<div class="synenia-card synenia-acc-section synenia-people is-main" id="synenia-people"><div class="synenia-acc-title">' . self::tile_icon( 'people' ) . '<h2>' . esc_html__( 'Connected', 'synenia' ) . '</h2><span class="synenia-acc-count' . ( $count ? '' : ' is-zero' ) . '">' . (int) $count . '</span>'; // phpcs:ignore
		if ( $count && '' === $new ) {
			echo '<a class="button button-primary synenia-acc-title-action" href="#synenia-connect">' . esc_html__( '+ Connect an AI', 'synenia' ) . '</a>';
		}
		echo '</div><p class="synenia-muted synenia-acc-sub">' . esc_html__( 'One row per connection. Disconnecting stops that AI app at once; the person keeps their WordPress user.', 'synenia' ) . '</p>';
		if ( ! $count ) {
			echo '<div class="synenia-acc-empty"><span class="synenia-acc-empty-mark" aria-hidden="true">+</span><h3>' . esc_html__( 'Nobody connected yet', 'synenia' ) . '</h3><p class="synenia-muted">' . esc_html__( 'Pick a way below. The connection appears here with its person, how it connected and what it may do.', 'synenia' ) . '</p></div>';
			echo '<div id="synenia-connect">';
			self::ways();
			echo '</div></div>';
			return;
		}
		echo '<div class="synenia-scroll"><table class="synenia-table synenia-access"><thead><tr><th>' . esc_html__( 'Person', 'synenia' ) . '</th><th>' . esc_html__( 'App', 'synenia' ) . '</th><th>' . esc_html__( 'How', 'synenia' ) . '</th><th>' . esc_html__( 'Last used', 'synenia' ) . '</th><th>' . esc_html__( 'What the AI may do', 'synenia' ) . '</th><th><span class="screen-reader-text">' . esc_html__( 'Actions', 'synenia' ) . '</span></th></tr></thead><tbody>';
		$zone  = wp_timezone();
		$users = array();
		$maps  = array();
		foreach ( self::in_order( $rows ) as $row ) {
			$id = (int) $row['user_id'];
			if ( ! isset( $users[ $id ] ) ) {
				$users[ $id ] = get_userdata( $id );
				$maps[ $id ]  = Map::of( $id );
			}
			$user = $users[ $id ];
			if ( ! $user ) {
				continue;
			}
			$link = Admin::page_url( array( 'user' => $id ), 'synenia-access' );
			echo '<tr' . ( '' !== $new && $new === (string) $row['id'] ? ' class="is-new"' : '' ) . '><td class="synenia-person"><strong>' . esc_html( $user->user_login ) . '</strong><span class="synenia-muted">' . esc_html( self::role_of( $user ) ) . '</span></td>';
			echo '<td>' . esc_html( '' !== $row['name'] ? $row['name'] : '–' ) . '</td>';
			echo '<td>' . ( ! empty( $row['oauth'] ) ? Layout::badge( __( 'OAuth', 'synenia' ), 'way' ) : Layout::badge( __( 'App password', 'synenia' ), 'key' ) ) . '</td>'; // phpcs:ignore
			echo '<td class="synenia-muted">' . esc_html( self::when_used( $row['last_used'] ? (int) $row['last_used'] : null, time(), $zone ) ) . '</td>';
			echo '<td>' . Layout::badge( self::summary( $maps[ $id ] ), $maps[ $id ] ? 'warn' : 'ok' ) . '</td>'; // phpcs:ignore
			echo '<td class="synenia-row-actions"><a class="button" href="' . esc_url( $link ) . '">' . esc_html__( 'Permissions', 'synenia' ) . '</a> ';
			echo Layout::button_form( 'access_revoke', __( 'Disconnect', 'synenia' ), 'button synenia-danger', array( 'access_id' => $row['id'] ) ) . '</td></tr>'; // phpcs:ignore
		}
		echo '</tbody></table></div>';
		echo '<p class="synenia-muted synenia-connected-foot">' . Layout::badge( __( 'OAuth', 'synenia' ), 'way' ) . ' ' . esc_html__( 'connections unused for 30 days are removed by themselves.', 'synenia' ) . ' ' . Layout::badge( __( 'App password', 'synenia' ), 'key' ) . ' ' . esc_html__( 'connections stay until you disconnect them.', 'synenia' ) . '</p>'; // phpcs:ignore
		echo '</div>';
	}
	/**
	 * The preview links of drafts that are open now (#132): who made each one, for which page and
	 * until when, with a button to revoke it. Nothing when there are none.
	 *
	 * @param array<string, array{post: int, user: int, created: int, until: int}> $links Preview::links().
	 */
	private static function preview_links( array $links ): void {
		if ( ! $links ) {
			return;
		}
		$count = count( $links );
		$all   = $count > 1 ? Layout::button_form( 'preview_revoke_all', __( 'Close all', 'synenia' ), 'button synenia-danger synenia-acc-title-action' ) : '';
		echo '<div class="synenia-card synenia-acc-section" id="synenia-preview-links"><div class="synenia-acc-title">' . self::tile_icon( 'visibility' ) . '<h2>' . esc_html__( 'Preview links', 'synenia' ) . '</h2><span class="synenia-acc-count">' . (int) $count . '</span>' . $all . '</div>'; // phpcs:ignore
		echo '<p class="synenia-muted synenia-acc-sub">' . esc_html__( 'Links an AI made to show a draft without login. Anyone who has one sees that draft until it expires, the page is published or you close it.', 'synenia' ) . '</p>';
		echo '<div class="synenia-scroll"><table class="synenia-table"><thead><tr><th>' . esc_html__( 'Page', 'synenia' ) . '</th><th>' . esc_html__( 'Made by', 'synenia' ) . '</th><th>' . esc_html__( 'Works until', 'synenia' ) . '</th><th><span class="screen-reader-text">' . esc_html__( 'Actions', 'synenia' ) . '</span></th></tr></thead><tbody>';
		foreach ( $links as $hash => $link ) {
			$post  = get_post( (int) $link['post'] );
			$user  = get_userdata( (int) $link['user'] );
			$title = $post ? get_the_title( $post ) : '';
			$edit  = $post ? get_edit_post_link( $post->ID ) : '';
			echo '<tr><td>' . ( $edit ? '<a href="' . esc_url( $edit ) . '">' . esc_html( '' !== $title ? $title : '#' . $link['post'] ) . '</a>' : esc_html( '#' . $link['post'] ) ) . '</td>';
			echo '<td>' . esc_html( $user ? $user->user_login : '–' ) . '</td>';
			echo '<td class="synenia-muted">' . esc_html( wp_date( 'j M, H:i', (int) $link['until'] ) ) . '</td>';
			echo '<td class="synenia-row-actions">' . Layout::button_form( 'preview_revoke', __( 'Close', 'synenia' ), 'button synenia-danger', array( 'preview_id' => $hash ) ) . '</td></tr>'; // phpcs:ignore
		}
		echo '</tbody></table></div></div>';
	}

	// ---------------------------------------------------------------- Checks.

	/**
	 * The other ways in, as the page shows them: one row per check Synenia makes (sign-in started by
	 * another plugin, MCP servers of other plugins, plugins known to open their own way in), each with
	 * what it found. Sign-in of another plugin is orange (the rules of Synenia apply to it); the other
	 * two are red (outside Synenia). Pure.
	 *
	 * @param array{mcp_routes: string[], plugins: string[]} $scan     Doors::scan().
	 * @param string[]                                       $carriers Plugins that carry the OAuth library (OAuth::carriers()).
	 * @return array{rows: array<int, array{label: string, items: string[], state: string}>, outside: string[], signin: string}
	 */
	public static function doors( array $scan, array $carriers = array() ): array {
		$oauth  = '/mcp/' . OAuth::SERVER_ID;
		$routes = array_values( array_diff( $scan['mcp_routes'], array( $oauth ) ) );
		$signin = '';
		if ( in_array( $oauth, $scan['mcp_routes'], true ) ) {
			$signin = $carriers ? implode( ', ', $carriers ) : __( 'another plugin', 'synenia' );
		}
		$rows = array(
			array(
				'label' => __( 'Sign-in (OAuth) started by another plugin', 'synenia' ),
				'items' => '' !== $signin ? array( $signin ) : array(),
				'state' => 'warn',
			),
			array(
				'label' => __( 'MCP servers of other plugins', 'synenia' ),
				'items' => $routes,
				'state' => 'error',
			),
			array(
				'label' => __( 'Plugins that open their own way in for an AI', 'synenia' ),
				'items' => array_values( $scan['plugins'] ),
				'state' => 'error',
			),
		);
		return array(
			'rows'    => $rows,
			'outside' => array_merge( $routes, array_values( $scan['plugins'] ) ),
			'signin'  => $signin,
		);
	}

	/**
	 * What the failed tests mean, in one sentence: "1 of 7 tests failed: an AI with a connection key
	 * can't get in." Empty when none failed. Pure.
	 *
	 * @param array[] $rows Rows of Doctor::rows().
	 */
	public static function failure_line( array $rows ): string {
		$failed = array_filter( $rows, static fn( $row ) => false === $row['ok'] );
		if ( ! $failed ) {
			return '';
		}
		$ways  = array_unique( array_column( $failed, 'way' ) );
		$means = array();
		if ( in_array( 'key', $ways, true ) ) {
			$means[] = __( 'an AI with a connection key can\'t get in', 'synenia' );
		}
		if ( in_array( 'oauth', $ways, true ) ) {
			$means[] = __( 'AI apps can\'t sign in to this site', 'synenia' );
		}
		/* translators: 1: tests failed, 2: tests in all, 3: what it means. */
		return sprintf( _n( '%1$d of %2$d tests failed: %3$s.', '%1$d of %2$d tests failed: %3$s.', count( $failed ), 'synenia' ), count( $failed ), count( $rows ), implode( '; ', $means ) );
	}

	/**
	 * Checks, in the right column: one line for the tests and one for the other ways in, the red line
	 * when a test failed, and every check behind "Show the checks" (open by itself when something is
	 * wrong).
	 */
	private static function checks( array $rows, int $blocked, int $skipped, array $doors ): void {
		$ran = Doctor::last_run();
		echo '<div class="synenia-acc-panel" id="synenia-checks">' . self::panel_head( 'checks', __( 'Checks', 'synenia' ), Layout::button_form( 'access_checks_run', __( 'Run again', 'synenia' ), 'button button-small' ) ) . '<div class="synenia-acc-panel-body">'; // phpcs:ignore
		echo '<p class="synenia-muted synenia-acc-panel-lead">' . esc_html__( 'What Synenia could verify by itself, without an AI app.', 'synenia' ) . '</p>';
		if ( $blocked ) {
			/* translators: %d: number of tests or calls that failed. */
			$tests = Layout::badge( sprintf( _n( '%d failed', '%d failed', $blocked, 'synenia' ), $blocked ), 'error' );
		} elseif ( $skipped ) {
			/* translators: 1: tests passed, 2: tests not run. */
			$tests = Layout::badge( sprintf( __( '%1$d ok · %2$d not run', 'synenia' ), count( $rows ) - $skipped, $skipped ), 'muted' );
		} else {
			/* translators: 1: tests passed, 2: tests in all. */
			$tests = Layout::badge( sprintf( __( '%1$d of %2$d', 'synenia' ), count( $rows ), count( $rows ) ), 'ok' );
		}
		if ( $doors['outside'] ) {
			/* translators: %d: number of entry points. */
			$ways = Layout::badge( sprintf( _n( '%d found', '%d found', count( $doors['outside'] ), 'synenia' ), count( $doors['outside'] ) ), 'error' );
		} else {
			$ways = '' !== $doors['signin'] ? Layout::badge( __( 'sign-in of another plugin', 'synenia' ), 'warn' ) : Layout::badge( __( 'none', 'synenia' ), 'ok' );
		}
		echo '<ul class="synenia-acc-rows"><li><span>' . esc_html__( 'Can an AI reach this site?', 'synenia' ) . '</span>' . $tests . '</li><li><span>' . esc_html__( 'Other ways in', 'synenia' ) . '</span>' . $ways . '</li>'; // phpcs:ignore
		if ( $ran ) {
			echo '<li class="synenia-muted"><span>' . esc_html__( 'Last run', 'synenia' ) . '</span><span>' . esc_html( self::when_ran( $ran, time(), wp_timezone() ) ) . '</span></li>';
		}
		echo '</ul>';
		$line = self::failure_line( $rows );
		if ( '' !== $line ) {
			echo '<p class="synenia-checks-alert">' . esc_html( $line ) . '</p>';
		}
		$open = $blocked || $doors['outside'] || '' !== $doors['signin'];
		/* translators: %d: number of checks. */
		echo '<details class="synenia-acc-more"' . ( $open ? ' open' : '' ) . '><summary>' . esc_html( sprintf( __( 'Show the %d checks', 'synenia' ), count( $rows ) + count( $doors['rows'] ) ) ) . '</summary>';
		self::tests( $rows, $blocked, $skipped );
		self::other_ways_in( $doors );
		echo '</details></div></div>';
	}

	/** When the checks last ran: "today at 11:20", "yesterday at 18:10", "12 Nov at 09:00". Pure. */
	public static function when_ran( int $at, int $now, \DateTimeZone $zone ): string {
		$then  = ( new \DateTimeImmutable( '@' . $at ) )->setTimezone( $zone );
		$today = ( new \DateTimeImmutable( '@' . $now ) )->setTimezone( $zone );
		if ( $then->format( 'Y-m-d' ) === $today->format( 'Y-m-d' ) ) {
			/* translators: %s: time. */
			return sprintf( __( 'today at %s', 'synenia' ), $then->format( 'H:i' ) );
		}
		if ( $then->format( 'Y-m-d' ) === $today->modify( '-1 day' )->format( 'Y-m-d' ) ) {
			/* translators: %s: time. */
			return sprintf( __( 'yesterday at %s', 'synenia' ), $then->format( 'H:i' ) );
		}
		/* translators: 1: date, 2: time. */
		return sprintf( __( '%1$s at %2$s', 'synenia' ), $then->format( $then->format( 'Y' ) === $today->format( 'Y' ) ? 'j M' : 'j M Y' ), $then->format( 'H:i' ) );
	}

	/** Whether a connection can really reach the MCP server of this site: one row per test. */
	private static function tests( array $rows, int $blocked, int $skipped ): void {
		$marks = array(
			'ok'    => '&#10003;',
			'error' => '!',
			'skip'  => '&ndash;',
		);
		echo '<div class="synenia-checks-box"><h3>' . esc_html__( 'Can an AI reach this site?', 'synenia' ) . '</h3><p class="synenia-muted synenia-checks-sum">';
		if ( $blocked ) {
			/* translators: %d: number of tests or calls that failed. */
			echo esc_html( sprintf( _n( '%d failed', '%d failed', $blocked, 'synenia' ), $blocked ) );
		} elseif ( ! $skipped ) {
			/* translators: %d: number of tests. */
			echo esc_html( sprintf( _n( 'The %d test passed', 'All %d passed', count( $rows ), 'synenia' ), count( $rows ) ) );
		} else {
			/* translators: %d: number of tests. */
			echo esc_html( sprintf( _n( '%d passed', '%d passed', count( $rows ) - $skipped, 'synenia' ), count( $rows ) - $skipped ) );
		}
		if ( $skipped ) {
			/* translators: %d: number of tests. */
			echo ' &middot; ' . esc_html( sprintf( _n( '%d not run', '%d not run', $skipped, 'synenia' ), $skipped ) );
		}
		echo '</p>';
		$line = self::failure_line( $rows );
		if ( '' !== $line ) {
			echo '<p class="synenia-checks-alert">' . esc_html( $line ) . '</p>';
		}
		echo '<ul class="synenia-checks-list">';
		foreach ( $rows as $row ) {
			$kind  = true === $row['ok'] ? 'ok' : ( false === $row['ok'] ? 'error' : 'skip' );
			$text  = true === $row['ok'] ? __( 'ok', 'synenia' ) : ( false === $row['ok'] ? __( 'blocked', 'synenia' ) : __( 'not run', 'synenia' ) );
			$label = '<span class="synenia-checks-mark" aria-hidden="true">' . $marks[ $kind ] . '</span><span class="synenia-checks-label">' . esc_html( $row['label'] ) . '</span>' . Layout::badge( $text, 'skip' === $kind ? 'muted' : $kind );
			echo '<li class="is-' . esc_attr( $kind ) . '">';
			if ( '' === (string) $row['detail'] ) {
				echo '<div class="synenia-checks-row">' . $label . '</div></li>'; // phpcs:ignore
				continue;
			}
			// A failed test opens by itself, with what blocks it and what to do.
			echo '<details' . ( 'error' === $kind ? ' open' : '' ) . '><summary class="synenia-checks-row">' . $label . '</summary><p class="synenia-checks-detail">' . esc_html( $row['detail'] ) . '</p></details></li>'; // phpcs:ignore
		}
		echo '</ul></div>';
	}

	/** Other AI entry points: the verdict, then one row per check. */
	private static function other_ways_in( array $doors ): void {
		$found = count( $doors['outside'] );
		echo '<div class="synenia-checks-box" id="synenia-doors"><h3>' . esc_html__( 'Other ways in', 'synenia' ) . '</h3><p class="synenia-muted synenia-checks-sum">' . esc_html__( 'Places where an AI could reach this site without going through Synenia.', 'synenia' ) . '</p>';
		if ( $found ) {
			/* translators: %d: number of entry points. */
			echo '<div class="synenia-verdict is-error"><span class="synenia-checks-mark" aria-hidden="true">!</span><div><strong>' . esc_html( sprintf( _n( '%d found', '%d found', $found, 'synenia' ), $found ) ) . '</strong><span>' . esc_html__( 'Other plugins opened them: check which rules of Synenia apply there', 'synenia' ) . '</span></div></div>';
			echo '<p class="synenia-muted synenia-checks-detail">' . esc_html__( 'Other AI entry points of this site. They are not the MCP server of Synenia. A connection made here works on the MCP routes below too: what an AI asks them is listed in MCP Activity, and when they run WordPress abilities (Elementor does) the writing switch and the permissions of each person apply. What a plugin does in its own way is outside Synenia.', 'synenia' ) . '</p>';
		} elseif ( '' !== $doors['signin'] ) {
			/* translators: %s: name of the plugin, or "another plugin". */
			echo '<div class="synenia-verdict is-warn"><span class="synenia-checks-mark" aria-hidden="true">!</span><div><strong>' . esc_html( sprintf( __( 'Sign-in turned on by %s', 'synenia' ), $doors['signin'] ) ) . '</strong><span>' . esc_html__( 'Not a risk: whoever connects this way follows the rules of Synenia.', 'synenia' ) . '</span></div></div>';
		} else {
			echo '<div class="synenia-verdict is-ok"><span class="synenia-checks-mark" aria-hidden="true">&#10003;</span><div><strong>' . esc_html__( 'None found', 'synenia' ) . '</strong><span>' . esc_html__( 'An AI gets in through Synenia only.', 'synenia' ) . '</span></div></div>';
		}
		echo '<ul class="synenia-checks-list">';
		foreach ( $doors['rows'] as $row ) {
			$state = $row['items'] ? $row['state'] : 'ok';
			if ( 'ok' === $state ) {
				$badge = Layout::badge( __( 'none', 'synenia' ), 'ok' );
			} elseif ( 'warn' === $state ) {
				$badge = Layout::badge( __( 'on', 'synenia' ), 'warn' );
			} else {
				/* translators: %d: number of entry points. */
				$badge = Layout::badge( sprintf( _n( '%d found', '%d found', count( $row['items'] ), 'synenia' ), count( $row['items'] ) ), 'error' );
			}
			echo '<li class="is-' . esc_attr( $state ) . '"><div class="synenia-checks-row"><span class="synenia-checks-mark" aria-hidden="true">' . ( 'ok' === $state ? '&#10003;' : '!' ) . '</span><span class="synenia-checks-label">' . esc_html( $row['label'] ) . '</span>' . $badge . '</div>'; // phpcs:ignore
			if ( 'warn' === $state ) {
				$settings = esc_url( Admin::page_url( array( 'tab' => 'ai' ), 'synenia-settings' ) );
				/* translators: %s: name of the plugin, or "another plugin". */
				echo '<p class="synenia-checks-detail">' . esc_html( ucfirst( sprintf( __( '%s turned on sign-in with WordPress by itself. Whoever connects this way is listed in Connected and follows roles, permissions and the writing switch, as with Synenia.', 'synenia' ), $row['items'][0] ) ) ) . ' <a href="' . $settings . '">' . esc_html__( 'In Settings you can make it the sign-in of Synenia, or turn it off.', 'synenia' ) . '</a></p>'; // phpcs:ignore
			} elseif ( 'error' === $state ) {
				echo '<ul class="synenia-checks-found">';
				foreach ( $row['items'] as $item ) {
					echo '<li>' . ( 0 === strpos( $item, '/' ) ? '<code>' . esc_html( $item ) . '</code>' : esc_html( $item ) ) . '</li>';
				}
				echo '</ul>';
			}
			echo '</li>';
		}
		echo '</ul></div>';
	}

	// ---------------------------------------------------------------- Connection settings.

	/**
	 * The settings about connecting, as they are now: read only here, changed in Settings ›
	 * claude.ai & writing. The option against OAuth of other plugins shows only where Settings shows it.
	 *
	 * @return array<int, array{title: string, line: string, state: string, kind: string}>
	 */
	public static function settings_rows( array $settings ): array {
		$on     = static fn( bool $value ): array => $value ? array( __( 'On', 'synenia' ), 'ok' ) : array( __( 'Off', 'synenia' ), 'muted' );
		$oauth  = Settings_Page::oauth_state( $settings );
		$items  = array(
			array( __( 'Sign in with WordPress (OAuth)', 'synenia' ), __( 'People can connect by signing in', 'synenia' ), $oauth ),
			array( __( 'The AI may turn writing on', 'synenia' ), __( 'For 60 minutes, after an explicit yes', 'synenia' ), $on( (bool) $settings['ai_writing'] ) ),
			array( __( 'The person confirms, not the AI', 'synenia' ), __( 'Changes confirmed in a dialog of the AI app', 'synenia' ), $on( (bool) $settings['person_confirms'] ) ),
		);
		if ( Settings_Page::oauth_off_shown( $settings ) ) {
			$items[] = array( __( 'No OAuth on this site, also from other plugins', 'synenia' ), __( 'Nobody connects an AI with OAuth.', 'synenia' ), $on( (bool) $settings['oauth_off'] ) );
		}
		$rows = array();
		foreach ( $items as $item ) {
			$rows[] = array(
				'title' => $item[0],
				'line'  => $item[1],
				'state' => $item[2][0],
				'kind'  => $item[2][1],
			);
		}
		return $rows;
	}

	/** Connection settings, read only: each with its state, and the link to change them in Settings. */
	private static function connection_settings(): void {
		$change = '<a class="synenia-acc-link" href="' . esc_url( Admin::page_url( array( 'tab' => 'ai' ), 'synenia-settings' ) ) . '">' . esc_html__( 'Change', 'synenia' ) . ' <span aria-hidden="true">&rarr;</span><span class="screen-reader-text"> ' . esc_html__( 'in Settings', 'synenia' ) . '</span></a>';
		echo '<div class="synenia-acc-panel" id="synenia-settings">' . self::panel_head( 'settings', __( 'Connection settings', 'synenia' ), $change ) . '<div class="synenia-acc-panel-body"><ul class="synenia-acc-rows">'; // phpcs:ignore
		foreach ( self::settings_rows( \Synenia\Policy\Settings::all() ) as $row ) {
			echo '<li title="' . esc_attr( $row['line'] ) . '"><span>' . esc_html( $row['title'] ) . '</span>' . Layout::badge( $row['state'], $row['kind'] ) . '</li>'; // phpcs:ignore
		}
		echo '</ul><p class="synenia-muted synenia-acc-panel-note">' . esc_html__( 'Read only here: you change them in Settings; an AI cannot change them.', 'synenia' ) . '</p></div></div>';
	}

	// ---------------------------------------------------------------- The page of a person.

	/**
	 * Whether the role of a user reaches an area at all: for a Synenia module, whether the user has
	 * the capability of at least one of its abilities. Other plugins decide by themselves: true.
	 */
	public static function role_reaches( \WP_User $user, string $area ): bool {
		foreach ( \Synenia\Plugin::registry()->all_modules() as $module ) {
			if ( $module->id() !== $area ) {
				continue;
			}
			foreach ( $module->abilities() as $ability ) {
				$cap = (string) $ability->capability;
				if ( 'manage_options' === $cap && is_multisite() ? is_super_admin( $user->ID ) : user_can( $user, $cap ) ) {
					return true;
				}
			}
			return false;
		}
		return true;
	}

	/** Whether a Synenia module has abilities that change something (else "read only" equals "complete"). */
	public static function area_writes( string $area ): bool {
		foreach ( \Synenia\Plugin::registry()->all_modules() as $module ) {
			if ( $module->id() === $area ) {
				// The module watches the abilities of its plugin: those may write.
				if ( method_exists( $module, 'observed' ) ) {
					return true;
				}
				foreach ( $module->abilities() as $ability ) {
					if ( Risk::writes( $ability->risk ) ) {
						return true;
					}
				}
				return false;
			}
		}
		return true;
	}

	/**
	 * The areas of the map of a person: the ones of the site, and the ones of the stored map that
	 * are not listed now (their plugin is off), so they stay visible.
	 *
	 * @return array<string, array{label: string, kind: string}>
	 */
	public static function areas_of( array $map ): array {
		$areas = Map::areas();
		foreach ( array_keys( $map ) as $id ) {
			if ( ! isset( $areas[ $id ] ) ) {
				$areas[ $id ] = array( 'label' => $id, 'kind' => 'plugin' );
			}
		}
		return $areas;
	}

	/** @return array<string, string> Level of an area => its label. */
	public static function level_labels(): array {
		return array(
			Map::FULL => __( 'Complete', 'synenia' ),
			Map::READ => __( 'Read only', 'synenia' ),
			Map::OFF  => __( 'Off', 'synenia' ),
		);
	}

	/** The opening of the card of a person, up to its title: the editor of the add-on uses it too. */
	public static function card_head( \WP_User $user, bool $pro ): string {
		// The Base shows the saved limits as they are, without a badge or a lock: nothing here is a locked feature.
		return '<div class="synenia-card"><h2><span class="dashicons dashicons-admin-users"></span> ' . esc_html( $user->user_login ) . ' <span class="synenia-muted">' . esc_html( self::role_of( $user ) ) . '</span> ' . ( $pro && Levels::PRO === Levels::of( 'access-map-edit' ) ? Layout::badge( 'PRO', 'pro' ) : '' ) . Layout::help( __( 'What the AI of this person may do, area by area. The WordPress role is the ceiling: here you can only take away. It applies to the AI, not to what the person does by hand in the back end; every change is recorded in the Log.', 'synenia' ) ) . '</h2>';
	}

	/**
	 * Whether the page of a person is the editor of the add-on (drawn on Extension::ADMIN_PAGE_END)
	 * rather than the read-only view of the Base: only when the site may edit and the add-on has
	 * started (synenia_pro_loaded). A level that says pro without the add-on, through a filter or
	 * a row moved to the Base, still shows the view. Pure.
	 */
	public static function editor_of_add_on( bool $allows_edit, bool $add_on_loaded ): bool {
		return $allows_edit && $add_on_loaded;
	}

	private static function user( \WP_User $user ): void {
		echo '<p><a class="synenia-back" href="' . esc_url( Admin::page_url( array(), 'synenia-access' ) ) . '">&larr; ' . esc_html__( 'Access', 'synenia' ) . '</a></p>';
		if ( self::editor_of_add_on( Levels::allows( 'access-map-edit' ), did_action( 'synenia_pro_loaded' ) > 0 ) ) {
			return; // The editor is Synenia Pro's: it draws it at the end of the page.
		}
		// Without Pro the saved limits still apply: they are shown as they are, and can only be removed.
		$map    = Map::of( (int) $user->ID );
		$labels = self::level_labels();
		echo self::card_head( $user, false ); // phpcs:ignore
		echo View::muted( __( 'Synenia Pro lets you choose, area by area, what the AI of each person may do.', 'synenia' ) . ( $map ? ' ' . __( 'The limits set before still apply, and you can remove them.', 'synenia' ) : '' ) ); // phpcs:ignore
		echo '<table class="synenia-table synenia-map"><tbody>';
		foreach ( self::areas_of( $map ) as $id => $area ) {
			echo '<tr><td><strong>' . esc_html( $area['label'] ) . '</strong></td><td class="synenia-map-levels"><span class="synenia-map-level is-' . esc_attr( $map[ $id ] ?? Map::FULL ) . '">' . esc_html( $labels[ $map[ $id ] ?? Map::FULL ] ) . '</span></td></tr>';
		}
		echo '</tbody></table>';
		if ( $map ) {
			echo Layout::form_open( 'access_map_clear' ) . '<input type="hidden" name="user_id" value="' . (int) $user->ID . '"><p><button class="button">' . esc_html__( 'Remove limits', 'synenia' ) . '</button></p></form>'; // phpcs:ignore
		}
		echo '</div>';
	}
}
