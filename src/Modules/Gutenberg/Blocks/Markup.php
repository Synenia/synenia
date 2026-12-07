<?php
/**
 * Writes the block markup of a list of nodes {name, attrs, inner}, the way the block editor of
 * WordPress 7.1 saves it: the comment with the attributes that do not live in the HTML, the HTML of
 * the block (Templates) and the blocks inside it. Pure: the registration of the blocks comes in.
 */

namespace Synenia\Modules\Gutenberg\Blocks;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

final class Markup {

	/**
	 * @param array[] $nodes      Nodes {name, attrs, inner}, already checked (Spec::check()).
	 * @param array   $registered Block name => attributes, as WordPress registers them.
	 */
	public static function serialize( array $nodes, array $registered ): string {
		$out = array();
		foreach ( $nodes as $node ) {
			$out[] = self::block( $node, $registered );
		}
		return implode( "\n\n", $out );
	}

	private static function block( array $node, array $registered ): string {
		$name    = (string) $node['name'];
		$attrs   = (array) ( $node['attrs'] ?? array() );
		// #24: the editor marks an overlay colour chosen for a cover; written at once, the page does not change on the first save.
		if ( 'core/cover' === $name && ( isset( $attrs['overlayColor'] ) || isset( $attrs['customOverlayColor'] ) ) && ! isset( $attrs['isUserOverlayColor'] ) ) {
			$attrs['isUserOverlayColor'] = true;
		}
		$inner   = self::serialize( (array) ( $node['inner'] ?? array() ), $registered );
		$html    = Templates::html( $name, $attrs, $inner );
		$short   = 0 === strpos( $name, 'core/' ) ? substr( $name, 5 ) : $name;
		$comment = self::comment_attrs( self::comment_attrs_of( $name, $attrs, (array) ( $registered[ $name ] ?? array() ) ) );
		$open    = '<!-- wp:' . $short . ( '' !== $comment ? ' ' . $comment : '' );
		if ( '' === $html ) {
			return $open . ' /-->';
		}
		return $open . " -->\n" . $html . "\n<!-- /wp:" . $short . ' -->';
	}

	/**
	 * The attributes that go in the comment, in the order of the registration: those that do not
	 * come from the HTML (no "source") and differ from their default.
	 *
	 * @param array $definition Attributes of the block as registered.
	 */
	public static function comment_attrs_of( string $name, array $attrs, array $definition ): array {
		$out = array();
		foreach ( $definition as $key => $def ) {
			if ( ! array_key_exists( $key, $attrs ) || isset( $def['source'] ) ) {
				continue;
			}
			// WordPress 7.1 keeps the markup of the HTML block between the comments, not as an attribute.
			if ( 'core/html' === $name && 'content' === $key ) {
				continue;
			}
			if ( array_key_exists( 'default', (array) $def ) && $def['default'] === $attrs[ $key ] ) {
				continue;
			}
			$out[ $key ] = $attrs[ $key ];
		}
		return $out;
	}

	/** JSON of the comment, encoded like serialize_block_attributes() of WordPress. */
	public static function comment_attrs( array $attrs ): string {
		if ( ! $attrs ) {
			return '';
		}
		$json = (string) json_encode( $attrs, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE );
		return str_replace( array( '--', '<', '>', '&', '\\"' ), array( '\\u002d\\u002d', '\\u003c', '\\u003e', '\\u0026', '\\u0022' ), $json );
	}

	/**
	 * Rich text written as the editor writes it: the text between the tags with its entities
	 * decoded, then & and < escaped; the tags Spec allows as they are. Any other < (1 < 2, <?php,
	 * <!x>) is text.
	 */
	public static function rich_text( string $html ): string {
		// A ">" inside quotes does not end the tag (as Spec::opening_tags() reads it).
		$tags  = '#(</?(?:' . implode( '|', Spec::INLINE_TAGS ) . ')\b(?:"[^"]*"|\'[^\']*\'|[^"\'>])*>)#i';
		$parts = preg_split( $tags, $html, -1, PREG_SPLIT_DELIM_CAPTURE );
		$out   = '';
		foreach ( (array) $parts as $i => $part ) {
			if ( 1 === $i % 2 ) {
				$out .= $part;
				continue;
			}
			$text = html_entity_decode( (string) $part, ENT_QUOTES | ENT_HTML5, 'UTF-8' );
			// The editor writes the no-break space as &nbsp; and > as &gt; when it reads a saved page back (PR #11).
			$out .= str_replace( array( '&', '<', '>', "\u{00A0}" ), array( '&amp;', '&lt;', '&gt;', '&nbsp;' ), $text );
		}
		return $out;
	}

	/** An attribute value as the editor writes it: & not starting an entity and " escaped. */
	public static function attr( string $value ): string {
		$value = (string) preg_replace( '/&(?!([a-z0-9]+|#[0-9]+|#x[a-f0-9]+);)/i', '&amp;', $value );
		// < and > as the editor writes them: a block delimiter in an alt or a title opens no block (reopened #2).
		return str_replace( array( '"', '<', '>' ), array( '&quot;', '&lt;', '&gt;' ), $value );
	}

	/**
	 * An opening tag with its attributes in the given order; null and empty values are left out.
	 *
	 * @param array<string, ?string> $props
	 */
	public static function open( string $tag, array $props ): string {
		$out = '<' . $tag;
		foreach ( $props as $key => $value ) {
			if ( null === $value || '' === $value ) {
				continue;
			}
			$out .= ' ' . $key . '="' . self::attr( (string) $value ) . '"';
		}
		return $out . '>';
	}

	/** Class list without empty entries. */
	public static function classes( array $list ): string {
		return implode( ' ', array_filter( array_map( 'strval', $list ), static fn( string $c ): bool => '' !== $c ) );
	}
}
