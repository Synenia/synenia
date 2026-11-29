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

final class Trash_Coupon extends Ability {

	public $name        = 'woocommerce-trash-coupon';
	public $label       = 'WooCommerce: trash coupon';
	public $description = 'Moves a coupon to the trash: it stops working at once. Undo from the journal puts it back. Requires confirm=true.';
	public $category    = 'woocommerce';
	public $risk        = Risk::DESTRUCTIVE;
	public $capability  = 'manage_woocommerce';

	public function schema(): array {
		return Schema::object( array( 'code' => array( 'type' => 'string' ) ), array( 'code' ) );
	}

	public function targets( Call $call ): array {
		$id = Woo::id_of( (string) ( $call->input['code'] ?? '' ) );
		return $id ? array( Target::post( $id ) ) : array();
	}

	public function plan( Call $call ) {
		$id = Woo::id_of( (string) ( $call->input['code'] ?? '' ) );
		return $id ? array( 'would_trash' => Woo::row( new \WC_Coupon( $id ) ) ) : array( 'would_fail' => 'No coupon with this code.' );
	}

	public function run( Call $call ) {
		return Woo::trash_coupon( $call->input );
	}
}
