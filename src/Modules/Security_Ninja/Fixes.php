<?php
/**
 * What Security Ninja can already switch on by itself, so that the agent uses it instead of
 * writing the same thing as code: the switches of its Fixes page (option wf_sn_fixes, read at
 * every request) and the automatic fixes of its tests (option wf_sn_af, some of which write
 * wp-config.php or .htaccess).
 *
 * Only the switches that are nothing but a hook read at run time are open to the agent; the
 * others are named, with the reason, and left to the user. Studied on Security Ninja 5.307.
 */

namespace Synenia\Modules\Security_Ninja;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

final class Fixes {

	const OPTION      = 'wf_sn_fixes';
	const AUTO_OPTION = 'wf_sn_af';

	/**
	 * key => label (as in Security Ninja), what it does, side effects, the tests it answers, what
	 * code doing the same job touches (see Knowledge\Covered), and who switches it: the agent
	 * (agent true) or the user in Security Ninja, with the reason.
	 */
	const CATALOG = array(
		'hide_wp'                      => array(
			'label'   => 'Hide WP Version',
			'does'    => 'Removes the WordPress version from the head, the feeds and the ?ver= of core CSS and JS.',
			'tests'   => array( 'wp_header_meta' ),
			'touches' => array( 'wp_head:wp_generator', 'the_generator' ),
			'agent'   => true,
		),
		'hide_wlw'                     => array(
			'label'   => 'Hide WLW',
			'does'    => 'Removes the Windows Live Writer link from the head.',
			'tests'   => array( 'wlw_meta' ),
			'touches' => array( 'wp_head:wlwmanifest_link' ),
			'agent'   => true,
		),
		'disable_username_enumeration' => array(
			'label'   => 'Disable Username Enumeration',
			'does'    => 'Blocks ?author=N, hides the users of the REST API from visitors who are not signed in and removes the oEmbed discovery links.',
			'side'    => 'A front end that reads /wp-json/wp/v2/users without signing in stops getting them.',
			'tests'   => array( 'usernames_enumeration' ),
			'touches' => array( 'wp_head:wp_oembed_add_discovery_links', 'oembed_response_data' ),
			'agent'   => true,
		),
		'disable_xmlrpc'               => array(
			'label'   => 'Disable XML-RPC pingback',
			'does'    => 'Removes the pingback method of XML-RPC and the X-Pingback header. XML-RPC itself stays on.',
			'tests'   => array(),
			'touches' => array( 'xmlrpc_methods', 'text:X-Pingback' ),
			'agent'   => true,
		),
		'hide_php_ver'                 => array(
			'label'   => 'Hide PHP version',
			'does'    => 'Removes X-Powered-By and Server from the headers WordPress sends.',
			'side'    => 'Headers added by PHP itself or by the web server are not reached: check the result.',
			'tests'   => array(),
			'touches' => array( 'text:X-Powered-By' ),
			'agent'   => true,
		),
		'enable_xcto'                  => array(
			'label'   => 'X-Content-Type-Options',
			'does'    => 'Sends the header X-Content-Type-Options: nosniff.',
			'tests'   => array( 'x_content_type_options' ),
			'touches' => array( 'text:X-Content-Type-Options' ),
			'agent'   => true,
		),
		'enable_xfo'                   => array(
			'label'   => 'X-Frame-Options',
			'does'    => 'Sends the header X-Frame-Options: SAMEORIGIN.',
			'side'    => 'Other sites can no longer show this one in a frame.',
			'tests'   => array( 'x_frame_options' ),
			'touches' => array( 'text:X-Frame-Options' ),
			'agent'   => true,
		),
		'enable_rp'                    => array(
			'label'   => 'Referrer-Policy',
			'does'    => 'Sends the header Referrer-Policy: strict-origin-when-cross-origin.',
			'tests'   => array( 'referrer_policy' ),
			'touches' => array( 'text:Referrer-Policy' ),
			'agent'   => true,
		),
		'disable_wp_sitemaps'          => array(
			'label'   => 'Disable WordPress sitemaps',
			'does'    => 'Turns off the sitemaps of WordPress core.',
			'tests'   => array(),
			'touches' => array( 'wp_sitemaps_enabled' ),
			'agent'   => false,
			'why'     => 'it is an SEO decision, not a security one',
		),
		'enable_sts'                   => array(
			'label'   => 'Strict-Transport-Security',
			'does'    => 'Sends the HSTS header.',
			'tests'   => array( 'strict_transport_security' ),
			'touches' => array( 'text:Strict-Transport-Security' ),
			'agent'   => false,
			'why'     => 'browsers remember it for a year: with a problem on HTTPS the site stays unreachable for them',
		),
		'enable_fp'                    => array(
			'label'   => 'Permissions-Policy',
			'does'    => 'Sends the Permissions-Policy header.',
			'tests'   => array( 'feature_policy' ),
			'touches' => array( 'text:Permissions-Policy' ),
			'agent'   => false,
			'why'     => 'it can switch off features the pages use (camera, location, payments)',
		),
		'enable_csp'                   => array(
			'label'   => 'Content-Security-Policy',
			'does'    => 'Sends the Content-Security-Policy header.',
			'tests'   => array( 'content_security_policy' ),
			'touches' => array( 'text:Content-Security-Policy' ),
			'agent'   => false,
			'why'     => 'a wrong policy blocks scripts, styles and embeds of the front end',
		),
		'disable_editors'              => array(
			'label'   => 'Disable the file editors',
			'does'    => 'Sets DISALLOW_FILE_EDIT.',
			'tests'   => array( 'file_editor' ),
			'touches' => array(),
			'agent'   => false,
			'why'     => 'Security Ninja writes wp-config.php when the user saves it',
		),
		'disable_wp_debug'             => array(
			'label'   => 'Disable WP_DEBUG',
			'does'    => 'Sets WP_DEBUG to false.',
			'tests'   => array( 'debug_check' ),
			'touches' => array(),
			'agent'   => false,
			'why'     => 'Security Ninja writes wp-config.php when the user saves it',
		),
		'secure_cookies'               => array(
			'label'   => 'Secure cookies',
			'does'    => 'Marks the cookies as secure.',
			'tests'   => array(),
			'touches' => array(),
			'agent'   => false,
			'why'     => 'Security Ninja writes wp-config.php when the user saves it',
		),
		'remove_unwanted_files'        => array(
			'label'   => 'Remove unwanted files',
			'does'    => 'Deletes readme, license and similar files every day.',
			'tests'   => array( 'dangerous_files' ),
			'touches' => array(),
			'agent'   => false,
			'why'     => 'it deletes files on a schedule',
		),
		'application_passwords'        => array(
			'label'   => 'Disable Application Passwords',
			'does'    => 'Turns off the application passwords of WordPress.',
			'tests'   => array( 'application_passwords' ),
			'touches' => array( 'wp_is_application_passwords_available' ),
			'agent'   => false,
			'why'     => 'the connection of the agent uses them: turning them off cuts it',
		),
	);

	/** Automatic fixes of a test that leave a switch behind in wf_sn_af: key => as above. */
	const AUTO = array(
		'sn-hide-rpc-meta' => array(
			'label'   => 'automatic fix of the test "rpc_meta"',
			'does'    => 'Removes the RSD link from the head and turns XML-RPC off.',
			'side'    => 'It also writes a rule in .htaccess that blocks xmlrpc.php: Jetpack, the mobile apps and other XML-RPC clients stop working.',
			'tests'   => array( 'rpc_meta' ),
			'touches' => array( 'wp_head:rsd_link', 'xmlrpc_enabled' ),
			'agent'   => false,
			'why'     => 'it writes .htaccess and is run from the test in Security Ninja',
		),
	);

	/**
	 * What the "Fix" button of a test does, read in the code of Security Ninja (never asked to it:
	 * building the text of some fixes runs heavy work, the weak password one tries ten thousand
	 * passwords). test => does, and "instead" when Synenia has a safer way.
	 */
	const AUTO_FIXES = array(
		'ver_check'             => array(
			'does'    => 'Updates WordPress to the latest version, in one go and with no check after.',
			'instead' => 'synenia/list-updates, then the procedure "safe-updates" (synenia/get-procedure): one update at a time, the site checked after each.',
		),
		'plugins_ver_check'     => array(
			'does'    => 'Updates all the plugins together, with no check in between.',
			'instead' => 'synenia/list-updates, then the procedure "safe-updates" (synenia/get-procedure): one plugin at a time, the site checked after each.',
		),
		'themes_ver_check'      => array(
			'does'    => 'Updates all the themes together, with no check in between.',
			'instead' => 'synenia/list-updates, then the procedure "safe-updates" (synenia/get-procedure): one theme at a time, the site checked after each.',
		),
		'core_updates_check'    => array(
			'does' => 'Turns on the automatic updates of WordPress core. Whether the site updates by itself is a decision of the user.',
		),
		'deactivated_plugins'   => array(
			'does'    => 'Deletes every inactive plugin, files included. Security Ninja keeps no copy.',
			'instead' => 'Ask the user which ones are really unused, then synenia/delete-plugin one at a time: it keeps a copy of the folder in the journal.',
		),
		'deactivated_themes'    => array(
			'does'    => 'Deletes every unused theme, files included. Security Ninja keeps no copy. A parent theme and one default theme are worth keeping.',
			'instead' => 'Ask the user, then synenia/delete-theme one at a time: it keeps a copy of the folder in the journal.',
		),
		'id1_user_check'        => array(
			'does' => 'Changes the ID of the user with ID 1 in the database, in the users table and wherever it is referred to. Take a database backup first.',
		),
		'user_exists'           => array(
			'does' => 'Renames the user "admin". Who signs in with that name must use the new one.',
		),
		'bruteforce_login'      => array(
			'does' => 'Changes the password of the users found with a weak one. Those users must be told.',
		),
		'config_chmod'          => array(
			'does' => 'Sets the permissions of wp-config.php to 0440.',
		),
		'config_location'       => array(
			'does' => 'Moves wp-config.php one folder up. Some hosts and tools expect it where it is.',
		),
		'db_table_prefix_check' => array(
			'does' => 'Renames every table of the database with a new prefix and writes it in wp-config.php. Take a database backup first.',
		),
		'salt_keys_check'       => array(
			'does' => 'Regenerates the security keys in wp-config.php: everybody is signed out.',
		),
		'blog_site_url_check'   => array(
			'does' => 'Moves the WordPress address to another folder. It can break the site: only with the user present and a backup.',
		),
		'file_editor'           => array(
			'does' => 'Writes DISALLOW_FILE_EDIT in wp-config.php: the file editors of wp-admin disappear.',
		),
		'script_debug_check'    => array(
			'does' => 'Turns SCRIPT_DEBUG off in wp-config.php.',
		),
		'uploads_browsable'     => array(
			'does' => 'Adds a file to the uploads folder so that its content cannot be listed.',
		),
		'anyone_can_register'   => array(
			'does' => 'Turns off "Anyone can register". A shop or a membership site may need it on: ask the user.',
		),
		'check_failed_login_info' => array(
			'does' => 'Shows one generic message on every failed login.',
		),
	);

	/** Permissions of wp-config.php at least as strict as the ones the test of Security Ninja accepts. */
	const CONFIG_MODES_OK = array( '400', '440', '600', '640' );

	/** Tests whose "fix" would cut the connection of the agent. */
	const NEVER = array( 'application_passwords', 'rest_api_enabled' );

	/** The two options as saved (missing or damaged ones count as empty). */
	public static function saved(): array {
		$fixes = get_option( self::OPTION, array() );
		$auto  = get_option( self::AUTO_OPTION, array() );
		return array( is_array( $fixes ) ? $fixes : array(), is_array( $auto ) ? $auto : array() );
	}

	/**
	 * Every switch with its state, for the agent. Pure.
	 *
	 * @return array<int, array> key, label, on, does, side?, changed_by, why?
	 */
	public static function state( array $fixes, array $auto ): array {
		$out = array();
		foreach ( array( array( self::CATALOG, $fixes ), array( self::AUTO, $auto ) ) as $pair ) {
			foreach ( $pair[0] as $key => $entry ) {
				$out[] = self::line( $key, $entry, ! empty( $pair[1][ $key ] ) );
			}
		}
		return $out;
	}

	private static function line( string $key, array $entry, bool $on ): array {
		return array_filter(
			array(
				'key'        => $key,
				'label'      => $entry['label'],
				'on'         => $on,
				'does'       => $entry['does'],
				'side'       => $entry['side'] ?? '',
				'changed_by' => $entry['agent'] ? 'synenia/security-ninja-set-fixes' : 'the user, in Security Ninja',
				'why'        => $entry['why'] ?? '',
			),
			static fn( $value ) => '' !== $value
		);
	}

	/**
	 * What already answers a test that did not pass: the switch of Security Ninja, whether it is
	 * on and who turns it on. Null when Security Ninja has no switch for that test. Pure.
	 *
	 * @param bool  $auto_fix Whether Security Ninja has an automatic fix for the test.
	 * @param array $facts    What is known of the site: config_mode (permissions of wp-config.php, "600").
	 */
	public static function remedy( string $test, array $fixes, array $auto, bool $auto_fix = false, array $facts = array() ): ?array {
		if ( in_array( $test, self::NEVER, true ) ) {
			return array(
				'by'   => 'nobody',
				'note' => 'The connection of the agent needs this: do not turn it off. Tell the user what the test says.',
			);
		}
		foreach ( array( array( self::CATALOG, $fixes ), array( self::AUTO, $auto ) ) as $pair ) {
			foreach ( $pair[0] as $key => $entry ) {
				if ( in_array( $test, $entry['tests'], true ) ) {
					$on = ! empty( $pair[1][ $key ] );
					return array(
						'setting' => $entry['label'],
						'by'      => $entry['agent'] ? 'synenia/security-ninja-set-fixes' : 'the user, in Security Ninja',
						'note'    => $on ? 'It is already on and the test still does not pass: something else sends it (cache, theme, another plugin). Do not add code that does the same.' : 'Security Ninja already has this: use it, do not write code for the same job.',
					) + self::line( $key, $entry, $on );
				}
			}
		}
		if ( 'config_chmod' === $test && in_array( (string) ( $facts['config_mode'] ?? '' ), self::CONFIG_MODES_OK, true ) ) {
			return array(
				'by'   => 'nobody',
				'note' => 'wp-config.php has permissions ' . $facts['config_mode'] . ': nobody but the owner' . ( '0' === substr( (string) $facts['config_mode'], 1, 1 ) ? '' : ' and its group' ) . ' can read it, which is as strict as what the test asks. The test does not have this value in its list. Leave the file as it is: the Fix would set 0440, which is not safer.',
			);
		}
		if ( ! $auto_fix && ! isset( self::AUTO_FIXES[ $test ] ) ) {
			return null;
		}
		$known = self::AUTO_FIXES[ $test ] ?? array();
		return array_filter(
			array(
				'setting' => 'automatic fix of the test "' . $test . '" (button "Fix" in Security Ninja)',
				'does'    => $known['does'] ?? 'Synenia does not know what this Fix changes: it may change files, users or settings. Ask the user to read it in Security Ninja before running it.',
				'instead' => $known['instead'] ?? '',
				'by'      => isset( $known['instead'] ) ? 'the agent, the other way (see "instead")' : 'the user, in Security Ninja',
				'note'    => isset( $known['instead'] ) ? 'Do not send the user to the Fix: Synenia has a way that checks the site and can be undone.' : 'Say to the user what the Fix does, and let them run it.',
			)
		);
	}

	/**
	 * The keys a change sets. Only the switches open to the agent. Pure.
	 *
	 * @return array|\WP_Error key => 0|1.
	 */
	public static function changes( array $input ) {
		$set = array();
		foreach ( $input as $key => $value ) {
			if ( in_array( $key, array( 'confirm', 'dry_run', 'reason' ), true ) ) {
				continue;
			}
			$entry = self::CATALOG[ $key ] ?? null;
			if ( ! $entry ) {
				return new \WP_Error( 'synenia_bad_input', 'Unknown fix: ' . $key . '. See "fixes" in synenia/security-ninja-get-protection.' );
			}
			if ( ! $entry['agent'] ) {
				return new \WP_Error( 'synenia_sn_fix_user_only', '"' . $entry['label'] . '" is left to the user in Security Ninja › Fixes: ' . $entry['why'] . '.' );
			}
			$set[ $key ] = $value ? 1 : 0;
		}
		return $set ? $set : new \WP_Error( 'synenia_bad_input', 'Nothing to change: pass at least one fix with true or false.' );
	}

	/** Names of the switches open to the agent. */
	public static function open(): array {
		return array_keys( array_filter( self::CATALOG, static fn( $entry ) => $entry['agent'] ) );
	}

	/**
	 * Writes the changed keys, leaving every other key of the option as it is. The option is read
	 * by Security Ninja at every request: nothing else has to run.
	 */
	public static function apply( $changes ) {
		if ( is_wp_error( $changes ) ) {
			return $changes;
		}
		list( $fixes, $auto ) = self::saved();
		update_option( self::OPTION, array_merge( $fixes, $changes ) );
		return self::state( array_merge( $fixes, $changes ), $auto );
	}

	/**
	 * For Knowledge\Covered: what code would duplicate, setting by setting.
	 *
	 * @return array<int, array{module: string, setting: string, on: bool, how: string, touches: string[]}>
	 */
	public static function covering( array $fixes, array $auto ): array {
		$out = array();
		foreach ( array( array( self::CATALOG, $fixes ), array( self::AUTO, $auto ) ) as $pair ) {
			foreach ( $pair[0] as $key => $entry ) {
				if ( $entry['touches'] ) {
					$out[] = array(
						'module'  => 'Security Ninja',
						'setting' => $entry['label'],
						'on'      => ! empty( $pair[1][ $key ] ),
						'how'     => $entry['agent'] ? 'synenia/security-ninja-set-fixes with ' . $key : 'the user turns it on in Security Ninja (' . $entry['why'] . ')',
						'touches' => $entry['touches'],
					);
				}
			}
		}
		return $out;
	}

	/** Whether Security Ninja has an automatic fix for a test. */
	public static function auto_fixable( string $test ): bool {
		$class = '\\WPSecurityNinja\\Plugin\\wf_sn_af';
		if ( ! preg_match( '/^[a-z0-9_]+$/', $test ) || ! method_exists( $class, 'test_is_fixable' ) ) {
			return false;
		}
		try {
			return (bool) call_user_func( array( $class, 'test_is_fixable' ), $test );
		} catch ( \Throwable $e ) {
			return false;
		}
	}

	/** Adds "remedy" to a test that did not pass. */
	public static function with_remedy( string $test, array $row ): array {
		list( $fixes, $auto ) = self::saved();
		$facts                = array();
		if ( 'config_chmod' === $test ) {
			$config = \Synenia\Storage\Paths::wp_config();
			$perms  = $config && is_file( $config ) ? @fileperms( $config ) : false; // phpcs:ignore
			if ( false !== $perms ) {
				$facts['config_mode'] = substr( sprintf( '%o', $perms ), -3 );
			}
		}
		$remedy               = self::remedy( $test, $fixes, $auto, self::auto_fixable( $test ), $facts );
		return $remedy ? $row + array( 'remedy' => $remedy ) : $row;
	}
}
