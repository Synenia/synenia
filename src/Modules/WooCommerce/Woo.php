<?php
/**
 * WooCommerce: coupons (read, create, change, trash) and a view of the orders without personal data.
 */

namespace Synenia\Modules\WooCommerce;

use WP_Error;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

final class Woo {

	const TYPES = array( 'percent', 'fixed_cart', 'fixed_product' );

	/** Coupon meta keys this module can change (journal targets of a change). */
	const META = array( 'discount_type', 'coupon_amount', 'individual_use', 'usage_limit', 'usage_limit_per_user', 'free_shipping', 'exclude_sale_items', 'minimum_amount', 'maximum_amount', 'date_expires' );

	public static function available(): bool {
		return class_exists( '\WooCommerce' ) && class_exists( '\WC_Coupon' );
	}

	/** Schema properties shared by the abilities that write a coupon. */
	public static function properties(): array {
		return array(
			'code'                 => array( 'type' => 'string', 'description' => 'Coupon code, e.g. "BENVENUTO10". Letters, digits, dashes and underscores.' ),
			'discount_type'        => array( 'type' => 'string', 'enum' => self::TYPES, 'description' => 'percent: % of the cart; fixed_cart: amount off the cart; fixed_product: amount off each product.' ),
			'amount'               => array( 'type' => 'number', 'description' => 'Percentage (0-100) or amount in the shop currency.' ),
			'description'          => array( 'type' => 'string' ),
			'usage_limit'          => array( 'type' => array( 'integer', 'null' ), 'description' => 'How many times the coupon can be used in total. null = no limit.' ),
			'usage_limit_per_user' => array( 'type' => array( 'integer', 'null' ), 'description' => 'How many times one customer can use it (checked on the billing email). null = no limit.' ),
			'individual_use'       => array( 'type' => 'boolean', 'description' => 'True: cannot be combined with other coupons.' ),
			'exclude_sale_items'   => array( 'type' => 'boolean', 'description' => 'True: products already on sale get no discount.' ),
			'free_shipping'        => array( 'type' => 'boolean' ),
			'minimum_amount'       => array( 'type' => array( 'number', 'null' ), 'description' => 'Minimum cart subtotal. null = none.' ),
			'maximum_amount'       => array( 'type' => array( 'number', 'null' ) ),
			'date_expires'         => array( 'type' => array( 'string', 'null' ), 'description' => 'Last valid day as YYYY-MM-DD. null = never expires.' ),
		);
	}

	/**
	 * The values to save, checked. Pure.
	 *
	 * @param array $input  What the agent sent.
	 * @param bool  $is_new A new coupon needs code, discount_type and amount.
	 * @return array|WP_Error Only the keys that were given, normalised.
	 */
	public static function validate( array $input, bool $is_new ) {
		$bad  = static fn( string $text ): WP_Error => new WP_Error( 'synenia_bad_input', $text );
		$code = strtolower( trim( (string) ( $input['code'] ?? '' ) ) );
		if ( '' === $code || 1 !== preg_match( '/^[a-z0-9_-]{2,40}$/', $code ) ) {
			return $bad( 'The coupon code must be 2 to 40 letters, digits, dashes or underscores.' );
		}
		$out = array( 'code' => $code );
		if ( $is_new && ( ! isset( $input['discount_type'] ) || ! isset( $input['amount'] ) ) ) {
			return $bad( 'A new coupon needs discount_type and amount.' );
		}
		if ( isset( $input['discount_type'] ) ) {
			if ( ! in_array( $input['discount_type'], self::TYPES, true ) ) {
				return $bad( 'discount_type must be one of: ' . implode( ', ', self::TYPES ) . '.' );
			}
			$out['discount_type'] = (string) $input['discount_type'];
		}
		if ( isset( $input['amount'] ) ) {
			$amount = (float) $input['amount'];
			if ( ! is_numeric( $input['amount'] ) || $amount <= 0 ) {
				return $bad( 'amount must be a number greater than zero.' );
			}
			if ( 'percent' === ( $out['discount_type'] ?? ( $input['current_type'] ?? '' ) ) && $amount > 100 ) {
				return $bad( 'A percentage cannot be more than 100.' );
			}
			$out['amount'] = $amount;
		}
		foreach ( array( 'usage_limit', 'usage_limit_per_user' ) as $key ) {
			if ( array_key_exists( $key, $input ) ) {
				if ( null !== $input[ $key ] && ( ! is_numeric( $input[ $key ] ) || (int) $input[ $key ] < 1 ) ) {
					return $bad( $key . ' must be a whole number of at least 1, or null for no limit.' );
				}
				$out[ $key ] = null === $input[ $key ] ? 0 : (int) $input[ $key ];
			}
		}
		foreach ( array( 'minimum_amount', 'maximum_amount' ) as $key ) {
			if ( array_key_exists( $key, $input ) ) {
				if ( null !== $input[ $key ] && ( ! is_numeric( $input[ $key ] ) || (float) $input[ $key ] < 0 ) ) {
					return $bad( $key . ' must be a number, or null for none.' );
				}
				$out[ $key ] = null === $input[ $key ] ? '' : (float) $input[ $key ];
			}
		}
		foreach ( array( 'individual_use', 'exclude_sale_items', 'free_shipping' ) as $key ) {
			if ( array_key_exists( $key, $input ) ) {
				$out[ $key ] = (bool) $input[ $key ];
			}
		}
		if ( array_key_exists( 'date_expires', $input ) ) {
			$date = $input['date_expires'];
			if ( null !== $date && ( ! is_string( $date ) || 1 !== preg_match( '/^\d{4}-\d{2}-\d{2}$/', $date ) || false === strtotime( $date ) ) ) {
				return $bad( 'date_expires must be a date as YYYY-MM-DD, or null.' );
			}
			$out['date_expires'] = $date;
		}
		if ( isset( $input['description'] ) ) {
			$out['description'] = (string) $input['description'];
		}
		return $out;
	}

	/** The id of the coupon with this code, or 0. */
	public static function id_of( string $code ): int {
		return self::available() ? (int) wc_get_coupon_id_by_code( strtolower( trim( $code ) ) ) : 0;
	}

	public static function row( \WC_Coupon $coupon ): array {
		$expires = $coupon->get_date_expires();
		return array(
			'id'                   => $coupon->get_id(),
			'code'                 => $coupon->get_code(),
			'status'               => get_post_status( $coupon->get_id() ),
			'discount_type'        => $coupon->get_discount_type(),
			'amount'               => (float) $coupon->get_amount(),
			'description'          => $coupon->get_description(),
			'usage_count'          => (int) $coupon->get_usage_count(),
			'usage_limit'          => $coupon->get_usage_limit() ? (int) $coupon->get_usage_limit() : null,
			'usage_limit_per_user' => $coupon->get_usage_limit_per_user() ? (int) $coupon->get_usage_limit_per_user() : null,
			'individual_use'       => (bool) $coupon->get_individual_use(),
			'exclude_sale_items'   => (bool) $coupon->get_exclude_sale_items(),
			'free_shipping'        => (bool) $coupon->get_free_shipping(),
			'minimum_amount'       => '' === (string) $coupon->get_minimum_amount() ? null : (float) $coupon->get_minimum_amount(),
			'maximum_amount'       => '' === (string) $coupon->get_maximum_amount() ? null : (float) $coupon->get_maximum_amount(),
			'date_expires'         => $expires ? gmdate( 'Y-m-d', strtotime( $expires->date( 'Y-m-d' ) . ' -1 day' ) ) : null,
			'restricted_to_emails' => count( (array) $coupon->get_email_restrictions() ),
		);
	}

	public static function list_coupons( array $input ): array {
		$ids = get_posts(
			array(
				'post_type'      => 'shop_coupon',
				'post_status'    => array( 'publish', 'draft', 'pending', 'private' ),
				'posts_per_page' => max( 1, min( 200, (int) ( $input['limit'] ?? 50 ) ) ),
				's'              => (string) ( $input['search'] ?? '' ),
				'fields'         => 'ids',
				'orderby'        => 'ID',
				'order'          => 'DESC',
			)
		);
		return array(
			'coupons_enabled' => 'yes' === get_option( 'woocommerce_enable_coupons' ),
			'coupons'         => array_map( static fn( $id ) => self::row( new \WC_Coupon( $id ) ), $ids ),
		);
	}

	public static function get_coupon( array $input ) {
		$id = self::id_of( (string) ( $input['code'] ?? '' ) );
		if ( ! $id ) {
			return new WP_Error( 'synenia_coupon_not_found', 'No coupon with this code. synenia/woocommerce-list-coupons lists them.' );
		}
		return self::row( new \WC_Coupon( $id ) );
	}

	/** Creates the coupon, or changes the one with this code. */
	public static function save_coupon( array $input ) {
		$id    = self::id_of( (string) ( $input['code'] ?? '' ) );
		$clean = self::validate( $input + ( $id ? array( 'current_type' => ( new \WC_Coupon( $id ) )->get_discount_type() ) : array() ), ! $id );
		if ( is_wp_error( $clean ) ) {
			return $clean;
		}
		$coupon = new \WC_Coupon( $id );
		if ( ! $id ) {
			$coupon->set_code( $clean['code'] );
		}
		$setters = array(
			'discount_type'        => 'set_discount_type',
			'amount'               => 'set_amount',
			'description'          => 'set_description',
			'usage_limit'          => 'set_usage_limit',
			'usage_limit_per_user' => 'set_usage_limit_per_user',
			'individual_use'       => 'set_individual_use',
			'exclude_sale_items'   => 'set_exclude_sale_items',
			'free_shipping'        => 'set_free_shipping',
			'minimum_amount'       => 'set_minimum_amount',
			'maximum_amount'       => 'set_maximum_amount',
		);
		foreach ( $setters as $key => $setter ) {
			if ( array_key_exists( $key, $clean ) ) {
				$coupon->$setter( $clean[ $key ] );
			}
		}
		if ( array_key_exists( 'date_expires', $clean ) ) {
			// WooCommerce ends a coupon at 00:00 (site time) of the date it stores: the last valid day
			// is the day before, so store the day after the one asked.
			$coupon->set_date_expires( null === $clean['date_expires'] ? null : gmdate( 'Y-m-d', strtotime( $clean['date_expires'] . ' +1 day' ) ) );
		}
		try {
			$saved = $coupon->save();
		} catch ( \Throwable $e ) {
			return new WP_Error( 'synenia_coupon_failed', 'WooCommerce did not save the coupon: ' . $e->getMessage() );
		}
		if ( ! $saved ) {
			return new WP_Error( 'synenia_coupon_failed', 'WooCommerce did not save the coupon.' );
		}
		return self::row( new \WC_Coupon( $saved ) ) + array( 'created' => ! $id );
	}

	public static function trash_coupon( array $input ) {
		$id = self::id_of( (string) ( $input['code'] ?? '' ) );
		if ( ! $id ) {
			return new WP_Error( 'synenia_coupon_not_found', 'No coupon with this code.' );
		}
		$row = self::row( new \WC_Coupon( $id ) );
		if ( ! wp_trash_post( $id ) ) {
			return new WP_Error( 'synenia_coupon_failed', 'The coupon could not be moved to the trash.' );
		}
		return array( 'trashed' => true, 'coupon' => $row );
	}

	/**
	 * Recent orders, without who placed them: enough to check that a coupon was applied and that
	 * totals are right.
	 */
	public static function list_orders( array $input ): array {
		global $wpdb;
		$limit = max( 1, min( 50, (int) ( $input['limit'] ?? 20 ) ) );
		$args  = array(
			'limit'   => $limit,
			'orderby' => 'date',
			'order'   => 'DESC',
			'type'    => 'shop_order',
		);
		if ( ! empty( $input['status'] ) ) {
			$args['status'] = sanitize_key( (string) $input['status'] );
		}
		$note = '';
		if ( ! empty( $input['coupon'] ) ) {
			$coupon_id = self::id_of( (string) $input['coupon'] );
			$ids       = $coupon_id ? $wpdb->get_col( $wpdb->prepare( "SELECT order_id FROM {$wpdb->prefix}wc_order_coupon_lookup WHERE coupon_id = %d ORDER BY order_id DESC LIMIT %d", $coupon_id, $limit ) ) : array(); // phpcs:ignore
			if ( ! $ids ) {
				return array( 'orders' => array(), 'note' => $coupon_id ? 'No order used this coupon yet.' : 'No coupon with this code.' );
			}
			$args['post__in'] = array_map( 'intval', $ids );
		}
		$rows = array();
		foreach ( wc_get_orders( $args ) as $order ) {
			if ( ! $order instanceof \WC_Order ) {
				continue;
			}
			$email    = (string) $order->get_billing_email();
			$earlier  = '' === $email ? 0 : count(
				wc_get_orders(
					array(
						'billing_email' => $email,
						'status'        => array( 'wc-completed', 'wc-processing' ),
						'date_created'  => '<' . $order->get_date_created()->getTimestamp(),
						'limit'         => 1,
						'return'        => 'ids',
					)
				)
			);
			$rows[] = array(
				'id'              => $order->get_id(),
				'status'          => $order->get_status(),
				'created'         => $order->get_date_created() ? $order->get_date_created()->date( 'c' ) : null,
				'total'           => (float) $order->get_total(),
				'discount_total'  => (float) $order->get_discount_total(),
				'shipping_total'  => (float) $order->get_shipping_total(),
				'tax_total'       => (float) $order->get_total_tax(),
				'currency'        => $order->get_currency(),
				'coupons'         => array_values( $order->get_coupon_codes() ),
				'items'           => $order->get_item_count(),
				'payment_method'  => $order->get_payment_method(),
				'customer'        => $order->get_customer_id() ? 'registered' : 'guest',
				'first_order'     => 0 === $earlier,
			);
		}
		return array(
			'orders' => $rows,
			'note'   => 'Customer names, addresses and emails are never returned. first_order says whether the same billing email had an earlier paid order.' . $note,
		);
	}
}
