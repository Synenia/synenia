<?php
/**
 * A theme switch as one target of the journal: the options it changes (Themes::targets(), the
 * theme in use, the widgets and the settings of both themes) are copied and put back together, so
 * undo and the site check never leave the site half way, with a child theme and the wrong parent.
 * Id: "<theme in use>|<new theme>". Each option is read and written as Option_Target does it.
 * Undo compares only the theme in use (Conflict_Scope); a restore empties the rewrite rules.
 */

namespace Synenia\Modules\Site;

use Synenia\Journal\Conflict_Scope;
use Synenia\Journal\Target;
use Synenia\Journal\Target_Type;
use Synenia\Journal\Undo_Losses;
use Synenia\Journal\Targets\Option_Target;
use WP_Error;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

final class Theme_Target implements Target_Type, Conflict_Scope, Undo_Losses {

	/** What undo compares: the theme in use and its folders, not what WordPress rewrites after a switch. */
	const IN_USE = array( 'template', 'stylesheet', 'template_root', 'stylesheet_root' );

	const TYPE = 'theme';

	/** The target of a switch from one theme to another. */
	public static function of( string $current, string $next ): Target {
		return new Target( self::TYPE, $current . '|' . $next );
	}

	/**
	 * The two themes of an id. Pure.
	 *
	 * @return array{0: string, 1: string}
	 */
	public static function themes( string $id ): array {
		$parts = explode( '|', $id, 2 );
		return array( $parts[0], $parts[1] ?? $parts[0] );
	}

	/** The options of an id. Pure. */
	public static function options( string $id ): array {
		[ $current, $next ] = self::themes( $id );
		return Themes::targets( $current, $next );
	}

	public function type(): string {
		return self::TYPE;
	}

	/** Option name => its row ({value, autoload}) or null when it is not there; never null as a whole. */
	public function snapshot( string $id ): array {
		$options = new Option_Target();
		$out     = array();
		foreach ( self::options( $id ) as $name ) {
			$out[ $name ] = $options->snapshot( $name );
		}
		return $out;
	}

	public function restore( string $id, ?array $state ) {
		$options = new Option_Target();
		$errors  = array();
		foreach ( self::options( $id ) as $name ) {
			$row    = is_array( $state ) && is_array( $state[ $name ] ?? null ) ? $state[ $name ] : null;
			$result = $options->restore( $name, $row );
			if ( is_wp_error( $result ) ) {
				$errors[] = $result->get_error_message();
			}
		}
		// The rewrite rules were flushed for the theme that is leaving (its post types): WordPress
		// builds them again on the next request.
		$options->restore( 'rewrite_rules', null );
		return $errors ? new WP_Error( 'synenia_restore_failed', implode( ' ', $errors ) ) : true;
	}

	/**
	 * The widgets, theme_switched and the theme settings are rewritten by WordPress and the new theme
	 * on the request after the switch (and when Appearance › Widgets opens): that is no conflict.
	 */
	public function conflict_part( array $state ): array {
		return array_intersect_key( $state, array_flip( self::IN_USE ) );
	}

	/** Theme settings WordPress itself writes on and after a switch: not something a person set. */
	const OWN_MODS = array( 'sidebars_widgets', 'wp_classic_sidebars' );

	/**
	 * The settings of the new theme that differ from before the switch (logo, menu locations,
	 * colours set in the Customizer…): undo would put the old copy back and delete them
	 * (reopened #4). Pure.
	 */
	public function losses( string $id, ?array $before, ?array $current ): array {
		[ $old, $next ] = self::themes( $id );
		$name           = 'theme_mods_' . $next;
		$then           = self::mods( $before[ $name ] ?? null );
		$now            = self::mods( $current[ $name ] ?? null );
		$out            = array();
		foreach ( $now as $key => $value ) {
			if ( in_array( (string) $key, self::OWN_MODS, true ) || ( 'custom_css_post_id' === $key && -1 === $value ) ) {
				continue; // -1: the placeholder WordPress writes when the theme has no custom CSS yet.
			}
			if ( 'nav_menu_locations' === $key && self::mapped_by_wordpress( $value, $then[ $key ] ?? array(), self::mods( $before[ 'theme_mods_' . $old ] ?? null )['nav_menu_locations'] ?? array() ) ) {
				continue; // Second round of #4: WordPress maps the menus by itself on the request after the switch.
			}
			if ( ! array_key_exists( $key, $then ) || $then[ $key ] !== $value ) {
				$out[] = (string) $key;
			}
		}
		return $out;
	}

	/**
	 * #79 (decision of 3 December: always said): the menus on the new theme that undo takes away
	 * without stopping, because they are what WordPress maps by itself after a switch. A person may
	 * have set them the same way: the AI tells the user which ones go. Pure, but for the mapping.
	 */
	public function undo_note( string $id, ?array $before, ?array $current ): string {
		[ $old, $next ] = self::themes( $id );
		$now            = self::locations( self::mods( $current[ 'theme_mods_' . $next ] ?? null )['nav_menu_locations'] ?? array() );
		$then           = self::mods( $before[ 'theme_mods_' . $next ] ?? null )['nav_menu_locations'] ?? array();
		if ( ! $now || self::locations( $then ) === $now || ! self::mapped_by_wordpress( $now, $then, self::mods( $before[ 'theme_mods_' . $old ] ?? null )['nav_menu_locations'] ?? array() ) ) {
			return '';
		}
		$pairs = array();
		foreach ( $now as $location => $menu ) {
			$pairs[] = 'menu ' . $menu . ' in "' . $location . '"';
		}
		return 'The menu locations of the theme ' . $next . ' go back too: ' . implode( ', ', $pairs ) . '. WordPress set them by itself after the switch, or someone set them the same way: tell the user, they come back with the next switch to that theme.';
	}

	/**
	 * Whether the menu locations of the new theme are what WordPress writes by itself after a
	 * switch (_wp_menus_changed): nothing, what the new theme had, the locations of the theme that
	 * left, or those mapped onto the locations of the new theme. Pure, but for the mapping, which
	 * needs the menus the theme in use registers.
	 */
	public static function mapped_by_wordpress( $now, $then, $old ): bool {
		$now  = self::locations( $now );
		$then = self::locations( $then );
		$old  = self::locations( $old );
		$same = array( array(), $then, $old );
		if ( function_exists( 'wp_map_nav_menu_locations' ) && function_exists( 'get_registered_nav_menus' ) ) {
			$same[] = self::locations( wp_map_nav_menu_locations( $then, $old ) );
		}
		return in_array( $now, $same, true );
	}

	/** Menu locations with a menu, as location => menu id, in a fixed order. */
	private static function locations( $value ): array {
		$out = array();
		foreach ( is_array( $value ) ? $value : array() as $location => $menu ) {
			if ( (int) $menu > 0 ) {
				$out[ (string) $location ] = (int) $menu;
			}
		}
		ksort( $out );
		return $out;
	}

	/** The settings of a theme from a copied option row. */
	private static function mods( $row ): array {
		if ( ! is_array( $row ) || ! is_string( $row['value'] ?? null ) ) {
			return array();
		}
		$value = @unserialize( $row['value'], array( 'allowed_classes' => false ) ); // phpcs:ignore WordPress.PHP.NoSilencedErrors, WordPress.PHP.DiscouragedPHPFunctions
		return is_array( $value ) ? $value : array();
	}

	/** Another theme loads other PHP. */
	public function runs_php( string $id ): bool {
		return true;
	}

	public function label( string $id ): string {
		[ $current, $next ] = self::themes( $id );
		return $current . ' → ' . $next;
	}
}
