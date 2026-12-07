<?php

namespace Synenia\Modules\Security_Ninja\Abilities;

use Synenia\Kernel\Ability;
use Synenia\Kernel\Call;
use Synenia\Kernel\Schema;
use Synenia\Modules\Security_Ninja\Fixes;
use Synenia\Modules\Security_Ninja\Ninja;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

final class Overview extends Ability {

	/** Security Ninja gives guidance only for this many tests that did not pass. */
	/** After this many days the results of the tests are reported as old. */
	const STALE_DAYS = 30;

	const GUIDANCE_LIMIT = 20;

	public $name        = 'security-ninja-overview';
	public $label       = 'Security Ninja: overview';
	public $description = 'The security picture of the site in one call, as Security Ninja builds it for its own AI advisor: test counts, the tests that did not pass with their guidance and, in "remedy", the setting of Security Ninja that already answers them, known vulnerabilities, core file scan, recent events, which protections are on. Adds scanned, last_scan and scan_age_days: when scanned is false or the scan is old, run synenia/security-ninja-run-tests first. Reads the last scan, does not start one.';
	public $category    = 'security-ninja';

	public function schema(): array {
		return Schema::object( array() );
	}

	public function run( Call $call ) {
		$overview = Ninja::overview();
		if ( is_wp_error( $overview ) ) {
			if ( 'synenia_sn_overview_unavailable' !== $overview->get_error_code() ) {
				return $overview;
			}
			// #111: this version has no overview: Synenia builds one from the same data.
			$overview         = Ninja::built_overview( Ninja::last_results(), Ninja::vulnerabilities(), Ninja::core_scan(), time() );
			$call->warnings[] = 'This Security Ninja (' . Ninja::version() . ') has no overview of its own: this one is built from its saved test results, vulnerabilities and core scan.';
		}
		$age = $overview['scan_age_days'] ?? null;
		if ( null !== $age && (int) $age > self::STALE_DAYS ) {
			array_unshift( $call->warnings, 'The test results are ' . (int) $age . ' days old: say so when you report them. synenia/security-ninja-run-tests runs them again (it takes a few minutes: ask the user first).' );
		}
		// Who signed in and from where is not needed to judge the site: the addresses stay out.
		if ( isset( $overview['recent_events'] ) ) {
			$overview['recent_events'] = \Synenia\Output\Privacy::without_ips( $overview['recent_events'] );
		}
		// Full paths in the lists of the core scan, the same ones synenia/security-ninja-core-scan gives.
		if ( isset( $overview['core_scanner'] ) && is_array( $overview['core_scanner'] ) ) {
			$overview['core_scanner'] = array_merge( $overview['core_scanner'], Ninja::core_files() );
		}
		// What Security Ninja can already switch on for a test that did not pass.
		foreach ( (array) ( $overview['tests_with_guidance'] ?? array() ) as $i => $test ) {
			if ( is_array( $test ) && isset( $test['testid'] ) ) {
				$overview['tests_with_guidance'][ $i ] = Fixes::with_remedy( (string) $test['testid'], $test );
			}
		}
		$not_passed = (int) ( $overview['tests_warning'] ?? 0 ) + (int) ( $overview['tests_failed'] ?? 0 );
		if ( $not_passed > self::GUIDANCE_LIMIT ) {
			$call->warnings[] = 'Only the first ' . self::GUIDANCE_LIMIT . ' non-passing tests have guidance here; synenia/security-ninja-run-tests has them all.';
		}
		if ( empty( $overview['scanned'] ) ) {
			$call->warnings[] = 'Security Ninja has no scan results yet: the counts are zero because nothing was tested, not because the site is safe.';
		}
		return $overview;
	}
}
