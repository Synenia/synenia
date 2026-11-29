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

final class Get_Coupon extends Ability {

	public $name        = 'woocommerce-get-coupon';
	public $label       = 'WooCommerce: get coupon';
	public $description = 'One coupon by its code: type, amount, limits, expiry, usage count.';
	public $category    = 'woocommerce';
	public $capability  = 'manage_woocommerce';

	public function schema(): array {
		return Schema::object( array( 'code' => array( 'type' => 'string' ) ), array( 'code' ) );
	}

	public function run( Call $call ) {
		return Woo::get_coupon( $call->input );
	}
}
