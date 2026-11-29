<?php
/**
 * The part of a site health check that is the same on every site, in one reading: updates, PHP
 * errors of the last day, scheduled events, emails, caches. Short on purpose: each area names
 * the ability that has the details. The functions that reduce the data are pure.
 */

namespace Synenia\Modules\Diagnostics;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

final class Health {

	/** @param array $list Result of Site\Updates::list(). */
	public static function updates( array $list ): array {
		$plugins = (array) ( $list['plugins'] ?? array() );
		$themes  = (array) ( $list['themes'] ?? array() );
		$stuck   = array();
		foreach ( array_merge( $plugins, $themes ) as $row ) {
			if ( is_array( $row ) && empty( $row['package'] ) ) {
				$stuck[] = (string) ( $row['name'] ?? '' );
			}
		}
		return array(
			'checked_at' => $list['checked_at'] ?? null,
			'core'       => $list['core']['available'] ?? null,
			'plugins'    => count( $plugins ),
			'themes'     => count( $themes ),
			'no_package' => array_values( array_filter( $stuck ) ),
		);
	}

	/**
	 * Fatal errors and warnings among the lines of a PHP log written in the last 24 hours. A line
	 * without a readable date does not count.
	 *
	 * @param string[] $lines Log lines, oldest first.
	 */
	public static function errors( array $lines, int $now ): array {
		$fatal  = 0;
		$other  = 0;
		$last   = null;
		$sample = array();
		foreach ( $lines as $line ) {
			$line = (string) $line;
			if ( ! preg_match( '/^\[([^\]]+)\]\s*(.*)$/', $line, $m ) ) {
				continue;
			}
			$time = strtotime( $m[1] );
			if ( false === $time || $time < $now - 86400 ) {
				continue;
			}
			if ( preg_match( '/PHP (Fatal|Parse) error|Uncaught /i', $m[2] ) ) {
				++$fatal;
				$last = mb_substr( $line, 0, 300 );
			} elseif ( preg_match( '/PHP (Warning|Deprecated|Notice)/i', $m[2] ) ) {
				++$other;
				// The same message repeated counts once here: the newest three different ones.
				$sample[ mb_substr( $m[2], 0, 200 ) ] = true;
			}
		}
		return array(
			'fatal_last_24h'    => $fatal,
			'warnings_last_24h' => $other,
			'warnings_sample'   => array_slice( array_reverse( array_keys( $sample ) ), 0, 3 ),
			'last_fatal'        => $last,
		);
	}

	/** @param array $cron Result of Diagnostics::cron(). */
	public static function cron( array $cron ): array {
		$hooks = array();
		foreach ( (array) ( $cron['events'] ?? array() ) as $event ) {
			if ( ! empty( $event['overdue'] ) ) {
				$hooks[] = (string) ( $event['hook'] ?? '' );
			}
		}
		return array(
			'wp_cron_disabled' => ! empty( $cron['disabled'] ),
			'events'           => (int) ( $cron['count'] ?? 0 ),
			'overdue'          => count( $hooks ),
			'overdue_hooks'    => array_slice( array_values( array_unique( array_filter( $hooks ) ) ), 0, 5 ),
		);
	}

	/** @param array[] $emails Rows of the email log, newest first. */
	public static function email( array $emails ): array {
		$failed = array_values( array_filter( $emails, static fn( $row ) => is_array( $row ) && empty( $row['ok'] ) ) );
		return array(
			'logged'     => count( $emails ),
			'failed'     => count( $failed ),
			'last_error' => $failed ? (string) ( $failed[0]['error'] ?? '' ) : null,
		);
	}

	/**
	 * What deserves a look, one line each. Empty when nothing does.
	 *
	 * @param array $parts updates, errors, cron, email (as the functions above return them), logging (bool),
	 *                     display (bool: PHP errors are shown to visitors).
	 * @return string[]
	 */
	public static function attention( array $parts ): array {
		$lines = array();
		$u     = (array) ( $parts['updates'] ?? array() );
		$n     = (int) ( $u['plugins'] ?? 0 ) + (int) ( $u['themes'] ?? 0 ) + ( empty( $u['core'] ) ? 0 : 1 );
		if ( $n > 0 ) {
			$lines[] = $n . ' update(s) pending: synenia/list-updates.';
		}
		if ( ! empty( $u['no_package'] ) ) {
			$lines[] = 'Updates that cannot be installed (no package, usually a license to renew): ' . implode( ', ', (array) $u['no_package'] ) . '.';
		}
		$e = (array) ( $parts['errors'] ?? array() );
		if ( (int) ( $e['fatal_last_24h'] ?? 0 ) > 0 ) {
			$lines[] = (int) $e['fatal_last_24h'] . ' fatal PHP error(s) in the last 24 hours: synenia/read-debug-log.';
		}
		if ( ! empty( $parts['display'] ) ) {
			$lines[] = 'PHP errors are shown to visitors (display_errors is on): a warning would appear in the pages. Turn it off in wp-config.php or at the hosting.';
		}
		if ( empty( $parts['logging'] ) ) {
			$lines[] = 'No PHP error log is being written: no errors here means nothing was recorded, not that there were none.';
		}
		$c = (array) ( $parts['cron'] ?? array() );
		if ( (int) ( $c['overdue'] ?? 0 ) > 0 ) {
			$lines[] = (int) $c['overdue'] . ' scheduled event(s) overdue: synenia/list-cron.';
		}
		$m = (array) ( $parts['email'] ?? array() );
		if ( (int) ( $m['failed'] ?? 0 ) > 0 ) {
			$lines[] = (int) $m['failed'] . ' email(s) failed: synenia/read-email-log.';
		}
		return $lines;
	}
}
