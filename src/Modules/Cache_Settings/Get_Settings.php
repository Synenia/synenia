<?php
/**
 * Reads the settings of a cache plugin (#120): the values, what can change here, what stays in
 * wp-admin and why, and advice. One subclass per plugin.
 */

namespace Synenia\Modules\Cache_Settings;

use Synenia\Kernel\Ability;
use Synenia\Kernel\Call;
use Synenia\Kernel\Risk;
use Synenia\Kernel\Schema;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

abstract class Get_Settings extends Ability {

	public $risk = Risk::READ;

	abstract protected function store(): Store;

	public function schema(): array {
		return Schema::object( array() );
	}

	public function run( Call $call ) {
		$store = $this->store();
		if ( ! $store->loaded() ) {
			return new \WP_Error( 'synenia_not_available', $store::NAME . ' is not loaded on this request.' );
		}
		$values = $store->read();
		return array(
			'settings'   => $values,
			'advice'     => $store::advice( $values, class_exists( 'WooCommerce' ) ),
			'can_change' => array_map( static fn( array $def ): string => $def['what'], $store::FIELDS ),
			'read_only'  => $store::SHOWN,
		);
	}
}
