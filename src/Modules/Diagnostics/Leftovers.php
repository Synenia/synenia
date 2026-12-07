<?php
/**
 * What a move from a stage or an old domain left behind, when the move was not made with Synenia
 * (#118): a canonical of the home on another address, references to the old domain in options,
 * transients and post meta, a PHP log shared with another installation; and the global styles of
 * themes no longer active (#129), whose colours and fonts an agent could take for the site's.
 */

namespace Synenia\Modules\Diagnostics;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

final class Leftovers {

	/** Rows read per table, at most: the search must stay quick. */
	const ROWS = 300;

	/** Words that name a copy of a site in its host. */
	const STAGE_WORDS = array( 'stage', 'staging', 'dev', 'test', 'demo', 'preview', 'old', 'temp', 'tmp' );

	/**
	 * The other hosts named in the values that look like the site's own: the same base name on
	 * another host, or a host with a word of a copy (stage., dev., …). Host => times seen. Pure.
	 *
	 * @param string[] $values Texts (options, post meta).
	 * @return array<string, int>
	 */
	public static function other_hosts( array $values, string $home_host ): array {
		$home = strtolower( (string) preg_replace( '/^www\./', '', $home_host ) );
		$base = explode( '.', $home )[0];
		$out  = array();
		foreach ( $values as $value ) {
			if ( ! preg_match_all( '#https?:\\\\?/\\\\?/([a-z0-9.-]+\.[a-z]{2,})#i', (string) $value, $m ) ) {
				continue;
			}
			foreach ( $m[1] as $host ) {
				$host = strtolower( $host );
				$bare = (string) preg_replace( '/^www\./', '', $host );
				if ( $bare === $home ) {
					continue;
				}
				$words = preg_split( '/[.-]/', $bare ) ?: array();
				$same  = '' !== $base && ( in_array( $base, $words, true ) || 0 === strpos( $bare, $base . '.' ) );
				$copy  = (bool) array_intersect( $words, self::STAGE_WORDS ) && ( $same || false !== strpos( $bare, $home ) );
				if ( $same || $copy ) {
					$out[ $host ] = ( $out[ $host ] ?? 0 ) + 1;
				}
			}
		}
		arsort( $out );
		return $out;
	}

	/**
	 * The files named in a PHP log that are not under the root of this site: another installation
	 * writes in the same log (#118). Path => times. Pure.
	 *
	 * @param string[] $lines Lines of the log.
	 * @return array<string, int>
	 */
	public static function foreign_files( array $lines, string $root ): array {
		$root = rtrim( $root, '/' ) . '/';
		$out  = array();
		foreach ( $lines as $line ) {
			if ( preg_match( '# in (/[^ ]+\.php)(?: on line \d+|:\d+)#', (string) $line, $m ) && 0 !== strpos( $m[1], $root ) ) {
				$dir         = dirname( $m[1] );
				$out[ $dir ] = ( $out[ $dir ] ?? 0 ) + 1;
			}
		}
		arsort( $out );
		return $out;
	}

	/** Whether a canonical names another address than the home (scheme and host). Pure. */
	public static function canonical_elsewhere( string $canonical, string $home ): bool {
		if ( '' === trim( $canonical ) ) {
			return false;
		}
		$a = strtolower( (string) wp_parse_url( $canonical, PHP_URL_HOST ) );
		$b = strtolower( (string) wp_parse_url( $home, PHP_URL_HOST ) );
		return '' !== $a && $a !== $b;
	}

	/**
	 * The stylesheets whose global styles are kept but are not the active theme (#129). Pure.
	 *
	 * @param string[] $slugs post_name of the wp_global_styles posts.
	 * @return string[]
	 */
	public static function stale_styles( array $slugs, string $stylesheet ): array {
		$out = array();
		foreach ( $slugs as $slug ) {
			$theme = rawurldecode( (string) preg_replace( '/^wp-global-styles-/', '', (string) $slug ) );
			if ( '' !== $theme && $theme !== $stylesheet ) {
				$out[] = $theme;
			}
		}
		return array_values( array_unique( $out ) );
	}

	/** Other hosts in the transients only, for agent-context: a cached value can put the old address in the pages. */
	public static function in_transients(): array {
		global $wpdb;
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery
		$rows = (array) $wpdb->get_col( $wpdb->prepare( "SELECT option_value FROM {$wpdb->options} WHERE option_name LIKE %s AND option_value LIKE %s LIMIT %d", $wpdb->esc_like( '_transient_' ) . '%', '%://%', self::ROWS ) );
		return self::other_hosts( $rows, (string) wp_parse_url( home_url(), PHP_URL_HOST ) );
	}

	/** Everything, for health-summary. */
	public static function find( array $log_lines ): array {
		global $wpdb;
		$home = (string) wp_parse_url( home_url(), PHP_URL_HOST );
		// phpcs:disable WordPress.DB.DirectDatabaseQuery
		$options = (array) $wpdb->get_col( $wpdb->prepare( "SELECT option_value FROM {$wpdb->options} WHERE option_value LIKE %s AND option_name NOT LIKE %s LIMIT %d", '%://%', $wpdb->esc_like( 'synenia' ) . '%', self::ROWS * 3 ) );
		$meta    = (array) $wpdb->get_col( $wpdb->prepare( "SELECT meta_value FROM {$wpdb->postmeta} WHERE meta_value LIKE %s LIMIT %d", '%://%', self::ROWS ) );
		$styles  = (array) $wpdb->get_col( "SELECT post_name FROM {$wpdb->posts} WHERE post_type = 'wp_global_styles'" );
		// phpcs:enable
		$out = array(
			'other_hosts'  => self::other_hosts( array_merge( $options, $meta ), $home ),
			'shared_log'   => self::foreign_files( $log_lines, (string) \Synenia\Storage\Paths::root() ),
			'stale_styles' => self::stale_styles( $styles, get_stylesheet() ),
			'canonical'    => null,
		);
		$port = wp_parse_url( home_url(), PHP_URL_PORT );
		$page = \Synenia\Modules\Content\Page_Reader::fetch( home_url( '/' ), \Synenia\Kernel\Host::normalize( home_url() ), is_int( $port ) ? $port : null );
		if ( ! is_wp_error( $page ) && 200 === (int) $page['status'] ) {
			$canonical = (string) ( \Synenia\Modules\Content\Page_Reader::parse( (string) $page['body'], (string) $page['url'], $home )['canonical'] ?? '' );
			if ( self::canonical_elsewhere( $canonical, home_url( '/' ) ) ) {
				$out['canonical'] = $canonical;
			}
		}
		return $out;
	}

	/** One line each for attention. Pure. */
	public static function lines( array $found ): array {
		$out = array();
		if ( ! empty( $found['canonical'] ) ) {
			$out[] = 'The canonical of the home is ' . $found['canonical'] . ', another address than the site: a cached value (often a transient of a language plugin) or a setting still names the old one. synenia/render-page on the home, then clear the caches.';
		}
		$hosts = (array) ( $found['other_hosts'] ?? array() );
		if ( $hosts ) {
			$list = array();
			foreach ( array_slice( $hosts, 0, 3, true ) as $host => $n ) {
				$list[] = $host . ' (' . $n . ')';
			}
			$out[] = 'Options or post meta still name another address of this site: ' . implode( ', ', $list ) . '. The move left them behind: the procedure migration (synenia/migration-scan with that address) finds and replaces them.';
		}
		$log = (array) ( $found['shared_log'] ?? array() );
		if ( $log ) {
			$out[] = 'The PHP log has errors of files outside this site (' . implode( ', ', array_slice( array_keys( $log ), 0, 2 ) ) . '): it is shared with another installation, and those errors are not this site\'s.';
		}
		$styles = (array) ( $found['stale_styles'] ?? array() );
		if ( $styles ) {
			$out[] = 'Global styles of themes no longer active are kept (' . implode( ', ', array_slice( $styles, 0, 3 ) ) . '): their colours and fonts are not the site\'s. Read palette and fonts with synenia/get-global-styles, never from the database; the leftovers can go with the cleanup.';
		}
		return $out;
	}
}
