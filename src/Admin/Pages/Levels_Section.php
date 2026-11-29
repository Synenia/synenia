<?php
/**
 * Settings › Base and Pro: the table of the levels as it is, name and level of every row, and the
 * limits of each level. Read only: the table changes with a release, not from here.
 */

namespace Synenia\Admin\Pages;

use Synenia\Admin\View;
use Synenia\Kernel\Levels;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

final class Levels_Section {

	/** Prints the section for this release's table. */
	public static function render(): void {
		echo self::html( Levels::TABLE, array_intersect_key( Levels::LIMITS, array_flip( Levels::USED_LIMITS ) ) ); // phpcs:ignore
	}

	/**
	 * The section as HTML, already escaped.
	 *
	 * @param array<string, string>           $table  Feature => level.
	 * @param array<string, array{0:int,1:int}> $limits Name => array( Base, Pro ).
	 */
	public static function html( array $table, array $limits ): string {
		$html  = '<h2>' . esc_html( __( 'Base and Pro', 'synenia' ) ) . '</h2>';
		$html .= View::muted( __( 'What is part of Synenia Pro on this site and what is Base. A feature that is not listed is Base.', 'synenia' ) );
		$html .= View::table_open( array( __( 'Feature', 'synenia' ), __( 'Level', 'synenia' ) ) );
		foreach ( $table as $name => $level ) {
			$pro   = Levels::PRO === Levels::of_in( $table, (string) $name );
			$html .= '<tr><td><code>' . esc_html( (string) $name ) . '</code></td><td><span class="synenia-level' . ( $pro ? ' is-pro' : '' ) . '">' . esc_html( $pro ? __( 'Pro', 'synenia' ) : __( 'Base', 'synenia' ) ) . '</span></td></tr>';
		}
		$html .= View::table_close();
		$html .= View::table_open( array( __( 'Limit', 'synenia' ), __( 'Base', 'synenia' ), __( 'Pro', 'synenia' ) ) );
		foreach ( $limits as $name => $values ) {
			$html .= '<tr><td><code>' . esc_html( (string) $name ) . '</code></td><td>' . (int) $values[0] . '</td><td>' . (int) $values[1] . '</td></tr>';
		}
		return $html . View::table_close();
	}
}
