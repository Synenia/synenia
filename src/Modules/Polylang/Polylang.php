<?php
/**
 * What the module reads and writes of Polylang (#119): the languages and the settings of the
 * addresses, the translations of the strings (a meta of the term of each language), the links
 * between translated contents, the cache of the languages.
 */

namespace Synenia\Modules\Polylang;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

final class Polylang {

	/** Meta of the term of a language that holds the translations of the strings. */
	const STRINGS_META = '_pll_strings_translations';

	/** The transient that caches the list of the languages (with their home addresses). */
	const CACHE = 'pll_languages_list';

	/** How the language shows in the address, by the value of force_lang. */
	const URL_MODES = array( 0 => 'set from the content', 1 => 'directory (/en/)', 2 => 'subdomain (en.example.com)', 3 => 'a domain per language' );

	/** @return object[] The languages (PLL_Language). */
	public static function languages(): array {
		if ( ! function_exists( 'PLL' ) || ! isset( PLL()->model ) ) {
			return array();
		}
		return (array) PLL()->model->get_languages_list();
	}

	/** The language of a slug, or null. */
	public static function language( string $slug ): ?object {
		foreach ( self::languages() as $lang ) {
			if ( $lang->slug === $slug ) {
				return $lang;
			}
		}
		return null;
	}

	/** The slugs, for an error. */
	public static function slugs(): string {
		return implode( ', ', array_map( static fn( $l ) => (string) $l->slug, self::languages() ) );
	}

	/** The settings that change what a visitor sees. */
	public static function settings(): array {
		$o = (array) get_option( 'polylang', array() );
		return array(
			'default_lang'  => (string) ( $o['default_lang'] ?? '' ),
			'url_mode'      => self::URL_MODES[ (int) ( $o['force_lang'] ?? 0 ) ] ?? (string) ( $o['force_lang'] ?? '' ),
			'hide_default'  => ! empty( $o['hide_default'] ),
			'browser'       => ! empty( $o['browser'] ),
			'redirect_lang' => ! empty( $o['redirect_lang'] ),
			'rewrite'       => ! empty( $o['rewrite'] ),
			'domains'       => (array) ( $o['domains'] ?? array() ),
		);
	}

	/**
	 * The translations of the strings of a language: original => translation. Pure.
	 *
	 * @param mixed $meta The meta value ([[original, translation], …]).
	 * @return array<string, string>
	 */
	public static function as_map( $meta ): array {
		$out = array();
		foreach ( is_array( $meta ) ? $meta : array() as $pair ) {
			if ( is_array( $pair ) && isset( $pair[0], $pair[1] ) && '' !== (string) $pair[0] ) {
				$out[ (string) $pair[0] ] = (string) $pair[1];
			}
		}
		return $out;
	}

	/**
	 * The meta value with one translation set ('' removes it), in the shape Polylang writes. Pure.
	 *
	 * @param mixed $meta The meta value now.
	 * @return array<int, array{0: string, 1: string}>
	 */
	public static function with_translation( $meta, string $original, string $translation ): array {
		$map = self::as_map( $meta );
		if ( '' === $translation ) {
			unset( $map[ $original ] );
		} else {
			$map[ $original ] = $translation;
		}
		$out = array();
		foreach ( $map as $from => $to ) {
			$out[] = array( (string) $from, (string) $to );
		}
		return $out;
	}

	/**
	 * The strings registered for translation: name => {string, context}. The title and the tagline
	 * of the site always; the others when Polylang lists them on this request.
	 */
	public static function registered(): array {
		$out = array(
			'blogname'        => array( 'string' => (string) get_option( 'blogname' ), 'context' => 'WordPress' ),
			'blogdescription' => array( 'string' => (string) get_option( 'blogdescription' ), 'context' => 'WordPress' ),
		);
		if ( class_exists( '\\PLL_Admin_Strings' ) ) {
			foreach ( (array) \PLL_Admin_Strings::get_strings() as $one ) {
				if ( isset( $one['name'], $one['string'] ) && ! isset( $out[ (string) $one['name'] ] ) ) {
					$out[ (string) $one['name'] ] = array( 'string' => (string) $one['string'], 'context' => (string) ( $one['context'] ?? '' ) );
				}
			}
		}
		return $out;
	}

	/** Empties the cache of the languages (the transient and the copy in memory). */
	public static function clear_cache(): bool {
		$had = false !== get_transient( self::CACHE );
		delete_transient( self::CACHE );
		if ( function_exists( 'PLL' ) && isset( PLL()->model ) && method_exists( PLL()->model, 'clean_languages_cache' ) ) {
			PLL()->model->clean_languages_cache();
		}
		return $had;
	}
}
