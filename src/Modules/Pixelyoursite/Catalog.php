<?php
/**
 * What the abilities of PixelYourSite (free 11.4+ and Pro 12.6+) change, studied on free 11.4.7
 * and Pro 12.6.11.2.
 *
 * The plugin keeps its settings in one row per part (pys_core, pys_facebook, pys_ga, …) of its own
 * table {prefix}pys_options (Setting_Target), with wp_options as fallback, and its custom events
 * as posts of the type pys_event. The settings abilities may write any part, so the journal keeps
 * all of them, in both places. Creating, copying and deleting an event leave no
 * target: they are listed in MCP Activity and cannot be undone.
 */

namespace Synenia\Modules\Pixelyoursite;

use Synenia\Journal\Target;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

final class Catalog {

	/** Target type of a row in the settings table of the plugin. */
	const TARGET_TYPE = 'pixelyoursite_setting';

	/** Ability prefixes: the free plugin and the Pro one. */
	const PREFIXES = array( 'pixelyoursite/', 'pixelyoursite-pro/' );

	/** Options with the settings of the plugin and of its add-ons. */
	const OPTIONS = array(
		'pys_core',
		'pys_facebook',
		'pys_ga',
		'pys_google_ads',
		'pys_tiktok',
		'pys_gtm',
		'pys_gatags',
		'pys_head_footer',
		'pys_awin',
		'pys_openai',
		'pys_superpack',
		'pys_pinterest',
		'pys_bing',
		'pys_reddit',
	);

	/** Abilities that write the settings. */
	const SETTINGS = array(
		'set-platform-credential',
		'set-advanced-matching-fields',
		'set-woo-event-config',
		'set-edd-event-config',
		'set-automatic-event-config',
		'set-superpack-config',
	);

	/** Meta of a custom event. */
	const EVENT_META = array( '_pys_event_state', '_pys_event_triggers', '_pys_event_conditions', '_pys_event_data' );

	/** @return array<string, array{targets: callable, label: string}> */
	public static function observed(): array {
		$list = array();
		foreach ( self::PREFIXES as $prefix ) {
			foreach ( self::SETTINGS as $action ) {
				$list[ $prefix . $action ] = array(
					'targets' => array( __CLASS__, 'settings_targets' ),
					'label'   => 'the settings of PixelYourSite',
				);
			}
			$list[ $prefix . 'set-custom-event' ]    = array(
				'targets' => array( __CLASS__, 'custom_event_targets' ),
				'label'   => 'a custom event of PixelYourSite',
			);
			$list[ $prefix . 'manage-custom-event' ] = array(
				'targets' => array( __CLASS__, 'manage_event_targets' ),
				'label'   => 'a custom event of PixelYourSite',
			);
		}
		return $list;
	}

	/** @return Target[] */
	public static function settings_targets( array $input = array() ): array {
		$targets = array();
		foreach ( self::OPTIONS as $name ) {
			array_push( $targets, ...self::setting( $name ) );
		}
		return $targets;
	}

	/**
	 * An event that exists: the post and its meta. Without an id the call creates one: no target.
	 *
	 * @return Target[]
	 */
	public static function custom_event_targets( array $input = array() ): array {
		$id = self::event_id( $input );
		return $id > 0 ? self::event( $id, self::EVENT_META ) : array();
	}

	/** @return Target[] */
	public static function manage_event_targets( array $input = array() ): array {
		$action = (string) ( $input['action'] ?? '' );
		if ( 'enable_feature' === $action || 'disable_feature' === $action ) {
			return self::setting( 'pys_core' );
		}
		$id = self::event_id( $input );
		if ( $id > 0 && ( 'enable' === $action || 'disable' === $action ) ) {
			return self::event( $id, array( '_pys_event_state' ) );
		}
		return array();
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
			if ( 'tool' !== $type ) {
				continue;
			}
			foreach ( self::PREFIXES as $prefix ) {
				if ( 0 === strpos( (string) $name, $prefix ) ) {
					$tools[] = (string) $name;
					break;
				}
			}
		}
		return $tools;
	}

	/**
	 * The MCP type of an ability of the plugin from its meta, null when it is not open to the other
	 * MCP servers of the site (PixelYourSite sets mcp.public only while they are allowed). Pure.
	 */
	public static function tool_type( array $meta ): ?string {
		if ( true !== ( $meta['mcp']['public'] ?? false ) ) {
			return null;
		}
		return (string) ( $meta['mcp']['type'] ?? 'tool' );
	}

	/**
	 * Whether the tools of the plugin are there. PixelYourSite registers mcp-access-info also with
	 * external access off, so that one alone does not count. Pure.
	 *
	 * @param string[] $tools Names from tools().
	 */
	public static function has_tools( array $tools ): bool {
		foreach ( $tools as $name ) {
			if ( 'mcp-access-info' !== substr( (string) $name, (int) strrpos( (string) $name, '/' ) + 1 ) ) {
				return true;
			}
		}
		return false;
	}

	/** @return Target[] A group of settings: its row in the table of the plugin and its fallback option. */
	private static function setting( string $name ): array {
		return array( new Target( self::TARGET_TYPE, $name ), Target::option( $name ) );
	}

	private static function event_id( array $input ): int {
		$id = $input['event_id'] ?? 0;
		return is_numeric( $id ) ? max( 0, (int) $id ) : 0;
	}

	/**
	 * @param string[] $meta
	 * @return Target[]
	 */
	private static function event( int $id, array $meta ): array {
		$targets = array( Target::post( $id ) );
		foreach ( $meta as $key ) {
			$targets[] = Target::post_meta( $id, $key );
		}
		return $targets;
	}
}
