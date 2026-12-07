<?php
/**
 * Finds a block in the markup of a page and changes only that piece (blocks_at of update-content).
 * The block comments are read with the pattern of WordPress's own parser (WP_Block_Parser); the
 * page is cut at their offsets, so everything outside the piece stays identical, byte for byte:
 * nothing else is parsed and written again. Pure.
 */

namespace Synenia\Modules\Gutenberg\Blocks;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

final class Locate {

	/** The block delimiter of WP_Block_Parser::next_token(). */
	const TOKEN = '/<!--\s+(?P<closer>\/)?wp:(?P<namespace>[a-z][a-z0-9_-]*\/)?(?P<name>[a-z][a-z0-9_-]*)\s+(?P<attrs>{(?:(?:[^}]+|}+(?=})|(?!}\s+\/?-->).)*+)?}\s+)?(?P<void>\/)?-->/s';

	const ACTIONS = array( 'replace', 'before', 'after', 'append', 'remove', 'attrs' );

	/**
	 * Attributes that live only in the comment of a block, not in its HTML: action attrs changes
	 * them without sending the whole block again (#41).
	 */
	const COMMENT_ONLY = array( 'layout' );

	/** Most entries of an outline. */
	const MAX_OUTLINE = 400;

	/** Separator between blocks, as the editor writes it. */
	const SEP = "\n\n";

	/**
	 * The blocks of a page as a tree: name, attrs (decoded), start and end of the whole block, end of
	 * its inner part (where the closer starts), children. Null when the comments do not close.
	 */
	public static function tree( string $html ): ?array {
		if ( ! preg_match_all( self::TOKEN, $html, $found, PREG_SET_ORDER | PREG_OFFSET_CAPTURE ) ) {
			return array();
		}
		$root  = array( 'children' => array() );
		$stack = array( &$root );
		foreach ( $found as $m ) {
			$name  = ( '' !== $m['namespace'][0] ? $m['namespace'][0] : 'core/' ) . $m['name'][0];
			$start = $m[0][1];
			$end   = $start + strlen( $m[0][0] );
			$top   = count( $stack ) - 1;
			if ( '' !== $m['closer'][0] ) {
				if ( 0 === $top || $stack[ $top ]['name'] !== $name ) {
					return null;
				}
				$stack[ $top ]['inner_end'] = $start;
				$stack[ $top ]['end']       = $end;
				array_pop( $stack );
				continue;
			}
			$attrs = isset( $m['attrs'][0] ) && '' !== $m['attrs'][0] ? json_decode( $m['attrs'][0], true ) : array();
			$node  = array(
				'name'        => $name,
				'attrs'       => is_array( $attrs ) ? $attrs : array(),
				'start'       => $start,
				'inner_start' => $end,
				'inner_end'   => $end,
				'end'         => $end,
				'children'    => array(),
			);
			$stack[ $top ]['children'][] = $node;
			if ( '' === ( $m['void'][0] ?? '' ) ) {
				$last    = count( $stack[ $top ]['children'] ) - 1;
				$stack[] = &$stack[ $top ]['children'][ $last ];
			}
		}
		return 1 === count( $stack ) ? $root['children'] : null;
	}

	/**
	 * Every block with its path ("2.0.1"), name, anchor and the start of its own text, so the AI can
	 * name the piece to change.
	 *
	 * @return array<int, array{path: string, name: string, anchor: string, text: string}>
	 */
	public static function outline( string $html ): array {
		$tree = self::tree( $html );
		$out  = array();
		if ( null !== $tree ) {
			self::walk( $tree, '', $html, $out );
		}
		return $out;
	}

	private static function walk( array $nodes, string $prefix, string $html, array &$out ): void {
		foreach ( $nodes as $i => $node ) {
			if ( count( $out ) >= self::MAX_OUTLINE ) {
				return;
			}
			$path  = '' === $prefix ? (string) $i : $prefix . '.' . $i;
			$out[] = array(
				'path'   => $path,
				'name'   => $node['name'],
				'anchor' => (string) ( $node['attrs']['anchor'] ?? '' ),
				'text'   => self::text( $node, $html ),
			);
			self::walk( $node['children'], $path, $html, $out );
		}
	}

	/** The first words of the block's own text (without its inner blocks). */
	private static function text( array $node, string $html ): string {
		$text = self::own_text( self::own_html( $node, $html ) );
		return function_exists( 'mb_substr' ) ? mb_substr( $text, 0, 60 ) : substr( $text, 0, 60 );
	}

	/** The HTML of a block without its inner blocks. */
	private static function own_html( array $node, string $html ): string {
		$own  = '';
		$from = $node['inner_start'];
		foreach ( $node['children'] as $child ) {
			$own .= substr( $html, $from, $child['start'] - $from );
			$from = $child['end'];
		}
		return $own . substr( $html, $from, $node['inner_end'] - $from );
	}

	private static function own_text( string $own ): string {
		return trim( (string) preg_replace( '/\s+/', ' ', html_entity_decode( strip_tags( $own ), ENT_QUOTES | ENT_HTML5, 'UTF-8' ) ) );
	}

	/**
	 * The blocks as {name, attrs, children, text, link}: the whole own text of each block and whether
	 * its own HTML holds a link; link_color when that link has a colour of its own (#41), link_classes
	 * when it has classes (#124). Null when
	 * the comments do not close.
	 */
	public static function nodes( string $html ): ?array {
		$tree = self::tree( $html );
		return null === $tree ? null : self::shape( $tree, $html );
	}

	private static function shape( array $nodes, string $html ): array {
		$out = array();
		foreach ( $nodes as $node ) {
			$own   = self::own_html( $node, $html );
			$out[] = array(
				'name'     => $node['name'],
				'attrs'    => $node['attrs'],
				'children' => self::shape( $node['children'], $html ),
				'text'     => self::own_text( $own ),
				'link'     => 1 === preg_match( '/<a\s/i', $own ),
			) + ( preg_match( '/<a\s[^>]*\bstyle\s*=\s*["\'][^"\']*(?<![-\w])color\s*:\s*(#[0-9a-fA-F]{3,8}|rgba?\([^)]*\))/i', $own, $color ) ? array( 'link_color' => $color[1] ) : array() )
				// #124: the classes of the link, for a colour the theme gives them in its CSS.
				+ ( preg_match( '/<a\s[^>]*\bclass\s*=\s*["\']([^"\']+)["\']/i', $own, $classes ) ? array( 'link_classes' => array_values( array_filter( (array) preg_split( '/\s+/', trim( $classes[1] ) ) ) ) ) : array() );
		}
		return $out;
	}

	/**
	 * The page with one piece changed.
	 *
	 * @param string $where  Path ("2.0.1") or anchor ("#how").
	 * @param string $action replace, before, after, append (as the last inner block) or remove.
	 * @param string $markup The new blocks, already written ('' for remove).
	 * @return string|\WP_Error
	 */
	public static function apply( string $html, string $where, string $action, string $markup ) {
		if ( ! in_array( $action, self::ACTIONS, true ) ) {
			return self::error( 'action must be one of: ' . implode( ', ', self::ACTIONS ) . '.' );
		}
		$tree = self::tree( $html );
		if ( null === $tree ) {
			return self::error( 'the blocks of this page do not close as they should, so a piece cannot be changed safely. Send the whole page in blocks or content.' );
		}
		$node = self::find( $tree, $where );
		if ( null === $node ) {
			return self::error( 'no block at "' . $where . '". Read the page with synenia/get-content: its outline lists every block with its path and anchor.' );
		}
		switch ( $action ) {
			case 'replace':
				return substr( $html, 0, $node['start'] ) . $markup . substr( $html, $node['end'] );
			case 'before':
				return substr( $html, 0, $node['start'] ) . $markup . self::SEP . substr( $html, $node['start'] );
			case 'after':
				return substr( $html, 0, $node['end'] ) . self::SEP . $markup . substr( $html, $node['end'] );
			case 'append':
				if ( ! $node['children'] ) {
					// #79: a new, empty container (group, column, list…): inside its wrapper, before the closing tag.
					$inner = substr( $html, $node['inner_start'], $node['inner_end'] - $node['inner_start'] );
					$close = strrpos( $inner, '</' );
					if ( ! in_array( $node['name'], Spec::WITH_CHILDREN, true ) || false === $close || 'core/list-item' === $node['name'] ) {
						return self::error( $node['name'] . ' at "' . $where . '" takes no inner blocks: add the new block after it, or replace the whole block.' );
					}
					$at = $node['inner_start'] + $close;
					return substr( $html, 0, $at ) . $markup . substr( $html, $at );
				}
				$last = end( $node['children'] );
				return substr( $html, 0, $last['end'] ) . self::SEP . $markup . substr( $html, $last['end'] );
		}
		// remove: the block and one separator next to it.
		$start = $node['start'];
		$end   = $node['end'];
		if ( self::SEP === substr( $html, $end, strlen( self::SEP ) ) ) {
			$end += strlen( self::SEP );
		} elseif ( $start >= strlen( self::SEP ) && self::SEP === substr( $html, $start - strlen( self::SEP ), strlen( self::SEP ) ) ) {
			$start -= strlen( self::SEP );
		}
		return substr( $html, 0, $start ) . substr( $html, $end );
	}

	/**
	 * The block the new blocks of blocks_at will sit inside: the parent of the block for replace,
	 * before and after, the block itself for append; "" at the top of the page, null when there is
	 * no such block (apply() then says why). Pure.
	 */
	/**
	 * The block at $where with some attributes of its comment replaced (action attrs, #41): only
	 * COMMENT_ONLY keys, its HTML and inner blocks stay byte for byte. Returns the new page, or a
	 * WP_Error. $check validates the merged attributes (name, attrs) and returns a WP_Error or null.
	 */
	public static function set_attrs( string $html, string $where, array $attrs, callable $check ) {
		$bad = array_diff( array_keys( $attrs ), self::COMMENT_ONLY );
		if ( ! $attrs || $bad ) {
			return self::error( 'action attrs changes only ' . implode( ', ', self::COMMENT_ONLY ) . ( $bad ? ' (not ' . implode( ', ', $bad ) . ')' : '' ) . ': for other attributes replace the block.' );
		}
		$tree = self::tree( $html );
		if ( null === $tree ) {
			return self::error( 'the blocks of this page do not close as they should, so a piece cannot be changed safely. Send the whole page in blocks or content.' );
		}
		$node = self::find( $tree, $where );
		if ( null === $node ) {
			return self::error( 'no block at "' . $where . '". Read the page with synenia/get-content: its outline lists every block with its path and anchor.' );
		}
		$merged = array_merge( (array) $node['attrs'], $attrs );
		$why    = $check( (string) $node['name'], $merged );
		if ( $why instanceof \WP_Error ) {
			return $why;
		}
		$short   = 0 === strpos( (string) $node['name'], 'core/' ) ? substr( (string) $node['name'], 5 ) : (string) $node['name'];
		$comment = Markup::comment_attrs( $merged );
		$void    = $node['inner_start'] === $node['end'];
		$open    = '<!-- wp:' . $short . ( '' !== $comment ? ' ' . $comment : '' ) . ( $void ? ' /-->' : ' -->' );
		return substr( $html, 0, $node['start'] ) . $open . substr( $html, $node['inner_start'] );
	}

	public static function parent_of( string $html, string $where, string $action ): ?string {
		$tree = self::tree( $html );
		if ( null === $tree ) {
			return null;
		}
		$found = self::find_with_parent( $tree, $where, '' );
		if ( null === $found ) {
			return null;
		}
		return 'append' === $action ? (string) $found[0]['name'] : $found[1];
	}

	/** @return array{0: array, 1: string}|null The node and the name of its parent ("" at the top). */
	private static function find_with_parent( array $nodes, string $where, string $parent ): ?array {
		if ( 0 === strpos( $where, '#' ) ) {
			foreach ( $nodes as $node ) {
				if ( '' !== substr( $where, 1 ) && ( $node['attrs']['anchor'] ?? null ) === substr( $where, 1 ) ) {
					return array( $node, $parent );
				}
				$found = self::find_with_parent( $node['children'], $where, (string) $node['name'] );
				if ( null !== $found ) {
					return $found;
				}
			}
			return null;
		}
		if ( ! preg_match( '/^\d+(\.\d+)*$/', $where ) ) {
			return null;
		}
		$node = null;
		foreach ( explode( '.', $where ) as $index ) {
			if ( null !== $node ) {
				$parent = (string) $node['name'];
				$nodes  = $node['children'];
			}
			$node = $nodes[ (int) $index ] ?? null;
			if ( null === $node ) {
				return null;
			}
		}
		return array( $node, $parent );
	}

	private static function find( array $tree, string $where ): ?array {
		if ( 0 === strpos( $where, '#' ) ) {
			return self::by_anchor( $tree, substr( $where, 1 ) );
		}
		if ( ! preg_match( '/^\d+(\.\d+)*$/', $where ) ) {
			return null;
		}
		$nodes = $tree;
		$node  = null;
		foreach ( explode( '.', $where ) as $index ) {
			$node = $nodes[ (int) $index ] ?? null;
			if ( null === $node ) {
				return null;
			}
			$nodes = $node['children'];
		}
		return $node;
	}

	/**
	 * The path ("2.0.1") of the block a reference names (a path or "#anchor"), or null when the
	 * page has no such block (#127: several changes in one call are ordered by path). Pure.
	 */
	public static function path_of( array $tree, string $where, string $prefix = '' ): ?string {
		if ( 0 !== strpos( $where, '#' ) ) {
			return null !== self::find( $tree, $where ) ? $where : null;
		}
		foreach ( $tree as $i => $node ) {
			$path = '' === $prefix ? (string) $i : $prefix . '.' . $i;
			if ( '' !== substr( $where, 1 ) && ( $node['attrs']['anchor'] ?? null ) === substr( $where, 1 ) ) {
				return $path;
			}
			$found = self::path_of( $node['children'], $where, $path );
			if ( null !== $found ) {
				return $found;
			}
		}
		return null;
	}

	private static function by_anchor( array $nodes, string $anchor ): ?array {
		foreach ( $nodes as $node ) {
			if ( '' !== $anchor && ( $node['attrs']['anchor'] ?? null ) === $anchor ) {
				return $node;
			}
			$found = self::by_anchor( $node['children'], $anchor );
			if ( null !== $found ) {
				return $found;
			}
		}
		return null;
	}

	private static function error( string $what ): \WP_Error {
		return new \WP_Error( 'synenia_bad_blocks_at', 'blocks_at: ' . $what );
	}
}
