<?php
/**
 * Routine Site check (Base, critical), in the health node, before and after the tool: loads the
 * site before a change and after it. If the site worked before and fails after (or snippet code
 * started crashing), the change is put back at once from the journal (Journal::discard( …,
 * 'site_broken' )) and the AI gets synenia_site_broken. If the site was already failing before,
 * or could not be loaded, nothing is put back and the AI is told. After a change that kept the site
 * working it reads the styles of the home page and, after the tools that always ask for the check,
 * the pages an add-on gives (Routines::active_pages(); Synenia Pro: the pages chosen for this
 * site): a fault there is a warning, nothing is undone.
 *
 * It runs for the writes whose interface asks for it: always (health 'always'), or when the call
 * changes PHP the site loads (another health rule, with targets). For the others it is not
 * needed (runs_for() is ''). A call with verify=false, or one whose targets run no PHP, is skipped
 * by the routine itself. The routines added after it read $call->context['health_before'] (the
 * check before the tool, set only when it ran) and $call->context['discarded'].
 *
 * It replaces the health stage with the same checks, restores, codes, warnings, notes and facts.
 */

namespace Synenia\Kernel\Routines;

use Synenia\Journal\Journal;
use Synenia\Journal\Target;
use Synenia\Kernel\Ability;
use Synenia\Kernel\Base_Routine;
use Synenia\Kernel\Call;
use Synenia\Kernel\Result;
use Synenia\Kernel\Risk;
use Synenia\Kernel\Routines;
use Synenia\Safety\Health;
use Synenia\Safety\Code_Files;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

final class Site_Check extends Base_Routine {

	const ID = Routines::SITE_CHECK;

	/** The case of the tools that are checked only when the call changes PHP the site loads. */
	const WHEN_PHP = 'when it changes PHP the site loads';

	/** Why it is not needed after the tool: nothing was checked before it. */
	const NONE_BEFORE = 'no check before, none after';

	/** @var Journal */
	private $journal;

	/** @var callable Returns a Health::check() array. */
	private $check;

	/** @var callable Returns a Health::styles() array, or null when the page could not be read. */
	private $styles;

	/** @var callable Returns Health::pages() rows for the pages listed for this site. */
	private $pages;

	/** @var string|null The .maintenance file; null: the one in the WordPress root. */
	private $maintenance_file;

	/** @var callable Resets OPcache for PHP files: array{enabled: bool, warnings: string[]}, as reset_php_files(). */
	private $opcache;

	/** @var callable|null Try it now, given by who registers the routine (on_site()). */
	private $try = null;

	/** @var callable|null What Try it now found last on this site (null when it never ran), for state(). */
	private $last = null;

	/**
	 * @param callable|null $check             The site check (tests pass their own).
	 * @param callable|null $styles            The check of the stylesheets; with a check of its own and none given, there is none.
	 * @param callable|null $pages             The pages listed for this site, read now.
	 * @param string|null   $maintenance_file  Where the .maintenance file is (default: ABSPATH).
	 * @param callable|null $opcache           Resets OPcache for the PHP files of the call.
	 */
	public function __construct( Journal $journal, ?callable $check = null, ?callable $styles = null, ?callable $pages = null, ?string $maintenance_file = null, ?callable $opcache = null ) {
		$this->journal           = $journal;
		$this->check             = $check ?? array( Health::class, 'check' );
		$this->styles            = $styles ?? ( $check ? static fn() => null : array( Health::class, 'styles' ) );
		$this->pages             = $pages ?? ( $check ? static fn() => array() : array( Health::class, 'site_pages' ) );
		$this->maintenance_file  = $maintenance_file;
		$this->opcache           = $opcache ?? array( self::class, 'reset_php_files' );
	}

	/**
	 * The routine of this site, with what its page needs from who registers it (Plugin): Try it now,
	 * and how to read what it found last. The checks are the real ones.
	 *
	 * @param callable $try  Try it now: the same requests as after a change, without one; gives what it found.
	 * @param callable $last What Try it now found last, null when it never ran.
	 */
	public static function on_site( Journal $journal, callable $try, callable $last ): self {
		$routine       = new self( $journal );
		$routine->try  = $try;
		$routine->last = $last;
		return $routine;
	}

	public function id(): string {
		return self::ID;
	}

	public function critical(): bool {
		return true;
	}

	public function info(): array {
		return array(
			'label' => __( 'Site check', 'synenia' ),
			'icon'  => 'heart',
			'what'  => __( 'Loads the site before and after a change. If it worked and now fails, puts the copy back.', 'synenia' ),
			'limit' => __( 'It does not see a fault that is not an error: a form that does not send, a cart that does not add.', 'synenia' ),
		);
	}

	public function points(): array {
		return array(
			array(
				'node'    => 'health',
				'phase'   => 'before',
				'does'    => array( __( 'Loads the home page and the REST API.', 'synenia' ) ),
				'effect'  => 'observes',
				'options' => array(),
			),
			array(
				'node'    => 'health',
				'phase'   => 'after',
				'does'    => array(
					__( 'Resets OPcache for the PHP files the tool wrote, then loads them again.', 'synenia' ),
					__( 'A home page that comes back blank (empty or cut off) counts as a fatal error, unless it was already blank before.', 'synenia' ),
					__( 'A home page in maintenance (503, .maintenance in the root): nothing is removed, the AI is told an update is running or was interrupted.', 'synenia' ),
					__( 'A fatal error that was not there before: the copy is put back and the AI is told.', 'synenia' ),
					__( 'Then reads the styles of the home page, and any pages chosen for this site: a fault there is a warning, nothing is undone.', 'synenia' ),
				),
				'effect'  => 'can-undo',
				'options' => array(),
			),
		);
	}

	/** Try it now: the same requests the routine makes after a change, without any change; none when it was not given. */
	public function actions(): array {
		if ( null === $this->try ) {
			return array();
		}
		return array(
			'try' => array(
				'label' => __( 'Try it now', 'synenia' ),
				'run'   => $this->try,
			),
		);
	}

	/** How it stands here, from what Try it now found last; null when there is no try to read. */
	public function state(): ?array {
		if ( null === $this->last ) {
			return null;
		}
		$try = ( $this->last )();
		if ( ! is_array( $try ) ) {
			return array(
				'chip' => __( 'Try it now not run yet', 'synenia' ),
				'tone' => 'muted',
				'text' => __( 'Try it now has not been run on this site: it makes the same requests the routine makes after a change, and changes nothing.', 'synenia' ),
			);
		}
		if ( true === ( $try['ok'] ?? null ) ) {
			return array(
				'chip' => __( 'Works here', 'synenia' ),
				'tone' => 'ok',
				'text' => __( 'Synenia can load the site: a change that breaks it is put back by itself.', 'synenia' ),
			);
		}
		if ( false === ( $try['ok'] ?? null ) ) {
			return array(
				'chip' => __( 'Site failing', 'synenia' ),
				'tone' => 'error',
				'text' => __( 'The site answers with an error right now. Until it works again the routine has nothing to compare with, and puts nothing back.', 'synenia' ),
			);
		}
		return array(
			'chip' => __( 'Cannot run here', 'synenia' ),
			'tone' => 'error',
			'text' => __( 'Automatic restore is off on this site. Synenia cannot load the site, so after a change it cannot tell whether it still works and puts nothing back by itself. Open the site after every change, or undo from MCP Activity.', 'synenia' ),
		);
	}

	/**
	 * The writes whose interface asks for the check: always (health 'always'), or when the call
	 * changes PHP the site loads (another health rule, for a tool that declares what it touches).
	 */
	public function runs_for( Ability $ability ): string {
		if ( ! Risk::writes( $ability->risk ) || null === $ability->health ) {
			return '';
		}
		if ( 'always' === $ability->health ) {
			return 'always';
		}
		return $ability->declares_targets() ? self::WHEN_PHP : '';
	}

	/** Why it is not needed, as the stage wrote it: the rule before the tool, after it that nothing was checked. */
	public function not_needed( Call $call ): string {
		return $call->ran ? self::NONE_BEFORE : $this->why_not( $call );
	}

	/** Whether this call needs the loopback check. */
	private function applies( Call $call ): bool {
		$ability = $call->definition;
		if ( ! Risk::writes( $ability->risk ) || null === $ability->health || false === ( $call->input['verify'] ?? true ) ) {
			return false;
		}
		if ( 'always' === $ability->health ) {
			return true;
		}
		foreach ( Copy::targets( $call ) as $target ) {
			if ( $this->journal->runs_php( $target ) ) {
				return true;
			}
		}
		return false;
	}

	/**
	 * One row per check for the trace: the status and how long it took, e.g. array( 'Home', '200 ·
	 * 45 ms' ), from a second up in seconds ('200 · 1.3 s'). Pure.
	 *
	 * @return array<int, array{0: string, 1: string}>
	 */
	public static function check_facts( array $check ): array {
		$names = array( 'home' => 'Home', 'rest' => 'REST API' );
		$facts = array();
		foreach ( (array) ( $check['checks'] ?? array() ) as $key => $one ) {
			$text = null !== ( $one['status'] ?? null ) ? (string) $one['status'] : (string) ( $one['result'] ?? 'not checked' );
			if ( isset( $one['ms'] ) ) {
				$ms    = (int) round( (float) $one['ms'] );
				$text .= ' · ' . ( $ms < 1000 ? $ms . ' ms' : number_format( $ms / 1000, 1, '.', '' ) . ' s' );
			}
			if ( ! empty( $one['blank'] ) ) {
				$text .= ' · blank page';
			}
			$facts[] = array( $names[ $key ] ?? (string) $key, $text );
		}
		return $facts;
	}

	public function before( Call $call, string $node ): ?Result {
		if ( $this->applies( $call ) ) {
			$call->context['health_before'] = ( $this->check )();
			$call->context['crash_before']  = null !== self::code_crash();
			$ok                             = Health::without_blank( $call->context['health_before'] )['ok'] ?? null;
			$blank                          = ! empty( $call->context['health_before']['checks']['home']['blank'] ) ? '; home page blank before: a blank home after does not count' : '';
			$call->noted(
				self::ID,
				'applied: ' . ( 'always' === $call->definition->health ? 'the interface always asks for the site check' : 'the call changes PHP the site loads' ) . '; ' . ( true === $ok ? 'site ok before' : ( false === $ok ? 'site already failing before' : 'site not verifiable before' ) ) . $blank,
				self::check_facts( $call->context['health_before'] )
			);
		} else {
			$call->skipped( self::ID, $this->why_not( $call ) );
		}
		return null;
	}

	/** The rule that left the check out for this call. */
	private function why_not( Call $call ): string {
		$ability = $call->definition;
		if ( ! Risk::writes( $ability->risk ) ) {
			return 'the interface is "read": the site cannot break';
		}
		if ( null === $ability->health ) {
			return 'the interface does not declare a site check';
		}
		if ( false === ( $call->input['verify'] ?? true ) ) {
			return 'the call asked for verify=false';
		}
		return 'no PHP or plugin change in this call';
	}

	public function after( Call $call, Result $result, string $node ): Result {
		if ( ! isset( $call->context['health_before'] ) || $result->is_error() ) {
			$call->skipped( self::ID, isset( $call->context['health_before'] ) ? Routines::ENDED_IN_ERROR : self::NONE_BEFORE );
			return $result;
		}
		$before = $call->context['health_before'];
		if ( isset( $call->context['health_unverifiable'] ) ) {
			$result->health     = array( 'ok' => null, 'reason' => 'Not checked: ' . $call->context['health_unverifiable'] );
			$result->warnings[] = $result->health['reason'];
			$call->routine( self::ID, 'ran', $result->health['reason'] );
			return $result;
		}
		$this->reset_opcache( $call, $result );
		$after = ( $this->check )();
		if ( ! empty( $before['checks']['home']['blank'] ) ) {
			// A home already blank before (a theme that never closes its HTML): only new faults count.
			$before = Health::without_blank( $before );
			$after  = Health::without_blank( $after );
		}
		$crash = empty( $call->context['crash_before'] ) ? self::code_crash() : null;
		$call->routine( self::ID, 'ran', true === ( $after['ok'] ?? null ) ? 'site ok after' : ( false === ( $after['ok'] ?? null ) ? 'site broken after' : 'site not verifiable after' ), self::check_facts( $after ) );
		$maintenance = $this->maintenance( $call, $result, $after );

		$result->health = array(
			'ok'     => $after['ok'] ?? null,
			'before' => $before,
			'after'  => $after,
		);

		$broken = false === ( $after['ok'] ?? null ) || null !== $crash;
		if ( $broken && true === ( $before['ok'] ?? null ) ) {
			$outcome                    = $this->journal->discard( $call, 'site_broken' );
			$call->context['discarded'] = true;
			$call->context['restored']  = ! empty( $outcome['restored'] );
			if ( $crash ) {
				/**
				 * Site check put back a change that made the persistent code of the add-on crash: the
				 * add-on leaves safe mode (Synenia Pro: the snippets).
				 *
				 * @param array $crash file, line, message.
				 */
				do_action( \Synenia\Kernel\Extension::SNIPPETS_UNDONE, $crash );
			}
			$cause  = $crash
				? 'This change made snippet code fail (' . $crash['message'] . ' in ' . $crash['file'] . ' line ' . $crash['line'] . ')'
				: ( 'fatal' === ( $after['checks']['home']['result'] ?? '' ) && ! empty( $after['checks']['home']['blank'] ) ? 'The home page came back blank after this change (a fatal error with errors hidden)' : 'The site returned a fatal error after this change' );
			$text   = $outcome['failed']
				? $cause . '. Synenia tried to put the previous version back but could NOT restore everything: the site may still be broken. Fix it now.'
				: $cause . ', so the previous version was restored automatically. Fix the code and try again.';
			$failed = Result::fail(
				new \WP_Error(
					'synenia_site_broken',
					$text,
					array(
						'restored'       => $outcome['restored'],
						'restore_failed' => $outcome['failed'],
						'crash'          => $crash,
					)
				)
			);
			$failed->health = $result->health;
			return $failed;
		}
		if ( ! $broken && true === ( $after['ok'] ?? null ) ) {
			$styles = ( $this->styles )();
			if ( is_array( $styles ) ) {
				$result->health['styles'] = $styles;
				if ( $styles['missing'] ) {
					$result->warnings[] = 'The home page, as visitors get it, links ' . count( $styles['missing'] ) . ' stylesheet(s) that are not there (404): it shows without style. Usually a page cached before the CSS files were regenerated: call synenia/flush-cache, then check the page. Missing: ' . implode( ', ', array_slice( $styles['missing'], 0, 3 ) ) . '.';
				}
			}
			// The pages of the site only after the tools that always check it (updates, activations): not after every file written.
			$pages = 'always' === $call->definition->health ? (array) ( $this->pages )() : array();
			if ( $pages ) {
				$result->health['pages'] = $pages;
				$call->routine(
					self::ID,
					'ran',
					'',
					array( array( 'Pages', implode( ', ', array_map( static fn( $page ) => $page['path'] . ' ' . $page['result'], $pages ) ) ) )
				);
				$bad                     = array_filter( $pages, static fn( $page ) => 'broken' === $page['result'] );
				foreach ( $bad as $page ) {
					$result->warnings[] = 'Page ' . $page['path'] . ' of this site is not right after this change: ' . $page['why'] . '. Nothing was undone: check it (synenia/render-page) and tell the user.';
				}
			}
		}
		if ( $broken ) {
			// Failing before: not this change. Not readable before: nobody knows, and saying "already failing" would be false.
			$result->warnings[] = false === ( $before['ok'] ?? null )
				? 'The site was already failing before this change, so it was not reverted. Check the debug log.'
				: 'The site fails after this change, and Synenia could not load it before: it cannot tell whether this change broke it, so nothing was put back. Check the site now and undo the change (synenia/undo-change) if it is the cause.';
		} elseif ( null === ( $after['ok'] ?? null ) && ! empty( $after['reason'] ) && ! $maintenance ) {
			$result->warnings[] = $after['reason'];
		}
		return $result;
	}

	/**
	 * The PHP files this call wrote are reset in OPcache before the site is loaded again, so the
	 * check runs the new code. Folders (plugins, themes) reset OPcache themselves.
	 */
	private function reset_opcache( Call $call, Result $result ): void {
		// Only a help for the check after: whatever goes wrong here, the check still runs.
		try {
			$files = array();
			foreach ( (array) Copy::targets( $call ) as $target ) {
				if ( $target instanceof Target && 'file' === $target->type && Code_Files::is_php_file( $target->id ) ) {
					$files[] = $target->id;
				}
			}
			if ( ! $files ) {
				return;
			}
			$reset = ( $this->opcache )( $files );
		} catch ( \Throwable $e ) {
			$call->routine( self::ID, 'ran', '', array( array( 'OPcache', 'not reset: ' . $e->getMessage() ) ) );
			return;
		}
		if ( empty( $reset['enabled'] ) ) {
			return;
		}
		$facts = array( array( 'OPcache', 'reset for ' . count( $files ) . ' file(s)' ) );
		foreach ( array_unique( (array) ( $reset['warnings'] ?? array() ) ) as $warning ) {
			if ( is_string( $warning ) && '' !== $warning && ! in_array( $warning, $result->warnings, true ) ) {
				$result->warnings[] = $warning;
				$facts[]            = array( 'OPcache', $warning );
			}
		}
		$call->routine( self::ID, 'ran', '', $facts );
	}

	/**
	 * Resets OPcache for each file, without waiting: the writer of the file already waited once.
	 *
	 * @param string[] $files Absolute paths of PHP files.
	 * @return array{enabled: bool, warnings: string[]}
	 */
	public static function reset_php_files( array $files ): array {
		if ( ! Code_Files::opcache()['enabled'] ) {
			return array( 'enabled' => false, 'warnings' => array() );
		}
		$warnings = array();
		foreach ( $files as $file ) {
			$warning = Code_Files::reset_opcache( $file, false );
			if ( null !== $warning ) {
				$warnings[] = $warning;
			}
		}
		return array( 'enabled' => true, 'warnings' => $warnings );
	}

	/**
	 * A home that answers 503 with .maintenance in the root: an update is running (WordPress
	 * answers 503 only for a file younger than 10 minutes) or was interrupted. The file may belong
	 * to an update running now, so it is never removed: the check stays not verified and the AI is told.
	 *
	 * @return bool Whether the site was in maintenance.
	 */
	private function maintenance( Call $call, Result $result, array $after ): bool {
		$file = $this->maintenance_file ?? ABSPATH . '.maintenance';
		if ( 503 !== ( $after['checks']['home']['status'] ?? null ) || ! is_file( $file ) ) {
			return false;
		}
		$age                = max( 0, time() - (int) filemtime( $file ) );
		$result->warnings[] = 'The site is in maintenance mode (.maintenance): an update is running or was interrupted. Nothing was removed; check again in a few minutes, or remove the file if no update is running.';
		$call->routine( self::ID, 'ran', '', array( array( 'Maintenance', 'site in maintenance mode (.maintenance, ' . $age . ' s old)' ) ) );
		return true;
	}


	/** The fatal error of the persistent code an add-on loads (Synenia Pro: the snippets in safe mode), or null. */
	private static function code_crash(): ?array {
		/**
		 * The crash of the code the add-on loads on every request; null when there is none.
		 *
		 * @param array|null $crash file, line, message.
		 */
		$crash = apply_filters( \Synenia\Kernel\Extension::SNIPPETS_CRASH, null );
		return is_array( $crash ) ? $crash : null;
	}
}
