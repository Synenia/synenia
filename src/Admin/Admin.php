<?php
/**
 * New accesses, admin bar indicator, the notice of the snippets no longer loaded (Safety\Snippets_Move). The pages live in Menu and Pages\*.
 */

namespace Synenia\Admin;

use Synenia\Storage\Call_Log;
use Synenia\Policy\Mode;
use Synenia\Policy\Access;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

final class Admin {

	const SLUG       = 'synenia';

	public static function init(): void {
		add_action( 'admin_init', array( __CLASS__, 'redirect_old_page' ) );
		add_action( 'admin_bar_menu', array( __CLASS__, 'admin_bar' ), 100 );
		\Synenia\Safety\Snippets_Move::init();
		Start::init();
		add_action( 'admin_notices', array( Pro_Notice::class, 'render' ) );
		add_action( 'admin_notices', array( Pro_Notice::class, 'render_old_pro' ) );
		add_action( 'admin_init', array( Call_Log::class, 'maybe_install' ) );
		add_filter( 'plugin_row_meta', array( __CLASS__, 'plugin_row' ), 10, 2 );
	}

	/** In the list of plugins, under Synenia: what deactivating does to the accesses. */
	public static function plugin_row( $links, $file ) {
		if ( plugin_basename( SYNENIA_FILE ) === $file && is_array( $links ) ) {
			$links[] = esc_html__( 'Deactivating revokes the AI accesses created by Synenia: connect the AI again after reactivating.', 'synenia' );
		}
		return $links;
	}

	private static function allowed(): bool {
		return Access::can_manage();
	}

	public static function page_url( array $args = array(), string $page = self::SLUG ): string {
		return add_query_arg( $args, admin_url( 'admin.php?page=' . $page ) );
	}

	/** Pages that moved: old bookmarks land on the new ones. */
	public static function redirect_old_page(): void {
		global $pagenow;
		if ( 'tools.php' === $pagenow && isset( $_GET['page'] ) && self::SLUG === $_GET['page'] ) { // phpcs:ignore
			wp_safe_redirect( self::page_url() );
			exit;
		}
		// Snippets left Settings for their own page (0.32) and were called Sandbox until 0.44: old bookmarks land there.
		$synenia_old = ( isset( $_GET['page'], $_GET['tab'] ) && 'synenia-settings' === $_GET['page'] && 'sandbox' === $_GET['tab'] ) || ( isset( $_GET['page'] ) && 'synenia-sandbox' === $_GET['page'] ); // phpcs:ignore
		if ( 'admin.php' === $pagenow && $synenia_old ) {
			wp_safe_redirect( self::page_url( array(), 'synenia-snippets' ) );
			exit;
		}
		// Connection was merged into Access (0.23): old bookmarks land there.
		if ( 'admin.php' === $pagenow && isset( $_GET['page'] ) && 'synenia-connect' === $_GET['page'] ) { // phpcs:ignore
			wp_safe_redirect( self::page_url( array(), 'synenia-access' ) );
			exit;
		}
	}

	public static function admin_bar( \WP_Admin_Bar $bar ): void {
		if ( ! self::allowed() || ! Mode::writing() ) {
			return;
		}
		$title = __( 'Synenia: writing on', 'synenia' );
		$bar->add_node(
			array(
				'id'    => 'synenia',
				'title' => '<span style="color:#f0b849">' . esc_html( $title ) . '</span>',
				'href'  => self::page_url(),
			)
		);
	}

	/** Creates an access (an application password) for the current user, only for them: the command is shown once to them. */
	public static function create_access( string $name = '' ): bool {
		$user = wp_get_current_user();
		if ( ! $user->exists() || ! wp_is_application_passwords_available() ) {
			return false;
		}
		$created = \Synenia\Connection\Passwords::create( $user, $name );
		if ( is_wp_error( $created ) ) {
			return false;
		}
		\Synenia\Storage\Call_Log::record_event( 'agent-password-created', array( 'user' => $user->user_login, 'access' => (string) ( $created[1]['name'] ?? '' ) ) );
		// The site calls itself with the new access, while the password is at hand: the Connection
		// check shows at once whether an agent can really connect.
		try {
			\Synenia\Connection\Doctor::self_test( $user->user_login, (string) $created[0] );
		} catch ( \Throwable $e ) {
			unset( $e );
		}
		set_transient(
			'synenia_new_password_' . get_current_user_id(),
			array(
				'user'     => $user->user_login,
				'password' => $created[0],
				'id'       => (string) ( $created[1]['uuid'] ?? '' ),
				'name'     => (string) ( $created[1]['name'] ?? '' ),
			),
			5 * MINUTE_IN_SECONDS
		);
		return true;
	}

	public static function mcp_url(): string {
		return rest_url( 'mcp/mcp-adapter-default-server' );
	}
}
