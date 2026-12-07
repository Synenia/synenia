<?php
/**
 * Bridge to Security Ninja internals (studied on Security Ninja Premium 5.304): the security tests
 * are static methods of Wf_Sn_Tests, vulnerabilities come from the cache of Wf_Sn_Vu, core scan
 * results from Wf_Sn_Cs_Utils. Every call checks the method exists, so a Security Ninja update that
 * renames something gives a clear error instead of a fatal one.
 *
 * Tests mostly inspect the site, but some make outbound requests (api.wordpress.org, loopback to
 * the home page); the ones with side effects (a failed login, bash probes) are never run here.
 */

namespace Synenia\Modules\Security_Ninja;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

final class Ninja {

	const TESTS = '\\WPSecurityNinja\\Plugin\\Wf_Sn_Tests';
	const VULNS = '\\WPSecurityNinja\\Plugin\\Wf_Sn_Vu';
	const CORE  = '\\WPSecurityNinja\\Plugin\\Wf_Sn_Cs';
	const UTILS = '\\WPSecurityNinja\\Plugin\\Wf_Sn_Cs_Utils';

	/**
	 * Tests not run by Synenia: check_failed_login_info posts a failed login (firewalls can block the
	 * server IP), the shellshock tests run bash probes that hosting malware scanners flag.
	 */
	const SKIPPED = array(
		'check_failed_login_info' => 'sends a real failed login: security plugins could block the server IP',
		'shellshock_6271'         => 'runs a bash exploit probe that hosting scanners may flag',
		'shellshock_7169'         => 'runs a bash exploit probe that hosting scanners may flag',
	);

	/** Security Ninja test status → result. */
	const RESULTS = array(
		10 => 'good',
		5  => 'warning',
		0  => 'bad',
	);

	public static function available(): bool {
		return class_exists( self::TESTS ) && method_exists( self::TESTS, 'return_security_tests' );
	}

	public static function version(): string {
		if ( defined( 'WF_SN_VER' ) ) {
			return (string) WF_SN_VER;
		}
		// #111: recent versions define no constant for it: the header of the plugin says it.
		if ( defined( 'WF_SN_BASE_FILE' ) && function_exists( 'get_file_data' ) ) {
			return (string) ( get_file_data( WF_SN_BASE_FILE, array( 'Version' => 'Version' ) )['Version'] ?? '' );
		}
		return '';
	}

	private static function missing( string $what ): \WP_Error {
		return new \WP_Error( 'synenia_ninja_changed', 'This Security Ninja version (' . self::version() . ') has no ' . $what . '. Synenia was built on 5.304: tell the user.' );
	}

	/** @return array|\WP_Error Test id => title, score. */
	public static function tests() {
		if ( ! self::available() ) {
			return self::missing( 'test list' );
		}
		$tests = call_user_func( array( self::TESTS, 'return_security_tests' ) );
		return is_array( $tests ) ? $tests : self::missing( 'test list' );
	}

	/**
	 * Last results of Security Ninja's own scans: its tests table (what the admin screen and the
	 * native summary show), falling back to the older wf_sn_results option.
	 *
	 * @return array Test id => row (status, timestamp...).
	 */
	public static function last_results(): array {
		$class = '\\WPSecurityNinja\\Plugin\\Wf_Sn';
		if ( method_exists( $class, 'get_test_results' ) ) {
			$rows = call_user_func( array( $class, 'get_test_results' ) );
			if ( is_array( $rows ) && isset( $rows['test'] ) && is_array( $rows['test'] ) ) {
				return $rows['test'];
			}
		}
		$saved = get_option( 'wf_sn_results', array() );
		return is_array( $saved ) && isset( $saved['test'] ) && is_array( $saved['test'] ) ? $saved['test'] : array();
	}

	/** Result word for a raw Security Ninja test result. */
	public static function result_of( $out ): string {
		if ( is_array( $out ) && method_exists( self::TESTS, 'is_inconclusive_result' ) && call_user_func( array( self::TESTS, 'is_inconclusive_result' ), $out ) ) {
			return 'inconclusive';
		}
		$status = is_array( $out ) && isset( $out['status'] ) ? (int) $out['status'] : -1;
		return self::RESULTS[ $status ] ?? 'inconclusive';
	}

	/**
	 * Runs one test now. Tests only look at the site (settings, files, HTTP headers).
	 *
	 * @return array|\WP_Error status, result, message.
	 */
	public static function run( string $id ) {
		if ( ! preg_match( '/^[a-z0-9_]+$/', $id ) || ! method_exists( self::TESTS, $id ) ) {
			return self::missing( 'test ' . $id );
		}
		if ( isset( self::SKIPPED[ $id ] ) ) {
			return array(
				'result'  => 'skipped',
				'message' => 'Not run by Synenia: ' . self::SKIPPED[ $id ] . '. Run it from Security Ninja if needed.',
			);
		}
		// Some tests call get_plugins() or update functions without loading them.
		require_once ABSPATH . 'wp-admin/includes/plugin.php';
		require_once ABSPATH . 'wp-admin/includes/update.php';
		try {
			$out = call_user_func( array( self::TESTS, $id ) );
		} catch ( \Throwable $e ) {
			return new \WP_Error( 'synenia_ninja_test_failed', $id . ': ' . $e->getMessage() );
		}
		self::save( $id, $out );
		// The number Security Ninja gives (10, 5, 0) is left out: "result" says it in words.
		$result = array(
			'result'  => self::result_of( $out ),
			'message' => is_array( $out ) ? self::text( (string) ( $out['msg'] ?? '' ) ) : '',
		);
		if ( is_array( $out ) && ! empty( $out['details'] ) ) {
			$result['details'] = is_string( $out['details'] ) ? self::text( $out['details'] ) : $out['details'];
		}
		return $result;
	}

	/**
	 * Keeps the result where Security Ninja keeps its own (table wf_sn_tests), in its own shape:
	 * the overview, the native summary and the Tests page of Security Ninja then show what was
	 * just run instead of an older scan or nothing.
	 */
	private static function save( string $id, $out ): void {
		$class = '\\WPSecurityNinja\\Plugin\\Wf_Sn';
		if ( ! is_array( $out ) || ! isset( $out['status'] ) || ! method_exists( $class, 'update_test_score' ) ) {
			return;
		}
		$tests  = self::tests();
		$test   = is_array( $tests ) && isset( $tests[ $id ] ) && is_array( $tests[ $id ] ) ? $tests[ $id ] : array();
		$status = (int) $out['status'];
		$key    = 10 === $status ? 'msg_ok' : ( 0 === $status ? 'msg_bad' : 'msg_warning' );
		$format = (string) ( $out[ $key ] ?? $test[ $key ] ?? '%s' );
		try {
			call_user_func(
				array( $class, 'update_test_score' ),
				array(
					'testid'    => $id,
					'timestamp' => current_time( 'mysql' ),
					'title'     => (string) ( $test['title'] ?? $id ),
					'status'    => $status,
					'score'     => (int) ( $test['score'] ?? 0 ),
					'runtime'   => '',
					'msg'       => @sprintf( $format, (string) ( $out['msg'] ?? '' ) ), // phpcs:ignore
					'details'   => isset( $out['details'] ) && is_scalar( $out['details'] ) ? (string) $out['details'] : '',
				)
			);
		} catch ( \Throwable $e ) {
			return; // The result still goes back to the agent.
		}
	}

	/**
	 * The files of the core scan with their path from the WordPress root (the overview of Security
	 * Ninja gives the bare file name, so "wp-includes/.htaccess" reads as the one of the root).
	 *
	 * @return array<string, string[]> changed_bad_files, missing_bad_files, unknown_bad_files; empty when there is no scan.
	 */
	public static function core_files( int $max = 20 ): array {
		if ( ! method_exists( self::UTILS, 'get_scan_results' ) ) {
			return array();
		}
		$results = call_user_func( array( self::UTILS, 'get_scan_results' ), array() );
		$out     = array();
		foreach ( array( 'changed_bad', 'missing_bad', 'unknown_bad' ) as $key ) {
			if ( is_array( $results ) && isset( $results[ $key ] ) && is_array( $results[ $key ] ) ) {
				$out[ $key . '_files' ] = array_slice( array_values( array_filter( array_map( static fn( $file ) => is_string( $file ) ? ltrim( str_replace( array( '\\', ABSPATH ), array( '/', '' ), $file ), '/' ) : '', $results[ $key ] ) ) ), 0, $max );
			}
		}
		return $out;
	}

	/** HTML from Security Ninja messages as readable text (block tags become line breaks). */
	private static function text( string $html ): string {
		$html = (string) preg_replace( '#</?(dl|dt|dd|li|p|br|div|tr)[^>]*>#i', "\n", $html );
		return trim( (string) preg_replace( "/\n\s*\n+/", "\n", wp_strip_all_tags( $html, false ) ) );
	}

	/**
	 * Cached vulnerabilities with their age. Never scans in this request; when the cache is old,
	 * Security Ninja itself queues a background scan (wp-cron).
	 *
	 * @return array|\WP_Error enabled, checked_at, vulnerabilities.
	 */
	public static function vulnerabilities() {
		if ( ! method_exists( self::VULNS, 'return_vulnerabilities' ) ) {
			return self::missing( 'vulnerability list' );
		}
		$options = method_exists( self::VULNS, 'get_options' ) ? (array) call_user_func( array( self::VULNS, 'get_options' ) ) : array();
		$enabled = ! array_key_exists( 'enable_vulns', $options ) || ! empty( $options['enable_vulns'] );
		$checked = (int) get_option( 'wf_sn_vulnerabilities_cache_timestamp', 0 );
		$list    = $enabled ? call_user_func( array( self::VULNS, 'return_vulnerabilities' ) ) : array();
		$list    = is_array( $list ) ? $list : array();
		require_once ABSPATH . 'wp-admin/includes/plugin.php';
		$plugins = array_map( static fn( $file ) => strtok( (string) $file, '/' ), array_keys( get_plugins() ) );
		$marked  = self::mark_installed( $list, $plugins, array_keys( wp_get_themes() ) );
		$list    = $marked['list'];
		return array(
			'enabled'         => $enabled,
			'checked_at'      => $checked ? gmdate( 'c', $checked ) : null,
			'note'            => ! $enabled ? 'The vulnerability check is turned off in Security Ninja: no data.' : ( ! $checked ? 'No vulnerability data yet: Security Ninja has not checked this site.' : ( $marked['gone'] > 0 ? $marked['gone'] . ' item(s) are marked installed false: the plugin or theme was removed after the check, the list is older than the site.' : '' ) ),
			'vulnerabilities' => $list,
		);
	}

	/**
	 * Marks the vulnerabilities of plugins and themes that are no longer on the site: the list is
	 * a cache, older than a removal. Pure.
	 *
	 * @param array    $list    plugins|themes => slug => vulnerability.
	 * @param string[] $plugins Folders of the installed plugins.
	 * @param string[] $themes  Stylesheets of the installed themes.
	 * @return array{list: array, gone: int}
	 */
	public static function mark_installed( array $list, array $plugins, array $themes ): array {
		$gone = 0;
		foreach ( array( 'plugins' => $plugins, 'themes' => $themes ) as $kind => $installed ) {
			foreach ( (array) ( $list[ $kind ] ?? array() ) as $slug => $item ) {
				if ( ! is_array( $item ) ) {
					continue;
				}
				$here                              = in_array( (string) $slug, $installed, true );
				$list[ $kind ][ $slug ]['installed'] = $here;
				$gone                             += $here ? 0 : 1;
			}
		}
		return array(
			'list' => $list,
			'gone' => $gone,
		);
	}

	/** @return array|\WP_Error Last core scan results with the issue count. */
	public static function core_scan() {
		if ( ! method_exists( self::CORE, 'load_utils' ) ) {
			return self::missing( 'core scanner' );
		}
		call_user_func( array( self::CORE, 'load_utils' ) );
		if ( ! method_exists( self::UTILS, 'get_scan_results' ) ) {
			return self::missing( 'core scanner results' );
		}
		$results = call_user_func( array( self::UTILS, 'get_scan_results' ), array() );
		if ( ! is_array( $results ) || ! $results ) {
			return array( 'scanned' => false, 'message' => 'No core scan yet: run one from Security Ninja › Core Scanner.' );
		}
		$issues = method_exists( self::CORE, 'get_issue_count' ) ? call_user_func( array( self::CORE, 'get_issue_count' ), $results ) : null;
		// Lists can hold hundreds of files on a compromised site: keep the first 50 of each.
		foreach ( $results as $key => $value ) {
			if ( is_array( $value ) && count( $value ) > 50 ) {
				$results[ $key ]                 = array_slice( $value, 0, 50, true );
				$results[ $key . '_total' ] = count( $value );
			}
		}
		return array(
			'scanned' => true,
			'issues'  => $issues,
			'note'    => 'last_run is in the site time zone.',
			'results' => $results,
		);
	}

	/** Class that builds the context Security Ninja gives to its own AI advisor. */
	const PAYLOAD = '\\WPSecurityNinja\\Plugin\\AiAdvisor\\Wf_Sn_Ai_Advisor_Payload';

	/**
	 * The picture Security Ninja builds for its AI advisor (counts, tests with guidance,
	 * vulnerabilities, core scan, recent events), plus how fresh the scan is.
	 *
	 * @param string|null $class Payload class (tests pass another one).
	 * @return array|\WP_Error
	 */
	public static function overview( ?string $class = null ) {
		$class = $class ?? self::PAYLOAD;
		if ( ! class_exists( $class ) && defined( 'WF_SN_PLUGIN_DIR' ) ) {
			// The advisor classes are loaded only where Security Ninja needs them: load them here.
			foreach ( (array) glob( WF_SN_PLUGIN_DIR . 'modules/ai-security-advisor/class-*.php' ) as $file ) {
				require_once $file;
			}
		}
		if ( ! class_exists( $class ) || ! method_exists( $class, 'build' ) ) {
			return new \WP_Error( 'synenia_sn_overview_unavailable', 'This Security Ninja version has no overview to read. Use synenia/security-ninja-run-tests, synenia/security-ninja-vulnerabilities and synenia/security-ninja-core-scan instead.' );
		}
		try {
			$payload = $class::build();
		} catch ( \Throwable $e ) {
			return new \WP_Error( 'synenia_sn_overview_unavailable', 'Security Ninja could not build its overview (' . $e->getMessage() . '). Use synenia/security-ninja-run-tests, synenia/security-ninja-vulnerabilities and synenia/security-ninja-core-scan instead.' );
		}
		if ( ! is_array( $payload ) ) {
			return new \WP_Error( 'synenia_sn_overview_unavailable', 'Security Ninja returned no overview. Use synenia/security-ninja-run-tests instead.' );
		}
		return $payload + self::freshness( self::last_results(), time() );
	}

	/**
	 * Whether a scan exists and how old it is. Pure.
	 *
	 * @param array $results Test id => row with a timestamp ("Y-m-d H:i:s", site time, or Unix).
	 * @return array scanned, last_scan (ISO 8601 or null), scan_age_days (int or null).
	 */
	/**
	 * The overview built by Synenia when Security Ninja has none to give (#111: version 5.311 has
	 * no advisor, 5.307 still has it): counts and the tests that did not pass from the saved
	 * results, then vulnerabilities and the core scan. Same keys as the overview, where they exist.
	 *
	 * @param array $results last_results().
	 * @param mixed $vulns   vulnerabilities(), or a WP_Error.
	 * @param mixed $core    core_scan(), or a WP_Error.
	 */
	public static function built_overview( array $results, $vulns, $core, int $now ): array {
		$counts = array( 'good' => 0, 'warning' => 0, 'bad' => 0, 'inconclusive' => 0 );
		$failed = array();
		foreach ( $results as $id => $row ) {
			$word = self::result_of( $row );
			$counts[ $word ] = ( $counts[ $word ] ?? 0 ) + 1;
			if ( in_array( $word, array( 'warning', 'bad' ), true ) && count( $failed ) < 30 ) {
				$failed[] = array(
					'testid'  => (string) $id,
					'result'  => $word,
					'message' => is_array( $row ) ? wp_strip_all_tags( (string) ( $row['msg'] ?? ( $row['message'] ?? '' ) ) ) : '',
				);
			}
		}
		$out = array(
			'source'              => 'Built by Synenia from the saved test results, the vulnerabilities and the core scan: this version of Security Ninja (' . self::version() . ') has no overview of its own.',
			'tests_passed'        => $counts['good'],
			'tests_warning'       => $counts['warning'],
			'tests_failed'        => $counts['bad'],
			'tests_inconclusive'  => $counts['inconclusive'],
			'tests_with_guidance' => $failed,
		) + self::freshness( $results, $now );
		$out['vulnerabilities'] = is_wp_error( $vulns ) ? array( 'error' => $vulns->get_error_message() ) : array(
			'enabled'    => $vulns['enabled'] ?? null,
			'checked_at' => $vulns['checked_at'] ?? null,
			'count'      => array_sum( array_map( static fn( $group ) => is_array( $group ) ? count( $group ) : 0, (array) ( $vulns['vulnerabilities'] ?? array() ) ) ),
			'list'       => $vulns['vulnerabilities'] ?? array(),
		);
		$out['core_scanner'] = is_wp_error( $core ) ? array( 'error' => $core->get_error_message() ) : array_intersect_key( (array) $core, array_flip( array( 'scanned', 'issues', 'message' ) ) );
		return $out;
	}

	public static function freshness( array $results, int $now ): array {
		$last = 0;
		foreach ( $results as $row ) {
			$stamp = is_array( $row ) ? ( $row['timestamp'] ?? 0 ) : 0;
			$time  = is_numeric( $stamp ) ? (int) $stamp : (int) strtotime( (string) $stamp );
			$last  = max( $last, $time );
		}
		return array(
			'scanned'       => array() !== $results,
			'last_scan'     => $last > 0 ? gmdate( 'c', $last ) : null,
			'scan_age_days' => $last > 0 ? max( 0, (int) floor( ( $now - $last ) / 86400 ) ) : null,
		);
	}

	// ---- Protection settings (the two Security Ninja options that hold them) --------------------

	const FIREWALL_OPTION = 'wf_sn_cf';
	const EVENTS_OPTION   = 'wf_sn_el';

	/** What is switched on: firewall, login protection, two-factor, alerts by email. */
	public static function protection(): array {
		$cf = (array) get_option( self::FIREWALL_OPTION, array() );
		$el = (array) get_option( self::EVENTS_OPTION, array() );
		$on = static fn( $v ): bool => ! empty( $v ); // '0' is empty too.
		return array(
			'firewall'         => array(
				'active'       => $on( $cf['active'] ?? 0 ),
				'cloud_rules'  => $on( $cf['usecloud'] ?? 0 ),
				'404_guard'    => $on( $cf['404guard_enabled'] ?? 0 ),
			),
			'login_protection' => array(
				'protect_login_form'      => $on( $cf['protect_login_form'] ?? 0 ),
				'hide_login_errors'       => $on( $cf['hide_login_errors'] ?? 0 ),
				'max_login_attempts'      => (int) ( $cf['max_login_attempts'] ?? 0 ),
				'within_minutes'          => (int) ( $cf['max_login_attempts_time'] ?? 0 ),
				'ban_minutes'             => (int) ( $cf['bruteforce_ban_time'] ?? 0 ),
				'login_url_changed'       => $on( $cf['change_login_url'] ?? 0 ),
			),
			'two_factor'       => array(
				'enabled'        => $on( $cf['2fa_enabled'] ?? 0 ),
				'required_roles' => array_values( (array) ( $cf['2fa_required_roles'] ?? array() ) ),
			),
			'woocommerce'      => array(
				'rate_limiting'     => $on( $cf['woo_rate_limiting_enabled'] ?? 0 ),
				'coupon_protection' => $on( $cf['woo_coupon_protection_enabled'] ?? 0 ),
			),
			'alerts'           => array(
				'events_log'                   => $on( $el['active'] ?? 0 ),
				'email_to'                     => (string) ( $el['email_to'] ?? '' ),
				'email_every_events'           => '' === (string) ( $el['email_reports'] ?? '' ) ? null : (int) $el['email_reports'],
				'notify_new_admin'             => $on( $el['notify_new_admin'] ?? 0 ),
				'new_admin_notification_email' => (string) ( $el['new_admin_notification_email'] ?? '' ),
				'failed_login_email_warning'   => $on( $cf['failed_login_email_warning'] ?? 0 ),
			),
		);
	}

	/**
	 * The option values an alerts change sets, by option. Pure.
	 *
	 * @return array|\WP_Error array( 'wf_sn_el' => [...], 'wf_sn_cf' => [...] ).
	 */
	public static function alerts_changes( array $input ) {
		$bad = static fn( string $text ): \WP_Error => new \WP_Error( 'synenia_bad_input', $text );
		$el  = array();
		$cf  = array();
		foreach ( array( 'email_to', 'new_admin_notification_email' ) as $key ) {
			if ( isset( $input[ $key ] ) ) {
				if ( false === filter_var( trim( (string) $input[ $key ] ), FILTER_VALIDATE_EMAIL ) ) {
					return $bad( $key . ' must be one email address.' );
				}
				$el[ $key ] = trim( (string) $input[ $key ] );
			}
		}
		if ( array_key_exists( 'email_every_events', $input ) ) {
			$n = $input['email_every_events'];
			if ( null !== $n && ( ! is_numeric( $n ) || (int) $n < 1 || (int) $n > 1000 ) ) {
				return $bad( 'email_every_events is a number from 1 to 1000 (an email every that many logged events), or null to turn those emails off.' );
			}
			$el['email_reports'] = null === $n ? '' : (string) (int) $n;
		}
		if ( array_key_exists( 'notify_new_admin', $input ) ) {
			$el['notify_new_admin'] = $input['notify_new_admin'] ? 1 : 0;
		}
		if ( array_key_exists( 'failed_login_email_warning', $input ) ) {
			$cf['failed_login_email_warning'] = $input['failed_login_email_warning'] ? 1 : 0;
		}
		if ( ! $el && ! $cf ) {
			return $bad( 'Nothing to change: pass at least one setting.' );
		}
		return array_filter( array( self::EVENTS_OPTION => $el, self::FIREWALL_OPTION => $cf ) );
	}

	/** The option values a login protection change sets. Pure. */
	public static function login_changes( array $input ) {
		$bad    = static fn( string $text ): \WP_Error => new \WP_Error( 'synenia_bad_input', $text );
		$cf     = array();
		$ranges = array(
			'max_login_attempts' => array( 'max_login_attempts', 3, 20 ),
			'within_minutes'     => array( 'max_login_attempts_time', 1, 60 ),
			'ban_minutes'        => array( 'bruteforce_ban_time', 5, 1440 ),
		);
		foreach ( $ranges as $key => $range ) {
			if ( isset( $input[ $key ] ) ) {
				$n = (int) $input[ $key ];
				if ( ! is_numeric( $input[ $key ] ) || $n < $range[1] || $n > $range[2] ) {
					return $bad( $key . ' must be between ' . $range[1] . ' and ' . $range[2] . '.' );
				}
				$cf[ $range[0] ] = $n;
			}
		}
		foreach ( array( 'protect_login_form', 'hide_login_errors' ) as $key ) {
			if ( array_key_exists( $key, $input ) ) {
				$cf[ $key ] = $input[ $key ] ? 1 : 0;
			}
		}
		if ( ! $cf ) {
			return $bad( 'Nothing to change: pass at least one setting.' );
		}
		return array( self::FIREWALL_OPTION => $cf );
	}

	/** Writes the changed keys into Security Ninja's options, leaving every other key as it is. */
	public static function apply( $changes ) {
		if ( is_wp_error( $changes ) ) {
			return $changes;
		}
		foreach ( $changes as $option => $values ) {
			$current = get_option( $option, null );
			if ( ! is_array( $current ) ) {
				return new \WP_Error( 'synenia_sn_settings_missing', 'Security Ninja has not saved its settings yet (' . $option . '): open its settings page once in wp-admin, then try again.' );
			}
			update_option( $option, array_merge( $current, $values ) );
		}
		return self::protection();
	}
}
