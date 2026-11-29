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

final class Save_Coupon extends Ability {

	public $name        = 'woocommerce-save-coupon';
	public $label       = 'WooCommerce: create or change coupon';
	public $description = 'Creates a coupon, or changes the one that already has this code (only the fields you pass). A change to an existing coupon can be undone from the journal; a new coupon is removed with synenia/woocommerce-trash-coupon. The coupon works at once for every customer: check the rules with dry_run first.';
	public $category    = 'woocommerce';
	public $risk        = Risk::WRITE;
	public $capability  = 'manage_woocommerce';

	public function schema(): array {
		return Schema::object( Woo::properties(), array( 'code' ) );
	}

	/** An existing coupon: its post and the settings this ability can change. A new one has none. */
	public function targets( Call $call ): array {
		$id = Woo::id_of( (string) ( $call->input['code'] ?? '' ) );
		if ( ! $id ) {
			return array();
		}
		$targets = array( Target::post( $id ) );
		foreach ( Woo::META as $key ) {
			$targets[] = Target::post_meta( $id, $key );
		}
		return $targets;
	}

	public function plan( Call $call ) {
		$id    = Woo::id_of( (string) ( $call->input['code'] ?? '' ) );
		$clean = Woo::validate( $call->input + ( $id ? array( 'current_type' => ( new \WC_Coupon( $id ) )->get_discount_type() ) : array() ), ! $id );
		if ( is_wp_error( $clean ) ) {
			return array( 'would_fail' => $clean->get_error_message() );
		}
		return array(
			'action'  => $id ? 'change' : 'create',
			'current' => $id ? Woo::row( new \WC_Coupon( $id ) ) : null,
			'set'     => $clean,
			'note'    => $id ? 'The change can be undone from the journal.' : 'A new coupon is not in the journal: remove it with synenia/woocommerce-trash-coupon.',
		);
	}

	public function run( Call $call ) {
		return Woo::save_coupon( $call->input );
	}
}
