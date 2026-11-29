<?php
/**
 * File abilities, the reading side: read, list, search. Writing, editing and deleting are in
 * File_Writer.
 */

namespace Synenia\Modules\Files;

use Synenia\Storage\Paths;
use Synenia\Output\Scrubber;

use WP_Error;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

final class Files {

	const MAX_READ_BYTES   = 10485760; // 10 MB.
	const MAX_SEARCH_BYTES = 2097152;  // 2 MB per file.
	const MAX_WRITE_BYTES  = 5242880;  // 5 MB.

	/** Folders skipped by search and list unless the path points inside them. */
	const SKIP_DIRS = array( 'node_modules', '.git', '.svn', 'cache' );

	public static function is_binary( string $sample ): bool {
		return false !== strpos( $sample, "\0" );
	}


	/** Source of a readable text file, or an error. */
	public static function read_text( string $absolute ) {
		if ( ! is_file( $absolute ) ) {
			return new WP_Error( 'synenia_not_file', 'Not a file: ' . Paths::relative( $absolute ) );
		}
		if ( filesize( $absolute ) > self::MAX_READ_BYTES ) {
			return new WP_Error( 'synenia_too_large', 'File larger than 10 MB: ' . Paths::relative( $absolute ) );
		}
		$content = @file_get_contents( $absolute ); // phpcs:ignore
		if ( false === $content ) {
			return new WP_Error( 'synenia_read_failed', 'Could not read ' . Paths::relative( $absolute ) );
		}
		if ( self::is_binary( substr( $content, 0, 8192 ) ) ) {
			return new WP_Error( 'synenia_binary', 'Binary file, not shown: ' . Paths::relative( $absolute ) . ' (' . strlen( $content ) . ' bytes)' );
		}
		return $content;
	}

	public static function info( string $absolute ): array {
		$is_dir = is_dir( $absolute );
		return array(
			'path'     => Paths::relative( $absolute ),
			'type'     => $is_dir ? 'dir' : ( is_link( $absolute ) ? 'link' : 'file' ),
			'size'     => $is_dir ? null : (int) @filesize( $absolute ), // phpcs:ignore
			'modified' => gmdate( 'c', (int) @filemtime( $absolute ) ), // phpcs:ignore
			'writable' => wp_is_writable( $absolute ),
		);
	}

	public static function read( array $input ) {
		$path = (string) ( $input['path'] ?? '' );

		if ( Paths::is_wp_config_request( $path ) ) {
			$config  = (string) Paths::wp_config();
			$content = Scrubber::wp_config( (string) file_get_contents( $config ) );
			$note    = 'Secret values are redacted. Do not copy [redacted] back into the file.';
		} else {
			$absolute = Paths::resolve( $path );
			if ( is_wp_error( $absolute ) ) {
				return $absolute;
			}
			$content = self::read_text( $absolute );
			if ( is_wp_error( $content ) ) {
				return $content;
			}
			$config = $absolute;
			$note   = null;
		}

		$lines  = preg_split( "/\r\n|\n|\r/", $content );
		$total  = count( $lines );
		$offset = max( 1, (int) ( $input['offset'] ?? 1 ) );
		$limit  = max( 1, min( 5000, (int) ( $input['limit'] ?? 2000 ) ) );
		$slice  = array_slice( $lines, $offset - 1, $limit );

		$out = array(
			'path'        => Paths::relative( $config ),
			'total_lines' => $total,
			'from_line'   => $offset,
			'to_line'     => $offset + count( $slice ) - 1,
			'truncated'   => $offset + count( $slice ) - 1 < $total,
			'size'        => strlen( $content ),
			'modified'    => gmdate( 'c', (int) filemtime( $config ) ),
			'content'     => implode( "\n", $slice ),
		);
		if ( $note ) {
			$out['note'] = $note;
		}
		return $out;
	}

	public static function list_dir( array $input ) {
		$absolute = Paths::resolve( (string) ( $input['path'] ?? '' ) );
		if ( is_wp_error( $absolute ) ) {
			return $absolute;
		}
		if ( ! is_dir( $absolute ) ) {
			return new WP_Error( 'synenia_not_dir', 'Not a folder: ' . Paths::relative( $absolute ) );
		}
		$depth   = max( 1, min( 4, (int) ( $input['depth'] ?? 1 ) ) );
		$hidden  = ! empty( $input['include_hidden'] );
		$max     = 1000;
		$entries = array();
		$stack   = array( array( $absolute, 1 ) );

		while ( $stack && count( $entries ) < $max ) {
			list( $dir, $level ) = array_shift( $stack );
			$names = @scandir( $dir ); // phpcs:ignore
			if ( false === $names ) {
				continue;
			}
			foreach ( $names as $name ) {
				if ( '.' === $name || '..' === $name || ( ! $hidden && '.' === $name[0] ) ) {
					continue;
				}
				$child = $dir . '/' . $name;
				if ( Paths::is_denied( $child ) ) {
					continue;
				}
				$entries[] = self::info( $child );
				if ( count( $entries ) >= $max ) {
					break;
				}
				if ( $level < $depth && is_dir( $child ) && ! is_link( $child ) && ! in_array( $name, self::SKIP_DIRS, true ) ) {
					$stack[] = array( $child, $level + 1 );
				}
			}
		}

		return array(
			'path'      => Paths::relative( $absolute ),
			'entries'   => $entries,
			'truncated' => count( $entries ) >= $max,
		);
	}

	public static function search( array $input ) {
		$absolute = Paths::resolve( (string) ( $input['path'] ?? 'wp-content' ) );
		if ( is_wp_error( $absolute ) ) {
			return $absolute;
		}
		$pattern = (string) ( $input['pattern'] ?? '' );
		if ( '' === $pattern ) {
			return new WP_Error( 'synenia_bad_pattern', 'Empty pattern.' );
		}
		$flags = empty( $input['case_sensitive'] ) ? 'i' : '';
		$regex = ! empty( $input['regex'] ) ? '~' . str_replace( '~', '\~', $pattern ) . '~u' . $flags : '~' . preg_quote( $pattern, '~' ) . '~u' . $flags;
		if ( false === @preg_match( $regex, '' ) ) { // phpcs:ignore
			return new WP_Error( 'synenia_bad_pattern', 'Invalid regular expression.' );
		}

		$include  = (string) ( $input['include'] ?? '' );
		$max      = max( 1, min( 500, (int) ( $input['max_results'] ?? 50 ) ) );
		$deadline = microtime( true ) + 20;
		$skip     = array(
			Paths::data_dir( 'journal' ),
			str_replace( '\\', '/', (string) ( realpath( wp_get_upload_dir()['basedir'] ) ?: '' ) ),
		);
		$config   = Paths::wp_config();

		$results = array();
		$scanned = 0;
		$stopped = null;
		$stack   = is_dir( $absolute ) ? array( $absolute ) : array();
		$files   = is_file( $absolute ) ? array( $absolute ) : array();

		while ( ( $stack || $files ) && null === $stopped ) {
			if ( ! $files ) {
				$dir   = array_shift( $stack );
				$names = @scandir( $dir ); // phpcs:ignore
				foreach ( false === $names ? array() : $names as $name ) {
					if ( '.' === $name || '..' === $name ) {
						continue;
					}
					$child = $dir . '/' . $name;
					if ( Paths::is_denied( $child ) || is_link( $child ) ) {
						continue;
					}
					if ( is_dir( $child ) ) {
						$skipped = in_array( $name, self::SKIP_DIRS, true );
						foreach ( $skip as $s ) {
							$skipped = $skipped || ( '' !== $s && $child === $s && ! Paths::is_inside( $absolute, $s ) );
						}
						if ( ! $skipped ) {
							$stack[] = $child;
						}
					} elseif ( '' === $include || fnmatch( $include, $name ) ) {
						$files[] = $child;
					}
				}
				continue;
			}

			$file = array_shift( $files );
			if ( $file === $config || filesize( $file ) > self::MAX_SEARCH_BYTES ) {
				continue;
			}
			$content = @file_get_contents( $file ); // phpcs:ignore
			++$scanned;
			if ( false === $content || self::is_binary( substr( $content, 0, 8192 ) ) || ! preg_match( $regex, $content ) ) {
				continue;
			}
			foreach ( preg_split( "/\r\n|\n|\r/", $content ) as $i => $line ) {
				if ( preg_match( $regex, $line ) ) {
					$results[] = array(
						'path' => Paths::relative( $file ),
						'line' => $i + 1,
						'text' => mb_substr( trim( $line ), 0, 300 ),
					);
					if ( count( $results ) >= $max ) {
						$stopped = 'max_results';
						break;
					}
				}
			}
			if ( microtime( true ) > $deadline ) {
				$stopped = 'time_limit';
			}
		}

		return array(
			'path'          => Paths::relative( $absolute ),
			'matches'       => $results,
			'files_scanned' => $scanned,
			'stopped'       => $stopped,
			'note'          => 'Skipped: uploads (unless searched directly), node_modules, .git, cache folders, files over 2 MB, binary files, wp-config.php.',
		);
	}
}
