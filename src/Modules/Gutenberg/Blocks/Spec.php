<?php
/**
 * What the AI may send in "blocks" in this version: which blocks, which attributes, which children.
 * An attribute Synenia cannot write yet is refused, never dropped: a block that loses something in
 * silence is worse than a clear "not yet". Types and allowed values come from the registration of
 * the block in WordPress; the rest is narrowed here to what the templates write. Pure.
 */

namespace Synenia\Modules\Gutenberg\Blocks;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

final class Spec {

	/** Block => attributes Synenia writes. */
	const BLOCKS = array(
		'core/group'     => array( 'tagName', 'layout', 'align', 'ariaLabel', 'className', 'anchor' ),
		'core/columns'   => array( 'verticalAlignment', 'isStackedOnMobile', 'align', 'className', 'anchor' ),
		'core/column'    => array( 'width', 'verticalAlignment', 'className', 'anchor' ),
		'core/paragraph' => array( 'content', 'align', 'dropCap', 'className', 'anchor' ),
		'core/heading'   => array( 'content', 'level', 'align', 'className', 'anchor' ),
		'core/buttons'   => array( 'layout', 'align', 'className', 'anchor' ),
		'core/button'    => array( 'text', 'url', 'linkTarget', 'rel', 'title', 'className', 'anchor' ),
		'core/html'      => array( 'content' ),
		'core/list'      => array( 'ordered', 'type', 'start', 'reversed', 'className', 'anchor' ),
		'core/list-item' => array( 'content', 'className', 'anchor' ),
		'core/image'     => array( 'url', 'alt', 'caption', 'title', 'href', 'rel', 'linkClass', 'linkTarget', 'linkDestination', 'id', 'width', 'height', 'aspectRatio', 'scale', 'sizeSlug', 'align', 'className', 'anchor' ),
		'core/separator' => array( 'align', 'className', 'anchor' ),
		'core/spacer'    => array( 'height', 'className', 'anchor' ),
		'core/details'   => array( 'summary', 'showContent', 'className', 'anchor' ),
		'core/shortcode' => array( 'text' ),
		// #24: navigation (a menu by ref, or links and submenus), icon of the library, cover.
		'core/navigation'         => array( 'ref', 'textColor', 'backgroundColor', 'overlayMenu', 'overlayBackgroundColor', 'overlayTextColor', 'showSubmenuIcon', 'submenuVisibility', 'layout', 'align', 'ariaLabel', 'className', 'anchor' ),
		'core/navigation-link'    => array( 'label', 'type', 'description', 'rel', 'id', 'opensInNewTab', 'url', 'title', 'kind', 'className', 'anchor' ),
		'core/navigation-submenu' => array( 'label', 'type', 'description', 'rel', 'id', 'opensInNewTab', 'url', 'title', 'kind', 'className', 'anchor' ),
		'core/icon'               => array( 'icon', 'flipHorizontal', 'flipVertical', 'rotation', 'align', 'ariaLabel', 'className', 'anchor' ),
		'core/cover'              => array( 'url', 'id', 'alt', 'dimRatio', 'overlayColor', 'customOverlayColor', 'isUserOverlayColor', 'focalPoint', 'minHeight', 'minHeightUnit', 'gradient', 'contentPosition', 'isDark', 'tagName', 'sizeSlug', 'align', 'className', 'anchor' ),
	);

	/** A block that lives only inside others. */
	const PARENTS = array(
		'core/column'             => array( 'core/columns' ),
		'core/button'             => array( 'core/buttons' ),
		'core/list-item'          => array( 'core/list' ),
		'core/navigation-link'    => array( 'core/navigation', 'core/navigation-submenu' ),
		'core/navigation-submenu' => array( 'core/navigation', 'core/navigation-submenu' ),
	);

	/** Blocks with children, and the only children some of them take. */
	const WITH_CHILDREN = array( 'core/group', 'core/columns', 'core/column', 'core/buttons', 'core/list', 'core/list-item', 'core/details', 'core/navigation', 'core/navigation-submenu', 'core/cover' );
	const ONLY_CHILD    = array(
		'core/columns'            => array( 'core/column' ),
		'core/buttons'            => array( 'core/button' ),
		'core/list'               => array( 'core/list-item' ),
		'core/list-item'          => array( 'core/list' ),
		'core/navigation'         => array( 'core/navigation-link', 'core/navigation-submenu' ),
		'core/navigation-submenu' => array( 'core/navigation-link', 'core/navigation-submenu' ),
	);

	/** Blocks with no "visibility" support: hiding them per device does nothing on the site. */
	const NO_VISIBILITY = array( 'core/html', 'core/shortcode' );

	/** Devices of metadata.blockVisibility.viewport (WordPress 7.1: phone up to 480px, tablet up to 782px). */
	const VIEWPORTS = array( 'mobile', 'tablet', 'desktop' );

	/** Attributes that hold the slug of a theme preset, on blocks where they are their own attributes (not supports). */
	const SLUGS = array( 'textColor', 'backgroundColor', 'overlayBackgroundColor', 'overlayTextColor', 'overlayColor', 'gradient', 'sizeSlug' );

	/** Blocks whose layout is only flex. */
	const FLEX_ONLY = array( 'core/buttons', 'core/navigation' );

	/** The positions of the content of a cover (WordPress 7.1). */
	const COVER_POSITIONS = array(
		'top left'      => 'is-position-top-left',
		'top center'    => 'is-position-top-center',
		'top right'     => 'is-position-top-right',
		'center left'   => 'is-position-center-left',
		'center center' => 'is-position-center-center',
		'center'        => 'is-position-center-center',
		'center right'  => 'is-position-center-right',
		'bottom left'   => 'is-position-bottom-left',
		'bottom center' => 'is-position-bottom-center',
		'bottom right'  => 'is-position-bottom-right',
	);

	/** Tags allowed in rich text (paragraph and heading content, button text). */
	const INLINE_TAGS = array( 'a', 'strong', 'em', 'b', 'i', 'br', 'code', 'span', 'mark', 's', 'sub', 'sup' );

	/** Rich-text attributes. */
	const RICH = array( 'content', 'text', 'caption', 'summary', 'label' );

	/** Attributes that hold a link. */
	const URLS = array( 'url', 'href' );

	/** Alignments of the blocks that take more than wide and full. */
	const ALIGNS = array(
		'core/image'     => array( 'left', 'center', 'right', 'wide', 'full' ),
		'core/cover'     => array( 'left', 'center', 'right', 'wide', 'full' ),
		'core/separator' => array( 'center', 'wide', 'full' ),
		'core/icon'      => array( 'left', 'center', 'right' ),
	);

	const MAX_DEPTH = 20;

	/** Most blocks in one call. */
	const MAX_NODES = 1000;

	/** Values narrower than the registration: what the templates of this version write. */
	const VALUES = array(
		'align'             => array( 'wide', 'full' ),
		'tagName'           => array( 'div', 'section', 'header', 'footer', 'main', 'aside', 'article' ),
		'verticalAlignment' => array( 'top', 'center', 'bottom' ),
		'overlayMenu'       => array( 'never', 'mobile', 'always' ),
		'kind'              => array( 'custom', 'post-type', 'taxonomy' ),
		'rotation'          => array( 0, 90, 180, 270 ),
		'minHeightUnit'     => array( 'px', 'em', 'rem', 'vh', 'vw', '%' ),
	);

	/**
	 * Attributes the templates write as CSS (flex-basis, width, height, aspect-ratio,
	 * object-fit, list-style-type): only a plain value of their kind (reopened #2: no ";…").
	 */
	const CSS_ATTRS = array(
		'core/column' => array( 'width' => 'length' ),
		'core/image'  => array(
			'width'       => 'length',
			'height'      => 'length',
			'aspectRatio' => 'ratio',
			'scale'       => 'fit',
		),
		'core/list'   => array( 'type' => 'keyword' ),
	);

	/** The patterns of CSS_ATTRS. */
	const CSS_KINDS = array(
		// PR #11: a number without unit ("50") is no CSS length: the browser drops flex-basis:50.
		'length'  => '/^(?:auto|0|\d+(?:\.\d+)?(?:px|%|em|rem|vw|vh|ch))$/',
		'ratio'   => '/^(?:auto|\d+(?:\.\d+)?(?:\s*\/\s*\d+(?:\.\d+)?)?)$/',
		'fit'     => '/^(?:cover|contain|fill|none|scale-down)$/',
		'keyword' => '/^[a-z][a-z-]{0,40}$/',
	);

	/** Attributes the inline tags of rich text may have (no style, no on…). */
	const INLINE_ATTRS = array(
		'a'    => array( 'href', 'target', 'rel', 'title', 'class', 'id', 'lang', 'hreflang' ),
		'mark' => array( 'class', 'id', 'lang', 'title', 'style' ),
		'*'    => array( 'class', 'id', 'lang', 'title' ),
	);

	/** Layout: types and the keys each takes (scalar values). */
	const LAYOUTS = array(
		'default'     => array(),
		'constrained' => array( 'contentSize', 'wideSize', 'justifyContent' ),
		'flex'        => array( 'orientation', 'justifyContent', 'flexWrap', 'verticalAlignment' ),
		'grid'        => array( 'columnCount', 'minimumColumnWidth' ),
	);

	/** PR #11: the values of the layout the editor writes; sizes are CSS values, columnCount a number. */
	const LAYOUT_VALUES = array(
		'constrained' => array( 'justifyContent' => array( 'left', 'center', 'right' ) ),
		'flex'        => array(
			'orientation'       => array( 'horizontal', 'vertical' ),
			'justifyContent'    => array( 'left', 'center', 'right', 'space-between', 'stretch' ),
			'flexWrap'          => array( 'wrap', 'nowrap' ),
			'verticalAlignment' => array( 'top', 'center', 'bottom', 'stretch', 'space-between' ),
		),
	);
	const LAYOUT_SIZES = array( 'contentSize', 'wideSize', 'minimumColumnWidth' );

	/**
	 * @param array[] $nodes      Nodes {name, attrs, inner}.
	 * @param array   $registered Block name => attributes, as WordPress registers them.
	 */
	/**
	 * @param string|null $parent The block the nodes go inside (blocks_at), null at the top.
	 */
	public static function check( array $nodes, array $registered, ?string $parent = null ): ?\WP_Error {
		if ( ! $nodes ) {
			return self::error( 'blocks', 'the list is empty. Send at least one block, or use content.' );
		}
		if ( self::count( $nodes, 0 ) > self::MAX_NODES ) {
			return self::error( 'blocks', 'too many blocks (at most ' . self::MAX_NODES . ' in one call).' );
		}
		return self::nodes( $nodes, $registered, 'blocks', '' === $parent ? null : $parent, 1 );
	}

	/** Blocks in the tree, stopping as soon as the limit is passed (or the tree is too deep). */
	private static function count( array $nodes, int $depth ): int {
		$total = 0;
		foreach ( $nodes as $node ) {
			++$total;
			$inner = is_array( $node ) && is_array( $node['inner'] ?? null ) ? $node['inner'] : array();
			if ( $inner && $depth < self::MAX_DEPTH ) {
				$total += self::count( $inner, $depth + 1 );
			}
			if ( $total > self::MAX_NODES ) {
				break;
			}
		}
		return $total;
	}

	private static function nodes( array $nodes, array $registered, string $path, ?string $parent, int $depth ): ?\WP_Error {
		if ( $depth > self::MAX_DEPTH ) {
			return self::error( $path, 'blocks are nested too deep (at most ' . self::MAX_DEPTH . ' levels).' );
		}
		if ( array_values( $nodes ) !== $nodes ) {
			return self::error( $path, 'must be a list of blocks.' );
		}
		foreach ( $nodes as $i => $node ) {
			$error = self::node( $node, $registered, $path . '[' . $i . ']', $parent, $depth );
			if ( $error ) {
				return $error;
			}
		}
		return null;
	}

	private static function node( $node, array $registered, string $path, ?string $parent, int $depth ): ?\WP_Error {
		$name = is_array( $node ) && is_string( $node['name'] ?? null ) ? $node['name'] : '';
		if ( ! isset( self::BLOCKS[ $name ] ) ) {
			return self::error( $path, ( '' === $name ? 'a block needs a name.' : $name . ' is not supported yet.' ) . ' Supported: ' . implode( ', ', array_keys( self::BLOCKS ) ) . '. For any other block use content.' );
		}
		if ( isset( self::PARENTS[ $name ] ) && ! in_array( $parent, self::PARENTS[ $name ], true ) ) {
			return self::error( $path, $name . ' goes only inside ' . implode( ' or ', self::PARENTS[ $name ] ) . '.' );
		}
		if ( isset( self::ONLY_CHILD[ (string) $parent ] ) && ! in_array( $name, self::ONLY_CHILD[ (string) $parent ], true ) ) {
			return self::error( $path, $parent . ' takes only ' . implode( ' and ', self::ONLY_CHILD[ (string) $parent ] ) . ' blocks.' );
		}
		$attrs = $node['attrs'] ?? array();
		if ( ! is_array( $attrs ) ) {
			return self::error( $path . '.attrs', 'must be an object.' );
		}
		$definition = (array) ( $registered[ $name ] ?? array() );
		foreach ( $attrs as $key => $value ) {
			$error = self::attribute( $name, (string) $key, $value, $definition, $path . '.attrs.' . $key );
			if ( $error ) {
				return $error;
			}
		}
		$inner = $node['inner'] ?? array();
		if ( ! is_array( $inner ) ) {
			return self::error( $path . '.inner', 'must be a list of blocks.' );
		}
		if ( $inner && ! in_array( $name, self::WITH_CHILDREN, true ) ) {
			return self::error( $path . '.inner', $name . ' takes no inner blocks.' );
		}
		if ( $inner && 'core/navigation' === $name && isset( $attrs['ref'] ) ) {
			return self::error( $path . '.inner', 'core/navigation takes a menu (ref) or its links (inner), not both.' );
		}
		return $inner ? self::nodes( $inner, $registered, $path . '.inner', $name, $depth + 1 ) : null;
	}

	/** Attributes Synenia writes for a block: its own and the design ones it supports. */
	public static function attributes( string $name ): array {
		$metadata = isset( self::BLOCKS[ $name ] ) && ! in_array( $name, self::NO_VISIBILITY, true ) ? array( 'metadata' ) : array();
		return array_merge( self::BLOCKS[ $name ] ?? array(), Supports::attributes( $name ), $metadata );
	}

	private static function attribute( string $name, string $key, $value, array $definition, string $path ): ?\WP_Error {
		// #41: the alignment of the text is style.typography.textAlign; say it where the AI looks for it.
		if ( in_array( $name, Supports::TEXT_ALIGN, true ) && ( 'textAlign' === $key || ( 'align' === $key && in_array( $value, Supports::TEXT_ALIGN_VALUES, true ) ) ) ) {
			return self::error( $path, $key . ' ' . ( 'align' === $key ? 'takes wide or full (the width of the block)' : 'is not written by Synenia' ) . '. To align the text use style: {"typography": {"textAlign": "' . ( is_string( $value ) && in_array( $value, Supports::TEXT_ALIGN_VALUES, true ) ? $value : 'center' ) . '"}}.' );
		}
		if ( 'metadata' === $key && in_array( $name, self::NO_VISIBILITY, true ) ) {
			return self::error( $path, $name . ' has no visibility per device in WordPress: put it in a group and hide the group.' );
		}
		$supported = self::attributes( $name );
		if ( ! in_array( $key, $supported, true ) || ! isset( $definition[ $key ] ) ) {
			$why = isset( $definition[ $key ] ) ? 'is not supported yet by Synenia' : 'is not an attribute of ' . $name;
			return self::error( $path, $key . ' ' . $why . '. Supported for ' . $name . ': ' . implode( ', ', $supported ) . '.' );
		}
		if ( in_array( $key, Supports::attributes( $name ), true ) ) {
			$why = Supports::check( $name, $key, $value, $path );
			return null === $why ? null : self::error( $path, $why );
		}
		if ( in_array( $key, self::URLS, true ) && is_string( $value ) && preg_match( '#^\s*([a-z][a-z0-9+.-]*):#i', $value, $scheme ) && ! in_array( strtolower( $scheme[1] ), array( 'http', 'https', 'mailto', 'tel' ), true ) ) {
			return self::error( $path, $key . ' takes http, https, mailto, tel or a relative link.' );
		}
		$kind = self::CSS_ATTRS[ $name ][ $key ] ?? null;
		if ( null !== $kind && is_string( $value ) && ( trim( $value ) !== $value || ! preg_match( self::CSS_KINDS[ $kind ], $value ) ) ) {
			$examples = array(
				'length'  => '"50%", "320px" or "auto"',
				'ratio'   => '"16/9" or "1"',
				'fit'     => 'cover, contain, fill, none or scale-down',
				'keyword' => 'a list style such as "upper-roman"',
			);
			$spaces = trim( $value ) !== $value ? ' Remove the spaces or line breaks around the value.' : '';
			return self::error( $path, $key . ' takes ' . $examples[ $kind ] . ', nothing else.' . $spaces );
		}
		if ( 'align' === $key && isset( self::ALIGNS[ $name ] ) && ! in_array( $value, self::ALIGNS[ $name ], true ) ) {
			return self::error( $path, 'align of ' . $name . ' must be one of: ' . implode( ', ', self::ALIGNS[ $name ] ) . '.' );
		}
		if ( 'metadata' === $key ) {
			return self::metadata( $value, $path );
		}
		$def = (array) $definition[ $key ];
		if ( ! self::has_type( $value, $def['type'] ?? null ) ) {
			return self::error( $path, $key . ' must be of type ' . implode( ' or ', (array) ( $def['type'] ?? 'any' ) ) . '.' );
		}
		$allowed = 'align' === $key && isset( self::ALIGNS[ $name ] ) ? null : ( self::VALUES[ $key ] ?? ( $def['enum'] ?? null ) );
		if ( is_array( $allowed ) && ! in_array( $value, $allowed, true ) ) {
			return self::error( $path, $key . ' must be one of: ' . implode( ', ', array_map( 'strval', $allowed ) ) . '.' );
		}
		if ( 'level' === $key && ( $value < 1 || $value > 6 ) ) {
			return self::error( $path, 'level must be from 1 to 6.' );
		}
		if ( 'className' === $key && ! preg_match( '/^[A-Za-z0-9_ -]*$/', (string) $value ) ) {
			return self::error( $path, 'className takes only letters, digits, -, _ and spaces.' );
		}
		if ( 'className' === $key && '' === trim( (string) $value ) ) { // PR #11: the editor would keep an empty className in the comment.
			return self::error( $path, 'className is empty: leave it out.' );
		}
		if ( in_array( $key, self::SLUGS, true ) && ! preg_match( '/^[a-z0-9][a-z0-9-]*$/', (string) $value ) ) {
			return self::error( $path, $key . ' must be the slug of a theme preset (lowercase letters, digits and -).' );
		}
		if ( 'core/navigation-link' === $name || 'core/navigation-submenu' === $name ) {
			if ( 'type' === $key && ! preg_match( '/^[a-z][a-z0-9_-]{0,40}$/', (string) $value ) ) {
				return self::error( $path, 'type takes the kind of the linked item, e.g. page, post, category or custom.' );
			}
		}
		if ( 'core/icon' === $name && 'icon' === $key ) {
			return self::icon( (string) $value, $path );
		}
		if ( 'core/cover' === $name ) {
			$why = self::cover( $key, $value );
			if ( null !== $why ) {
				return self::error( $path, $why );
			}
		}
		if ( 'anchor' === $key && ! preg_match( '/^[A-Za-z][A-Za-z0-9_:.-]*$/', (string) $value ) ) {
			return self::error( $path, 'anchor must start with a letter and hold only letters, digits, -, _, : and .' );
		}
		if ( 'layout' === $key ) {
			return self::layout( $name, (array) $value, $path );
		}
		if ( 'ref' === $key && ( ! is_int( $value ) || $value < 1 || ( function_exists( 'get_post_type' ) && 'wp_navigation' !== get_post_type( $value ) ) ) ) {
			return self::error( $path, 'ref takes the id of an existing navigation menu (wp_navigation), e.g. 56: synenia/list-content with post_type wp_navigation lists them.' );
		}
		if ( 'core/shortcode' === $name ) {
			// #41: the text of a shortcode block is one or more shortcodes, never HTML.
			return is_string( $value ) && preg_match( '/^\s*(\[[^\[\]<>]+\]\s*)+$/', $value ) ? null : self::error( $path, 'the shortcode block takes only shortcodes, e.g. [contact-form-7 id="5"], without HTML.' );
		}
		if ( 'core/spacer' === $name && 'height' === $key ) {
			$why = Supports::value( $value, $path );
			return null === $why && is_string( $value ) && preg_match( '/^\d+(\.\d+)?(px|rem|em|vh)$/', $value ) ? null : self::error( $path, 'height of a spacer takes a size such as "40px" or "2rem".' );
		}
		if ( in_array( $key, self::RICH, true ) && 'core/html' !== $name ) {
			return self::rich( (string) $value, $path );
		}
		if ( 'core/html' === $name && preg_match( '#<!--\s*/?wp:#', (string) $value ) ) {
			return self::error( $path, 'the HTML block cannot hold block comments (<!-- wp: … -->): send those blocks as blocks.' );
		}
		return null;
	}

	private static function layout( string $name, array $layout, string $path ): ?\WP_Error {
		$flex = in_array( $name, self::FLEX_ONLY, true );
		$type = $layout['type'] ?? ( $flex ? 'flex' : '' );
		// PR #11: a type that is not text (a list, a number) is refused, without a PHP warning.
		if ( ! is_string( $type ) || ! isset( self::LAYOUTS[ $type ] ) || ( $flex && 'flex' !== $type ) ) {
			return self::error( $path, 'layout type must be one of: ' . ( $flex ? 'flex' : implode( ', ', array_keys( self::LAYOUTS ) ) ) . '.' );
		}
		foreach ( $layout as $key => $value ) {
			if ( 'type' === $key ) {
				continue;
			}
			if ( ! in_array( $key, self::LAYOUTS[ $type ], true ) || ! ( is_scalar( $value ) || null === $value ) ) {
				return self::error( $path . '.' . $key, 'layout ' . $type . ' takes: ' . ( implode( ', ', self::LAYOUTS[ $type ] ) ?: 'nothing but type' ) . ', with plain values.' );
			}
			if ( null === $value ) { // The editor writes minimumColumnWidth: null for a grid with a column count.
				continue;
			}
			$allowed = self::LAYOUT_VALUES[ $type ][ $key ] ?? null;
			if ( null !== $allowed && ! in_array( $value, $allowed, true ) ) {
				return self::error( $path . '.' . $key, $key . ' of a ' . $type . ' layout must be one of: ' . implode( ', ', $allowed ) . '.' );
			}
			if ( 'columnCount' === $key && ( ! is_int( $value ) || $value < 1 || $value > 16 ) ) {
				return self::error( $path . '.' . $key, 'columnCount must be a whole number from 1 to 16.' );
			}
			if ( in_array( $key, self::LAYOUT_SIZES, true ) ) {
				$why = Supports::value( $value, $key );
				if ( null !== $why ) {
					return self::error( $path . '.' . $key, $why );
				}
			}
		}
		return null;
	}

	/**
	 * metadata: only blockVisibility (#24), as the editor of WordPress 7.1 writes it: false (hidden
	 * everywhere) or {"viewport": {"mobile": false, "tablet": false, "desktop": false}}.
	 */
	private static function metadata( $value, string $path ): ?\WP_Error {
		$example = ' E.g. {"blockVisibility": {"viewport": {"mobile": false}}} hides the block on phones (up to 480px), or {"blockVisibility": false} everywhere.';
		if ( ! is_array( $value ) || array( 'blockVisibility' ) !== array_keys( $value ) ) {
			return self::error( $path, 'metadata takes only blockVisibility.' . $example );
		}
		$visibility = $value['blockVisibility'];
		if ( false === $visibility ) {
			return null;
		}
		$viewport = is_array( $visibility ) && array( 'viewport' ) === array_keys( $visibility ) ? $visibility['viewport'] : null;
		if ( ! is_array( $viewport ) || ! $viewport || array_diff( array_map( 'strval', array_keys( $viewport ) ), self::VIEWPORTS ) || array_filter( $viewport, static fn( $v ): bool => ! is_bool( $v ) ) ) {
			return self::error( $path . '.blockVisibility', 'takes false, or viewport with mobile, tablet, desktop set to true or false.' . $example );
		}
		return null;
	}

	/** The name of an icon of the icon library of WordPress (7.1: core/icon), registered on this site when WordPress is there. */
	private static function icon( string $value, string $path ): ?\WP_Error {
		if ( ! preg_match( '#^[a-z0-9-]+/[a-z0-9-]+$#', $value ) ) {
			return self::error( $path, 'icon takes the name of an icon of the library, e.g. "core/arrow-right". For a drawing of your own use an image (SVG from the media library) or an HTML block with a clean SVG.' );
		}
		if ( class_exists( '\WP_Icons_Registry' ) && ! \WP_Icons_Registry::get_instance()->is_registered( $value ) ) {
			return self::error( $path, 'there is no icon "' . $value . '" on this site. The editor lists the icons of the library (core/…).' );
		}
		return null;
	}

	/** Why a value of a cover cannot be written, or null (#24: only an image or a colour behind the content). */
	private static function cover( string $key, $value ): ?string {
		switch ( $key ) {
			case 'dimRatio':
				return is_int( $value ) && $value >= 0 && $value <= 100 ? null : 'dimRatio takes a whole number from 0 to 100 (the opacity of the overlay).';
			case 'contentPosition':
				return is_string( $value ) && isset( self::COVER_POSITIONS[ $value ] ) ? null : 'contentPosition must be one of: ' . implode( ', ', array_keys( self::COVER_POSITIONS ) ) . '.';
			case 'focalPoint':
				$ok = is_array( $value ) && array( 'x', 'y' ) === array_keys( $value ) && ( is_int( $value['x'] ) || is_float( $value['x'] ) ) && ( is_int( $value['y'] ) || is_float( $value['y'] ) ) && $value['x'] >= 0 && $value['x'] <= 1 && $value['y'] >= 0 && $value['y'] <= 1;
				return $ok ? null : 'focalPoint takes {"x": 0.5, "y": 0.5}, numbers from 0 to 1.';
			case 'minHeight':
				return ( is_int( $value ) || is_float( $value ) ) && $value > 0 ? null : 'minHeight takes a positive number, with its unit in minHeightUnit.';
			case 'customOverlayColor':
				return Supports::value( $value, 'customOverlayColor' );
			case 'sizeSlug':
			case 'alt':
				return is_string( $value ) ? null : $key . ' must be text.';
		}
		return null;
	}

	private static function rich( string $html, string $path ): ?\WP_Error {
		if ( false !== strpos( $html, '<!--' ) ) {
			return self::error( $path, 'text cannot hold HTML comments (<!--).' );
		}
		preg_match_all( '#<\s*/?\s*([a-zA-Z][a-zA-Z0-9-]*)#', $html, $tags );
		foreach ( array_unique( array_map( 'strtolower', $tags[1] ) ) as $tag ) {
			if ( ! in_array( $tag, self::INLINE_TAGS, true ) ) {
				return self::error( $path, 'the tag <' . $tag . '> is not allowed in text. Allowed: ' . implode( ', ', self::INLINE_TAGS ) . '.' );
			}
		}
		// The attributes of each opening tag (reopened #2): no style, no on…, only what the tag needs.
		// Read as the browser reads them (second round): a ">" inside quotes does not end the tag, and
		// "/" separates attributes like a space. With WordPress, its HTML API reads them too.
		foreach ( array_merge( self::opening_tags( $html ), self::opening_tags_by_api( $html ) ) as $one ) {
			if ( ! empty( $one['unclosed'] ) ) { // #79: the browser would read the rest of the text as the value.
				return self::error( $path, 'an attribute of <' . $one['tag'] . '> opens a quote that does not close: close it or remove the attribute.' );
			}
			$tag     = $one['tag'];
			$allowed = self::INLINE_ATTRS[ $tag ] ?? self::INLINE_ATTRS['*'];
			foreach ( $one['attrs'] as $attr => $value ) {
				if ( ! in_array( $attr, $allowed, true ) ) {
					return self::error( $path, 'the attribute ' . $attr . ' is not allowed on <' . $tag . '> in text. Allowed: ' . implode( ', ', $allowed ) . '.' );
				}
				if ( 'style' === $attr && ! self::highlight_style( $value ) ) {
					return self::error( $path, 'style on <mark> takes only color and background-color, as the highlight of the editor writes them.' );
				}
			}
		}
		return null;
	}

	/**
	 * The opening tags of a piece of text with their attributes (lower-case name => value), read as
	 * the HTML tokenizer of a browser reads them: quotes hold any character, "/" and spaces separate
	 * attributes, a tag ends at the first ">" outside quotes. Pure.
	 *
	 * @return array<int, array{tag: string, attrs: array<string, string>}>
	 */
	public static function opening_tags( string $html ): array {
		$out = array();
		$len = strlen( $html );
		$i   = 0;
		while ( false !== ( $i = strpos( $html, '<', $i ) ) ) {
			++$i;
			if ( $i >= $len || ! ctype_alpha( $html[ $i ] ) ) {
				continue;
			}
			$start = $i;
			while ( $i < $len && false === strpos( " \t\n\r\f/>", $html[ $i ] ) ) {
				++$i;
			}
			$tag      = strtolower( substr( $html, $start, $i - $start ) );
			$attrs    = array();
			$unclosed = false;
			while ( $i < $len && '>' !== $html[ $i ] ) {
				if ( false !== strpos( " \t\n\r\f/", $html[ $i ] ) ) {
					++$i;
					continue;
				}
				$start = $i;
				++$i; // The first character of a name may be "=".
				while ( $i < $len && false === strpos( " \t\n\r\f/>=", $html[ $i ] ) ) {
					++$i;
				}
				$name  = strtolower( substr( $html, $start, $i - $start ) );
				$value = '';
				while ( $i < $len && false !== strpos( " \t\n\r\f", $html[ $i ] ) ) {
					++$i;
				}
				if ( $i < $len && '=' === $html[ $i ] ) {
					++$i;
					while ( $i < $len && false !== strpos( " \t\n\r\f", $html[ $i ] ) ) {
						++$i;
					}
					if ( $i < $len && ( '"' === $html[ $i ] || "'" === $html[ $i ] ) ) {
						$quote = $html[ $i ];
						$end      = strpos( $html, $quote, $i + 1 );
						$unclosed = $unclosed || false === $end;
						$end      = false === $end ? $len : $end;
						$value    = substr( $html, $i + 1, $end - $i - 1 );
						$i        = min( $end + 1, $len );
					} else {
						$start = $i;
						while ( $i < $len && false === strpos( " \t\n\r\f>", $html[ $i ] ) ) {
							++$i;
						}
						$value = substr( $html, $start, $i - $start );
					}
				}
				if ( ! array_key_exists( $name, $attrs ) ) {
					$attrs[ $name ] = $value; // The browser keeps the first of two attributes with one name.
				}
			}
			$out[] = array( 'tag' => $tag, 'attrs' => $attrs ) + ( $unclosed ? array( 'unclosed' => true ) : array() );
			if ( $i >= $len ) {
				break;
			}
		}
		return $out;
	}

	/** The same, read by the HTML API of WordPress when it is there; nothing without it. */
	private static function opening_tags_by_api( string $html ): array {
		if ( ! class_exists( '\WP_HTML_Tag_Processor' ) ) {
			return array();
		}
		$out  = array();
		$tags = new \WP_HTML_Tag_Processor( $html );
		while ( $tags->next_tag() ) {
			if ( $tags->is_tag_closer() ) {
				continue;
			}
			$attrs = array();
			foreach ( (array) $tags->get_attribute_names_with_prefix( '' ) as $name ) {
				$value                          = $tags->get_attribute( $name );
				$attrs[ strtolower( (string) $name ) ] = is_string( $value ) ? $value : '';
			}
			$out[] = array( 'tag' => strtolower( (string) $tags->get_tag() ), 'attrs' => $attrs );
		}
		return $out;
	}

	/** The style of the highlight of the editor: color and background-color with plain values. Pure. */
	private static function highlight_style( string $style ): bool {
		foreach ( array_filter( array_map( 'trim', explode( ';', html_entity_decode( $style, ENT_QUOTES ) ) ) ) as $rule ) {
			$parts = array_map( 'trim', explode( ':', $rule, 2 ) );
			if ( 2 !== count( $parts ) || ! in_array( strtolower( $parts[0] ), array( 'color', 'background-color' ), true ) || null !== Supports::value( $parts[1], 'style' ) ) {
				return false;
			}
		}
		return true;
	}

	private static function has_type( $value, $type ): bool {
		if ( null === $type ) {
			return true;
		}
		foreach ( (array) $type as $one ) {
			$ok = array(
				'string'    => is_string( $value ),
				'rich-text' => is_string( $value ),
				'integer'   => is_int( $value ),
				'number'    => is_int( $value ) || is_float( $value ),
				'boolean'   => is_bool( $value ),
				'object'    => is_array( $value ) && ( ! $value || array_values( $value ) !== $value ),
				'array'     => is_array( $value ) && array_values( $value ) === $value,
				'null'      => null === $value,
			)[ $one ] ?? false;
			if ( $ok ) {
				return true;
			}
		}
		return false;
	}

	private static function error( string $path, string $what ): \WP_Error {
		return new \WP_Error( 'synenia_bad_blocks', $path . ': ' . $what );
	}
}
