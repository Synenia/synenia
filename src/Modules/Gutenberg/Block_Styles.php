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

	/** Characters of the free CSS of a variation (style.css). */
	const MAX_CSS = 2000;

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
			if ( 'css' === $group ) {
				$why = self::css_refusal( $value );
				if ( null !== $why ) {
					return 'style.css: ' . $why;
				}
				continue;
			}
			if ( ! in_array( $group, self::GROUPS, true ) ) {
				return 'style.' . $group . ' is not a style group. Groups: ' . implode( ', ', self::GROUPS ) . ', css.';
			}
			$why = self::values( $value, 'style.' . $group, 1 );
			if ( null !== $why ) {
				return $why;
			}
		}
		return null;
	}

	/**
	 * Why the free CSS of a variation (style.css of theme.json, "&" is the block) cannot be written,
	 * or null (#41). Only the form WordPress reads (WP_Theme_JSON::process_blocks_custom_css() splits
	 * at every "&"): declarations of the block first, then rules "& selector { declarations }", one
	 * level. Nothing that loads from outside or leaves the block: no url(, image-set(, src(, no
	 * at-rule, no comments or backslash escapes (they would hide a url(), no "<". Pure.
	 *
	 * @param mixed $css The value of style.css.
	 */
	public static function css_refusal( $css ): ?string {
		if ( ! is_string( $css ) || '' === trim( $css ) ) {
			return 'must be a text of CSS, e.g. "overflow: hidden; & img { border-radius: 12px; }".';
		}
		if ( strlen( $css ) > self::MAX_CSS ) {
			return 'at most ' . self::MAX_CSS . ' characters.';
		}
		if ( preg_match( '/[\x00-\x08\x0B\x0C\x0E-\x1F\x7F]/', $css ) ) {
			return 'control characters are not allowed.';
		}
		$forbidden = array(
			'<'            => '/</',
			'comment'      => '/\/\*|\*\//',
			'backslash'    => '/\\\\/',
			'@'            => '/@/',
			'url('         => '/url\s*\(/i',
			'image-set('   => '/image-set\s*\(/i',
			'src('         => '/(?<![a-z0-9_-])src\s*\(/i',
			'expression('  => '/expression\s*\(/i',
			'javascript:'  => '/javascript\s*:/i',
			'vbscript:'    => '/vbscript\s*:/i',
			'behavior'     => '/(?<![a-z0-9_-])behavior\s*:/i',
			'-moz-binding' => '/-moz-binding/i',
		);
		foreach ( $forbidden as $what => $pattern ) {
			if ( preg_match( $pattern, $css ) ) {
				return 'no ' . $what . ' in the CSS of a variation: only declarations of the block and rules "& selector { … }", nothing that loads from outside the site or leaves the block (not: <, comments, backslash escapes, at-rules, url(, image-set(, src(, expression(, javascript:, behavior, -moz-binding).';
			}
		}
		if ( substr_count( $css, '{' ) !== substr_count( $css, '}' ) ) {
			return 'the braces { } are not balanced.';
		}
		$depth = 0;
		foreach ( str_split( $css ) as $char ) {
			$depth += '{' === $char ? 1 : ( '}' === $char ? -1 : 0 );
			if ( $depth < 0 ) {
				return 'the braces { } are not balanced: a } closes nothing.';
			}
			if ( $depth > 1 ) {
				return 'only one level of nested rules ("& img { … }"), WordPress drops the rest.';
			}
		}
		$parts = explode( '&', $css );
		$why   = self::css_declarations( (string) array_shift( $parts ), true );
		if ( null !== $why ) {
			return $why;
		}
		foreach ( $parts as $part ) {
			if ( ! preg_match( '/^([^{}]*)\{([^{}]*)\}\s*$/', $part, $rule ) ) {
				return false === strpos( $part, '}' ) && false === strpos( $part, '{' )
					? 'a & may only start a nested rule ("& img { … }" or "&:hover { … }"): not inside a value or a selector.'
					: 'the declarations of the block go before the nested rules; after "& selector { … }" only another nested rule.';
			}
			if ( false !== strpos( $rule[1], ',' ) || false !== strpos( $rule[1], ';' ) ) {
				return 'a nested rule has one selector starting with & (no , between selectors: write a rule for each).';
			}
			$why = self::css_declarations( $rule[2], false );
			if ( null !== $why ) {
				return $why;
			}
		}
		return null;
	}

	/** Declarations "property: value;" only; at the root, a rule that does not start with & leaves the block. Pure. */
	private static function css_declarations( string $css, bool $root ): ?string {
		if ( $root && ( false !== strpos( $css, '{' ) || false !== strpos( $css, '}' ) ) ) {
			return 'a nested rule must start with &, e.g. "& img { … }": CSS for other parts of the page is not allowed in a variation.';
		}
		foreach ( explode( ';', $css ) as $declaration ) {
			$declaration = trim( $declaration );
			if ( '' !== $declaration && ! preg_match( '/^-{0,2}[a-zA-Z][a-zA-Z0-9-]*\s*:\s*\S/', $declaration ) ) {
				return '"' . $declaration . '" is not a declaration "property: value".';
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
	 * Where a variation may be written, or why not (reopened #3). In a child theme; in the theme
	 * itself only when it gets no updates from outside (#131: a theme made for the site, updates
	 * "none"), since a replaced theme loses its files. On a network the theme folder is shared by
	 * every site, so only a super admin writes there. Pure.
	 *
	 * @param bool   $network_site The site is part of a network and the user is not a super admin.
	 * @param string $updates      Context::theme_updates() of the active theme: external, none, unknown.
	 */
	public static function theme_refusal( bool $block_theme, bool $child, bool $network_site, string $updates = 'unknown' ): ?string {
		if ( ! $block_theme ) {
			return 'Block style variations need a block theme; the active theme is a classic theme.';
		}
		if ( $network_site ) {
			return 'On a network the folder of the theme is shared by every site: only a super admin writes a variation there.';
		}
		if ( ! $child && 'none' !== $updates ) {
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
	/** @return array{0: bool, 1: bool, 2: bool, 3: string} Block theme, child theme, a site of a network without super admin, updates of the theme. */
	public static function theme_state(): array {
		return array( wp_is_block_theme(), is_child_theme(), is_multisite() && ! is_super_admin(), \Synenia\Modules\Core\Context::theme_updates_of( wp_get_theme() ) );
	}
}
