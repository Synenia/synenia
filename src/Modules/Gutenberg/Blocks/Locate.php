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

	const ACTIONS = array( 'replace', 'before', 'after', 'append', 'remove' );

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
	 * its own HTML holds a link. Null when the comments do not close.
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
			);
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
					return self::error( $node['name'] . ' at "' . $where . '" has no inner blocks to add after: replace the whole block instead.' );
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
