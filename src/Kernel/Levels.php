<?php
/**
 * Levels: one table says what is Base and what is Pro. A feature is a name; what is not in the
 * table is Base. Moving a feature between the levels is a change to one row of TABLE.
 *
 * Names: "ability:<full name>", "module:<id>", "procedure:<name>" and the plain names below.
 */

namespace Synenia\Kernel;

use Synenia\Knowledge\Procedures;
use Synenia\Modules\Module_Registry;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

final class Levels {

	const BASE = 'base';
	const PRO  = 'pro';

	const TABLE = array(
		// Procedures (one row per included procedure; name = key of the library, see Procedures::library()).
		'procedure:safe-updates'    => self::PRO,
		'procedure:security-report' => self::PRO,
		'procedure:delivery-report' => self::PRO,
		'procedure:speed-up'        => self::PRO,
		'procedure:landing-page'    => self::PRO,
		'procedure:build-page'      => self::PRO,
		'procedure:tracking-gtm'    => self::PRO,
		'procedure:tracking-pixelyoursite' => self::PRO,
		'procedure:seo-audit' => self::PRO,
		'procedure:migration' => self::PRO,
		'procedure:cleanup' => self::PRO,
		'procedure:e-commerce' => self::PRO,
		'procedure-pack'            => self::PRO, // Procedures that came with the license.
		'health-check:full'         => self::PRO, // Security, SEO, important pages, professional report.
		// Customization.
		'site-steps'                => self::PRO, // Steps added to the included procedures.
		'access-map-edit'           => self::PRO, // Editing the permissions of a person.
		// Base even though written here, so they show: they used to be Pro.
		'kit-import'                => self::BASE,
		'plugin-journal'            => self::BASE, // Journal of Elementor, GTM4WP and PixelYourSite.
	);

	/**
	 * The plain names the code asks the table about (Levels::allows( 'site-steps' ) and the
	 * like). A plain row of TABLE that is not here is a misspelling: the unit tests report it.
	 */
	const FEATURES = array( 'procedure-pack', 'health-check:full', 'site-steps', 'access-map-edit', 'kit-import', 'plugin-journal' );

	/**
	 * Limits: name => array( Base, Pro ). The Base reads only the ones in USED_LIMITS.
	 * own-procedures and check-pages are kept for Synenia Pro 0.4 and older, which read them to
	 * write the License tab: the Base has no procedures of its own and no pages to choose (0), the
	 * Pro of today keeps its own numbers (Pro\Procedures\Own::MAX, Pro\Admin\Check_Pages::MAX).
	 * They go when no published Pro reads them any more.
	 */
	const LIMITS = array(
		'own-procedures' => array( 0, 20 ),
		'check-pages'    => array( 0, 50 ),
		'history-days'   => array( 7, 3650 ), // Days of MCP Activity and journal kept: Base 7, fixed (decision of 24 November 2026); Pro: the setting.
	);

	/** The limits the Base applies and shows. */
	const USED_LIMITS = array( 'history-days' );

	/** @var string|null Level of the site for this request. */
	private static $site = null;

	/**
	 * Level of this site: Base, unless an add-on says Pro (Synenia Pro does it with a valid key).
	 * Read once per request: reset() makes the next call ask again.
	 */
	public static function site(): string {
		if ( null === self::$site ) {
			/**
			 * Level of the site. Synenia Pro answers 'pro' when the site has a valid key.
			 *
			 * @param string $level 'base' or 'pro'.
			 */
			$level      = apply_filters( Extension::SITE_LEVEL, self::BASE );
			self::$site = self::PRO === $level ? self::PRO : self::BASE;
		}
		return self::$site;
	}

	/** Level of a feature: its row in the table, otherwise Base. */
	public static function of( string $feature ): string {
		return self::of_in( self::TABLE, $feature );
	}

	/** Same as of(), over any table. */
	public static function of_in( array $table, string $feature ): string {
		return self::PRO === ( $table[ $feature ] ?? self::BASE ) ? self::PRO : self::BASE;
	}

	/** Whether this site can use the feature. */
	public static function allows( string $feature ): bool {
		return self::allows_in( self::TABLE, self::site(), $feature );
	}

	/** Same as allows(), over any table and for any level of the site. Pure. */
	public static function allows_in( array $table, string $site, string $feature ): bool {
		return self::BASE === self::of_in( $table, $feature ) || self::PRO === $site;
	}

	/** A limit for the level of this site. */
	public static function limit( string $name ): int {
		return (int) ( self::LIMITS[ $name ][ self::PRO === self::site() ? 1 : 0 ] ?? 0 );
	}

	public static function refusal( string $feature ): \WP_Error {
		return new \WP_Error( 'synenia_pro_feature', sprintf( '%s is part of Synenia Pro on this site. Tell the user.', $feature ) );
	}

	/**
	 * Names of the table that are not in $known.
	 *
	 * @param string[] $known Valid names (see known_names()).
	 * @return string[]
	 */
	public static function unknown( array $known ): array {
		return self::unknown_in( self::TABLE, $known );
	}

	/** Same as unknown(), over any table. */
	public static function unknown_in( array $table, array $known ): array {
		return array_values( array_diff( array_keys( $table ), $known ) );
	}

	/**
	 * Every valid name: the plain names of FEATURES, an ability: row for each ability of every
	 * module Synenia ships (available on this site or not, hidden ones too), a module: row for
	 * each of those modules, a procedure: row for each included procedure (the ones of the Base
	 * and the ones an add-on gives through Extension::PROCEDURES).
	 *
	 * @return string[]
	 */
	public static function known_names( Module_Registry $registry ): array {
		$known = self::FEATURES;
		foreach ( $registry->every_module() as $module ) {
			$known[] = 'module:' . $module->id();
			foreach ( $module->abilities() as $ability ) {
				$known[] = 'ability:' . $ability->full_name();
			}
		}
		foreach ( array_keys( Procedures::library() ) as $name ) {
			$known[] = 'procedure:' . $name;
		}
		return $known;
	}

	/** Forgets the level of the request: after a key is saved or removed, and in the tests. */
	public static function reset(): void {
		self::$site = null;
	}
}
