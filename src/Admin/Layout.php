<?php
/**
 * Frame of every Synenia page: brand bar with the writing switch, notices. An add-on adds its own
 * pieces to the frame through Extension::ADMIN_BAR (Synenia Pro: the level of the license).
 */

namespace Synenia\Admin;

use Synenia\Kernel\Extension;
use Synenia\Policy\Mode;
use Synenia\Storage\Log_Query;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

final class Layout {

	/** Notice codes from Actions → text and whether it is an error: each area declares its own. */
	public static function messages(): array {
		return Actions::messages();
	}

	/** The form for feedback on the plugin, on synenia.com, with its topic chosen (issue #6). */
	const FEEDBACK_URL = 'https://synenia.com/contact/?topic=feedback#form';

	public static function open( string $title ): void {
		$writing = Mode::state();
		echo '<div class="wrap synenia-app">';
		echo '<div class="synenia-bar"><span class="synenia-logo"><img src="' . esc_url( plugins_url( 'assets/brand/synenia-logo-white.svg', SYNENIA_FILE ) ) . '" alt="Synenia" width="96" height="32"></span>';
		echo '<span class="synenia-bar-pills">';
		/** Inside the brand bar, after the logo: the place of a pill (Synenia Pro: the license). */
		do_action( Extension::ADMIN_BAR, 'bar' );
		echo self::last_call_pill(); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- built escaped.
		echo '</span>';
		$on     = 'on' === $writing['writing'];
		$fixed  = defined( 'SYNENIA_WRITE_MODE' );
		$detail = $fixed ? __( 'set in wp-config.php', 'synenia' ) : '';
		if ( ! empty( $writing['window'] ) ) {
			$opener = get_userdata( (int) $writing['window']['user'] );
			/* translators: 1: time, 2: user login. */
			$detail = sprintf( __( 'until %1$s · turned on by the AI of %2$s', 'synenia' ), wp_date( 'H:i', (int) $writing['window']['until'] ), $opener ? $opener->user_login : '#' . (int) $writing['window']['user'] );
		}
		// The switch is the state: locked when wp-config.php decides, or when writing is on for a reason the back end cannot turn off.
		$locked = $fixed || ( $on && ! in_array( $writing['source'], array( 'switch', 'ai' ), true ) );
		echo '<a class="synenia-bar-feedback" href="' . esc_url( self::FEEDBACK_URL ) . '" target="_blank" rel="noopener">' . esc_html__( 'Send feedback', 'synenia' ) . '<span class="screen-reader-text"> ' . esc_html__( '(opens in a new tab)', 'synenia' ) . '</span></a>';
		echo '<span class="synenia-bar-writing"><span>' . esc_html__( 'Writing', 'synenia' ) . '</span>';
		if ( '' !== $detail ) {
			echo '<span class="synenia-bar-detail">' . esc_html( $detail ) . '</span>';
		}
		echo self::switch_form( $on ? 'stop' : 'writing_on', $on, array(), __( 'Writing', 'synenia' ), $locked, $fixed ? __( 'Set in wp-config.php', 'synenia' ) : __( 'It cannot be turned off from here', 'synenia' ) ); // phpcs:ignore
		echo '</span>';
		echo '</div>';
		echo '<h1 class="screen-reader-text">' . esc_html( $title ) . '</h1>';
		self::notice();
		Content_Types_Notice::render();
		/** Under the bar and the notices: the place of banners and warnings of an add-on. */
		do_action( Extension::ADMIN_BAR, 'notices' );
	}

	/**
	 * The pill of the last call of an AI (#113): how long ago, with a link to MCP Activity for who
	 * may open it, only the time for the others.
	 */
	private static function last_call_pill(): string {
		$created = Log_Query::last_call();
		$at      = '' !== $created ? strtotime( $created . ' UTC' ) : false;
		return self::last_call_html( false === $at ? null : (int) $at, time(), current_user_can( 'manage_options' ) ? Admin::page_url( array(), 'synenia-journal' ) : '' );
	}

	/**
	 * The pill of the last call: its text, the exact time on hover, the link when there is one. Pure
	 * but for the escaping and the date.
	 */
	public static function last_call_html( ?int $at, int $now, string $link ): string {
		$text  = '<span class="dashicons dashicons-clock" aria-hidden="true"></span>' . esc_html( self::last_call_text( $at, $now ) );
		$title = null !== $at ? ' title="' . esc_attr( View::datetime( $at ) ) . '"' : '';
		if ( '' !== $link ) {
			return '<a class="synenia-pill synenia-pill-call" href="' . esc_url( $link ) . '"' . $title . '>' . $text . '</a>';
		}
		return '<span class="synenia-pill synenia-pill-call"' . $title . '>' . $text . '</span>';
	}

	/** "Last AI call: 12 min ago", or that there was none. Pure. */
	public static function last_call_text( ?int $at, int $now ): string {
		if ( null === $at ) {
			return __( 'No AI calls yet', 'synenia' );
		}
		$ago = max( 0, $now - $at );
		if ( $ago < MINUTE_IN_SECONDS ) {
			return __( 'Last AI call: less than a minute ago', 'synenia' );
		}
		if ( $ago < HOUR_IN_SECONDS ) {
			$n = intdiv( $ago, MINUTE_IN_SECONDS );
			/* translators: %d: minutes. */
			return sprintf( _n( 'Last AI call: %d min ago', 'Last AI call: %d min ago', $n, 'synenia' ), $n );
		}
		if ( $ago < DAY_IN_SECONDS ) {
			$n = intdiv( $ago, HOUR_IN_SECONDS );
			/* translators: %d: hours. */
			return sprintf( _n( 'Last AI call: %d hour ago', 'Last AI call: %d hours ago', $n, 'synenia' ), $n );
		}
		$n = intdiv( $ago, DAY_IN_SECONDS );
		/* translators: %d: days. */
		return sprintf( _n( 'Last AI call: %d day ago', 'Last AI call: %d days ago', $n, 'synenia' ), $n );
	}

	public static function close(): void {
		echo '</div>';
	}

	private static function notice(): void {
		$code  = isset( $_GET['synenia_notice'] ) ? sanitize_key( wp_unslash( $_GET['synenia_notice'] ) ) : ''; // phpcs:ignore
		$error = isset( $_GET['synenia_error'] ) ? sanitize_key( wp_unslash( $_GET['synenia_error'] ) ) : ''; // phpcs:ignore
		$all   = self::messages();
		if ( 'kit_imported' === $code && preg_match( '/^(\d+)-(\d+)$/', $error, $n ) ) {
			/* translators: 1: items added, 2: items left out. */
			echo View::notice( sprintf( __( 'Kit imported: %1$d items added, %2$d left out because this site already has them or cannot take them. Snippets arrive switched off.', 'synenia' ), (int) $n[1], (int) $n[2] ), 'ok' ); // phpcs:ignore
			return;
		}
		$numbered = isset( $all[ $code ] ) ? self::with_numbers( $all[ $code ][0], $error ) : null;
		if ( null !== $numbered ) {
			echo View::notice( $numbered, $all[ $code ][1] ? 'error' : 'ok' ); // phpcs:ignore
			return;
		}
		if ( isset( $all[ $code ] ) ) {
			printf(
				'<div class="synenia-notice %s"><p>%s%s</p></div>',
				$all[ $code ][1] ? 'is-error' : 'is-ok',
				esc_html( $all[ $code ][0] ),
				$error ? ' <code>' . esc_html( $error ) . '</code>' : ''
			);
		}
	}

	/**
	 * A message with numbers (%1$d, %2$d...) filled with the numbers that came after its code,
	 * joined by dashes ("2-1"). Null when the message has no number, the numbers are not that, or
	 * there are fewer than the message wants (also in a translation): the plain message is shown.
	 * Pure.
	 */
	public static function with_numbers( string $text, string $numbers ): ?string {
		if ( false === strpos( $text, '%' ) || ! preg_match( '/^\d+(?:-\d+){0,9}$/', $numbers ) ) {
			return null;
		}
		try {
			return vsprintf( $text, array_map( 'intval', explode( '-', $numbers ) ) );
		} catch ( \ValueError | \ArgumentCountError $e ) {
			return null;
		}
	}

	/** A one-button form posting a Synenia action. Extra fields as name => value. */
	public static function button_form( string $action, string $label, string $class = 'button', array $fields = array() ): string {
		$html = '<form method="post" action="' . esc_url( admin_url( 'admin-post.php' ) ) . '" class="synenia-inline">'
			. wp_nonce_field( 'synenia', '_wpnonce', true, false )
			. '<input type="hidden" name="action" value="synenia">'
			. '<input type="hidden" name="synenia_action" value="' . esc_attr( $action ) . '">';
		foreach ( $fields as $name => $value ) {
			$html .= '<input type="hidden" name="' . esc_attr( $name ) . '" value="' . esc_attr( (string) $value ) . '">';
		}
		return $html . '<button class="' . esc_attr( $class ) . '">' . esc_html( $label ) . '</button></form>';
	}

	/**
	 * An on/off switch that posts a Synenia action with on=0|1. Disabled switches show the state
	 * and a reason in the tooltip.
	 */
	public static function switch_form( string $action, bool $on, array $fields, string $label, bool $disabled = false, string $why = '' ): string {
		$fields['on'] = $on ? '0' : '1';
		$html         = '<form method="post" action="' . esc_url( admin_url( 'admin-post.php' ) ) . '" class="synenia-switch-form">'
			. wp_nonce_field( 'synenia', '_wpnonce', true, false )
			. '<input type="hidden" name="action" value="synenia">'
			. '<input type="hidden" name="synenia_action" value="' . esc_attr( $action ) . '">';
		foreach ( $fields as $name => $value ) {
			$html .= '<input type="hidden" name="' . esc_attr( $name ) . '" value="' . esc_attr( (string) $value ) . '">';
		}
		$text  = $on ? __( 'Turn off', 'synenia' ) : __( 'Turn on', 'synenia' );
		$title = $disabled ? $why : $text . ': ' . $label;
		return $html . '<button type="submit" class="synenia-switch' . ( $on ? ' is-on' : '' ) . '" role="switch" aria-checked="' . ( $on ? 'true' : 'false' ) . '"'
			. ' aria-label="' . esc_attr( $text . ': ' . $label ) . '" title="' . esc_attr( $title ) . '"' . ( $disabled ? ' disabled' : '' ) . '>'
			. '<span class="synenia-switch-knob"></span></button></form>';
	}

	/** Opening tag of a form posting a Synenia action (close it with </form>). */
	public static function form_open( string $action ): string {
		return '<form method="post" action="' . esc_url( admin_url( 'admin-post.php' ) ) . '">'
			. wp_nonce_field( 'synenia', '_wpnonce', true, false )
			. '<input type="hidden" name="action" value="synenia">'
			. '<input type="hidden" name="synenia_action" value="' . esc_attr( $action ) . '">';
	}

	/** How many of the values of a filter form are set (empty strings, zeros and nulls do not count). */
	public static function active_filters( array $values ): int {
		return count( array_filter( $values, static fn( $value ) => ! in_array( $value, array( '', 0, '0', null, false ), true ) ) );
	}

	/**
	 * Opens the box that shows and hides a filter form: closed when no filter is set, open (with
	 * the number of filters set) otherwise. Close it with </details>.
	 */
	public static function filter_box( int $active ): string {
		$label = __( 'Filters', 'synenia' );
		if ( $active > 0 ) {
			$label .= ' ' . self::badge( (string) $active, 'pro' );
		}
		return '<details class="synenia-filter-box"' . ( $active > 0 ? ' open' : '' ) . '><summary>' . $label . '</summary>';
	}

	/**
	 * A question mark that shows an explanation when the pointer is on it or it has the focus: for
	 * what helps to understand a page but is not needed to use it.
	 */
	public static function help( string $text ): string {
		return ' <span class="synenia-help" tabindex="0" role="button" aria-label="' . esc_attr__( 'Help', 'synenia' ) . '">?<span class="synenia-help-text" role="tooltip">' . esc_html( $text ) . '</span></span>';
	}

	public static function badge( string $text, string $kind ): string {
		return '<span class="synenia-badge synenia-badge-' . esc_attr( $kind ) . '">' . esc_html( $text ) . '</span>';
	}
}
