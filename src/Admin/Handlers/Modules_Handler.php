<?php
/**
 * Modules page: the switches of a module and of an interface.
 */

namespace Synenia\Admin\Handlers;

use Synenia\Admin\Pages;
use Synenia\Policy\Settings;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

final class Modules_Handler implements Handler {

	public static function actions(): array {
		return array(
			'toggle_module' => 'handle_toggle_module',
			'toggle_ability' => 'handle_toggle_ability',
		);
	}

	public static function messages(): array {
		return array();
	}

	/** Switches a module on or off; locked modules (context, sessions, journal) cannot be switched. */
	public static function handle_toggle_module( array $post ): string {
		$id = sanitize_key( (string) ( $post['module'] ?? '' ) );
		if ( ! isset( Pages\Modules_Page::modules()[ $id ] ) ) {
			return 'forbidden';
		}
		Settings::update( array( 'disabled_modules' => self::switch_list( Settings::get( 'disabled_modules' ), $id, ! empty( $post['on'] ) ) ) );
		return 'saved';
	}

	public static function handle_toggle_ability( array $post ): string {
		$name  = (string) ( $post['ability'] ?? '' );
		$known = false;
		foreach ( Pages\Modules_Page::modules() as $module ) {
			foreach ( $module->abilities() as $ability ) {
				$known = $known || $ability->full_name() === $name;
			}
		}
		if ( ! $known ) {
			return 'forbidden';
		}
		Settings::update( array( 'disabled_abilities' => self::switch_list( Settings::get( 'disabled_abilities' ), $name, ! empty( $post['on'] ) ) ) );
		return 'saved';
	}

	/** The list of switched-off items after turning $item on or off. */
	private static function switch_list( array $off, string $item, bool $on ): array {
		$off = array_values( array_diff( $off, array( $item ) ) );
		if ( ! $on ) {
			$off[] = $item;
		}
		return $off;
	}
}
