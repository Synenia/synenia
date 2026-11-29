<?php
/**
 * The MCP Adapter ships inside Synenia as a library. Loaded that way, without its own plugin, it
 * calls _deprecated_function() on the first REST request of every page load ("…loaded as a
 * bundled dependency instead of via the canonical MCP Adapter plugin"), so a site with WP_DEBUG on
 * gets the same line in its log at every request, and the notice asks the owner to install a
 * plugin Synenia does not need.
 *
 * Only that one notice is kept quiet, and only its error: the deprecated_function_run action still
 * fires for whoever listens. With the MCP Adapter plugin active the Adapter raises no notice and
 * this does nothing. Every other deprecation passes untouched.
 */

namespace Synenia\Connection;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

final class Bundled_Adapter {

	/** What the Adapter passes as the deprecated "function". */
	const NOTICE_OF = 'WP\\MCP\\Core\\McpAdapter';

	/** @var bool Whether the deprecation just announced is the Adapter's own. */
	private static $adapter_notice = false;

	public static function init(): void {
		add_action( 'deprecated_function_run', array( __CLASS__, 'seen' ), 10, 1 );
		add_filter( 'deprecated_function_trigger_error', array( __CLASS__, 'trigger' ) );
	}

	/**
	 * Every _deprecated_function() calls this action first, then (with WP_DEBUG) the filter.
	 *
	 * @param mixed $function Name of the deprecated function.
	 */
	public static function seen( $function ): void {
		self::$adapter_notice = self::NOTICE_OF === $function;
	}

	/**
	 * @param mixed $trigger Whether to raise the notice.
	 * @return mixed
	 */
	public static function trigger( $trigger ) {
		if ( ! self::$adapter_notice ) {
			return $trigger;
		}
		self::$adapter_notice = false;
		return false;
	}
}
