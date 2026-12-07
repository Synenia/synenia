<?php
/**
 * The redirects of Rank Math (#105): what Synenia accepts before one is written, and the rows of
 * the table of the plugin ({prefix}rank_math_redirections). A wrong redirect hides pages from
 * search or sends visitors elsewhere: sources only on this site, never the home page or the
 * pages of WordPress itself, no regular expression that takes every address, no loop, no chain,
 * no destination on another site unless the user asked for it.
 */

namespace Synenia\Modules\Rank_Math;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

final class Redirects {

	/** How a source address is compared, as Rank Math names it. */
	const COMPARISONS = array( 'exact', 'contains', 'start', 'end', 'regex' );

	/** Codes Rank Math writes; 410 and 451 have no destination. */
	const CODES = array( 301, 302, 307, 410, 451 );

	/** Addresses that are never the source of a redirect (first part of the path). */
	const PROTECTED_PATHS = array( 'wp-admin', 'wp-login.php', 'wp-json', 'xmlrpc.php', 'wp-cron.php', 'wp-content', 'wp-includes' );

	/** Addresses of WordPress itself: a source that takes one of them is refused, whatever its comparison. */
	const PROTECTED_PROBES = array( 'wp-admin', 'wp-admin/edit.php', 'wp-login.php', 'wp-json/wp/v2/posts', 'xmlrpc.php', 'wp-cron.php', 'wp-content/uploads/2020/01/photo.jpg', 'wp-includes/js/jquery/jquery.js' );

	/** Ordinary addresses of a site: a source other than exact that takes two of them is too broad. */
	const PROBES = array( 'some-page', 'shop/product-x', 'blog/2020/01/hello-world', 'contact', 'about-us', 'category/news', 'product/blue-shirt', 'page/2', 'team', 'faq' );

	/** Shortest source for each comparison other than exact and regex. */
	const MIN_LENGTH = array(
		'contains' => 4,
		'start'    => 3,
		'end'      => 4,
	);

	/** Most sources in one redirect. */
	const MAX_SOURCES = 10;

	/**
	 * A source written as Rank Math keeps it: the path without the host of this site and without
	 * slashes around; null when it is an address of another site. Pure.
	 */
	public static function source_path( string $pattern, string $comparison, string $site_host ): ?string {
		$pattern = trim( $pattern );
		if ( 'regex' === $comparison ) {
			return $pattern;
		}
		if ( preg_match( '#^(?:https?:)?//([^/]*)(.*)$#i', $pattern, $m ) ) {
			if ( ! self::same_host( (string) preg_replace( '/:\d+$/', '', $m[1] ), $site_host ) ) {
				return null;
			}
			$pattern = $m[2];
		}
		return trim( $pattern, '/' );
	}

	/** Whether two hosts are the same site, with or without www. Pure. */
	private static function same_host( string $a, string $b ): bool {
		$bare = static fn( string $h ): string => (string) preg_replace( '/^www\./', '', strtolower( $h ) );
		return '' !== $a && $bare( $a ) === $bare( $b );
	}

	/**
	 * Whether a source takes an address (a path without the slash in front), the way Rank Math
	 * compares them (DB::compare_sources): exact without the final slash, contains, start and end
	 * on the text, regex with @ around. The address is tried with and without the final slash and
	 * decoded. Pure.
	 */
	public static function takes( string $pattern, string $comparison, string $path ): bool {
		$forms = array_unique( array( $path, rtrim( $path, '/' ), rtrim( $path, '/' ) . '/', rawurldecode( $path ), strtolower( rawurldecode( rtrim( $path, '/' ) ) ) ) );
		foreach ( $forms as $uri ) {
			switch ( $comparison ) {
				case 'exact':
					$hit = strtolower( rawurldecode( trim( $pattern, '/' ) ) ) === strtolower( rtrim( $uri, '/' ) );
					break;
				case 'contains':
					$needle = rtrim( $pattern, '/' );
					$hit    = '' !== $needle && false !== strpos( $uri, $needle );
					break;
				case 'start':
					$hit = 0 === strpos( $uri, rtrim( $pattern, '/' ) );
					break;
				case 'end':
					$needle = rtrim( $pattern, '/' );
					$hit    = '' === $needle || substr( $uri, -strlen( $needle ) ) === $needle;
					break;
				case 'regex':
					$hit = 1 === @preg_match( '@' . $pattern . '@', $uri ); // phpcs:ignore WordPress.PHP.NoSilencedErrors
					break;
				default:
					$hit = false;
			}
			if ( $hit ) {
				return true;
			}
		}
		return false;
	}

	/** Why a source cannot be used, or null. Pure. */
	public static function source_refusal( string $path, string $comparison ): ?string {
		if ( ! in_array( $comparison, self::COMPARISONS, true ) ) {
			return 'comparison takes: ' . implode( ', ', self::COMPARISONS ) . '.';
		}
		if ( 'regex' === $comparison && ( '' === $path || false === @preg_match( '@' . $path . '@', '' ) ) ) { // phpcs:ignore WordPress.PHP.NoSilencedErrors
			return 'the regular expression ' . $path . ' is not valid (Rank Math writes it between @).';
		}
		if ( 'exact' === $comparison && '' === trim( rawurldecode( $path ), '/' ) ) {
			return 'the home page is never redirected from here.';
		}
		if ( 'regex' !== $comparison && strlen( $path ) < ( self::MIN_LENGTH[ $comparison ] ?? 1 ) ) {
			return 'a source of type ' . $comparison . ' shorter than ' . self::MIN_LENGTH[ $comparison ] . ' characters would take too many addresses.';
		}
		$first = strtolower( (string) strtok( rawurldecode( $path ), '/?' ) );
		if ( 'exact' === $comparison && in_array( $first, self::PROTECTED_PATHS, true ) ) {
			return 'addresses of WordPress itself (' . $first . ') are never redirected.';
		}
		if ( 'exact' !== $comparison ) {
			$taken = array_filter( self::PROBES, static fn( string $probe ): bool => self::takes( $path, $comparison, $probe ) );
			if ( count( $taken ) >= 2 || self::takes( $path, $comparison, '' ) ) {
				return 'the source ' . $path . ' (' . $comparison . ') would take almost every address of the site (for example ' . implode( ', ', array_slice( $taken, 0, 2 ) ) . '): make it narrower.';
			}
		}
		foreach ( self::PROTECTED_PROBES as $probe ) {
			if ( self::takes( $path, $comparison, $probe ) ) {
				return 'the source would take addresses of WordPress itself (' . $probe . '): they are never redirected.';
			}
		}
		return null;
	}

	/**
	 * Where a destination leads, the way Rank Math reads it (add_destination, Url::is_relative):
	 * kind "site" with the path on this site, kind "other" for another site, kind "bad" with why
	 * it is not an address of a page. A destination starting with // is on the host named after
	 * it, as browsers read it. Pure.
	 *
	 * @return array{kind: string, path?: string, why?: string}
	 */
	public static function destination( string $url, string $site_host ): array {
		$url = trim( $url );
		if ( preg_match( '/[\x00-\x20\x7f\\\\]/', $url ) ) {
			return array(
				'kind' => 'bad',
				'why'  => 'url_to must be an address of a page, without spaces, control characters or backslashes.',
			);
		}
		$schemed = (bool) preg_match( '#^[a-z][a-z0-9+.-]*:#i', $url );
		if ( $schemed && ! preg_match( '#^https?://#i', $url ) ) {
			return array(
				'kind' => 'bad',
				'why'  => 'url_to must be an address of a page (http or https).',
			);
		}
		if ( $schemed || 0 === strpos( $url, '//' ) ) {
			$parts = parse_url( $schemed ? $url : 'https:' . $url ); // phpcs:ignore WordPress.WP.AlternativeFunctions.parse_url_parse_url -- pure, no WordPress here.
			$host  = is_array( $parts ) ? (string) ( $parts['host'] ?? '' ) : '';
			if ( '' === $host || ! preg_match( '/^[a-z0-9.-]+$/i', $host ) ) {
				return array(
					'kind' => 'bad',
					'why'  => 'url_to has no valid host: write the whole address (https://example.com/page) or a path of this site (/page/).',
				);
			}
			if ( ! self::same_host( $host, $site_host ) ) {
				return array( 'kind' => 'other' );
			}
			return array(
				'kind' => 'site',
				'path' => trim( (string) ( $parts['path'] ?? '' ), '/' ),
			);
		}
		return array(
			'kind' => 'site',
			'path' => trim( (string) strtok( $url, '?#' ), '/' ),
		);
	}

	/**
	 * Why a destination cannot be used, or null: on this site (or another site only when the
	 * user asked), not taken by a source of the same redirect. Pure.
	 *
	 * @param array[] $sources Sources of the redirect: pattern and comparison (as Synenia reads them).
	 */
	public static function destination_refusal( string $url, int $code, array $sources, string $site_host, bool $external ): ?string {
		if ( in_array( $code, array( 410, 451 ), true ) ) {
			return '' === trim( $url ) ? null : 'a ' . $code . ' has no destination: leave url_to empty.';
		}
		if ( '' === trim( $url ) ) {
			return 'url_to is the address the visitors go to.';
		}
		$to = self::destination( $url, $site_host );
		if ( 'bad' === $to['kind'] ) {
			return $to['why'];
		}
		if ( 'other' === $to['kind'] ) {
			if ( ! $external ) {
				return 'url_to is on another site: a redirect there sends the visitors and the search engines away. Only when the user asked for it in this conversation, call again with external true.';
			}
			return preg_match( '#^https://#i', trim( $url ) ) ? null : 'url_to on another site must start with https://.';
		}
		foreach ( $sources as $source ) {
			if ( self::takes( (string) $source['pattern'], (string) $source['comparison'], (string) $to['path'] ) ) {
				return 'url_to is taken by the source ' . $source['pattern'] . ' (' . $source['comparison'] . ') of this redirect: the visitors would go round in a loop.';
			}
		}
		return null;
	}

	/** Whether the redirections of Rank Math can be written on this site: null, or why not. */
	public static function unavailable(): ?string {
		if ( ! class_exists( '\RankMath\Redirections\DB' ) || ! class_exists( '\RankMath\Helper' ) ) {
			return 'This version of Rank Math has no redirections: the user adds them in wp-admin.';
		}
		if ( ! in_array( 'redirections', (array) get_option( 'rank_math_modules', array() ), true ) ) {
			return 'The Redirections module of Rank Math is off. It can be turned on in Rank Math › Dashboard (or with synenia/rank-math-set-module-status after the user\'s yes): it creates its own tables.';
		}
		return null;
	}

	/** The table of the redirections. */
	public static function table(): string {
		global $wpdb;
		return $wpdb->prefix . 'rank_math_redirections';
	}

	/** One row by id, any status, or null. */
	public static function row( int $id ): ?array {
		global $wpdb;
		$row = $wpdb->get_row( $wpdb->prepare( 'SELECT * FROM ' . self::table() . ' WHERE id = %d', $id ), ARRAY_A ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery, WordPress.DB.PreparedSQL.NotPrepared
		return is_array( $row ) ? $row : null;
	}

	/** The row whose first source is this one (as Rank Math keeps it), or null. */
	public static function row_by_source( string $comparison, string $path ): ?array {
		global $wpdb;
		$like = '%' . $wpdb->esc_like( 's:7:"pattern";s:' . strlen( $path ) . ':"' . $path . '";' ) . '%';
		$rows = $wpdb->get_results( $wpdb->prepare( 'SELECT * FROM ' . self::table() . ' WHERE sources LIKE %s ORDER BY id', $like ), ARRAY_A ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery, WordPress.DB.PreparedSQL.NotPrepared
		foreach ( (array) $rows as $row ) {
			$sources = maybe_unserialize( $row['sources'] );
			foreach ( is_array( $sources ) ? $sources : array() as $source ) {
				if ( ( $source['pattern'] ?? null ) === $path && ( $source['comparison'] ?? null ) === $comparison ) {
					return $row;
				}
			}
		}
		return null;
	}

	/**
	 * The sources as Rank Math writes them (Redirection::add_sources, without touching its cache):
	 * exact paths decoded and with the folder of the site, the others filtered, regular expressions
	 * with their backslashes doubled (Rank Math takes them off when it compares, DB::get_clean_pattern).
	 * The journal finds the redirect by the first of them. Empty when Rank Math refuses them all.
	 *
	 * @param array[] $sources pattern and comparison, as Synenia reads them.
	 */
	public static function as_rank_math( array $sources ): array {
		if ( ! class_exists( '\RankMath\Redirections\Redirection' ) ) {
			return array();
		}
		$redirect = new \RankMath\Redirections\Redirection( array(), true );
		foreach ( $sources as $source ) {
			$pattern = (string) $source['pattern'];
			$redirect->add_source( 'regex' === $source['comparison'] ? addslashes( $pattern ) : $pattern, (string) $source['comparison'] );
		}
		$out = $redirect->has_sources() ? (array) $redirect->sources : array();
		return array_values( array_map( static fn( array $s ): array => array( 'pattern' => (string) $s['pattern'], 'comparison' => (string) $s['comparison'] ), $out ) );
	}

	/** The sources of a row as Synenia reads them: regular expressions without the doubled backslashes, text decoded. */
	public static function sources_of( array $row ): array {
		$sources = maybe_unserialize( $row['sources'] );
		$out     = array();
		foreach ( is_array( $sources ) ? $sources : array() as $source ) {
			$comparison = (string) ( $source['comparison'] ?? 'exact' );
			$pattern    = (string) ( $source['pattern'] ?? '' );
			$out[]      = array(
				'pattern'    => 'regex' === $comparison ? stripslashes( $pattern ) : html_entity_decode( $pattern, ENT_QUOTES ),
				'comparison' => $comparison,
			);
		}
		return $out;
	}

	/** The rows of the table, any status, up to 5000 (a site with more is refused before it is read). */
	private static function rows(): array {
		global $wpdb;
		return (array) $wpdb->get_results( 'SELECT id, sources, url_to, status FROM ' . self::table() . ' ORDER BY id LIMIT 5000', ARRAY_A ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery, WordPress.DB.PreparedSQL.NotPrepared
	}

	/**
	 * Why these sources and this destination cannot be written next to the other redirects of the
	 * site, or null:
	 * - a source already in another redirect (any status): Rank Math would make a second one;
	 * - the destination taken by an active redirect: a chain (send the visitors to the final page);
	 * - a source that is the destination of an active redirect: the same chain from the other side.
	 *
	 * @param array[]     $sources As Rank Math writes them (as_rank_math()).
	 * @param string|null $to_path The destination on this site, or null (another site, 410, 451).
	 * @param int         $skip    The redirect being changed.
	 */
	public static function conflict( array $sources, ?string $to_path, int $skip, string $site_host ): ?string {
		$readable = array_map(
			static fn( array $s ): array => array(
				'pattern'    => 'regex' === $s['comparison'] ? stripslashes( $s['pattern'] ) : html_entity_decode( $s['pattern'], ENT_QUOTES ),
				'comparison' => $s['comparison'],
			),
			$sources
		);
		foreach ( self::rows() as $row ) {
			if ( (int) $row['id'] === $skip ) {
				continue;
			}
			foreach ( self::sources_of( $row ) as $theirs ) {
				foreach ( $readable as $mine ) {
					if ( $theirs === $mine ) {
						return 'the source ' . $mine['pattern'] . ' is already in redirect ' . (int) $row['id'] . ' (' . $row['status'] . '): change that one with id ' . (int) $row['id'] . '.';
					}
				}
				if ( 'active' === $row['status'] && null !== $to_path && self::takes( $theirs['pattern'], $theirs['comparison'], $to_path ) ) {
					return 'url_to is itself redirected (redirect ' . (int) $row['id'] . ' to ' . $row['url_to'] . '): send the visitors straight to the final page.';
				}
			}
			if ( 'active' !== $row['status'] || '' === (string) $row['url_to'] ) {
				continue;
			}
			$theirs_to = self::destination( (string) $row['url_to'], $site_host );
			if ( 'site' !== $theirs_to['kind'] ) {
				continue;
			}
			foreach ( $readable as $mine ) {
				if ( self::takes( $mine['pattern'], $mine['comparison'], (string) $theirs_to['path'] ) ) {
					return 'redirect ' . (int) $row['id'] . ' sends the visitors to ' . $row['url_to'] . ', which the source ' . $mine['pattern'] . ' would redirect again: change redirect ' . (int) $row['id'] . ' to go straight to the final page instead.';
				}
			}
		}
		return null;
	}

	/** A row as the AI reads it. */
	public static function view( array $row ): array {
		return array(
			'id'          => (int) $row['id'],
			'sources'     => self::sources_of( $row ),
			'url_to'      => (string) $row['url_to'],
			'header_code' => (int) $row['header_code'],
			'status'      => (string) $row['status'],
			'hits'        => (int) ( $row['hits'] ?? 0 ),
		);
	}

	/** Empties the cache Rank Math keeps of a redirect. */
	public static function purge( int $id ): void {
		if ( class_exists( '\RankMath\Redirections\Cache' ) ) {
			\RankMath\Redirections\Cache::purge( $id );
		}
	}
}
