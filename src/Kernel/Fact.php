<?php
/**
 * A fact a routine records about its work (Call::routine()): a label, a value and a type, so a
 * routine gives a link, some code or a list without writing HTML. One view draws them all
 * (Journal_Detail::fact()).
 *
 * The shape is array( label, value ) with the type as third element: array( 'Change', '#128' ) is
 * text, as facts were before they had a type; array( 'Details', 'https://…', 'link' ),
 * array( 'Error', "PHP Warning …", 'code' ), array( 'Saved', array( 'file:a.php' ), 'list' ). A
 * link may carry the text to show as fourth element. The trace keeps text as the plain pair
 * (stored()), so the traces saved before stay as they were.
 */

namespace Synenia\Kernel;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

final class Fact {

	const TEXT = 'text';
	const LINK = 'link';
	const CODE = 'code';
	const LIST = 'list';

	/** Longest label, in characters. */
	const LABEL_MAX = 60;

	/** Longest text or code, in characters. */
	const TEXT_MAX = 2000;

	/**
	 * Most items of a list, the count of the others included: a longer one keeps ITEMS_MAX - 1 and
	 * ends with "and N more", so cleaning it again (the trace is cleaned on every read) changes
	 * nothing.
	 */
	const ITEMS_MAX = 20;

	/** Longest item of a list, and longest text of a link, in characters. */
	const ITEM_MAX = 300;

	/** Most facts of one outcome of a routine in a step, the count of the others included (cap()). */
	const FACTS_MAX = 30;

	/** Label of the last fact of an outcome cut by cap(): "and N more". */
	const MORE = 'More';

	public static function text( string $label, string $value ): array {
		return array( $label, $value, self::TEXT );
	}

	/**
	 * A link: an absolute http or https URL, or a page of Synenia in the back end
	 * ("admin.php?page=synenia-…").
	 * Any other one is shown as text.
	 *
	 * @param string $text What to show; '' for the host (the path, for an admin page).
	 */
	public static function link( string $label, string $url, string $text = '' ): array {
		$fact = array( $label, $url, self::LINK );
		if ( '' !== $text ) {
			$fact[] = $text;
		}
		return $fact;
	}

	public static function code( string $label, string $code ): array {
		return array( $label, $code, self::CODE );
	}

	/** @param array $items The texts of the list, in order. */
	public static function items( string $label, array $items ): array {
		return array( $label, array_values( $items ), self::LIST );
	}

	/**
	 * The normal form of a fact: array( label, value, type ), plus the text of a link when it has
	 * one; null when it is not a fact. Label and values become strings (a number is its text) and
	 * are cut; an unknown type is text, a link that is not safe is text, a single value with the
	 * list type is a list of one. Pure: no scrubbing here (Call::routine() does it).
	 *
	 * @param mixed $fact What a routine gave, or what a trace kept.
	 */
	public static function clean( $fact ): ?array {
		if ( ! is_array( $fact ) || ! array_key_exists( 0, $fact ) || ! array_key_exists( 1, $fact ) || ! is_scalar( $fact[0] ) ) {
			return null;
		}
		$label = self::cut( (string) $fact[0], self::LABEL_MAX );
		$value = $fact[1];
		$type  = isset( $fact[2] ) && is_string( $fact[2] ) && in_array( $fact[2], array( self::TEXT, self::LINK, self::CODE, self::LIST ), true ) ? $fact[2] : self::TEXT;

		if ( self::LIST === $type ) {
			if ( is_scalar( $value ) ) {
				$value = array( $value );
			}
			return is_array( $value ) ? array( $label, self::list_of( $value ), self::LIST ) : null;
		}
		if ( ! is_scalar( $value ) ) {
			return null;
		}
		$value = (string) $value;
		if ( self::LINK === $type ) {
			if ( ! self::is_safe_url( $value ) ) {
				return array( $label, self::cut( $value, self::TEXT_MAX ), self::TEXT );
			}
			$out = array( $label, $value, self::LINK );
			if ( isset( $fact[3] ) && is_scalar( $fact[3] ) && '' !== (string) $fact[3] ) {
				$out[] = self::cut( (string) $fact[3], self::ITEM_MAX );
			}
			return $out;
		}
		return array( $label, self::cut( $value, self::TEXT_MAX ), $type );
	}

	/**
	 * The form the trace keeps of a fact in normal form: text as the plain pair it always was, the
	 * other types with their type.
	 */
	public static function stored( array $fact ): array {
		return self::TEXT === ( $fact[2] ?? self::TEXT ) ? array( $fact[0], $fact[1] ) : $fact;
	}

	/**
	 * The facts of one outcome, at most FACTS_MAX: a longer list keeps FACTS_MAX - 1 and ends with
	 * array( 'More', 'and N more' ). The count of a list already cut joins the new one, so cutting
	 * again (facts merged later, a trace read back) never loses it nor changes a list that fits.
	 *
	 * @param array $facts Facts in stored or normal form.
	 */
	public static function cap( array $facts ): array {
		$hidden = 0;
		$kept   = array();
		foreach ( $facts as $fact ) {
			$more = self::more_of( $fact );
			if ( null !== $more ) {
				$hidden += $more;
				continue;
			}
			$kept[] = $fact;
		}
		if ( count( $kept ) + ( $hidden > 0 ? 1 : 0 ) > self::FACTS_MAX ) {
			$hidden += count( $kept ) - ( self::FACTS_MAX - 1 );
			$kept    = array_slice( $kept, 0, self::FACTS_MAX - 1 );
		}
		if ( $hidden > 0 ) {
			$kept[] = array( self::MORE, 'and ' . $hidden . ' more' );
		}
		return $kept;
	}

	/** How many facts a "More" fact of cap() counts; null for any other fact. */
	private static function more_of( $fact ): ?int {
		if ( ! is_array( $fact ) || self::MORE !== ( $fact[0] ?? null ) || ! is_string( $fact[1] ?? null ) || self::TEXT !== ( $fact[2] ?? self::TEXT ) ) {
			return null;
		}
		return preg_match( '/^and ([0-9]{1,9}) more$/', $fact[1], $m ) ? (int) $m[1] : null;
	}

	/**
	 * Whether a link may be one: an absolute http or https URL with a host and no credentials in it
	 * (user:pass@ or user@ before the host), or a page of Synenia in the back end
	 * (is_synenia_page()); with no spaces or control characters anywhere (a URL that starts with a
	 * space is not trimmed into a valid one) and not longer than a text.
	 */
	public static function is_safe_url( string $url ): bool {
		if ( '' === $url || strlen( $url ) > self::TEXT_MAX || preg_match( '/[\x00-\x20\x7f]/', $url ) ) {
			return false;
		}
		if ( self::is_synenia_page( $url ) ) {
			return true;
		}
		// The authority (up to the first / ? # or \) has a host and no "@".
		return (bool) preg_match( '#^https?://[^/\\\\?\#@]+(?:[/\\\\?\#]|$)#i', $url );
	}

	/** A page of Synenia in the back end, relative: admin.php?page=synenia or admin.php?page=synenia-… */
	public static function is_synenia_page( string $url ): bool {
		return (bool) preg_match( '/^admin\.php\?page=synenia(?:-[A-Za-z0-9_-]*)?(?:&|$)/', $url );
	}

	/** The items of a list as texts: the ones that are not text left out, at most ITEMS_MAX with the count of the rest. */
	private static function list_of( array $items ): array {
		$texts = array();
		foreach ( $items as $item ) {
			if ( is_scalar( $item ) ) {
				$texts[] = self::cut( (string) $item, self::ITEM_MAX );
			}
		}
		if ( count( $texts ) > self::ITEMS_MAX ) {
			$more    = count( $texts ) - ( self::ITEMS_MAX - 1 );
			$texts   = array_slice( $texts, 0, self::ITEMS_MAX - 1 );
			$texts[] = 'and ' . $more . ' more';
		}
		return $texts;
	}

	/** At most $max characters (not bytes: a cut never splits a character, the trace is JSON). */
	private static function cut( string $text, int $max ): string {
		if ( strlen( $text ) <= $max ) {
			return $text;
		}
		if ( function_exists( 'mb_substr' ) && preg_match( '//u', $text ) ) {
			return mb_substr( $text, 0, $max, 'UTF-8' );
		}
		return substr( $text, 0, $max );
	}
}
