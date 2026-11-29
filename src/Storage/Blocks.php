<?php
/**
 * The call log read as blocks of work: the calls of one MCP session, split where nothing happened
 * for a while. Nothing is asked of the agent and nothing is stored: the blocks are computed when
 * the log is read, so they exist for every origin (Synenia, other plugins, direct tools) and for
 * the entries written before this view existed. Pure.
 *
 * A block is not a request of the user: Synenia does not see what the user asks. It is the closest
 * thing the log knows without the agent declaring a task.
 */

namespace Synenia\Storage;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

final class Blocks {

	/** A pause longer than this, in seconds, starts a new block in the same session. */
	const GAP = 1800;

	/** Call types that change the site. */
	const WRITES = array( 'change', 'code', 'external', 'undo' );

	/** Outcomes that are not a success. */
	const PROBLEMS = array( 'error', 'blocked', 'restored' );

	/** Calls listed inside a block; the others are reached from the chronological view. */
	const SHOWN = 60;

	/** Session ids that mean "no session". */
	public static function has_session( string $session ): bool {
		return '' !== $session && 'none' !== $session;
	}

	/**
	 * @param array $rows Log rows (id, created "Y-m-d H:i:s" UTC, session_id, user_id, type, outcome,
	 *                    ability, client, app_password, reason), in any order.
	 * @return array Blocks, the newest first. Each: key, session, outside, first, last, seconds,
	 *               user_id, client, access, calls, changes, reads, problems, reason, writes
	 *               (ability => times), rows (oldest first, at most SHOWN), more.
	 */
	public static function group( array $rows, int $gap = self::GAP ): array {
		usort( $rows, static fn( $a, $b ) => (int) $a['id'] <=> (int) $b['id'] );
		$open = array(); // Session (or day, outside sessions) => index of its open block.
		/** @var array<int, array<string, mixed>> $blocks */
		$blocks = array();
		foreach ( $rows as $row ) {
			$session = (string) ( $row['session_id'] ?? '' );
			$inside  = self::has_session( $session );
			$time    = (int) strtotime( $row['created'] . ' UTC' );
			$kind    = $inside ? 'session' : self::outside_kind( $row );
			$slot    = $inside ? 's:' . $session : 'd:' . substr( (string) $row['created'], 0, 10 ) . ':' . $kind;
			$i       = $open[ $slot ] ?? null;
			if ( null === $i || ( $inside && $time - $blocks[ $i ]['end'] > $gap ) ) {
				$i            = count( $blocks );
				$open[ $slot ] = $i;
				$blocks[ $i ] = array(
					'key'      => $slot . ':' . (int) $row['id'],
					'session'  => $inside ? $session : '',
					'outside'  => ! $inside,
					'kind'     => $kind,
					'first'    => (string) $row['created'],
					'last'     => (string) $row['created'],
					'end'      => $time,
					'start'    => $time,
					'user_id'  => (int) ( $row['user_id'] ?? 0 ),
					'client'   => '',
					'access'   => '',
					'calls'    => 0,
					'changes'  => 0,
					'reads'    => 0,
					'problems' => 0,
					'reason'   => '',
					'request'  => '',
					'chapters' => array(),
					'refused'  => 0,
					'failed'   => 0,
					'put_back' => 0,
					'error'    => '',
					'read'     => array(),
					'writes'   => array(),
					'rows'     => array(),
					'more'     => 0,
				);
			}
			/** @var array<string, mixed> $block */
			$block           = $blocks[ $i ];
			$block['last']   = (string) $row['created'];
			$block['end']    = $time;
			$block['client'] = '' !== $block['client'] ? $block['client'] : (string) ( $row['client'] ?? '' );
			$block['access'] = '' !== $block['access'] ? $block['access'] : (string) ( $row['app_password'] ?? '' );
			if ( ! $block['user_id'] ) {
				$block['user_id'] = (int) ( $row['user_id'] ?? 0 );
			}
			++$block['calls'];
			$type  = (string) ( $row['type'] ?? '' );
			$write = in_array( $type, self::WRITES, true );
			// What the AI said the user asked for: the first one names the block, each new one opens a chapter.
			$said = trim( (string) ( $row['user_request'] ?? '' ) );
			if ( '' !== $said && ( ! $block['chapters'] || end( $block['chapters'] )['text'] !== $said ) ) {
				$block['chapters'][] = array(
					'at'   => (string) $row['created'],
					'id'   => (int) $row['id'],
					'text' => $said,
				);
				$block['request']    = '' !== $block['request'] ? $block['request'] : $said;
			}
			$outcome = (string) ( $row['outcome'] ?? '' );
			if ( in_array( $outcome, self::PROBLEMS, true ) ) {
				++$block['problems'];
				++$block[ 'blocked' === $outcome ? 'refused' : ( 'restored' === $outcome ? 'put_back' : 'failed' ) ];
				if ( '' === $block['error'] ) {
					$block['error'] = Activity::error_code( $row );
				}
			} elseif ( $write ) {
				++$block['changes'];
				$name                     = (string) $row['ability'];
				$block['writes'][ $name ] = ( $block['writes'][ $name ] ?? 0 ) + 1;
				if ( '' === $block['reason'] && '' !== trim( (string) ( $row['reason'] ?? '' ) ) ) {
					$block['reason'] = trim( (string) $row['reason'] );
				}
			} elseif ( 'read' === $type ) {
				++$block['reads'];
				$name                   = (string) $row['ability'];
				$block['read'][ $name ] = ( $block['read'][ $name ] ?? 0 ) + 1;
			}
			if ( count( $block['rows'] ) < self::SHOWN ) {
				$block['rows'][] = $row;
			} else {
				++$block['more'];
			}
			$blocks[ $i ] = $block;
		}
		foreach ( $blocks as $i => $block ) {
			arsort( $block['writes'] );
			arsort( $block['read'] );
			$blocks[ $i ]['writes']  = $block['writes'];
			$blocks[ $i ]['read']    = $block['read'];
			$blocks[ $i ]['seconds'] = $block['end'] - $block['start'];
			unset( $blocks[ $i ]['end'], $blocks[ $i ]['start'] );
		}
		usort( $blocks, static fn( $a, $b ) => strcmp( $b['last'], $a['last'] ) );
		return $blocks;
	}

	/**
	 * What the calls made outside a session are: attempts to connect that were refused before
	 * signing in (an MCP request of nobody), requests on the REST API of WordPress that did not go
	 * through Synenia's server, or anything else (a plugin calling an ability, an old entry).
	 */
	public static function outside_kind( array $row ): string {
		$source = (string) ( $row['source'] ?? '' );
		if ( 'rest' === $source ) {
			return 'direct';
		}
		return 'mcp' === $source && 0 === (int) ( $row['user_id'] ?? 0 ) ? 'attempts' : 'other';
	}

	/**
	 * The most used tools of a list, by short name: "update-plugin ×3, write-file +2".
	 *
	 * @param array<string, int> $counts Tool => times, the most used first.
	 */
	public static function names( array $counts, int $max = 3 ): string {
		$parts = array();
		foreach ( array_slice( $counts, 0, $max, true ) as $name => $times ) {
			$short   = (string) preg_replace( '#^[a-z0-9-]+/#', '', (string) $name );
			$parts[] = $times > 1 ? $short . ' ×' . $times : $short;
		}
		$rest = count( $counts ) - count( $parts );
		return implode( ', ', $parts ) . ( $rest > 0 ? ' +' . $rest : '' );
	}

	/** What a block changed, by the names of its writing tools; '' for a block that changed nothing. */
	public static function summary( array $block, int $max = 3 ): string {
		return self::names( (array) ( $block['writes'] ?? array() ), $max );
	}
}
