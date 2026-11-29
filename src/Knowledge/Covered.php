<?php
/**
 * Code that repeats what a setting of an active plugin already does. PHP cannot judge whether
 * two things do the same job: it recognises exact signatures only (a callback taken off a hook, a
 * hook used, a header named), so a match is a warning for the agent to weigh, never a block, and
 * no match proves nothing.
 *
 * Each module lists its settings with what code doing the same job touches:
 *   "hook:callback"  remove_action / remove_filter of that callback from that hook
 *   "hook"           add_action / add_filter on that hook
 *   "text:Words"     those words anywhere in the code (a header name), case-insensitive
 */

namespace Synenia\Knowledge;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

final class Covered {

	/** What a PHP file touches, as signatures. Pure. */
	public static function touches( string $code ): array {
		$out = array();
		if ( preg_match_all( '/\bremove_(?:action|filter)\s*\(\s*([\'"])([^\'"]{1,120})\1\s*,\s*([\'"])([^\'"]{1,120})\3/', $code, $all, PREG_SET_ORDER ) ) {
			foreach ( $all as $one ) {
				$out[ $one[2] . ':' . $one[4] ] = true;
			}
		}
		if ( preg_match_all( '/\badd_(?:action|filter)\s*\(\s*([\'"])([^\'"]{1,120})\1/', $code, $all, PREG_SET_ORDER ) ) {
			foreach ( $all as $one ) {
				$out[ $one[2] ] = true;
			}
		}
		return array_keys( $out );
	}

	/**
	 * The settings a file repeats.
	 *
	 * @param array $settings Rows of module, setting, on, how, touches (see Module_Registry::covering).
	 * @return array Rows of module, setting, on, how, through (the signature that matched).
	 */
	public static function matches( string $code, array $settings ): array {
		$touched = self::touches( $code );
		$found   = array();
		foreach ( $settings as $setting ) {
			foreach ( (array) ( $setting['touches'] ?? array() ) as $signature ) {
				$hit = 0 === strpos( $signature, 'text:' ) ? false !== stripos( $code, substr( $signature, 5 ) ) : in_array( $signature, $touched, true );
				if ( $hit ) {
					unset( $setting['touches'] );
					$found[] = $setting + array( 'through' => $signature );
					break;
				}
			}
		}
		return $found;
	}

	/** One warning line for the agent. */
	public static function warning( string $path, array $match ): string {
		return sprintf(
			'%s touches %s, which the setting "%s" of %s already covers (%s). Use the setting instead of code: %s. If the code is needed all the same, tell the user why the setting is not enough.',
			$path,
			$match['through'],
			$match['setting'],
			$match['module'],
			$match['on'] ? 'it is on: this code repeats it' : 'it is off',
			$match['how']
		);
	}

	/**
	 * Warnings for a PHP file just written under wp-content.
	 *
	 * @return string[]
	 */
	public static function warnings( string $path, string $code, array $settings ): array {
		return array_map( static fn( array $match ) => self::warning( $path, $match ), self::matches( $code, $settings ) );
	}
}
