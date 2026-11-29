<?php
/**
 * The routines hooked to the nodes of the pipeline: the built-in ones (the routines of the pipeline
 * itself, Routines::BUILT_IN), then the added ones (the Base's own and the add-ons'). A built-in routine that
 * cannot be read is a fault of the Base: it throws, it never vanishes. An added one that is not a
 * Routine, has no point, a point on a node that is not one of Nodes, or repeats an id (of a
 * built-in routine or of one already here) is dropped: the first one stays. Only a built-in
 * routine is critical: what an added one says in critical() is not kept (it is false). What a
 * routine says of itself is read once, here, and cached: the pipeline and the pages never ask it
 * again. One routine with several points is one object, registered once.
 */

namespace Synenia\Kernel;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

final class Routine_Registry {

	/** @var Routine[] The built-in routines, in order. */
	private $built_in = array();

	/** @var Routine[] The added routines, in order. */
	private $added = array();

	/** @var array<string, Routine[]> "node:phase" => the routines there, built-in first, in order. */
	private $at = array();

	/** @var array<int, array{id: string, points: array, feature: string, critical: bool, info: array, options: array}> spl_object_id of a routine => what it said of itself. */
	private $meta = array();

	/** @var array<string, Routine> Id => the first routine registered under it, built-in ones first. */
	private $by_id = array();

	/** @var array<string, array>|null What entries() gives, once built. */
	private $entries = null;

	/**
	 * Reads once what each routine says of itself (id, points, feature, critical, info, options)
	 * and keeps it: nobody asks a routine again. One that throws while describing itself, has no
	 * point, a point that is not on a node or an id the pages cannot open (only a-z, 0-9, "-" and
	 * "_") is dropped when added and throws when built in; a built-in one may report under no id
	 * ('', it reports nothing).
	 *
	 * @param array     $routines Added candidates, in order: anything that is not a Routine is dropped.
	 * @param Routine[] $built_in The routines of the pipeline itself, before the added ones.
	 * @throws \LogicException When a built-in routine cannot be read.
	 */
	public function __construct( array $routines, array $built_in = array() ) {
		$taken = array_fill_keys( Routines::BUILT_IN, true );
		foreach ( $built_in as $routine ) {
			$entry = $routine instanceof Routine ? self::describe( $routine ) : null;
			if ( null === $entry || ( '' !== $entry['id'] && ! self::valid_id( $entry['id'] ) ) ) {
				throw new \LogicException( esc_html( 'Synenia: a built-in routine (' . ( is_object( $routine ) ? get_class( $routine ) : gettype( $routine ) ) . ') cannot be read: it must be a Routine with a valid id and points on nodes of Kernel\\Nodes.' ) );
			}
			$taken[ $entry['id'] ] = true;
			$this->built_in[]      = $routine;
			$this->add( $routine, $entry );
		}
		foreach ( $routines as $routine ) {
			$entry = $routine instanceof Routine ? self::describe( $routine ) : null;
			if ( null === $entry || ! self::valid_id( $entry['id'] ) || isset( $taken[ $entry['id'] ] ) ) {
				continue;
			}
			// Only a routine of the pipeline itself is critical: an added one that breaks is failed and
			// the call goes on; it cannot close the call nor put what it threw in the result.
			$entry['critical']     = false;
			$taken[ $entry['id'] ] = true;
			$this->added[]         = $routine;
			$this->add( $routine, $entry );
		}
	}

	/**
	 * What a routine says of itself, its points made clean; null when it throws, has no point or a
	 * point on a node that is not one of Nodes.
	 *
	 * @return array{id: string, points: array, feature: string, critical: bool, info: array, options: array}|null
	 */
	private static function describe( Routine $routine ): ?array {
		try {
			$id       = $routine->id();
			$raw      = $routine->points();
			$feature  = $routine->feature();
			$critical = $routine->critical();
			$info     = $routine->info();
			$options  = $routine->options();
		} catch ( \Throwable $e ) {
			return null;
		}
		$points = array();
		$seen   = array();
		foreach ( $raw as $point ) {
			$node  = is_array( $point ) ? (string) ( $point['node'] ?? '' ) : '';
			$phase = is_array( $point ) ? (string) ( $point['phase'] ?? '' ) : '';
			if ( ! Nodes::exists( $node ) || ! in_array( $phase, array( 'before', 'after' ), true ) ) {
				return null;
			}
			if ( isset( $seen[ $node . ':' . $phase ] ) ) {
				continue;
			}
			$seen[ $node . ':' . $phase ] = true;
			$points[]                     = array(
				'node'    => $node,
				'phase'   => $phase,
				'does'    => array_values( array_map( 'strval', (array) ( $point['does'] ?? array() ) ) ),
				'effect'  => in_array( $point['effect'] ?? '', array( 'observes', 'can-stop', 'can-undo' ), true ) ? $point['effect'] : 'observes',
				'options' => (array) ( $point['options'] ?? array() ),
			);
		}
		if ( ! $points ) {
			return null;
		}
		return array(
			'id'       => $id,
			'points'   => $points,
			'feature'  => $feature,
			'critical' => $critical,
			'info'     => $info,
			'options'  => $options,
		);
	}

	private static function valid_id( string $id ): bool {
		return 1 === preg_match( '/^[a-z0-9_-]+$/', $id );
	}

	/** @param array{id: string, points: array, feature: string, critical: bool, info: array, options: array} $entry */
	private function add( Routine $routine, array $entry ): void {
		$this->meta[ spl_object_id( $routine ) ] = $entry;
		if ( ! isset( $this->by_id[ $entry['id'] ] ) ) {
			$this->by_id[ $entry['id'] ] = $routine;
		}
		foreach ( $entry['points'] as $point ) {
			$this->at[ $point['node'] . ':' . $point['phase'] ][] = $routine;
		}
	}

	/**
	 * The routines of a node and phase this site may run, in the order they were registered (the
	 * built-in ones first): feature empty, allowed by Levels, or, when it is not a row of
	 * Levels::TABLE, only on a Pro site (an unknown name fails closed).
	 *
	 * @return Routine[]
	 */
	public function at( string $node, string $phase ): array {
		$found = array();
		foreach ( $this->at[ $node . ':' . $phase ] ?? array() as $routine ) {
			if ( self::allowed( $this->meta[ spl_object_id( $routine ) ]['feature'] ) ) {
				$found[] = $routine;
			}
		}
		return $found;
	}

	/**
	 * The routine with this id, null when there is none. The built-in ones come first; an id is one
	 * routine (one in several nodes, as Record in scrub and log, is one object).
	 */
	public function get( string $id ): ?Routine {
		return $this->by_id[ $id ] ?? null;
	}

	/** The id a routine of this registry gave when it was registered ('' for one that is not here, or reports nothing). */
	public function id_of( Routine $routine ): string {
		return $this->meta[ spl_object_id( $routine ) ]['id'] ?? '';
	}

	/** Whether a routine of this registry is critical: a built-in one that said so (an added one never is). */
	public function is_critical( Routine $routine ): bool {
		return $this->meta[ spl_object_id( $routine ) ]['critical'] ?? false;
	}

	/** Whether a routine of this registry is one of the pipeline itself. */
	public function is_built_in( Routine $routine ): bool {
		return in_array( $routine, $this->built_in, true );
	}

	/**
	 * What a routine of this registry said of itself when it was registered, null for one that is
	 * not here.
	 *
	 * @return array{id: string, points: array, feature: string, critical: bool, info: array, options: array}|null
	 */
	public function entry( Routine $routine ): ?array {
		return $this->meta[ spl_object_id( $routine ) ] ?? null;
	}

	/**
	 * What every routine said of itself, the built-in ones first; for an id shared by two (see
	 * get()) the first one, and none for the ones that report under no id.
	 *
	 * @return array<string, array{points: array, feature: string, critical: bool, info: array, options: array}> id => points, feature, critical, info, options.
	 */
	public function entries(): array {
		if ( null !== $this->entries ) {
			return $this->entries;
		}
		$out = array();
		foreach ( $this->all() as $routine ) {
			$entry = $this->meta[ spl_object_id( $routine ) ];
			if ( '' === $entry['id'] || isset( $out[ $entry['id'] ] ) ) {
				continue;
			}
			unset( $entry['id'] );
			$out[ $this->id_of( $routine ) ] = $entry;
		}
		$this->entries = $out;
		return $out;
	}

	/** Whether this site may run a routine that needs $feature. */
	public static function allowed( string $feature ): bool {
		if ( '' === $feature ) {
			return true;
		}
		return array_key_exists( $feature, Levels::TABLE ) ? Levels::allows( $feature ) : Levels::PRO === Levels::site();
	}

	/** @return Routine[] Every routine, whatever the level of the site: the built-in ones, then the added ones. */
	public function all(): array {
		return array_merge( $this->built_in, $this->added );
	}

	/** @return Routine[] The added routines only. */
	public function added(): array {
		return $this->added;
	}
}
