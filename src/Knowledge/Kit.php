<?php
/**
 * The kit: what an agency sets up once and brings to every site, in one file. Its parts are the
 * procedures written on the site, the rules of the site, the snippets (Synenia Pro: the Base
 * neither reads nor writes them, see Extension::KIT_SNIPPETS and IMPORT_SNIPPETS) and the settings
 * of the plugins Synenia knows how to carry (GTM4WP), without what belongs to one site only
 * (container ids, keys). The procedures are a feature of Synenia Pro: they are exported as the
 * add-on gives them (Extension::OWN_PROCEDURES) and imported by it (Extension::IMPORT_PROCEDURES);
 * without it the part is empty on export and left out on import.
 *
 * Importing adds and never replaces: a procedure with the same name is the exception, as in the
 * procedures file. Snippets arrive switched off, whatever their state was: code from a file
 * runs on a site only after an administrator has looked at it.
 */

namespace Synenia\Knowledge;


if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

final class Kit {

	const FORMAT           = 'synenia-kit';
	const FILE_MAX         = 1000000;
		const SNIPPETS_MAX      = 30;
	const PARTS            = array( 'procedures', 'site_rules', 'snippets', 'gtm4wp' );

	/** GTM4WP settings that belong to one site: the container, its environment, keys of other services. */
	const GTM4WP_OPTION   = 'gtm4wp-options';
	const GTM4WP_EXCLUDED = array( 'gtm-code', 'gtm-containers', 'gtm-env-gtm-auth', 'gtm-env-gtm-preview', 'gtm-domain-name', 'gtm-custom-path', 'geo-apikey', 'weather-openweathermap-apikey', 'gdm-destinations', 'integrate-amp-id', 'integrate-axeptio-projectid', 'event-dailymotion-playerid' );
	const SECRET_KEY      = '/key|auth|secret|token|password|credential/i';

	// ---- Pure ----------------------------------------------------------------------------------

	/**
	 * The file of a kit.
	 *
	 * @param array<string, mixed> $parts Part name => content, already clean.
	 */
	public static function compose( array $parts, string $site, int $time ): array {
		return array(
			'format'      => self::FORMAT,
			'version'     => 1,
			'site'        => $site,
			'exported_at' => gmdate( 'c', $time ),
			'parts'       => array_intersect_key( $parts, array_flip( self::PARTS ) ),
		);
	}

	/**
	 * Reads a kit file and cleans every part. Null when it is not a kit, is too big or holds
	 * nothing usable.
	 *
	 * @return array{site: string, parts: array<string, array>}|null
	 */
	public static function read( string $json ): ?array {
		if ( '' === $json || strlen( $json ) > self::FILE_MAX ) {
			return null;
		}
		$data = json_decode( $json, true );
		if ( ! is_array( $data ) || self::FORMAT !== ( $data['format'] ?? '' ) || ! is_array( $data['parts'] ?? null ) ) {
			return null;
		}
		$raw   = $data['parts'];
		$parts = array();

		$procedures = array();
		foreach ( is_array( $raw['procedures'] ?? null ) ? $raw['procedures'] : array() as $name => $def ) {
			$def  = Procedures::clean( $def );
			$name = Procedures::slug( (string) $name );
			if ( null !== $def && '' !== $name ) {
				$procedures[ $name ] = array(
					'title' => $def['title'],
					'when'  => $def['when'],
					'steps' => $def['steps'],
				);
			}
		}
		if ( $procedures ) {
			$parts['procedures'] = $procedures;
		}

		$rules = Site_Rules::sanitize( is_array( $raw['site_rules'] ?? null ) ? $raw['site_rules'] : array() );
		if ( $rules ) {
			$parts['site_rules'] = $rules;
		}

		// Snippets are code: the Base does not read them, it passes them as they are to Synenia Pro
		// (Extension::IMPORT_SNIPPETS), which checks them. Only rows, at most SNIPPETS_MAX.
		$files = array_values( array_filter( is_array( $raw['snippets'] ?? $raw['sandbox'] ?? null ) ? ( $raw['snippets'] ?? $raw['sandbox'] ) : array(), 'is_array' ) ); // 'sandbox': kits exported before 0.44.
		if ( $files ) {
			$parts['snippets'] = array_slice( $files, 0, self::SNIPPETS_MAX );
		}

		$gtm = self::clean_settings( is_array( $raw['gtm4wp'] ?? null ) ? $raw['gtm4wp'] : array(), self::GTM4WP_EXCLUDED );
		if ( $gtm ) {
			$parts['gtm4wp'] = $gtm;
		}

		if ( ! $parts ) {
			return null;
		}
		return array(
			'site'  => mb_substr( wp_strip_all_tags( is_string( $data['site'] ?? null ) ? $data['site'] : '' ), 0, 120 ),
			'parts' => $parts,
		);
	}

	/**
	 * The settings of a plugin a kit may carry: plain values, without the ones of one site only and
	 * without anything named like a key.
	 *
	 * @param string[] $excluded Names left out.
	 */
	public static function clean_settings( array $values, array $excluded ): array {
		$out = array();
		foreach ( $values as $name => $value ) {
			if ( ! is_string( $name ) || ! preg_match( '/^[a-z0-9_\-]{1,80}$/', $name ) || in_array( $name, $excluded, true ) || preg_match( self::SECRET_KEY, $name ) ) {
				continue;
			}
			if ( is_bool( $value ) || is_int( $value ) || is_float( $value ) || ( is_string( $value ) && strlen( $value ) <= 500 ) ) {
				$out[ $name ] = $value;
			}
		}
		ksort( $out );
		return $out;
	}

	/**
	 * Adds rules to the ones of a site: the ones already there stay first, doubles are dropped, the
	 * list stops at the maximum.
	 *
	 * @return array{rules: string[], added: int}
	 */
	public static function merge_rules( array $have, array $new ): array {
		$rules = Site_Rules::sanitize( array_merge( array_values( $have ), array_values( $new ) ) );
		return array(
			'rules' => $rules,
			'added' => max( 0, count( $rules ) - count( Site_Rules::sanitize( $have ) ) ),
		);
	}

	// ---- This site -----------------------------------------------------------------------------

	/** Whether GTM4WP is active: its settings travel only between sites that have it. */
	public static function has_gtm4wp(): bool {
		return defined( 'GTM4WP_VERSION' );
	}

	/** @return array<string, int> How much of each part this site has to export. */
	public static function available(): array {
		$parts = self::collect( self::PARTS );
		return array(
			'procedures' => count( $parts['procedures'] ?? array() ),
			'site_rules' => count( $parts['site_rules'] ?? array() ),
			'snippets'    => count( $parts['snippets'] ?? array() ),
			'gtm4wp'     => count( $parts['gtm4wp'] ?? array() ),
		);
	}

	/** @param string[] $which Part names. */
	private static function collect( array $which ): array {
		$parts = array();
		if ( in_array( 'procedures', $which, true ) ) {
			$procedures = array();
			foreach ( Procedures::own() as $name => $raw ) {
				$def  = Procedures::clean( $raw );
				$name = Procedures::slug( (string) $name );
				if ( null !== $def && '' !== $name ) {
					$procedures[ $name ] = array(
						'title' => $def['title'],
						'when'  => $def['when'],
						'steps' => $def['steps'],
					);
				}
			}
			$parts['procedures'] = $procedures;
		}
		if ( in_array( 'site_rules', $which, true ) ) {
			$parts['site_rules'] = Site_Rules::all();
		}
		if ( in_array( 'snippets', $which, true ) ) {
			/**
			 * The snippets part of a kit being exported. Synenia Pro gives the snippets of the site;
			 * the Base has none to give.
			 *
			 * @param array $files Rows of file, state, code.
			 */
			$files             = apply_filters( \Synenia\Kernel\Extension::KIT_SNIPPETS, array() );
			$parts['snippets'] = array_slice( is_array( $files ) ? array_values( $files ) : array(), 0, self::SNIPPETS_MAX );
		}
		if ( in_array( 'gtm4wp', $which, true ) && self::has_gtm4wp() ) {
			$stored          = get_option( self::GTM4WP_OPTION, array() );
			$parts['gtm4wp'] = self::clean_settings( is_array( $stored ) ? $stored : array(), self::GTM4WP_EXCLUDED );
		}
		return array_filter( $parts );
	}

	/** @param string[] $which Part names. */
	public static function export( array $which ): array {
		return self::compose( self::collect( $which ), (string) wp_parse_url( home_url(), PHP_URL_HOST ), time() );
	}

	/**
	 * Brings the chosen parts of a kit to this site.
	 *
	 * @param string[] $which Part names.
	 * @return array<string, array<string, int>>|string Per part what happened, or an error code (the add-on refuses the procedures of the kit: the whole kit is refused).
	 */
	public static function import( string $json, array $which ) {
		$kit = self::read( $json );
		if ( null === $kit ) {
			return 'synenia_file_invalid';
		}
		$parts = array_intersect_key( $kit['parts'], array_flip( $which ) );
		if ( ! $parts ) {
			return 'synenia_file_nothing';
		}
		$done = array();

		// Procedures first: the add-on may refuse them, and then nothing of the kit is imported.
		if ( isset( $parts['procedures'] ) ) {
			/**
			 * The procedures of a kit. Synenia Pro imports them among the ones of the site where its
			 * key allows them; without it nobody takes them and the part is left out.
			 *
			 * @param mixed                $result     null; the add-on returns array( new, replaced, skipped ) or an error code.
			 * @param array<string, array> $procedures Name => definition.
			 * @param string               $from       The site the kit comes from.
			 */
			$result = apply_filters( \Synenia\Kernel\Extension::IMPORT_PROCEDURES, null, $parts['procedures'], $kit['site'] );
			if ( is_string( $result ) ) {
				return $result;
			}
			$done['procedures'] = is_array( $result )
				? array(
					'added'   => count( (array) ( $result['new'] ?? array() ) ) + count( (array) ( $result['replaced'] ?? array() ) ),
					'skipped' => count( (array) ( $result['skipped'] ?? array() ) ),
				)
				: array(
					'added'   => 0,
					'skipped' => count( $parts['procedures'] ),
				);
		}

		if ( isset( $parts['site_rules'] ) ) {
			$merged = self::merge_rules( Site_Rules::all(), $parts['site_rules'] );
			if ( $merged['added'] > 0 ) {
				Site_Rules::save( implode( "\n", $merged['rules'] ) );
			}
			$done['site_rules'] = array(
				'added'   => $merged['added'],
				'skipped' => count( $parts['site_rules'] ) - $merged['added'],
			);
		}

		if ( isset( $parts['snippets'] ) ) {
			/**
			 * The snippets of a kit, as they are in the file. Synenia Pro checks them and adds them
			 * switched off; without it nobody takes them and the part is left out.
			 *
			 * @param mixed  $result null; the add-on returns array( added, skipped ).
			 * @param array  $files  Rows of file, state, code, not checked.
			 * @param string $from   The site the kit comes from.
			 */
			$result           = apply_filters( \Synenia\Kernel\Extension::IMPORT_SNIPPETS, null, $parts['snippets'], $kit['site'] );
			$done['snippets'] = is_array( $result )
				? array(
					'added'   => (int) ( $result['added'] ?? 0 ),
					'skipped' => (int) ( $result['skipped'] ?? 0 ),
				)
				: array(
					'added'   => 0,
					'skipped' => count( $parts['snippets'] ),
				);
		}

		if ( isset( $parts['gtm4wp'] ) ) {
			$added = 0;
			if ( self::has_gtm4wp() ) {
				$stored = get_option( self::GTM4WP_OPTION, array() );
				$stored = is_array( $stored ) ? $stored : array();
				foreach ( $parts['gtm4wp'] as $name => $value ) {
					if ( ! array_key_exists( $name, $stored ) || $stored[ $name ] !== $value ) {
						$stored[ $name ] = $value;
						++$added;
					}
				}
				if ( $added > 0 ) {
					update_option( self::GTM4WP_OPTION, $stored );
				}
			}
			$done['gtm4wp'] = array(
				'added'   => $added,
				'skipped' => count( $parts['gtm4wp'] ) - $added,
			);
		}

		\Synenia\Storage\Call_Log::record_event(
			'kit-imported',
			array(
				'from'  => $kit['site'],
				'parts' => $done,
			)
		);
		return $done;
	}
}
