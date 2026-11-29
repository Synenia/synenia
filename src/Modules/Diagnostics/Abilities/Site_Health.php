<?php

namespace Synenia\Modules\Diagnostics\Abilities;

use Synenia\Kernel\Ability;
use Synenia\Kernel\Call;
use Synenia\Kernel\Risk;
use Synenia\Kernel\Schema;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

final class Site_Health extends Ability {

	public $name        = 'site-health';
	public $label       = 'Site Health';
	public $description = 'Site Health of WordPress, as Tools › Site Health shows it: the information (PHP version and limits, extensions, database version, permissions of the folders, HTTPS, constants, active plugins and theme) and the result of the direct tests (good, recommended, critical, with what to do). The private fields and sections are left out. The asynchronous tests (loopback, background updates, communication with WordPress.org…) are not run: they are listed in not_run. It changes nothing on the site, but the direct tests do what WordPress does on that page: some call the site itself or api.wordpress.org and keep the answer for a while, and the tests added by plugins run their code.';
	public $category    = 'diagnostics';
	public $risk        = Risk::READ;
	public $capability  = 'manage_options';

	public function schema(): array {
		return Schema::object(
			array(
				'section' => array(
					'type'        => 'string',
					'description' => 'Only one section of the information, e.g. "wp-server", "wp-database", "wp-constants", "wp-filesystem", "wp-media". Empty: all of them.',
				),
				'tests'   => array(
					'type'        => 'boolean',
					'default'     => true,
					'description' => 'Run the direct tests too (a few seconds).',
				),
			)
		);
	}

	public function run( Call $call ) {
		$section = trim( (string) ( $call->input['section'] ?? '' ) );
		$out     = array( 'info' => \Synenia\Modules\Diagnostics\Site_Health::info( '' === $section ? null : $section ) );
		if ( ! array_key_exists( 'tests', $call->input ) || ! empty( $call->input['tests'] ) ) {
			$tests = \Synenia\Modules\Diagnostics\Site_Health::tests();
			$out  += $tests;
			if ( $tests['skipped'] ) {
				$call->warnings[] = 'Some tests were not run in time: ' . implode( ', ', $tests['skipped'] ) . '.';
			}
		}
		if ( '' !== $section && array() === $out['info'] ) {
			$call->warnings[] = 'No section "' . $section . '" (or it holds only private fields).';
		}
		return $out;
	}
}
