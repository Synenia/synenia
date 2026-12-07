<?php
/**
 * Procedures: the steps to follow for a common job, built for this site. They come from the
 * library (the ones of the Base in Procedure_Library, and what an add-on gives through
 * Extension::PROCEDURES: Synenia Pro brings its procedures, the full health check and the pack
 * downloaded for the license) and, through Extension::OWN_PROCEDURES, from the procedures the
 * administrators write for this site, which are a feature of Synenia Pro: writing, changing,
 * importing and exporting them is the add-on's code. Each module adds the steps of its plugin
 * (procedure_steps()), an add-on more through Extension::PROCEDURE_STEPS (Synenia Pro: the steps
 * of the site). The agent reads a procedure with synenia/get-procedure. Text only: a procedure
 * does nothing by itself.
 *
 * The Base writes only "off" of its option: "steps" and "own" (written by the add-on) and the
 * pack stay saved as they are, whatever is on the site.
 */

namespace Synenia\Knowledge;

use Synenia\Kernel\Levels;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

final class Procedures {

	/** What the administrators chose: off (names), steps (name => lines), own (name => definition). */
	const OPTION = 'synenia_procedures';

	/** The pack downloaded for the license: array( version, updated, procedures => name => definition ). Read by Synenia Pro; the Base keeps its names reserved. */
	const PACK_OPTION = 'synenia_procedure_pack';

	/**
	 * Names of the procedures Synenia Pro brings. Reserved on every site, with the add-on or
	 * without: a procedure of the site with one of these names would be hidden when the add-on
	 * comes. Its suite checks that the add-on brings exactly these.
	 */
	const PRO_NAMES = array( 'safe-updates', 'security-report', 'speed-up', 'landing-page', 'build-page', 'delivery-report', 'tracking-gtm', 'tracking-pixelyoursite', 'e-commerce', 'cleanup', 'migration', 'seo-audit' );

	/**
	 * How every procedure ends (#21): a report that shows the work followed a method. The report
	 * of a procedure adds what is its own. A procedure whose report is a text for the client
	 * (delivery-report) sets summary false and keeps only its own.
	 */
	const SUMMARY = "When the job is done, close with a report for the person who manages the site, in their language and in plain words:\n1. What was asked.\n2. The steps of this procedure: done, skipped (and why) or not applicable here.\n3. The choices made and why.\n4. The changes, each with its number in the change journal when it has one and how to undo it; say when a change is not in the journal (made with synenia/execute-php or in wp-admin) and cannot be undone from there.\n5. The checks made and what they showed.\n6. What they must still check themselves, and the limits or risks left.\nDo not promise that the site is secure or that nothing can go wrong.";

	/**
	 * How a procedure asks the person (reopened #21, rules of Francesco of 2026-11-27): they may own
	 * the site, not develop it. In every procedure, after the opening line.
	 */
	const ASKING = "How to ask the user, who may own the site and not be a developer:\n- Few questions, each answered yes or no, or with a choice between two or three options. Details only if they ask.\n- One question at a time per subject, each one readable alone: say what happens with yes and what with no.\n- Plain words: no technical term without saying what it means (not \"block style variations\" but \"looks for the cards, kept in the theme and usable on every page\").\n- Decide alone what can be changed with one word later and touches nothing else on the site (the wording of a text once its content is agreed, colours taken from the theme), and say it in the report. Ask only for what applies to the whole site or is hard to undo (styles of the theme, publishing, settings).\n- The steps of the procedure that say to ask or agree, and every change that needs confirm=true or a yes, come first: deciding alone never replaces them.";

	const BUILT_IN = 'built-in';
	const PACK     = 'pack';
	const SITE     = 'site';

	/** A name made from a title: lower case letters, digits and dashes. Pure. */
	public static function slug( string $title ): string {
		$slug = strtolower( trim( (string) preg_replace( '/[^A-Za-z0-9]+/', '-', $title ), '-' ) );
		return substr( $slug, 0, 40 );
	}

	/**
	 * A definition that came from outside the code (a pack, the form of the back end), cleaned;
	 * null when it has no title or no step. Pure.
	 *
	 * @param mixed $raw title, when, steps (lines or text), and for a pack needs, notes, report.
	 */
	public static function clean( $raw ): ?array {
		if ( ! is_array( $raw ) ) {
			return null;
		}
		$line  = static fn( $value, int $max ): string => mb_substr( trim( (string) preg_replace( '/\s+/u', ' ', wp_strip_all_tags( is_string( $value ) ? $value : '' ) ) ), 0, $max );
		$title = $line( $raw['title'] ?? '', 80 );
		$steps = Site_Rules::sanitize( $raw['steps'] ?? array() );
		if ( '' === $title || array() === $steps ) {
			return null;
		}
		$out = array(
			'title'  => $title,
			'when'   => $line( $raw['when'] ?? '', 300 ),
			'needs'  => array_values( array_filter( array_map( 'strval', (array) ( $raw['needs'] ?? array() ) ), static fn( $name ) => (bool) preg_match( '#^[a-z0-9-]+/[a-z0-9-]+$#', $name ) ) ),
			'steps'  => $steps,
			'notes'  => Site_Rules::sanitize( $raw['notes'] ?? array() ),
			'report' => $line( $raw['report'] ?? '', 1200 ),
		);
		if ( false === ( $raw['summary'] ?? true ) ) {
			$out['summary'] = false;
		}
		return $out;
	}

	/**
	 * Every procedure with where it comes from. A pack replaces an included procedure of the
	 * same name (it is its newer text); one of the site never replaces another. Pure.
	 *
	 * @param array $built_in Name => definition (trusted, from the code).
	 * @param array $pack     Name => raw definition.
	 * @param array $own      Name => raw definition.
	 * @return array<string, array> Name => definition + origin.
	 */
	public static function merge( array $built_in, array $pack, array $own ): array {
		$all = array();
		foreach ( $built_in as $name => $def ) {
			$all[ (string) $name ] = $def + array( 'origin' => self::BUILT_IN );
		}
		foreach ( $pack as $name => $raw ) {
			$def  = self::clean( $raw );
			$name = self::slug( (string) $name );
			if ( null !== $def && '' !== $name ) {
				$all[ $name ] = $def + array( 'origin' => self::PACK );
			}
		}
		foreach ( $own as $name => $raw ) {
			$def  = self::clean( $raw );
			$name = self::slug( (string) $name );
			if ( null !== $def && '' !== $name && ! isset( $all[ $name ] ) ) {
				$all[ $name ] = array( 'needs' => array() ) + $def + array( 'origin' => self::SITE );
			}
		}
		return $all;
	}

	/**
	 * The steps of a definition for a site where these abilities are open. Pure.
	 *
	 * @param array<string, mixed>|null $open Names of the open abilities as keys; null = all.
	 * @return string[]
	 */
	public static function steps_of( array $def, ?array $open = null ): array {
		$steps = array();
		foreach ( (array) ( $def['steps'] ?? array() ) as $step ) {
			if ( is_array( $step ) ) {
				$step = null === $open || isset( $open[ $step[0] ] ) ? $step[1] : $step[2];
			}
			if ( is_string( $step ) && '' !== $step ) {
				$steps[] = $step;
			}
		}
		return $steps;
	}

	/**
	 * The abilities a procedure needs that this site does not have. Pure.
	 *
	 * @param array<string, mixed> $available Names of the abilities of the site as keys.
	 * @return string[]
	 */
	public static function missing( array $def, array $available ): array {
		return array_values( array_filter( (array) ( $def['needs'] ?? array() ), static fn( $name ) => ! isset( $available[ $name ] ) ) );
	}

	/**
	 * The definition a site reads: with its "full" part (when, steps after the ones of the
	 * definition, report) only where $full is true. Pure.
	 */
	public static function resolve( array $def, bool $full ): array {
		$part = $def['full'] ?? null;
		unset( $def['full'] );
		if ( $full && is_array( $part ) ) {
			foreach ( array( 'when', 'report' ) as $key ) {
				if ( isset( $part[ $key ] ) ) {
					$def[ $key ] = $part[ $key ];
				}
			}
			$def['steps'] = array_merge( (array) ( $def['steps'] ?? array() ), (array) ( $part['steps'] ?? array() ) );
		}
		return $def;
	}

	/**
	 * The steps of a procedure as the modules and the add-ons give them, split in two: the steps
	 * of the modules (strings and full steps, see module_lines()) and the steps of the site
	 * (array( site => true, text ), written under their own heading). Pure.
	 *
	 * @param array $steps What Extension::PROCEDURE_STEPS returned.
	 * @return array{0: array<int, string|array{full: bool, text: string}>, 1: string[]}
	 */
	public static function split_steps( array $steps ): array {
		$modules = array();
		$site    = array();
		foreach ( $steps as $step ) {
			if ( is_array( $step ) && ! empty( $step['site'] ) ) {
				if ( is_string( $step['text'] ?? null ) && '' !== $step['text'] ) {
					$site[] = $step['text'];
				}
			} elseif ( is_string( $step ) || is_array( $step ) ) {
				$modules[] = $step;
			}
		}
		return array( $modules, $site );
	}

	/**
	 * The steps the modules add, as plain text: a step is a string, or array( full => bool, text ),
	 * and a "full" step is kept only where $full is true. Pure.
	 *
	 * @param array<int, string|array{full: bool, text: string}> $module_steps
	 * @return string[]
	 */
	public static function module_lines( array $module_steps, bool $full ): array {
		$lines = array();
		foreach ( $module_steps as $step ) {
			if ( is_array( $step ) ) {
				if ( ! empty( $step['full'] ) && ! $full ) {
					continue;
				}
				$step = $step['text'] ?? '';
			}
			if ( is_string( $step ) && '' !== $step ) {
				$lines[] = $step;
			}
		}
		return $lines;
	}

	/**
	 * The text of a procedure: numbered steps (its own, then the ones of the modules), the steps
	 * of the site, what to keep in mind and how to report. Pure.
	 *
	 * @param array<int, string|array{full: bool, text: string}> $module_steps Steps of the modules of this site.
	 * @param string[]                  $site_steps   Steps written by the administrators.
	 * @param array<string, mixed>|null $open         Open abilities (see steps_of()).
	 * @param bool|null                 $full         The "full" part of the procedure and of the steps; null = what the level of the site allows (health-check:full).
	 */
	public static function compose( array $def, array $module_steps, array $site_steps, ?array $open = null, ?bool $full = null ): string {
		$full  = $full ?? Levels::allows( 'health-check:full' );
		$def   = self::resolve( $def, $full );
		$steps = array_merge( self::steps_of( $def, $open ), self::module_lines( $module_steps, $full ) );
		$lines = array();
		foreach ( $steps as $i => $step ) {
			$lines[] = ( $i + 1 ) . '. ' . $step;
		}
		$when  = (string) ( $def['when'] ?? '' );
		$title = (string) ( $def['title'] ?? '' );
		$text  = $title . ( '' === $when ? '' : ': ' . $when ) . "\n\n" . self::announce( $title, (string) ( $def['origin'] ?? self::BUILT_IN ) ) . "\n\n" . self::ASKING . "\n\nFollow these steps in order. They are built for the plugins of this site.\n\n" . implode( "\n", $lines );
		if ( array() !== $site_steps ) {
			$text .= "\n\nSteps added by the administrators of this site (do them too):\n- " . implode( "\n- ", $site_steps );
		}
		$notes = (array) ( $def['notes'] ?? array() );
		if ( array() !== $notes ) {
			$text .= "\n\nKeep in mind:\n- " . implode( "\n- ", $notes );
		}
		$report = (string) ( $def['report'] ?? '' );
		if ( false === ( $def['summary'] ?? true ) ) {
			return '' === $report ? $text : $text . "\n\n" . $report;
		}
		$report = (string) preg_replace( '/^Report:\s*/', '', $report );
		return $text . "\n\n" . self::SUMMARY . ( '' === $report ? '' : "\n\nThis procedure also asks: " . $report );
	}

	/** The line that opens a procedure: the user knows which method the work follows. Pure. */
	public static function announce( string $title, string $origin = self::BUILT_IN ): string {
		if ( self::SITE === $origin ) {
			return 'Tell the user in one line, before step 1, that you follow the procedure "' . $title . '", written for this site.';
		}
		return 'Tell the user in one line, before step 1, that you follow the Synenia procedure "' . $title . '".';
	}

	/**
	 * Names of the procedures that are not of the site (included, of the Pro, downloaded), whatever
	 * the level of the site and whether the add-on is on: a procedure the level hides keeps its
	 * name, so one of the site cannot take it (merge() would drop it).
	 *
	 * @return string[]
	 */
	public static function reserved_names(): array {
		return array_values( array_unique( array_merge( array_map( 'strval', array_keys( self::library() ) ), self::PRO_NAMES, self::pack_names() ) ) );
	}

	/**
	 * The included procedures: the ones of the Base and the ones an add-on gives through
	 * Extension::PROCEDURES. A definition may carry its origin (PACK for the pack of the Pro);
	 * without it, it is BUILT_IN.
	 *
	 * @return array<string, array> Name => definition.
	 */
	public static function library(): array {
		/**
		 * The library of the included procedures. Synenia Pro adds its procedures, the full part
		 * of health-check and the pack; the Base decides with Levels which ones a site reads.
		 *
		 * @param array<string, array> $library Name => definition, from Procedure_Library::BUILT_IN.
		 */
		$library = apply_filters( \Synenia\Kernel\Extension::PROCEDURES, Procedure_Library::BUILT_IN );
		$all     = array();
		foreach ( is_array( $library ) ? $library : array() as $name => $def ) {
			if ( is_string( $name ) && '' !== $name && is_array( $def ) && isset( $def['title'] ) ) {
				$all[ $name ] = $def;
			}
		}
		return $all;
	}

	/** @return string[] Names of the procedures of the stored pack, as merge() reads them, whatever the level of the site. */
	public static function pack_names(): array {
		$pack  = get_option( self::PACK_OPTION, array() );
		$names = array();
		foreach ( is_array( $pack ) && is_array( $pack['procedures'] ?? null ) ? $pack['procedures'] : array() as $name => $raw ) {
			$name = self::slug( (string) $name );
			if ( '' !== $name && null !== self::clean( $raw ) ) {
				$names[] = $name;
			}
		}
		return $names;
	}

	// ---- This site -----------------------------------------------------------------------------

	/**
	 * What is stored. "steps" and "own" are kept as they were saved (the add-on reads and writes
	 * them); the Base changes only "off", and leaves every other part of the option as it is.
	 *
	 * @return array{off: string[], steps: array<string, mixed>, own: array<string, array>}
	 */
	public static function state(): array {
		$stored = get_option( self::OPTION, array() );
		$stored = is_array( $stored ) ? $stored : array();
		return array(
			'off'   => array_values( array_filter( array_map( 'strval', (array) ( $stored['off'] ?? array() ) ) ) ),
			'steps' => is_array( $stored['steps'] ?? null ) ? $stored['steps'] : array(),
			'own'   => is_array( $stored['own'] ?? null ) ? $stored['own'] : array(),
		);
	}

	/** @return array<string, array> Every procedure of this site, with its origin. The ones of the Pro on a Base site are not here. */
	public static function all(): array {
		return self::all_in( Levels::TABLE, Levels::site() );
	}

	/**
	 * Same as all(), over any levels table and for any level of the site. The included procedures
	 * that level does not allow are not listed, and keep their names (a procedure of the site
	 * cannot take them); the ones of the pack are listed only where procedure-pack is allowed.
	 * The procedures of the site are the ones an add-on gives through Extension::OWN_PROCEDURES
	 * (Synenia Pro, where its key allows them): without one there are none.
	 *
	 * @return array<string, array>
	 */
	public static function all_in( array $table, string $site ): array {
		$reserved = array_merge( self::PRO_NAMES, self::pack_names() );
		$own      = array_filter( self::own(), static fn( $name ): bool => ! in_array( self::slug( (string) $name ), $reserved, true ), ARRAY_FILTER_USE_KEY );
		$all      = self::merge( self::library(), array(), $own );
		$full     = Levels::allows_in( $table, $site, 'health-check:full' );
		foreach ( $all as $name => $def ) {
			if ( self::PACK === $def['origin'] && ! Levels::allows_in( $table, $site, 'procedure-pack' ) ) {
				unset( $all[ $name ] );
			} elseif ( self::BUILT_IN !== $def['origin'] ) {
				continue;
			} elseif ( ! self::allowed_in( $table, $site, $name ) ) {
				unset( $all[ $name ] );
			} else {
				$all[ $name ] = self::resolve( $def, $full ); // The listing says what the procedure says: the full when on Pro.
			}
		}
		return $all;
	}

	/**
	 * The procedures of the site an add-on gives (Extension::OWN_PROCEDURES): name => raw
	 * definition, cleaned by merge(). None without an add-on.
	 *
	 * @return array<string, mixed>
	 */
	public static function own(): array {
		/**
		 * The procedures written for this site. Synenia Pro gives the saved ones where its key
		 * allows them; the Base has none.
		 *
		 * @param array<string, mixed> $own Name => definition (title, when, steps).
		 */
		$own = apply_filters( \Synenia\Kernel\Extension::OWN_PROCEDURES, array() );
		return is_array( $own ) ? $own : array();
	}

	/**
	 * Whether a site of this level reads an included procedure: its procedure: row says it. Without
	 * a row, the procedures of the Base (Procedure_Library) are Base and the ones an add-on brings
	 * are Pro: a Pro procedure released before the Base that writes its row stays locked. Pure.
	 */
	public static function allowed_in( array $table, string $site, string $name ): bool {
		$feature = 'procedure:' . $name;
		if ( ! isset( $table[ $feature ] ) && ! isset( Procedure_Library::BUILT_IN[ $name ] ) ) {
			$table[ $feature ] = Levels::PRO;
		}
		return Levels::allows_in( $table, $site, $feature );
	}

	/** @return array<string, array> The included procedures this site's level does not run: name => definition (for the back end, which shows them locked). */
	public static function locked(): array {
		$locked = array();
		foreach ( self::library() as $name => $def ) {
			$def += array( 'origin' => self::BUILT_IN );
			if ( self::BUILT_IN === $def['origin'] && ! self::allowed_in( Levels::TABLE, Levels::site(), $name ) ) {
				$locked[ $name ] = $def;
			}
		}
		return $locked;
	}

	/**
	 * The feature of the Pro that keeps an included procedure from this site, or null: its
	 * procedure: row, or procedure-pack for one of the pack. A procedure the site does not know
	 * (none of the library, as on a Base without the add-on) is not refused: it does not exist.
	 */
	public static function refused_by( string $name ): ?string {
		$def = self::library()[ $name ] ?? null;
		if ( null === $def ) {
			return null;
		}
		if ( self::PACK === ( $def['origin'] ?? self::BUILT_IN ) ) {
			return Levels::allows( 'procedure-pack' ) ? null : 'procedure-pack';
		}
		return self::allowed_in( Levels::TABLE, Levels::site(), $name ) ? null : 'procedure:' . $name;
	}

	public static function exists( string $name ): bool {
		return isset( self::all()[ $name ] );
	}

	public static function is_on( string $name ): bool {
		return ! in_array( $name, self::state()['off'], true );
	}

	public static function toggle( string $name, bool $on ): bool {
		if ( ! self::exists( $name ) ) {
			return false;
		}
		$off = array_values( array_diff( self::state()['off'], array( $name ) ) );
		if ( ! $on ) {
			$off[] = $name;
		}
		// Only "off" changes: the parts of the add-on ("steps", "own") stay as they were saved.
		$stored        = get_option( self::OPTION, array() );
		$stored        = is_array( $stored ) ? $stored : array();
		$stored['off'] = $off;
		update_option( self::OPTION, $stored, false );
		return true;
	}

	/** Names of every ability registered on the site, as keys (the ones of other plugins too). */
	private static function available(): array {
		$names = array_fill_keys( array_keys( \Synenia\Plugin::registry()->abilities() ), true );
		if ( function_exists( 'wp_get_abilities' ) ) {
			foreach ( wp_get_abilities() as $ability ) {
				$names[ $ability->get_name() ] = true;
			}
		}
		return $names;
	}

	/** @return string[] The abilities this procedure needs that the site does not have. */
	public static function missing_here( string $name ): array {
		$all = self::all();
		return isset( $all[ $name ] ) ? self::missing( $all[ $name ], self::available() ) : array();
	}

	/** @return array<string, string> The procedures an agent can follow now: name => when to use it. */
	public static function names(): array {
		$available = self::available();
		$list      = array();
		foreach ( self::all() as $name => $def ) {
			if ( self::is_on( $name ) && array() === self::missing( $def, $available ) ) {
				$list[ $name ] = trim( $def['title'] . ': ' . $def['when'], ': ' );
			}
		}
		return $list;
	}

	/** The procedure as the agent receives it on this site, or null when there is none. */
	public static function text( string $name ): ?string {
		$all = self::all();
		if ( ! isset( $all[ $name ] ) ) {
			return null;
		}
		$registry = \Synenia\Plugin::registry();
		/**
		 * The steps of a procedure on this site. Synenia Pro adds the full steps of the health
		 * check and the steps of the site (marked "site", see split_steps()).
		 *
		 * @param array  $steps Steps of the modules (see Module_Registry::procedure_steps()).
		 * @param string $name  Name of the procedure.
		 * @param array  $open  Names of the abilities open on the site, as keys.
		 */
		$steps = apply_filters( \Synenia\Kernel\Extension::PROCEDURE_STEPS, $registry->procedure_steps( $name ), $name, $registry->abilities() );
		$steps = self::split_steps( is_array( $steps ) ? $steps : array() );
		return self::compose( $all[ $name ], $steps[0], $steps[1], self::available() );
	}
}
