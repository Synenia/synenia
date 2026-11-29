<?php

namespace Synenia\Modules\WooCommerce\Abilities;

use Synenia\Journal\Target;
use Synenia\Kernel\Ability;
use Synenia\Kernel\Call;
use Synenia\Kernel\Risk;
use Synenia\Kernel\Schema;
use Synenia\Modules\WooCommerce\Woo;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

final class List_Coupons extends Ability {

	public $name        = 'woocommerce-list-coupons';
	public $label       = 'WooCommerce: list coupons';
	public $description = 'The coupons of the shop with their rules and how many times each was used. coupons_enabled says whether coupons are switched on in WooCommerce.';
	public $category    = 'woocommerce';
	public $capability  = 'manage_woocommerce';

	public function schema(): array {
		return Schema::object(
			array(
				'search' => array( 'type' => 'string' ),
				'limit'  => array( 'type' => 'integer', 'default' => 50 ),
			)
		);
	}

	public function run( Call $call ) {
		return Woo::list_coupons( $call->input );
	}
}
