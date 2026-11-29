<?php
/**
 * Procedures: the steps an agent follows for a common job. One card per procedure, with where
 * it comes from and whether it is on. The procedures written for this site and the steps this
 * site adds to a procedure are Synenia Pro's: it draws them at the end of the page
 * (Extension::ADMIN_PAGE_END "procedures"), the list and its forms, or the form of one procedure.
 */

namespace Synenia\Admin\Pages;

use Synenia\Admin\Admin;
use Synenia\Admin\Layout;
use Synenia\Admin\View;
use Synenia\Knowledge\Procedures;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

final class Procedures_Page {

	/** Origin => array( label, badge kind ). */
	private static function origins(): array {
		return array(
			Procedures::BUILT_IN => array( __( 'Included', 'synenia' ), 'muted' ),
			Procedures::PACK     => array( __( 'Downloaded', 'synenia' ), 'pro' ),
			Procedures::SITE     => array( __( 'This site', 'synenia' ), 'read' ),
		);
	}

	public static function render(): void {
		Layout::open( __( 'Procedures', 'synenia' ) );
		$name = isset( $_GET['procedure'] ) ? sanitize_key( wp_unslash( $_GET['procedure'] ) ) : ''; // phpcs:ignore
		$all  = Procedures::all();
		if ( '' !== $name && isset( $all[ $name ] ) ) {
			self::one( $name, $all[ $name ] );
		} else {
			self::groups( $all );
		}
		do_action( \Synenia\Kernel\Extension::ADMIN_PAGE_END, 'procedures' );
		Layout::close();
	}

	/** The procedures that come with Synenia (or with the license); the ones of the site, when an add-on gives them. */
	private static function groups( array $all ): void {
		echo View::muted( __( 'The steps an agent follows for a common job, built for the plugins of this site.', 'synenia' ), __( 'An agent asked for one of these jobs reads the procedure first (synenia/get-procedure) and does its steps in order. Each procedure takes the steps of the plugins the site has. A procedure is text: it does nothing by itself.', 'synenia' ) ); // phpcs:ignore
		$got = array_filter( $all, static fn( array $def ): bool => Procedures::SITE !== $def['origin'] );
		echo '<h2 class="synenia-group-title">' . esc_html__( 'Included', 'synenia' ) . Layout::help( __( 'They come with Synenia, or with the license (marked Downloaded). You can switch them off, not change their text.', 'synenia' ) ) . '</h2>'; // phpcs:ignore
		self::grid( $got );
		self::locked();
		if ( \Synenia\Kernel\Levels::PRO !== \Synenia\Kernel\Levels::site() ) {
			$kept = Procedures::state()['own'];
			echo View::muted( __( 'Synenia Pro adds procedures you write for this site.', 'synenia' ) . ( $kept ? ' ' . __( 'The ones written here before are kept and come back with it.', 'synenia' ) : '' ) ); // phpcs:ignore
		}
	}

	/** The included procedures of the Pro on a Base site: listed, not running, no switch. */
	private static function locked(): void {
		$locked = Procedures::locked();
		if ( ! $locked ) {
			return;
		}
		echo '<div class="synenia-grid">';
		foreach ( $locked as $def ) {
			echo '<div class="synenia-card synenia-module is-off">';
			echo '<div class="synenia-module-head"><h2>' . esc_html( $def['title'] ) . '</h2></div>';
			echo '<p class="synenia-muted">' . esc_html( $def['when'] ) . '</p>';
			echo View::muted( __( 'Part of Synenia Pro.', 'synenia' ), '', 'lock' ); // phpcs:ignore
			echo '</div>';
		}
		echo '</div>';
	}

	/**
	 * The cards of a set of procedures (name => definition with origin), each with its switch and
	 * the link to its steps. Synenia Pro draws the procedures of the site with it.
	 */
	public static function grid( array $all ): void {
		$origins = self::origins();
		echo '<div class="synenia-grid">';
		foreach ( $all as $name => $def ) {
			$missing = Procedures::missing_here( $name );
			$on      = Procedures::is_on( $name ) && ! $missing;
			echo '<div class="synenia-card synenia-module' . ( $on ? '' : ' is-off' ) . '">';
			echo '<div class="synenia-module-head"><h2>' . esc_html( $def['title'] ) . ( Procedures::PACK === $def['origin'] ? ' ' . Layout::badge( $origins[ Procedures::PACK ][0], $origins[ Procedures::PACK ][1] ) : '' ) . '</h2>'; // phpcs:ignore
			echo Layout::switch_form( 'toggle_procedure', $on, array( 'procedure' => $name ), $def['title'], (bool) $missing, __( 'The plugin it works with is not on this site', 'synenia' ) ); // phpcs:ignore
			echo '</div><p class="synenia-muted">' . esc_html( $def['when'] ) . '</p>';
			echo '<div class="synenia-module-foot">';
			echo '<span class="synenia-muted">' . ( $missing ? esc_html__( 'Not available on this site.', 'synenia' ) : '' ) . '</span>';
			echo '<a class="synenia-link" href="' . esc_url( Admin::page_url( array( 'procedure' => $name ), 'synenia-procedures' ) ) . '">' . esc_html__( 'Steps', 'synenia' ) . ' →</a>';
			echo '</div></div>';
		}
		echo '</div>';
	}

	private static function one( string $name, array $def ): void {
		$origins = self::origins();
		$missing = Procedures::missing_here( $name );
		echo '<p><a href="' . esc_url( Admin::page_url( array(), 'synenia-procedures' ) ) . '">← ' . esc_html__( 'All procedures', 'synenia' ) . '</a></p>';
		echo '<div class="synenia-card"><div class="synenia-module-head"><h2>' . esc_html( $def['title'] ) . ' ' . Layout::badge( $origins[ $def['origin'] ][0], $origins[ $def['origin'] ][1] ) . '</h2>'; // phpcs:ignore
		echo Layout::switch_form( 'toggle_procedure', Procedures::is_on( $name ) && ! $missing, array( 'procedure' => $name ), $def['title'], (bool) $missing, __( 'The plugin it works with is not on this site', 'synenia' ) ); // phpcs:ignore
		echo '</div><p class="synenia-muted">' . esc_html( $def['when'] ) . ' <code>' . esc_html( $name ) . '</code></p>';
		if ( $missing ) {
			/* translators: %s: names of abilities. */
			echo '<div class="synenia-notice is-warn"><p>' . esc_html( sprintf( __( 'Not available on this site: it needs %s.', 'synenia' ), implode( ', ', $missing ) ) ) . '</p></div>';
		}
		echo '<h3>' . esc_html__( 'What the agent receives', 'synenia' ) . '</h3>';
		echo '<pre class="synenia-pre is-wrap">' . esc_html( (string) Procedures::text( $name ) ) . '</pre></div>';
	}
}
