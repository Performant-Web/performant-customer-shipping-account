<?php
/**
 * OrderMeta: keys, placement note and action (SPEC §8 F2, §6 Must never 3 and 6).
 *
 * @package Performant\CustomerShippingAccount
 */

namespace Performant\CustomerShippingAccount\Tests;

use Performant\CustomerShippingAccount\OrderMeta;
use WP_UnitTestCase;

/**
 * Covers the order meta and the placement note.
 */
class OrderMetaTest extends WP_UnitTestCase {

	private const VALUES = array(
		'carrier'        => 'ups',
		'carrier_name'   => 'UPS',
		'account_number' => 'A1-2345',
	);

	/**
	 * Build a saved order with one shipping item.
	 *
	 * @param string $method_id The shipping method id.
	 */
	private function order( string $method_id = 'perfcsa_account' ): \WC_Order {
		$order = new \WC_Order();
		$item  = new \WC_Order_Item_Shipping();
		$item->set_method_id( $method_id );
		$order->add_item( $item );
		$order->save();
		return $order;
	}

	/**
	 * The private notes of an order.
	 *
	 * @param \WC_Order $order The order.
	 * @return string[]
	 */
	private function notes( \WC_Order $order ): array {
		return wp_list_pluck( wc_get_order_notes( array( 'order_id' => $order->get_id() ) ), 'content' );
	}

	public function test_apply_save_and_read_back() {
		$order = $this->order();
		OrderMeta::apply( $order, self::VALUES );
		$order->save();

		$fresh = wc_get_order( $order->get_id() );
		$this->assertSame( 'ups', $fresh->get_meta( OrderMeta::CARRIER ) );
		$this->assertSame( 'UPS', $fresh->get_meta( OrderMeta::CARRIER_NAME ) );
		$this->assertSame( 'A1-2345', $fresh->get_meta( OrderMeta::ACCOUNT_NUMBER ) );
		$this->assertSame( self::VALUES, OrderMeta::get( $fresh ) );
	}

	public function test_apply_does_nothing_for_another_method() {
		$order = $this->order( 'flat_rate' );
		OrderMeta::apply( $order, self::VALUES );
		$order->save();

		$this->assertSame( array(), OrderMeta::get( wc_get_order( $order->get_id() ) ) );
		$this->assertSame( '', wc_get_order( $order->get_id() )->get_meta( OrderMeta::CARRIER ) );
	}

	public function test_clear_removes_the_keys() {
		$order = $this->order();
		OrderMeta::apply( $order, self::VALUES );
		$order->save();
		OrderMeta::clear( $order );
		$order->save();

		$fresh = wc_get_order( $order->get_id() );
		$this->assertSame( array(), OrderMeta::get( $fresh ) );
		$this->assertSame( '', $fresh->get_meta( OrderMeta::CARRIER_NAME ) );
	}

	public function test_placed_adds_one_note_without_the_number_and_fires_once() {
		$order = $this->order();
		OrderMeta::apply( $order, self::VALUES );
		$order->save();

		$fired = 0;
		$args  = null;
		add_action(
			'perfcsa_order_placed',
			function ( $o, $account ) use ( &$fired, &$args ) {
				++$fired;
				$args = $account;
			},
			10,
			2
		);

		OrderMeta::placed( $order );
		OrderMeta::placed( $order );

		$notes = $this->notes( $order );
		$this->assertSame( array( "Ships on the customer's carrier account (carrier: UPS)." ), $notes );
		$this->assertStringNotContainsString( 'A1-2345', $notes[0] );
		$this->assertSame( 1, $fired );
		$this->assertSame( self::VALUES, $args );
	}

	public function test_placed_ignores_an_order_without_our_meta() {
		$order = $this->order( 'flat_rate' );
		OrderMeta::placed( $order );
		$this->assertSame( array(), $this->notes( $order ) );
	}
}
