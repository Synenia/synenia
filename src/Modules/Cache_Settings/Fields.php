<?php
/**
 * The settings of the cache plugins that Synenia changes (#87, #120): a value sent by the AI checked
 * against the definition of the setting, a value read back compared in its type, and the warnings
 * for a change that puts a personal page or a logged-in visitor in the cache. Pure.
 *
 * A definition: type flag|int|enum|list; 'as' bool|int (flag); min, max (int); values (enum);
 * kind path|cookie|ua|query|regex, delimiter, spaces (list); guard personal (a list of pages
 * never cached); logged (the value that caches pages for logged-in visitors) and logged_note; what.
 */

namespace Synenia\Modules\Cache_Settings;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

final class Fields {

	/** Pages of a shop or an account that must never be cached. */
	const PERSONAL = array( 'cart', 'checkout', 'my-account', 'account', 'login', 'basket', 'carrello', 'cassa', 'mio-account' );

	/** The pages WooCommerce asks not to cache. */
	const SHOP = array( 'cart', 'checkout', 'my-account' );

	/**
	 * The characters an item of a list may hold, by kind. The lists reach the rules of the server
	 * (.htaccess, nginx) or a file of PHP: no quotes, no spaces where the plugin does not escape
	 * them, no line breaks. D: a $ that matches only at the very end, not before a final line break
	 * (a list written in .htaccess with one breaks its rules and the whole site answers 500).
	 */
	const CHARS = array(
		'path'   => '#^[A-Za-z0-9\-_./%^$*=&+,;:@!?]+$#D',
		'cookie' => '#^[A-Za-z0-9_\-.]+$#D',
		'ua'     => '#^[A-Za-z0-9 _\-./:;()+,]+$#D',
		'query'  => '#^[A-Za-z0-9_\-\[\]]+$#D',
		'regex'  => '#^[A-Za-z0-9\-_./%^$*+?=&()\[\]{}|\\\\:,!@ ]+$#D',
	);

	const MAX_ITEMS = 100;
	const MAX_LEN   = 200;

	/**
	 * A value sent for a setting, checked and in the type the plugin keeps; or a WP_Error.
	 *
	 * @param string $plugin Name of the plugin, for the messages.
	 * @param array  $fields The settings it changes: name => definition.
	 * @param mixed  $value  Value.
	 * @return mixed
	 */
	public static function value( string $plugin, array $fields, string $field, $value ) {
		$def = $fields[ $field ] ?? null;
		if ( null === $def ) {
			return new \WP_Error( 'synenia_bad_input', $field . ' is not a setting of ' . $plugin . ' that Synenia changes. It changes: ' . implode( ', ', array_keys( $fields ) ) . '. The others stay in wp-admin.' );
		}
		$what = $field . ' (' . $def['what'] . ')';
		switch ( $def['type'] ) {
			case 'flag':
				if ( ! is_bool( $value ) && ! in_array( $value, array( 0, 1 ), true ) ) {
					return new \WP_Error( 'synenia_bad_input', $what . ' takes true or false.' );
				}
				return 'int' === ( $def['as'] ?? 'bool' ) ? ( $value ? 1 : 0 ) : (bool) $value;
			case 'int':
				if ( ! is_int( $value ) || $value < $def['min'] || $value > $def['max'] ) {
					return new \WP_Error( 'synenia_bad_input', $what . ' takes a whole number from ' . $def['min'] . ' to ' . $def['max'] . '.' );
				}
				return $value;
			case 'enum':
				if ( ! is_string( $value ) || ! in_array( $value, $def['values'], true ) ) {
					return new \WP_Error( 'synenia_bad_input', $what . ' takes one of: ' . implode( ', ', $def['values'] ) . '.' );
				}
				return $value;
		}
		if ( ! is_array( $value ) || count( $value ) > self::MAX_ITEMS ) {
			return new \WP_Error( 'synenia_bad_input', $what . ' takes a list of up to ' . self::MAX_ITEMS . ' texts (the whole list: it replaces the one there).' );
		}
		$out = array();
		foreach ( $value as $item ) {
			$error = is_string( $item ) ? self::item_error( $def, $item ) : 'every item is a text';
			if ( null !== $error ) {
				return new \WP_Error( 'synenia_bad_input', $what . ': ' . $error . '.' );
			}
			$out[] = $item;
		}
		return array_values( array_unique( $out ) );
	}

	/** Why an item of a list cannot be written, or null. */
	public static function item_error( array $def, string $item ): ?string {
		$kind = (string) ( $def['kind'] ?? 'path' );
		if ( '' === trim( $item ) || strlen( $item ) > self::MAX_LEN || preg_match( '/[\x00-\x1f\x7f]/', $item ) ) {
			return 'every item is a text of one line, up to ' . self::MAX_LEN . ' characters';
		}
		if ( ! preg_match( self::CHARS[ $kind ], $item ) || ( 'regex' === $kind && empty( $def['spaces'] ) && false !== strpos( $item, ' ' ) ) ) {
			return '"' . self::shown( $item ) . '" has a character that is not allowed here (' . self::allowed( $kind ) . ')';
		}
		if ( 'regex' === $kind ) {
			$delimiter = (string) ( $def['delimiter'] ?? '#' );
			if ( false !== strpos( $item, $delimiter ) ) {
				return '"' . self::shown( $item ) . '" holds ' . $delimiter . ', which the plugin uses to close its regular expressions';
			}
			if ( false === @preg_match( $delimiter . $item . $delimiter, '' ) ) { // phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged
				return '"' . self::shown( $item ) . '" is not a valid regular expression (the plugin reads these items as regular expressions)';
			}
		}
		return null;
	}

	/** What a kind of list accepts, in words. */
	private static function allowed( string $kind ): string {
		$words = array(
			'path'   => 'a part of an address: letters, digits and - _ . / % ^ $ * = & + , ; : @ ! ?',
			'cookie' => 'the name of a cookie: letters, digits, - _ .',
			'ua'     => 'a part of the name of a browser: letters, digits, spaces and - _ . / : ; ( ) + ,',
			'query'  => 'the name of a parameter: letters, digits, - _ [ ]',
			'regex'  => 'a regular expression without quotes, # or ~',
		);
		return $words[ $kind ] ?? $kind;
	}

	/** An item as shown in a message: printable, short. */
	private static function shown( string $item ): string {
		return substr( (string) preg_replace( '/[^\x20-\x7e]/', '?', $item ), 0, 60 );
	}

	/**
	 * Whether two values of a setting are the same once in its type (a value read back from the
	 * plugin may come as text).
	 *
	 * @param mixed $a Value.
	 * @param mixed $b Value.
	 */
	public static function same( array $def, $a, $b ): bool {
		switch ( $def['type'] ) {
			case 'flag':
				return (bool) $a === (bool) $b;
			case 'int':
				return is_numeric( $a ) && is_numeric( $b ) && (int) $a === (int) $b;
			case 'enum':
				return (string) $a === (string) $b;
		}
		return is_array( $a ) && is_array( $b ) && array_values( array_map( 'strval', $a ) ) === array_values( array_map( 'strval', $b ) );
	}

	/**
	 * What to tell the person before and after a change: a personal page out of the exclusions, the
	 * pages cached for logged-in visitors.
	 *
	 * @param mixed $before Value before.
	 * @param mixed $after  Value after.
	 * @return string[]
	 */
	public static function warnings( array $def, $before, $after ): array {
		$out = array();
		if ( 'personal' === ( $def['guard'] ?? '' ) ) {
			$lost = array_diff( self::personal( (array) $before ), self::personal( (array) $after ) );
			if ( $lost ) {
				$out[] = 'This takes ' . implode( ', ', $lost ) . ' out of the pages never cached: a cart, checkout, account or login page could be stored and shown to other visitors. Keep it unless the shop or the plugin already leaves that page out; check with synenia/render-page twice that its second visit does not come from the cache.';
			}
		}
		if ( array_key_exists( 'logged', $def ) && self::same( $def, $after, $def['logged'] ) && ( null === $before || ! self::same( $def, $before, $def['logged'] ) ) ) {
			$out[] = $def['logged_note'] ?? 'This caches pages for logged-in visitors: a page with a name, a cart or an account could be shown to someone else. Turn it on only for a site without accounts, shop or member pages.';
		}
		return $out;
	}

	/**
	 * The personal pages a list of pages never cached covers.
	 *
	 * @return string[]
	 */
	public static function personal( array $list, array $pages = self::PERSONAL ): array {
		$out = array();
		foreach ( $pages as $page ) {
			foreach ( $list as $item ) {
				if ( is_string( $item ) && false !== stripos( $item, $page ) ) {
					$out[] = $page;
					break;
				}
			}
		}
		return $out;
	}

	/**
	 * The pages of a shop a list of pages never cached does not cover.
	 *
	 * @return string[]
	 */
	public static function missing_shop( array $list ): array {
		return array_values( array_diff( self::SHOP, self::personal( $list, self::SHOP ) ) );
	}
}
