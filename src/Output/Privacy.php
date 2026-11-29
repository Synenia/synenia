<?php
/**
 * Personal data of customers and users is hidden before query results reach the agent: names,
 * addresses, emails, phones, IP addresses. The agent can still count, group and find problems; it
 * cannot read who the customers are. Pure.
 */

namespace Synenia\Output;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

final class Privacy {

	const HIDDEN = '[personal data hidden]';

	/** Columns that hold personal data whatever the table (lower case). */
	const COLUMNS = array(
		'email',
		'user_email',
		'billing_email',
		'customer_email',
		'first_name',
		'last_name',
		'address_1',
		'address_2',
		'postcode',
		'phone',
		'ip_address',
		'customer_ip_address',
		'user_agent',
		'customer_user_agent',
		'customer_note',
		'comment_author',
		'comment_author_email',
		'comment_author_ip',
		'comment_author_url',
		'session_value',
		'user_activation_key',
	);

	/** Meta keys whose value is personal data (postmeta, usermeta, order meta). */
	const META_KEYS = '/^_?(billing|shipping)_(first_name|last_name|company|address_1|address_2|city|postcode|phone|email|address_index)$|^_customer_ip_address$|^_customer_user_agent$|^(first_name|last_name|billing_.+|shipping_.+|session_tokens|description)$/i';

	const EMAIL = '/[A-Z0-9._%+-]+@([A-Z0-9-]+\.)+[A-Z]{2,}/i';

	/**
	 * One result row with its personal data hidden.
	 *
	 * @param array $row    Column => value.
	 * @param int   $hidden Counts the values hidden (added to).
	 */
	public static function row( array $row, int &$hidden = 0 ): array {
		$meta_key = null;
		foreach ( $row as $column => $value ) {
			if ( 'meta_key' === strtolower( (string) $column ) && is_string( $value ) ) {
				$meta_key = $value;
			}
		}
		foreach ( $row as $column => $value ) {
			if ( ! is_string( $value ) || '' === $value ) {
				continue;
			}
			$name = strtolower( (string) $column );
			if ( 1 === preg_match( '/^' . preg_quote( substr( self::HIDDEN, 0, -1 ), '/' ) . ' #[0-9a-f]{8}\]$/D', $value ) ) {
				++$hidden; // Hidden inside the query already: the tag stays, it tells two values apart.
				continue;
			}
			if ( in_array( $name, self::COLUMNS, true ) ) {
				$row[ $column ] = self::is_email_column( $name ) ? self::email( $value ) : self::HIDDEN;
				++$hidden;
				continue;
			}
			if ( 'meta_value' === $name && null !== $meta_key && 1 === preg_match( self::META_KEYS, $meta_key ) ) {
				$row[ $column ] = self::HIDDEN;
				++$hidden;
				continue;
			}
			$masked = self::emails_in( $value );
			if ( $masked !== $value ) {
				$row[ $column ] = $masked;
				++$hidden;
			}
		}
		return $row;
	}

	private static function is_email_column( string $name ): bool {
		return false !== strpos( $name, 'email' );
	}

	/** An email address reduced to its first letter and its domain: enough to tell two apart. */
	public static function email( string $value ): string {
		$value = trim( $value );
		$at    = strrpos( $value, '@' );
		if ( false === $at || 0 === $at ) {
			return self::HIDDEN;
		}
		return substr( $value, 0, 1 ) . '***' . substr( $value, $at );
	}

	/** Every email address inside a text, reduced the same way. */
	/** Hides the IPv4 and IPv6 addresses inside a text. */
	public static function ips_in( string $text ): string {
		$text = (string) preg_replace( '/\b(?:\d{1,3}\.){3}\d{1,3}\b/', '[ip hidden]', $text );
		return (string) preg_replace( '/(?<![0-9a-f:])(?:[0-9a-f]{0,4}:){3,7}[0-9a-f]{0,4}(?![0-9a-f:])/i', '[ip hidden]', $text );
	}

	/** Hides the IP addresses in every text of a value, at any depth. */
	public static function without_ips( $value ) {
		if ( is_string( $value ) ) {
			return self::ips_in( $value );
		}
		if ( is_array( $value ) ) {
			foreach ( $value as $key => $item ) {
				$value[ $key ] = in_array( $key, array( 'ip', 'ip_address', 'user_ip' ), true ) && is_scalar( $item ) ? '[ip hidden]' : self::without_ips( $item );
			}
		}
		return $value;
	}

	public static function emails_in( string $text ): string {
		if ( false === strpos( $text, '@' ) ) {
			return $text;
		}
		return (string) preg_replace_callback( self::EMAIL, static fn( $m ) => self::email( $m[0] ), $text );
	}
}
