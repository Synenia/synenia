<?php
/**
 * Renders one page of this site over HTTP and reads what a visitor (or a search engine) sees.
 *
 * `parse()` is pure (no WordPress functions) so it runs in the unit tests; `fetch()` does the request.
 */

namespace Synenia\Modules\Content;

use Synenia\Kernel\Host;
use WP_Error;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

final class Page_Reader {

	/** Bytes of HTML considered. */
	const MAX_HTML = 2097152;

	/** Characters of visible text returned when asked. */
	const MAX_TEXT = 4000;

	const MAX_HEADINGS = 60;

	const MAX_ALT_SAMPLE = 20;

	const MAX_REDIRECTS = 3;

	/** Characters kept of each string read from the page. */
	const MAX_FIELD = 300;

	/** Response headers that tell whether a cache served the page. */
	const CACHE_HEADERS = array( 'x-cache', 'cf-cache-status', 'x-litespeed-cache', 'age' );

	/** Elements that end a line of text: a space follows them so that words do not stick together. */
	const BLOCK_TAGS = array( 'p', 'div', 'h1', 'h2', 'h3', 'h4', 'h5', 'h6', 'li', 'br', 'td', 'th', 'tr', 'section', 'article', 'header', 'footer', 'blockquote', 'ul', 'ol', 'table', 'figcaption', 'main', 'nav', 'aside', 'form' );

	/**
	 * Reads an HTML page. Never fails: broken HTML or an empty string give empty fields.
	 *
	 * @param string   $html      Page HTML (only the first 2 MB are read).
	 * @param string   $page_url  Address the page was fetched from.
	 * @param string   $site_host Host of this site, to tell internal links from external ones.
	 * @param string[] $find      Strings to look for (case-insensitive).
	 * @param bool     $text      Whether to add the visible text (first 4000 characters).
	 * @param bool     $in_html   Look for $find in the whole HTML (scripts, attributes) instead of the visible text.
	 */
	public static function parse( string $html, string $page_url, string $site_host, array $find = array(), bool $text = false, bool $in_html = false ): array {
		$out = array(
			'title'            => '',
			'meta_description' => '',
			'robots'           => '',
			'canonical'        => '',
			'lang'             => '',
			'og'               => array(
				'title'       => '',
				'description' => '',
				'image'       => '',
			),
			'h1'               => array(),
			'headings'         => array(),
			'images'           => array(
				'total'              => 0,
				'without_alt'        => 0,
				'without_alt_sample' => array(),
			),
			'links'            => array(
				'internal' => 0,
				'external' => 0,
			),
			'json_ld'          => array(),
			'word_count'       => 0,
		);
		if ( $find ) {
			$out['found'] = array();
			foreach ( $find as $needle ) {
				$out['found'][ (string) $needle ] = false;
			}
		}
		if ( $text ) {
			$out['text'] = '';
		}

		$html = mb_strcut( $html, 0, self::MAX_HTML, 'UTF-8' );
		if ( '' === trim( $html ) ) {
			return $out;
		}

		$previous = libxml_use_internal_errors( true );
		$doc      = new \DOMDocument();
		$loaded   = $doc->loadHTML( '<?xml encoding="UTF-8">' . $html, LIBXML_NOERROR | LIBXML_NOWARNING | LIBXML_NONET );
		libxml_clear_errors();
		libxml_use_internal_errors( $previous );
		if ( ! $loaded ) {
			return $out;
		}
		$xpath = new \DOMXPath( $doc );

		$out['title'] = self::cut( self::clean( (string) $xpath->evaluate( 'string(//title[1])' ) ) );
		$out['lang']  = trim( (string) $xpath->evaluate( 'string(//html[1]/@lang)' ) );

		$out['meta_description'] = self::meta( $xpath, 'name', 'description' );
		$out['robots']           = self::meta( $xpath, 'name', 'robots' );
		$out['og']               = array(
			'title'       => self::meta( $xpath, 'property', 'og:title' ),
			'description' => self::meta( $xpath, 'property', 'og:description' ),
			'image'       => self::meta( $xpath, 'property', 'og:image' ),
		);
		foreach ( $xpath->query( '//link[@href]' ) as $link ) {
			if ( ! $link instanceof \DOMElement ) {
				continue;
			}
			$rels = preg_split( '/\s+/', strtolower( trim( $link->getAttribute( 'rel' ) ) ) );
			if ( in_array( 'canonical', (array) $rels, true ) ) {
				$out['canonical'] = self::cut( trim( $link->getAttribute( 'href' ) ) );
				break;
			}
		}

		foreach ( $xpath->query( '//h1|//h2|//h3|//h4|//h5|//h6' ) as $heading ) {
			$level = (int) substr( $heading->nodeName, 1 );
			$label = self::cut( self::clean( $heading->textContent ) );
			if ( 1 === $level && count( $out['h1'] ) < self::MAX_HEADINGS ) {
				$out['h1'][] = $label;
			}
			if ( count( $out['headings'] ) < self::MAX_HEADINGS ) {
				$out['headings'][] = array(
					'level' => $level,
					'text'  => $label,
				);
			}
		}

		foreach ( $xpath->query( '//img' ) as $image ) {
			if ( ! $image instanceof \DOMElement ) {
				continue;
			}
			++$out['images']['total'];
			if ( ! $image->hasAttribute( 'alt' ) ) { // alt="" is a decorative image: present.
				++$out['images']['without_alt'];
				if ( count( $out['images']['without_alt_sample'] ) < self::MAX_ALT_SAMPLE ) {
					$out['images']['without_alt_sample'][] = self::cut( trim( $image->getAttribute( 'src' ) ) );
				}
			}
		}

		$site_host = Host::normalize( $site_host );
		$jumps = array();
		foreach ( $xpath->query( '//a[@href]' ) as $anchor ) {
			if ( ! $anchor instanceof \DOMElement ) {
				continue;
			}
			$href = trim( $anchor->getAttribute( 'href' ) );
			$kind = self::link_kind( $href, $site_host );
			if ( null !== $kind ) {
				++$out['links'][ $kind ];
			}
			// A link to a point of this page: #name with a name that can be an id.
			if ( preg_match( '/^#([A-Za-z][\w-]{0,63})$/', $href, $m ) ) {
				$jumps[ $m[1] ] = true;
			}
		}
		// In-page links and the ones whose target is not in the page: on a landing page a button
		// that points to a missing anchor does nothing.
		$out['anchors'] = array(
			'linked'  => array_slice( array_keys( $jumps ), 0, 30 ),
			'missing' => array(),
		);
		foreach ( $out['anchors']['linked'] as $name ) {
			if ( 0 === $xpath->query( '//*[@id="' . $name . '"]|//a[@name="' . $name . '"]' )->length ) {
				$out['anchors']['missing'][] = $name;
			}
		}

		$out['json_ld'] = self::json_ld_types( $xpath );

		$visible            = self::visible_text( $doc, $xpath );
		$out['word_count']  = '' === $visible ? 0 : count( preg_split( '/\s+/u', $visible ) );
		foreach ( $find as $needle ) {
			$needle = (string) $needle;
			if ( '' !== $needle ) {
				$out['found'][ $needle ] = false !== mb_stripos( $in_html ? $html : $visible, $needle );
			}
		}
		if ( $text ) {
			$out['text'] = mb_substr( $visible, 0, self::MAX_TEXT );
		}
		return $out;
	}

	/**
	 * Requests a page of this site. Redirects are followed by hand (3 at most) and only when they stay
	 * on the site's host: a redirect to another host is not requested and ends up in `redirects`.
	 *
	 * @return array{status: int, url: string, redirects: array, headers: array, body: string, time_ms: int}|WP_Error
	 */
	public static function fetch( string $url, string $site_host, ?int $site_port = null, array $send = array() ) {
		$site_host = Host::normalize( $site_host );
		$start     = microtime( true );
		$redirects = array();
		$current   = $url;

		for ( $hop = 0; ; $hop++ ) {
			if ( ! self::same_site( $current, $site_host, $site_port ) ) {
				return new WP_Error( 'synenia_bad_input', 'Only pages of this site can be rendered.' );
			}
			$response = wp_remote_get(
				$current,
				array(
					'timeout'             => 15,
					'redirection'         => 0,
					'sslverify'           => false,
					'limit_response_size' => self::MAX_HTML,
					'headers'             => array( 'Cache-Control' => 'no-cache' ) + $send,
				)
			);
			if ( is_wp_error( $response ) ) {
				return new WP_Error( 'synenia_render_failed', $response->get_error_message() );
			}
			$status   = (int) wp_remote_retrieve_response_code( $response );
			$location = wp_remote_retrieve_header( $response, 'location' );
			if ( is_array( $location ) ) { // A repeated header comes back as a list: the first one counts.
				$location = reset( $location );
			}
			$location = (string) $location;

			if ( $status >= 300 && $status < 400 && '' !== $location ) {
				$target      = self::resolve( $location, $current );
				$redirects[] = array(
					'status' => $status,
					'to'     => $target,
				);
				if ( $hop < self::MAX_REDIRECTS && self::same_site( $target, $site_host, $site_port ) ) {
					$current = $target;
					continue;
				}
			}

			$headers = array();
			foreach ( array_merge( self::CACHE_HEADERS, array( 'content-type', 'x-synenia-snippets-test' ) ) as $name ) {
				$value = wp_remote_retrieve_header( $response, $name );
				if ( is_array( $value ) ) {
					$value = implode( ', ', $value );
				}
				if ( '' !== (string) $value ) {
					$headers[ $name ] = (string) $value;
				}
			}
			return array(
				'status'    => $status,
				'url'       => $current,
				'redirects' => $redirects,
				'headers'   => $headers,
				'body'      => (string) wp_remote_retrieve_body( $response ),
				'time_ms'   => (int) round( ( microtime( true ) - $start ) * 1000 ),
			);
		}
	}

	/**
	 * True when the address is http(s) on the site's host and port (no port, or the site's own).
	 * Addresses with user info, backslashes or control characters are never the site's.
	 */
	public static function same_site( string $url, string $site_host, ?int $site_port = null ): bool {
		if ( preg_match( '/[\\\\\x00-\x1f\x7f]/', $url ) || preg_match( '#^[a-z][a-z0-9+.-]*://[^/?\#]*@#i', $url ) ) {
			return false;
		}
		$parts = wp_parse_url( $url );
		if ( ! is_array( $parts ) || empty( $parts['host'] ) || ! in_array( strtolower( (string) ( $parts['scheme'] ?? '' ) ), array( 'http', 'https' ), true ) ) {
			return false;
		}
		if ( isset( $parts['port'] ) && (int) $parts['port'] !== (int) $site_port ) {
			return false;
		}
		return Host::normalize( (string) $parts['host'] ) === Host::normalize( $site_host );
	}

	/** Absolute address of a Location header, relative to the address that answered. */
	private static function resolve( string $location, string $base ): string {
		if ( preg_match( '#^[a-z][a-z0-9+.-]*://#i', $location ) ) {
			return $location;
		}
		$parts  = wp_parse_url( $base );
		$scheme = (string) ( $parts['scheme'] ?? 'https' );
		if ( 0 === strpos( $location, '//' ) ) {
			return $scheme . ':' . $location;
		}
		$origin = $scheme . '://' . (string) ( $parts['host'] ?? '' ) . ( isset( $parts['port'] ) ? ':' . $parts['port'] : '' );
		if ( 0 === strpos( $location, '/' ) ) {
			return $origin . $location;
		}
		$dir = (string) preg_replace( '#[^/]*$#', '', (string) ( $parts['path'] ?? '/' ) );
		return $origin . ( '' === $dir ? '/' : $dir ) . $location;
	}

	private static function cut( string $value ): string {
		return mb_substr( $value, 0, self::MAX_FIELD );
	}

	private static function clean( string $value ): string {
		return trim( (string) preg_replace( '/\s+/u', ' ', $value ) );
	}

	private static function meta( \DOMXPath $xpath, string $attribute, string $key ): string {
		foreach ( $xpath->query( '//meta[@content]' ) as $meta ) {
			if ( ! $meta instanceof \DOMElement ) {
				continue;
			}
			if ( strtolower( trim( $meta->getAttribute( $attribute ) ) ) === $key ) {
				return self::cut( trim( $meta->getAttribute( 'content' ) ) );
			}
		}
		return '';
	}

	/** 'internal', 'external', or null for anchors, mail, telephone and script links. */
	private static function link_kind( string $href, string $site_host ): ?string {
		if ( '' === $href || '#' === $href[0] || preg_match( '#^(mailto|tel|javascript|sms|data):#i', $href ) ) {
			return null;
		}
		if ( 0 === strpos( $href, '//' ) ) {
			$href = 'https:' . $href;
		}
		if ( ! preg_match( '#^[a-z][a-z0-9+.-]*://#i', $href ) ) {
			return 'internal'; // Relative address.
		}
		$host = wp_parse_url( $href, PHP_URL_HOST );
		if ( ! is_string( $host ) || '' === $host ) {
			return null;
		}
		return Host::normalize( $host ) === $site_host ? 'internal' : 'external';
	}

	/** @return string[] `@type` values of the JSON-LD blocks, without duplicates. */
	private static function json_ld_types( \DOMXPath $xpath ): array {
		$types = array();
		foreach ( $xpath->query( '//script[translate(@type,"ABCDEFGHIJKLMNOPQRSTUVWXYZ","abcdefghijklmnopqrstuvwxyz")="application/ld+json"]' ) as $script ) {
			$data = json_decode( $script->textContent, true );
			if ( is_array( $data ) ) {
				self::collect_types( $data, $types );
			}
		}
		return array_values( array_unique( $types ) );
	}

	private static function collect_types( array $node, array &$types ): void {
		if ( isset( $node['@type'] ) ) {
			foreach ( (array) $node['@type'] as $type ) {
				if ( is_string( $type ) && '' !== $type ) {
					$types[] = $type;
				}
			}
		}
		if ( isset( $node['@graph'] ) && is_array( $node['@graph'] ) ) {
			foreach ( $node['@graph'] as $item ) {
				if ( is_array( $item ) ) {
					self::collect_types( $item, $types );
				}
			}
		}
		if ( isset( $node[0] ) ) { // A list of nodes at the top level.
			foreach ( $node as $item ) {
				if ( is_array( $item ) ) {
					self::collect_types( $item, $types );
				}
			}
		}
	}

	/** Text of the page without scripts, styles and the like, with whitespace collapsed. */
	private static function visible_text( \DOMDocument $doc, \DOMXPath $xpath ): string {
		foreach ( $xpath->query( '//script|//style|//noscript|//template|//head' ) as $node ) {
			if ( $node->parentNode ) {
				$node->parentNode->removeChild( $node );
			}
		}
		foreach ( self::BLOCK_TAGS as $tag ) {
			$nodes = array();
			foreach ( $doc->getElementsByTagName( $tag ) as $node ) {
				$nodes[] = $node;
			}
			foreach ( $nodes as $node ) {
				if ( $node->parentNode ) {
					$node->parentNode->insertBefore( $doc->createTextNode( ' ' ), $node->nextSibling );
				}
			}
		}
		return self::clean( (string) $doc->textContent );
	}
}
