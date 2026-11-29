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
	);

	/** A block that lives only inside another. */
	const PARENTS = array(
		'core/column' => 'core/columns',
		'core/button' => 'core/buttons',
		'core/list-item' => 'core/list',
	);

	/** Blocks with children, and the only child some of them take. */
	const WITH_CHILDREN = array( 'core/group', 'core/columns', 'core/column', 'core/buttons', 'core/list', 'core/list-item' );
	const ONLY_CHILD    = array(
		'core/columns'   => 'core/column',
		'core/buttons'   => 'core/button',
		'core/list'      => 'core/list-item',
		'core/list-item' => 'core/list',
	);

	/** Tags allowed in rich text (paragraph and heading content, button text). */
	const INLINE_TAGS = array( 'a', 'strong', 'em', 'b', 'i', 'br', 'code', 'span', 'mark', 's', 'sub', 'sup' );

	/** Rich-text attributes. */
	const RICH = array( 'content', 'text', 'caption' );

	/** Attributes that hold a link. */
	const URLS = array( 'url', 'href' );

	/** Alignments of the image (the other blocks take wide and full). */
	const IMAGE_ALIGN = array( 'left', 'center', 'right', 'wide', 'full' );

	const MAX_DEPTH = 20;

	/** Most blocks in one call. */
	const MAX_NODES = 1000;

	/** Values narrower than the registration: what the templates of this version write. */
	const VALUES = array(
		'align'             => array( 'wide', 'full' ),
		'tagName'           => array( 'div', 'section', 'header', 'footer', 'main', 'aside', 'article' ),
		'verticalAlignment' => array( 'top', 'center', 'bottom' ),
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
		'length'  => '/^(?:auto|\d+(?:\.\d+)?(?:px|%|em|rem|vw|vh|ch)?)$/',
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
		if ( isset( self::PARENTS[ $name ] ) && self::PARENTS[ $name ] !== $parent ) {
			return self::error( $path, $name . ' goes only inside ' . self::PARENTS[ $name ] . '.' );
		}
		if ( isset( self::ONLY_CHILD[ (string) $parent ] ) && self::ONLY_CHILD[ (string) $parent ] !== $name ) {
			return self::error( $path, $parent . ' takes only ' . self::ONLY_CHILD[ (string) $parent ] . ' blocks.' );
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
		return $inner ? self::nodes( $inner, $registered, $path . '.inner', $name, $depth + 1 ) : null;
	}

	/** Attributes Synenia writes for a block: its own and the design ones it supports. */
	public static function attributes( string $name ): array {
		return array_merge( self::BLOCKS[ $name ] ?? array(), Supports::attributes( $name ) );
	}

	private static function attribute( string $name, string $key, $value, array $definition, string $path ): ?\WP_Error {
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
			return self::error( $path, $key . ' takes ' . $examples[ $kind ] . ', nothing else.' );
		}
		if ( 'core/image' === $name && 'align' === $key && ! in_array( $value, self::IMAGE_ALIGN, true ) ) {
			return self::error( $path, 'align must be one of: ' . implode( ', ', self::IMAGE_ALIGN ) . '.' );
		}
		$def = (array) $definition[ $key ];
		if ( ! self::has_type( $value, $def['type'] ?? null ) ) {
			return self::error( $path, $key . ' must be of type ' . implode( ' or ', (array) ( $def['type'] ?? 'any' ) ) . '.' );
		}
		$allowed = 'core/image' === $name && 'align' === $key ? null : ( self::VALUES[ $key ] ?? ( $def['enum'] ?? null ) );
		if ( is_array( $allowed ) && ! in_array( $value, $allowed, true ) ) {
			return self::error( $path, $key . ' must be one of: ' . implode( ', ', array_map( 'strval', $allowed ) ) . '.' );
		}
		if ( 'level' === $key && ( $value < 1 || $value > 6 ) ) {
			return self::error( $path, 'level must be from 1 to 6.' );
		}
		if ( 'className' === $key && ! preg_match( '/^[A-Za-z0-9_ -]*$/', (string) $value ) ) {
			return self::error( $path, 'className takes only letters, digits, -, _ and spaces.' );
		}
		if ( 'anchor' === $key && ! preg_match( '/^[A-Za-z][A-Za-z0-9_:.-]*$/', (string) $value ) ) {
			return self::error( $path, 'anchor must start with a letter and hold only letters, digits, -, _, : and .' );
		}
		if ( 'layout' === $key ) {
			return self::layout( $name, (array) $value, $path );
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
		$type = (string) ( $layout['type'] ?? ( 'core/buttons' === $name ? 'flex' : '' ) );
		if ( ! isset( self::LAYOUTS[ $type ] ) || ( 'core/buttons' === $name && 'flex' !== $type ) ) {
			return self::error( $path, 'layout type must be one of: ' . ( 'core/buttons' === $name ? 'flex' : implode( ', ', array_keys( self::LAYOUTS ) ) ) . '.' );
		}
		foreach ( $layout as $key => $value ) {
			if ( 'type' === $key ) {
				continue;
			}
			if ( ! in_array( $key, self::LAYOUTS[ $type ], true ) || ! ( is_scalar( $value ) || null === $value ) ) {
				return self::error( $path . '.' . $key, 'layout ' . $type . ' takes: ' . ( implode( ', ', self::LAYOUTS[ $type ] ) ?: 'nothing but type' ) . ', with plain values.' );
			}
			if ( is_string( $value ) ) {
				$why = Supports::value( $value, $key );
				if ( null !== $why ) {
					return self::error( $path . '.' . $key, $why );
				}
			}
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
			$tag   = strtolower( substr( $html, $start, $i - $start ) );
			$attrs = array();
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
						$end   = strpos( $html, $quote, $i + 1 );
						$end   = false === $end ? $len : $end;
						$value = substr( $html, $i + 1, $end - $i - 1 );
						$i     = $end + 1;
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
			$out[] = array( 'tag' => $tag, 'attrs' => $attrs );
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
