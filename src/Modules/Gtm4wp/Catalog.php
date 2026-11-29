<?php
/**
 * What the abilities of GTM4WP (Google Tag Manager for WordPress, 2.1+) change, studied on 2.1.1.
 *
 * The plugin keeps its whole configuration in one option. update-settings and import-settings
 * write it, so the option is what the journal keeps. The other writes contact Google or queue
 * background jobs: Synenia lists them but cannot put anything back.
 */

namespace Synenia\Modules\Gtm4wp;

use Synenia\Journal\Target;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

final class Catalog {

	const PREFIX = 'gtm4wp/';

	/** The option with every setting of the plugin. */
	const OPTION = 'gtm4wp-options';

	/** Abilities that write the settings. */
	const SETTINGS = array( 'update-settings', 'import-settings' );

	/** Abilities that act outside the site: listed, not undoable. */
	const LISTED = array( 'test-service-account', 'test-google-data-manager-destination', 'replay-google-data-manager-refunds' );

	/** @return array<string, array{targets: callable|null, label: string}> */
	public static function observed(): array {
		$list = array();
		foreach ( self::SETTINGS as $action ) {
			$list[ self::PREFIX . $action ] = array(
				'targets' => array( __CLASS__, 'settings_targets' ),
				'label'   => 'the settings of the plugin',
			);
		}
		foreach ( self::LISTED as $action ) {
			$list[ self::PREFIX . $action ] = array(
				'targets' => null,
				'label'   => '',
			);
		}
		return $list;
	}

	/** @return Target[] */
	public static function settings_targets( array $input = array() ): array {
		return array( Target::option( self::OPTION ) );
	}

	/**
	 * The abilities of the plugin to list as tools on the servers of Synenia. Pure.
	 *
	 * @param array<string, string> $registered Registered ability name => MCP type (tool, resource, prompt).
	 * @return string[]
	 */
	public static function tools( array $registered ): array {
		$tools = array();
		foreach ( $registered as $name => $type ) {
			if ( 'tool' === $type && 0 === strpos( (string) $name, self::PREFIX ) ) {
				$tools[] = (string) $name;
			}
		}
		return $tools;
	}
}
