<?php
/**
 * Keeps an AI inside Synenia. This is not protection against the people of the site: it stops the
 * program that holds an access from going round the rules its person works with.
 *
 * - An access created by Synenia (Connection\Passwords) works only on the MCP routes (the server
 *   of Synenia and the ones of other plugins) and the Abilities API: on any other REST route and on XML-RPC it is refused. Requests an ability makes
 *   inside WordPress while it runs are not touched.
 * - The abilities of other plugins get a check in front of their own (WordPress 6.9+): the area
 *   of the plugin must not be off in the map of the user (Policy\Map), and with the area read
 *   only or writing off the ability must be annotated as readonly. Synenia abilities gate
 *   themselves in the pipeline.
 * - An ability of another plugin that Synenia wraps is not called directly with an application
 *   password: the Synenia ability is (levels, journal, undo).
 * - What the AI sends to an ability of another plugin that writes (the HTML widget of a builder)
 *   holds no script, as for the abilities of Synenia (Safety\Script_Guard).
 * - On a site without a valid key, content written by a request that came in with an application
 *   password goes through kses (no unfiltered_html): the Base level does not reach code, not even
 *   through a script an administrator's browser would run.
 */

namespace Synenia\Policy;

use Synenia\Connection\Adapter;
use Synenia\Connection\Passwords;
use WP_Error;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

final class Guard {

	/** REST routes an access of Synenia may call from outside. */
	const OPEN_ROUTES = array( '/mcp/', '/wp-abilities/', '/synenia/v1/' );

	/** @var bool Whether the request that came from outside was already seen. */
	private static $outer_seen = false;

	public static function init(): void {
		add_filter( 'rest_pre_dispatch', array( __CLASS__, 'rest' ), 10, 3 );
		add_filter( 'wp_register_ability_args', array( __CLASS__, 'wrap_original' ), 10, 2 );
		add_filter( 'wp_authenticate_application_password_errors', array( __CLASS__, 'xmlrpc' ), 10, 3 );
		add_filter( 'map_meta_cap', array( __CLASS__, 'no_unfiltered_html' ), 10, 3 );
	}

	/**
	 * Whether an access of Synenia may call a REST route from outside. Pure.
	 *
	 * @param bool   $ours   Whether the request signed in with an access Synenia created.
	 * @param string $route  REST route.
	 * @param string $method HTTP method.
	 */
	public static function route_open( bool $ours, string $route, string $method ): bool {
		if ( ! $ours ) {
			return true;
		}
		foreach ( self::OPEN_ROUTES as $prefix ) {
			if ( 0 === strpos( $route, $prefix ) ) {
				return true;
			}
		}
		// The MCP server of another plugin (Elementor has its own): its abilities are WordPress
		// abilities, so the check in front of them (wrap_original) and the call log apply there too.
		if ( \Synenia\Storage\Traffic::foreign_mcp_route( $route ) ) {
			return true;
		}
		// The Connection check signs in with the new access to see that WordPress accepts it.
		return '/wp/v2/users/me' === $route && 'GET' === strtoupper( $method );
	}

	/**
	 * @param mixed            $result  Response to short-circuit with, or null.
	 * @param \WP_REST_Server  $server  Server.
	 * @param \WP_REST_Request $request Request.
	 * @return mixed
	 */
	public static function rest( $result, $server, $request ) {
		// Only the request that came from outside: the first one dispatched. What abilities ask
		// WordPress while they run (rest_do_request) comes later and passes.
		$outer            = ! self::$outer_seen;
		self::$outer_seen = true;
		if ( null !== $result || ! $outer ) {
			return $result;
		}
		if ( self::route_open( Passwords::is_ours( Passwords::current_id() ), (string) $request->get_route(), (string) $request->get_method() ) ) {
			return $result;
		}
		return new WP_Error(
			'synenia_mcp_only',
			'This access works only through the MCP server of Synenia, not on the WordPress REST API. Use the Synenia abilities; if none does what is needed, tell the user.',
			array( 'status' => 403 )
		);
	}

	/**
	 * @param WP_Error $error Errors collected so far.
	 * @param \WP_User $user  User authenticating with an application password.
	 * @param array    $item  The application password.
	 */
	/** With SYNENIA_DISABLED: the accesses Synenia created are refused everywhere. */
	public static function refuse_ours( $error, $user, $item = null ) {
		if ( is_array( $item ) && Passwords::is_ours( (string) ( $item['uuid'] ?? '' ) ) ) {
			$error->add( 'synenia_disabled', 'Synenia is switched off on this site (SYNENIA_DISABLED): its accesses do not work.' );
		}
		return $error;
	}

	public static function xmlrpc( $error, $user, $item = null ) {
		if ( defined( 'XMLRPC_REQUEST' ) && XMLRPC_REQUEST && is_array( $item ) && Passwords::is_ours( (string) ( $item['uuid'] ?? '' ) ) ) {
			$error->add( 'synenia_mcp_only', 'This access works only through the MCP server of Synenia.' );
		}
		return $error;
	}

	/**
	 * Whether a request may write unfiltered HTML. Pure.
	 *
	 * @param bool $via_password Whether it signed in with an application password.
	 * @param bool $limited      Whether the map of the user limits something: a limited AI does not
	 *                           write scripts an administrator's browser would run.
	 */
	public static function unfiltered_allowed( bool $via_password, bool $limited ): bool {
		return ! $via_password || ! $limited;
	}

	/**
	 * Filter map_meta_cap: see unfiltered_allowed().
	 *
	 * @param string[] $caps    Primitive caps.
	 * @param string   $cap     Meta cap.
	 * @param int      $user_id User.
	 */
	public static function no_unfiltered_html( $caps, $cap, $user_id ) {
		if ( 'unfiltered_html' !== $cap || (int) $user_id !== get_current_user_id() ) {
			return $caps;
		}
		return self::unfiltered_allowed( Passwords::via_password(), array() !== Map::current() ) ? $caps : array( 'do_not_allow' );
	}

	/**
	 * Whether a request that came in with an application password may run an ability of another
	 * plugin, before that plugin decides. Pure.
	 *
	 * @param string $map_says Policy\Map::decide(): '' when the map allows it.
	 * @param bool   $writing  Whether writing is on.
	 * @param bool   $readonly Whether the ability is annotated as readonly (none = it changes).
	 * @return string '' when allowed, else 'off', 'read' (area read only) or 'read_mode'.
	 */
	public static function foreign_allowed( string $map_says, bool $writing, bool $readonly ): string {
		if ( '' !== $map_says ) {
			return $map_says;
		}
		return $writing || $readonly ? '' : 'read_mode';
	}

	/**
	 * Filter wp_register_ability_args (WordPress 6.9+): every ability that is not Synenia's gets a
	 * check in front of its own, for requests that came in with an application password.
	 * - An original that Synenia wraps is refused unless the call comes from the Synenia ability
	 *   that wraps exactly it.
	 * - The area of the plugin must not be off in the map of the user.
	 * - With the area read only, or writing off, the ability must be annotated as readonly.
	 * Then the plugin decides, with its own check.
	 *
	 * @param array  $args Ability arguments.
	 * @param string $name Ability name.
	 */
	public static function wrap_original( $args, $name ) {
		$name = (string) $name;
		if ( ! is_array( $args ) || 0 === strpos( $name, Adapter::PREFIX . '/' ) || 0 === strpos( $name, 'mcp-adapter/' ) ) {
			return $args;
		}
		Map::note( $name );
		$original                    = $args['permission_callback'] ?? null;
		$readonly                    = ! empty( $args['meta']['annotations']['readonly'] );
		$args['permission_callback'] = static function ( $input = null ) use ( $original, $name, $readonly ) {
			if ( Passwords::via_password() ) {
				$wrapped = \Synenia\Plugin::registry()->wrapped();
				if ( isset( $wrapped[ $name ] ) && ! self::from_wrapper( $name ) ) {
					return self::wrapper_error( $name, $wrapped[ $name ] );
				}
				// Inside the Synenia ability that wraps it the pipeline already checked map and switch.
				if ( ! isset( $wrapped[ $name ] ) ) {
					$refusal = Map::refusal( $name, $readonly );
					if ( $refusal ) {
						return $refusal;
					}
					if ( 'read_mode' === self::foreign_allowed( '', Mode::writing(), $readonly ) ) {
						return new WP_Error( 'synenia_read_mode', 'Synenia is in read mode: writing is off on this site (an administrator turns it on from the top bar of the Synenia pages). Tell the user and wait.', array( 'status' => 403 ) );
					}
				}
				// No script through a builder either (the HTML widget of Elementor and the like):
				// in the Base the AI writes no code by any door (Safety\Script_Guard).
				if ( ! $readonly && null !== $input ) {
					$script = \Synenia\Safety\Script_Guard::check( $input, is_array( $input ) ? $input : array(), $name );
					if ( $script ) {
						return $script;
					}
				}
			}
			return is_callable( $original ) ? call_user_func( $original, $input ) : false;
		};
		return $args;
	}

	/** Whether the running Synenia call is the wrapper of this original. */
	private static function from_wrapper( string $name ): bool {
		$call = \Synenia\Kernel\Pipeline::current();
		return $call && $call->definition instanceof \Synenia\Bridge\Wrapped_Ability && $call->definition->source === $name;
	}

	private static function wrapper_error( string $name, string $synenia ): WP_Error {
		$open = isset( \Synenia\Plugin::registry()->abilities()[ $synenia ] );
		return new WP_Error(
			'synenia_use_wrapper',
			$open
				? 'Use ' . $synenia . ' instead of ' . $name . ': it goes through Synenia (levels, journal, undo).'
				: $name . ' is not available through MCP on this site: the Synenia module is off or is not open on this site. Tell the user.',
			array( 'status' => 403 )
		);
	}
}
