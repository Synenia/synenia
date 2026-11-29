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

	/** From this size in px up, a padding or a margin stays too big on a phone. */
	const SPACE_PX = 64;

	/** Most lines of advice in one result (then one that says how many more). */
	const MAX = 8;

	/**
	 * @param array[] $nodes Nodes {name, attrs, inner}, already checked.
	 * @return string[]
	 */
	public static function of( array $nodes ): array {
		$out = array();
		self::walk( $nodes, 'blocks', $out );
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
			$out   = array_merge( $out, self::grid( $attrs, $here ), self::sizes( $attrs, $here ), self::image( (string) ( $node['name'] ?? '' ), $attrs, $here ), self::column( (string) ( $node['name'] ?? '' ), $attrs, $here ) );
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

	private static function sizes( array $attrs, string $path ): array {
		$style = is_array( $attrs['style'] ?? null ) ? $attrs['style'] : array();
		$out   = array();
		$font  = self::px( $style['typography']['fontSize'] ?? null );
		if ( $font >= self::FONT_PX ) {
			$out[] = $path . ': font size ' . $font . 'px stays the same on phones. Use a fluid value, e.g. "clamp(' . (int) round( $font * 0.65 ) . 'px, 5vw, ' . $font . 'px)", or a font size of the theme.';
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
		if ( 'core/image' !== $name || ! empty( $attrs['id'] ) ) {
			return array();
		}
		return array( $path . ': the image is not in the media library of this site. Download it, upload it with synenia/upload-media and use the id and url it returns.' );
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
