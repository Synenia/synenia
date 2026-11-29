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
	public static function at_schema(): array {
		return array(
			'type'        => 'object',
			'description' => 'Change only one piece of the page instead of the whole content: block is the path ("2.0.1") or the anchor ("#how") of a block, from the outline of synenia/get-content; action is replace, before, after, append (as its last inner block) or remove. blocks holds the new blocks (none for remove). The rest of the page stays as it is.',
			'properties'  => array(
				'block'  => array( 'type' => 'string' ),
				'action' => array( 'type' => 'string', 'enum' => Locate::ACTIONS, 'default' => 'replace' ),
			),
			'required'    => array( 'block' ),
		);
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
		$at     = is_array( $input['blocks_at'] ) ? $input['blocks_at'] : array();
		$where  = (string) ( $at['block'] ?? '' );
		$action = (string) ( $at['action'] ?? 'replace' );
		if ( array_key_exists( 'content', $input ) ) {
			return new \WP_Error( 'synenia_blocks_and_content', 'blocks_at changes one piece with blocks: do not send content too.' );
		}
		$page = $current ? $current() : null;
		if ( ! is_string( $page ) ) {
			return new \WP_Error( 'synenia_bad_blocks_at', 'blocks_at: the current content of this page cannot be read.' );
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
