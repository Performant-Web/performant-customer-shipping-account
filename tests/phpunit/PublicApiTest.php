<?php
/**
 * The public function perfcsa_get_shipping_account() (SPEC §9, F4).
 *
 * @package Performant\CustomerShippingAccount
 */

namespace Performant\CustomerShippingAccount\Tests;

use Performant\CustomerShippingAccount\OrderMeta;
use WP_UnitTestCase;

/**
 * Covers the public function and its filter.
 */
class PublicApiTest extends WP_UnitTestCase {

	/**
	 * An order carrying our meta.
	 */
	private function order(): \WC_Order {
		$order = new \WC_Order();
		$order->update_meta_data( OrderMeta::CARRIER, 'ups' );
		$order->update_meta_data( OrderMeta::CARRIER_NAME, 'UPS' );
		$order->update_meta_data( OrderMeta::ACCOUNT_NUMBER, 'A1-2345' );
		$order->save();
		return $order;
	}

	public function test_returns_the_array_for_an_order_and_its_id() {
		$order    = $this->order();
		$expected = array(
			'carrier'        => 'ups',
			'carrier_name'   => 'UPS',
			'account_number' => 'A1-2345',
		);
		$this->assertSame( $expected, perfcsa_get_shipping_account( $order ) );
		$this->assertSame( $expected, perfcsa_get_shipping_account( $order->get_id() ) );
	}

	public function test_empty_without_data_or_for_unknown_id() {
		$order = new \WC_Order();
		$order->save();
		$this->assertSame( array(), perfcsa_get_shipping_account( $order ) );
		$this->assertSame( array(), perfcsa_get_shipping_account( 999999999 ) );
	}

	public function test_filter_changes_the_result_and_gets_the_order() {
		$order = $this->order();
		$seen  = null;
		add_filter(
			'perfcsa_order_shipping_account',
			function ( $account, $o ) use ( &$seen ) {
				$seen                      = $o;
				$account['account_number'] = 'X';
				return $account;
			},
			10,
			2
		);
		$this->assertSame( 'X', perfcsa_get_shipping_account( $order )['account_number'] );
		$this->assertSame( $order->get_id(), $seen->get_id() );
	}
}
