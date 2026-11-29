<?php
/**
 * Block style variations ("Card" for the group): a file in styles/ of the active theme, the
 * theme.json partial that WordPress registers by itself (blockTypes, WordPress 6.6+). The page only
 * names the variation (className "is-style-card"); its look stays in the theme, so it does not
 * depend on Synenia, and the owner changes it in Appearance › Editor › Styles (the user layer of the
 * global styles wins over the file). Also the partial update of the global styles. Pure but the
 * reads of WordPress at the bottom.
 */

namespace Synenia\Modules\Gutenberg;

use Synenia\Modules\Gutenberg\Blocks\Spec;
use Synenia\Modules\Gutenberg\Blocks\Supports;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

final class Block_Styles {

	/** Groups of a style the files take (theme.json "styles"). */
	const GROUPS = array( 'color', 'spacing', 'typography', 'border', 'shadow', 'dimensions', 'elements', 'filter' );

	const MAX_DEPTH = 6;

	/** Where the variation lives in a theme folder. */
	public static function path( string $theme_dir, string $name ): string {
		return rtrim( $theme_dir, '/' ) . '/styles/block-' . $name . '.json';
	}

	/** The theme.json partial of a variation. */
	public static function json( string $name, string $label, array $blocks, array $style ): string {
		$data = array(
			'$schema'    => 'https://schemas.wp.org/trunk/theme.json',
			'version'    => 3,
			'title'      => $label,
			'slug'       => $name,
			'blockTypes' => array_values( $blocks ),
			'styles'     => $style,
		);
		return (string) json_encode( $data, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE ) . "\n";
	}

	/** Why a variation cannot be written, or null. */
	public static function refusal( string $name, array $blocks, array $style ): ?string {
		if ( ! preg_match( '/^[a-z][a-z0-9-]{1,40}$/', $name ) ) {
			return 'name must be lowercase letters, digits and -, starting with a letter (it becomes the class is-style-<name>).';
		}
		if ( ! $blocks ) {
			return 'blocks must name at least one block, e.g. ["core/group"].';
		}
		foreach ( $blocks as $block ) {
			if ( ! isset( Spec::BLOCKS[ (string) $block ] ) || 'core/html' === $block ) {
				return (string) $block . ' cannot have a variation written by Synenia. Blocks: ' . implode( ', ', array_diff( array_keys( Spec::BLOCKS ), array( 'core/html' ) ) ) . '.';
			}
		}
		foreach ( $style as $group => $value ) {
			if ( ! in_array( $group, self::GROUPS, true ) ) {
				return 'style.' . $group . ' is not a style group. Groups: ' . implode( ', ', self::GROUPS ) . '.';
			}
			$why = self::values( $value, 'style.' . $group, 1 );
			if ( null !== $why ) {
				return $why;
			}
		}
		return null;
	}

	/** Every leaf a plain CSS value, as in the block attributes. */
	private static function values( $value, string $where, int $depth ): ?string {
		if ( $depth > self::MAX_DEPTH ) {
			return $where . ' is nested too deep.';
		}
		if ( ! is_array( $value ) ) {
			return Supports::value( $value, $where );
		}
		foreach ( $value as $key => $one ) {
			if ( ! preg_match( '/^[a-zA-Z0-9:\/_-]+$/', (string) $key ) ) {
				return $where . ': "' . $key . '" is not a key of theme.json.';
			}
			$why = self::values( $one, $where . '.' . $key, $depth + 1 );
			if ( null !== $why ) {
				return $why;
			}
		}
		return null;
	}

	/**
	 * Where a variation may be written, or why not (reopened #3). Only in a child theme: whether
	 * WordPress, or the updater of a commercial theme, will replace the parent cannot be known for
	 * sure, and a replaced theme loses its files. On a network the theme folder is shared by every
	 * site, so only a super admin writes there. Pure.
	 *
	 * @param bool $network_site The site is part of a network and the user is not a super admin.
	 */
	public static function theme_refusal( bool $block_theme, bool $child, bool $network_site ): ?string {
		if ( ! $block_theme ) {
			return 'Block style variations need a block theme; the active theme is a classic theme.';
		}
		if ( $network_site ) {
			return 'On a network the folder of the theme is shared by every site: only a super admin writes a variation there.';
		}
		if ( ! $child ) {
			return 'The variation is a file of the theme, and the next update of the theme (by WordPress or by its own updater) would delete it. Create a child theme first (then activate it with synenia/activate-theme), and the variations go there.';
		}
		return null;
	}

	/**
	 * Whether a file of styles/ is a variation Synenia wrote: written again from its own fields, it
	 * is the same text (a file of the theme, written by hand, is not). Pure.
	 */
	public static function written_by_synenia( string $content, string $name ): bool {
		$data = json_decode( $content, true );
		if ( ! is_array( $data ) || ( $data['slug'] ?? null ) !== $name ) {
			return false;
		}
		return self::json( $name, (string) ( $data['title'] ?? '' ), (array) ( $data['blockTypes'] ?? array() ), (array) ( $data['styles'] ?? array() ) ) === $content;
	}

	/**
	 * The user layer with a part merged in: objects are merged key by key, lists and values replaced,
	 * null removes the key. Pure.
	 */
	public static function merge( array $now, array $part ): array {
		foreach ( $part as $key => $value ) {
			if ( null === $value ) {
				unset( $now[ $key ] );
			} elseif ( array() === $value && ( ! array_key_exists( $key, $now ) || self::is_object( $now[ $key ] ) ) ) {
				continue; // {} decodes like []: an empty object changes nothing (null removes); [] still empties a list.
			} elseif ( is_array( $value ) && $value && array_values( $value ) !== $value && is_array( $now[ $key ] ?? null ) ) {
				$now[ $key ] = self::merge( $now[ $key ], $value );
			} else {
				$now[ $key ] = $value;
			}
		}
		return $now;
	}

	/** An object of theme.json once decoded: an array with keys, not a list. Pure. */
	private static function is_object( $value ): bool {
		return is_array( $value ) && $value && array_values( $value ) !== $value;
	}

	/** The variations registered for the blocks Synenia writes, block => names (from the theme, plugins or core). */
	public static function registered(): array {
		$registry = \WP_Block_Styles_Registry::get_instance();
		$out      = array();
		foreach ( array_keys( Spec::BLOCKS ) as $block ) {
			$names = array_keys( $registry->get_registered_styles_for_block( $block ) );
			if ( $names ) {
				$out[ $block ] = $names;
			}
		}
		return $out;
	}

	/** The state theme_refusal() reads, from WordPress. */
	/** @return array{0: bool, 1: bool, 2: bool} Block theme, child theme, a site of a network without super admin. */
	public static function theme_state(): array {
		return array( wp_is_block_theme(), is_child_theme(), is_multisite() && ! is_super_admin() );
	}
}
