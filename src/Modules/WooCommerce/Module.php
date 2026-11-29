<?php

namespace Synenia\Modules\WooCommerce;

use Synenia\Modules\Base_Module;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

final class Module extends Base_Module {

	protected $id          = 'woocommerce';
	protected $label       = 'WooCommerce';
	protected $description = 'WooCommerce through Synenia: coupons (read, create, change, trash) and orders without personal data.';
	protected $abilities   = array(
		Abilities\List_Coupons::class,
		Abilities\Get_Coupon::class,
		Abilities\Save_Coupon::class,
		Abilities\Trash_Coupon::class,
		Abilities\List_Orders::class,
	);

	public function kind(): string {
		return 'integration';
	}

	public function is_available(): bool {
		return Woo::available();
	}

	public function guide(): string {
		return <<<'MD'
# WooCommerce through Synenia

- A coupon works for every customer as soon as it is saved: use dry_run, then save, then read it
  back with synenia/woocommerce-get-coupon.
- If coupons_enabled is false the coupon field is not shown in cart and checkout: tell the user,
  the switch is in WooCommerce > Settings > General.
- usage_limit_per_user is checked on the billing email, so for guests WooCommerce applies it only
  at checkout, not in the cart.
- WooCommerce has no "first order only" rule: it needs a small piece of code, never in the theme.
  Tell the user: writing code is part of Synenia Pro.
- Orders: synenia/woocommerce-list-orders never returns who the customer is. first_order tells
  whether the same billing email had an earlier paid order.
- Synenia cannot place an order or pay: the purchase test is done by a person in a browser.
- Do not read customers or orders with synenia/db-query to get around this: personal data is hidden
  there too.
MD;
	}
}
