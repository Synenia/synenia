<?php
/**
 * Other AI entry points on the site: MCP servers and credentials Synenia does not control.
 * Reported to the owners and to the agent, never blocked.
 */

namespace Synenia\Connection;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

final class Doors {

	/** Plugins that open an AI entry point (plugin folder => label). */
	const KNOWN_PLUGINS = array(
		'novamira'                     => 'Novamira',
		'ai-engine'                    => 'AI Engine',
		'angie'                        => 'Angie (Elementor)',
		'cowboy-mcp'                   => 'Cowboy MCP',
		'easy-mcp-ai'                  => 'Easy MCP AI',
		'enable-abilities-for-mcp'     => 'Enable Abilities for MCP',
		'stifli-flex-mcp'              => 'Flex MCP',
		'agent-abilities-for-mcp'      => 'Agent Abilities for MCP',
		'miniorange-secure-mcp-server' => 'Secure MCP Server (miniOrange)',
		'mountdev-ai-mcp-connector'    => 'MountDev AI MCP Connector',
		'royal-mcp'                    => 'Royal MCP',
		'siteskite'                    => 'SiteSkite',
		'vibe-ai'                      => 'WPVibe',
		'gripmcp'                      => 'GripMCP',
	);

	/**
	 * Other MCP entry points among the REST routes: one value per server (under the Adapter namespace)
	 * or per plugin namespace (anywhere else). Synenia's own server and the Adapter namespace index are skipped.
	 *
	 * @param string[] $routes    Registered REST routes (keys of rest_get_server()->get_routes()).
	 * @param string   $own_route Exact route of Synenia's server.
	 * @return string[] Sorted, unique.
	 */
	public static function mcp_routes( array $routes, string $own_route ): array {
		$adapter_ns = dirname( $own_route );
		$found      = array();
		foreach ( $routes as $route ) {
			$route = (string) $route;
			if ( ! preg_match( '#(^|[/_-])mcp([/_-]|$)#i', $route )
				|| $route === $adapter_ns || $route === $own_route || 0 === strpos( $route, $own_route . '/' ) ) {
				continue;
			}
			$parts   = explode( '/', trim( $route, '/' ) );
			$depth   = 0 === strpos( $route, $adapter_ns . '/' ) ? 2 : 1;
			$found[] = '/' . implode( '/', array_slice( $parts, 0, $depth ) );
		}
		$found = array_values( array_unique( $found ) );
		sort( $found );
		return $found;
	}

	/**
	 * What an MCP route of another plugin is, and what Synenia does there. Pure.
	 *
	 * @param string[] $carriers Plugins that carry the OAuth library (OAuth::carriers()).
	 */
	public static function note( string $route, array $carriers = array() ): string {
		if ( 0 === strpos( $route, '/elementor' ) ) {
			return 'The MCP server of Elementor itself (normal, part of the plugin). Synenia applies the writing switch, the permissions and the change journal there too.';
		}
		if ( '/mcp/' . OAuth::SERVER_ID === $route ) {
			return 'OAuth server started by another plugin of the site' . ( $carriers ? ' (the library that opens it is in: ' . implode( ', ', $carriers ) . ')' : '' ) . '. Synenia applies its rules to the connections that come in through it.';
		}
		return 'Not controlled by Synenia: what comes in through it does not follow the writing switch and is not in the journal.';
	}

	/**
	 * Labels of the active plugins that are known entry points.
	 *
	 * @param string[] $active_plugins Plugin files as WordPress stores them ("folder/file.php").
	 * @return string[]
	 */
	public static function known_plugins( array $active_plugins ): array {
		$labels = array();
		foreach ( $active_plugins as $file ) {
			$folder = strstr( (string) $file, '/', true );
			if ( false !== $folder && isset( self::KNOWN_PLUGINS[ $folder ] ) ) {
				$labels[] = self::KNOWN_PLUGINS[ $folder ];
			}
		}
		return array_values( array_unique( $labels ) );
	}

	/** @return array{mcp_routes: string[], plugins: string[]} */
	public static function scan(): array {
		$active = (array) get_option( 'active_plugins', array() );
		if ( is_multisite() ) {
			$active = array_merge( $active, array_keys( (array) get_site_option( 'active_sitewide_plugins', array() ) ) );
		}
		$routes = self::mcp_routes( array_keys( rest_get_server()->get_routes() ), '/mcp/' . Adapter::SERVER_ID );
		// The server claude.ai connects to is Synenia's own entry when Synenia turned it on.
		if ( OAuth::enabled() ) {
			$routes = array_values( array_diff( $routes, array( '/mcp/' . OAuth::SERVER_ID ) ) );
		}
		return array(
			'mcp_routes' => $routes,
			'plugins'    => self::known_plugins( $active ),
		);
	}
}
