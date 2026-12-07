<?php
/**
 * The guided start (issue #5, version B), a panel on top of Access, open until the administrator
 * hides it with "Don't show again": which AI app, how to connect that one (with a box that turns
 * green when its first call arrives), and the first job. The step is in the address
 * (?start=1|2|3&app=…). Admin\Start holds the logic; the ways to connect are the ones of Access,
 * drawn for one app.
 */

namespace Synenia\Admin\Pages;

use Synenia\Admin\Admin;
use Synenia\Admin\Layout;
use Synenia\Admin\Start;
use Synenia\Connection\OAuth;
use Synenia\Policy\Mode;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

final class Start_Page {

	/**
	 * @param bool $hidden The administrator hid the guide and opened it from a link: no button to hide it again.
	 */
	public static function render( int $step, string $app, bool $hidden = false ): void {
		echo '<section class="synenia-start" id="synenia-start" aria-labelledby="synenia-start-title"><div class="synenia-start-head"><div class="synenia-start-headline">';
		echo '<span class="synenia-start-icon dashicons dashicons-welcome-learn-more" aria-hidden="true"></span><div><h2 id="synenia-start-title">' . esc_html__( 'Get started', 'synenia' ) . '</h2>';
		self::progress( $step );
		echo '</div></div>';
		if ( ! $hidden ) {
			// Back to Access without ?start= (reopened #5): wp_get_referer() reads the last _wp_http_referer.
			echo Layout::form_open( 'start_hide' ) . '<input type="hidden" name="_wp_http_referer" value="' . esc_attr( (string) wp_parse_url( Admin::page_url( array(), 'synenia-access' ), PHP_URL_PATH ) . '?page=synenia-access' ) . '"><button type="submit" class="button synenia-start-hide"><span class="dashicons dashicons-hidden" aria-hidden="true"></span> ' . esc_html__( 'Don\'t show again', 'synenia' ) . '</button></form>'; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped
		}
		echo '</div><div class="synenia-start-body">';
		if ( 2 === $step ) {
			self::connect( $app );
		} elseif ( 3 === $step ) {
			self::first_job( $app );
		} else {
			self::choose();
		}
		echo '</div></section>';
	}

	/** The name of an app, as people know it. */
	public static function label( string $app ): string {
		$labels = array(
			'claude'  => __( 'Claude', 'synenia' ),
			'chatgpt' => __( 'ChatGPT', 'synenia' ),
			'code'    => __( 'Claude Code', 'synenia' ),
			'other'   => __( 'Another app', 'synenia' ),
		);
		return $labels[ $app ] ?? '';
	}

	private static function url( int $step, string $app = '' ): string {
		return Admin::page_url( array_filter( array( 'start' => $step, 'app' => $app ) ), 'synenia-access' ) . '#synenia-start';
	}

	private static function progress( int $step ): void {
		$names = array( 1 => __( 'Your AI app', 'synenia' ), 2 => __( 'Connect it', 'synenia' ), 3 => __( 'First job', 'synenia' ) );
		echo '<ol class="synenia-start-progress">';
		foreach ( $names as $n => $name ) {
			$state = $n < $step ? 'is-done' : ( $n === $step ? 'is-current' : '' );
			echo '<li class="' . esc_attr( $state ) . '"' . ( $n === $step ? ' aria-current="step"' : '' ) . '><span class="synenia-start-num">' . (int) $n . '</span> ' . esc_html( $name ) . '</li>';
		}
		echo '</ol>';
	}

	private static function choose(): void {
		echo '<h3>' . esc_html__( 'Which AI app will work on this site?', 'synenia' ) . '</h3>';
		echo '<p class="synenia-muted">' . esc_html__( 'Synenia lets your AI app read this site and, when you allow it, change it. Each person connects their own app, on their own WordPress user.', 'synenia' ) . '</p>';
		$lines = array(
			'claude'  => __( 'claude.ai and the Claude apps for computer and phone. You sign in with WordPress.', 'synenia' ),
			'chatgpt' => __( 'ChatGPT on the web, as a custom MCP server. You sign in with WordPress.', 'synenia' ),
			'code'    => __( 'In a terminal or a code editor. Synenia makes a key for you.', 'synenia' ),
			'other'   => __( 'Any app that adds MCP servers: with a key, or by signing in if it can.', 'synenia' ),
		);
		echo '<div class="synenia-start-apps">';
		foreach ( Start::APPS as $app => $info ) {
			echo '<a class="synenia-start-app" href="' . esc_url( self::url( 2, $app ) ) . '"><strong>' . esc_html( self::label( $app ) ) . '</strong><span class="synenia-muted">' . esc_html( $lines[ $app ] ) . '</span></a>';
		}
		echo '</div>';
	}

	private static function connect( string $app ): void {
		echo '<p class="synenia-start-back"><a class="synenia-back" href="' . esc_url( self::url( 1 ) ) . '">&larr; ' . esc_html__( 'Choose another app', 'synenia' ) . '</a></p>';
		/* translators: %s: name of the AI app. */
		echo '<h3>' . esc_html( sprintf( __( 'Connect %s', 'synenia' ), self::label( $app ) ) ) . '</h3>';
		if ( 'oauth' === Start::APPS[ $app ]['way'] ) {
			self::oauth_steps( $app );
		} else {
			self::key_steps( $app );
		}
		self::waiting( $app );
	}

	private static function oauth_steps( string $app ): void {
		if ( ! OAuth::active() ) {
			echo Access_Page::sign_in_off(); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped
			return;
		}
		if ( 'chatgpt' === $app && ! OAuth::chatgpt_on( true, (bool) \Synenia\Policy\Settings::get( 'oauth_chatgpt' ) ) ) {
			echo '<div class="synenia-way-off"><div><p><strong>' . esc_html__( 'ChatGPT is not allowed on this site yet.', 'synenia' ) . '</strong></p><p class="synenia-muted">' . esc_html__( 'An administrator turns on "Allow ChatGPT too" in Settings, then ChatGPT connects like Claude.', 'synenia' ) . '</p></div>';
			echo '<a class="button button-primary" href="' . esc_url( Admin::page_url( array( 'tab' => 'ai' ), 'synenia-settings' ) ) . '">' . esc_html__( 'Open Settings', 'synenia' ) . '</a></div>';
			return;
		}
		$where = 'chatgpt' === $app
			? __( 'In ChatGPT: open Plugins (chatgpt.com/plugins), press + and choose Add custom MCP server. Paste the address, choose OAuth as authentication, then confirm and press Create as a plugin.', 'synenia' )
			: __( 'In claude.ai: Settings › Connectors › Add custom connector. Paste the address and give it a name, like the name of this site. The Claude apps for computer and phone then have it too.', 'synenia' );
		echo '<ol class="synenia-steps"><li><div><strong>' . esc_html__( 'Copy the address of this site', 'synenia' ) . '</strong>' . Access_Page::copy_field( 'synenia-start-address', OAuth::endpoint() ) . '</div></li>'; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped
		echo '<li><div><strong>' . esc_html__( 'Add it to your AI app', 'synenia' ) . '</strong><span class="synenia-muted">' . esc_html( $where ) . '</span></div></li>';
		echo '<li><div><strong>' . esc_html__( 'Sign in here and press Allow', 'synenia' ) . '</strong><span class="synenia-muted">' . esc_html__( 'Your AI app opens the login page of this site. Sign in with your WordPress user and press Allow: the AI gets the role of that user.', 'synenia' ) . '</span></div></li></ol>';
	}

	private static function key_steps( string $app ): void {
		if ( null !== Access_Page::new_key( Admin::page_url( array( 'start' => 2, 'app' => $app ), 'synenia-access' ) . '#synenia-start-wait' ) ) {
			return;
		}
		echo Layout::form_open( 'agent' ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped
		echo '<ol class="synenia-steps"><li><div><strong>' . esc_html__( 'Name the key', 'synenia' ) . '</strong><span class="synenia-muted">' . esc_html__( 'After the app or the computer, so you recognise it later. The key works with your user and your role.', 'synenia' ) . '</span>';
		/* translators: %s: name of the AI app. */
		echo '<div class="synenia-access-new"><input type="text" name="access_name" class="regular-text" maxlength="60" value="' . esc_attr( sprintf( __( '%s on my computer', 'synenia' ), self::label( $app ) ) ) . '" aria-label="' . esc_attr__( 'Name of the key', 'synenia' ) . '" autocomplete="off"></div></div></li>';
		echo '<li><div><strong>' . esc_html__( 'Create the key', 'synenia' ) . '</strong><span class="synenia-muted">' . esc_html__( 'You see it once, with the command or the details to paste in your app.', 'synenia' ) . '</span><div><button class="button button-primary">' . esc_html__( 'Create the key', 'synenia' ) . '</button></div></div></li></ol></form>';
		if ( 'other' === $app && OAuth::active() ) {
			echo '<p class="synenia-muted">' . esc_html__( 'If your app can sign in with OAuth, you can add this address instead of a key, and sign in here:', 'synenia' ) . '</p>' . Access_Page::copy_field( 'synenia-start-address', OAuth::endpoint() ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped
		}
	}

	/** The box that waits for the first call of the AI, asked again every few seconds (admin.js). */
	private static function waiting( string $app ): void {
		$ask = add_query_arg(
			array(
				'action'   => Start::AJAX,
				'_wpnonce' => wp_create_nonce( Start::AJAX ),
				'since'    => time() - 5,
			),
			admin_url( 'admin-ajax.php' )
		);
		echo '<div class="synenia-start-wait" id="synenia-start-wait" data-synenia-start-wait="' . esc_url( $ask ) . '" aria-live="polite">';
		echo '<p class="synenia-start-wait-text"><span class="spinner is-active" aria-hidden="true"></span> ' . esc_html__( 'Waiting for the first call from your AI app. When it is connected, ask it: “What can you do on this site?”', 'synenia' ) . '</p>';
		echo '<a class="button" href="' . esc_url( self::url( 3, $app ) ) . '" data-synenia-start-next>' . esc_html__( 'Next: your first job', 'synenia' ) . ' &rarr;</a></div>';
	}

	private static function first_job( string $app ): void {
		$prompts = array(
			__( 'Use Synenia to check this site and tell me what needs attention.', 'synenia' ),
			__( 'Use Synenia to tell me what is on this site: theme, builder, plugins and main pages.', 'synenia' ),
			__( 'Use Synenia to write a draft page about our services, and leave it as a draft for me to read.', 'synenia' ),
		);
		if ( '' !== $app ) {
			echo '<p class="synenia-start-back"><a class="synenia-back" href="' . esc_url( self::url( 2, $app ) ) . '">&larr; ' . esc_html__( 'Connect it', 'synenia' ) . '</a></p>';
		}
		echo '<div class="synenia-start-cols"><div><h3>' . esc_html__( 'Your first job', 'synenia' ) . '</h3>';
		echo '<p class="synenia-muted">' . esc_html__( 'Write one of these in your AI app. The first two only read the site.', 'synenia' ) . '</p><ol class="synenia-steps">';
		foreach ( $prompts as $i => $prompt ) {
			echo '<li><div>' . Access_Page::copy_field( 'synenia-start-prompt-' . $i, $prompt ) . '</div></li>'; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped
		}
		echo '</ol></div>';
		$on = 'on' === Mode::state()['writing'];
		echo '<div class="synenia-start-aside"><h3>' . esc_html__( 'Before it changes anything', 'synenia' ) . '</h3>';
		echo '<p>' . ( $on ? esc_html__( 'Writing is on: the AI can change the site.', 'synenia' ) : esc_html__( 'Writing is off: the AI reads the site and changes nothing.', 'synenia' ) ) . ' ' . esc_html__( 'You turn it on and off with the Writing switch in the bar above. A draft page, the third job, needs it on.', 'synenia' ) . '</p>';
		echo '<p>' . esc_html__( 'Every change the AI makes is saved in MCP Activity, with what was there before, and can be undone from there.', 'synenia' ) . '</p>';
		echo '<p class="synenia-start-links"><a class="button button-primary" href="' . esc_url( Admin::page_url( array(), 'synenia-journal' ) ) . '">' . esc_html__( 'Open MCP Activity', 'synenia' ) . '</a> <a href="' . esc_url( Layout::FEEDBACK_URL ) . '" target="_blank" rel="noopener">' . esc_html__( 'Tell us how it went', 'synenia' ) . '<span class="screen-reader-text"> ' . esc_html__( '(opens in a new tab)', 'synenia' ) . '</span></a></p></div></div>';
	}
}
