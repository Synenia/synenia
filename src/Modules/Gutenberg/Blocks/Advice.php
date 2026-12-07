<?php
/**
 * What the result of blocks says about a page that would not adapt to phones (a grid that keeps all
 * its columns on a narrow screen, large font sizes and spacing fixed in px) and about images that
 * are not in the media library. Advice only, nothing is
 * refused: the AI can keep its choice. Pure.
 */

namespace Synenia\Modules\Gutenberg\Blocks;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

final class Advice {

	/** From this size in px up, a font size stays too big on a phone. */
	const FONT_PX = 32;

	/** From this size in px up (to FONT_PX), a lead or a subtitle fixed in px does not shrink on a phone (#24). */
	const MID_FONT_PX = 20;

	/** From this size in px up, a padding or a margin stays too big on a phone. */
	const SPACE_PX = 64;

	/** Most lines of advice in one result (then one that says how many more). */
	const MAX = 8;

	/**
	 * @param array[] $nodes Nodes {name, attrs, inner}, already checked.
	 * @return string[]
	 */
	/** From this many blocks with the same style value up, it belongs in the global styles (#41). */
	const REPEATED = 4;

	/** Width of the content and gap between the cards, in px, on a tablet (820 wide) and a phone (390). */
	const WIDTHS = array( 'tablet' => 724, 'phone' => 342 );
	const GAP    = 24;

	/** The smallest card width the advice offers (a narrower card leaves too little room to text). */
	const SMALLEST_CARD = 160;

	public static function of( array $nodes ): array {
		$out  = array();
		$seen = array();
		self::walk( $nodes, 'blocks', $out );
		self::count_styles( $nodes, $seen );
		$out = array_merge( $out, self::repeated( $seen ) );
		if ( count( $out ) > self::MAX ) {
			$more = count( $out ) - self::MAX;
			$out  = array_slice( $out, 0, self::MAX );
			$out[] = $more . ' more like these.';
		}
		return $out;
	}

	private static function walk( array $nodes, string $path, array &$out ): void {
		foreach ( $nodes as $i => $node ) {
			if ( ! is_array( $node ) ) {
				continue;
			}
			$here  = $path . '[' . $i . ']';
			$attrs = is_array( $node['attrs'] ?? null ) ? $node['attrs'] : array();
			$out   = array_merge( $out, self::grid( $attrs, $here ), self::orphans( $attrs, count( (array) ( $node['inner'] ?? array() ) ), $here ), self::sizes( $attrs, $here ), self::image( (string) ( $node['name'] ?? '' ), $attrs, $here ), self::column( (string) ( $node['name'] ?? '' ), $attrs, $here ), self::svg( (string) ( $node['name'] ?? '' ), $attrs, $here ) );
			if ( is_array( $node['inner'] ?? null ) ) {
				self::walk( $node['inner'], $here . '.inner', $out );
			}
		}
	}

	private static function grid( array $attrs, string $path ): array {
		$layout = is_array( $attrs['layout'] ?? null ) ? $attrs['layout'] : array();
		if ( 'grid' !== ( $layout['type'] ?? '' ) || ! isset( $layout['columnCount'] ) || isset( $layout['minimumColumnWidth'] ) ) {
			return array();
		}
		return array( $path . ': a grid of ' . (int) $layout['columnCount'] . ' columns without minimumColumnWidth keeps all its columns on phones. Add layout.minimumColumnWidth (e.g. "14rem") so it wraps on narrow screens.' );
	}

	/**
	 * A grid with a minimum column width whose cards leave one alone on the last row of a tablet or
	 * a phone (#41: 3 cards at 820px make 2+1): the width that makes the rows even.
	 */
	private static function orphans( array $attrs, int $cards, string $path ): array {
		$layout = is_array( $attrs['layout'] ?? null ) ? $attrs['layout'] : array();
		$min    = self::px( $layout['minimumColumnWidth'] ?? null );
		if ( 'grid' !== ( $layout['type'] ?? '' ) || $min <= 0 || $cards < 3 ) {
			return array();
		}
		$max = isset( $layout['columnCount'] ) ? (int) $layout['columnCount'] : $cards;
		foreach ( self::WIDTHS as $screen => $width ) {
			$per = max( 1, min( $max, (int) floor( ( $width + self::GAP ) / ( $min + self::GAP ) ) ) );
			if ( $per > 1 && 1 === $cards % $per ) {
				// #24: first more cards per row (a smaller width, within the columns allowed, no card
				// alone on any screen), then fewer (the largest number, below now, that divides the cards).
				$even    = 0;
				$suggest = 0;
				for ( $more = $per + 1; $more <= min( $max, $cards ); $more++ ) {
					$try = (int) floor( ( $width + self::GAP ) / $more ) - self::GAP;
					if ( $try >= self::SMALLEST_CARD && 1 !== $cards % $more && ! self::alone_somewhere( $try, $max, $cards ) ) {
						$even    = $more;
						$suggest = $try;
						break;
					}
				}
				if ( 0 === $even ) {
					for ( $even = $per - 1; $even > 1 && 0 !== $cards % $even; $even-- ) {
					}
					$suggest = (int) floor( ( $width + self::GAP ) / $even ) - self::GAP;
				}
				return array( $path . ': ' . $cards . ' cards with minimumColumnWidth ' . $min . 'px make rows of ' . $per . ' on a ' . $screen . ', with one card alone on the last row. minimumColumnWidth ' . ( $suggest !== $min && $suggest > 0 ? $suggest . 'px' : 'larger' ) . ' gives rows of ' . $even . ' (change it with blocks_at action attrs).' );
			}
		}
		return array();
	}

	/** Whether a minimum column width leaves one card alone on the last row of a tablet or a phone. */
	private static function alone_somewhere( int $min, int $max, int $cards ): bool {
		foreach ( self::WIDTHS as $width ) {
			$per = max( 1, min( $max, (int) floor( ( $width + self::GAP ) / ( $min + self::GAP ) ) ) );
			if ( $per > 1 && 1 === $cards % $per ) {
				return true;
			}
		}
		return false;
	}

	/** Counts the same style value on blocks of the same kind (#41). */
	private static function count_styles( array $nodes, array &$seen ): void {
		foreach ( $nodes as $node ) {
			if ( ! is_array( $node ) ) {
				continue;
			}
			$name  = (string) ( $node['name'] ?? '' );
			$style = is_array( $node['attrs']['style'] ?? null ) ? $node['attrs']['style'] : array();
			$level = 'core/heading' === $name ? ' h' . (int) ( $node['attrs']['level'] ?? 2 ) : '';
			foreach ( array( 'spacing.padding' => $style['spacing']['padding'] ?? null, 'typography.fontSize' => $style['typography']['fontSize'] ?? null, 'color.text' => $style['color']['text'] ?? null, 'color.background' => $style['color']['background'] ?? null ) as $what => $value ) {
				if ( null !== $value ) {
					$key            = $name . $level . '|' . $what . '|' . (string) json_encode( $value );
					$seen[ $key ] = ( $seen[ $key ] ?? 0 ) + 1;
				}
			}
			if ( is_array( $node['inner'] ?? null ) ) {
				self::count_styles( $node['inner'], $seen );
			}
		}
	}

	/** The style values repeated on many blocks: once in the global styles is better. */
	private static function repeated( array $seen ): array {
		$out = array();
		foreach ( $seen as $key => $count ) {
			if ( $count >= self::REPEATED ) {
				list( $block, $what, $value ) = explode( '|', $key, 3 );
				$out[]                         = 'The same ' . $what . ' ' . $value . ' is on ' . $count . ' ' . $block . ' blocks. If this page is part of a site, set it once in the global styles (synenia/update-global-styles with merge true) or in a block style (synenia/set-block-style), after the user\'s yes, and remove it from the blocks.';
			}
		}
		return $out;
	}

	private static function sizes( array $attrs, string $path ): array {
		$style = is_array( $attrs['style'] ?? null ) ? $attrs['style'] : array();
		$out   = array();
		$font  = self::px( $style['typography']['fontSize'] ?? null );
		if ( $font >= self::FONT_PX ) {
			$out[] = $path . ': font size ' . $font . 'px stays the same on phones. Use a fluid value, e.g. "clamp(' . (int) round( $font * 0.65 ) . 'px, 5vw, ' . $font . 'px)", or a font size of the theme.';
		} elseif ( $font >= self::MID_FONT_PX ) {
			$out[] = $path . ': font size ' . $font . 'px stays the same on phones, where it looks large next to the text. Use a font size of the theme (fontSize, often fluid) or a fluid value, e.g. "clamp(' . max( 16, (int) round( $font * 0.85 ) ) . 'px, 2.5vw, ' . $font . 'px)".';
		}
		$big = 0;
		foreach ( array( 'padding', 'margin' ) as $box ) {
			foreach ( (array) ( $style['spacing'][ $box ] ?? array() ) as $value ) {
				$big = max( $big, self::px( $value ) );
			}
		}
		if ( $big >= self::SPACE_PX ) {
			$out[] = $path . ': spacing of ' . $big . 'px stays the same on phones. Use a fluid value, e.g. "clamp(' . (int) round( $big / 2 ) . 'px, 8vw, ' . $big . 'px)", or a spacing size of the theme.';
		}
		return $out;
	}

	/** An image that is not a file of the media library (no id): it depends on another site and has no smaller sizes. */
	private static function image( string $name, array $attrs, string $path ): array {
		if ( ! ( 'core/image' === $name || ( 'core/cover' === $name && ! empty( $attrs['url'] ) ) ) || ! empty( $attrs['id'] ) ) {
			return array();
		}
		return array( $path . ': the image is not in the media library of this site. Download it, upload it with synenia/upload-media and use the id and url it returns.' );
	}

	/** An HTML block with a drawing (#24): the editor cannot change it; an icon of the library or an image can. */
	private static function svg( string $name, array $attrs, string $path ): array {
		if ( 'core/html' !== $name || false === stripos( (string) ( $attrs['content'] ?? '' ), '<svg' ) ) {
			return array();
		}
		return array( $path . ': an SVG in an HTML block is edited only as code. For a common icon use core/icon (e.g. "icon": "core/arrow-right"); for a drawing of your own an SVG image from the media library (synenia/upload-media, if the site accepts SVG). Keep the SVG clean: no script, no on… attributes.' );
	}

	/** From this width in px up, a column fixed in px squeezes the other columns on a tablet. */
	const COLUMN_PX = 360;

	/** Columns stay side by side down to 782px: a wide column fixed in px leaves little to the others. */
	private static function column( string $name, array $attrs, string $path ): array {
		$width = self::px( $attrs['width'] ?? null );
		if ( 'core/column' !== $name || $width < self::COLUMN_PX ) {
			return array();
		}
		return array( $path . ': a column fixed at ' . $width . 'px leaves little room to the others on tablets (columns stack only below 782px). Give the columns percentages, e.g. "48%".' );
	}

	/** A plain size in px as a number; 0 for anything else (clamp(), rem, presets). */
	private static function px( $value ): int {
		return is_string( $value ) && preg_match( '/^\s*(\d+(?:\.\d+)?)px\s*$/', $value, $m ) ? (int) round( (float) $m[1] ) : 0;
	}
}
