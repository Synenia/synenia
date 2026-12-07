<?php
/**
 * Scripts in what the AI writes: a script tag, an attribute on… (onclick, onload…), a
 * javascript: address (also in the animation attributes of SVG: values, to, from). In the Base
 * the AI writes no script anywhere: in content, drafts and templates (update-content,
 * create-draft, update-template: content, title, excerpt), in the options that become HTML on the
 * pages (widgets) and in the abilities of other plugins reached through execute-ability (the HTML
 * widget of Elementor and of every other builder). A block of HTML with a script is a JavaScript
 * editor by another door. Synenia Pro lets them through (Extension::ALLOW_SCRIPTS).
 *
 * Two readings, and a script found by either one refuses: the HTML API of WordPress
 * (WP_HTML_Tag_Processor, as a browser reads the tags) and patterns on the text with its
 * entities decoded, which also see what the API reads as text (inside noscript, for example).
 */

namespace Synenia\Safety;

use WP_Error;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

final class Script_Guard {

	/** Attributes that hold an address a browser may follow, load or set (the last three: SVG animation). */
	const URL_ATTRIBUTES = array( 'href', 'src', 'action', 'formaction', 'xlink:href', 'data', 'srcdoc', 'values', 'to', 'from' );

	/** Most strings and depth read in a nested value: beyond them the value is refused, not passed. */
	const MAX_STRINGS = 20000;
	const MAX_DEPTH   = 48;

	/** What found_in() says of a value too large or too deep to read whole. */
	const TOO_LARGE = 'a value too large or too deeply nested to check for scripts';

	/** What makes this markup run a script, in plain words, or null when nothing does. */
	public static function found( string $html ): ?string {
		if ( '' === trim( $html ) || ( false === strpos( $html, '<' ) && false === strpos( $html, '&' ) ) ) {
			return null; // No tag, and no entity that could become one: nothing a browser reads as markup.
		}
		$by_api = class_exists( '\WP_HTML_Tag_Processor' ) ? self::found_by_api( $html ) : null;
		return $by_api ?? self::found_by_patterns( $html );
	}

	/** The reading of the HTML API of WordPress. Null without the API or when it finds nothing. */
	public static function found_by_api( string $html ): ?string {
		if ( ! class_exists( '\WP_HTML_Tag_Processor' ) ) {
			return null;
		}
		$tags = new \WP_HTML_Tag_Processor( $html );
		while ( $tags->next_tag() ) {
			$name = strtolower( (string) $tags->get_tag() );
			if ( 'script' === $name || 1 === preg_match( '/:script$/', $name ) ) { // With a namespace prefix too (reopened #33).
				return 'a script tag';
			}
			foreach ( (array) $tags->get_attribute_names_with_prefix( 'on' ) as $attribute ) {
				return 'the attribute ' . strtolower( (string) $attribute ) . ' on <' . $name . '>';
			}
			foreach ( self::URL_ATTRIBUTES as $attribute ) {
				$value = $tags->get_attribute( $attribute );
				if ( ! is_string( $value ) ) {
					continue;
				}
				if ( 'srcdoc' === $attribute ) {
					if ( null !== self::found( $value ) ) {
						return 'a script inside srcdoc of <' . $name . '>';
					}
					continue;
				}
				foreach ( explode( ';', $value ) as $one ) { // values="a;b" of an SVG animation.
					if ( self::is_script_url( $one ) ) {
						return 'a javascript: address in ' . $attribute . ' of <' . $name . '>';
					}
				}
			}
		}
		return null;
	}

	/** The reading by patterns, stricter (it may refuse text that only looks like a script). Pure. */
	public static function found_by_patterns( string $html ): ?string {
		$text = html_entity_decode( $html, ENT_QUOTES | ENT_HTML5, 'UTF-8' );
		if ( preg_match( '/<\s*(?:[^\s<>\/!?:]+:)?script\b/iu', $text ) ) {
			return 'a script tag';
		}
		if ( preg_match( '/<[a-z][^>]*?[\s\/"\']on[a-z0-9_-]+\s*=/i', $text ) ) {
			return 'an attribute on…';
		}
		if ( preg_match( '/\b(?:href|src|action|formaction|data|xlink:href|values|to|from)\s*=\s*["\']?[^"\'>]*?(?:j[\s\x00]*a[\s\x00]*v[\s\x00]*a[\s\x00]*s[\s\x00]*c[\s\x00]*r[\s\x00]*i[\s\x00]*p[\s\x00]*t|vbscript)\s*:/i', $text ) ) {
			return 'a javascript: address';
		}
		return null;
	}

	/** Whether an address runs a script when followed (javascript:, vbscript:, data:text/html, also with spaces or control characters in it). Pure. */
	public static function is_script_url( string $url ): bool {
		$plain = strtolower( (string) preg_replace( '/[\x00-\x20]+/', '', html_entity_decode( $url, ENT_QUOTES | ENT_HTML5, 'UTF-8' ) ) );
		return 0 === strpos( $plain, 'javascript:' ) || 0 === strpos( $plain, 'vbscript:' ) || 0 === strpos( $plain, 'data:text/html' );
	}

	/**
	 * A script in any string of a value: arrays, objects, serialized PHP and JSON inside a string
	 * are read too. Null when there is none.
	 *
	 * @param mixed $value The value.
	 */
	public static function found_in( $value ): ?string {
		$count = 0;
		return self::walk( $value, 0, $count );
	}

	/**
	 * @param mixed $value The value.
	 */
	private static function walk( $value, int $depth, int &$count ): ?string {
		if ( $depth > self::MAX_DEPTH || $count > self::MAX_STRINGS ) {
			return self::TOO_LARGE; // Not read is not clean.
		}
		if ( is_object( $value ) ) {
			$value = get_object_vars( $value );
		}
		if ( is_array( $value ) ) {
			foreach ( $value as $key => $item ) {
				$found = self::walk( $key, $depth + 1, $count ) ?? self::walk( $item, $depth + 1, $count );
				if ( null !== $found ) {
					return $found;
				}
			}
			return null;
		}
		if ( ! is_string( $value ) || '' === $value ) {
			return null;
		}
		++$count;
		if ( $count > self::MAX_STRINGS ) {
			return self::TOO_LARGE;
		}
		$found = self::found( $value );
		if ( null !== $found ) {
			return $found;
		}
		// A value that is only an address ("url": "javascript:…"): a builder or a theme may print it
		// in an href without cleaning it.
		if ( self::is_script_url( $value ) ) {
			return 'a javascript: address';
		}
		$trimmed = ltrim( $value );
		if ( '' !== $trimmed && ( '{' === $trimmed[0] || '[' === $trimmed[0] ) ) {
			$json = json_decode( $trimmed, true );
			if ( is_array( $json ) ) {
				return self::walk( $json, $depth + 1, $count );
			}
		}
		if ( preg_match( '/^[aOs]:\d+:/', $trimmed ) ) {
			$plain = @unserialize( $trimmed, array( 'allowed_classes' => false ) ); // phpcs:ignore
			if ( false !== $plain ) {
				return self::walk( $plain, $depth + 1, $count );
			}
		}
		return null;
	}

	/**
	 * For the Confirmation routine (Ability::live_change() of the abilities of Synenia that check
	 * what they write here): why writing this value needs the approval of the person, '' when it
	 * holds no script or no add-on lets a script through even with approval (then check() refuses
	 * it before). The add-on decides whether the script may go; the routine asks for it, so that
	 * "the person confirms" holds here too and synenia-confirm shows the dialog.
	 *
	 * @param mixed $value What is written (a text or a nested value).
	 */
	public static function live_reason( $value ): string {
		$found = self::found_in( $value );
		if ( null === $found ) {
			return '';
		}
		/** This filter is documented in check(). */
		$allowed = apply_filters( \Synenia\Kernel\Extension::ALLOW_SCRIPTS, false, $found, array( 'confirm' => true ), 'synenia' );
		return true === $allowed ? 'it writes a script (' . $found . '): code that runs in the browser of whoever opens the page' : '';
	}

	/**
	 * The refusal for something the AI writes, or null when it holds no script or an add-on lets it
	 * through.
	 *
	 * @param mixed  $value  What is written (a text or a nested value).
	 * @param array  $input  The input of the call (an add-on reads confirm there).
	 * @param string $source "synenia" (an ability of Synenia, which accepts confirm) or the name of
	 *                       the ability of another plugin (no confirm in its input).
	 */
	public static function check( $value, array $input, string $source = 'synenia' ): ?WP_Error {
		$found = self::found_in( $value );
		if ( null === $found ) {
			return null;
		}
		if ( 'synenia' === $source && ! isset( $input['confirm'] ) ) {
			// The pipeline keeps confirm out of the input of the call: read it from the running call.
			$call             = \Synenia\Kernel\Pipeline::current();
			$input['confirm'] = $call ? $call->confirm : false;
		}
		/**
		 * The AI writes a script. From false (refused); Synenia Pro returns true, or an error that
		 * asks the approval of the person first (only for the abilities of Synenia).
		 *
		 * @param mixed  $allowed false.
		 * @param string $found   What was found.
		 * @param array  $input   The input of the call.
		 * @param string $source  "synenia" or the name of the ability of another plugin.
		 */
		$allowed = apply_filters( \Synenia\Kernel\Extension::ALLOW_SCRIPTS, false, $found, $input, $source );
		if ( true === $allowed ) {
			return null;
		}
		if ( $allowed instanceof WP_Error ) {
			return $allowed;
		}
		$where = 'synenia' === $source ? 'into content, drafts, templates or widgets' : 'through ' . $source . ' (a builder or another plugin)';
		return new WP_Error( 'synenia_pro_feature', 'This holds ' . $found . '. On this site the AI does not write scripts ' . $where . ': remove it, or tell the user that writing scripts is part of Synenia Pro. Nothing was written.', array( 'status' => 403 ) );
	}
}
