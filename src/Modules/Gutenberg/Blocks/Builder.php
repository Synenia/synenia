<?php
/**
 * "blocks" in create-draft and update-content: the nodes are checked (Spec) and written as block
 * markup (Markup) in place of content; the rest of the abilities does not change.
 */

namespace Synenia\Modules\Gutenberg\Blocks;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

final class Builder {

	/** WordPress version (major.minor) the templates were compared with in the editor. */
	const TESTED_ON = '7.1';

	/** The "blocks" property of create-draft and update-content. */
	public static function schema(): array {
		return array(
			'type'        => 'array',
			'description' => 'Blocks to write instead of content (not both): ' . implode( ', ', array_keys( Spec::BLOCKS ) ) . '. Each block: name, attrs (the attributes of the block, e.g. content, level, url, and the design ones: textColor, backgroundColor, gradient, fontSize, fontFamily, borderColor, style with color, spacing, typography, border with sides and corners, dimensions, shadow), inner (the blocks inside it). Synenia writes the block markup as the editor saves it; an attribute it cannot write yet is refused.',
			'items'       => array(
				'type'       => 'object',
				'properties' => array(
					'name'  => array( 'type' => 'string' ),
					'attrs' => array( 'type' => 'object' ),
					'inner' => array( 'type' => 'array', 'items' => array( 'type' => 'object' ) ),
				),
				'required'   => array( 'name' ),
			),
		);
	}

	/** Attributes of the supported blocks as WordPress registers them on this site. */
	public static function registered(): array {
		$out      = array();
		$registry = \WP_Block_Type_Registry::get_instance();
		foreach ( array_keys( Spec::BLOCKS ) as $name ) {
			$type = $registry->get_registered( $name );
			if ( $type ) {
				$out[ $name ] = (array) $type->attributes;
			}
		}
		return $out;
	}

	/** @return string|\WP_Error */
	/**
	 * @param string|null $parent The block the nodes go inside (blocks_at), null at the top.
	 */
	public static function content( array $nodes, array $registered, ?string $parent = null ) {
		$error = Spec::check( $nodes, $registered, $parent );
		return $error ?? Markup::serialize( $nodes, $registered );
	}

	/** The "blocks_at" property of update-content. */
	/** Most changes in one call with a list in blocks_at (#127). */
	const MAX_BATCH = 30;

	public static function at_schema(): array {
		$one = array(
			'block'  => array( 'type' => 'string' ),
			'action' => array( 'type' => 'string', 'enum' => Locate::ACTIONS, 'default' => 'replace' ),
			'attrs'  => array( 'type' => 'object', 'description' => 'For action attrs: the attributes to set, e.g. {"layout":{"type":"grid","columnCount":3,"minimumColumnWidth":"260px"}}.' ),
		);
		return array(
			'type'        => array( 'object', 'array' ),
			'description' => 'Change only pieces of the page instead of the whole content: block is the path ("2.0.1") or the anchor ("#how") of a block, from the outline of synenia/get-content; action is replace, before, after, append (as its last inner block), remove, or attrs (change only the layout of that block, e.g. minimumColumnWidth of a grid, given in attrs, without sending its inner blocks again). blocks holds the new blocks (none for remove and attrs). The rest of the page stays as it is. Several changes in one call (one write, one entry in the journal, one undo): a list of up to ' . self::MAX_BATCH . ' objects {block, action, blocks, attrs}, each with its own blocks; every path refers to the page as it is before the call, and two changes may not touch the same block or one inside the other (attrs on a parent is fine). If one fails, none is applied.',
			'properties'  => $one,
			'items'       => array(
				'type'       => 'object',
				'properties' => $one + array( 'blocks' => array( 'type' => 'array' ) ),
				'required'   => array( 'block' ),
			),
		);
	}

	/**
	 * Several changes of blocks_at (#127) in the order they can be applied: every path as read
	 * before the call, the last in the page first, so the paths of the others do not move. A
	 * WP_Error when a block is missing, or when two changes touch the same block or one inside the
	 * other (but attrs on a parent, which moves nothing). Pure.
	 *
	 * @param array $ops  The list sent.
	 * @param array $tree Locate::tree() of the page.
	 * @return array|\WP_Error The changes, each with "path", in the order to apply them.
	 */
	public static function batch_order( array $ops, array $tree ) {
		if ( ! $ops || count( $ops ) > self::MAX_BATCH ) {
			return new \WP_Error( 'synenia_bad_blocks_at', 'blocks_at: a list of 1 to ' . self::MAX_BATCH . ' changes.' );
		}
		$list = array();
		foreach ( array_values( $ops ) as $i => $op ) {
			if ( ! is_array( $op ) ) {
				return new \WP_Error( 'synenia_bad_blocks_at', 'blocks_at: change ' . ( $i + 1 ) . ' is not an object {block, action, blocks, attrs}.' );
			}
			$path = Locate::path_of( $tree, (string) ( $op['block'] ?? '' ) );
			if ( null === $path ) {
				return new \WP_Error( 'synenia_bad_blocks_at', 'blocks_at: change ' . ( $i + 1 ) . ': no block ' . (string) ( $op['block'] ?? '' ) . ' in this page (read the outline of synenia/get-content).' );
			}
			$list[] = $op + array( 'path' => $path, 'n' => $i + 1 );
		}
		foreach ( $list as $a ) {
			foreach ( $list as $b ) {
				if ( $a['n'] >= $b['n'] ) {
					continue;
				}
				$inside_a = 0 === strpos( $b['path'] . '.', $a['path'] . '.' );
				$inside_b = 0 === strpos( $a['path'] . '.', $b['path'] . '.' );
				$same     = $a['path'] === $b['path'];
				$ok       = ! $same && ( ( $inside_a && 'attrs' === ( $a['action'] ?? 'replace' ) ) || ( $inside_b && 'attrs' === ( $b['action'] ?? 'replace' ) ) );
				if ( ( $same || $inside_a || $inside_b ) && ! $ok ) {
					return new \WP_Error( 'synenia_bad_blocks_at', 'blocks_at: changes ' . $a['n'] . ' and ' . $b['n'] . ' touch the same block (' . $a['path'] . ', ' . $b['path'] . '): put them in one change, or send them in two calls.' );
				}
			}
		}
		usort(
			$list,
			static function ( array $a, array $b ): int {
				$x = array_map( 'intval', explode( '.', $a['path'] ) );
				$y = array_map( 'intval', explode( '.', $b['path'] ) );
				// Later in the page first; inside a block before the block itself.
				$n = min( count( $x ), count( $y ) );
				for ( $i = 0; $i < $n; $i++ ) {
					if ( $x[ $i ] !== $y[ $i ] ) {
						return $y[ $i ] <=> $x[ $i ];
					}
				}
				return count( $x ) > count( $y ) ? -1 : ( count( $x ) < count( $y ) ? 1 : 0 );
			}
		);
		return $list;
	}

	/** The blocks of every change of a list in blocks_at, or of the input (for the checks and the advice). */
	public static function sent_blocks( array $input ): array {
		$at = $input['blocks_at'] ?? null;
		if ( is_array( $at ) && $at && array_values( $at ) === $at ) {
			$all = array();
			foreach ( $at as $op ) {
				$all = array_merge( $all, (array) ( is_array( $op ) ? ( $op['blocks'] ?? array() ) : array() ) );
			}
			return $all;
		}
		return (array) ( $input['blocks'] ?? array() );
	}

	/**
	 * The input with content written from blocks; null when there are no blocks (nothing to do).
	 * With blocks_at, content is the current content of the page with only that piece changed.
	 *
	 * @param array|null    $registered Null: read from WordPress.
	 * @param callable|null $current    Returns the current content of the page (string, or null when it cannot be read).
	 * @return array|\WP_Error|null
	 */
	public static function from_input( array $input, ?array $registered = null, ?callable $current = null ) {
		if ( array_key_exists( 'blocks_at', $input ) ) {
			return self::piece( $input, $registered, $current );
		}
		if ( ! array_key_exists( 'blocks', $input ) ) {
			return null;
		}
		if ( array_key_exists( 'content', $input ) ) {
			return new \WP_Error( 'synenia_blocks_and_content', 'Send blocks or content, not both: blocks replace the whole content.' );
		}
		if ( ! is_array( $input['blocks'] ) ) {
			return new \WP_Error( 'synenia_bad_blocks', 'blocks: must be a list of blocks.' );
		}
		$content = self::content( $input['blocks'], $registered ?? self::registered() );
		if ( is_wp_error( $content ) ) {
			return $content;
		}
		unset( $input['blocks'] );
		$input['content'] = $content;
		return $input;
	}

	/** @return array|\WP_Error */
	private static function piece( array $input, ?array $registered, ?callable $current ) {
		$at = is_array( $input['blocks_at'] ) ? $input['blocks_at'] : array();
		if ( $at && array_values( $at ) === $at ) {
			return self::pieces( $input, $at, $registered, $current );
		}
		$where  = (string) ( $at['block'] ?? '' );
		$action = (string) ( $at['action'] ?? 'replace' );
		if ( array_key_exists( 'content', $input ) ) {
			return new \WP_Error( 'synenia_blocks_and_content', 'blocks_at changes one piece with blocks: do not send content too.' );
		}
		$page = $current ? $current() : null;
		if ( ! is_string( $page ) ) {
			return new \WP_Error( 'synenia_bad_blocks_at', 'blocks_at: the current content of this page cannot be read.' );
		}
		if ( 'attrs' === $action ) {
			$registered = $registered ?? self::registered();
			$parent     = Locate::parent_of( $page, $where, 'replace' );
			$content    = Locate::set_attrs(
				$page,
				$where,
				is_array( $at['attrs'] ?? null ) ? $at['attrs'] : array(),
				static fn( string $name, array $attrs ) => Spec::check( array( array( 'name' => $name, 'attrs' => array_intersect_key( $attrs, array_flip( Locate::COMMENT_ONLY ) ) ) ), $registered, $parent )
			);
			if ( is_wp_error( $content ) ) {
				return $content;
			}
			unset( $input['blocks'], $input['blocks_at'] );
			$input['content'] = $content;
			return $input;
		}
		$markup = '';
		if ( 'remove' !== $action ) {
			if ( ! is_array( $input['blocks'] ?? null ) ) {
				return new \WP_Error( 'synenia_bad_blocks', 'blocks_at: send the new blocks in blocks (only remove needs none).' );
			}
			// Checked against the block they will sit in (reopened #2): a column goes in columns, a paragraph does not.
			$markup = self::content( $input['blocks'], $registered ?? self::registered(), Locate::parent_of( $page, $where, $action ) );
			if ( is_wp_error( $markup ) ) {
				return $markup;
			}
		}
		$content = Locate::apply( $page, $where, $action, $markup );
		if ( is_wp_error( $content ) ) {
			return $content;
		}
		unset( $input['blocks'], $input['blocks_at'] );
		$input['content'] = $content;
		return $input;
	}

	/**
	 * A list of changes in blocks_at (#127): all applied on the page in one go, or none.
	 *
	 * @return array|\WP_Error
	 */
	private static function pieces( array $input, array $ops, ?array $registered, ?callable $current ) {
		if ( array_key_exists( 'content', $input ) || array_key_exists( 'blocks', $input ) ) {
			return new \WP_Error( 'synenia_blocks_and_content', 'blocks_at with a list: put the blocks of each change inside it, and send neither blocks nor content outside.' );
		}
		$page = $current ? $current() : null;
		$tree = is_string( $page ) ? Locate::tree( $page ) : null;
		if ( ! is_string( $page ) || null === $tree ) {
			return new \WP_Error( 'synenia_bad_blocks_at', 'blocks_at: the current content of this page cannot be read.' );
		}
		$order = self::batch_order( $ops, $tree );
		if ( is_wp_error( $order ) ) {
			return $order;
		}
		$registered = $registered ?? self::registered();
		foreach ( $order as $op ) {
			$one  = array(
				'blocks_at' => array_intersect_key( $op, array_flip( array( 'action', 'attrs' ) ) ) + array( 'block' => $op['path'] ),
			);
			if ( array_key_exists( 'blocks', $op ) ) {
				$one['blocks'] = $op['blocks'];
			}
			$now  = $page;
			$done = self::piece( $one, $registered, static fn() => $now );
			if ( is_wp_error( $done ) ) {
				return new \WP_Error( $done->get_error_code(), 'Change ' . $op['n'] . ' (' . (string) $op['block'] . '): ' . $done->get_error_message() . ' Nothing was applied.' );
			}
			$page = (string) $done['content'];
		}
		unset( $input['blocks_at'] );
		$input['content'] = $page;
		return $input;
	}

	/** Advice on what would not adapt to phones (Advice), as "blocks_advice"; nothing when all is fine. */
	public static function advice( array $nodes ): array {
		$advice = Advice::of( $nodes );
		return $advice ? array( 'blocks_advice' => $advice ) : array();
	}

	/**
	 * What the result says when this WordPress is not the version the templates were compared on
	 * (older or newer): the markup may differ from what its editor saves. Pure.
	 */
	public static function note( string $wp_version ): array {
		$parts = explode( '.', (string) preg_replace( '/[^0-9.].*$/', '', $wp_version ) );
		$minor = ( $parts[0] ?? '0' ) . '.' . ( $parts[1] ?? '0' );
		return self::TESTED_ON !== $minor ? array( 'blocks_tested_on' => self::TESTED_ON ) : array();
	}
}
