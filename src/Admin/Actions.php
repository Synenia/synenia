<?php
/**
 * Every form of the back end posts here (admin-post.php, action "synenia", nonce "synenia").
 *
 * The actions live in the handler of their area (Admin\Handlers): each handle_* method takes the
 * posted fields and returns a notice code, optionally followed by "|" and a detail.
 */

namespace Synenia\Admin;

use Synenia\Policy\Access;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

final class Actions {

	/** The handlers, one per area. Every action is open to the administrators who can manage Synenia. */
	const HANDLERS = array(
		Handlers\Writing_Handler::class,
		Handlers\Access_Handler::class,
		Handlers\Snippet_Files_Handler::class,
		Handlers\Settings_Handler::class,
		Handlers\Modules_Handler::class,
		Handlers\Routines_Handler::class,
		Handlers\Procedures_Handler::class,
		Handlers\Kit_Handler::class,
		Handlers\Journal_Handler::class,
	);

	/** Notices more than one area uses. */
	public static function common_messages(): array {
		return array(
			'saved'         => array( __( 'Settings saved.', 'synenia' ), false ),
			'forbidden'     => array( __( 'You are not allowed to do this.', 'synenia' ), true ),
			'pro_feature'   => array( __( 'This is part of Synenia Pro on this site.', 'synenia' ), true ),
		);
	}

	/**
	 * The handlers of this site: the ones of the Base and the ones an add-on adds
	 * (Extension::ADMIN_HANDLERS). Read when a form is posted or a notice is shown, never at boot.
	 *
	 * @return class-string<Handlers\Handler>[]
	 */
	public static function handlers(): array {
		$handlers = apply_filters( \Synenia\Kernel\Extension::ADMIN_HANDLERS, self::HANDLERS );
		return array_values( array_filter( is_array( $handlers ) ? $handlers : self::HANDLERS, static fn( $class ) => is_string( $class ) && is_subclass_of( $class, Handlers\Handler::class ) ) );
	}

	/** @return array<string, array{0: string, 1: string}> Action => handler class and method. */
	public static function map(): array {
		$map = array();
		foreach ( self::handlers() as $class ) {
			foreach ( $class::actions() as $action => $method ) {
				$map[ $action ] = array( $class, $method );
			}
		}
		return $map;
	}

	/** @return array<string, array{0: string, 1: bool}> Every notice code => text and whether it is an error. */
	public static function messages(): array {
		$all = self::common_messages();
		foreach ( self::handlers() as $class ) {
			$all += $class::messages();
		}
		return $all;
	}

	public static function init(): void {
		add_action( 'admin_post_synenia', array( __CLASS__, 'dispatch' ) );
	}

	public static function dispatch(): void {
		if ( ! Access::can_manage() ) {
			wp_die( esc_html__( 'You are not allowed to do this.', 'synenia' ), 403 );
		}
		check_admin_referer( 'synenia' );
		$action = isset( $_POST['synenia_action'] ) ? sanitize_key( wp_unslash( $_POST['synenia_action'] ) ) : '';
		$post   = wp_unslash( $_POST );
		$code   = self::run( $action, is_array( $post ) ? $post : array() );
		$back   = wp_get_referer() ?: Admin::page_url();
		$back   = remove_query_arg( array( 'synenia_notice', 'synenia_error' ), $back );
		$parts  = explode( '|', $code, 2 );
		wp_safe_redirect( add_query_arg( array_filter( array( 'synenia_notice' => $parts[0], 'synenia_error' => $parts[1] ?? '' ) ), $back ) );
		exit;
	}

	/** Runs an action by name: 'forbidden' for unknown ones and for who cannot manage Synenia. */
	public static function run( string $action, array $post ): string {
		$map = self::map();
		if ( ! isset( $map[ $action ] ) || ! Access::can_manage() ) {
			return 'forbidden';
		}
		return (string) call_user_func( $map[ $action ], $post );
	}
}
