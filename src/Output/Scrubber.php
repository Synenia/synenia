<?php
/**
 * Hides secrets: passwords, keys, tokens, salts.
 *
 * Detection is by key name (option name, meta key, array key, column name)
 * plus a few well known value prefixes. It is a best effort: execute-php can
 * still read anything, which is why it needs write mode.
 */

namespace Synenia\Output;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

final class Scrubber {

	const MARK = '[redacted]';

	/** Key names that hold secrets. */
	const KEY_PATTERN = '/(password|passwd|passphrase|(^|[_\-])pass([_\-]|$)|(^|[_\-])pwd([_\-]|$)|secret|token|api[_\-]?key|apikey|private[_\-]?key|(^|[_\-])salt([_\-]|$)|licen[cs]e[_\-]?key|channel[_\-]?key|credential|auth[_\-]?key|nonce[_\-]?key|logged[_\-]?in[_\-]?key|access[_\-]?key|signing[_\-]?key|encryption[_\-]?key|webhook[_\-]?key|user_activation_key|authentication_string)/i';

	/** Value prefixes of common API keys. */
	const VALUE_PATTERN = '/^(synenia1\.|sc1_[A-Za-z0-9_\-]{43}(?![A-Za-z0-9_\-])|sk_live_|sk_test_|rk_live_|pk_live_[A-Za-z0-9]{20}|ghp_|gho_|github_pat_|xox[abpr]-|AKIA[0-9A-Z]{12}|AIza[0-9A-Za-z_\-]{20}|-----BEGIN [A-Z ]*PRIVATE KEY-----)/';

	/** Cheap test: a text without any of these has nothing for text() to look at. */
	const TEXT_HINT = '/=|@|bearer|sk-|sk_|AIza|eyJ|AKIA|gh[pousr]_|github_pat_|xox[abpr]-|synenia1\.|sc1_/i';

	/**
	 * The password of a URL with credentials: //user:pass@host keeps the user and the host. The
	 * password holds no "[" (so [redacted] is left alone on a second pass), no "/" and no space.
	 */
	const USERINFO_PATTERN = '#(//[^/\s:@\[\]]+:)[^/\s@\[\]]+@#';

	/**
	 * A secret name followed by "=" and its value, in a query string or a name=value pair. Token,
	 * secret, password, passwd and pwd may end a compound name (client_secret=, refresh_token=,
	 * db_password=); key and pass may not (cache_key=, compass= stay), except consumer_key=. The
	 * value is what a URL or a config line can hold, never "[" (so [redacted] is left alone on a
	 * second pass) nor "$" or "(" (PHP code such as $key=$value is not a secret).
	 *
	 * Synenia's own messages (warnings, notes, routine summaries) must not write ordinary words as
	 * "key=value" or "token=value" pairs: they would be redacted. Write "key: value" instead.
	 */
	const PAIR_PATTERN = '/(?<![A-Za-z0-9_\-])((?:[A-Za-z0-9]+[_\-])*(?:password|passwd|secret|token|pwd)|consumer_key|api_key|apikey|pass|auth|key)=([A-Za-z0-9._~%+\/\-:@!*]+)/i';

	/** Secrets that are recognisable wherever they appear in a text. */
	const TOKEN_PATTERN = '/\b[Bb]earer\s+[A-Za-z0-9\-._~+\/]{16,}=*|(?<![A-Za-z0-9_\-])sk-[A-Za-z0-9_\-]{20,}|\bsk_(?:live|test)_[A-Za-z0-9]{16,}|\bAIza[0-9A-Za-z_\-]{30,}|\bgh[pousr]_[A-Za-z0-9]{20,}|\bgithub_pat_[A-Za-z0-9_]{20,}|\bxox[abpr]-[A-Za-z0-9\-]{10,}|\bAKIA[0-9A-Z]{16}\b|\beyJ[A-Za-z0-9_\-]{5,}\.[A-Za-z0-9_\-]{5,}\.[A-Za-z0-9_\-]{5,}|\bsynenia1\.[A-Za-z0-9_\-]{8,}(?:\.[A-Za-z0-9_\-]+)*|(?<![A-Za-z0-9_\-])sc1_[A-Za-z0-9_\-]{43}(?![A-Za-z0-9_\-])/';

	public static function is_secret_key( string $key ): bool {
		/**
		 * Filters whether a key name is treated as a secret.
		 *
		 * @param bool   $secret Whether the key holds a secret.
		 * @param string $key    Option name, meta key, array key or column name.
		 */
		return (bool) apply_filters( 'synenia_is_secret_key', (bool) preg_match( self::KEY_PATTERN, $key ), $key );
	}

	public static function is_secret_value( $value ): bool {
		return is_string( $value ) && (bool) preg_match( self::VALUE_PATTERN, ltrim( $value ) );
	}

	/**
	 * Redacts a value. Arrays and objects are walked recursively.
	 *
	 * @param mixed  $value Value.
	 * @param string $key   Key the value is stored under.
	 * @return mixed
	 */
	public static function value( $value, string $key = '' ) {
		if ( '' !== $key && self::is_secret_key( $key ) && ! self::is_empty( $value ) ) {
			return self::MARK;
		}
		if ( is_array( $value ) || is_object( $value ) ) {
			$out = array();
			foreach ( (array) $value as $k => $v ) {
				$out[ $k ] = self::value( $v, (string) $k );
			}
			return is_object( $value ) ? (object) $out : $out;
		}
		if ( self::is_secret_value( $value ) ) {
			return self::MARK;
		}
		return $value;
	}

	/**
	 * Redacts text Synenia or a routine wrote (warnings, notes, error messages, routine summaries
	 * and facts, trace notes): value() plus text() on every string. Data read from the site (file
	 * contents, posts, options) goes through value() only, so a key inside a file the AI reads and
	 * writes back is not replaced by the placeholder.
	 *
	 * @param mixed  $value Value.
	 * @param string $key   Key the value is stored under.
	 * @return mixed
	 */
	public static function message( $value, string $key = '' ) {
		$value = self::value( $value, $key );
		if ( is_string( $value ) ) {
			return self::text( $value );
		}
		if ( is_array( $value ) || is_object( $value ) ) {
			$out = array();
			foreach ( (array) $value as $k => $v ) {
				$out[ $k ] = self::message( $v );
			}
			return is_object( $value ) ? (object) $out : $out;
		}
		return $value;
	}

	/**
	 * Redacts the secrets inside a text (an error message, a URL, a log line): a bearer token,
	 * the value of token=, key=, password= and the like, the password of //user:pass@host, and API
	 * keys with a known shape. The rest of the text stays, so the message is still readable.
	 * Ordinary words ("the key was saved", "password changed") are left alone; running it twice
	 * changes nothing more.
	 */
	public static function text( string $text ): string {
		if ( '' === $text || ! preg_match( self::TEXT_HINT, $text ) ) {
			return $text;
		}
		// preg_replace() gives null on a PCRE failure (a huge text): keep what was done so far.
		$text = preg_replace( self::USERINFO_PATTERN, '$1' . self::MARK . '@', $text ) ?? $text;
		$text = preg_replace( self::PAIR_PATTERN, '$1=' . self::MARK, $text ) ?? $text;
		return preg_replace( self::TOKEN_PATTERN, self::MARK, $text ) ?? $text;
	}

	/**
	 * Redacts a database row: secret columns, plus name/value pairs such as
	 * option_name/option_value and meta_key/meta_value.
	 */
	public static function row( array $row ): array {
		$pairs = array(
			'option_name' => 'option_value',
			'meta_key'    => 'meta_value',
			'name'        => 'value',
		);
		foreach ( $pairs as $name_col => $value_col ) {
			if ( isset( $row[ $name_col ], $row[ $value_col ] ) && self::is_secret_key( (string) $row[ $name_col ] ) ) {
				$row[ $value_col ] = self::MARK;
			}
		}
		foreach ( $row as $col => $value ) {
			if ( self::is_secret_key( (string) $col ) && ! self::is_empty( $value ) ) {
				$row[ $col ] = self::MARK;
			} elseif ( is_string( $value ) ) {
				$row[ $col ] = self::serialized_string( $value );
			}
		}
		return $row;
	}

	/**
	 * Redacts secrets inside a serialized or JSON string, leaving other strings alone.
	 */
	public static function serialized_string( string $value ): string {
		if ( self::is_secret_value( $value ) ) {
			return self::MARK;
		}
		if ( is_serialized( $value ) ) {
			$data = @unserialize( trim( $value ), array( 'allowed_classes' => false ) ); // phpcs:ignore
			if ( is_array( $data ) ) {
				$clean = self::value( $data );
				if ( $clean !== $data ) {
					return 'serialized:' . wp_json_encode( $clean );
				}
			}
		}
		return $value;
	}

	/**
	 * Redacts define() values and secret variables in wp-config.php source.
	 */
	public static function wp_config( string $source ): string {
		$source = preg_replace_callback(
			'/define\s*\(\s*([\'"])([A-Za-z0-9_]+)\1\s*,\s*(\'(?:[^\'\\\\]|\\\\.)*\'|"(?:[^"\\\\]|\\\\.)*"|[^;]+?)\s*(?:,\s*(?:true|false)\s*)?\)\s*;/is',
			static function ( $m ) {
				if ( ! self::is_secret_key( $m[2] ) && ! in_array( $m[2], array( 'DB_USER' ), true ) ) {
					return $m[0];
				}
				return "define( '" . $m[2] . "', '" . self::MARK . "' );";
			},
			$source
		);
		return (string) $source;
	}

	/** What stands for a value that holds secrets but cannot be read as JSON. */
	const UNREADABLE = '[redacted: this value holds secrets and cannot be read as JSON]';

	/** How many JSON texts one inside the other are opened. */
	const JSON_DEPTH = 4;

	/**
	 * value() that also opens the JSON texts it meets, at any level (a JSON text inside a JSON
	 * string, a JSON text encoded twice, JSON inside a serialized array; second round of #19). A
	 * JSON text without secrets comes back as it was, byte for byte. One that holds the name of a
	 * secret key but cannot be decoded (invalid, deeper than 512) is replaced whole by UNREADABLE,
	 * as db-query does. Pure.
	 *
	 * @param mixed  $value Value.
	 * @param string $key   Key the value is stored under.
	 * @return mixed
	 */
	public static function structured( $value, string $key = '', int $depth = 0 ) {
		$value = self::value( $value, $key );
		if ( is_array( $value ) || is_object( $value ) ) {
			$out = array();
			foreach ( (array) $value as $k => $v ) {
				$out[ $k ] = self::structured( $v, (string) $k, $depth );
			}
			return is_object( $value ) ? (object) $out : $out;
		}
		if ( ! is_string( $value ) ) {
			return $value;
		}
		if ( $depth >= self::JSON_DEPTH ) {
			// #79: deeper than the texts this opens, a JSON text that names a secret (at any level of
			// escaping) is not given back in clear.
			$flat = str_replace( '\\', '', $value );
			return false !== strpbrk( ltrim( $value ), '{["' ) && self::names_a_secret( $flat ) ? self::UNREADABLE : $value;
		}
		$text = ltrim( (string) preg_replace( '/^\xEF\xBB\xBF/', '', $value ) );
		$head = '' === $text ? '' : $text[0];
		if ( '{' !== $head && '[' !== $head && '"' !== $head ) {
			return $value;
		}
		$data = json_decode( $text, true, 512, JSON_INVALID_UTF8_SUBSTITUTE );
		if ( is_string( $data ) && '"' === $head ) {
			$inner = ltrim( $data );
			if ( '' === $inner || ( '{' !== $inner[0] && '[' !== $inner[0] ) ) {
				return $value; // A plain JSON string, not JSON encoded twice.
			}
		} elseif ( ! is_array( $data ) ) {
			return '"' !== $head && self::names_a_secret( $text ) ? self::UNREADABLE : $value;
		}
		$clean = self::structured( $data, '', $depth + 1 );
		return $clean === $data ? $value : (string) json_encode( $clean, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE | JSON_INVALID_UTF8_SUBSTITUTE );
	}

	/** Whether a text that should be JSON has a secret key as a key ("api_key": or \"api_key\":). Pure. */
	public static function names_a_secret( string $text ): bool {
		if ( ! preg_match_all( '/"((?:[^"\\\\]|\\\\.)*?)\\\\?"\s*:/', $text, $m ) ) {
			return false;
		}
		foreach ( $m[1] as $name ) {
			if ( self::is_secret_key( stripcslashes( $name ) ) ) {
				return true;
			}
		}
		return false;
	}

	private static function is_empty( $value ): bool {
		return null === $value || '' === $value || array() === $value || false === $value;
	}
}
