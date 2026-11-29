<?php
/**
 * Risk levels. The risk of an ability decides consent and MCP annotations.
 *
 * Principle: ask for consent only for what cannot be undone or is destructive;
 * ordinary writes run and can be undone from the change journal.
 */

namespace Synenia\Kernel;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

final class Risk {

	const READ         = 'read';
	const WRITE        = 'write';
	const DESTRUCTIVE  = 'destructive';
	const IRREVERSIBLE = 'irreversible';
	const POWER        = 'power';

	/**
	 * Consent needed: 'none' or 'confirm'. POWER needs write mode only until Power mode exists.
	 */
	public static function consent( string $risk ): string {
		return in_array( $risk, array( self::DESTRUCTIVE, self::IRREVERSIBLE ), true ) ? 'confirm' : 'none';
	}

	public static function writes( string $risk ): bool {
		return self::READ !== $risk;
	}

	/** MCP annotations for the Abilities API meta. */
	public static function annotations( string $risk ): array {
		return array(
			'readonly'    => self::READ === $risk,
			'destructive' => in_array( $risk, array( self::DESTRUCTIVE, self::IRREVERSIBLE, self::POWER ), true ),
			'idempotent'  => self::READ === $risk,
		);
	}
}
