<?php
/**
 * Themes: the list of installed themes and the switch to another one (list-themes,
 * activate-theme). The rules and the journal targets are pure; the switch is WordPress's own
 * switch_theme(). The pipeline asks for confirmation, keeps the copy and checks the site.
 */

namespace Synenia\Modules\Site;

use WP_Error;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

final class Themes {

	/**
	 * Why a theme cannot be activated, or null when it can. Pure.
	 *
	 * @param array $state {exists: bool, errors: string[], parent: string, parent_exists: bool,
 *                     requirements: string (why this PHP or WordPress cannot run it, '' when it can)}.
	 */
	public static function refusal( array $state ): ?string {
		if ( empty( $state['exists'] ) ) {
			return 'This theme is not installed. Use synenia/list-themes to see the folder names of the installed themes.';
		}
		$parent = (string) ( $state['parent'] ?? '' );
		if ( '' !== $parent && empty( $state['parent_exists'] ) ) {
			return 'This is a child theme and its parent theme "' . $parent . '" is not installed: install the parent first.';
		}
		if ( false === ( $state['allowed'] ?? true ) ) {
			return 'This theme is not enabled on this network: a super admin enables it in Network Admin › Themes first.';
		}
		$requirements = (string) ( $state['requirements'] ?? '' );
		if ( '' !== $requirements ) {
			return 'This site cannot run this theme: ' . $requirements;
		}
		$errors = array_filter( array_map( 'strval', (array) ( $state['errors'] ?? array() ) ) );
		if ( $errors ) {
			return 'WordPress reports a problem with this theme: ' . implode( ' ', $errors );
		}
		return null;
	}

	/**
	 * The options the switch changes, so the journal keeps a copy of them: the theme in use and the
	 * folders it is read from (more than one with register_theme_directory()), the widgets and the
	 * settings (with the menu locations) of both themes. Pure.
	 *
	 * @return string[]
	 */
	public static function targets( string $current, string $next ): array {
		$out = array( 'template', 'stylesheet', 'template_root', 'stylesheet_root', 'current_theme', 'sidebars_widgets', 'theme_switched', 'theme_mods_' . $current );
		if ( $next !== $current ) {
			$out[] = 'theme_mods_' . $next;
		}
		return $out;
	}

	/**
	 * One row of list-themes. Pure.
	 *
	 * @param array $theme {stylesheet, name, version, template, block_theme, errors}.
	 */
	public static function row( array $theme, string $stylesheet, string $template ): array {
		$slug = (string) $theme['stylesheet'];
		$tpl  = (string) ( $theme['template'] ?? $slug );
		return array(
			'stylesheet'       => $slug,
			'name'             => (string) ( $theme['name'] ?? $slug ),
			'version'          => (string) ( $theme['version'] ?? '' ),
			'active'           => $slug === $stylesheet,
			'parent_of_active' => $slug === $template && $slug !== $stylesheet,
			'block_theme'      => (bool) ( $theme['block_theme'] ?? false ),
			'template'         => $tpl !== $slug ? $tpl : '',
			'errors'           => array_values( array_map( 'strval', (array) ( $theme['errors'] ?? array() ) ) ),
			'enabled'          => (bool) ( $theme['allowed'] ?? true ), // On a network: whether it can be activated here.
		);
	}

	/** A folder name WordPress could give a theme: no dots at the start, at most one folder down. Pure. */
	public static function valid_name( string $stylesheet ): bool {
		// A theme may sit one folder down (collection/theme), as WordPress allows (reopened #4).
		return 1 === preg_match( '#^[A-Za-z0-9_][A-Za-z0-9_.-]*(?:/[A-Za-z0-9_][A-Za-z0-9_.-]*)?$#D', $stylesheet ) && false === strpos( $stylesheet, '..' );
	}

	/** The messages of WP_Theme::errors(), as strings. */
	private static function errors_of( \WP_Theme $theme ): array {
		$errors = $theme->errors();
		return is_wp_error( $errors ) ? array_map( 'strval', $errors->get_error_messages() ) : array();
	}

	/** What refusal() needs, read from WordPress. */
	public static function state( string $stylesheet ): array {
		$theme  = self::valid_name( $stylesheet ) ? wp_get_theme( $stylesheet ) : null;
		$exists = $theme && $theme->exists();
		$parent = $exists && $theme->get_template() !== $stylesheet ? (string) $theme->get_template() : '';
		return array(
			'exists'        => $exists,
			'errors'        => $exists ? self::errors_of( $theme ) : array(),
			'parent'        => $parent,
			'parent_exists' => '' === $parent || wp_get_theme( $parent )->exists(),
			'requirements'  => $exists ? self::requirements( $stylesheet ) : '',
			'allowed'       => ! $exists || ! is_multisite() || $theme->is_allowed(), // Enabled on the network, or for this site.
		);
	}

	/**
	 * Why this PHP or WordPress cannot run the theme ("Requires PHP", "Requires at least"), '' when
	 * it can: switch_theme() would stop the request with wp_die() instead of answering.
	 */
	private static function requirements( string $stylesheet ): string {
		if ( ! function_exists( 'validate_theme_requirements' ) ) {
			return '';
		}
		$result = validate_theme_requirements( $stylesheet );
		return is_wp_error( $result ) ? wp_strip_all_tags( $result->get_error_message() ) : '';
	}

	/** What undo does not cover, in the result of a switch. */
	const UNDO_NOTE = 'Undo puts back the theme in use, the widgets and the settings of both themes; it does not undo what the themes did in their own activation hooks.';

	/** Switches to another installed theme with switch_theme(). */
	public static function activate( array $input ) {
		$next    = (string) ( $input['theme'] ?? '' );
		$current = (string) get_stylesheet();
		$refusal = self::refusal( self::state( $next ) );
		if ( null !== $refusal ) {
			return new WP_Error( 'synenia_theme_refused', $refusal );
		}
		if ( $next === $current ) {
			return array( 'from' => $current, 'to' => $next, 'active' => true, 'changed' => false );
		}
		switch_theme( $next );
		return array(
			'from'    => $current,
			'to'      => $next,
			'active'  => get_stylesheet() === $next,
			'changed' => true,
			'note'    => self::UNDO_NOTE,
		);
	}

	/** Dry-run preview of activate-theme. */
	public static function plan( array $input ): array {
		$next    = (string) ( $input['theme'] ?? '' );
		$current = (string) get_stylesheet();
		$plan    = array(
			'action'       => 'activate-theme',
			'from'         => $current,
			'to'           => $next,
			'would_change' => $next !== $current,
		);
		$refusal = self::refusal( self::state( $next ) );
		if ( null !== $refusal ) {
			$plan['would_change'] = false;
			$plan['would_fail']   = $refusal;
		}
		return $plan;
	}

	/** The installed themes as list-themes gives them. */
	public static function all(): array {
		$stylesheet = get_stylesheet();
		$template   = get_template();
		$out        = array();
		foreach ( wp_get_themes( array( 'errors' => null ) ) as $slug => $theme ) {
			$out[] = self::row(
				array(
					'stylesheet'  => (string) $slug,
					'name'        => (string) $theme->get( 'Name' ),
					'version'     => (string) $theme->get( 'Version' ),
					'template'    => (string) $theme->get_template(),
					'block_theme' => $theme->is_block_theme(),
					'errors'      => self::errors_of( $theme ),
					'allowed'     => ! is_multisite() || $theme->is_allowed(),
				),
				$stylesheet,
				$template
			);
		}
		return $out;
	}
}
