<?php
/**
 * The routines: what Synenia does by itself around the tools an AI calls, named the way the back
 * end shows them. A routine is a class hooked to the nodes of the pipeline (Kernel\Routine,
 * Routine_Registry): the built-in ones of the Base, then the ones added. A tool runs the routines
 * whose runs_for() is not empty for it; nobody turns them on or off. Some have a configuration,
 * one for the site, the same for every tool that runs the routine.
 *
 * This is the reading of the registry for people (the pages, the detail of a call); the routines
 * decide at call time. Pure but for the registry of this site when none is passed.
 */

namespace Synenia\Kernel;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

final class Routines {

	/** @var \WeakMap<Routine_Registry, array>|null The catalog of each registry, once built. */
	private static $catalogs = null;

	const PERMISSIONS  = 'permissions';
	const CONFIRMATION = 'confirmation';
	const COPY         = 'copy';
	const READ_BACK    = 'read-back';
	const SITE_CHECK   = 'site-check';
	const CACHE        = 'cache';
	const RECORD       = 'record';

	/**
	 * The note of a routine left out because the tool had already ended in an error (Read-back,
	 * Site check, Cache write it): it did not run, it was not "not needed". The detail of a call and
	 * from_trace() read it; the traces of 0.57 and 0.58 have the same words.
	 */
	const ENDED_IN_ERROR = 'the call ended in an error';

	/** The ids of the built-in routines, in the order the Base registers them: no added routine may take one. */
	const BUILT_IN = array( self::PERMISSIONS, self::CONFIRMATION, self::COPY, self::READ_BACK, self::SITE_CHECK, self::CACHE, self::RECORD );

	/**
	 * The routines a tool runs: id => 'always', or the case in which it runs (runs_for()), the
	 * routines this site may run whose case is not empty. A routine that throws there does not run.
	 *
	 * @param Routine_Registry|null $registry The routines of the nodes; null: the ones of this site.
	 * @return array<string, string> In the order of catalog().
	 */
	public static function of( Ability $ability, ?Routine_Registry $registry = null ): array {
		$registry = self::registry( $registry );
		$out      = array();
		foreach ( self::runnable( $registry ) as $id ) {
			$routine = $registry->get( $id );
			try {
				$case = $routine ? $routine->runs_for( $ability ) : '';
			} catch ( \Throwable $e ) {
				$case = '';
			}
			if ( '' !== $case ) {
				$out[ $id ] = $case;
			}
		}
		return $out;
	}

	/**
	 * The case of one routine for a tool (its runs_for()), '' when the registry has no routine with
	 * that id or it throws: for the routines that run where another one runs (Error log with Site
	 * check, SEO guard with Copy, the CDN of the Pro with Cache).
	 *
	 * @param Routine_Registry|null $registry The routines of the nodes; null: the ones of this site.
	 */
	public static function runs_for( string $id, Ability $ability, ?Routine_Registry $registry = null ): string {
		$routine = self::registry( $registry )->get( $id );
		try {
			return $routine ? $routine->runs_for( $ability ) : '';
		} catch ( \Throwable $e ) {
			return '';
		}
	}

	/**
	 * The routines this site may run: the built-in ones, then the added ones whose feature the level
	 * of the site allows.
	 *
	 * @param Routine_Registry|null $registry The routines of the nodes; null: the ones of this site.
	 * @return string[] Ids, in the order of catalog().
	 */
	public static function runnable( ?Routine_Registry $registry = null ): array {
		$registry = self::registry( $registry );
		$ids      = array();
		foreach ( $registry->entries() as $id => $entry ) {
			if ( Routine_Registry::allowed( (string) $entry['feature'] ) ) {
				$ids[] = (string) $id;
			}
		}
		return $ids;
	}

	/** The registry passed, or the one of this site. */
	private static function registry( ?Routine_Registry $registry ): Routine_Registry {
		return $registry ?? \Synenia\Plugin::routines();
	}

	/**
	 * Every routine the back end can name, as it says of itself: the built-in ones, then the ones
	 * added, whatever the level of the site (a trace keeps the name of a routine the site no longer
	 * runs). Its info() gives label, icon, what and limit; the rest is read from its points and
	 * options, so that nothing is said twice: nodes (where it is named in MCP Activity), in the order
	 * of the pipeline; when (the group of the list, when()); configurable (an option that holds a
	 * value, the rule of Save on its page: Routine_Options::holds_values()).
	 *
	 * @param Routine_Registry|null $registry The routines of the nodes; null: the ones of this site.
	 * @return array<string, array> id => label, when, icon, what, limit, configurable, nodes.
	 */
	public static function catalog( ?Routine_Registry $registry = null ): array {
		$registry = self::registry( $registry );
		// Built once per registry: what the routines say of themselves does not change in a request.
		if ( null === self::$catalogs ) {
			self::$catalogs = new \WeakMap();
		}
		if ( isset( self::$catalogs[ $registry ] ) ) {
			return self::$catalogs[ $registry ];
		}
		$out = array();
		foreach ( $registry->entries() as $id => $entry ) {
			$info       = (array) $entry['info'];
			$out[ $id ] = array(
				'label'        => '' !== (string) ( $info['label'] ?? '' ) ? (string) $info['label'] : (string) $id,
				'when'         => self::when( $entry['points'] ),
				'icon'         => '' !== (string) ( $info['icon'] ?? '' ) ? (string) $info['icon'] : 'admin-generic',
				'what'         => (string) ( $info['what'] ?? '' ),
				'limit'        => (string) ( $info['limit'] ?? '' ),
				'configurable' => Routine_Options::holds_values( Routine_Options::schema_of( (array) $entry['options'], $entry['points'] ) ),
				'nodes'        => self::nodes( $entry['points'] ),
			);
		}
		self::$catalogs[ $registry ] = $out;
		return $out;
	}

	/**
	 * The group a routine is listed in: "before" or "after" the tool, as the phase of the first point
	 * (in the order a call meets them) where it can act on the call, stopping it or undoing the
	 * change; a routine that only observes, as the phase of its last point. So Copy, which can stop
	 * the call before the tool, is before; Site check, which observes before and can undo after, is
	 * after. Pure.
	 *
	 * @param array[] $points node, phase, effect.
	 */
	public static function when( array $points ): string {
		$ordered = self::ordered( $points );
		foreach ( $ordered as $point ) {
			if ( in_array( $point['effect'] ?? 'observes', array( 'can-stop', 'can-undo' ), true ) ) {
				return 'before' === ( $point['phase'] ?? '' ) ? 'before' : 'after';
			}
		}
		$last = end( $ordered );
		return is_array( $last ) && 'before' === ( $last['phase'] ?? '' ) ? 'before' : 'after';
	}

	/**
	 * The points in the order a call meets them: the nodes before the tool; a before phase on a node
	 * that runs only after the tool (it runs right before the tool); the nodes after it; a point on
	 * no node last. Pure.
	 *
	 * @param array[] $points node, phase.
	 * @return array[]
	 */
	private static function ordered( array $points ): array {
		$at = array();
		foreach ( array_values( $points ) as $i => $point ) {
			$point = (array) $point;
			$node  = (string) ( $point['node'] ?? '' );
			$after = 'after' === ( $point['phase'] ?? '' );
			$rank  = array_search( $node, $after ? Nodes::AFTER : Nodes::BEFORE, true );
			$early = ! $after && false === $rank ? array_search( $node, Nodes::AFTER, true ) : false;
			if ( false !== $early ) {
				$at[] = array( 50 + (int) $early, $i, $point );
				continue;
			}
			$at[] = array( false === $rank ? 1000 : ( $after ? 100 : 0 ) + (int) $rank, $i, $point );
		}
		usort( $at, static fn( array $a, array $b ): int => array( $a[0], $a[1] ) <=> array( $b[0], $b[1] ) );
		return array_column( $at, 2 );
	}

	/**
	 * The nodes a routine works in, from its points, in the order the pipeline runs them (the nodes
	 * before the tool, then the ones after), each once. Pure.
	 *
	 * @param array[] $points node, phase.
	 * @return string[]
	 */
	public static function nodes( array $points ): array {
		return array_values( array_unique( array_map( static fn( array $point ): string => (string) ( $point['node'] ?? '' ), self::ordered( $points ) ) ) );
	}

	/**
	 * The built-in routine each node of the pipeline is named under in MCP Activity: for each node, the
	 * first built-in routine whose nodes (catalog()) include it; a node that is no routine's (run) is
	 * not there. Built once per page from one catalog. Pure.
	 *
	 * @param array<string, array> $catalog What catalog() returns.
	 * @return array<string, string> Node => routine id.
	 */
	public static function owners( array $catalog ): array {
		$out = array();
		foreach ( self::BUILT_IN as $id ) {
			foreach ( $catalog[ $id ]['nodes'] ?? array() as $node ) {
				if ( ! isset( $out[ (string) $node ] ) ) {
					$out[ (string) $node ] = $id;
				}
			}
		}
		return $out;
	}

	/**
	 * What one step of the trace did, in words: its note without "applied:", the change it saved,
	 * how the site was after. Pure.
	 *
	 * @return string[]
	 */
	public static function step_notes( array $step ): array {
		$out  = array();
		$note = trim( (string) preg_replace( '/^applied:\s*/', '', (string) ( $step['note'] ?? '' ) ) );
		if ( '' !== $note ) {
			$out[] = $note;
		}
		$detail = is_array( $step['detail'] ?? null ) ? $step['detail'] : array();
		if ( ! empty( $detail['change'] ) ) {
			$out[] = 'saved as change #' . implode( ', #', array_map( 'intval', (array) $detail['change'] ) ) . ', with Undo';
		}
		if ( array_key_exists( 'health', $detail ) ) {
			$out[] = true === $detail['health'] ? 'site ok after' : ( false === $detail['health'] ? 'site broken after: the copy was put back' : 'site not verifiable after' );
		}
		return $out;
	}

	/**
	 * What each routine did in one call, read from its trace. A step that carries routines (0.58 on)
	 * gives the outcome of each routine that worked in it; a step saved before gives the routine of
	 * its stage (the stage map of 0.57, Trace_Legacy). State: ran, stopped (it stopped the call: dry run, a
	 * refusal, a confirmation still to give), failed, skipped (not needed for this call, or the call
	 * ended before it), not_reached (the call stopped before its step). Notes: what happened, in
	 * words. (The facts of each step are read by the detail from the step itself.) Pure but for the
	 * registry of this site when none is passed.
	 *
	 * @param array[]               $trace    Steps of the trace: stage, phase, status, note, detail, routines.
	 * @param Routine_Registry|null $registry The routines added; null: the ones of this site.
	 * @return array<string, array{state: string, notes: string[]}> In the order of catalog().
	 */
	public static function from_trace( array $trace, ?Routine_Registry $registry = null ): array {
		$catalog  = self::catalog( $registry );
		$statuses = array();
		$notes    = array();
		// The status of a routine as the status of a step, so that both readings are judged alike.
		$as_step = array(
			'ran'     => 'pass',
			'skipped' => 'skip',
			'stopped' => 'stop',
			'failed'  => 'error',
		);
		foreach ( $trace as $step ) {
			if ( ! Trace_Legacy::is_old_step( (array) $step ) ) {
				foreach ( $step['routines'] as $id => $outcome ) {
					$id = (string) $id;
					// An outcome without a known status says nothing: left out, as the detail leaves it out.
					if ( ! isset( $catalog[ $id ] ) || ! is_array( $outcome ) || ! isset( $as_step[ (string) ( $outcome['status'] ?? '' ) ] ) ) {
						continue;
					}
					$status            = $as_step[ (string) $outcome['status'] ];
					$statuses[ $id ][] = $status;
					$summary           = trim( (string) ( $outcome['summary'] ?? '' ) );
					if ( '' !== $summary ) {
						$notes[ $id ][ $status ][] = $summary;
					}
				}
				continue;
			}
			// A step saved before 0.58: the routine of its stage (Trace_Legacy).
			$old = Trace_Legacy::reading( (array) $step );
			if ( null === $old ) {
				continue;
			}
			$statuses[ $old['id'] ][] = $old['status'];
			foreach ( $old['notes'] as $status => $texts ) {
				$notes[ $old['id'] ][ $status ] = array_merge( $notes[ $old['id'] ][ $status ] ?? array(), $texts );
			}
		}
		$out = array();
		foreach ( array_keys( $catalog ) as $id ) {
			$seen = $statuses[ $id ] ?? array();
			if ( ! $seen ) {
				$state = 'not_reached';
			} elseif ( array_intersect( $seen, array( 'error', 'exception' ) ) ) {
				$state = 'failed';
			} elseif ( in_array( 'stop', $seen, true ) ) {
				$state = 'stopped';
			} elseif ( array( 'skip' ) === array_values( array_unique( $seen ) ) ) {
				// Left out because the tool failed: it did not run, it was not "not needed".
				$ended = array_filter( $notes[ $id ]['skip'] ?? array(), static fn( string $n ): bool => false !== strpos( $n, self::ENDED_IN_ERROR ) );
				$state = $ended ? 'not_reached' : 'skipped';
			} else {
				$state = 'ran';
			}
			$mine = $notes[ $id ] ?? array();
			if ( 'skipped' === $state || 'not_reached' === $state ) {
				$text = $mine['skip'] ?? array();
			} elseif ( 'ran' === $state ) {
				$text = $mine['pass'] ?? array();
			} else {
				$text = array_merge( $mine['stop'] ?? array(), $mine['error'] ?? array(), $mine['exception'] ?? array(), $mine['pass'] ?? array() );
			}
			$out[ $id ] = array(
				'state' => $state,
				'notes' => array_values( array_unique( $text ) ),
			);
		}
		return $out;
	}

	/**
	 * The facts of one outcome of a routine in normal form (Fact::clean(): label, value, type); a
	 * pair saved before facts had a type is text; anything else is dropped. Pure.
	 *
	 * @param array $outcome status, summary, facts.
	 * @return array<int, array> array( label, value, type ), plus the text of a link that has one.
	 */
	public static function facts_of( array $outcome ): array {
		$out = array();
		foreach ( (array) ( $outcome['facts'] ?? array() ) as $fact ) {
			$fact = Fact::clean( $fact );
			if ( null !== $fact ) {
				$out[] = $fact;
			}
		}
		return Fact::cap( $out );
	}

	/**
	 * The tools that run a routine.
	 *
	 * @param Ability[]             $abilities
	 * @param Routine_Registry|null $registry The routines of the nodes; null: the ones of this site.
	 * @return array<string, string> Full name of the tool => 'always' or the case.
	 */
	public static function tools( string $routine, array $abilities, ?Routine_Registry $registry = null ): array {
		$registry = self::registry( $registry );
		$found    = in_array( $routine, self::runnable( $registry ), true ) ? $registry->get( $routine ) : null;
		$out      = array();
		foreach ( null !== $found ? $abilities : array() as $ability ) {
			try {
				$case = $found->runs_for( $ability );
			} catch ( \Throwable $e ) {
				$case = '';
			}
			if ( '' !== $case ) {
				$out[ $ability->full_name() ] = $case;
			}
		}
		ksort( $out );
		return $out;
	}

	/**
	 * The routines every tool runs, every time: runs_for() is 'always' for each tool given. The
	 * lists say "all tools" for them and do not repeat them on each tool. None without tools. Ask
	 * it once per page: it asks every routine about every tool.
	 *
	 * @param Ability[]             $abilities
	 * @param Routine_Registry|null $registry The routines of the nodes; null: the ones of this site.
	 * @return string[] Ids, in the order of catalog().
	 */
	public static function everywhere( array $abilities, ?Routine_Registry $registry = null ): array {
		if ( ! $abilities ) {
			return array();
		}
		$registry = self::registry( $registry );
		$out      = array();
		foreach ( self::runnable( $registry ) as $id ) {
			$routine = $registry->get( $id );
			$all     = null !== $routine;
			foreach ( $abilities as $ability ) {
				try {
					$case = $routine ? $routine->runs_for( $ability ) : '';
				} catch ( \Throwable $e ) {
					$case = '';
				}
				if ( 'always' !== $case ) {
					$all = false;
					break;
				}
			}
			if ( $all ) {
				$out[] = $id;
			}
		}
		return $out;
	}

	/** Most pages Site check reads after a change, on every site: each one is a request to the site. */
	const PAGES_CAP = 50;

	/**
	 * Pages to read after a change, cleaned: rows of path and text, at most PAGES_CAP. A path is
	 * of this site, starts with "/", has no query string and is not the login or wp-admin: reading
	 * it must change nothing. Pure.
	 *
	 * @param mixed $raw Rows of array( 'path' => ..., 'text' => ... ).
	 * @return array<int, array{path: string, text: string}>
	 */
	public static function clean_pages( $raw ): array {
		$out = array();
		foreach ( is_array( $raw ) ? $raw : array() as $row ) {
			$path = is_array( $row ) ? trim( (string) ( $row['path'] ?? '' ) ) : '';
			$path = (string) preg_replace( '#^https?://[^/]+#i', '', $path );
			if ( '' === $path || '/' === $path || '/' !== $path[0] || 0 === strpos( $path, '//' ) || strlen( $path ) > 200 ) {
				continue;
			}
			if ( preg_match( '/[?#\s<>"\']/', $path ) || preg_match( '#^/(wp-admin|wp-login\.php|wp-json|xmlrpc\.php)#i', $path ) ) {
				continue;
			}
			$text                = is_array( $row ) ? trim( (string) preg_replace( '/\s+/', ' ', wp_strip_all_tags( (string) ( $row['text'] ?? '' ) ) ) ) : '';
			$out[ $path ] = array(
				'path' => $path,
				'text' => mb_substr( $text, 0, 120 ),
			);
			if ( count( $out ) >= self::PAGES_CAP ) {
				break;
			}
		}
		return array_values( $out );
	}

	/**
	 * The pages Site check reads after a change besides the home page: the ones an add-on gives
	 * (Extension::CHECK_PAGES; Synenia Pro, the pages chosen for the site), cleaned. None without
	 * one: the Base reads the home page and the REST API, always the same.
	 *
	 * @return array<int, array{path: string, text: string}>
	 */
	public static function active_pages(): array {
		/**
		 * The pages Site check reads. Synenia Pro gives the ones chosen for the site where its key
		 * allows it; the Base reads none.
		 *
		 * @param array $pages Rows of array( path, text ).
		 */
		return self::clean_pages( apply_filters( Extension::CHECK_PAGES, array() ) );
	}
}
