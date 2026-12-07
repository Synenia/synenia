<?php

namespace Synenia\Modules\Security_Ninja;

use Synenia\Bridge\Wrapped_Ability;
use Synenia\Kernel\Risk;
use Synenia\Modules\Base_Module;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

final class Module extends Base_Module {

	protected $id          = 'security-ninja';
	protected $label       = 'Security Ninja';
	protected $description = 'Security Ninja through Synenia: security tests (list and run), known vulnerabilities, core file scan results, attack activity and the AI advisor report; its hardening switches that are only a setting can be turned on and off.';

	public function kind(): string {
		return 'integration';
	}

	public function is_available(): bool {
		return Ninja::available();
	}

	public function abilities(): array {
		$own = array(
			new Abilities\Overview(),
			new Abilities\List_Tests(),
			new Abilities\Run_Tests(),
			new Abilities\Vulnerabilities(),
			new Abilities\Core_Scan(),
			new Abilities\Get_Protection(),
			new Abilities\Set_Alerts(),
			new Abilities\Set_Login_Protection(),
			new Abilities\Set_Fixes(),
		);
		$wrapped = array_map(
			fn( string $action ) => new Wrapped_Ability(
				$this->id,
				array(
					'source' => 'security-ninja/' . $action,
					'risk'   => Risk::READ,
				)
			),
			array( 'get-test-summary', 'get-attack-activity', 'get-latest-report' )
		);
		return array_merge( $own, $wrapped );
	}

	/** What Security Ninja already does by a setting: code that repeats it is flagged (Knowledge\Covered). */
	public function covering(): array {
		return Fixes::covering( ...Fixes::saved() );
	}

	public function guide(): string {
		return <<<'MD'
# Security Ninja through Synenia

- Start with synenia/security-ninja-overview: one call with counts, the tests that did not pass,
  (from version 5.311, which has no overview of its own, Synenia builds it from the saved test
  results, the vulnerabilities and the core scan: "source" says so),
  vulnerabilities, core scan and how old the scan is. If scanned is false or scan_age_days is high,
  run synenia/security-ninja-run-tests (without ids it runs in batches: call again with
  offset = next_offset until it is null; a slow call stops after about 40 seconds and you go on
  from next_offset), then read the overview again: the results are saved in Security Ninja.
- Report bad and warning results with their message. inconclusive means the test could not check
  (often the site cannot call itself): say so, it is not a finding. skipped tests have side
  effects (failed login, bash probes) and are left to Security Ninja.
- Vulnerabilities: check enabled and checked_at before saying "none found".
- A test that did not pass may carry "remedy": the setting of Security Ninja that already answers
  it, whether it is on and who turns it on; or what the "Fix" button of that test really does
  (some delete files, change users or update everything at once) and, in "instead", the way of
  Synenia to do it safely. by "nobody" means: leave it, and say why. Use it. Do not propose code (a snippet, a theme function
  or a mu-plugin) that does what a setting of Security Ninja does: two things doing the same job
  hide each other's faults. Code is right only when no setting covers the job, and then say why.
- The hardening switches (Security Ninja › Fixes) are listed in "fixes" of
  synenia/security-ninja-get-protection. synenia/security-ninja-set-fixes turns on or off the ones
  that are only a setting read at every request (WordPress version, Windows Live Writer link,
  username enumeration, XML-RPC pingback, PHP version header, three security headers). Say their
  side effect to the user first. The others write wp-config.php or .htaccess, delete files or can
  lock the site: the user turns them on in Security Ninja.
- Never "fix" by turning off what Synenia needs: the tests application_passwords and rest_api_enabled
  flag Application Passwords and the REST API, which the agent connection uses. Tell the user
  instead of disabling them.
- Settings: synenia/security-ninja-get-protection shows what is on. Email alerts
  (synenia/security-ninja-set-alerts) and the limits on failed logins
  (synenia/security-ninja-set-login-protection) can be changed here. Security Ninja rewrites its
  own settings while it works, so synenia/undo-change may answer that the option changed since: to
  go back, call the same ability with the previous values (get-protection before, or the plan of a
  dry run, shows them).
- Turning the firewall on or off, two-factor authentication, the login address, country blocking,
  the automatic fix of a test (the "Fix" button) and malware actions are not available here: a mistake there locks everybody out
  or changes files. Explain what to change and let the user do it in Security Ninja.
- Vulnerability and core scan data come from Security Ninja's last scan: say how old they may be.
- If an ability says this Security Ninja version lacks something, Security Ninja changed: tell the
  user (Synenia was built on 5.304). The native summary, attack activity and AI report answer only
  when "AI abilities" are enabled in Security Ninja's AI advisor settings.
MD;
	}
}
