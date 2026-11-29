<?php
/**
 * The anchor of an Elementor element: the id a link such as #contacts jumps to. The MCP server
 * of Elementor leaves it out of what an AI may set; a landing page needs it, so Synenia sets it,
 * through the document of Elementor and with the change in the journal. The functions that work
 * on the tree are pure.
 */

namespace Synenia\Modules\Elementor;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

final class Anchor {

	/**
	 * A clean anchor, '' to remove it, or null when the text cannot be an id.
	 */
	public static function clean( string $anchor ): ?string {
		$anchor = ltrim( trim( $anchor ), '#' );
		if ( '' === $anchor ) {
			return '';
		}
		return preg_match( '/^[A-Za-z][A-Za-z0-9_-]{0,63}$/', $anchor ) ? $anchor : null;
	}

	/** Whether an element is one of the new (atomic) ones: their id is the typed setting _cssid. */
	public static function is_atomic( array $element ): bool {
		$type = (string) ( 'widget' === ( $element['elType'] ?? '' ) ? ( $element['widgetType'] ?? '' ) : ( $element['elType'] ?? '' ) );
		return 0 === strpos( $type, 'e-' );
	}

	/** The anchor an element has now, or ''. */
	public static function of( array $element ): string {
		$settings = (array) ( $element['settings'] ?? array() );
		$value    = self::is_atomic( $element ) ? ( $settings['_cssid']['value'] ?? ( is_string( $settings['_cssid'] ?? null ) ? $settings['_cssid'] : '' ) ) : ( $settings['_element_id'] ?? '' );
		return is_string( $value ) ? $value : '';
	}

	/**
	 * The tree with the anchor set on (or removed from) one element.
	 *
	 * @param array[] $elements Elementor elements.
	 * @param bool    $found    Set to true when the element exists.
	 * @return array[]
	 */
	public static function apply( array $elements, string $element_id, string $anchor, bool &$found = false ): array {
		foreach ( $elements as $i => $element ) {
			if ( ! is_array( $element ) ) {
				continue;
			}
			if ( (string) ( $element['id'] ?? '' ) === $element_id ) {
				$found    = true;
				$settings = (array) ( $element['settings'] ?? array() );
				$key      = self::is_atomic( $element ) ? '_cssid' : '_element_id';
				if ( '' === $anchor ) {
					unset( $settings[ $key ] );
				} else {
					$settings[ $key ] = '_cssid' === $key ? array(
						'$$type' => 'string',
						'value'  => $anchor,
					) : $anchor;
				}
				$element['settings'] = $settings;
			}
			if ( ! empty( $element['elements'] ) && is_array( $element['elements'] ) ) {
				$element['elements'] = self::apply( $element['elements'], $element_id, $anchor, $found );
			}
			$elements[ $i ] = $element;
		}
		return $elements;
	}

	/**
	 * Ids of the elements that already have this anchor, the given one left out.
	 *
	 * @param array[] $elements Elementor elements.
	 * @return string[]
	 */
	public static function holders( array $elements, string $anchor, string $except = '' ): array {
		$ids = array();
		foreach ( $elements as $element ) {
			if ( ! is_array( $element ) ) {
				continue;
			}
			$id = (string) ( $element['id'] ?? '' );
			if ( '' !== $anchor && $id !== $except && self::of( $element ) === $anchor ) {
				$ids[] = $id;
			}
			if ( ! empty( $element['elements'] ) && is_array( $element['elements'] ) ) {
				$ids = array_merge( $ids, self::holders( $element['elements'], $anchor, $except ) );
			}
		}
		return $ids;
	}

	/**
	 * Sets the anchor through the document of Elementor (the copy the user is editing, when
	 * there is one, as the abilities of Elementor do).
	 *
	 * @return array|\WP_Error
	 */
	public static function set( int $post_id, string $element_id, string $anchor ) {
		if ( ! class_exists( '\\Elementor\\Plugin' ) || empty( \Elementor\Plugin::$instance->documents ) ) {
			return new \WP_Error( 'synenia_elementor_missing', 'Elementor is not active on this site.' );
		}
		$documents = \Elementor\Plugin::$instance->documents;
		$document  = $documents->get_doc_or_auto_save( $post_id, get_current_user_id() );
		$document  = $document ? $document : $documents->get( $post_id );
		if ( ! $document || ! $document->is_built_with_elementor() ) {
			return new \WP_Error( 'synenia_not_elementor', 'Post ' . $post_id . ' is not a page built with Elementor.' );
		}
		$tree  = $document->get_elements_data();
		$tree  = is_array( $tree ) ? $tree : array();
		$found = false;
		$new   = self::apply( $tree, $element_id, $anchor, $found );
		if ( ! $found ) {
			return new \WP_Error( 'synenia_element_not_found', 'No element "' . $element_id . '" in post ' . $post_id . '. elementor/get-page-structure lists the ids.' );
		}
		if ( ! $document->save( array( 'elements' => $new ) ) ) {
			return new \WP_Error( 'synenia_elementor_save', 'Elementor did not save the page.' );
		}
		return array(
			'post_id'    => $post_id,
			'element_id' => $element_id,
			'anchor'     => $anchor,
			'link'       => '' === $anchor ? null : '#' . $anchor,
			'also_on'    => self::holders( $new, $anchor, $element_id ),
		);
	}
}
