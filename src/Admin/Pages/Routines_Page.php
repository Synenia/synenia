<?php
/**
 * Routines: what Synenia does by itself around the tools an AI calls (Kernel\Routines). The list
 * says what each one does; the page of a routine is one template for all, drawn from what the
 * routine declares (Admin\Routine_View): where it works in the pipeline, its options, what it does
 * at each point, its last results and the tools that run it. Nothing is turned on or off here.
 */

namespace Synenia\Admin\Pages;

use Synenia\Admin\Admin;
use Synenia\Admin\Handlers\Routines_Handler;
use Synenia\Admin\Layout;
use Synenia\Admin\Routine_View;
use Synenia\Admin\View;
use Synenia\Kernel\Routine_Registry;
use Synenia\Kernel\Routines;
use Synenia\Plugin;
use Synenia\Storage\Call_Log;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

final class Routines_Page {

	const PAGE = 'synenia-routines';

	public static function render(): void {
		Layout::open( __( 'Routines', 'synenia' ) );
		$id = isset( $_GET['routine'] ) ? sanitize_key( (string) wp_unslash( $_GET['routine'] ) ) : ''; // phpcs:ignore
		if ( '' !== $id && ! isset( Routines::catalog()[ $id ] ) ) {
			echo View::notice( __( 'There is no routine with this name on this site: here are all of them.', 'synenia' ), 'warn' ); // phpcs:ignore
			$id = '';
		}
		'' !== $id ? self::one( $id ) : self::all();
		Layout::close();
	}

	/** Every tool Synenia has on this site, whatever is switched off: the routines are a fact of the tool. */
	public static function abilities(): array {
		$list = array();
		foreach ( Plugin::registry()->all_modules() as $module ) {
			foreach ( $module->abilities() as $ability ) {
				$list[] = $ability;
			}
		}
		return $list;
	}

	public static function url( string $routine = '' ): string {
		return Admin::page_url( '' !== $routine ? array( 'routine' => $routine ) : array(), self::PAGE );
	}

	private static function icon( string $routine ): string {
		return '<span class="synenia-routine-icon"><span class="dashicons dashicons-' . esc_attr( Routines::catalog()[ $routine ]['icon'] ?? 'admin-generic' ) . '" aria-hidden="true"></span></span>';
	}

	private static function kind( array $routine ): string {
		return $routine['configurable'] ? Layout::badge( __( 'Configurable', 'synenia' ), 'pro' ) : Layout::badge( __( 'Fixed', 'synenia' ), 'muted' );
	}

	private static function all(): void {
		echo '<p class="synenia-page-lead">' . esc_html__( 'What Synenia does by itself around the tools an AI calls. Each tool runs the routines it needs: you do not turn them on or off, some you can configure for this site.', 'synenia' ) . '</p>';
		$abilities = self::abilities();
		$catalog   = self::listed();
		$every     = self::everywhere();
		$groups    = array(
			'before' => __( 'Before the tool runs', 'synenia' ),
			'after'  => __( 'After the tool has run', 'synenia' ),
		);
		foreach ( $groups as $when => $title ) {
			echo '<h2 class="synenia-routine-when">' . esc_html( $title ) . '</h2><div class="synenia-card synenia-flush synenia-routines">';
			foreach ( $catalog as $id => $routine ) {
				if ( $when !== $routine['when'] ) {
					continue;
				}
				$count = count( Routines::tools( $id, $abilities ) );
				/* translators: %d: number of tools. */
				$used = in_array( $id, $every, true ) ? __( 'all tools', 'synenia' ) : sprintf( _n( '%d tool', '%d tools', $count, 'synenia' ), $count );
				echo '<a class="synenia-routine" href="' . esc_url( self::url( $id ) ) . '">' . self::icon( $id ); // phpcs:ignore
				echo '<span class="synenia-routine-text"><strong>' . esc_html( $routine['label'] ) . '</strong><span class="synenia-muted">' . esc_html( $routine['what'] ) . '</span></span>';
				echo self::kind( $routine ) . '<span class="synenia-muted synenia-routine-used">' . esc_html( $used ) . '</span></a>'; // phpcs:ignore
			}
			echo '</div>';
		}
	}

	/**
	 * The routines of the list: the built-in ones and the added ones this site may run (a routine
	 * of another level is not listed; its page still opens from a call that ran it), in order().
	 */
	private static function listed(): array {
		return self::order( array_intersect_key( Routines::catalog(), array_flip( Routines::runnable() ) ) );
	}

	/**
	 * The order of the list: an added routine right after the built-in routine of the node it hooks
	 * into first (Error log after Site check), in the order they were added; one whose node belongs
	 * to no built-in routine at the end. Pure.
	 *
	 * @param array<string, array> $catalog Entries of Routines::catalog().
	 * @return array<string, array>
	 */
	public static function order( array $catalog ): array {
		$after = array();
		$last  = array();
		$built = array_flip( Routines::BUILT_IN );
		foreach ( $catalog as $id => $routine ) {
			if ( isset( $built[ $id ] ) ) {
				continue;
			}
			$owner = self::owner_in( $catalog, (string) ( $routine['nodes'][0] ?? '' ) );
			if ( '' !== $owner ) {
				$after[ $owner ][ $id ] = $routine;
			} else {
				$last[ $id ] = $routine;
			}
		}
		$out = array();
		foreach ( $catalog as $id => $routine ) {
			if ( isset( $built[ $id ] ) ) {
				$out[ $id ] = $routine;
				$out       += $after[ $id ] ?? array();
			}
		}
		return $out + $last;
	}

	/** The built-in routine of the catalog whose nodes include $node, '' for none. Pure. */
	private static function owner_in( array $catalog, string $node ): string {
		foreach ( Routines::BUILT_IN as $id ) {
			if ( isset( $catalog[ $id ] ) && in_array( $node, (array) $catalog[ $id ]['nodes'], true ) ) {
				return $id;
			}
		}
		return '';
	}

	/**
	 * The page of one routine: the same template for all, drawn from what the routine declares
	 * (Admin\Routine_View). From the site it takes the tools that run it, the latest calls of MCP
	 * Activity (one query, read once), what its try found last and how it stands here.
	 */
	private static function one( string $id ): void {
		$registry = Plugin::routines();
		$routine  = $registry->get( $id );
		if ( null === $routine ) {
			self::all();
			return;
		}
		$data = array(
			'tools'      => Routines::tools( $id, self::abilities(), $registry ),
			'everywhere' => in_array( $id, self::everywhere(), true ),
			'rows'       => self::recent_calls(),
			'now'        => time(),
			'zone'       => wp_timezone(),
			'allowed'    => Routine_Registry::allowed( (string) ( $registry->entry( $routine )['feature'] ?? $routine->feature() ) ),
		);
		// What its action "try" found last, under its buttons.
		if ( isset( self::asked( static fn() => $routine->actions(), array() )['try'] ) ) {
			$try         = get_option( Routines_Handler::result_option( $id, 'try' ), null );
			$data['try'] = is_array( $try ) ? $try : null;
		}
		$data['state'] = self::asked( static fn() => $routine->state(), null );
		echo Routine_View::page( $routine, $registry, $data ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Routine_View escapes.
		do_action( \Synenia\Kernel\Extension::ADMIN_PAGE_END, 'routine:' . $id );
	}

	/** Calls read for "Last results": the latest ones of MCP Activity with a trace. */
	const RECENT = 200;

	/**
	 * The latest calls made through Synenia, newest first: only what "Last results" reads.
	 *
	 * @return array<int, array{id: string, created: string, ability: string, trace: string}>
	 */
	private static function recent_calls(): array {
		global $wpdb;
		$table = Call_Log::table();
		$rows  = $wpdb->get_results( $wpdb->prepare( "SELECT id, created, ability, trace FROM {$table} WHERE source = 'synenia' AND type <> 'system' AND trace IS NOT NULL AND trace <> '' ORDER BY id DESC LIMIT %d", self::RECENT ), ARRAY_A ); // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared,WordPress.DB.DirectDatabaseQuery
		return is_array( $rows ) ? $rows : array();
	}

	/**
	 * What a routine says when its page asks (its actions, its state), or $fallback when it breaks:
	 * the page of a routine is drawn whatever an add-on does.
	 *
	 * @param mixed $fallback
	 * @return mixed
	 */
	private static function asked( callable $ask, $fallback ) {
		try {
			return $ask();
		} catch ( \Throwable $e ) {
			return $fallback;
		}
	}

	/** @var string[]|null The routines every tool runs (Routines::everywhere()), once per request. */
	private static $everywhere = null;

	/** The routines every tool of this site runs, read once per page. */
	private static function everywhere(): array {
		if ( null === self::$everywhere ) {
			self::$everywhere = Routines::everywhere( self::abilities() );
		}
		return self::$everywhere;
	}

	/**
	 * The routines of a tool as labels, for the lists of tools: full when the routine runs every
	 * time, outlined when it runs in some cases. The ones every tool runs (Routines::everywhere())
	 * are left out: a tool that runs no other says so, with their names.
	 */
	public static function chips( \Synenia\Kernel\Ability $ability ): string {
		$html    = '';
		$catalog = Routines::catalog();
		$every   = self::everywhere();
		foreach ( Routines::of( $ability ) as $id => $case ) {
			if ( in_array( $id, $every, true ) ) {
				continue;
			}
			$html .= '<a class="synenia-chip' . ( 'always' === $case ? '' : ' is-cond' ) . '" href="' . esc_url( self::url( $id ) ) . '" title="' . esc_attr( 'always' === $case ? $catalog[ $id ]['what'] : ucfirst( $case ) ) . '">' . esc_html( $catalog[ $id ]['label'] ) . '</a>';
		}
		if ( '' !== $html ) {
			return '<span class="synenia-chips">' . $html . '</span>';
		}
		if ( ! \Synenia\Kernel\Risk::writes( $ability->risk ) ) {
			return '<span class="synenia-chips-none">' . esc_html__( 'None: it only reads', 'synenia' ) . '</span>';
		}
		// Nothing beyond what every tool runs: said in words, so that the cell is not read as missing.
		$names = array_map( static fn( string $id ): string => (string) ( $catalog[ $id ]['label'] ?? $id ), $every );
		/* translators: %s: names of the routines every tool runs, e.g. "Permissions and Record". */
		return '<span class="synenia-chips-none">' . esc_html( sprintf( __( 'Only %s', 'synenia' ), self::names( $names ) ) ) . '</span>';
	}

	/** Names in a sentence: "A", "A and B", "A, B and C". Pure. */
	public static function names( array $names ): string {
		$names = array_values( $names );
		if ( count( $names ) < 2 ) {
			return (string) ( $names[0] ?? '' );
		}
		$last = array_pop( $names );
		/* translators: 1: names but the last, separated by commas, 2: the last name. */
		return sprintf( __( '%1$s and %2$s', 'synenia' ), implode( ', ', $names ), $last );
	}
}
