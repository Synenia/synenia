<?php

namespace Synenia\Modules\Options\Abilities;

use Synenia\Kernel\Ability;
use Synenia\Kernel\Call;
use Synenia\Journal\Target;
use Synenia\Kernel\Result;
use Synenia\Kernel\Risk;
use Synenia\Kernel\Schema;
use Synenia\Modules\Options\Options;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

final class Set_Option extends Ability {

	public $name        = 'set-option';
	public $label       = 'Set option';
	public $description = 'Creates or updates an option. With "key", changes only that entry of an array option and keeps the rest. Takes effect on the live site at once; the previous value is recorded in the change journal (undo with synenia/undo-change).';
	public $category    = 'options';
	public $risk        = Risk::WRITE;
	public $frontend    = true;

	public function schema(): array {
		return Schema::object(
			array(
				'name'     => Options::name_property(),
				'key'      => Options::key_property(),
				'value'    => array(
					'type'        => array( 'string', 'number', 'integer', 'boolean', 'array', 'object', 'null' ),
					'description' => 'New value (any JSON type; objects are stored as arrays).',
				),
				'autoload' => array( 'type' => 'boolean', 'description' => 'Optional: change the autoload flag.' ),
			),
			array( 'name', 'value' )
		);
	}

	/**
	 * No script in the value (Safety\Script_Guard): widgets (widget_block, widget_custom_html,
	 * widget_text) and the settings of themes and plugins print it on the pages, and a script there
	 * is code written by another door. Serialized values and JSON in strings are read too.
	 */
	public function authorize( array $input ): ?\WP_Error {
		return parent::authorize( $input ) ?? \Synenia\Safety\Script_Guard::check( $input['value'] ?? null, $input );
	}

	/** For the Confirmation routine: a script the add-on lets through with approval is approved by the person too. */
	public function live_change( Call $call ): string {
		return \Synenia\Safety\Script_Guard::live_reason( $call->input['value'] ?? null );
	}

	public function plan( Call $call ) {
		return Options::plan( 'set', $call->input );
	}

	public function targets( Call $call ): array {
		return array( Target::option( (string) ( $call->input['name'] ?? '' ) ) );
	}

	public function verify( Call $call, Result $result ): ?\WP_Error {
		return array_key_exists( 'expected', $call->context ) ? Options::verify_stored( (string) $call->input['name'], $call->context['expected'] ) : null;
	}

	public function run( Call $call ) {
		$out = Options::set( $call->input );
		if ( is_array( $out ) && array_key_exists( '_expected', $out ) ) {
			$call->context['expected'] = $out['_expected'];
			unset( $out['_expected'] );
		}
		return $out;
	}
}
