<?php
/**
 * The guided start (issue #5, version B): from the Plugins page to the first job with the AI, in
 * three screens of Access (?start=1|2|3). Here: the apps and their way to connect, where the
 * person is, who connected, the notice on the Plugins page and the question the waiting box of
 * the second screen asks every few seconds. The screens are drawn by Pages\Start_Page.
 */

namespace Synenia\Admin;

use Synenia\Connection\Passwords;
use Synenia\Policy\Access;
use Synenia\Storage\Call_Log;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

final class Start {

	/** The AI apps of the first screen, with the way each one connects. Labels are translated where drawn. */
	const APPS = array(
		'claude'  => array( 'way' => 'oauth' ),
		'chatgpt' => array( 'way' => 'oauth' ),
		'code'    => array( 'way' => 'key' ),
		'other'   => array( 'way' => 'key' ),
	);

	/** User meta: this administrator closed the notice on the Plugins page. */
	const USER_META = 'synenia_start_closed';

	/** User meta: this administrator hid the guide on top of Access ("Don't show again"). */
	const HIDDEN_META = 'synenia_start_hidden';

	/** Action of admin-ajax asked by the waiting box. */
	const AJAX = 'synenia_start_status';

	public static function init(): void {
		add_action( 'admin_notices', array( __CLASS__, 'plugins_notice' ) );
		add_action( 'wp_ajax_' . self::AJAX, array( __CLASS__, 'ajax_status' ) );
	}

	/**
	 * The screen and the app from the query: the second screen needs a known app (without one it
	 * is the first), the third can go without. Pure.
	 *
	 * @return array{0: int, 1: string}
	 */
	public static function where( string $step, string $app ): array {
		$step = ctype_digit( $step ) ? (int) $step : 1;
		$app  = isset( self::APPS[ $app ] ) ? $app : '';
		if ( $step < 2 || $step > 3 || ( 2 === $step && '' === $app ) ) {
			return array( 1, '' );
		}
		return array( $step, $app );
	}

	/**
	 * The latest call of a signed-in user among the rows of the call log, newest last: who
	 * connected and with which app. A request without a user (before signing in), a refused one,
	 * or one of another user when $user is given, does not count. Pure.
	 *
	 * @param array<int, array{user_id: int|string, client: string, created: string}> $rows
	 * @return array{user_id: int, client: string, at: string}|null
	 */
	public static function connected( array $rows, ?int $user = null ): ?array {
		for ( $i = count( $rows ) - 1; $i >= 0; $i-- ) {
			$id = (int) ( $rows[ $i ]['user_id'] ?? 0 );
			// Reopened #5: a call that worked, of the user who looks at the page (not a refused one, not another administrator's).
			if ( $id > 0 && ( null === $user || $id === $user ) && 'ok' === ( $rows[ $i ]['status'] ?? 'ok' ) ) {
				return array(
					'user_id' => (int) $rows[ $i ]['user_id'],
					'client'  => (string) ( $rows[ $i ]['client'] ?? '' ),
					'at'      => (string) ( $rows[ $i ]['created'] ?? '' ),
				);
			}
		}
		return null;
	}

	/** The requests on MCP since a moment (UTC), oldest first, at most 50. */
	public static function calls_since( int $since ): array {
		global $wpdb;
		$table = Call_Log::table();
		$rows  = $wpdb->get_results( $wpdb->prepare( "SELECT user_id, client, created, status FROM {$table} WHERE source = 'mcp' AND created >= %s ORDER BY id DESC LIMIT 50", gmdate( 'Y-m-d H:i:s', $since ) ), ARRAY_A ); // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
		return array_reverse( is_array( $rows ) ? $rows : array() );
	}

	/** The waiting box asks: has an AI called since the page opened? */
	public static function ajax_status(): void {
		check_ajax_referer( self::AJAX );
		if ( ! Access::can_manage() ) {
			wp_send_json_error( null, 403 );
		}
		$since = isset( $_GET['since'] ) ? (int) $_GET['since'] : time(); // phpcs:ignore WordPress.Security.NonceVerification.Recommended
		$found = self::connected( self::calls_since( $since ), (int) get_current_user_id() );
		if ( null === $found ) {
			wp_send_json_success( array( 'connected' => false ) );
		}
		$user = get_userdata( $found['user_id'] );
		wp_send_json_success(
			array(
				'connected' => true,
				'text'      => self::connected_text( $user ? (string) $user->user_login : '#' . $found['user_id'], $found['client'] ),
			)
		);
	}

	/** "Connected: Claude, as francesco." */
	public static function connected_text( string $user, string $client ): string {
		if ( '' === $client ) {
			/* translators: %s: user login. */
			return sprintf( __( 'Connected, as %s.', 'synenia' ), $user );
		}
		/* translators: 1: name of the AI app, 2: user login. */
		return sprintf( __( 'Connected: %1$s, as %2$s.', 'synenia' ), $client, $user );
	}

	/**
	 * On the Plugins page, to the administrators, while no AI is connected: the way to the guided
	 * start. Closed for good by this administrator with its button.
	 */
	public static function plugins_notice(): void {
		$screen = function_exists( 'get_current_screen' ) ? get_current_screen() : null;
		if ( ! $screen || 'plugins' !== $screen->id || ! Access::can_manage() || get_user_meta( get_current_user_id(), self::USER_META, true ) || Passwords::all() ) {
			return;
		}
		$start = Admin::page_url( array( 'start' => 1 ), 'synenia-access' );
		echo '<div class="notice notice-info synenia-start-notice"><p><strong>' . esc_html__( 'Synenia is active.', 'synenia' ) . '</strong> ' . esc_html__( 'Connect your AI app to this site in three steps: it reads the site first, and changes it only when you turn on writing.', 'synenia' ) . '</p>';
		echo '<div class="synenia-start-notice-actions"><a class="button button-primary" href="' . esc_url( $start ) . '">' . esc_html__( 'Get started', 'synenia' ) . '</a>';
		echo Layout::form_open( 'start_close' ) . '<button type="submit" class="button-link">' . esc_html__( 'Not now', 'synenia' ) . '</button></form></div></div>'; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped
	}

	/** This administrator hid the guide on top of Access. */
	public static function hidden(): bool {
		return (bool) get_user_meta( get_current_user_id(), self::HIDDEN_META, true );
	}

	/** "Don't show again": the guide leaves the top of Access, a button in the head brings it back. */
	public static function hide(): string {
		update_user_meta( get_current_user_id(), self::HIDDEN_META, 1 );
		return '';
	}

	/** The button in the head of Access: the guide is on top again. */
	public static function show(): string {
		delete_user_meta( get_current_user_id(), self::HIDDEN_META );
		return '';
	}

	/** The notice on the Plugins page, closed by this administrator. */
	public static function close(): string {
		update_user_meta( get_current_user_id(), self::USER_META, 1 );
		return '';
	}
}
