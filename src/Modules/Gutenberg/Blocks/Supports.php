<?php
/**
 * The design attributes of the blocks (colors, gradients, spacing, typography, border, minimum
 * height): which ones each block takes, the values Synenia accepts, and the classes and inline style
 * the editor of WordPress 7.1 writes for them, in its order (tests/fixtures/gutenberg/editor/). Pure.
 */

namespace Synenia\Modules\Gutenberg\Blocks;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

final class Supports {

	/** Preset attributes (theme slugs) and the family each belongs to. */
	const PRESETS = array(
		'backgroundColor' => 'color.background',
		'textColor'       => 'color.text',
		'gradient'        => 'color.gradient',
		'fontSize'        => 'typography',
		'fontFamily'      => 'typography',
		'borderColor'     => 'border.color',
	);

	/** Keys of "style" Synenia writes, by group. */
	const STYLE = array(
		'color'      => array( 'text', 'background', 'gradient' ),
		'spacing'    => array( 'padding', 'margin', 'blockGap' ),
		'typography' => array( 'fontSize', 'fontStyle', 'fontWeight', 'letterSpacing', 'lineHeight', 'textTransform', 'textAlign' ),
		'border'     => array( 'color', 'style', 'width', 'radius', 'top', 'right', 'bottom', 'left' ),
		'dimensions' => array( 'minHeight', 'width' ),
		'shadow'     => array(),
	);

	/** Corners of a radius given one by one, in the order of the editor. */
	const CORNERS = array(
		'topLeft'     => 'top-left',
		'topRight'    => 'top-right',
		'bottomLeft'  => 'bottom-left',
		'bottomRight' => 'bottom-right',
	);

	/** Blocks that take a link colour (style.elements.link.color.text, #41). */
	const LINK_COLOR = array( 'core/group', 'core/columns', 'core/column', 'core/paragraph', 'core/heading', 'core/list' );

	/** Blocks whose text can be aligned (style.typography.textAlign), and the values the editor writes. */
	const TEXT_ALIGN        = array( 'core/paragraph', 'core/heading', 'core/button' );
	const TEXT_ALIGN_VALUES = array( 'left', 'center', 'right' );

	/** Groups of the inline style in the order of the editor (the button and the image have their own). */
	const ORDER = array( 'border', 'color', 'dimensions', 'spacing', 'typography', 'shadow' );

	/**
	 * What each block supports in WordPress 7.1: color parts, spacing parts (margin sides), typography,
	 * border parts (the sides take the same parts but radius), minimum height, shadow.
	 */
	const BLOCKS = array(
		'core/group'     => array( 'color' => array( 'text', 'background', 'gradient' ), 'spacing' => array( 'padding', 'margin', 'blockGap' ), 'margin' => array( 'top', 'bottom' ), 'typography' => true, 'border' => array( 'color', 'style', 'width', 'radius' ), 'dimensions' => true, 'shadow' => true ),
		'core/columns'   => array( 'color' => array( 'text', 'background', 'gradient' ), 'spacing' => array( 'padding', 'margin', 'blockGap' ), 'margin' => array( 'top', 'bottom' ), 'typography' => true, 'border' => array( 'color', 'style', 'width', 'radius' ), 'shadow' => true ),
		'core/column'    => array( 'color' => array( 'text', 'background', 'gradient' ), 'spacing' => array( 'padding', 'blockGap' ), 'typography' => true, 'border' => array( 'color', 'style', 'width', 'radius' ), 'shadow' => true ),
		'core/paragraph' => array( 'color' => array( 'text', 'background', 'gradient' ), 'spacing' => array( 'padding', 'margin' ), 'typography' => true, 'border' => array( 'color', 'style', 'width', 'radius' ) ),
		'core/heading'   => array( 'color' => array( 'text', 'background', 'gradient' ), 'spacing' => array( 'padding', 'margin' ), 'typography' => true, 'border' => array( 'color', 'style', 'width', 'radius' ) ),
		'core/buttons'   => array( 'color' => array( 'background', 'gradient' ), 'spacing' => array( 'padding', 'margin', 'blockGap' ), 'margin' => array( 'top', 'bottom' ), 'typography' => true, 'border' => array( 'color', 'style', 'width', 'radius' ) ),
		'core/button'    => array( 'color' => array( 'text', 'background', 'gradient' ), 'spacing' => array( 'padding' ), 'typography' => true, 'border' => array( 'color', 'style', 'width', 'radius' ), 'shadow' => true, 'dimensions' => array( 'width' ) ),
		'core/list'      => array( 'color' => array( 'text', 'background', 'gradient' ), 'spacing' => array( 'padding', 'margin' ), 'typography' => true, 'border' => array( 'color', 'style', 'width', 'radius' ) ),
		'core/list-item' => array( 'color' => array( 'text', 'background', 'gradient' ), 'spacing' => array( 'padding', 'margin' ), 'typography' => true, 'border' => array( 'color', 'style', 'width', 'radius' ) ),
		'core/image'     => array( 'color' => array(), 'spacing' => array( 'margin' ), 'typography' => false, 'border' => array( 'color', 'width', 'radius' ), 'shadow' => true ),
		// #24. The separator: background and gradient (the editor writes the colour as background and text); the
		// group: sticky position; navigation, links and icon are written only in the comment.
		'core/separator'          => array( 'color' => array( 'background', 'gradient' ), 'spacing' => array( 'margin' ), 'margin' => array( 'top', 'bottom' ) ),
		'core/navigation'         => array( 'spacing' => array( 'blockGap' ), 'typography' => true ),
		'core/navigation-link'    => array( 'typography' => true ),
		'core/navigation-submenu' => array( 'typography' => true ),
		'core/icon'               => array( 'color' => array( 'text', 'background' ), 'spacing' => array( 'padding', 'margin' ), 'border' => array( 'color', 'style', 'width', 'radius' ), 'dimensions' => array( 'width' ) ),
		'core/cover'              => array( 'color' => array( 'text' ), 'spacing' => array( 'padding', 'margin', 'blockGap' ), 'margin' => array( 'top', 'bottom' ), 'typography' => true, 'border' => array( 'color', 'style', 'width', 'radius' ), 'shadow' => true ),
	);

	/** Blocks with a sticky position (supports.position of WordPress 7.1: only the group). */
	const POSITION = array( 'core/group' );

	const SIDES = array( 'top', 'right', 'bottom', 'left' );

	/** Longest value of a style property. */
	const MAX_VALUE = 200;

	/** Attribute names of this file a block takes: presets it supports, and style. */
	public static function attributes( string $name ): array {
		if ( ! isset( self::BLOCKS[ $name ] ) ) {
			return array();
		}
		$out = array();
		foreach ( self::PRESETS as $key => $family ) {
			if ( self::takes( $name, $family ) ) {
				$out[] = $key;
			}
		}
		$out[] = 'style';
		return $out;
	}

	/** Whether a block takes a family like "color.text", "border.color", "typography". */
	private static function takes( string $name, string $family ): bool {
		$block            = self::BLOCKS[ $name ];
		[ $group, $part ] = array_pad( explode( '.', $family, 2 ), 2, null );
		if ( 'typography' === $group || 'shadow' === $group ) {
			return ! empty( $block[ $group ] );
		}
		// Dimensions: true is the minimum height (group); a list names the parts (#41: the width of a button).
		if ( 'dimensions' === $group ) {
			$dims = $block['dimensions'] ?? false;
			return true === $dims ? ( null === $part || 'minHeight' === $part ) : in_array( $part, (array) $dims, true );
		}
		$parts = (array) ( $block[ $group ] ?? array() );
		// A side of the border takes the parts of the whole border but the radius.
		if ( 'border' === $group && in_array( $part, self::SIDES, true ) ) {
			return (bool) array_intersect( $parts, array( 'color', 'style', 'width' ) );
		}
		return in_array( $part, $parts, true );
	}

	/** Why a preset or style value cannot be written, or null. */
	public static function check( string $name, string $key, $value, string $path ): ?string {
		if ( 'style' !== $key ) {
			return is_string( $value ) && preg_match( '/^[a-z0-9][a-z0-9-]*$/', $value ) ? null : $key . ' must be the slug of a theme preset (lowercase letters, digits and -).';
		}
		if ( ! is_array( $value ) || ( $value && array_values( $value ) === $value ) ) {
			return 'style must be an object.';
		}
		foreach ( $value as $group => $parts ) {
			if ( 'elements' === $group ) {
				$error = self::elements( $name, $parts );
				if ( null !== $error ) {
					return $error;
				}
				continue;
			}
			if ( 'shadow' === $group ) {
				$error = self::takes( $name, 'shadow' ) ? self::value( $parts, 'style.shadow' ) : $name . ' takes no style.shadow.';
				if ( null !== $error ) {
					return $error;
				}
				continue;
			}
			if ( 'position' === $group ) {
				$error = self::position( $name, $parts );
				if ( null !== $error ) {
					return $error;
				}
				continue;
			}
			$error = self::group( $name, (string) $group, $parts );
			if ( null !== $error ) {
				return $error;
			}
		}
		if ( isset( $value['color']['background'], $value['color']['gradient'] ) ) {
			return 'style.color takes background or gradient, not both.';
		}
		return null;
	}

	/** style.position (#24): sticky, with the distance from the top, on the group; the theme must allow it. */
	private static function position( string $name, $parts ): ?string {
		if ( ! in_array( $name, self::POSITION, true ) ) {
			return $name . ' takes no style.position (only core/group can be sticky).';
		}
		if ( ! is_array( $parts ) || 'sticky' !== ( $parts['type'] ?? null ) || array_diff( array_keys( $parts ), array( 'type', 'top' ) ) ) {
			return 'style.position takes {"type": "sticky", "top": "0px"}: only sticky, which WordPress writes when the theme allows it (settings.position.sticky).';
		}
		return isset( $parts['top'] ) ? self::value( $parts['top'], 'style.position.top' ) : null;
	}

	/** style.elements: only the colour of the links, on the blocks that take it (#41). */
	private static function elements( string $name, $parts ): ?string {
		if ( ! in_array( $name, self::LINK_COLOR, true ) ) {
			return $name . ' takes no style.elements.';
		}
		$text = is_array( $parts ) && array( 'link' ) === array_keys( $parts ) && is_array( $parts['link'] ) && array( 'color' ) === array_keys( $parts['link'] ) && is_array( $parts['link']['color'] ) && array( 'text' ) === array_keys( $parts['link']['color'] ) ? $parts['link']['color']['text'] : null;
		if ( null === $text ) {
			return 'style.elements takes only the colour of the links: {"link": {"color": {"text": "#ffffff"}}} (or "var:preset|color|base").';
		}
		return self::value( $text, 'style.elements.link.color.text' );
	}

	private static function group( string $name, string $group, $parts ): ?string {
		$block = self::BLOCKS[ $name ] + array( 'spacing' => array(), 'border' => array() );
		if ( ! isset( self::STYLE[ $group ] ) ) {
			return 'style.' . $group . ' is not supported yet by Synenia. Supported: ' . implode( ', ', array_keys( self::STYLE ) ) . ', position (group).';
		}
		if ( 'core/separator' === $name && 'color' === $group && is_array( $parts ) && isset( $parts['gradient'] ) ) {
			return 'style.color.gradient is not written by the editor on a separator: use gradient (a preset of the theme) or style.color.background.';
		}
		$allowed = array();
		foreach ( self::STYLE[ $group ] as $part ) {
			$family = 'typography' === $group ? $group : $group . '.' . $part;
			if ( 'shadow' === $group ) {
				continue;
			}
			if ( 'textAlign' === $part && ! in_array( $name, self::TEXT_ALIGN, true ) ) {
				continue;
			}
			if ( 'spacing' === $group ? in_array( $part, (array) $block['spacing'], true ) : self::takes( $name, $family ) ) {
				$allowed[] = $part;
			}
		}
		if ( ! $allowed ) {
			return $name . ' takes no style.' . $group . '.';
		}
		if ( ! is_array( $parts ) || array_values( $parts ) === $parts ) {
			return 'style.' . $group . ' must be an object.';
		}
		foreach ( $parts as $part => $value ) {
			$part = (string) $part;
			if ( ! in_array( $part, $allowed, true ) ) {
				return 'style.' . $group . '.' . $part . ' is not supported for ' . $name . '. It takes: ' . implode( ', ', $allowed ) . '.';
			}
			$where = 'style.' . $group . '.' . $part;
			if ( 'spacing' === $group && 'blockGap' !== $part ) {
				$sides = 'margin' === $part && isset( $block['margin'] ) ? $block['margin'] : self::SIDES;
				$error = self::sides( $value, $sides, $where );
			} elseif ( 'blockGap' === $part && is_array( $value ) ) {
				$error = self::sides( $value, array( 'top', 'left' ), $where );
			} elseif ( 'radius' === $part && is_array( $value ) ) {
				$error = self::sides( $value, array_keys( self::CORNERS ), $where );
			} elseif ( 'textAlign' === $part ) {
				$error = in_array( $value, self::TEXT_ALIGN_VALUES, true ) ? null : $where . ' must be one of: ' . implode( ', ', self::TEXT_ALIGN_VALUES ) . '.';
			} elseif ( in_array( $part, self::SIDES, true ) ) {
				$error = self::sides( $value, array_values( array_intersect( array( 'color', 'style', 'width' ), (array) $block['border'] ) ), $where );
			} else {
				$error = self::value( $value, $where );
			}
			if ( null !== $error ) {
				return $error;
			}
		}
		return null;
	}

	private static function sides( $value, array $sides, string $where ): ?string {
		if ( ! is_array( $value ) || ! $value || array_values( $value ) === $value ) {
			return $where . ' must be an object with the sides: ' . implode( ', ', $sides ) . '.';
		}
		foreach ( $value as $side => $one ) {
			if ( ! in_array( (string) $side, $sides, true ) ) {
				return $where . ' takes only the sides: ' . implode( ', ', $sides ) . '.';
			}
			$error = self::value( $one, $where . '.' . $side );
			if ( null !== $error ) {
				return $error;
			}
		}
		return null;
	}

	/** A CSS value that cannot leave its property: no ; { } < > " \, no url(, expression( or @. */
	public static function value( $value, string $where ): ?string {
		if ( ! is_string( $value ) || '' === trim( $value ) ) {
			return $where . ' must be a text value, e.g. "16px", "#2B2780" or "var:preset|color|accent-1".';
		}
		if ( strlen( $value ) > self::MAX_VALUE || preg_match( '/[;{}<>"\\\\@\x00-\x1f]|url\s*\(|expression\s*\(|\/\*/i', $value ) ) {
			return $where . ' is not a plain CSS value (no ; { } < > " \\ @, url( or comments, at most ' . self::MAX_VALUE . ' characters).';
		}
		// #24: a function such as clamp( must close, or the browser drops the whole value.
		$depth = 0;
		foreach ( str_split( $value ) as $char ) {
			$depth += '(' === $char ? 1 : ( ')' === $char ? -1 : 0 );
			if ( $depth < 0 ) {
				break;
			}
		}
		if ( 0 !== $depth ) {
			return $where . ' has parentheses that do not close, e.g. "clamp(18px, 4vw, 24px)".';
		}
		return null;
	}

	/** "var:preset|color|accent-1" as the editor writes it in CSS. */
	public static function css_value( string $value ): string {
		if ( 0 === strpos( $value, 'var:' ) ) {
			return 'var(--wp--' . str_replace( '|', '--', substr( $value, 4 ) ) . ')';
		}
		return $value;
	}

	/**
	 * Classes of the design attributes, in the order of the editor: border, color, typography.
	 *
	 * @param string[] $only Groups to write ("border", "color", "typography"); all when empty.
	 */
	public static function classes( array $attrs, array $only = array() ): array {
		$style = (array) ( $attrs['style'] ?? array() );
		$want  = static fn( string $g ): bool => ! $only || in_array( $g, $only, true );
		$out   = array();
		if ( $want( 'border' ) && ( isset( $attrs['borderColor'] ) || isset( $style['border']['color'] ) ) ) {
			$out[] = 'has-border-color';
			$out[] = isset( $attrs['borderColor'] ) ? 'has-' . $attrs['borderColor'] . '-border-color' : '';
		}
		if ( $want( 'color' ) ) {
			$gradient = isset( $attrs['gradient'] ) || isset( $style['color']['gradient'] );
			$out[]    = isset( $attrs['textColor'] ) ? 'has-' . $attrs['textColor'] . '-color' : '';
			$out[]    = isset( $attrs['gradient'] ) ? 'has-' . $attrs['gradient'] . '-gradient-background' : '';
			$out[]    = isset( $attrs['backgroundColor'] ) && ! $gradient ? 'has-' . $attrs['backgroundColor'] . '-background-color' : '';
			$out[]    = isset( $attrs['textColor'] ) || isset( $style['color']['text'] ) ? 'has-text-color' : '';
			$out[]    = $gradient || isset( $attrs['backgroundColor'] ) || isset( $style['color']['background'] ) ? 'has-background' : '';
			$out[]    = isset( $style['elements']['link']['color']['text'] ) ? 'has-link-color' : '';
		}
		if ( $want( 'typography' ) ) {
			$out[] = isset( $attrs['fontFamily'] ) ? 'has-' . $attrs['fontFamily'] . '-font-family' : '';
			// The button writes the text alignment among the typography classes; paragraph and heading
			// write it next to their own class (Templates, text_align()).
			$out[] = in_array( 'typography', $only, true ) ? self::text_align( $attrs ) : '';
			$out[] = isset( $attrs['fontSize'] ) ? 'has-' . $attrs['fontSize'] . '-font-size' : '';
		}
		return array_values( array_filter( $out, static fn( string $c ): bool => '' !== $c ) );
	}

	/**
	 * Inline style of the design attributes, by group in the order given: by default the order of the
	 * editor (border, color, dimensions, spacing, typography, shadow).
	 *
	 * @param string[] $groups Groups to write, in this order.
	 */
	public static function style( array $attrs, array $groups = self::ORDER ): string {
		$style = (array) ( $attrs['style'] ?? array() );
		$rules = array();
		foreach ( $groups as $group ) {
			$rules += self::rules( $group, $style );
		}
		return self::css( $rules );
	}

	/** The class of the text alignment, '' when there is none. */
	public static function text_align( array $attrs ): string {
		$align = $attrs['style']['typography']['textAlign'] ?? '';
		return is_string( $align ) && '' !== $align ? 'has-text-align-' . $align : '';
	}

	/** CSS property => value of one group of the style. */
	private static function rules( string $group, array $style ): array {
		$rules = array();
		switch ( $group ) {
			case 'border':
				$border = (array) ( $style['border'] ?? array() );
				foreach ( array( 'color', 'style', 'width' ) as $part ) {
					$rules[ 'border-' . $part ] = $border[ $part ] ?? null;
				}
				$radius = $border['radius'] ?? null;
				if ( is_array( $radius ) ) {
					foreach ( self::CORNERS as $key => $corner ) {
						$rules[ 'border-' . $corner . '-radius' ] = $radius[ $key ] ?? null;
					}
				} else {
					$rules['border-radius'] = $radius;
				}
				foreach ( self::SIDES as $side ) {
					foreach ( array( 'color', 'style', 'width' ) as $part ) {
						$rules[ 'border-' . $side . '-' . $part ] = $border[ $side ][ $part ] ?? null;
					}
				}
				break;
			case 'color':
				$color                     = (array) ( $style['color'] ?? array() );
				$rules['color']            = $color['text'] ?? null;
				$rules['background']       = $color['gradient'] ?? null;
				$rules['background-color'] = $color['background'] ?? null;
				break;
			case 'dimensions':
				$rules['min-height'] = $style['dimensions']['minHeight'] ?? null;
				break;
			case 'spacing':
				foreach ( array( 'margin', 'padding' ) as $box ) {
					foreach ( self::SIDES as $side ) {
						$rules[ $box . '-' . $side ] = $style['spacing'][ $box ][ $side ] ?? null;
					}
				}
				break;
			case 'typography':
				$type = (array) ( $style['typography'] ?? array() );
				foreach ( array( 'fontSize' => 'font-size', 'fontStyle' => 'font-style', 'fontWeight' => 'font-weight', 'letterSpacing' => 'letter-spacing', 'lineHeight' => 'line-height', 'textTransform' => 'text-transform' ) as $key => $prop ) {
					$rules[ $prop ] = $type[ $key ] ?? null;
				}
				break;
			case 'shadow':
				$rules['box-shadow'] = $style['shadow'] ?? null;
				break;
		}
		return $rules;
	}

	/** "a:b;c:d" from property => value, leaving out null. */
	public static function css( array $rules ): string {
		$out = array();
		foreach ( $rules as $prop => $value ) {
			if ( null !== $value && '' !== $value ) {
				$out[] = $prop . ':' . self::css_value( (string) $value );
			}
		}
		return implode( ';', $out );
	}

	/** Whether the image has a border of its own (the figure gets has-custom-border). */
	public static function has_border( array $attrs ): bool {
		return isset( $attrs['borderColor'] ) || ! empty( $attrs['style']['border'] );
	}
}
