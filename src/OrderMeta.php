<?php
/**
 * The order's carrier account data: three meta keys, the placement note and action (SPEC §9, §8 F2, F4).
 *
 * @package Performant\CustomerShippingAccount
 */

namespace Performant\CustomerShippingAccount;

/**
 * Reads and writes only through the order object, so HPOS and the posts table behave alike. Never saves:
 * the caller's order save writes the keys (one extra meta write, SPEC §10).
 */
final class OrderMeta {

	public const CARRIER        = '_perfcsa_carrier';
	public const CARRIER_NAME   = '_perfcsa_carrier_name';
	public const ACCOUNT_NUMBER = '_perfcsa_account_number';

	/**
	 * Order ids already handled by placed(), so the note and action happen once per request.
	 *
	 * @var array<int,bool>
	 */
	private static array $placed = array();

	/**
	 * Hook the placement note on both checkouts.
	 */
	public static function register(): void {
		add_action( 'woocommerce_checkout_order_processed', array( self::class, 'placed_by_id' ) );
		add_action( 'woocommerce_store_api_checkout_order_processed', array( self::class, 'placed' ) );
	}

	/**
	 * Classic checkout passes the order id.
	 *
	 * @param int $order_id The order id.
	 */
	public static function placed_by_id( $order_id ): void {
		$order = wc_get_order( $order_id );
		if ( $order instanceof \WC_Order ) {
			self::placed( $order );
		}
	}

	/**
	 * Whether any shipping item of the order is our method.
	 *
	 * @param \WC_Order $order The order.
	 */
	public static function uses_method( \WC_Order $order ): bool {
		foreach ( $order->get_shipping_methods() as $item ) {
			if ( ShippingMethod::ID === $item->get_method_id() ) {
				return true;
			}
		}
		return false;
	}

	/**
	 * Set the three keys from AccountNumber::validate()'s values. Does not save.
	 *
	 * @param \WC_Order           $order  The order.
	 * @param array<string,mixed> $values The validated values.
	 */
	public static function apply( \WC_Order $order, array $values ): void {
		if ( ! self::uses_method( $order ) ) {
			return;
		}
		$order->update_meta_data( self::CARRIER, (string) ( $values['carrier'] ?? '' ) );
		$order->update_meta_data( self::CARRIER_NAME, (string) ( $values['carrier_name'] ?? '' ) );
		$order->update_meta_data( self::ACCOUNT_NUMBER, (string) ( $values['account_number'] ?? '' ) );
	}

	/**
	 * Remove the three keys. Does not save.
	 *
	 * @param \WC_Order $order The order.
	 */
	public static function clear( \WC_Order $order ): void {
		$order->delete_meta_data( self::CARRIER );
		$order->delete_meta_data( self::CARRIER_NAME );
		$order->delete_meta_data( self::ACCOUNT_NUMBER );
	}

	/**
	 * The order's data, or an empty array when it has no account number.
	 *
	 * @param \WC_Order $order The order.
	 * @return array<string,string>
	 */
	public static function get( \WC_Order $order ): array {
		$number = (string) $order->get_meta( self::ACCOUNT_NUMBER );
		if ( '' === $number ) {
			return array();
		}
		return array(
			'carrier'        => (string) $order->get_meta( self::CARRIER ),
			'carrier_name'   => (string) $order->get_meta( self::CARRIER_NAME ),
			'account_number' => $number,
		);
	}

	/**
	 * Add the private note and fire the action, once per order. The note never holds the number.
	 * The static guard only stops a double hook call within one request, not a repeat across requests.
	 *
	 * @param \WC_Order $order The placed order.
	 */
	public static function placed( \WC_Order $order ): void {
		$id = $order->get_id();
		if ( isset( self::$placed[ $id ] ) ) {
			return;
		}
		$account = self::get( $order );
		if ( ! $account || empty( $account['carrier'] ) ) {
			return;
		}
		self::$placed[ $id ] = true;

		$order->add_order_note(
			sprintf(
				/* translators: %s: the carrier's name, such as UPS. */
				__( "Ships on the customer's carrier account (carrier: %s).", 'performant-customer-shipping-account' ),
				$account['carrier_name'] ?? ''
			),
			0
		);

		/**
		 * Fires once when an order with a customer carrier account is placed.
		 *
		 * @param \WC_Order           $order   The order.
		 * @param array<string,string> $account Carrier, carrier name and account number.
		 */
		do_action( 'perfcsa_order_placed', $order, $account );
	}
}
