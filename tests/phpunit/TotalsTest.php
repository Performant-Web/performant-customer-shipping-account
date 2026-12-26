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
	 * Our rate, as the cart gets it: the method's own calculate_shipping() for a customer it allows.
	 *
	 * @return \WC_Shipping_Rate
	 */
	private function our_rate(): \WC_Shipping_Rate {
		$zone = new \WC_Shipping_Zone();
		$zone->set_zone_name( 'Everywhere' );
		$zone->save();
		$id = $zone->add_shipping_method( ShippingMethod::ID );
		update_option(
			'woocommerce_perfcsa_account_' . $id . '_settings',
			array(
				'mode'  => 'roles',
				'roles' => array( 'customer' ),
			)
		);
		wp_set_current_user( self::factory()->user->create( array( 'role' => 'customer' ) ) );

		$method        = new ShippingMethod( $id );
		$method->rates = array();
		$method->calculate_shipping( array() );
		return array_values( $method->rates )[0];
	}

	/**
	 * Build an order with one taxed product and the given shipping rate.
	 *
	 * @param \WC_Shipping_Rate $rate  The shipping rate.
	 * @param bool              $taxes Whether tax is on.
	 * @param string            $coupon A coupon code to apply, or ''.
	 * @return \WC_Order
	 */
	private function order( \WC_Shipping_Rate $rate, bool $taxes, string $coupon = '' ): \WC_Order {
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

		$ship = new \WC_Order_Item_Shipping();
		$ship->set_shipping_rate( $rate );
		$order->add_item( $ship );

		$order->set_billing_country( 'US' );
		$order->set_billing_state( 'CA' );
		if ( '' !== $coupon ) {
			$order->apply_coupon( $coupon );
		}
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

		$ours_rate = $this->our_rate();
		$this->assertSame( '0', wc_format_decimal( $ours_rate->get_cost() ) );
		$this->assertSame( array(), $ours_rate->get_taxes() );

		$free_rate = new \WC_Shipping_Rate( 'free_shipping:5', 'Free', 0, array(), 'free_shipping', 5 );
		$ours      = $this->order( $ours_rate, 'yes' === $taxes );
		$free      = $this->order( $free_rate, 'yes' === $taxes );

		$this->assertSame( $this->figures( $free ), $this->figures( $ours ) );
		$line = array_values( $ours->get_items( 'shipping' ) )[0];
		$this->assertSame( '0', wc_format_decimal( $line->get_total() ) );
		$this->assertSame( '0', wc_format_decimal( $line->get_total_tax() ) );
	}

	public function test_free_shipping_coupon_changes_nothing_beside_our_method() {
		update_option( 'woocommerce_calc_taxes', 'yes' );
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
		$coupon = new \WC_Coupon();
		$coupon->set_code( 'freeship' );
		$coupon->set_discount_type( 'fixed_cart' );
		$coupon->set_amount( 0 );
		$coupon->set_free_shipping( true );
		$coupon->save();

		$ours_rate = $this->our_rate();
		$free_rate = new \WC_Shipping_Rate( 'free_shipping:5', 'Free', 0, array(), 'free_shipping', 5 );
		$ours      = $this->order( $ours_rate, true, 'freeship' );
		$free      = $this->order( $free_rate, true, 'freeship' );

		$this->assertSame( $this->figures( $free ), $this->figures( $ours ) );
		$this->assertSame( wc_format_decimal( $free->get_discount_total() ), wc_format_decimal( $ours->get_discount_total() ) );
		$line = array_values( $ours->get_items( 'shipping' ) )[0];
		$this->assertSame( '0', wc_format_decimal( $line->get_total() ) );
		$this->assertSame( '0', wc_format_decimal( $line->get_total_tax() ) );
		$this->assertGreaterThanOrEqual( 0, (float) $ours->get_total() );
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
