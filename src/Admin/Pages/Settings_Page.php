<?php
/**
 * Settings, in tabs: agent rules, claude.ai and writing, journal, kit, levels, uninstall. An add-on adds
 * its tabs through Extension::SETTINGS_TABS and draws them on Extension::ADMIN_PAGE_END
 * ("settings:<tab id>"); Synenia Pro adds License.
 */

namespace Synenia\Admin\Pages;

use Synenia\Admin\Admin;
use Synenia\Admin\Layout;
use Synenia\Admin\View;
use Synenia\Knowledge\Instructions;
use Synenia\Knowledge\Site_Rules;
use Synenia\Kernel\Extension;
use Synenia\Policy\Settings;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

final class Settings_Page {

	/** The tabs of the Base, in order: each one is drawn by tab_<id>(). */
	const TABS = array( 'rules', 'ai', 'content', 'journal', 'kit', 'levels', 'uninstall' );

	/** @return array<string, string> Tab id => title: the tabs of the Base and the ones of an add-on. */
	public static function tabs(): array {
		$base = array(
			'rules'     => __( 'Site rules', 'synenia' ),
			'ai'        => __( 'Sign-in & writing', 'synenia' ),
			'content'   => __( 'Content types', 'synenia' ),
			'journal'   => __( 'MCP Activity', 'synenia' ),
			'kit'       => __( 'Kit', 'synenia' ),
			'levels'    => __( 'Base and Pro', 'synenia' ),
			'uninstall' => __( 'Uninstall', 'synenia' ),
		);
		$tabs = apply_filters( Extension::SETTINGS_TABS, $base );
		$tabs = is_array( $tabs ) ? array_filter( $tabs, static fn( $title, $id ) => is_string( $id ) && '' !== $id && sanitize_key( $id ) === $id && is_string( $title ), ARRAY_FILTER_USE_BOTH ) : array();
		return array() === $tabs ? $base : $tabs;
	}

	/**
	 * The tab to show: the one asked for when it exists, otherwise the first one (an old link to a
	 * tab of an add-on that is not active lands there). Pure.
	 *
	 * @param array<string, string> $tabs Tab id => title.
	 */
	public static function chosen( string $asked, array $tabs ): string {
		return isset( $tabs[ $asked ] ) ? $asked : (string) array_key_first( $tabs );
	}

	public static function render(): void {
		$tabs = self::tabs();
		$tab  = self::chosen( isset( $_GET['tab'] ) ? sanitize_key( wp_unslash( $_GET['tab'] ) ) : '', $tabs ); // phpcs:ignore
		Layout::open( __( 'Settings', 'synenia' ) );

		// The sections in a column on the left, the section chosen on the right.
		echo '<div class="synenia-settings"><nav class="synenia-sidenav" aria-label="' . esc_attr__( 'Settings sections', 'synenia' ) . '">';
		foreach ( $tabs as $slug => $label ) {
			printf( '<a class="synenia-sidenav-item%s" href="%s"%s>%s</a>', $slug === $tab ? ' is-on' : '', esc_url( Admin::page_url( array( 'tab' => $slug ), 'synenia-settings' ) ), $slug === $tab ? ' aria-current="page"' : '', esc_html( $label ) );
		}
		echo '</nav><div class="synenia-settings-body">';
		if ( in_array( $tab, self::TABS, true ) ) {
			echo '<div class="synenia-card">';
			call_user_func( array( __CLASS__, 'tab_' . $tab ) );
			echo '</div>';
		} else {
			/** A tab of an add-on: it draws itself, card included. */
			do_action( Extension::ADMIN_PAGE_END, 'settings:' . $tab );
		}
		echo '</div></div>';
		do_action( Extension::ADMIN_PAGE_END, 'settings' );
		Layout::close();
	}

	/**
	 * One option of a settings form: a checkbox with its name and one line that says what it
	 * does; the rest of the explanation is behind the question mark.
	 */
	private static function option( string $name, bool $on, string $title, string $summary, string $details = '', bool $disabled = false ): void {
		echo '<div class="synenia-option"><label><input type="checkbox" name="' . esc_attr( $name ) . '" value="1"' . checked( $on, true, false ) . disabled( $disabled, true, false ) . '>';
		echo '<span><strong>' . esc_html( $title ) . '</strong><span class="synenia-muted">' . esc_html( $summary ) . '</span></span></label>';
		echo '' !== $details ? Layout::help( $details ) : ''; // phpcs:ignore
		echo '</div>';
	}

	/** The rules the administrators write for the agents, and the text an agent receives. */
	private static function tab_rules(): void {
		echo '<h2>' . esc_html__( 'Rules of this site', 'synenia' ) . Layout::help( __( 'The agent receives these rules when it connects or, with clients that skip that step, from synenia/agent-context, after the rules of Synenia. They add to the rules of Synenia and cannot replace them. The agent cannot change them through the option abilities of Synenia; PHP code it runs at the Pro level still could. Other logged-in users of the site who query the MCP server get the rules of Synenia without the rules of this site.', 'synenia' ) ) . '</h2>'; // phpcs:ignore
		/* translators: 1: maximum number of rules, 2: maximum length of a rule. */
		echo '<p class="synenia-muted">' . esc_html( sprintf( __( 'What an agent must know about this site. One rule per line, up to %1$d rules of %2$d characters.', 'synenia' ), Site_Rules::MAX_RULES, Site_Rules::MAX_LENGTH ) ) . '</p>';
		echo Layout::form_open( 'settings_rules' ); // phpcs:ignore
		echo '<textarea name="site_rules" rows="8" class="large-text" placeholder="' . esc_attr__( 'Never change the footer: another agency manages it.', 'synenia' ) . '">' . esc_textarea( implode( "\n", Site_Rules::all() ) ) . '</textarea>';
		echo '<p><button class="button button-primary">' . esc_html__( 'Save', 'synenia' ) . '</button></p></form>';
		echo '<details class="synenia-more"><summary>' . esc_html__( 'What the agent receives', 'synenia' ) . '</summary><p class="synenia-muted">' . esc_html__( 'The full text, with the rules of Synenia, of the active modules and of this site.', 'synenia' ) . '</p>';
		echo '<pre class="synenia-pre is-wrap">' . esc_html( Instructions::text() ) . '</pre></details>';
	}

	/** The kit: export what this site has, import a file from another site. */
	private static function tab_kit(): void {
		$have   = \Synenia\Knowledge\Kit::available();
		$labels = array(
			'procedures' => __( 'Procedures written on this site', 'synenia' ),
			'site_rules' => __( 'Rules of this site', 'synenia' ),
			'snippets'   => __( 'Snippets', 'synenia' ),
			'gtm4wp'     => __( 'GTM4WP settings', 'synenia' ),
		);
		// Procedures of the site and snippets are features of Synenia Pro: their boxes are there only where it is on.
		if ( \Synenia\Kernel\Levels::PRO !== \Synenia\Kernel\Levels::site() ) {
			unset( $labels['procedures'], $labels['snippets'] );
		}
		$boxes = static function ( ?array $counts = null ) use ( $labels ): string {
			$html = '';
			foreach ( $labels as $part => $label ) {
				$none  = null !== $counts && 0 === ( $counts[ $part ] ?? 0 );
				$html .= '<p><label><input type="checkbox" name="parts[' . esc_attr( $part ) . ']" value="1"' . ( $none ? ' disabled' : ' checked' ) . '> ' . esc_html( $label ) . ( null === $counts ? '' : ' <span class="synenia-muted">(' . (int) $counts[ $part ] . ')</span>' ) . '</label></p>';
			}
			return $html;
		};
		echo '<h2>' . esc_html__( 'Export a kit', 'synenia' ) . Layout::help( __( 'One file with what you set up on this site, to bring it to another one. GTM4WP settings travel without the container id, the environment and the keys of other services: those belong to one site. No password, license or access is ever in a kit.', 'synenia' ) ) . '</h2>'; // phpcs:ignore
		echo Layout::form_open( 'kit_export' ) . $boxes( $have ); // phpcs:ignore
		echo '<p><button class="button button-primary"' . ( 0 === array_sum( $have ) ? ' disabled' : '' ) . '>' . esc_html__( 'Export', 'synenia' ) . '</button></p></form>';

		echo '<h2>' . esc_html__( 'Import a kit', 'synenia' ) . Layout::help( __( 'Adds to what this site has and replaces nothing, except a procedure of this site with the same name. Rules already here stay first. GTM4WP settings are applied only if GTM4WP is active. Procedures and snippets travel with Synenia Pro: a snippet arrives switched off.', 'synenia' ) ) . '</h2>'; // phpcs:ignore
		if ( null !== \Synenia\Admin\Handlers\Kit_Handler::gate( \Synenia\Kernel\Levels::TABLE, \Synenia\Kernel\Levels::site() ) ) {
			echo View::muted( __( 'Part of Synenia Pro.', 'synenia' ), '', 'lock' ); // phpcs:ignore
			return;
		}
		echo str_replace( '<form ', '<form enctype="multipart/form-data" ', Layout::form_open( 'kit_import' ) ); // phpcs:ignore
		echo '<p><input type="file" name="file" accept=".json,application/json" required></p>' . $boxes(); // phpcs:ignore
		echo '<p><button class="button button-primary">' . esc_html__( 'Import', 'synenia' ) . '</button></p></form>';
	}

	/** The table of the levels, read only. */
	private static function tab_levels(): void {
		Levels_Section::render();
	}

	/**
	 * How sign-in (OAuth) stands, as Settings and Access show it: its text and the kind of its badge.
	 *
	 * @return array{0: string, 1: string}
	 */
	public static function oauth_state( array $settings ): array {
		if ( ! \Synenia\Connection\OAuth::available() ) {
			return array( __( 'Not available', 'synenia' ), 'muted' );
		}
		if ( \Synenia\Connection\OAuth::blocked() ) {
			return array( __( 'Off for the whole site', 'synenia' ), 'muted' );
		}
		if ( $settings['oauth'] ) {
			return array( __( 'On', 'synenia' ), 'ok' );
		}
		if ( \Synenia\Connection\OAuth::started_elsewhere() ) {
			return array( __( 'On from another plugin', 'synenia' ), 'warn' );
		}
		return array( __( 'Off', 'synenia' ), 'muted' );
	}

	/** Whether the option "No OAuth on this site, also from other plugins" is shown: only where it does something. */
	public static function oauth_off_shown( array $settings ): bool {
		return \Synenia\Connection\OAuth::available() && ( $settings['oauth_off'] || \Synenia\Connection\OAuth::started_elsewhere() );
	}

	/** What an AI may open on this site: writing by itself, and the connections from claude.ai. */
	private static function tab_ai(): void {
		$settings    = Settings::all();
		$oauth_ready = \Synenia\Connection\OAuth::available();
		$elsewhere   = \Synenia\Connection\OAuth::started_elsewhere();
		echo View::muted( __( 'For who works from the phone or by voice.', 'synenia' ), __( 'Everything here is off until you turn it on, site by site, and an AI cannot change it.', 'synenia' ) ); // phpcs:ignore
		echo Layout::form_open( 'settings_access' ); // phpcs:ignore

		echo '<h2>' . esc_html__( 'Writing', 'synenia' ) . '</h2>';
		self::option(
			'ai_writing',
			(bool) $settings['ai_writing'],
			__( 'The AI may turn writing on', 'synenia' ),
			__( 'The AI of an administrator turns writing on when asked, for 60 minutes.', 'synenia' ),
			__( 'For who works by voice or from the phone: the AI of an administrator turns writing on when asked, after an explicit yes, for 60 minutes. Then it goes off by itself. Every time is recorded in the Log.', 'synenia' )
		);
		self::option(
			'person_confirms',
			(bool) $settings['person_confirms'],
			__( 'The person confirms, not the AI', 'synenia' ),
			__( 'Deletions and changes that cannot be undone need a yes in a dialog of the program of the person.', 'synenia' ),
			__( 'Normally the AI passes confirm=true after asking in the chat, and Synenia trusts that it asked. With this on, that is refused: the AI must use the tool synenia-confirm, and the program shows the person a dialog with what would happen. It needs a program that supports it (MCP 2026-07-28 with elicitation): with one that does not, these changes cannot be made by the AI and stay possible from wp-admin.', 'synenia' )
		);

		$state = Layout::badge( ...self::oauth_state( $settings ) );
		echo '<h2>' . esc_html__( 'Connections by signing in (Claude, ChatGPT)', 'synenia' ) . ' ' . $state . '</h2>'; // phpcs:ignore
		self::option(
			'oauth',
			(bool) $settings['oauth'],
			__( 'Allow AI apps to connect by signing in (OAuth)', 'synenia' ),
			$oauth_ready ? __( 'Claude, on the web and on the phone, can connect to this site. ChatGPT also needs the box below.', 'synenia' ) : __( 'Not available: this copy of Synenia was built without the OAuth library.', 'synenia' ),
			$oauth_ready ? __( 'For Claude and ChatGPT on the web and on the phone, which cannot use a password: each person adds this site as a connector, signs in to WordPress and presses Allow. The connection is listed in Access under their user and works with their role and permissions. The site must be reachable from the internet over HTTPS.', 'synenia' ) : '',
			! $oauth_ready
		);
		if ( $oauth_ready ) {
			self::option(
				'oauth_chatgpt',
				(bool) $settings['oauth_chatgpt'],
				__( 'Allow ChatGPT too', 'synenia' ),
				__( 'ChatGPT can connect by signing in, like Claude. It needs the box above. Switching it off disconnects the ChatGPT connections already made.', 'synenia' ),
				__( 'Off by default, so a site that turned sign-in on for Claude does not start accepting ChatGPT with an update. ChatGPT connects with the same rules: each person signs in and presses Allow, and the AI gets their role and permissions. It needs the OAuth documents in /.well-known/ to reach WordPress (see the checks in Access).', 'synenia' )
			);
		}
		if ( $elsewhere ) {
			echo '<div class="synenia-notice is-warn"><p><strong>' . esc_html__( 'OAuth is already on: another plugin of this site starts it (Rank Math SEO does).', 'synenia' ) . '</strong> ' . esc_html__( 'Whoever can sign in to WordPress can connect an AI, whatever is chosen above.', 'synenia' ) . Layout::help( __( 'The other plugin carries the same OAuth library. Synenia applies its rules to those connections too: they are listed in Access, limited to MCP, and follow roles, permissions and the writing switch. To have no OAuth at all, tick the box below.', 'synenia' ) ) . '</p></div>'; // phpcs:ignore
		}
		if ( self::oauth_off_shown( $settings ) ) {
			self::option(
				'oauth_off',
				(bool) $settings['oauth_off'],
				__( 'No OAuth on this site, also from other plugins', 'synenia' ),
				__( 'Nobody connects an AI with OAuth. It does nothing while the box above is ticked.', 'synenia' ),
				__( 'Turns off the OAuth server that another plugin starts: nobody connects an AI with OAuth, the connections already made stop working until this is unticked. Accesses with a password (Claude Code) are not touched.', 'synenia' )
			);
		}
		echo '<p><button class="button button-primary">' . esc_html__( 'Save', 'synenia' ) . '</button></p></form>';
	}

	/**
	 * Which content types of the theme and the other plugins the AI may edit, besides pages and posts:
	 * with the same autosave, publish step, change journal and undo.
	 */
	private static function tab_content(): void {
		$candidates = \Synenia\Modules\Gutenberg\Content::candidates();
		$chosen     = (array) Settings::get( 'content_types' );
		echo '<h2>' . esc_html__( 'Content types', 'synenia' ) . '</h2>';
		echo View::muted( __( 'The AI always edits pages and posts. Tick the other content types it may edit too.', 'synenia' ), __( 'They work like pages: a change to a published item is saved as its autosave, the one WordPress offers in the editor, and goes live only with publish-draft, after a yes; every change is in the change journal and can be undone. Only content types of the theme and of other plugins that are public and use the editor are listed; templates of page builders are left out. An AI cannot change this list.', 'synenia' ) ); // phpcs:ignore
		if ( ! $candidates ) {
			echo '<p>' . esc_html__( 'This site has no other content types.', 'synenia' ) . '</p>';
			return;
		}
		echo Layout::form_open( 'settings_content' ); // phpcs:ignore
		foreach ( $candidates as $name => $label ) {
			$count = (int) ( wp_count_posts( $name )->publish ?? 0 );
			/* translators: 1: content type name, 2: number of published items. */
			$line = sprintf( _n( '%1$s · %2$d published', '%1$s · %2$d published', $count, 'synenia' ), $name, $count );
			echo '<div class="synenia-option"><label><input type="checkbox" name="content_types[]" value="' . esc_attr( $name ) . '"' . checked( in_array( $name, $chosen, true ), true, false ) . '><span><strong>' . esc_html( $label ) . '</strong><span class="synenia-muted">' . esc_html( $line ) . '</span></span></label></div>';
		}
		echo '<p><button class="button button-primary">' . esc_html__( 'Save', 'synenia' ) . '</button></p></form>';
	}

	private static function tab_journal(): void {
		$settings = Settings::all();
		echo '<h2>' . esc_html__( 'MCP Activity', 'synenia' ) . '</h2>';
		echo Layout::form_open( 'settings_journal' ); // phpcs:ignore
		printf( '<p><label><input type="checkbox" name="ask_request" value="1"%s> %s</label><br><span class="synenia-muted">%s</span></p>', checked( $settings['ask_request'], true, false ), esc_html__( 'Ask the AI what the user asked for', 'synenia' ), esc_html__( 'One short sentence, on its first call and when the request changes. It is shown under each block of work in MCP Activity, marked as stated by the AI.', 'synenia' ) );
		printf( '<p><label><input type="checkbox" name="ask_reason" value="1"%s> %s</label></p>', checked( $settings['ask_reason'], true, false ), esc_html__( 'Ask the agent the reason for every change', 'synenia' ) );
		printf( '<p><label>%s <input type="number" name="retention_days" min="7" max="3650" value="%d" class="small-text"> %s</label></p>', esc_html__( 'Keep entries for', 'synenia' ), (int) $settings['retention_days'], esc_html__( 'days', 'synenia' ) );
		$kept = \Synenia\Storage\Cleanup::retention_days();
		if ( $kept < (int) $settings['retention_days'] ) {
			/* translators: %d: number of days. */
			echo View::muted( sprintf( __( 'Synenia Base keeps the last %d days. With Synenia Pro the days set here apply.', 'synenia' ), $kept ) ); // phpcs:ignore
		}
		echo '<p><button class="button button-primary">' . esc_html__( 'Save', 'synenia' ) . '</button></p></form>';
	}

	private static function tab_uninstall(): void {
		$flags  = Settings::get( 'uninstall' );
		$labels = array(
			'journal' => __( 'Change journal', 'synenia' ),
			'log'     => __( 'Call log', 'synenia' ),
			'agent'   => __( 'Agent user and its passwords', 'synenia' ),
			'snippets' => __( 'Snippets and backups', 'synenia' ),
		);
		echo '<h2>' . esc_html__( 'When Synenia is deleted, also delete', 'synenia' ) . '</h2>';
		echo Layout::form_open( 'settings_uninstall' ); // phpcs:ignore
		foreach ( $labels as $key => $label ) {
			printf( '<p><label><input type="checkbox" name="uninstall[%s]" value="1"%s> %s</label></p>', esc_attr( $key ), checked( ! empty( $flags[ $key ] ), true, false ), esc_html( $label ) );
		}
		echo '<p><button class="button button-primary">' . esc_html__( 'Save', 'synenia' ) . '</button></p></form>';
	}
}
