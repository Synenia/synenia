<?php
/**
 * The settings of WP Super Cache (#87). They live in wp-content/wp-cache-config.php, a PHP file the
 * plugin loads before WordPress: Synenia reads it as text (never includes it) and writes one setting
 * at a time through the plugin's own wp_cache_setting(), as its Advanced page does.
 */

namespace Synenia\Modules\Wp_Super_Cache;

use Synenia\Modules\Cache_Settings\Fields;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

final class Config {

	/**
	 * The settings Synenia changes: variable => type, limits and what it is. Turning the cache on or
	 * off, the expert mode (mod_rewrite, which writes .htaccess) and the CDN stay in wp-admin.
	 */
	const FIELDS = array(
		'cache_max_time'              => array( 'type' => 'int', 'min' => 0, 'max' => 31536000, 'what' => 'how long a cached page lives, in seconds (0: forever, until it is cleared)' ),
		'cache_time_interval'         => array( 'type' => 'int', 'min' => 0, 'max' => 31536000, 'what' => 'how often the garbage collector runs, in seconds' ),
		'cache_compression'           => array( 'type' => 'flag', 'what' => 'compressed copies of the pages (gzip)' ),
		'wp_cache_clear_on_post_edit' => array( 'type' => 'flag', 'what' => 'clear the cache when a post or page is published or updated' ),
		'wp_cache_not_logged_in'      => array( 'type' => 'int', 'min' => 0, 'max' => 2, 'logged' => 0, 'what' => 'pages for visitors who are logged in: 0 cached, 1 not cached for known users, 2 not cached for anyone with a cookie' ),
		'wp_cache_mobile_enabled'     => array( 'type' => 'flag', 'what' => 'a separate cache for phones' ),
		'wp_cache_preload_on'         => array( 'type' => 'flag', 'what' => 'preload: build the cache of every page in advance' ),
		'wp_cache_preload_interval'   => array( 'type' => 'int', 'min' => 0, 'max' => 525600, 'what' => 'preload again every N minutes (0: only once)' ),
		'wp_cache_preload_posts'      => array( 'type' => 'int', 'min' => 0, 'max' => 1000000, 'what' => 'how many posts the preload builds (0: all)' ),
		'wp_cache_preload_taxonomies' => array( 'type' => 'flag', 'what' => 'preload the category and tag pages too' ),
		'cache_rejected_uri'          => array( 'type' => 'list', 'guard' => 'personal', 'what' => 'addresses never cached (regular expressions, e.g. cart, checkout, my-account)' ),
		'wpsc_rejected_cookies'       => array( 'type' => 'list', 'what' => 'cookies that make a visitor skip the cache' ),
		'cache_rejected_user_agent'   => array( 'type' => 'list', 'what' => 'browsers or bots that skip the cache' ),
	);

	/** The settings shown as they are, without being changed here. */
	const SHOWN = array( 'cache_enabled', 'super_cache_enabled', 'wp_cache_mod_rewrite', 'cache_schedule_type', 'cache_scheduled_time' );

	/** Pages of a shop or an account that must never be cached. */
	const PERSONAL = Fields::PERSONAL;

	/** The file: the one WP Super Cache uses ($wp_cache_config_file, WPCACHECONFIGPATH), by default in wp-content (#108). */
	public static function path(): string {
		global $wp_cache_config_file;
		return self::path_of( is_string( $wp_cache_config_file ?? null ) ? $wp_cache_config_file : '', WP_CONTENT_DIR );
	}

	/** Same as path(), from the variable of WP Super Cache and wp-content. Pure. */
	public static function path_of( string $configured, string $content_dir ): string {
		return '' !== trim( $configured ) ? $configured : $content_dir . '/wp-cache-config.php';
	}

	/**
	 * The settings written in the file as plain values (numbers, true/false, strings and lists of
	 * strings); anything else is left out. Never runs the file. Pure.
	 *
	 * @return array<string, mixed>
	 */
	public static function parse( string $php ): array {
		$out = array();
		if ( ! preg_match_all( '/^[ \t]*\$([A-Za-z_][A-Za-z0-9_]*)[ \t]*=[ \t]*(.+)$/m', $php, $m, PREG_SET_ORDER ) ) {
			return $out;
		}
		foreach ( $m as $line ) {
			$value = self::statement( rtrim( $line[2] ) );
			if ( null !== $value ) {
				$out[ $line[1] ] = $value[0];
			}
		}
		return $out;
	}

	/**
	 * The value of what follows "$name =" on a line: the first ";" after which only spaces or a
	 * comment are left, and before which a plain literal stands (#108: a text may hold "; //").
	 * [value], or null. Pure.
	 */
	private static function statement( string $rest ): ?array {
		$at = 0;
		while ( false !== ( $at = strpos( $rest, ';', $at ) ) ) {
			$tail = ltrim( substr( $rest, $at + 1 ) );
			if ( '' === $tail || 0 === strpos( $tail, '//' ) || 0 === strpos( $tail, '#' ) ) {
				$value = self::literal( trim( substr( $rest, 0, $at ) ) );
				if ( null !== $value ) {
					return $value;
				}
			}
			++$at;
		}
		return null;
	}

	/** A PHP literal as a value: [value], or null when it is not a plain one. Pure. */
	private static function literal( string $text ): ?array {
		if ( preg_match( '/^-?\d+$/', $text ) ) {
			return array( (int) $text );
		}
		$lower = strtolower( $text );
		if ( 'true' === $lower || 'false' === $lower ) {
			return array( 'true' === $lower );
		}
		if ( preg_match( '/^\'((?:[^\'\\\\]|\\\\.)*)\'$/s', $text, $s ) ) {
			return array( stripcslashes( str_replace( "\\'", "'", $s[1] ) ) );
		}
		if ( preg_match( '/^"((?:[^"\\\\$]|\\\\.)*)"$/s', $text, $s ) ) {
			return array( stripcslashes( $s[1] ) );
		}
		if ( preg_match( '/^array\s*\((.*)\)$/s', $text, $a ) ) {
			$items = array();
			if ( '' !== trim( $a[1] ) && ! preg_match_all( '/\s*(?:\d+\s*=>\s*)?(\'(?:[^\'\\\\]|\\\\.)*\'|"(?:[^"\\\\$]|\\\\.)*")\s*(?:,|$)/s', $a[1], $parts ) ) {
				return null;
			}
			foreach ( $parts[1] ?? array() as $part ) {
				$one = self::literal( $part );
				if ( null === $one ) {
					return null;
				}
				$items[] = $one[0];
			}
			return array( $items );
		}
		return null;
	}

	/**
	 * A value sent for a setting, checked and in the type the file keeps; or a WP_Error. Pure.
	 *
	 * @param mixed $value Value.
	 * @return mixed
	 */
	public static function value( string $field, $value ) {
		$def = self::FIELDS[ $field ] ?? null;
		if ( null === $def ) {
			return new \WP_Error( 'synenia_bad_input', $field . ' is not a setting Synenia changes. It changes: ' . implode( ', ', array_keys( self::FIELDS ) ) . '. Turning the cache on or off and the expert mode stay in wp-admin (Settings › WP Super Cache).' );
		}
		if ( 'flag' === $def['type'] ) {
			if ( ! is_bool( $value ) && ! in_array( $value, array( 0, 1 ), true ) ) {
				return new \WP_Error( 'synenia_bad_input', $field . ' takes true or false.' );
			}
			return $value ? 1 : 0;
		}
		if ( 'int' === $def['type'] ) {
			if ( ! is_int( $value ) || $value < $def['min'] || $value > $def['max'] ) {
				return new \WP_Error( 'synenia_bad_input', $field . ' takes a whole number from ' . $def['min'] . ' to ' . $def['max'] . ': ' . $def['what'] . '.' );
			}
			return $value;
		}
		if ( ! is_array( $value ) || count( $value ) > 100 ) {
			return new \WP_Error( 'synenia_bad_input', $field . ' takes a list of up to 100 texts: ' . $def['what'] . '.' );
		}
		$out = array();
		foreach ( $value as $item ) {
			if ( ! is_string( $item ) || '' === trim( $item ) || strlen( $item ) > 200 || preg_match( '/[\x00-\x1f\x7f]/', $item ) ) {
				return new \WP_Error( 'synenia_bad_input', $field . ': every item is a text of one line, up to 200 characters.' );
			}
			// WP Super Cache writes lists with the spaces squeezed (#108): the read-back must match.
			$item = trim( (string) preg_replace( '/\s+/', ' ', $item ) );
			// It matches every item as a regular expression, "~item~", without hiding the warning
			// (#108): a broken one would warn on every visit and the rule would not apply.
			if ( false === @preg_match( '~' . $item . '~', '' ) ) { // phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged
				return new \WP_Error( 'synenia_bad_input', $field . ': "' . $item . '" is not a valid regular expression for WP Super Cache (it reads every item as ~item~: escape ~ and the special characters with \\).' );
			}
			$out[] = $item;
		}
		return array_values( array_unique( $out ) );
	}

	/**
	 * A list after the change: the whole new list (set), or the current one with the items added or
	 * taken away (#108: adding one item must not lose the others). Pure.
	 *
	 * @param mixed    $current The list now in the file.
	 * @param string[] $items   Checked items.
	 * @return string[]
	 */
	public static function merged_list( $current, array $items, string $mode ): array {
		$now = array_values( array_filter( (array) $current, 'is_string' ) );
		if ( 'add' === $mode ) {
			return array_values( array_unique( array_merge( $now, $items ) ) );
		}
		if ( 'remove' === $mode ) {
			return array_values( array_diff( $now, $items ) );
		}
		return $items;
	}

	/**
	 * Warnings for a change that lets personal pages into the cache (#108): shop or account pages
	 * taken out of cache_rejected_uri, logged-in visitors cached. Pure.
	 *
	 * @param mixed $before Value now.
	 * @param mixed $after  New value.
	 * @return string[]
	 */
	public static function warnings( string $field, $before, $after ): array {
		$out = array();
		if ( 'cache_rejected_uri' === $field ) {
			$lost = array();
			foreach ( self::PERSONAL as $page ) {
				$had = self::names_page( (array) $before, $page );
				if ( $had && ! self::names_page( (array) $after, $page ) ) {
					$lost[] = $page;
				}
			}
			if ( $lost ) {
				$out[] = 'The new list no longer keeps out of the cache: ' . implode( ', ', $lost ) . '. Those pages show a cart or an account: a visitor could see someone else\'s. Keep them unless the user knows why.';
			}
		}
		if ( 'wp_cache_not_logged_in' === $field && 0 === $after && 0 !== (int) $before ) {
			$out[] = 'With 0, pages are cached for logged-in visitors too: a page with a name or a cart could be shown to someone else.';
		}
		return $out;
	}

	/** Whether one item of a list names the page. Pure. */
	private static function names_page( array $list, string $page ): bool {
		foreach ( $list as $item ) {
			if ( is_string( $item ) && false !== stripos( $item, $page ) ) {
				return true;
			}
		}
		return false;
	}

	/**
	 * Why compression cannot be turned on here, as WP Super Cache's own page checks it; '' when it
	 * can (#108). Pure.
	 */
	public static function compression_refusal( bool $disabled_constant, string $zlib ): string {
		if ( $disabled_constant ) {
			return 'WPSC_DISABLE_COMPRESSION is defined on this site: WP Super Cache keeps compression off.';
		}
		if ( '1' === trim( $zlib ) || 'on' === strtolower( trim( $zlib ) ) ) {
			return 'zlib.output_compression is on in PHP: the server already compresses, and WP Super Cache refuses its own compression with it.';
		}
		return '';
	}

	/**
	 * What the settings mean for the speed of the site and for the personal pages: the values,
	 * then what is worth changing (#86 point 1, #87). Pure.
	 *
	 * @param array $raw  parse() of the file.
	 * @param bool  $shop Whether WooCommerce is active.
	 */
	public static function summary( array $raw, bool $shop ): array {
		$settings = array();
		foreach ( array_merge( array_keys( self::FIELDS ), self::SHOWN ) as $field ) {
			if ( array_key_exists( $field, $raw ) ) {
				$settings[ $field ] = $raw[ $field ];
			}
		}
		$advice = array();
		$on     = ! empty( $raw['cache_enabled'] );
		if ( ! $on ) {
			$advice[] = 'Caching is off (cache_enabled false): turn it on in Settings › WP Super Cache › Easy.';
		}
		$life    = (int) ( $raw['cache_max_time'] ?? 0 );
		$preload = ! empty( $raw['wp_cache_preload_on'] );
		if ( $on && $life > 0 && $life < 3600 && ! $preload ) {
			$advice[] = 'Cached pages live ' . $life . ' s and preload is off: a visitor after that waits for the whole page. Raise cache_max_time (e.g. 86400) with wp_cache_clear_on_post_edit on, or turn preload on.';
		}
		if ( $on && empty( $raw['wp_cache_clear_on_post_edit'] ) ) {
			$advice[] = 'The cache is not cleared when a page changes (wp_cache_clear_on_post_edit 0): visitors may see the old page until it expires.';
		}
		if ( $on && empty( $raw['cache_compression'] ) && empty( $raw['wp_cache_mod_rewrite'] ) ) {
			$advice[] = 'Compression is off (cache_compression 0): turn it on unless the server already compresses (check content-encoding with synenia/render-page).';
		}
		if ( $on && 0 === (int) ( $raw['wp_cache_not_logged_in'] ?? 0 ) ) {
			$advice[] = 'Pages are cached for logged-in visitors too (wp_cache_not_logged_in 0): a page with a name or a cart could be shown to someone else. Set it to 2.';
		}
		$uris    = array_map( 'strtolower', (array) ( $raw['cache_rejected_uri'] ?? array() ) );
		$missing = array();
		if ( $shop ) {
			foreach ( array( 'cart', 'checkout', 'my-account' ) as $page ) {
				$found = false;
				foreach ( $uris as $uri ) {
					$found = $found || false !== strpos( $uri, $page );
				}
				if ( ! $found ) {
					$missing[] = $page;
				}
			}
		}
		if ( $missing ) {
			$advice[] = 'The shop pages ' . implode( ', ', $missing ) . ' are not in cache_rejected_uri. WooCommerce asks not to cache them, but check with synenia/render-page twice that their second visit does not come from the cache; add them to cache_rejected_uri if it does.';
		}
		return array(
			'settings' => $settings,
			'expert'   => ! empty( $raw['wp_cache_mod_rewrite'] ),
			'advice'   => $advice,
		);
	}
}
