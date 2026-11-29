<?php
/**
 * JSON schema helpers for ability inputs.
 */

namespace Synenia\Kernel;

use WP_Error;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

final class Schema {

	/**
	 * Object schema with no extra properties.
	 *
	 * @param array    $properties Properties.
	 * @param string[] $required   Required property names.
	 */
	public static function object( array $properties, array $required = array() ): array {
		$schema = array(
			'type'                 => 'object',
			'additionalProperties' => false,
		);
		if ( $properties ) {
			$schema['properties'] = $properties;
		}
		if ( $required ) {
			$schema['required'] = $required;
		} else {
			$schema['default'] = array();
		}
		return $schema;
	}

	public static function confirm(): array {
		return array(
			'type'        => 'boolean',
			'default'     => false,
			'description' => 'Must be true. Pass it only after the user has explicitly approved this change.',
		);
	}

	/** Confirm for the tools that ask only for some calls: a tool that runs code (Synenia Pro) and the writes of PHP the site loads. */
	public static function confirm_php(): array {
		return array(
			'type'        => 'boolean',
			'default'     => false,
			'description' => 'Needed when the call runs PHP or writes PHP the site loads (the first call without it is refused with the plan). Pass it only after the user has explicitly approved this change.',
		);
	}

	public static function dry_run(): array {
		return array(
			'type'        => 'boolean',
			'default'     => false,
			'description' => 'Preview what would change without changing anything.',
		);
	}

	/**
	 * Error unless the input carries confirm=true (until the Confirmation routine takes over).
	 *
	 * @param array $input Ability input.
	 */
	public static function require_confirm( array $input ): ?WP_Error {
		if ( empty( $input['confirm'] ) ) {
			return new WP_Error(
				'synenia_confirm_required',
				'This change affects the live site. Describe it to the user, get their explicit approval, then call again with confirm=true.'
			);
		}
		return null;
	}
}
