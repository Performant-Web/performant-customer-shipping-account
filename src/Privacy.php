<?php
/**
 * WooCommerce's personal-data exporter and eraser for the carrier account on an order (SPEC §13).
 *
 * @package Performant\CustomerShippingAccount
 */

namespace Performant\CustomerShippingAccount;

/**
 * Lists the carrier and number in the order export and removes them when WooCommerce anonymises an order.
 * Nothing is stored on the customer, so there is no customer-level exporter or eraser here.
 */
final class Privacy {

	/**
	 * Hook the order exporter and eraser.
	 */
	public static function register(): void {
		add_filter( 'woocommerce_privacy_export_order_personal_data_meta', array( self::class, 'export_meta' ) );
		add_action( 'woocommerce_privacy_remove_order_personal_data', array( self::class, 'erase' ) );
	}

	/**
	 * Add the carrier's name and the number to the order export. The carrier id is internal, so only its name
	 * is listed. WooCommerce reads each value from the order and skips the empty ones.
	 *
	 * @param array<string,string> $meta Meta key => label.
	 * @return array<string,string>
	 */
	public static function export_meta( array $meta ): array {
		$meta[ OrderMeta::CARRIER_NAME ]   = __( 'Shipping carrier', 'performant-customer-shipping-account' );
		$meta[ OrderMeta::ACCOUNT_NUMBER ] = __( 'Carrier account number', 'performant-customer-shipping-account' );
		return $meta;
	}

	/**
	 * Remove our keys and WooCommerce's Blocks copies, then save once. An order that holds none of them is not saved.
	 *
	 * @param \WC_Order $order The order WooCommerce is anonymising; it has already been saved.
	 */
	public static function erase( \WC_Order $order ): void {
		if ( ! self::holds_data( $order ) ) {
			return;
		}

		OrderMeta::clear( $order );
		foreach ( self::copy_keys() as $key ) {
			$order->delete_meta_data( $key );
		}
		$order->save();
	}

	/**
	 * Whether the order holds any of the keys with a value. Empty values have nothing to erase.
	 *
	 * @param \WC_Order $order The order.
	 */
	private static function holds_data( \WC_Order $order ): bool {
		$keys = array_merge( array( OrderMeta::CARRIER, OrderMeta::CARRIER_NAME, OrderMeta::ACCOUNT_NUMBER ), self::copy_keys() );
		foreach ( $keys as $key ) {
			if ( '' !== (string) $order->get_meta( $key ) ) {
				return true;
			}
		}
		return false;
	}

	/**
	 * The `_wc_other/` keys WooCommerce's Blocks checkout copied our three fields to. BlockCheckout is the only
	 * writer, so these are the whole set; PHPStan's WooCommerce stubs do not list get_meta_data().
	 *
	 * @return string[]
	 */
	private static function copy_keys(): array {
		return array_map(
			static fn ( string $id ): string => Checkout\BlockCheckout::STORED . $id,
			array( Checkout\BlockCheckout::CARRIER, Checkout\BlockCheckout::CARRIER_OTHER, Checkout\BlockCheckout::ACCOUNT_NUMBER )
		);
	}
}
