<?php
/**
 * Changes one setting of a cache plugin (#120), through the plugin's own API: checked against the
 * closed list of the plugin, before and after in the preview, warnings for the personal pages and
 * the logged-in visitors, the state kept in the change journal, the value read back. One subclass
 * per plugin.
 */

namespace Synenia\Modules\Cache_Settings;

use Synenia\Kernel\Ability;
use Synenia\Kernel\Call;
use Synenia\Kernel\Risk;
use Synenia\Kernel\Schema;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

abstract class Set_Setting extends Ability {

	// health: the plugins write .htaccess and their files, so the site is checked before and after
	// and the copy is put back if it breaks.
	public $risk     = Risk::DESTRUCTIVE;
	public $frontend = true;
	public $health   = 'always';

	abstract protected function store(): Store;

	public function schema(): array {
		$store = $this->store();
		return Schema::object(
			array(
				'field' => array(
					'type' => 'string',
					'enum' => array_keys( $store::FIELDS ),
				),
				'value' => array( 'type' => array( 'integer', 'boolean', 'string', 'array' ) ),
			),
			array( 'field', 'value' )
		);
	}

	public function targets( Call $call ): array {
		$field = (string) ( $call->input['field'] ?? '' );
		$store = $this->store();
		return isset( $store::FIELDS[ $field ] ) ? $store->targets( $field ) : array();
	}

	public function plan( Call $call ) {
		$store = $this->store();
		$field = (string) ( $call->input['field'] ?? '' );
		$value = Fields::value( $store::NAME, $store::FIELDS, $field, $call->input['value'] ?? null );
		if ( is_wp_error( $value ) ) {
			return array( 'would_fail' => $value->get_error_message() );
		}
		$before = $store->loaded() ? ( $store->read()[ $field ] ?? null ) : null;
		return array(
			'field'    => $field,
			'what'     => $store::FIELDS[ $field ]['what'],
			'before'   => $before,
			'after'    => $value,
			'warnings' => Fields::warnings( $store::FIELDS[ $field ], $before, $value ),
		);
	}

	public function run( Call $call ) {
		$store = $this->store();
		$field = (string) ( $call->input['field'] ?? '' );
		$value = Fields::value( $store::NAME, $store::FIELDS, $field, $call->input['value'] ?? null );
		if ( is_wp_error( $value ) ) {
			return $value;
		}
		if ( ! $store->loaded() ) {
			return new \WP_Error( 'synenia_not_available', $store::NAME . ' is not loaded on this request: the user changes this setting in ' . $store::ADMIN . '.' );
		}
		$def    = $store::FIELDS[ $field ];
		$before = $store->read()[ $field ] ?? null;
		$done   = $store->write( $field, $value );
		if ( is_wp_error( $done ) ) {
			return $done;
		}
		$after = $store->read()[ $field ] ?? null;
		if ( ! Fields::same( $def, $after, $value ) ) {
			// The pipeline puts back from the journal what the call changed when it fails.
			return new \WP_Error( 'synenia_verify_failed', $store::NAME . ' did not keep the new value of ' . $field . ' (a constant in wp-config.php or a filter may set it): Synenia put its settings and files back as they were. Let the user set it in ' . $store::ADMIN . '.' );
		}
		return array(
			'field'    => $field,
			'before'   => $before,
			'after'    => $after,
			'warnings' => Fields::warnings( $def, $before, $value ),
			'next'     => $store->next( $field, $value ),
		);
	}
}
