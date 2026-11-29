<?php
/**
 * The HTML each supported block saves, compared with the editor of WordPress 7.1
 * (tests/fixtures/gutenberg/). The order of class and id follows the editor: a block whose own save
 * sets a class (paragraph, columns, column, buttons) writes class first; the others write the id
 * first unless the block is aligned. Pure.
 */

namespace Synenia\Modules\Gutenberg\Blocks;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

final class Templates {

	/**
	 * @param string $inner Markup of the inner blocks, already written.
	 */
	public static function html( string $name, array $attrs, string $inner ): string {
		switch ( $name ) {
			case 'core/paragraph':
				return self::paragraph( $attrs );
			case 'core/heading':
				return self::heading( $attrs );
			case 'core/group':
				return self::group( $attrs, $inner );
			case 'core/columns':
				return self::columns( $attrs, $inner );
			case 'core/column':
				return self::column( $attrs, $inner );
			case 'core/buttons':
				return self::buttons( $attrs, $inner );
			case 'core/button':
				return self::button( $attrs );
			case 'core/html':
				// The markup as it is: Spec refused block comments, Script_Guard checks scripts.
				return (string) ( $attrs['content'] ?? '' );
			case 'core/list':
				return self::list( $attrs, $inner );
			case 'core/list-item':
				return self::list_item( $attrs, $inner );
			case 'core/image':
				return self::image( $attrs );
		}
		return '';
	}

	private static function align( array $attrs ): string {
		$align = (string) ( $attrs['align'] ?? '' );
		return '' !== $align ? 'align' . $align : '';
	}

	/** class and id in the order of the editor for a block without a class of its own, then style. */
	private static function props( string $class, array $attrs ): array {
		$id    = isset( $attrs['anchor'] ) ? (string) $attrs['anchor'] : null;
		// The editor writes the class first when the block is aligned or its text is.
		$first = '' !== self::align( $attrs ) || '' !== Supports::text_align( $attrs );
		$props = $first ? array( 'class' => $class, 'id' => $id ) : array( 'id' => $id, 'class' => $class );
		return $props + array( 'style' => Supports::style( $attrs ) );
	}

	/** Own classes of a block followed by those of its design attributes. */
	private static function with_supports( array $own, array $attrs ): string {
		return Markup::classes( array_merge( $own, Supports::classes( $attrs ) ) );
	}

	private static function paragraph( array $attrs ): string {
		$class = self::with_supports( array( Supports::text_align( $attrs ), self::align( $attrs ), ! empty( $attrs['dropCap'] ) ? 'has-drop-cap' : '', $attrs['className'] ?? '' ), $attrs );
		return Markup::open( 'p', array( 'class' => $class, 'id' => $attrs['anchor'] ?? null, 'style' => Supports::style( $attrs ) ) ) . Markup::rich_text( (string) ( $attrs['content'] ?? '' ) ) . '</p>';
	}

	private static function heading( array $attrs ): string {
		$tag   = 'h' . (int) ( $attrs['level'] ?? 2 );
		$class = self::with_supports( array( 'wp-block-heading', Supports::text_align( $attrs ), self::align( $attrs ), $attrs['className'] ?? '' ), $attrs );
		return Markup::open( $tag, self::props( $class, $attrs ) ) . Markup::rich_text( (string) ( $attrs['content'] ?? '' ) ) . '</' . $tag . '>';
	}

	private static function group( array $attrs, string $inner ): string {
		$tag   = (string) ( $attrs['tagName'] ?? 'div' );
		$class = self::with_supports( array( 'wp-block-group', self::align( $attrs ), $attrs['className'] ?? '' ), $attrs );
		$id    = $attrs['anchor'] ?? null;
		$label = $attrs['ariaLabel'] ?? null;
		$style = Supports::style( $attrs );
		// The editor writes aria-label after the id, and after the class only when the group is aligned.
		$props = '' !== self::align( $attrs )
			? array( 'class' => $class, 'id' => $id, 'aria-label' => $label, 'style' => $style )
			: array( 'id' => $id, 'aria-label' => $label, 'class' => $class, 'style' => $style );
		return Markup::open( $tag, $props ) . $inner . '</' . $tag . '>';
	}

	private static function vertical( array $attrs, string $prefix ): string {
		return isset( $attrs['verticalAlignment'] ) ? $prefix . $attrs['verticalAlignment'] : '';
	}

	private static function columns( array $attrs, string $inner ): string {
		$class = self::with_supports(
			array(
				'wp-block-columns',
				self::align( $attrs ),
				self::vertical( $attrs, 'are-vertically-aligned-' ),
				false === ( $attrs['isStackedOnMobile'] ?? true ) ? 'is-not-stacked-on-mobile' : '',
				$attrs['className'] ?? '',
			),
			$attrs
		);
		return Markup::open( 'div', array( 'class' => $class, 'id' => $attrs['anchor'] ?? null, 'style' => Supports::style( $attrs ) ) ) . $inner . '</div>';
	}

	private static function column( array $attrs, string $inner ): string {
		$class = self::with_supports( array( 'wp-block-column', self::vertical( $attrs, 'is-vertically-aligned-' ), $attrs['className'] ?? '' ), $attrs );
		$style = implode( ';', array_filter( array( Supports::style( $attrs ), isset( $attrs['width'] ) && '' !== $attrs['width'] ? 'flex-basis:' . $attrs['width'] : '' ) ) );
		return Markup::open( 'div', array( 'class' => $class, 'style' => $style, 'id' => $attrs['anchor'] ?? null ) ) . $inner . '</div>';
	}

	private static function buttons( array $attrs, string $inner ): string {
		$class = self::with_supports( array( 'wp-block-buttons', self::align( $attrs ), $attrs['className'] ?? '' ), $attrs );
		return Markup::open( 'div', array( 'class' => $class, 'id' => $attrs['anchor'] ?? null, 'style' => Supports::style( $attrs ) ) ) . $inner . '</div>';
	}

	private static function button( array $attrs ): string {
		// The text alignment of the button goes on the link: the wrapper keeps the order of a plain block.
		$wrapper = self::props( Markup::classes( array( 'wp-block-button', $attrs['className'] ?? '' ) ), array_diff_key( $attrs, array( 'style' => true ) ) );
		unset( $wrapper['style'] );
		// The design attributes of the button go on the link (the block skips their serialization).
		$custom = isset( $attrs['fontSize'] ) || isset( $attrs['style']['typography']['fontSize'] ) ? 'has-custom-font-size' : '';
		$link   = Markup::open(
			'a',
			array(
				'class'  => Markup::classes( array_merge( array( 'wp-block-button__link' ), Supports::classes( $attrs, array( 'color' ) ), Supports::classes( $attrs, array( 'border' ) ), Supports::classes( $attrs, array( 'typography' ) ), array( $custom, 'wp-element-button' ) ) ),
				'href'   => $attrs['url'] ?? null,
				'title'  => $attrs['title'] ?? null,
				'target' => $attrs['linkTarget'] ?? null,
				'rel'    => $attrs['rel'] ?? null,
				'style'  => Supports::style( $attrs, array( 'border', 'color', 'spacing', 'shadow', 'typography' ) ),
			)
		);
		$wrapper = Markup::open( 'div', $wrapper );
		return $wrapper . $link . Markup::rich_text( (string) ( $attrs['text'] ?? '' ) ) . '</a></div>';
	}

	private static function list( array $attrs, string $inner ): string {
		$tag   = ! empty( $attrs['ordered'] ) ? 'ol' : 'ul';
		$type  = 'ol' === $tag && isset( $attrs['type'] ) && '' !== $attrs['type'] ? 'list-style-type:' . $attrs['type'] : '';
		$props = array(
			'reversed' => 'ol' === $tag && ! empty( $attrs['reversed'] ) ? 'reversed' : null,
			'start'    => 'ol' === $tag && isset( $attrs['start'] ) ? (string) $attrs['start'] : null,
			'style'    => implode( ';', array_filter( array( Supports::style( $attrs ), $type ) ) ),
			'id'       => $attrs['anchor'] ?? null,
			'class'    => self::with_supports( array( 'wp-block-list', $attrs['className'] ?? '' ), $attrs ),
		);
		$open = Markup::open( $tag, $props );
		// The editor writes the boolean attribute without a value.
		$open = str_replace( ' reversed="reversed"', ' reversed', $open );
		return $open . $inner . '</' . $tag . '>';
	}

	private static function list_item( array $attrs, string $inner ): string {
		$class = self::with_supports( array( $attrs['className'] ?? '' ), $attrs );
		return Markup::open( 'li', array( 'id' => $attrs['anchor'] ?? null, 'class' => $class, 'style' => Supports::style( $attrs ) ) ) . Markup::rich_text( (string) ( $attrs['content'] ?? '' ) ) . $inner . '</li>';
	}

	private static function image( array $attrs ): string {
		$width  = isset( $attrs['width'] ) && '' !== $attrs['width'] ? (string) $attrs['width'] : null;
		$height = isset( $attrs['height'] ) && '' !== $attrs['height'] ? (string) $attrs['height'] : null;
		$figure = Markup::classes(
			array(
				'wp-block-image',
				self::align( $attrs ),
				isset( $attrs['sizeSlug'] ) ? 'size-' . $attrs['sizeSlug'] : '',
				$width || $height ? 'is-resized' : '',
				Supports::has_border( $attrs ) ? 'has-custom-border' : '',
				$attrs['className'] ?? '',
			)
		);
		$img_style = implode(
			';',
			array_filter(
				array(
					Supports::style( $attrs, array( 'border', 'shadow' ) ),
					Supports::css(
						array(
							'aspect-ratio' => $attrs['aspectRatio'] ?? null,
							'object-fit'   => $attrs['scale'] ?? null,
							'width'        => $width,
							'height'       => $height ?? ( $width ? 'auto' : null ),
						)
					),
				)
			)
		);
		$img_class = Markup::classes( array_merge( Supports::classes( $attrs, array( 'border' ) ), array( isset( $attrs['id'] ) ? 'wp-image-' . (int) $attrs['id'] : '' ) ) );
		$img       = Markup::open( 'img', array( 'src' => $attrs['url'] ?? null ) );
		// alt is always written, also empty; the tag closes the XHTML way, as the editor writes it.
		$img = substr( $img, 0, -1 ) . ' alt="' . Markup::attr( (string) ( $attrs['alt'] ?? '' ) ) . '"' . substr( Markup::open( 'x', array( 'class' => $img_class, 'style' => $img_style, 'title' => $attrs['title'] ?? null ) ), 2, -1 ) . '/>';
		if ( isset( $attrs['href'] ) && '' !== $attrs['href'] ) {
			$img = Markup::open(
				'a',
				array(
					'class'  => $attrs['linkClass'] ?? null,
					'href'   => $attrs['href'],
					'target' => $attrs['linkTarget'] ?? null,
					'rel'    => $attrs['rel'] ?? null,
				)
			) . $img . '</a>';
		}
		$caption = isset( $attrs['caption'] ) && '' !== $attrs['caption'] ? '<figcaption class="wp-element-caption">' . Markup::rich_text( (string) $attrs['caption'] ) . '</figcaption>' : '';
		$open    = Markup::open( 'figure', array( 'class' => $figure, 'id' => $attrs['anchor'] ?? null, 'style' => Supports::style( $attrs, array( 'spacing' ) ) ) );
		return $open . $img . $caption . '</figure>';
	}
}
