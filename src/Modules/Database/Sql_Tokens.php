<?php
/**
 * Splits a query into tokens the way MySQL reads it: strings, quoted identifiers, words, symbols.
 * The read-only guard and the masking of secrets both work on these tokens, so that neither can
 * be fooled by a keyword or a table name hidden inside a string. Pure.
 */

namespace Synenia\Modules\Database;

use WP_Error;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

final class Sql_Tokens {

	const STRING = 'string';
	const IDENT  = 'ident';
	const WORD   = 'word';
	const SYMBOL = 'symbol';
	const SPACE  = 'space';

	/**
	 * The tokens of a query, in order. Each one is array( type, text, raw ): "text" is the name
	 * of an identifier without its quotes (the raw text for the other types), "raw" is what was
	 * written.
	 *
	 * @param string   $sql   The query.
	 * @param string[] $modes The sql_mode flags of the connection, upper case. ANSI_QUOTES makes
	 *                        "x" an identifier; NO_BACKSLASH_ESCAPES makes \ an ordinary character.
	 * @return array<int, array{0: string, 1: string, 2: string}>|WP_Error
	 */
	public static function of( string $sql, array $modes = array() ) {
		$ansi      = in_array( 'ANSI_QUOTES', $modes, true );
		$backslash = ! in_array( 'NO_BACKSLASH_ESCAPES', $modes, true );
		$tokens    = array();
		$len       = strlen( $sql );
		$i         = 0;
		while ( $i < $len ) {
			$c = $sql[ $i ];
			if ( "'" === $c || '"' === $c || '`' === $c ) {
				$ident = '`' === $c || ( '"' === $c && $ansi );
				$end   = self::closing( $sql, $i, $c, $backslash && ! $ident );
				if ( null === $end ) {
					return new WP_Error( 'synenia_sql_quote', 'Unterminated quote in the query.' );
				}
				$raw      = substr( $sql, $i, $end - $i + 1 );
				$tokens[] = array( $ident ? self::IDENT : self::STRING, $ident ? str_replace( $c . $c, $c, substr( $raw, 1, -1 ) ) : $raw, $raw );
				$i        = $end + 1;
				continue;
			}
			if ( 1 === preg_match( '/\G\s+/', $sql, $m, 0, $i ) ) {
				$tokens[] = array( self::SPACE, $m[0], $m[0] );
			} elseif ( 1 === preg_match( '/\G[A-Za-z0-9_$]+/', $sql, $m, 0, $i ) ) {
				$tokens[] = array( self::WORD, $m[0], $m[0] );
			} else {
				$m        = array( $c );
				$tokens[] = array( self::SYMBOL, $c, $c );
			}
			$i += strlen( $m[0] );
		}
		return $tokens;
	}

	/**
	 * The first thing outside strings that MySQL may read in a way these tokens do not: a byte
	 * that is not plain ASCII (a server that folds the case of table names reads "wp_optİons" as
	 * wp_options, a latin1 connection reads 0xA0 as a space) or a control character. Null when
	 * there is none.
	 *
	 * @param array<int, array{0: string, 1: string, 2: string}> $tokens Tokens.
	 */
	public static function unsafe( array $tokens ): ?string {
		foreach ( $tokens as $token ) {
			if ( self::STRING === $token[0] ) {
				continue;
			}
			if ( 1 === preg_match( '/[^\x20-\x7e\t\n\r]/', $token[2], $m ) ) {
				return '0x' . strtoupper( bin2hex( $m[0] ) );
			}
		}
		return null;
	}

	/** The position of the quote that closes the one at $start, or null when none does. */
	private static function closing( string $sql, int $start, string $quote, bool $backslash ): ?int {
		$len = strlen( $sql );
		$j   = $start + 1;
		while ( $j < $len ) {
			if ( $backslash && '\\' === $sql[ $j ] ) {
				$j += 2;
				continue;
			}
			if ( $sql[ $j ] === $quote ) {
				if ( $j + 1 < $len && $sql[ $j + 1 ] === $quote ) {
					$j += 2;
					continue;
				}
				return $j;
			}
			++$j;
		}
		return null;
	}

	/**
	 * The index of the next token that is not white space, after (step 1) or before (step -1)
	 * the one at $index; null at the end.
	 *
	 * @param array<int, array{0: string, 1: string, 2: string}> $tokens Tokens.
	 */
	public static function neighbour( array $tokens, int $index, int $step ): ?int {
		for ( $i = $index + $step; isset( $tokens[ $i ] ); $i += $step ) {
			if ( self::SPACE !== $tokens[ $i ][0] ) {
				return $i;
			}
		}
		return null;
	}
}
