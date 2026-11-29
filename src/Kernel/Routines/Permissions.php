<?php
/**
 * Routine Permissions (Base, critical), in three nodes before the tool:
 *
 * - context: who is calling. The MCP session id (a child call shares the one of its parent) and,
 *   for a write, what allowed it (the switch, the constant or an action clicked in the back end).
 * - policy: what the table of levels keeps for Pro (the ability or its module) needs a Pro site
 *   (reading too); the user needs the WordPress capability the ability declares and an area their
 *   map does not switch off; write abilities need the writing switch on (child calls included).
 * - dry_run: a write ability called with dry_run=true returns its plan and changes nothing.
 *
 * It replaces the stages context, policy and dry run with the same refusals, codes and notes.
 */

namespace Synenia\Kernel\Routines;

use Synenia\Kernel\Ability;
use Synenia\Kernel\Base_Routine;
use Synenia\Kernel\Call;
use Synenia\Kernel\Levels;
use Synenia\Kernel\Result;
use Synenia\Kernel\Risk;
use Synenia\Kernel\Routines;
use Synenia\Policy\Mode;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

final class Permissions extends Base_Routine {

	const ID = Routines::PERMISSIONS;

	/** @var callable(): bool Whether writing is on. */
	private $writing;

	/** @var callable(string): bool Whether this site can use a feature of the table of levels ("ability:<name>", "module:<id>"). */
	private $allows;

	/** @var callable(string): string Id of the module of an ability (its full name); '' when none. */
	private $module_of;

	/** @var callable(Call): ?\WP_Error The role check: null when the user may. */
	private $authorize;

	/** @var callable(Call): ?\WP_Error The map of the user: null when it allows the call. */
	private $map;

	/** @var callable(int): string The WordPress role of a user, for the trace. */
	private $role;

	/**
	 * @param callable|null $writing   Whether writing is on (Mode::writing()).
	 * @param callable|null $allows    Whether the site can use a feature of the table of levels.
	 * @param callable|null $authorize The role check of the ability. Given without $map, the map is not asked.
	 * @param callable|null $map       The map of the user (Policy\Map::check()).
	 * @param callable|null $module_of The module of an ability, by its full name.
	 * @param callable|null $role      The role of a user, by id.
	 */
	public function __construct( ?callable $writing = null, ?callable $allows = null, ?callable $authorize = null, ?callable $map = null, ?callable $module_of = null, ?callable $role = null ) {
		$this->map       = $map ?? ( $authorize ? static fn(): ?\WP_Error => null : array( \Synenia\Policy\Map::class, 'check' ) );
		$this->writing   = $writing ?? array( Mode::class, 'writing' );
		$this->allows    = $allows ?? array( Levels::class, 'allows' );
		$this->module_of = $module_of ?? static fn( string $name ): string => \Synenia\Plugin::registry()->module_of( $name );
		$this->authorize = $authorize ?? static fn( Call $call ): ?\WP_Error => $call->definition->authorize( $call->input );
		$this->role      = $role ?? array( self::class, 'role_of' );
	}

	public function id(): string {
		return self::ID;
	}

	public function critical(): bool {
		return true;
	}

	public function info(): array {
		return array(
			'label' => __( 'Permissions', 'synenia' ),
			'icon'  => 'shield',
			'what'  => __( 'Checks that writing is on and that the person may use this tool.', 'synenia' ),
			'limit' => __( 'It does not judge whether the change is a good idea: it checks who may do what.', 'synenia' ),
		);
	}

	public function points(): array {
		return array(
			array(
				'node'    => 'context',
				'phase'   => 'before',
				'does'    => array( __( 'Reads who is calling: the person, their role and the access they use.', 'synenia' ) ),
				'effect'  => 'observes',
				'options' => array(),
			),
			array(
				'node'    => 'policy',
				'phase'   => 'before',
				'does'    => array( __( 'A tool that changes the site is refused while writing is off.', 'synenia' ), __( 'A tool of an area switched off for that person, or that this site does not have (the part of Synenia that is Pro), is refused.', 'synenia' ) ),
				'effect'  => 'can-stop',
				'options' => array(
					array(
						'key'   => 'access',
						'type'  => 'link',
						'label' => __( 'Areas and people', 'synenia' ),
						'help'  => __( 'Who may connect an AI and which areas each person may use.', 'synenia' ),
						'url'   => 'admin.php?page=synenia-access',
					),
				),
			),
			array(
				'node'    => 'dry_run',
				'phase'   => 'before',
				'does'    => array( __( 'With dry_run the tool only says what it would do.', 'synenia' ) ),
				'effect'  => 'can-stop',
				'options' => array(),
			),
		);
	}

	public function options(): array {
		return array(
			array(
				'key'      => 'ai_writing',
				'type'     => 'bool',
				'label'    => __( 'An AI may turn writing on', 'synenia' ),
				'help'     => __( 'With this on, an AI can turn writing on by itself for 60 minutes, when the person asks for it.', 'synenia' ),
				'default'  => false,
				'settings' => 'ai_writing',
			),
		);
	}

	public function runs_for( Ability $ability ): string {
		return 'always';
	}

	public function before( Call $call, string $node ): ?Result {
		switch ( $node ) {
			case 'context':
				$this->context( $call );
				return null;
			case 'policy':
				return $this->policy( $call );
			case 'dry_run':
				return $this->dry_run( $call );
		}
		return null;
	}

	/** Call context: MCP session id (shared by child calls), and what allowed a write. */
	private function context( Call $call ): void {
		if ( $call->parent ) {
			$call->session_id = $call->parent->session_id;
			return;
		}
		$raw = isset( $_SERVER['HTTP_MCP_SESSION_ID'] ) ? (string) $_SERVER['HTTP_MCP_SESSION_ID'] : ''; // phpcs:ignore
		if ( '' === $raw && function_exists( 'rest_get_authenticated_app_password' ) ) {
			$raw = \Synenia\Storage\Caller::session(); // No sessions in protocol 2026-07-28: a stand-in per access and day.
		}
		$clean            = substr( (string) preg_replace( '/[^A-Za-z0-9_:\-]/', '', $raw ), 0, 64 );
		$call->session_id = '' !== $clean ? $clean : 'none';
		// What allowed the write: the switch, the constant, or an action clicked in the back end.
		if ( Risk::writes( $call->definition->risk ) && function_exists( 'get_option' ) && function_exists( 'home_url' ) ) {
			$call->context['grant'] = Mode::grant();
		}
	}

	/** The rules: levels of the ability and of its module, role, map, writing switch. */
	private function policy( Call $call ): ?Result {
		$feature = 'ability:' . $call->definition->full_name();
		$writing = (bool) ( $this->writing )();
		$call->noted(
			self::ID,
			'ability ' . Levels::of( $feature ) . ', site ' . Levels::site() . ', writing ' . ( $writing ? 'on' : 'off' ),
			array(
				array( 'Writing', $writing ? 'on' : 'off' ),
				array( 'Level', 'tool ' . Levels::of( $feature ) . ', site ' . Levels::site() ),
				array( 'Role', $this->role( $call ) ),
			)
		);
		if ( ! ( $this->allows )( $feature ) ) {
			return Result::fail( Levels::refusal( $feature ) );
		}
		// The module counts too (the registry already hides its abilities: this is the second wall).
		$module = (string) ( $this->module_of )( $call->definition->full_name() );
		if ( '' !== $module && ! ( $this->allows )( 'module:' . $module ) ) {
			return Result::fail( Levels::refusal( 'module:' . $module ) );
		}
		$denied = ( $this->authorize )( $call );
		if ( $denied instanceof \WP_Error ) {
			return Result::fail( $denied );
		}
		$denied = ( $this->map )( $call );
		if ( $denied instanceof \WP_Error ) {
			return Result::fail( $denied );
		}
		if ( Risk::writes( $call->definition->risk ) && ! $writing && ! $call->definition->while_reading ) {
			return Result::fail( new \WP_Error( 'synenia_read_mode', 'Synenia is in read mode: writing is off on this site (an administrator turns it on from the top bar of the Synenia pages). Tell the user and wait.' ) );
		}
		return null;
	}

	/** Dry run: a write ability called with dry_run=true returns its plan and changes nothing. */
	private function dry_run( Call $call ): ?Result {
		if ( ! Risk::writes( $call->definition->risk ) ) {
			$call->skipped( self::ID, 'the interface is "read": nothing to preview' );
			return null;
		}
		if ( ! $call->dry_run ) {
			$call->skipped( self::ID, 'dry_run was not asked' );
			return null;
		}
		$call->noted( self::ID, 'applied: dry_run=true, the plan is returned and nothing changes' );
		$result          = Result::ok( self::plan( $call ) );
		$result->dry_run = true;
		return $result;
	}

	/** The ability's plan, or a default one. */
	public static function plan( Call $call ) {
		$plan = $call->definition->plan( $call );
		if ( null !== $plan ) {
			return $plan;
		}
		return array(
			'would_run' => $call->ability,
			'targets'   => array_map(
				static fn( $t ) => is_object( $t ) && method_exists( $t, 'key' ) ? $t->key() : (string) $t,
				$call->definition->targets( $call )
			),
			'input'     => $call->input,
		);
	}

	/** The role of the caller for the trace: it only describes, so a reader that breaks does not close the call. */
	private function role( Call $call ): string {
		try {
			return (string) ( $this->role )( (int) $call->user_id );
		} catch ( \Throwable $e ) {
			return 'unknown';
		}
	}

	/** The roles of a user (their slugs), "none" when they have none or cannot be read. */
	public static function role_of( int $user_id ): string {
		$user  = function_exists( 'get_userdata' ) ? get_userdata( $user_id ) : false;
		$roles = is_object( $user ) ? array_values( array_filter( array_map( 'strval', (array) ( get_object_vars( $user )['roles'] ?? array() ) ) ) ) : array();
		return $roles ? implode( ', ', $roles ) : 'none';
	}
}
