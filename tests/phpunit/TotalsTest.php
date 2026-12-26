<?php
/**
 * Our rate changes no totals compared with WooCommerce's free shipping (SPEC §6 Must never 4).
 *
 * @package Performant\CustomerShippingAccount
 */

namespace Performant\CustomerShippingAccount\Tests;

use Performant\CustomerShippingAccount\ShippingMethod;
use WP_UnitTestCase;

/**
 * Compares an order shipped with our method against the same one on free_shipping.
 */
class TotalsTest extends WP_UnitTestCase {

	public function tear_down() {
		update_option( 'woocommerce_calc_taxes', 'no' );
		wp_set_current_user( 0 );
		parent::tear_down();
	}

	/**
	 * Build an order with one taxed product and the given shipping rate.
	 *
	 * @param string $method_id   Rate id.
	 * @param int    $instance_id Instance id.
	 * @param bool   $taxes       Whether tax is on.
	 * @return \WC_Order
	 */
	private function order( string $method_id, int $instance_id, bool $taxes ): \WC_Order {
		$order = wc_create_order();
		$item  = new \WC_Order_Item_Product();
		$item->set_props(
			array(
				'name'     => 'Widget',
				'quantity' => 2,
				'subtotal' => 100,
				'total'    => 100,
			)
		);
		$order->add_item( $item );

		$rate = new \WC_Shipping_Rate( $method_id . ':' . $instance_id, 'Ship', 0, array(), $method_id, $instance_id );
		$ship = new \WC_Order_Item_Shipping();
		$ship->set_shipping_rate( $rate );
		$order->add_item( $ship );

		$order->set_billing_country( 'US' );
		$order->set_billing_state( 'CA' );
		$order->calculate_totals( $taxes );
		return $order;
	}

	/**
	 * Totals that must match, as strings.
	 *
	 * @param \WC_Order $order The order.
	 * @return array
	 */
	private function figures( \WC_Order $order ): array {
		return array(
			'total'        => wc_format_decimal( $order->get_total() ),
			'cart_tax'     => wc_format_decimal( $order->get_cart_tax() ),
			'shipping_tax' => wc_format_decimal( $order->get_shipping_tax() ),
		);
	}

	/**
	 * Order totals match free shipping.
	 *
	 * @dataProvider provide_settings
	 *
	 * @param string $taxes     'yes' or 'no': tax on or off.
	 * @param string $inclusive 'yes' or 'no': prices include tax.
	 */
	public function test_totals_equal_free_shipping( string $taxes, string $inclusive ) {
		update_option( 'woocommerce_calc_taxes', $taxes );
		update_option( 'woocommerce_prices_include_tax', $inclusive );
		\WC_Tax::_insert_tax_rate(
			array(
				'tax_rate_country'  => 'US',
				'tax_rate_state'    => 'CA',
				'tax_rate'          => '10.0000',
				'tax_rate_name'     => 'Tax',
				'tax_rate_priority' => 1,
				'tax_rate_shipping' => 1,
			)
		);

		$ours = $this->order( ShippingMethod::ID, 5, 'yes' === $taxes );
		$free = $this->order( 'free_shipping', 5, 'yes' === $taxes );

		$this->assertSame( $this->figures( $free ), $this->figures( $ours ) );
		$line = array_values( $ours->get_items( 'shipping' ) )[0];
		$this->assertSame( '0', wc_format_decimal( $line->get_total() ) );
		$this->assertSame( '0', wc_format_decimal( $line->get_total_tax() ) );
	}

	public function provide_settings(): array {
		return array(
			'tax on, exclusive'  => array( 'yes', 'no' ),
			'tax on, inclusive'  => array( 'yes', 'yes' ),
			'tax off, exclusive' => array( 'no', 'no' ),
			'tax off, inclusive' => array( 'no', 'yes' ),
		);
	}
}
