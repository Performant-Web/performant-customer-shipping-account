<?php
/**
 * Public functions (SPEC §9, F4).
 *
 * @package Performant\CustomerShippingAccount
 */

use Performant\CustomerShippingAccount\OrderMeta;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

if ( ! function_exists( 'perfcsa_get_shipping_account' ) ) {
	/**
	 * The customer's carrier account on an order.
	 *
	 * @param WC_Order|int $order An order or its id.
	 * @return array<string,string> Empty when the order has none.
	 */
	function perfcsa_get_shipping_account( $order ): array {
		if ( ! $order instanceof WC_Order ) {
			$order = function_exists( 'wc_get_order' ) ? wc_get_order( $order ) : false;
		}
		if ( ! $order instanceof WC_Order ) {
			return array();
		}

		/**
		 * Filters the carrier account returned for an order.
		 *
		 * @param array    $account The carrier, carrier_name and account_number, or an empty array.
		 * @param WC_Order $order   The order.
		 */
		return (array) apply_filters( 'perfcsa_order_shipping_account', OrderMeta::get( $order ), $order );
	}
}
