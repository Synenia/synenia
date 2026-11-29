<?php
/**
 * SEO data of a post, the same way for Rank Math and Yoast: which plugin is active, which post meta
 * holds each field, how noindex is stored.
 */

namespace Synenia\Modules\Seo;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

final class Seo {

	/** Common field => post meta key, per plugin. */
	const FIELDS = array(
		'rank-math' => array(
			'title'         => 'rank_math_title',
			'description'   => 'rank_math_description',
			'focus_keyword' => 'rank_math_focus_keyword',
			'canonical'     => 'rank_math_canonical_url',
			'noindex'       => 'rank_math_robots',
		),
		'yoast'     => array(
			'title'         => '_yoast_wpseo_title',
			'description'   => '_yoast_wpseo_metadesc',
			'focus_keyword' => '_yoast_wpseo_focuskw',
			'canonical'     => '_yoast_wpseo_canonical',
			'noindex'       => '_yoast_wpseo_meta-robots-noindex',
		),
	);

	/** The active SEO plugin: Rank Math first when both are active (Rank Math warns about the conflict). */
	public static function provider(): ?string {
		if ( defined( 'RANK_MATH_VERSION' ) ) {
			return 'rank-math';
		}
		return defined( 'WPSEO_VERSION' ) ? 'yoast' : null;
	}

	/**
	 * Rank Math robots list with noindex or an explicit index, other values kept. An explicit
	 * 'index' (not an empty list) so the post type default cannot make the page noindex again.
	 */
	public static function robots( $current, bool $noindex ): array {
		$list   = array_values( array_filter( is_array( $current ) ? $current : array(), 'is_string' ) );
		$list   = array_values( array_diff( $list, array( 'noindex', 'index' ) ) );
		$list[] = $noindex ? 'noindex' : 'index';
		return $list;
	}

	/**
	 * A text field cleaned the way the SEO plugin itself does, so template variables (%date%,
	 * %%category%%) survive: Rank Math strips tags (wp_kses 'strip'), Yoast uses its own text
	 * sanitizer (which keeps %%var%%). The result is the unslashed value to store.
	 */
	public static function clean( string $provider, string $value ): string {
		if ( 'yoast' === $provider && class_exists( '\\WPSEO_Utils' ) && method_exists( '\\WPSEO_Utils', 'sanitize_text_field' ) ) {
			return (string) \WPSEO_Utils::sanitize_text_field( $value );
		}
		return trim( (string) wp_kses( $value, 'strip' ) );
	}

	/** Yoast: '1' = noindex, '2' = index (explicit). */
	public static function yoast_noindex( bool $noindex ): string {
		return $noindex ? '1' : '2';
	}

	public static function is_noindex( string $provider, $value ): bool {
		if ( 'rank-math' === $provider ) {
			return is_array( $value ) && in_array( 'noindex', $value, true );
		}
		return '1' === (string) $value;
	}

	/** Reads the common fields of a post. */
	public static function read( string $provider, int $post_id ): array {
		$out = array(
			'provider' => $provider,
			'post_id'  => $post_id,
		);
		foreach ( self::FIELDS[ $provider ] as $field => $key ) {
			$value         = get_post_meta( $post_id, $key, true );
			$out[ $field ] = 'noindex' === $field ? self::is_noindex( $provider, $value ) : (string) $value;
		}
		return $out;
	}
}
