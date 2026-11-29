<?php
/**
 * Routine Error log (Base): in the step of the site check, notes how long each PHP error log is
 * before the change and reads only what was added after it, the check after the change included.
 * Fatal errors, parse errors and warnings that appeared are reported, as type and file:line only (a
 * log can hold paths and data of the site), at most ten. It never undoes anything: the site check
 * decides that.
 */

namespace Synenia\Kernel\Routines;

use Synenia\Kernel\Ability;
use Synenia\Kernel\Base_Routine;
use Synenia\Kernel\Call;
use Synenia\Kernel\Result;
use Synenia\Kernel\Routine_Registry;
use Synenia\Kernel\Routines;
use Synenia\Modules\Diagnostics\Diagnostics;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

final class Error_Log extends Base_Routine {

	const ID = 'error-log';

	/** The most read from one file after the change: the newest bytes. */
	const READ_MAX = 65536;

	/** The most errors listed. */
	const MAX_FACTS = 10;

	/** The longest place kept; a longer one, or one with other characters than these, is "unknown place". */
	const PLACE_PATTERN = '/^[A-Za-z0-9_.\/-]{1,200}$/';

	/** @var callable Returns the paths of the logs: Diagnostics::log_files(). */
	private $files;

	/** @var callable fn( string $file, int $offset, int $length ): string */
	private $read;

	/** @var Routine_Registry|null Where Site check is asked for its case; null: the routines of this site. */
	private $routines;

	/**
	 * @param callable|null         $files    The logs to read (tests pass their own).
	 * @param callable|null         $read     Reads $length bytes of $file from $offset (tests pass their own).
	 * @param Routine_Registry|null $routines Where Site check is (tests pass their own); null: Plugin::routines(), asked at call time.
	 */
	public function __construct( ?callable $files = null, ?callable $read = null, ?Routine_Registry $routines = null ) {
		$this->routines = $routines;
		$this->files = $files ?? array( Diagnostics::class, 'log_files' );
		$this->read  = $read ?? static fn( string $file, int $offset, int $length ): string => self::read( $file, $offset, $length );
	}

	public function id(): string {
		return self::ID;
	}

	public function points(): array {
		return array(
			array(
				'node'    => 'health',
				'phase'   => 'before',
				'does'    => array(
					__( 'Notes how long each PHP error log of the site is.', 'synenia' ),
				),
				'effect'  => 'observes',
				'options' => array(),
			),
			array(
				'node'    => 'health',
				'phase'   => 'after',
				'does'    => array(
					__( 'After the site check, reads only what was added, at most the last 64 KB of each log.', 'synenia' ),
					__( 'Fatal errors, parse errors and warnings that appeared are listed by type, file and line, and the AI is told. One that was already in the log before the change (a theme or plugin that writes it on every request) is counted apart, not as new, unless it is in a file the change touched.', 'synenia' ),
				),
				'effect'  => 'observes',
				'options' => array(),
			),
		);
	}

	public function info(): array {
		return array(
			'label' => __( 'Error log', 'synenia' ),
			'icon'  => 'warning',
			'what'  => __( 'Reads the PHP error log before and after a change and reports the new errors.', 'synenia' ),
			'limit' => __( 'It sees only what PHP writes to the log of this site; with logging off it has nothing to read.', 'synenia' ),
		);
	}

	/** How it stands here: the PHP error logs it can read. */
	public function state(): array {
		$count = count( $this->logs() );
		if ( $count ) {
			return array(
				'chip' => __( 'Works here', 'synenia' ),
				'tone' => 'ok',
				/* translators: %d: number of log files. */
				'text' => sprintf( _n( 'Reads %d PHP error log of this site.', 'Reads %d PHP error logs of this site.', $count, 'synenia' ), $count ),
			);
		}
		return array(
			'chip' => __( 'Nothing to read here', 'synenia' ),
			'tone' => 'muted',
			'text' => __( 'No PHP error log found on this site: PHP error logging is off, or the log is elsewhere. The routine is skipped until there is one.', 'synenia' ),
		);
	}

	/** Where Site check runs, with its case: the step it runs in. */
	public function runs_for( Ability $ability ): string {
		return Routines::runs_for( Routines::SITE_CHECK, $ability, $this->routines );
	}

	public function before( Call $call, string $node ): ?Result {
		// The site check decides per call (a file write that is not PHP is not checked): the same here.
		if ( ! isset( $call->context['health_before'] ) ) {
			$call->routine( self::ID, 'skipped', 'no site check in this call' );
			return null;
		}
		$offsets = array();
		foreach ( $this->logs() as $file ) {
			$offsets[ $file ] = self::size( $file );
		}
		if ( ! $offsets ) {
			$call->routine( self::ID, 'skipped', 'no error log readable on this site' );
			return null;
		}
		$call->context['error_log_offset'] = $offsets;
		// What the logs already held: an error a theme or plugin writes on every request is not new.
		$known = array();
		foreach ( $offsets as $file => $size ) {
			foreach ( self::errors( $this->lines( (string) $file, max( 0, $size - self::READ_MAX ), $size )[0] ) as $error ) {
				$known[ self::key( $error ) ] = true;
			}
		}
		$call->context['error_log_known'] = $known;
		$count                            = count( $offsets );
		$call->routine( self::ID, 'ran', 'noted the size of ' . $count . ( 1 === $count ? ' log' : ' logs' ) );
		return null;
	}

	public function after( Call $call, Result $result, string $node ): Result {
		$offsets = $call->context['error_log_offset'] ?? null;
		if ( ! is_array( $offsets ) ) {
			$call->routine( self::ID, 'skipped', isset( $call->context['health_before'] ) ? 'no error log readable on this site' : 'no site check in this call' );
			return $result;
		}
		$lines = array();
		$cut   = array();
		foreach ( $offsets as $file => $offset ) {
			list( $added, $bytes ) = $this->added( (string) $file, (int) $offset );
			$lines                 = array_merge( $lines, $added );
			if ( $bytes > self::READ_MAX ) {
				$cut[] = array( 'Log', 'read the last 64 KB of ' . (int) ceil( $bytes / 1024 ) . ' KB added' );
			}
		}
		$known  = (array) ( $call->context['error_log_known'] ?? array() );
		$own    = $this->own_places( $call );
		$new    = array();
		$before = 0;
		foreach ( self::errors( $lines ) as $error ) {
			if ( isset( $known[ self::key( $error ) ] ) && ! self::is_own( $error[1], $own ) ) {
				++$before;
			} else {
				$new[] = $error;
			}
		}
		$count   = count( $new );
		$errors  = array_slice( $new, 0, self::MAX_FACTS );
		$summary = ( 0 === $count ? 'no new errors' : $count . ( 1 === $count ? ' new error' : ' new errors' ) )
			. ( $cut ? ' in the last 64 KB' : '' )
			. ( $before ? ' · ' . $before . ' already in the log before' : '' );
		$call->routine( self::ID, 'ran', $summary, array_merge( $errors, $cut ) );
		if ( $count ) {
			$places             = array_map( static fn( array $e ): string => $e[0] . ' in ' . $e[1], $errors );
			$next               = ! empty( $call->context['discarded'] )
				? 'The change was undone; read them with synenia/read-debug-log before trying again.'
				: 'Read them with synenia/read-debug-log and check whether this change caused them.';
			$result->warnings[] = 'New PHP errors after this change: ' . implode( '; ', $places ) . ( $count > self::MAX_FACTS ? '; and ' . ( $count - self::MAX_FACTS ) . ' more' : '' ) . '. ' . $next;
		}
		return $result;
	}

	/**
	 * The PHP error logs of the site that can be read now.
	 *
	 * @return string[]
	 */
	public function logs(): array {
		$out = array();
		foreach ( (array) ( $this->files )() as $file ) {
			$file = (string) $file;
			if ( '' !== $file && is_readable( $file ) ) {
				$out[] = $file;
			}
		}
		return $out;
	}

	/**
	 * The places this call changed, as errors name them: files, and folders ending in "/". An error
	 * in one of them is new even if the log held it before: the change may have caused it again.
	 *
	 * @return string[]
	 */
	private function own_places( Call $call ): array {
		try {
			$targets = Copy::targets( $call );
		} catch ( \Throwable $e ) {
			return array();
		}
		$out = array();
		foreach ( (array) $targets as $target ) {
			if ( ! $target instanceof \Synenia\Journal\Target ) {
				continue;
			}
			if ( 'file' === $target->type ) {
				$out[] = self::relative( $target->id );
			} elseif ( 'folder' === $target->type ) {
				$out[] = rtrim( self::relative( $target->id ), '/' ) . '/';
			}
		}
		return $out;
	}

	/** Whether a place ("file:line") is in one of the places of the call. */
	private static function is_own( string $place, array $own ): bool {
		$colon = strrpos( $place, ':' );
		$file  = false === $colon ? $place : substr( $place, 0, $colon );
		foreach ( $own as $mine ) {
			if ( '/' === substr( $mine, -1 ) ? 0 === strpos( $file, $mine ) : $file === $mine ) {
				return true;
			}
		}
		return false;
	}

	/** The key of an error: its type and place. */
	private static function key( array $error ): string {
		return $error[0] . "\0" . $error[1];
	}

	/**
	 * The lines added to a file after $offset, and how many bytes were added (more than READ_MAX:
	 * only the newest were read). A log that shrank (emptied or rotated) is read from its start.
	 *
	 * @return array{0: string[], 1: int}
	 */
	private function added( string $file, int $offset ): array {
		if ( ! is_readable( $file ) ) {
			return array( array(), 0 );
		}
		$size  = self::size( $file );
		$start = $size < $offset ? 0 : $offset;
		return array( $this->lines( $file, $start, $size )[0], max( 0, $size - $start ) );
	}

	/**
	 * The lines of a file between two byte positions: at most the newest READ_MAX bytes, whole
	 * lines only, and whether the read was cut.
	 *
	 * @return array{0: string[], 1: bool}
	 */
	private function lines( string $file, int $start, int $end ): array {
		if ( $end <= $start ) {
			return array( array(), false );
		}
		$cut   = $end - $start > self::READ_MAX;
		$from  = $cut ? $end - self::READ_MAX : $start;
		$text  = (string) ( $this->read )( $file, $from, $end - $from );
		$lines = (array) preg_split( "/\r\n|\n|\r/", $text );
		if ( $cut ) {
			array_shift( $lines ); // Started in the middle of a line.
		}
		return array( array_values( array_filter( $lines, static fn( $line ): bool => '' !== trim( (string) $line ) ) ), $cut );
	}

	/**
	 * Fatal errors, parse errors and warnings among log lines, each type and place once, oldest
	 * first. Notices and deprecations are left out, as are the lines of a stack trace. A path with
	 * other characters than letters, digits, "_", ".", "/" and "-", or longer than 200, is "unknown
	 * place": it goes to the trace and to the AI. Pure.
	 *
	 * Health::errors() counts lines of the last day; here each error needs its place, and only what
	 * the change could have caused counts.
	 *
	 * @param string[] $lines
	 * @return array<int, array{0: string, 1: string}> Rows of type and "file:line".
	 */
	public static function errors( array $lines ): array {
		$out = array();
		foreach ( $lines as $line ) {
			if ( ! preg_match( '/^\[[^\]]+\]\s*PHP (Fatal error|Parse error|Warning):\s*(.*)$/', (string) $line, $m ) ) {
				continue;
			}
			$place = 'unknown place';
			if ( preg_match_all( '/ in (\S+?)(?: on line |:)(\d+)\b/', $m[2], $all, PREG_SET_ORDER ) ) {
				$last = end( $all );
				$path = self::relative( $last[1] );
				if ( preg_match( self::PLACE_PATTERN, $path ) ) {
					$place = $path . ':' . $last[2];
				}
			}
			$type                         = 'PHP ' . $m[1];
			$out[ $type . "\0" . $place ] = array( $type, $place );
		}
		return array_values( $out );
	}

	/** A path of the site without the folder it is installed in; outside it, the name of the file only. */
	private static function relative( string $path ): string {
		$path = str_replace( '\\', '/', $path );
		$root = rtrim( str_replace( '\\', '/', ABSPATH ), '/' ) . '/';
		if ( 0 === strpos( $path, $root ) ) {
			return substr( $path, strlen( $root ) );
		}
		return basename( $path );
	}

	private static function size( string $file ): int {
		clearstatcache( true, $file );
		return (int) @filesize( $file ); // phpcs:ignore WordPress.PHP.NoSilencedErrors -- a log can vanish between two reads.
	}

	/** Reads $length bytes of $file from $offset. */
	private static function read( string $file, int $offset, int $length ): string {
		$handle = @fopen( $file, 'rb' ); // phpcs:ignore WordPress.PHP.NoSilencedErrors, WordPress.WP.AlternativeFunctions
		if ( ! $handle ) {
			return '';
		}
		fseek( $handle, $offset );
		$text = fread( $handle, max( 0, min( $length, self::READ_MAX ) ) ); // phpcs:ignore WordPress.WP.AlternativeFunctions
		fclose( $handle ); // phpcs:ignore WordPress.WP.AlternativeFunctions
		return false === $text ? '' : $text;
	}
}
