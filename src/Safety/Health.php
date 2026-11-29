<?php
/**
 * Loopback check: after a PHP file changes, load the site and see whether it still works.
 */

namespace Synenia\Safety;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

final class Health {

	/** Text WordPress prints when a fatal error stops the page. */
	const FATAL_MARKERS = array(
		'There has been a critical error on this website',
		'<b>Fatal error</b>',
		'PHP Fatal error',
		'Parse error: syntax error',
	);

	/**
	 * Requests the home page and the REST API index.
	 *
	 * @return array{ok: bool|null, checks: array, reason?: string}
	 *   ok = true (WordPress rendered), false (fatal error), null (could not verify).
	 */
	public static function check(): array {
		if ( function_exists( 'set_time_limit' ) ) {
			@set_time_limit( 60 ); // phpcs:ignore -- two loopbacks plus a possible restore.
		}

		$targets = array(
			'home' => add_query_arg( 'synenia-check', wp_generate_password( 8, false ), home_url( '/' ) ),
			'rest' => add_query_arg( 'synenia-check', wp_generate_password( 8, false ), rest_url() ),
		);

		$checks = array();
		foreach ( $targets as $key => $url ) {
			$started  = microtime( true );
			$response = wp_remote_get(
				$url,
				array(
					'timeout'     => 15,
					'redirection' => 3,
					'sslverify'   => false,
					'headers'     => array( 'Cache-Control' => 'no-cache' ),
				)
			);
			if ( is_wp_error( $response ) ) {
				$checks[ $key ] = array(
					'status' => null,
					'result' => 'unverified',
					'error'  => $response->get_error_message(),
				);
				continue;
			}
			$checks[ $key ] = self::row(
				$key,
				(int) wp_remote_retrieve_response_code( $response ),
				(string) wp_remote_retrieve_body( $response ),
				(int) round( ( microtime( true ) - $started ) * 1000 )
			);
		}
		return self::verdict( $checks );
	}

	/**
	 * What check() records for one answer: status, result, time, the blank flag, and the start of
	 * an error page (not of a blank one: there is nothing to read). Pure.
	 */
	public static function row( string $key, int $status, string $body, int $ms ): array {
		$judged = self::judge_check( $key, $status, $body );
		$row    = array(
			'status' => $status,
			'result' => $judged['result'],
			'ms'     => $ms,
		) + array_diff_key( $judged, array( 'result' => true ) );
		if ( 'fatal' === $row['result'] && empty( $row['blank'] ) ) {
			$row['excerpt'] = self::excerpt( $body );
		}
		return $row;
	}

	/**
	 * The outcome of the rows: false with a fatal one, null with one not verified (and why), else true. Pure.
	 *
	 * @return array{ok: bool|null, checks: array, reason?: string}
	 */
	private static function verdict( array $checks ): array {
		$fatal   = false;
		$reasons = array();
		foreach ( $checks as $key => $one ) {
			if ( 'fatal' === ( $one['result'] ?? '' ) ) {
				$fatal = true;
			} elseif ( 'unverified' === ( $one['result'] ?? '' ) ) {
				$reasons[] = null === ( $one['status'] ?? null ) ? $key . ': request failed (' . ( $one['error'] ?? '' ) . ')' : $key . ': HTTP ' . $one['status'];
			}
		}
		$out = array(
			'ok'     => $fatal ? false : ( $reasons ? null : true ),
			'checks' => $checks,
		);
		if ( null === $out['ok'] ) {
			$out['reason'] = 'Could not verify the site (' . implode( '; ', $reasons ) . '). Ask the user to open the site and check that it works.';
		}
		return $out;
	}

	/**
	 * The same check with a blank home counted as answering: for a site whose home was already
	 * blank before the change (a theme that never closes its HTML), so only new faults count. The
	 * blank flag stays for the facts. Pure.
	 */
	public static function without_blank( array $check ): array {
		if ( empty( $check['checks']['home']['blank'] ) ) {
			return $check;
		}
		$check['checks']['home']['result'] = 'ok';
		return array_diff_key( $check, array( 'ok' => true, 'checks' => true, 'reason' => true ) ) + self::verdict( (array) $check['checks'] );
	}

	/**
	 * How one loopback answered. Pure.
	 *
	 * @param string $key home or rest: only the home page can be a blank page.
	 * @return array{result: string, blank?: true} result: ok, fatal or unverified.
	 */
	public static function judge_check( string $key, int $status, string $body ): array {
		if ( 500 === $status || self::has_fatal_marker( $body ) ) {
			return array( 'result' => 'fatal' );
		}
		if ( 'home' === $key && self::is_blank( $status, $body ) ) {
			// A fatal error with display_errors off and no error page: a white screen.
			return array( 'result' => 'fatal', 'blank' => true );
		}
		if ( ( $status >= 200 && $status < 300 ) || 404 === $status ) {
			return array( 'result' => 'ok' );
		}
		// 401/403 (password protection, WAF), 503 (maintenance), other 5xx: PHP may not have run.
		return array( 'result' => 'unverified' );
	}

	/**
	 * Whether a page answered 2xx but came back blank or cut off: empty, or without its closing
	 * </html>. A short page that closes its HTML is not blank. Pure.
	 */
	public static function is_blank( int $status, string $body ): bool {
		if ( $status < 200 || $status >= 300 ) {
			return false;
		}
		return '' === trim( $body ) || false === stripos( $body, '</html>' );
	}

	/** Stylesheets checked on the home page. */
	const MAX_STYLES = 8;

	/**
	 * The stylesheets of this site linked by a page, the generated ones (uploads folder) first. Pure.
	 *
	 * @return string[] Absolute URLs.
	 */
	public static function stylesheets( string $html, string $home, string $uploads = '/wp-content/uploads/' ): array {
		$host = (string) wp_parse_url( $home, PHP_URL_HOST );
		$found = array();
		if ( preg_match_all( '/<link\b[^>]*>/i', $html, $tags ) ) {
			foreach ( $tags[0] as $tag ) {
				if ( ! preg_match( '/\brel\s*=\s*([\'"])[^\'"]*stylesheet[^\'"]*\1/i', $tag ) || ! preg_match( '/\bhref\s*=\s*([\'"])([^\'"]+)\1/i', $tag, $href ) ) {
					continue;
				}
				$url = html_entity_decode( $href[2], ENT_QUOTES );
				if ( 0 === strpos( $url, '//' ) ) {
					$url = ( (string) wp_parse_url( $home, PHP_URL_SCHEME ) ?: 'https' ) . ':' . $url;
				} elseif ( 0 === strpos( $url, '/' ) ) {
					$url = ( (string) wp_parse_url( $home, PHP_URL_SCHEME ) ?: 'https' ) . '://' . $host . $url;
				}
				if ( '' !== $host && (string) wp_parse_url( $url, PHP_URL_HOST ) === $host ) {
					$found[ $url ] = false !== strpos( $url, $uploads ) ? 0 : 1;
				}
			}
		}
		asort( $found );
		return array_slice( array_keys( $found ), 0, self::MAX_STYLES );
	}

	/**
	 * The home page as a visitor gets it (page cache included) and whether its stylesheets are
	 * there. A page cached before its CSS files were regenerated links files that answer 404: the
	 * site "works" and shows without style.
	 *
	 * @return array{checked: int, missing: string[]}|null Null when the page could not be read.
	 */
	public static function styles(): ?array {
		$args     = array(
			'timeout'     => 10,
			'redirection' => 3,
			'sslverify'   => false,
		);
		$response = wp_remote_get( home_url( '/' ), $args );
		if ( is_wp_error( $response ) || 200 !== (int) wp_remote_retrieve_response_code( $response ) ) {
			return null;
		}
		$uploads = wp_get_upload_dir();
		$path    = (string) wp_parse_url( (string) $uploads['baseurl'], PHP_URL_PATH );
		$urls    = self::stylesheets( (string) wp_remote_retrieve_body( $response ), home_url( '/' ), '' !== $path ? trailingslashit( $path ) : '/wp-content/uploads/' );
		$missing = array();
		foreach ( $urls as $url ) {
			$head = wp_remote_head( $url, array( 'timeout' => 5, 'sslverify' => false ) );
			if ( ! is_wp_error( $head ) && in_array( (int) wp_remote_retrieve_response_code( $head ), array( 404, 410 ), true ) ) {
				$missing[] = $url;
			}
		}
		return array(
			'checked' => count( $urls ),
			'missing' => $missing,
		);
	}

	/** Seconds the pages of the site may take in all; the ones left are reported as not read. */
	const PAGES_BUDGET = 15;

	/**
	 * How a page of the list answered. Pure.
	 *
	 * @return array{result: string, why: string} result: ok, broken or not_checked.
	 */
	public static function judge_page( int $status, string $body, string $text ): array {
		if ( $status >= 500 || self::has_fatal_marker( $body ) ) {
			return array( 'result' => 'broken', 'why' => 'error on the page (HTTP ' . $status . ')' );
		}
		if ( 404 === $status || 410 === $status ) {
			return array( 'result' => 'broken', 'why' => 'page not found (HTTP ' . $status . ')' );
		}
		if ( $status < 200 || $status >= 300 ) {
			// A redirect, a password, a firewall: the page itself was not read.
			return array( 'result' => 'not_checked', 'why' => 'HTTP ' . $status . ( $status >= 300 && $status < 400 ? ': the address redirects, list the final one' : ': the page asks for a sign-in or is blocked' ) );
		}
		if ( '' !== $text && false === stripos( html_entity_decode( wp_strip_all_tags( $body ), ENT_QUOTES ), $text ) ) {
			return array( 'result' => 'broken', 'why' => 'the text "' . $text . '" is not on the page' );
		}
		return array( 'result' => 'ok', 'why' => '' !== $text ? 'text found' : 'answers' );
	}

	/**
	 * Reads the pages listed for this site as a visitor: no cookies, no redirects followed.
	 *
	 * @param array<int, array{path: string, text: string}> $pages
	 * @return array<int, array{path: string, status: int|null, result: string, why: string, ms: int}>
	 */
	public static function pages( array $pages ): array {
		$out     = array();
		$started = microtime( true );
		foreach ( $pages as $page ) {
			if ( microtime( true ) - $started > self::PAGES_BUDGET ) {
				$out[] = array( 'path' => $page['path'], 'status' => null, 'result' => 'not_checked', 'why' => 'no time left: the other pages were slow', 'ms' => 0 );
				continue;
			}
			$from     = microtime( true );
			$response = wp_remote_get( home_url( $page['path'] ), array( 'timeout' => 6, 'redirection' => 0, 'sslverify' => false ) );
			$ms       = (int) round( ( microtime( true ) - $from ) * 1000 );
			if ( is_wp_error( $response ) ) {
				$out[] = array( 'path' => $page['path'], 'status' => null, 'result' => 'not_checked', 'why' => $response->get_error_message(), 'ms' => $ms );
				continue;
			}
			$status = (int) wp_remote_retrieve_response_code( $response );
			$out[]  = array( 'path' => $page['path'], 'status' => $status, 'ms' => $ms ) + self::judge_page( $status, (string) wp_remote_retrieve_body( $response ), (string) $page['text'] );
		}
		return $out;
	}

	/** The pages Site check reads besides the home page (Routines::active_pages(): chosen with Synenia Pro), read now. */
	public static function site_pages(): array {
		$pages = \Synenia\Kernel\Routines::active_pages();
		return $pages ? self::pages( $pages ) : array();
	}

	private static function has_fatal_marker( string $body ): bool {
		foreach ( self::FATAL_MARKERS as $marker ) {
			if ( false !== stripos( $body, $marker ) ) {
				return true;
			}
		}
		return false;
	}

	/**
	 * Readable start of an error page, with stack-trace call arguments hidden: on PHP 8.0/8.1
	 * with display_errors on, a trace of mysqli_real_connect() would show the DB password.
	 */
	public static function excerpt( string $body ): string {
		$text = trim( (string) preg_replace( '/\s+/', ' ', wp_strip_all_tags( $body ) ) );
		$text = (string) preg_replace( '/(\): [\w\\\\]+(?:(?:->|::)\w+)?\()(?:[^()]|\([^()]*\))*(\))/', '$1…$2', $text );
		return mb_substr( $text, 0, 600 );
	}
}
