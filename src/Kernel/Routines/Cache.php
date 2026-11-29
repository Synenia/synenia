<?php
/**
 * Routine Cache (Base, critical: as the stage was, so its skip is the status of the step and its row
 * is there for the routines after it), in the cache node after the tool: after a successful change that
 * reaches the front end (Ability::$frontend) it empties the caches (Site::flush_cache()), so that
 * visitors see it. A flush that fails is a warning: the change is already made and kept. Site code
 * can turn it off with the synenia_auto_flush_cache filter. A tool that does not declare a
 * front-end change does not need it (runs_for() is ''). A call inside another does not flush: the
 * outermost one does (the cache node does not run for child calls).
 *
 * It replaces the cache stage with the same flush, notes, warnings and facts. Routines added after
 * it on the node read its outcome ($call->step_routines['cache']['status']).
 */

namespace Synenia\Kernel\Routines;

use Synenia\Kernel\Ability;
use Synenia\Kernel\Base_Routine;
use Synenia\Kernel\Call;
use Synenia\Kernel\Result;
use Synenia\Kernel\Routines;
use Synenia\Modules\Site\Site;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

final class Cache extends Base_Routine {

	const ID = Routines::CACHE;

	const NOT_FRONTEND = 'the interface does not declare a front-end change';

	/** @var callable */
	private $flush;

	/** @var callable(): array{plugins: string[], dropin: bool} The caches of this site, for state(). */
	private $caches;

	/**
	 * @param callable|null $flush  Empties the caches; Site::flush_cache by default (tests pass their own).
	 * @param callable|null $caches The caches it finds on this site: plugins (names) and dropin (a page
	 *                              cache it does not know, advanced-cache.php); read when its page is drawn.
	 */
	public function __construct( ?callable $flush = null, ?callable $caches = null ) {
		$this->flush  = $flush ?? array( Site::class, 'flush_cache' );
		$this->caches = $caches ?? array( self::class, 'caches_here' );
	}

	/**
	 * The caches of this site Synenia empties: the cache plugins it knows, the CSS of Elementor, and
	 * whether a page cache it does not know is installed.
	 *
	 * @return array{plugins: string[], dropin: bool}
	 */
	public static function caches_here(): array {
		$cache = \Synenia\Modules\Core\Context::cache();
		return array(
			'plugins' => array_merge( array_map( 'strval', (array) ( $cache['plugins'] ?? array() ) ), class_exists( '\\Elementor\\Plugin' ) ? array( 'Elementor CSS' ) : array() ),
			'dropin'  => ! empty( $cache['page_cache_dropin'] ),
		);
	}

	/** How it stands here: the caches it finds. */
	public function state(): array {
		$caches = (array) ( $this->caches )();
		$found  = array_values( array_map( 'strval', (array) ( $caches['plugins'] ?? array() ) ) );
		if ( $found ) {
			return array(
				'chip' => __( 'Works here', 'synenia' ),
				'tone' => 'ok',
				/* translators: %s: names of cache plugins. */
				'text' => sprintf( __( 'Found on this site: %s.', 'synenia' ), implode( ', ', $found ) ),
			);
		}
		return array(
			'chip' => __( 'Nothing to empty', 'synenia' ),
			'tone' => 'muted',
			'text' => ! empty( $caches['dropin'] ) ? __( 'No cache plugin Synenia knows is active: only the object cache is emptied. A page cache is installed (advanced-cache.php) that Synenia does not know: it is not emptied.', 'synenia' ) : __( 'No cache plugin Synenia knows is active: only the object cache is emptied.', 'synenia' ),
		);
	}

	public function id(): string {
		return self::ID;
	}

	public function critical(): bool {
		return true;
	}

	public function info(): array {
		return array(
			'label' => __( 'Cache', 'synenia' ),
			'icon'  => 'update',
			'what'  => __( 'Empties the caches, so visitors see the change.', 'synenia' ),
			'limit' => __( 'Caches of the server or of a CDN (Cloudflare, Varnish, the hosting) are not emptied unless a cache plugin manages them (Synenia Pro purges Cloudflare with its CDN routine).', 'synenia' ),
		);
	}

	public function points(): array {
		return array(
			array(
				'node'    => 'cache',
				'phase'   => 'after',
				'does'    => array(
					__( 'The object cache is emptied.', 'synenia' ),
					__( 'The CSS files of Elementor are emptied first, then the page caches of the cache plugins Synenia knows.', 'synenia' ),
					__( 'When Elementor empties its CSS files by itself, the page caches are emptied too.', 'synenia' ),
				),
				'effect'  => 'observes',
				'options' => array(),
			),
		);
	}

	/** Only for the tools that declare a front-end change. */
	public function runs_for( Ability $ability ): string {
		return $ability->frontend ? 'always' : '';
	}

	public function not_needed( Call $call ): string {
		return self::NOT_FRONTEND;
	}

	/** Whether this call, ended as it did, calls for a cache flush. */
	public static function should_flush( Call $call, Result $result ): bool {
		if ( ! $call->definition->frontend || $result->is_error() || $call->dry_run ) {
			return false;
		}
		/**
		 * Lets site code turn off the automatic cache flush after front-end changes.
		 *
		 * @param bool   $flush  Whether to flush.
		 * @param Call   $call   The call.
		 * @param Result $result Its result.
		 */
		return (bool) apply_filters( 'synenia_auto_flush_cache', true, $call, $result );
	}

	public function after( Call $call, Result $result, string $node ): Result {
		if ( ! self::should_flush( $call, $result ) ) {
			if ( ! $call->definition->frontend ) {
				$why = self::NOT_FRONTEND;
			} elseif ( $result->is_error() ) {
				$why = Routines::ENDED_IN_ERROR;
			} elseif ( $call->dry_run ) {
				$why = 'dry run: nothing changed';
			} else {
				$why = 'turned off by the synenia_auto_flush_cache filter';
			}
			$call->skipped( self::ID, $why );
			return $result;
		}
		$call->noted( self::ID, 'applied: the interface declares a front-end change' );
		// The change is already applied and journaled: a failing flush (object-cache drop-in, a
		// listener of synenia_flush_cache) must not turn that result into an error of the step.
		try {
			$outcome = call_user_func( $this->flush );
		} catch ( \Throwable $e ) {
			$result->warnings[] = 'Cache flush failed: ' . $e->getMessage() . '.';
			$call->routine( self::ID, 'failed', 'cache flush failed: ' . $e->getMessage() );
			return $result;
		}
		$flushed = (array) ( $outcome['flushed'] ?? array() );
		$errors  = (array) ( $outcome['errors'] ?? array() );
		$call->routine(
			self::ID,
			'ran',
			'',
			array_merge(
				array_map( static fn( $name ) => array( 'Flushed', (string) $name ), array_values( $flushed ) ),
				array_map( static fn( $name ) => array( 'Failed', (string) $name ), array_keys( $errors ) )
			)
		);
		if ( $flushed ) {
			$result->notes[] = 'Caches flushed automatically: ' . implode( ', ', $flushed ) . '.';
		}
		if ( $errors ) {
			$result->warnings[] = 'Cache flush failed for: ' . implode( ', ', array_keys( $errors ) ) . '.';
		}
		return $result;
	}
}
