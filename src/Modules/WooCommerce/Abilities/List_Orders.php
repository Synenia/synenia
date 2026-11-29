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

final class List_Orders extends Ability {

	public $name        = 'woocommerce-list-orders';
	public $label       = 'WooCommerce: list orders';
	public $description = 'Recent orders without the people behind them: status, date, totals, discount, shipping, tax, coupons used, payment method, whether it is the first order of that customer. Use coupon to see the orders that used a code. Names, addresses and emails are never returned.';
	public $category    = 'woocommerce';
	public $capability  = 'manage_woocommerce';

	public function schema(): array {
		return Schema::object(
			array(
				'coupon' => array( 'type' => 'string', 'description' => 'Only the orders that used this coupon code.' ),
				'status' => array( 'type' => 'string', 'description' => 'e.g. "completed", "processing", "on-hold".' ),
				'limit'  => array( 'type' => 'integer', 'default' => 20 ),
			)
		);
	}

	public function run( Call $call ) {
		return Woo::list_orders( $call->input );
	}
}
